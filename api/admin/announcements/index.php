<?php
// api/admin/announcements/index.php: admin compose and list of broadcast notifications
// GET   /api/admin/announcements?include_archived=
// POST  body: { title, message, target_type, target_payload?, is_public? }
//   target_type: role | department | class | user  (the readable contract, see notifications_lib.php)
//   target_payload: { role?: 'student|teacher|parent|staff|admin', department_id?, class_id?, user_id? }
// PUT   body: { id, title, message, title_am?, message_am?, is_public?, is_pinned?, expires_at? }   (who it was sent to cannot change)
// DELETE body: { id }

use App\Database;
use App\Utils\Response;

require_once __DIR__ . '/../_guard.php';
require_once __DIR__ . '/../../notifications_lib.php';
require_once __DIR__ . '/../../person_accounts_lib.php'; // valid_date()
require_csrf_for_write();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$config = app_config();
$db = new Database($config['db']);
$pdo = $db->pdo();

$validTargets = array_keys(NOTIFY_TARGETS); // role | department | class | user

if ($method === 'GET') {
    $includeArchived = isset($_GET['include_archived']) && $_GET['include_archived'] === '1';
    // read_count comes from notification_reads (the Phase 2.1 source of truth).
    // This used to return the legacy notifications.read_by JSON array, which no
    // caller consumed and which migration 028 drops.
    $sql = "SELECT n.id, n.title, n.title_am, n.message, n.message_am, n.target_type, n.target_payload, n.is_public, n.is_pinned, n.expires_at,
                   n.is_archived, n.created_at, n.updated_at,
                   u.email AS sender_email, r.name AS sender_role,
                   (SELECT COUNT(*) FROM notification_reads nr WHERE nr.notification_id = n.id) AS read_count
            FROM notifications n
            LEFT JOIN users u ON u.id=n.sender_user_id
            LEFT JOIN roles r ON r.id=n.sender_role_id
            WHERE 1=1";
    if (!$includeArchived) $sql .= ' AND n.is_archived=0';
    $sql .= ' ORDER BY n.created_at DESC LIMIT 200';
    $rows = $pdo->query($sql)->fetchAll();
    foreach ($rows as &$r) {
        $r['target_payload'] = $r['target_payload'] ? json_decode($r['target_payload'], true) : null;
        $r['read_count']     = (int)$r['read_count'];
    }
    Response::json(['data' => $rows]);
}

if ($method === 'POST' || $method === 'PUT') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $title   = trim($input['title'] ?? '');
    $message = trim($input['message'] ?? '');
    $tgt     = trim($input['target_type'] ?? '');
    $payload = $input['target_payload'] ?? null;
    $isPublic = !empty($input['is_public']) ? 1 : 0;
    $isPinned = !empty($input['is_pinned']) ? 1 : 0;
    $titleAm   = isset($input['title_am']) && trim((string)$input['title_am']) !== ''
        ? mb_substr(trim((string)$input['title_am']), 0, 200) : null;
    $messageAm = isset($input['message_am']) && trim((string)$input['message_am']) !== ''
        ? (string)$input['message_am'] : null;

    if ($title === '' || $message === '') Response::error('title and message are required', 422);
    $expires = trim((string)($input['expires_at'] ?? '')) ?: null; // last day it shows
    if ($expires !== null && !valid_date($expires)) Response::error('expires_at must be a real date', 422);

    if ($method === 'PUT') {
        $id = (int)($input['id'] ?? 0);
        $ex = $pdo->prepare('SELECT 1 FROM notifications WHERE id=? AND is_archived=0');
        $ex->execute([$id]);
        if (!$ex->fetch()) Response::error('Announcement not found', 404);
        $pdo->prepare('UPDATE notifications SET title=?, message=?, title_am=?, message_am=?, is_public=?, is_pinned=?, expires_at=? WHERE id=?')
            ->execute([$title, $message, $titleAm, $messageAm, $isPublic, $isPinned, $expires, $id]);
        \App\Audit::log('announcement.update', 'notification', $id);
        Response::json(['ok' => true, 'id' => $id]);
    }

    if ($payload !== null && !is_array($payload)) Response::error('target_payload must be an object', 422);

    $userId = (int)($_SESSION['user_id'] ?? 0);
    $roleId = (int)($_SESSION['role_id'] ?? 0);

    // notify() is the single choke point: it validates target_type + payload
    // shape against NOTIFY_TARGETS, so the composer cannot write a row no reader
    // can match. Normalise the id-bearing payloads to ints first.
    if (is_array($payload)) {
        foreach (['department_id','class_id','user_id'] as $k) {
            if (isset($payload[$k])) $payload[$k] = (int)$payload[$k];
        }
    }
    try {
        $newId = notify($pdo, $tgt, $payload, $title, $message, [
            'senderUserId' => $userId,
            'senderRoleId' => $roleId,
            'isPublic'     => (bool)$isPublic,
        ]);
    } catch (NotifyError $e) {
        Response::error($e->getMessage(), 422);
    }
    // notify() owns the base insert and its shape validation. The bilingual
    // half and the pin flag are a straight follow-up update on the row it just
    // created, so notify() keeps its single-choke-point role.
    $pdo->prepare('UPDATE notifications SET title_am=?, message_am=?, is_pinned=?, expires_at=? WHERE id=?')
        ->execute([$titleAm, $messageAm, $isPinned, $expires, $newId]);

    \App\Audit::log('announcement.send', 'notification', $newId, ['target_type' => $tgt, 'is_public' => $isPublic, 'is_pinned' => $isPinned]);
    Response::json(['ok' => true, 'id' => $newId]);
}

if ($method === 'DELETE') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($input['id'] ?? 0);
    if ($id <= 0) Response::error('id is required', 422);
    $stmt = $pdo->prepare('UPDATE notifications SET is_archived=1, archived_at=NOW() WHERE id=? AND is_archived=0');
    $stmt->execute([$id]);
    Response::json(['ok' => true]);
}

Response::error('Method not allowed', 405);
