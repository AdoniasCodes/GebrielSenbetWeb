<?php
// api/checkin/index.php: a student scanned the teacher's QR code.
//   POST {code} -> marks the signed-in student present (or late)
//   POST {}     -> finishes a scan made just before signing in
// Every answer has "result", so the page and the app can show it in both languages.
use App\Database;
use App\Utils\Csrf;
use App\Utils\Response;

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../attendance_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') Response::error('Method not allowed', 405);
if (!Csrf::validate(app_config()['app']['csrf_header'])) Response::error('Invalid CSRF token', 403);

$stop = static function (string $result, string $error, int $status, array $more = []): void {
    Response::json(['result' => $result, 'error' => $error] + $more, $status);
};

$pdo = (new Database(app_config()['db']))->pdo();
$code = (string)((json_decode(file_get_contents('php://input'), true) ?: [])['code'] ?? '');

if ($code !== '') {
    $sessionId = attendance_qr_verify($pdo, $code);
    if (!$sessionId) $stop('expired', 'This code is too old. Scan again.', 410);
    // Signing in can take longer than the code lives, so a good scan is kept for 10 minutes.
    $_SESSION['checkin'] = ['id' => $sessionId, 'until' => time() + 600];
}
$scan = $_SESSION['checkin'] ?? null;
if (!$scan || $scan['until'] < time()) $stop('expired', 'This code is too old. Scan again.', 410);

if (empty($_SESSION['user_id'])) $stop('sign_in', 'Sign in to finish', 401);
if (($_SESSION['role_name'] ?? '') !== 'student') $stop('not_student', 'Sign in with a student account', 403);

$st = $pdo->prepare('SELECT person_id, first_name, last_name FROM students WHERE user_id = ? AND is_archived = 0 LIMIT 1');
$st->execute([(int)$_SESSION['user_id']]);
$me = $st->fetch();
if (!$me || !$me['person_id']) $stop('no_profile', 'This account has no student profile', 409);
$who = ['name' => trim($me['first_name'] . ' ' . $me['last_name'])];

$st = $pdo->prepare('SELECT ses.context_type, ses.context_id, ses.qr_status,
                            COALESCE(CONCAT(l.name, \' · \', c.name), d.name) AS place,
                            COALESCE(CONCAT(COALESCE(l.name_am, l.name), \' · \', c.name), d.name_am, d.name) AS place_am
                       FROM attendance_sessions ses
                       LEFT JOIN classes c ON ses.context_type = \'class\' AND c.id = ses.context_id
                       LEFT JOIN class_levels l ON l.id = c.level_id
                       LEFT JOIN departments d ON ses.context_type = \'department\' AND d.id = ses.context_id
                      WHERE ses.id = ? AND ses.is_archived = 0 AND ses.session_date = ?');
$st->execute([$scan['id'], date('Y-m-d')]);
$ses = $st->fetch();
if (!$ses) $stop('closed', 'Attendance is closed', 409, $who);
$who += ['place' => $ses['place'], 'place_am' => $ses['place_am']];

$pid = (int)$me['person_id'];
if (!isset(attendance_people($pdo, $ses['context_type'], (int)$ses['context_id'])[$pid])) {
    $stop('not_enrolled', 'You are not in this class or department', 403, $who);
}

// The open check is inside the INSERT, so a scan cannot slip in after "finish".
$ins = $pdo->prepare('INSERT IGNORE INTO attendance_records (session_id, person_id, status)
                      SELECT id, ?, qr_status FROM attendance_sessions WHERE id = ? AND qr_status IS NOT NULL');
$ins->execute([$pid, $scan['id']]);
$new = $ins->rowCount() === 1;
$st = $pdo->prepare('SELECT status FROM attendance_records WHERE session_id = ? AND person_id = ?');
$st->execute([$scan['id'], $pid]);
$status = $st->fetchColumn();
if (!$status) $stop('closed', 'Attendance is closed', 409, $who);
unset($_SESSION['checkin']);
Response::json(['result' => $status, 'new' => $new] + $who);
