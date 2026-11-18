<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;

/**
 * Builds the next VARCHAR ID for a table, e.g. RPT0151 after RPT0150.
 *
 * IDs are a 3-letter prefix plus 4 digits, so within one prefix the highest string
 * is also the highest number. Past 9999 the width would grow and this ordering breaks.
 */
class NextId
{
    public static function for(ConnectionInterface $db, string $table, string $column, string $prefix): string
    {
        $last = $db->table($table)->where($column, 'like', $prefix.'%')->max($column);
        $number = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
