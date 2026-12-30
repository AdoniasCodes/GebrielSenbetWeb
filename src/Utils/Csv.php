<?php
// src/Utils/Csv.php: one place for CSV rules.

namespace App\Utils;

class Csv
{
    /** Write a row. Text a spreadsheet would run as a formula gets a leading quote; numbers and phones do not. */
    public static function write($out, array $row): void
    {
        $row = array_map(static function ($v) {
            $v = (string)$v;
            return preg_match('/^[=+\-@\t\r]/', $v) && !preg_match('/^[+-]?[\d\s.]+$/', $v) ? "'" . $v : $v;
        }, $row);
        fputcsv($out, $row, ',', '"', '');
    }

    /** @return array|false */
    public static function read($in)
    {
        return fgetcsv($in, null, ',', '"', '');
    }
}
