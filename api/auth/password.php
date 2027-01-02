<?php
// api/auth/password.php: any signed-in user changes their own password.

use App\Database;
use App\Utils\Response;

require_once __DIR__ . '/../../bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)) Response::error('Method not allowed', 405);
if (empty($_SESSION['user_id'])) Response::error('Not authenticated', 401);
if (!\App\Utils\Csrf::validate(app_config()['app']['csrf_header'])) Response::error('Invalid CSRF token', 403);

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$current = (string)($input['current_password'] ?? '');
$next    = (string)($input['new_password'] ?? '');

if ($current === '' || $next === '') Response::error('current_password and new_password are required', 422);
if (strlen($next) < 8) Response::error('New password must be at least 8 characters', 422);

$config = app_config();
$db = new Database($config['db']);
$pdo = $db->pdo();

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) Response::error('Not authenticated', 401);

$stmt = $pdo->prepare("SELECT id, password_hash FROM users WHERE id=? LIMIT 1");
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user) Response::error('User not found', 404);

if (!password_verify($current, $user['password_hash'])) {
    Response::error('Current password is incorrect', 403);
}

$newHash = password_hash($next, PASSWORD_DEFAULT);
$pdo->beginTransaction(); // another request must not see the new password with the old key mark
$upd = $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?");
$upd->execute([$newHash, $userId]);
// Keep this device signed in; every other one has to sign in again.
if (\App\Session::$app) {
    $pdo->prepare('UPDATE app_keys SET pw_mark = ? WHERE id = ?')->execute([\App\Session::passwordMark($newHash), $_SESSION['app_key_id']]);
} else {
    $_SESSION['pw_mark'] = \App\Session::passwordMark($newHash);
}
$pdo->commit();

\App\Audit::log('settings.password_change', 'user', $userId);
Response::json(['ok' => true]);
