<?php
// api/admin/terms/index.php
use App\Database;
use App\Utils\Response;

require_once __DIR__ . '/../_guard.php';
require_once __DIR__ . '/../../person_accounts_lib.php'; // valid_date()
require_csrf_for_write();

// Attendance is filed under the term its date falls in, so moving a term's dates re-files it.
function refile_attendance(\PDO $pdo): void {
    $pdo->exec('UPDATE attendance_sessions s SET s.term_id = (
                    SELECT t.id FROM academic_terms t
                     WHERE t.is_archived = 0 AND s.session_date BETWEEN t.start_date AND t.end_date
                     ORDER BY t.is_current DESC, t.id LIMIT 1)
                 WHERE s.is_archived = 0');
}

$config = app_config();
$db = new Database($config['db']);
$pdo = $db->pdo();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $includeArchived = isset($_GET['include_archived']) && $_GET['include_archived'] === '1';
    $sql = 'SELECT id, name, academic_year, start_date, end_date, default_tuition, is_current, closed_at, closed_by_user_id, is_archived, archived_at, created_at, updated_at
            FROM academic_terms';
    if (!$includeArchived) { $sql .= ' WHERE is_archived = 0'; }
    $sql .= ' ORDER BY academic_year DESC, start_date DESC, name ASC';
    $rows = $pdo->query($sql)->fetchAll();
    Response::json(['data' => $rows]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = trim($input['name'] ?? '');
    $academicYear = trim($input['academic_year'] ?? '');
    $start = trim($input['start_date'] ?? '');
    $end = trim($input['end_date'] ?? '');
    if ($name === '' || $academicYear === '' || $start === '' || $end === '') {
        Response::error('name, academic_year, start_date, end_date are required', 422);
    }
    if (!valid_date($start) || !valid_date($end)) {
        Response::error('Invalid date format', 422);
    }
    if ($start >= $end) {
        Response::error('start_date must be before end_date', 422);
    }
    // A date must belong to one term only, whatever the year label says.
    $overlapSql = "SELECT id FROM academic_terms
                   WHERE is_archived = 0
                     AND ((? <= end_date) AND (? >= start_date))
                   LIMIT 1";
    $overlap = $pdo->prepare($overlapSql);
    $overlap->execute([$start, $end]);
    if ($overlap->fetch()) {
        Response::error('These dates overlap another term', 409);
    }

    try {
        $defaultTuition = isset($input['default_tuition']) ? (float)$input['default_tuition'] : 0.00;
        if ($defaultTuition < 0) Response::error('default_tuition must be non-negative', 422);
        $stmt = $pdo->prepare('INSERT INTO academic_terms (name, academic_year, start_date, end_date, default_tuition) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$name, $academicYear, $start, $end, $defaultTuition]);
        $newId = (int)$pdo->lastInsertId();
        refile_attendance($pdo);
        \App\Audit::log('term.create', 'term', $newId);
        Response::json(['message' => 'Term created', 'id' => $newId], 201);
    } catch (\PDOException $e) {
        if ((int)$e->getCode() === 23000) {
            Response::error('Term already exists for this academic_year', 409);
        }
        Response::error('Failed to create term', 500);
    }
}

if ($method === 'PUT') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($input['id'] ?? 0);
    $name = isset($input['name']) ? trim((string)$input['name']) : null;
    $academicYear = isset($input['academic_year']) ? trim((string)$input['academic_year']) : null;
    $start = array_key_exists('start_date', $input) ? trim((string)$input['start_date']) : null;
    $end = array_key_exists('end_date', $input) ? trim((string)$input['end_date']) : null;
    if ($id <= 0) { Response::error('id is required', 422); }
    if ($start !== null && $end !== null) {
        if ($start >= $end) { Response::error('start_date must be before end_date', 422); }
    }

    foreach ([$start, $end] as $d) {
        if ($d !== null && $d !== '' && !valid_date($d)) Response::error('Invalid date format', 422);
    }

    if (($start !== null && $start !== '') || ($end !== null && $end !== '')) {
        // Determine start/end values to validate
        $s = $start; $e = $end;
        if ($s === null || $s === '') {
            $prev = $pdo->prepare('SELECT start_date, end_date FROM academic_terms WHERE id = ?');
            $prev->execute([$id]);
            $pr = $prev->fetch();
            if ($pr) { $s = $pr['start_date']; $e = $e ?? $pr['end_date']; }
        } else if ($e === null || $e === '') {
            $prev = $pdo->prepare('SELECT start_date, end_date FROM academic_terms WHERE id = ?');
            $prev->execute([$id]);
            $pr = $prev->fetch();
            if ($pr) { $e = $pr['end_date']; }
        }
        if ($s >= $e) { Response::error('start_date must be before end_date', 422); }
        // Overlap check excluding self
        $chk = $pdo->prepare("SELECT id FROM academic_terms
                              WHERE is_archived = 0 AND id <> ?
                                AND ((? <= end_date) AND (? >= start_date))
                              LIMIT 1");
        $chk->execute([$id, $s, $e]);
        if ($chk->fetch()) { Response::error('These dates overlap another term', 409); }
    }

    $fields = [];$params = [];
    if ($name !== null && $name !== '') { $fields[]='name = ?'; $params[]=$name; }
    if ($academicYear !== null && $academicYear !== '') { $fields[]='academic_year = ?'; $params[]=$academicYear; }
    if ($start !== null && $start !== '') { $fields[]='start_date = ?'; $params[]=$start; }
    if ($end !== null && $end !== '') { $fields[]='end_date = ?'; $params[]=$end; }
    if (array_key_exists('default_tuition', $input)) {
        $dt = (float)$input['default_tuition'];
        if ($dt < 0) Response::error('default_tuition must be non-negative', 422);
        $fields[] = 'default_tuition = ?'; $params[] = $dt;
    }
    if (!$fields) { Response::error('No changes provided', 422); }
    $ex = $pdo->prepare('SELECT 1 FROM academic_terms WHERE id = ? AND is_archived = 0');
    $ex->execute([$id]);
    if (!$ex->fetch()) { Response::error('Term not found', 404); }
    $params[] = $id;

    $stmt = $pdo->prepare('UPDATE academic_terms SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->execute($params);
    \App\Audit::log('term.update', 'term', $id);
    refile_attendance($pdo);
    Response::json(['message' => 'Term updated']);
}

if ($method === 'DELETE') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($input['id'] ?? 0);
    if ($id <= 0) { Response::error('id is required', 422); }
    $c = $pdo->prepare('SELECT is_current FROM academic_terms WHERE id = ?');
    $c->execute([$id]);
    if ((int)$c->fetchColumn() === 1) Response::error('This is the current term. Make another term current first.', 409);
    $stmt = $pdo->prepare('UPDATE academic_terms SET is_archived = 1, archived_at = NOW() WHERE id = ? AND is_archived = 0');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) { Response::error('Term not found or already archived', 404); }
    \App\Audit::log('term.archive', 'term', $id);
    Response::json(['message' => 'Term archived']);
}

Response::error('Method Not Allowed', 405);
