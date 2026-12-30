<?php
// src/Session.php: keeps a login session honest against the users table.

namespace App;

class Session
{
    /** Changes whenever the password hash changes, so a reset ends old sessions. */
    public static function passwordMark(string $passwordHash): string
    {
        return substr(hash('sha256', $passwordHash), 0, 16);
    }

    /** Drops the login if the account was archived or its password changed; follows role changes. */
    public static function refresh(array $dbConfig): void
    {
        if (empty($_SESSION['user_id'])) return;
        $st = (new Database($dbConfig))->pdo()->prepare(
            'SELECT u.password_hash, u.role_id, r.name AS role_name
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.id = ? AND u.is_archived = 0'
        );
        $st->execute([(int)$_SESSION['user_id']]);
        $u = $st->fetch();
        if (!$u || !hash_equals(self::passwordMark($u['password_hash']), (string)($_SESSION['pw_mark'] ?? ''))) {
            $_SESSION = [];
            return;
        }
        $_SESSION['role_id']   = (int)$u['role_id'];
        $_SESSION['role_name'] = $u['role_name'];
    }
}
