<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;

/**
 * Builds the next VARCHAR ID for a table, e.g. RPT0151 after RPT0150.
 *
 * IDs are a 3-letter prefix plus fixed-width digits (4 by default, 7 for the audit log),
 * so within one prefix the highest string is also the highest number.
 */
class NextId
{
    public static function for(ConnectionInterface $db, string $table, string $column, string $prefix, int $width = 4): string
    {
        $last = $db->table($table)->where($column, 'like', $prefix.'%')->max($column);
        $number = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $number, $width, '0', STR_PAD_LEFT);
    }
}
