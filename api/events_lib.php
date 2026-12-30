<?php
// api/events_lib.php: turn a repeating event into its next real date.

/**
 * Move a repeating event's start (and end) to its next occurrence.
 * Returns null when it has finished for good.
 * shortcut: by_day is free text and is not read; a weekly event repeats on the
 * weekday of its first date. Parse by_day if one event ever needs two weekdays.
 *
 * @param array $e needs start_datetime, end_datetime, is_recurring, freq, interval_num, until_date
 */
function event_next(array $e, ?\DateTimeImmutable $now = null): ?array {
    $now ??= new \DateTimeImmutable();
    $start = new \DateTimeImmutable($e['start_datetime']);
    $length = $e['end_datetime'] ? max(0, strtotime($e['end_datetime']) - $start->getTimestamp()) : 0;
    $at = $start;
    if ((int)$e['is_recurring'] === 1 && !empty($e['freq'])) {
        $n = max(1, (int)$e['interval_num']);
        for ($i = 1; $at->getTimestamp() + $length < $now->getTimestamp(); $i++) {
            if ($e['freq'] === 'weekly') {
                $at = $start->modify('+' . ($i * $n * 7) . ' days');
            } else {
                // Count from the first date so the 31st does not drift to the 28th for good.
                $m = $start->modify('first of this month')->modify('+' . ($i * $n) . ' months');
                $at = $m->setDate((int)$m->format('Y'), (int)$m->format('n'), min((int)$start->format('j'), (int)$m->format('t')));
            }
        }
        if (!empty($e['until_date']) && $at->format('Y-m-d') > $e['until_date']) return null;
    }
    if ($at->getTimestamp() + $length < $now->getTimestamp()) return null;
    $e['start_datetime'] = $at->format('Y-m-d H:i:s');
    if ($e['end_datetime']) $e['end_datetime'] = $at->modify("+$length seconds")->format('Y-m-d H:i:s');
    return $e;
}

/** Approved events still to come, repeating ones on their next date, soonest first. */
function events_upcoming(\PDO $pdo, int $limit, ?int $withinDays = null): array {
    $rows = $pdo->query("SELECT e.id, e.title, e.title_am, e.description, e.description_am,
               e.start_datetime, e.end_datetime, e.location_en, e.location_am, e.image_url, e.is_recurring,
               r.freq, r.interval_num, r.by_day, r.until_date
          FROM events e
          LEFT JOIN event_recurrence_rules r ON r.event_id = e.id
         WHERE e.is_archived = 0 AND e.status = 'approved'
           AND (e.is_recurring = 1 OR COALESCE(e.end_datetime, e.start_datetime) >= NOW())")->fetchAll();
    $rows = array_values(array_filter(array_map('event_next', $rows)));
    if ($withinDays !== null) {
        $max = date('Y-m-d H:i:s', strtotime("+$withinDays days"));
        $rows = array_values(array_filter($rows, static fn($e) => $e['start_datetime'] <= $max));
    }
    usort($rows, static fn($a, $b) => strcmp($a['start_datetime'], $b['start_datetime']));
    return array_slice($rows, 0, $limit);
}

/** Approved events by date ('Y-m-d') between two dates, with every repeat in that time. */
function events_between(\PDO $pdo, string $from, string $to): array {
    $q = $pdo->prepare("SELECT e.id, e.title, e.title_am, e.start_datetime, e.end_datetime, e.location_en, e.location_am, e.is_recurring,
               r.freq, r.interval_num, r.until_date
          FROM events e LEFT JOIN event_recurrence_rules r ON r.event_id = e.id
         WHERE e.is_archived = 0 AND e.status = 'approved' AND e.start_datetime < DATE_ADD(?, INTERVAL 1 DAY)
           AND (e.is_recurring = 1 OR e.start_datetime >= ?)
         ORDER BY e.start_datetime");
    $q->execute([$to, $from]);
    $out = [];
    foreach ($q->fetchAll() as $e) {
        $length = $e['end_datetime'] ? max(0, strtotime($e['end_datetime']) - strtotime($e['start_datetime'])) : 0;
        $at = new \DateTimeImmutable($from . ' 00:00:00');
        while (($n = event_next($e, $at)) && ($day = substr($n['start_datetime'], 0, 10)) <= $to) {
            if ($day >= $from) $out[$day][] = array_intersect_key($n, array_flip(['id', 'title', 'title_am', 'start_datetime', 'location_en', 'location_am']));
            if ((int)$e['is_recurring'] !== 1 || empty($e['freq'])) break;
            $at = (new \DateTimeImmutable($n['start_datetime']))->modify('+' . ($length + 1) . ' seconds');
        }
    }
    return $out;
}
