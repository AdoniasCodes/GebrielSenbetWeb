<?php
// api/auth/logout.php: signs this device out. {"all_phones": true} ends every app key of the account too.

use App\Utils\Response;
use App\Utils\Csrf;

require_once __DIR__ . '/../../bootstrap.php';

$config = app_config();
Csrf::ensureSession($config['app']['session_name']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Method Not Allowed', 405);
}

if (!Csrf::validate($config['app']['csrf_header'])) {
    Response::error('Invalid CSRF token', 403);
}

$allPhones = !empty((json_decode(file_get_contents('php://input'), true) ?: [])['all_phones']);
if (!empty($_SESSION['user_id']) && (\App\Session::$app || $allPhones)) {
    (new \App\Database($config['db']))->pdo()
        ->prepare('DELETE FROM app_keys WHERE ' . ($allPhones ? 'user_id = ?' : 'id = ?'))
        ->execute([$allPhones ? $_SESSION['user_id'] : $_SESSION['app_key_id']]);
}
if (\App\Session::$app) Response::json(['message' => 'Logged out']);

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

Response::json(['message' => 'Logged out']);
