<?php
// api/person_accounts_lib.php
// Shared account-creation logic used by BOTH the admin users endpoint
// (api/admin/users/index.php) and the staff/dept-head roster endpoint
// (api/staff/roster.php). Creating a person here always makes the canonical
// `users` row and, for teacher/student roles, the linked `people` row plus
// the role profile row, in a single flow. The caller owns the transaction.
//
// Also provides the per-user department-assignment notification writer, so both
// the admin multi-dept flow and the dept-head flow emit an identical row shape
// (target_type='user', target_payload {"user_id": <teacher's users.id>}).

use App\Utils\Password;

// Validation error carrying an HTTP status; callers map it to Response::error.
class PersonAccountError extends \RuntimeException {
    public int $status;
    public function __construct(string $message, int $status = 422) {
        parent::__construct($message);
        $this->status = $status;
    }
}

/** Last 9 digits of a phone, so 0911 22 33 44, +251911223344 and 911223344 are one number. Null if it is not a phone. */
function phone_key(string $phone): ?string {
    $d = preg_replace('/\D/', '', $phone);
    return strlen($d) >= 9 && strlen($d) <= 15 ? substr($d, -9) : null;
}

/** The same rule in SQL. $col is always a column name from our own code. */
function phone_key_sql(string $col): string {
    return "RIGHT(REGEXP_REPLACE($col, '[^0-9]', ''), 9)";
}

/** Trimmed email, or null when empty. Throws if it is not an email or someone else has it. */
function clean_login_email(\PDO $pdo, string $email, int $ownUserId = 0): ?string {
    $email = trim($email);
    if ($email === '') return null;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new PersonAccountError('That email address is not valid', 422);
    $st = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $st->execute([$email, $ownUserId]);
    if ($st->fetch()) throw new PersonAccountError('Email already in use', 409);
    return $email;
}

/**
 * Everyone except students needs a phone or an email to sign in with. A student
 * without either still gets a record, and can sign in once a phone is added.
 */
function assert_can_sign_in(string $role, ?string $email, string $phone): void {
    if ($email === null && $role === 'admin') throw new PersonAccountError('An admin needs an email', 422);
    if ($email !== null || phone_key($phone) !== null) return;
    if (trim($phone) !== '') {
        throw new PersonAccountError('That phone number is not right. Example: +2519 11 22 33 44 / ስልክ ቁጥሩ ትክክል አይደለም። ምሳሌ፡ +2519 11 22 33 44', 422);
    }
    if ($role !== 'student') {
        throw new PersonAccountError('Write a phone number or an email. The person needs one of them to sign in. / እባክዎ ስልክ ቁጥር ወይም ኢሜይል ያስገቡ። ለመግባት ከሁለቱ አንዱ ያስፈልጋል።', 422);
    }
}

