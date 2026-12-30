<?php
// api/church_calendar_lib.php: Ethiopian Orthodox feasts and fasts, worked out for any year.
// Movable days follow Bahire Hasab (the church's own way of finding Fasika). Ported from
// Mesaria (app/src/core/eotc), which was checked against the published dates for 2023-2028.
// Feasts live in the `holidays` table: `rule` says how to find the date, so nothing needs
// updating by hand. Days are handled as Julian Day Numbers (JDN). Weekdays: 0 = Monday.

require_once __DIR__ . '/events_lib.php';

/** Days after the first day of the Nineveh fast. */
const CHURCH_MOVABLE = [
    'nineveh' => 0, 'abiy_tsom' => 14, 'debre_zeit' => 41, 'hosanna' => 62, 'siklet' => 67, 'fasika' => 69,
    'rikbe_kahnat' => 93, 'erget' => 108, 'paraclete' => 118, 'tsome_hawariat' => 119,
];

const CHURCH_FASTS = [
    'nineveh'  => ['Fast of Nineveh', 'ጾመ ነነዌ'],
    'abiy'     => ['Great Lent (Abiy Tsom)', 'ዐቢይ ጾም (ሁዳዴ)'],
    'hawariat' => ["Apostles' Fast", 'ጾመ ሐዋርያት'],
    'filseta'  => ['Fast of Filseta', 'ጾመ ፍልሰታ'],
    'nebiyat'  => ["Prophets' Fast (Advent)", 'ጾመ ነቢያት'],
    'gehad'    => ['Fast of the eve (Gehad)', 'ጾመ ገሃድ'],
    'weekly'   => ['Wednesday and Friday fast', 'የረቡዕና የዓርብ ጾም'],
];

/** The name each day of the month carries, every month. */
const CHURCH_DAY_NAMES = [
    1 => ['Lideta Mariam', 'ልደታ ማርያም'], ['Abba Guba', 'አባ ጉባ'], ['Beata Mariam', 'በዓታ ለማርያም'],
    ['John, Son of Thunder', 'ዮሐንስ ወልደ ነጎድጓድ'], ['Gebre Menfes Kidus', 'ገብረ መንፈስ ቅዱስ'], ['Iyesus', 'ኢየሱስ'],
    ['Holy Trinity', 'ሥላሴ'], ['The Four Living Creatures', 'አርባዕቱ እንስሳ'], ['Thomas the Apostle', 'ሐዋርያው ቶማስ'],
    ['Holy Cross', 'መስቀለ ክርስቶስ'], ['Saint Hanna', 'ሐና'], ['Saint Michael', 'ቅዱስ ሚካኤል'],
    ['God the Father', 'እግዚአብሔር አብ'], ['Abune Aregawi', 'አቡነ አረጋዊ'], ['Kirkos and Iyeluta', 'ቂርቆስና ኢየሉጣ'],
    ['Kidane Mihret', 'ኪዳነ ምሕረት'], ['Saint Stephen', 'ቅዱስ እስጢፋኖስ'], ['Abune Ewostatewos', 'አቡነ ኤዎስጣቴዎስ'],
    ['Saint Gabriel', 'ቅዱስ ገብርኤል'], ['Hintsete Betekristian', 'ሕንፀተ ቤተ ክርስቲያን'], ['Saint Mary', 'ቅድስት ድንግል ማርያም'],
    ['Saint Uriel', 'ቅዱስ ዑራኤል'], ['Saint George', 'ቅዱስ ጊዮርጊስ'], ['Abune Tekle Haymanot', 'አቡነ ተክለ ሃይማኖት'],
    ['Saint Merkorios', 'ቅዱስ መርቆሬዎስ'], ['Joseph', 'አረጋዊው ዮሴፍ'], ['Medhane Alem', 'መድኃኔ ዓለም'],
    ['Amanuel', 'አማኑኤል'], ['Bale Wold', 'በዓለ ወልድ'], ['Saint Mark', 'ቅዱስ ማርቆስ'],
];

function ec_to_jdn(int $y, int $m, int $d): int {
    return 1723856 + 365 * $y + intdiv($y, 4) + 30 * ($m - 1) + $d - 1;
}
/** @return array{year:int,month:int,day:int} */
function jdn_to_ec(int $jdn): array {
    $y = intdiv(4 * ($jdn - 1724221) + 1463, 1461);
    $n = $jdn - ec_to_jdn($y, 1, 1);
    return ['year' => $y, 'month' => intdiv($n, 30) + 1, 'day' => $n % 30 + 1];
}
function jdn_to_date(int $jdn): string { return gmdate('Y-m-d', ($jdn - 2440588) * 86400); }
function date_to_jdn(string $ymd): int { return intdiv(strtotime(substr($ymd, 0, 10) . ' 00:00:00 UTC'), 86400) + 2440588; }
function ec_month_days(int $y, int $m): int { return $m < 13 ? 30 : ($y % 4 === 3 ? 6 : 5); }

