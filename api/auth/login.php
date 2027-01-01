<?php
// api/auth/login.php

use App\Database;
use App\Utils\Response;
use App\Utils\Csrf;

require_once __DIR__ . '/../../bootstrap.php';

$config = app_config();

Csrf::ensureSession($config['app']['session_name']);
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method Not Allowed', 405);
}

// For login, allow without CSRF to establish session, but require CSRF afterwards
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$email = trim($input['email'] ?? '');
$password = (string)($input['password'] ?? '');

if ($email === '' || $password === '') {
    Response::error('Email and password are required', 422);
}

$db = new Database($config['db']);
$pdo = $db->pdo();

// Slow down password guessing. Failures are counted from the audit log over 15
// minutes: tight per account on one connection, looser per connection because a
// whole school can share one wifi address. There is no limit per account alone:
// it would let a stranger keep the admin locked out.
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$emailKey = crc32(strtolower($email)) & 0x7fffffff; // audit_log.entity_id is an INT
$tries = $pdo->prepare("SELECT COALESCE(SUM(entity_id = ? AND ip_addr = ?), 0) AS here,
                               COALESCE(SUM(ip_addr = ?), 0) AS ip
                          FROM audit_log
                         WHERE action = 'auth.login_failed' AND created_at > NOW() - INTERVAL 15 MINUTE");
$tries->execute([$emailKey, $ip, $ip]);
$t = $tries->fetch();
if ($t['here'] >= 8 || $t['ip'] >= 60) {
    Response::error('Too many tries. Wait 15 minutes and try again. / ብዙ ጊዜ ሞክረዋል። ከ15 ደቂቃ በኋላ እንደገና ይሞክሩ።', 429);
}

$sql = 'SELECT u.id, u.email, u.password_hash, u.role_id, u.is_archived, r.name AS role_name
        FROM users u
        JOIN roles r ON r.id = u.role_id
        WHERE u.email = ? LIMIT 1';
$stmt = $pdo->prepare($sql);
$stmt->execute([$email]);
$user = $stmt->fetch();

// Always run a bcrypt verification, even when the email doesn't exist, so the
// response time can't be used to enumerate which emails have accounts.
$hashToCheck = $user['password_hash'] ?? '$2y$10$usesomesillystringforsaltusesomesillystringforsalti1uGpe';
$passwordOk = password_verify($password, $hashToCheck);
if (!$user || !$passwordOk || (int)$user['is_archived'] === 1) {
    \App\Audit::log('auth.login_failed', 'login', $emailKey, ['email' => mb_substr($email, 0, 190)]);
    Response::error('Invalid credentials', 401);
}

// Regenerate session ID to prevent fixation
session_regenerate_id(true);

$_SESSION['user_id']    = (int)$user['id'];
$_SESSION['user_email'] = $user['email'] ?? '';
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
