<?php
// api/calendar/index.php: public church calendar (feasts, fasts, day names, school events).
// GET ?year=2019&month=4   one Ethiopian month (default: this month)
// GET ?summary=1           today, and what is coming in the next 60 days

use App\Database;
use App\Utils\Response;

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../church_calendar_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') Response::error('Method not allowed', 405);
$pdo = (new Database(app_config()['db']))->pdo();
$today = date_to_jdn(date('Y-m-d'));

if (!empty($_GET['summary'])) {
    $days = church_days($pdo, $today, $today + 60);
    $next = [];
    foreach ($days as $i => $d) {
        if ($i === 0) continue;
        $f = $d['fast'];
        if ($f && $f['day'] === 1 && $f['days'] > 1) $next[] = ['type' => 'fast', 'name' => $f['name'], 'name_am' => $f['name_am'], 'major' => true, 'date' => $d['date'], 'days_away' => $i];
        foreach ($d['feasts'] as $x) $next[] = ['type' => 'feast', 'name' => $x['name'], 'name_am' => $x['name_am'], 'major' => $x['major'], 'date' => $d['date'], 'days_away' => $i];
    }
    Response::json(['data' => ['today' => $days[0], 'next' => array_slice($next, 0, 6)]]);
}

$now = jdn_to_ec($today);
$y = (int)($_GET['year'] ?? $now['year']);
$m = (int)($_GET['month'] ?? $now['month']);
if ($y < 1950 || $y > 2150 || $m < 1 || $m > 13) Response::error('Not a month in the calendar / ወሩ ትክክል አይደለም', 422);
$from = ec_to_jdn($y, $m, 1);
Response::json(['data' => ['year' => $y, 'month' => $m, 'today' => date('Y-m-d'), 'days' => church_days($pdo, $from, $from + ec_month_days($y, $m) - 1)]]);
