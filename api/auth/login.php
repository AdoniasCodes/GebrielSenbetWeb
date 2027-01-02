<?php
// api/auth/login.php

use App\Database;
use App\Utils\Response;
use App\Utils\Csrf;

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../person_accounts_lib.php';

$config = app_config();

Csrf::ensureSession($config['app']['session_name']);
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method Not Allowed', 405);
}

// For login, allow without CSRF to establish session, but require CSRF afterwards
$input = json_decode(file_get_contents('php://input'), true) ?: [];
// 'login' is a phone or an email; 'email' is the older name for the same field.
$login = trim((string)($input['login'] ?? $input['email'] ?? ''));
$password = (string)($input['password'] ?? '');
$pickedId = (int)($input['user_id'] ?? 0);

if ($login === '' || $password === '') {
    Response::error('Write your phone or email, and your password', 422);
}
$phone = str_contains($login, '@') ? null : phone_key($login);

$db = new Database($config['db']);
$pdo = $db->pdo();

// Slow down password guessing. Failures are counted from the audit log over 15
// minutes: tight per account on one connection, looser per connection because a
// whole school can share one wifi address. There is no limit per account alone:
// it would let a stranger keep the admin locked out.
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$loginKey = crc32($phone ?? strtolower($login)) & 0x7fffffff; // audit_log.entity_id is an INT
$tries = $pdo->prepare("SELECT COALESCE(SUM(entity_id = ? AND ip_addr = ?), 0) AS here,
                               COALESCE(SUM(ip_addr = ?), 0) AS ip
                          FROM audit_log
                         WHERE action = 'auth.login_failed' AND created_at > NOW() - INTERVAL 15 MINUTE");
$tries->execute([$loginKey, $ip, $ip]);
$t = $tries->fetch();
if ($t['here'] >= 8 || $t['ip'] >= 60) {
    Response::error('Too many tries. Wait 15 minutes and try again. / ብዙ ጊዜ ሞክረዋል። ከ15 ደቂቃ በኋላ እንደገና ይሞክሩ።', 429);
}

// A family can share one phone, so a phone may belong to several accounts. The
// password decides which one; names are only shown to someone who knows it.
$st = $pdo->prepare("SELECT u.id, u.email, u.password_hash, u.role_id, r.name AS role_name,
                            COALESCE(NULLIF(TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, ''))), ''),
                                     (SELECT TRIM(CONCAT(s.first_name, ' ', s.last_name)) FROM students s WHERE s.user_id = u.id LIMIT 1),
                                     (SELECT TRIM(CONCAT(t.first_name, ' ', t.last_name)) FROM teachers t WHERE t.user_id = u.id LIMIT 1),
                                     u.email, '') AS name
                       FROM users u
                       JOIN roles r ON r.id = u.role_id
                       LEFT JOIN people p ON p.user_id = u.id
                      WHERE u.is_archived = 0 AND " . ($phone === null ? 'u.email = ?' : phone_key_sql('p.phone') . ' = ?') . '
                      ORDER BY u.id LIMIT 30');
$st->execute([$phone ?? $login]);
$found = $st->fetchAll();
$matches = array_values(array_filter($found, fn($u) => password_verify($password, $u['password_hash'])));

// Do the same amount of work whether or not an account exists, so the response
// time does not tell a stranger which emails and phones are registered.
for ($i = count($found); $i < ($phone === null ? 1 : 6); $i++) {
    password_hash($password, PASSWORD_DEFAULT); // costs the same as checking a real one
}
if ($pickedId) $matches = array_values(array_filter($matches, fn($u) => (int)$u['id'] === $pickedId));
if (!$matches) {
    \App\Audit::log('auth.login_failed', 'login', $loginKey, ['login' => mb_substr($login, 0, 190)]);
    Response::error('Invalid credentials', 401);
}
if (count($matches) > 1) {
    // Not signed in yet: the page asks who it is and sends the same details with user_id.
    Response::json(['choose' => array_map(fn($u) => ['user_id' => (int)$u['id'], 'name' => $u['name'], 'role' => $u['role_name']], $matches)]);
}
$user = $matches[0];

if (\App\Session::$app) {
    // Admin work stays on the website: a lost phone must not hold a long-lived admin key.
    if ($user['role_name'] === 'admin') Response::error('Admins sign in on the website / አስተዳዳሪዎች በድረ ገጹ ይግቡ', 403);
    Response::json([
        'key'     => \App\Session::issueAppKey($pdo, (int)$user['id'], $user['password_hash']),
        'user_id' => (int)$user['id'],
        'name'    => $user['name'],
        'role'    => $user['role_name'],
    ]);
}

// Regenerate session ID to prevent fixation
session_regenerate_id(true);

$_SESSION['user_id']    = (int)$user['id'];
$_SESSION['user_email'] = $user['email'] ?? $user['name']; // shown in the page header
$_SESSION['role_id']    = (int)$user['role_id'];
$_SESSION['role_name']  = $user['role_name'];
$_SESSION['pw_mark']    = \App\Session::passwordMark($user['password_hash']);

$csrf = Csrf::getToken();

Response::json([
    'message' => 'Logged in',
    'role' => $user['role_name'],
    'csrf_token' => $csrf,
    // A QR scan made before signing in is finished on the check-in page.
    'next' => $user['role_name'] === 'student' && ($_SESSION['checkin']['until'] ?? 0) > time() ? '/checkin.php' : null,
]);