/** Call after editing an account, inside the transaction, so an edit cannot lock the person out. */
function assert_user_can_sign_in(\PDO $pdo, int $userId): void {
    $st = $pdo->prepare('SELECT r.name AS role, u.email, p.phone FROM users u JOIN roles r ON r.id = u.role_id
                           LEFT JOIN people p ON p.user_id = u.id WHERE u.id = ? AND u.is_archived = 0');
    $st->execute([$userId]);
    if ($u = $st->fetch()) assert_can_sign_in($u['role'], $u['email'], (string)$u['phone']);
}

/**
 * Create a user account and (for teacher/student) its canonical person + profile.
 * MUST be called inside an open transaction. Throws PersonAccountError on any
 * validation failure (duplicate email, missing name, invalid role, ...).
 *
 * @return array{user_id:int, person_id:?int, profile_id:?int, role:string, password:string, password_generated:bool}
 */
function create_person_account(\PDO $pdo, array $input): array {
    $roleName = trim((string)($input['role'] ?? ''));
    if ($roleName === '') throw new PersonAccountError('role is required', 422);
    $email = clean_login_email($pdo, (string)($input['email'] ?? ''));
    assert_can_sign_in($roleName, $email, (string)($input['phone'] ?? ''));

    $supplied = isset($input['password']) && $input['password'] !== '' ? (string)$input['password'] : null;
    if ($supplied !== null && strlen($supplied) < 8) throw new PersonAccountError('Password must be at least 8 characters', 422);
    $password = $supplied ?? Password::generate(12);
    $dob = trim((string)($input['date_of_birth'] ?? '')) ?: null;
    if ($dob !== null && !valid_date($dob)) throw new PersonAccountError('date_of_birth must be a real date (YYYY-MM-DD)', 422);

    $roleStmt = $pdo->prepare('SELECT id FROM roles WHERE name = ? LIMIT 1');
    $roleStmt->execute([$roleName]);
    $role = $roleStmt->fetch();
    if (!$role) { throw new PersonAccountError('Invalid role', 422); }

    if ($email === null) {
        // No email to compare, so the same name on the same phone is the same person.
        $key = phone_key((string)($input['phone'] ?? ''));
        $name = trim((string)($input['full_name'] ?? '')) ?: trim(trim((string)($input['first_name'] ?? '')) . ' ' . trim((string)($input['last_name'] ?? '')));
        $same = $pdo->prepare("SELECT 1 FROM people p JOIN users u ON u.id = p.user_id AND u.is_archived = 0
                                WHERE u.role_id = ? AND TRIM(CONCAT(p.first_name, ' ', p.last_name)) = ?
                                  AND " . ($key === null ? "COALESCE(p.phone, '') = ?" : phone_key_sql('p.phone') . ' = ?') . ' LIMIT 1');
        $same->execute([(int)$role['id'], preg_replace('/\s+/u', ' ', $name), (string)$key]);
        if ($same->fetch()) throw new PersonAccountError('A person with this name and phone already has an account. / በዚህ ስምና ስልክ ቁጥር የተመዘገበ መለያ ቀድሞ አለ።', 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins = $pdo->prepare('INSERT INTO users (email, password_hash, role_id) VALUES (?, ?, ?)');
    $ins->execute([$email, $hash, (int)$role['id']]);
    $userId = (int)$pdo->lastInsertId();

    $personId = null;
    $profileId = null;

    if ($roleName === 'student') {
        $first = trim((string)($input['first_name'] ?? ''));
        $last  = trim((string)($input['last_name'] ?? ''));
        if ($first === '' || $last === '') { throw new PersonAccountError('first_name and last_name required for student', 422); }
        $guardian = trim((string)($input['guardian_name'] ?? ''));
        $phone    = trim((string)($input['phone'] ?? ''));
        $address  = trim((string)($input['address'] ?? ''));
        $ip = $pdo->prepare('INSERT INTO people (user_id, first_name, last_name, phone, address, date_of_birth) VALUES (?, ?, ?, ?, ?, ?)');
        $ip->execute([$userId, $first, $last, $phone ?: null, $address ?: null, $dob]);
        $personId = (int)$pdo->lastInsertId();
        $is = $pdo->prepare('INSERT INTO students (user_id, person_id, first_name, last_name, guardian_name, phone, address, date_of_birth) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $is->execute([$userId, $personId, $first, $last, $guardian, $phone, $address, $dob]);
        $profileId = (int)$pdo->lastInsertId();
    } elseif ($roleName === 'teacher') {
        $first = trim((string)($input['first_name'] ?? ''));
        $last  = trim((string)($input['last_name'] ?? ''));
        if ($first === '' || $last === '') { throw new PersonAccountError('first_name and last_name required for teacher', 422); }
        $phone = trim((string)($input['phone'] ?? ''));
        $bio   = isset($input['bio']) ? (string)$input['bio'] : null;
        $ip = $pdo->prepare('INSERT INTO people (user_id, first_name, last_name, phone) VALUES (?, ?, ?, ?)');
        $ip->execute([$userId, $first, $last, $phone ?: null]);
        $personId = (int)$pdo->lastInsertId();
        $it = $pdo->prepare('INSERT INTO teachers (user_id, person_id, first_name, last_name, phone, bio) VALUES (?, ?, ?, ?, ?, ?)');
        $it->execute([$userId, $personId, $first, $last, $phone, $bio]);
        $profileId = (int)$pdo->lastInsertId();
    }
    elseif ($roleName === 'parent' || $roleName === 'staff') {
        // Phase 1.1 identity unification: every non-admin login gets a canonical
        // person row. Accepts full_name (split on first space) or first/last.
        $first = trim((string)($input['first_name'] ?? ''));
        $last  = trim((string)($input['last_name'] ?? ''));
        if ($first === '' && trim((string)($input['full_name'] ?? '')) !== '') {
            $parts = preg_split('/\s+/', trim((string)$input['full_name']), 2);
            $first = $parts[0];
            $last  = $parts[1] ?? '';
        }
        if ($first === '') {
            if ($email === null) throw new PersonAccountError('A name is required', 422);
            $first = strstr($email, '@', true);
        }
        $phone = trim((string)($input['phone'] ?? ''));
        $ip = $pdo->prepare('INSERT INTO people (user_id, first_name, last_name, phone) VALUES (?, ?, ?, ?)');
        $ip->execute([$userId, $first, $last, $phone !== '' ? $phone : null]);
        $personId = (int)$pdo->lastInsertId();
    }
    // Admin role: user row only (admins are operators, not tracked members).

    return [
        'user_id'            => $userId,
        'person_id'          => $personId,
        'profile_id'         => $profileId,
        'role'               => $roleName,
        'password'           => $password,
        'password_generated' => $supplied === null,
    ];
}

/** True for a real calendar date in YYYY-MM-DD form (rejects 2026-02-31). */
function valid_date(string $d): bool {
    return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

/**
 * One human can hold a people row plus a student and/or teacher row, each with
 * its own copy of the name and contact details. Call after ANY edit to push the
 * people row (the master copy) into the other two.
 */
function sync_person_profiles(\PDO $pdo, int $personId): void {
    $pdo->prepare('UPDATE students s JOIN people p ON p.id = s.person_id
                      SET s.first_name = p.first_name, s.last_name = p.last_name, s.phone = p.phone,
                          s.address = p.address, s.date_of_birth = p.date_of_birth
                    WHERE p.id = ?')->execute([$personId]);
    $pdo->prepare('UPDATE teachers t JOIN people p ON p.id = t.person_id
                      SET t.first_name = p.first_name, t.last_name = p.last_name, t.phone = p.phone
                    WHERE p.id = ?')->execute([$personId]);
}

/** A student or teacher login is useless without its profile row; create or revive it. */
function ensure_role_profile(\PDO $pdo, int $personId, int $userId, string $role): void {
    $table = ['student' => 'students', 'teacher' => 'teachers'][$role] ?? null;
    if (!$table) return;
    $st = $pdo->prepare("SELECT id FROM $table WHERE person_id = ? OR user_id = ? LIMIT 1");
    $st->execute([$personId, $userId]);
    if ($id = $st->fetchColumn()) {
        $pdo->prepare("UPDATE $table SET user_id = ?, person_id = ?, is_archived = 0, archived_at = NULL WHERE id = ?")
            ->execute([$userId, $personId, $id]);
    } else {
        $pdo->prepare("INSERT INTO $table (user_id, person_id, first_name, last_name) SELECT ?, id, first_name, last_name FROM people WHERE id = ?")
            ->execute([$userId, $personId]);
    }
    sync_person_profiles($pdo, $personId);
}

/** Stops an admin locking themselves or the whole school out. */
function assert_login_removable(\PDO $pdo, int $userId): void {
    if ($userId === (int)($_SESSION['user_id'] ?? 0)) {
        throw new PersonAccountError('You cannot remove or change the role of your own account', 409);
    }
    $st = $pdo->prepare("SELECT (SELECT r.name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.is_archived = 0) = 'admin'
                            AND (SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' AND u.is_archived = 0) < 2");
    $st->execute([$userId]);
    if ($st->fetchColumn()) throw new PersonAccountError('This is the last admin account', 409);
}

/** Rows that belong to a person or login: table => condition on ? (user id) and ? (person id). */
const PERSON_OWNED = [
    'people'                      => '(user_id = ? OR id = ?)',
    'students'                    => '(user_id = ? OR person_id = ?)',
    'teachers'                    => '(user_id = ? OR person_id = ?)',
    'student_guardians'           => '(user_id = ? OR user_id = (SELECT user_id FROM people WHERE id = ?))',
    'student_class_assignments'   => 'student_id IN (SELECT id FROM students WHERE user_id = ? OR person_id = ?)',
    'teacher_subject_assignments' => 'teacher_id IN (SELECT id FROM teachers WHERE user_id = ? OR person_id = ?)',
    'department_memberships'      => 'person_id IN (SELECT id FROM people WHERE user_id = ? OR id = ?)',
    'users'                       => '(id = ? OR id = (SELECT user_id FROM people WHERE id = ?))',
];

/**
 * Archive a human everywhere at once: login, profile, enrolment, teaching and
 * department roles. All rows get the same archived_at, which is how
 * restore_person_account() knows exactly which ones to bring back.
 * Caller owns the transaction. Pass 0 for whichever id is unknown.
 */
function archive_person_account(\PDO $pdo, int $userId, int $personId): void {
    $now = date('Y-m-d H:i:s');
    foreach (PERSON_OWNED as $table => $cond) {
        $pdo->prepare("UPDATE $table SET is_archived = 1, archived_at = ? WHERE is_archived = 0 AND $cond")
            ->execute([$now, $userId, $personId]);
    }
}

/** Undo archive_person_account(). Things archived separately stay archived. */
function restore_person_account(\PDO $pdo, int $userId): void {
    $st = $pdo->prepare('SELECT u.archived_at, p.id AS person_id FROM users u LEFT JOIN people p ON p.user_id = u.id WHERE u.id = ? AND u.is_archived = 1');
    $st->execute([$userId]);
    if (!$row = $st->fetch()) return;
    foreach (PERSON_OWNED as $table => $cond) {
        // IGNORE: a newer active row for the same link wins over the old one.
        $pdo->prepare("UPDATE IGNORE $table SET is_archived = 0, archived_at = NULL WHERE is_archived = 1 AND archived_at = ? AND $cond")
            ->execute([$row['archived_at'], $userId, (int)$row['person_id']]);
    }
    // Accounts archived before this existed used a separate timestamp per table.
    foreach (['users' => 'id', 'people' => 'user_id', 'students' => 'user_id', 'teachers' => 'user_id'] as $table => $col) {
        $pdo->prepare("UPDATE $table SET is_archived = 0, archived_at = NULL WHERE $col = ?")->execute([$userId]);
    }
}

/**
 * Human-friendly bilingual department label, e.g. "Choir & Hymns (መዝሙር ክፍል)".
 */
function department_display_name(array $deptRow): string {
    $name = trim((string)($deptRow['name'] ?? ''));
    $am   = trim((string)($deptRow['name_am'] ?? ''));
    if ($name !== '' && $am !== '') return $name . ' (' . $am . ')';
    return $name !== '' ? $name : $am;
}

/**
 * Write the per-user "you were assigned to department(s)" notification.
 * Row shape (consumed by the teacher portal, Phase C):
 *   target_type   = 'user'
 *   target_payload= {"user_id": <teacher's users.id>}
 *   is_public     = 0
 * One row per assignment operation; when several departments are assigned at
 * once the message lists all of them.
 *
 * @param string[] $deptDisplayNames one bilingual label per department
 * @return int notification id
 */
function notify_department_assignment(
    \PDO $pdo,
    int $targetUserId,
    array $deptDisplayNames,
    int $senderUserId,
    ?int $senderRoleId
): int {
    $labels = array_values(array_filter(array_map('strval', $deptDisplayNames), fn($s) => $s !== ''));
    if (!$labels) { $labels = ['a department']; }
    $joined = implode(', ', $labels);

    if (count($labels) > 1) {
        $title   = 'Department assignment / የክፍል ምደባ';
        $message = 'You were assigned to the following departments: ' . $joined . '.';
    } else {
        $title   = 'Department assignment / የክፍል ምደባ';
        $message = 'You were assigned to the ' . $joined . ' department.';
    }

    require_once __DIR__ . '/notifications_lib.php';
    return notify_user($pdo, $targetUserId, $title, $message, [
        'senderUserId' => $senderUserId,
        'senderRoleId' => $senderRoleId,
    ]);
}
