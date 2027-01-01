<?php
// api/teacher/attendance/qr.php: today's QR attendance for one class or department.
//   GET  ?type=class|department&id=  -> the code to show now, and who has scanned
//   POST {type,id,action}            -> open | late | present | finish | cancel
// Scans and "finish" only fill gaps: a mark the teacher already made always stays.
use App\Utils\Response;

require_once __DIR__ . '/../_guard.php';
require_once __DIR__ . '/../../attendance_lib.php';
require_csrf_for_write();

$pdo = tch_pdo();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$isPost && $_SERVER['REQUEST_METHOD'] !== 'GET') Response::error('Method not allowed', 405);
$in = $isPost ? (json_decode(file_get_contents('php://input'), true) ?: []) : $_GET;
$type = $in['type'] ?? '';
$id = (int)($in['id'] ?? 0);
if (!in_array($type, ['class', 'department'], true) || $id <= 0) Response::error('type and id are required', 422);
$type === 'class' ? teacher_assert_class($id) : teacher_assert_department($id);

$today = date('Y-m-d');
$people = attendance_people($pdo, $type, $id);
$sessionId = attendance_find_session($pdo, $type, $id, $today);

if ($isPost) {
    $action = $in['action'] ?? '';
    if ($action === 'open') {
        if (!$people) Response::error('There are no students here yet / እስካሁን ተማሪ የለም', 422);
        [$sessionId] = attendance_open_session($pdo, $type, $id, $today);
        // Opening again after "finish" gives the people it marked absent another chance to scan.
        $pdo->prepare("DELETE FROM attendance_records WHERE session_id = ? AND status = 'absent' AND notes = 'Did not scan'")->execute([$sessionId]);
        $pdo->prepare("UPDATE attendance_sessions SET qr_secret = COALESCE(qr_secret, ?), qr_status = 'present' WHERE id = ?")
            ->execute([bin2hex(random_bytes(32)), $sessionId]);
    } elseif (!$sessionId) {
        Response::error('Attendance is not open', 409);
    } elseif ($action === 'late' || $action === 'present') {
        $pdo->prepare('UPDATE attendance_sessions SET qr_status = ? WHERE id = ? AND qr_status IS NOT NULL')->execute([$action, $sessionId]);
    } elseif ($action === 'finish' || $action === 'cancel') {
        // Close first, so nobody can scan between closing and the absent marks.
        $close = $pdo->prepare('UPDATE attendance_sessions SET qr_status = NULL WHERE id = ? AND qr_status IS NOT NULL');
        $close->execute([$sessionId]);
        if ($close->rowCount() && $action === 'finish') {
            $ins = $pdo->prepare("INSERT IGNORE INTO attendance_records (session_id, person_id, status, notes) VALUES (?, ?, 'absent', 'Did not scan')");
            foreach (array_keys($people) as $pid) $ins->execute([$sessionId, $pid]);
        } elseif ($close->rowCount()) {
            // Opened by mistake: with no marks at all, leave no empty roll-call behind.
            $pdo->prepare('UPDATE attendance_sessions SET is_archived = 1, archived_at = NOW()
                            WHERE id = ? AND NOT EXISTS (SELECT 1 FROM attendance_records r WHERE r.session_id = attendance_sessions.id)')->execute([$sessionId]);
        }
    } else {
        Response::error('Unknown action', 422);
    }
}

$row = null;
if ($sessionId) {
    $st = $pdo->prepare('SELECT qr_secret, qr_status FROM attendance_sessions WHERE id = ?');
    $st->execute([$sessionId]);
    $row = $st->fetch();
}
$open = $row && $row['qr_status'] !== null;
$marks = [];
if ($sessionId) {
    $st = $pdo->prepare('SELECT person_id, status FROM attendance_records WHERE session_id = ? ORDER BY id DESC');
    $st->execute([$sessionId]);
    foreach ($st->fetchAll() as $r) {
        if (isset($people[(int)$r['person_id']])) $marks[] = ['name' => $people[(int)$r['person_id']], 'status' => $r['status']];
    }
}
Response::json([
    'open'   => $open,
    'status' => $open ? $row['qr_status'] : null,
    'code'   => $open ? attendance_qr_code($sessionId, $row['qr_secret']) : null,
    'total'  => count($people),
    'marked' => $marks,
]);
