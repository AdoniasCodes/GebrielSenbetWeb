<?php
// api/admin/people/login.php: grant / manage a login account for a person.
// A person (people row) optionally links to a users row (people.user_id). This
// lets department heads (role 'staff'), and others, actually sign in.
// GET    ?person_id=        → { has_login, email, phone, role }
// POST   { person_id, email? (not needed with a phone), role?, password? }   → creates the login (role default 'staff')
// PUT    { person_id, role?, password? }           → change role / reset password
// DELETE { person_id }                             → revoke login (archives the user; granting again revives it)

use App\Database;
use App\Utils\Response;
use App\Utils\Password;

require_once __DIR__ . '/../_guard.php';
require_once __DIR__ . '/../../person_accounts_lib.php';
require_csrf_for_write();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$config = app_config();
$pdo = (new Database($config['db']))->pdo();

const GRANTABLE_ROLES = ['staff','teacher','parent','admin','student'];

function _role_id(\PDO $pdo, string $name): int {
    $s = $pdo->prepare('SELECT id FROM roles WHERE name=? LIMIT 1');
    $s->execute([$name]);
    $r = $s->fetch();
    if (!$r) Response::error("Role '$name' not provisioned", 500);
    return (int)$r['id'];
}
function _person(\PDO $pdo, int $id): ?array {
    // user_id is the active login; old_user_id a revoked one that can be revived.
    $s = $pdo->prepare('SELECT p.id, p.first_name, p.last_name, p.phone, u.id AS user_id, p.user_id AS old_user_id
                          FROM people p LEFT JOIN users u ON u.id = p.user_id AND u.is_archived = 0
                         WHERE p.id=? AND p.is_archived=0');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

if ($method === 'GET') {
    $personId = (int)($_GET['person_id'] ?? 0);
    if ($personId <= 0) Response::error('person_id is required', 422);
    $p = _person($pdo, $personId);
    if (!$p) Response::error('Person not found', 404);
    if (!$p['user_id']) Response::json(['has_login' => false]);
    $u = $pdo->prepare('SELECT u.email, r.name AS role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_archived=0');
    $u->execute([(int)$p['user_id']]);
    $row = $u->fetch();
    Response::json(['has_login' => (bool)$row, 'email' => $row['email'] ?? null, 'phone' => $p['phone'], 'role' => $row['role'] ?? null]);
}

if ($method === 'POST') {
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
    $personId = (int)($in['person_id'] ?? 0);
    $email = trim((string)($in['email'] ?? ''));
    $role  = trim((string)($in['role'] ?? 'staff'));
    if ($personId <= 0) Response::error('person_id is required', 422);
    if (!in_array($role, GRANTABLE_ROLES, true)) Response::error('Invalid role', 422);
    $p = _person($pdo, $personId);
    if (!$p) Response::error('Person not found', 404);
    if ($p['user_id']) Response::error('This person already has a login', 409);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) Response::error('That email address is not valid', 422);
    try { assert_can_sign_in($role, $email ?: null, (string)$p['phone']); } catch (PersonAccountError $e) { Response::error($e->getMessage(), $e->status); }
    if (!empty($in['password']) && strlen((string)$in['password']) < 8) Response::error('Password must be at least 8 characters', 422);
    $password = isset($in['password']) && $in['password'] !== '' ? (string)$in['password'] : Password::generate(12);

    try {
        $pdo->beginTransaction();
        $dup = $pdo->prepare('SELECT u.id, u.is_archived, p.id AS person_id FROM users u LEFT JOIN people p ON p.user_id = u.id WHERE u.email=? LIMIT 1');
        $dup->execute([$email ?: null]);
        $other = $dup->fetch() ?: null;
        if ($other && ((int)$other['is_archived'] === 0 || ($other['person_id'] !== null && (int)$other['person_id'] !== $personId))) {
            throw new PersonAccountError('Email already in use', 409);
        }
        $uid = (int)($p['old_user_id'] ?: ($other['id'] ?? 0));
        if ($other && (int)$other['id'] !== $uid) throw new PersonAccountError('Email already in use by an archived account', 409);
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($uid) {
            $pdo->prepare('UPDATE users SET email=?, password_hash=?, role_id=?, is_archived=0, archived_at=NULL WHERE id=?')
                ->execute([$email ?: null, $hash, _role_id($pdo, $role), $uid]);
        } else {
            $pdo->prepare('INSERT INTO users (email, password_hash, role_id) VALUES (?,?,?)')->execute([$email ?: null, $hash, _role_id($pdo, $role)]);
            $uid = (int)$pdo->lastInsertId();
        }
        $pdo->prepare('UPDATE people SET user_id=? WHERE id=?')->execute([$uid, $personId]);
        ensure_role_profile($pdo, $personId, $uid, $role);
        $pdo->commit();
        \App\Audit::log('person.login.grant', 'person', $personId, ['role' => $role, 'email' => $email]);
        Response::json(['ok' => true, 'user_id' => $uid, 'generated_password' => $password], 201);
    } catch (PersonAccountError $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        Response::error($e->getMessage(), $e->status);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        Response::error('Failed to grant login', 500);
    }
}

if ($method === 'PUT') {
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
    $personId = (int)($in['person_id'] ?? 0);
    if ($personId <= 0) Response::error('person_id is required', 422);
    $p = _person($pdo, $personId);
    if (!$p || !$p['user_id']) Response::error('This person has no login', 404);
    $uid = (int)$p['user_id'];

    $fields = []; $params = [];
    if (isset($in['role'])) {
        $role = trim((string)$in['role']);
        if (!in_array($role, GRANTABLE_ROLES, true)) Response::error('Invalid role', 422);
        $was = $pdo->prepare('SELECT r.name, u.email FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?');
        $was->execute([$uid]);
        $old = $was->fetch();
        if ($old['name'] !== $role) {
            try { assert_login_removable($pdo, $uid); assert_can_sign_in($role, $old['email'], (string)$p['phone']); } catch (PersonAccountError $e) { Response::error($e->getMessage(), $e->status); }
        }
        $fields[] = 'role_id=?'; $params[] = _role_id($pdo, $role);
    }
    if (!empty($in['password'])) {
        if (strlen((string)$in['password']) < 8) Response::error('Password must be at least 8 characters', 422);
        $fields[] = 'password_hash=?'; $params[] = password_hash((string)$in['password'], PASSWORD_DEFAULT); }
    if (!$fields) Response::error('Nothing to update', 422);
    $params[] = $uid;
    $pdo->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id=?')->execute($params);
    if (isset($role)) ensure_role_profile($pdo, $personId, $uid, $role);
    \App\Audit::log('person.login.update', 'person', $personId);
    Response::json(['ok' => true]);
}

if ($method === 'DELETE') {
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
    $personId = (int)($in['person_id'] ?? 0);
    if ($personId <= 0) Response::error('person_id is required', 422);
    $p = _person($pdo, $personId);
    if (!$p || !$p['user_id']) Response::error('This person has no login', 404);
    $uid = (int)$p['user_id'];
    try { assert_login_removable($pdo, $uid); } catch (PersonAccountError $e) { Response::error($e->getMessage(), $e->status); }
    $pdo->prepare('UPDATE users SET is_archived=1, archived_at=NOW() WHERE id=?')->execute([$uid]);
    \App\Audit::log('person.login.revoke', 'person', $personId);
    Response::json(['ok' => true]);
}

Response::error('Method not allowed', 405);
