<?php
// src/Utils/Csrf.php

namespace App\Utils;

class Csrf
{
    public static function ensureSession(string $sessionName = 'CHURCH_EDU_SESSID'): void
    {
        if (\App\Session::$app) return; // the phone app has no cookie session
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name($sessionName);
            session_start([
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
                // Secure on HTTPS (prod) but not plain-HTTP local dev.
                'cookie_secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            ]);
        }
    }

    public static function getToken(): string
    {
        self::ensureSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function validate(string $headerName = 'HTTP_X_CSRF_TOKEN'): bool
    {
        // No cookie was used, so there is nothing a hostile page could ride on.
        if (\App\Session::$app) return !empty($_SESSION['user_id']);
        self::ensureSession();
        $token = $_SERVER[$headerName] ?? '';
        return !empty($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}
