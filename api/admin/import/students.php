<?php
// api/admin/import/students.php: CSV import of students.
// Expects multipart/form-data with field "file" (CSV).
// CSV header (first row), case-insensitive, columns supported: first_name, last_name, email, phone, guardian_name, date_of_birth, address
// A student needs a phone or an email to sign in; neither is required for the record.
// Skips rows where the email, or the same name and phone, already exists. Generates a password per new student and returns the list.

use App\Database;
use App\Utils\Csv;
use App\Utils\Response;

require_once __DIR__ . '/../_guard.php';
require_once __DIR__ . '/../../person_accounts_lib.php';
require_csrf_for_write();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') Response::error('Method not allowed', 405);
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) Response::error('No file uploaded', 400);
if ($_FILES['file']['size'] > 2 * 1024 * 1024) Response::error('File too large (max 2 MB)', 413);

$config = app_config();
$db = new Database($config['db']);
$pdo = $db->pdo();

$fp = fopen($_FILES['file']['tmp_name'], 'r');
if (!$fp) Response::error('Could not read file', 500);

// Skip a UTF-8 BOM if present
if (fread($fp, 3) !== "\xEF\xBB\xBF") rewind($fp);

$header = Csv::read($fp);
if (!$header) { fclose($fp); Response::error('CSV is empty', 422); }
$header = array_map(function ($h) { return strtolower(trim($h)); }, $header);
$idx = array_flip($header);
if (!isset($idx['first_name']) || !isset($idx['last_name'])) {
    fclose($fp);
    Response::error('CSV must include first_name and last_name columns', 422);
}

$created = []; $skipped = []; $errors = [];
$line = 1;
while (($cells = Csv::read($fp)) !== false) {
    $line++;
    $get = function ($k) use ($cells, $idx) { return isset($idx[$k]) && isset($cells[$idx[$k]]) ? trim($cells[$idx[$k]]) : ''; };
    $first = $get('first_name');
    $last  = $get('last_name');
    $email = $get('email');
    $who = $email ?: trim("$first $last");
    if ($first === '' || $last === '') { $errors[] = "Line $line: missing required field"; continue; }

    try {
        $pdo->beginTransaction();
        // Same path as the admin form, so an imported student gets a people row and
        // can be marked present, join a department and appear in reports.
        $acct = create_person_account($pdo, [
            'role' => 'student', 'email' => $email, 'first_name' => $first, 'last_name' => $last,
            'guardian_name' => $get('guardian_name'), 'phone' => $get('phone'),
            'address' => $get('address'), 'date_of_birth' => $get('date_of_birth'),
        ]);
        $pdo->commit();
        $created[] = ['email' => $email, 'phone' => $get('phone'), 'first_name' => $first, 'last_name' => $last, 'password' => $acct['password']];
    } catch (PersonAccountError $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->status === 409) $skipped[] = $who;
        else $errors[] = "Line $line: " . $e->getMessage() . " ($who)";
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $errors[] = "Line $line: failed to create ($who)";
    }
}
fclose($fp);
\App\Audit::log('student.import', null, null, ['created' => count($created), 'skipped' => count($skipped), 'errors' => count($errors)]);

Response::json([
    'ok' => true,
    'created_count' => count($created),
    'skipped_count' => count($skipped),
    'error_count'   => count($errors),
    'created'       => $created,   // includes generated passwords, admin must save these
    'skipped'       => $skipped,
    'errors'        => $errors,
]);
