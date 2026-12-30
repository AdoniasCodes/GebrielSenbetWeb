<?php
// api/events/index.php: public read-only feed of upcoming events (no auth required)

use App\Database;
use App\Utils\Response;

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../events_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') Response::error('Method not allowed', 405);

$limit = max(1, min(50, (int)($_GET['limit'] ?? 10)));
$config = app_config();
$db = new Database($config['db']);
$pdo = $db->pdo();

Response::json(['data' => events_upcoming($pdo, $limit)]);
