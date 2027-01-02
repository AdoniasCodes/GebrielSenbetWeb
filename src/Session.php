<?php
// src/Session.php: keeps a login session honest against the users table.

namespace App;

class Session
{
    /** True when this request came from the phone app (X-App-Key header). */
    public static bool $app = false;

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

    /** Signs an app request in from its key. A key that no longer works answers 401 and goes no further. */
    public static function startApp(array $dbConfig, string $key): void
    {
        self::$app = true;
        $_SESSION = [];
        header('Cache-Control: no-store, private');
        if ($key === 'none') return;
        try {
            $pdo = (new Database($dbConfig))->pdo();
            $st = $pdo->prepare(
                "SELECT k.id, k.user_id, k.pw_mark, k.last_used_at < NOW() - INTERVAL 1 DAY AS stale,
                        k.last_used_at > NOW() - INTERVAL 180 DAY AND u.is_archived = 0 AND r.name <> 'admin' AS usable,
                        u.password_hash, u.role_id, r.name AS role_name,
                        COALESCE(u.email, (SELECT TRIM(CONCAT(p.first_name, ' ', p.last_name)) FROM people p WHERE p.user_id = u.id LIMIT 1)) AS label
                   FROM app_keys k JOIN users u ON u.id = k.user_id JOIN roles r ON r.id = u.role_id
                  WHERE k.key_hash = ?"
            );
            $st->execute([hash('sha256', $key)]);
            $k = $st->fetch();
            if ($k && $k['usable'] && hash_equals(self::passwordMark($k['password_hash']), $k['pw_mark'])) {
                if ($k['stale']) $pdo->prepare('UPDATE app_keys SET last_used_at = NOW() WHERE id = ?')->execute([$k['id']]);
                $_SESSION = [
                    'user_id' => (int)$k['user_id'], 'user_email' => $k['label'], 'app_key_id' => (int)$k['id'],
                    'role_id' => (int)$k['role_id'], 'role_name' => $k['role_name'],
                ];
                return;
            }
            if ($k) $pdo->prepare('DELETE FROM app_keys WHERE id = ?')->execute([$k['id']]);
        } catch (\PDOException $e) {
            // A server fault must not look like "signed out", or the app would drop a good key.
            error_log('app key check: ' . $e->getMessage());
            Utils\Response::error('Server error', 500);
        }
        Utils\Response::error('Sign in again / እንደገና ይግቡ', 401, ['code' => 'key_ended']);
    }

    /** Makes a key for the phone that just signed in. Only the hash is stored, so this is the one time it is visible. */
    public static function issueAppKey(\PDO $pdo, int $userId, string $passwordHash): string
    {
        $key = bin2hex(random_bytes(32));
        $pdo->prepare('DELETE FROM app_keys WHERE user_id = ? AND last_used_at < NOW() - INTERVAL 180 DAY')->execute([$userId]);
        $pdo->prepare('INSERT INTO app_keys (user_id, key_hash, pw_mark) VALUES (?, ?, ?)')
            ->execute([$userId, hash('sha256', $key), self::passwordMark($passwordHash)]);
        return $key;
    }
}