/** First day of the Nineveh fast in Ethiopian year $y. Every movable day counts from it. */
function church_nineveh(int $y): int {
    $medeb = (5500 + $y) % 19;
    $wenber = $medeb === 0 ? 18 : $medeb - 1;
    $metqe = ($wenber * 19) % 30 ?: 30;
    $weekday = ec_to_jdn($y, $metqe > 14 ? 1 : 2, $metqe) % 7;
    $sum = $metqe + [6, 5, 4, 3, 2, 8, 7][$weekday];
    return ec_to_jdn($y, ($metqe > 14 ? 5 : 6) + ($sum > 30 ? 1 : 0), $sum > 30 ? $sum - 30 : $sum);
}
/** Genna is Tahsas 29, or 28 in the year after an Ethiopian leap year: always 7 January. */
function church_genna(int $y): int { return ec_to_jdn($y, 4, $y % 4 === 0 ? 28 : 29); }

/** The day a rule falls on in Ethiopian year $y. Rules: 'fixed:MM-DD', 'genna', or a movable id. */
function church_rule_jdn(string $rule, int $y): ?int {
    if ($rule === 'genna') return church_genna($y);
    if (isset(CHURCH_MOVABLE[$rule])) return church_nineveh($y) + CHURCH_MOVABLE[$rule];
    if (!preg_match('/^fixed:(\d\d)-(\d\d)$/', $rule, $m)) return null;
    $month = (int)$m[1];
    if ($month < 1 || $month > 13) return null;
    return ec_to_jdn($y, $month, min((int)$m[2], ec_month_days($y, $month))); // Pagume 6 falls on 5 in most years
}

/** The fast on a day, with which day of it this is, or null. */
function church_fast(int $jdn): ?array {
    $y = jdn_to_ec($jdn)['year'];
    $n = church_nineveh($y); $fasika = $n + 69; $genna = church_genna($y); $timket = ec_to_jdn($y, 5, 11);
    $long = [
        'nineveh'  => [$n, $n + 2],
        'abiy'     => [$n + 14, $fasika - 1],
        'hawariat' => [$n + 119, ec_to_jdn($y, 11, 4)],
        'filseta'  => [ec_to_jdn($y, 12, 1), ec_to_jdn($y, 12, 15)],
        'nebiyat'  => [ec_to_jdn($y, 3, 15), $genna - 1],
    ];
    foreach ($long as $id => [$a, $b]) {
        if ($jdn >= $a && $jdn <= $b) return church_fast_row($id, $jdn - $a + 1, $b - $a + 1);
    }
    if ($jdn === $timket - 1) return church_fast_row('gehad', 1, 1);
    // No Wednesday or Friday fast in the 50 days after Fasika, or on Genna and Timket.
    $wedOrFri = in_array($jdn % 7, [2, 4], true);
    if ($wedOrFri && !($jdn >= $fasika && $jdn <= $n + 118) && $jdn !== $genna && $jdn !== $timket) return church_fast_row('weekly', 1, 1);
    return null;
}
function church_fast_row(string $id, int $day, int $days): array {
    return ['id' => $id, 'name' => CHURCH_FASTS[$id][0], 'name_am' => CHURCH_FASTS[$id][1], 'day' => $day, 'days' => $days];
}

/** The day a holidays row falls on in Ethiopian year $y, or null when it has none that year. */
function church_holiday_jdn(array $h, int $y): ?int {
    if (!empty($h['rule'])) return church_rule_jdn($h['rule'], $y);
    if (empty($h['holiday_date'])) return null;
    $jdn = date_to_jdn($h['holiday_date']); $ec = jdn_to_ec($jdn);
    if ((int)$h['is_recurring_annually'] === 1) return church_rule_jdn(sprintf('fixed:%02d-%02d', $ec['month'], $ec['day']), $y);
    return $ec['year'] === $y ? $jdn : null;
}
/** The next day a holidays row falls on, from $from onwards. */
function church_holiday_next(array $h, int $from): ?int {
    $y = jdn_to_ec($from)['year'];
    foreach ([$y, $y + 1] as $year) {
        $j = church_holiday_jdn($h, $year);
        if ($j !== null && $j >= $from) return $j;
    }
    return null;
}

/** Everything shown on each day from $from to $to, both included. */
function church_days(\PDO $pdo, int $from, int $to): array {
    $feasts = [];
    foreach ($pdo->query('SELECT id, name, name_am, rule, holiday_date, is_recurring_annually, scale, description FROM holidays WHERE is_archived = 0 ORDER BY scale, id') as $h) {
        for ($y = jdn_to_ec($from)['year']; $y <= jdn_to_ec($to)['year']; $y++) {
            $j = church_holiday_jdn($h, $y);
            if ($j !== null) $feasts[$j][] = ['id' => (int)$h['id'], 'name' => $h['name'], 'name_am' => $h['name_am'], 'major' => $h['scale'] === 'major', 'description' => $h['description']];
        }
    }
    $events = events_between($pdo, jdn_to_date($from), jdn_to_date($to));
    $days = [];
    for ($j = $from; $j <= $to; $j++) {
        $ec = jdn_to_ec($j); $date = jdn_to_date($j);
        $name = $ec['month'] < 13 ? CHURCH_DAY_NAMES[$ec['day']] : null;
        $days[] = [
            'date' => $date, 'ec' => $ec, 'weekday' => $j % 7,
            'day_name' => $name[0] ?? null, 'day_name_am' => $name[1] ?? null,
            'fast' => church_fast($j), 'feasts' => $feasts[$j] ?? [], 'events' => $events[$date] ?? [],
        ];
    }
    return $days;
}
