<?php

namespace App\Support;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;

/**
 * Names for the five member databases, and a way to read from one without
 * letting a single offline database take down a whole page.
 *
 * Table names: the schema scripts write them in capitals without quotes. MySQL and SQL Server keep them
 * that way, but PostgreSQL stores them in lowercase, and Laravel quotes names in queries. So code that
 * queries the 'inspections' or 'enforcement' connections must use lowercase names, e.g. 'hazard_record'.
 */
class Databases
{
    public const LABELS = [
        'users' => 'Accounts',
        'reports' => 'Accident reports',
        'cases' => 'Accident cases',
        'inspections' => 'Road inspections',
        'enforcement' => 'Traffic enforcement',
    ];

    public static function label(?string $connection): string
    {
        return self::LABELS[$connection] ?? ($connection ?: 'This data');
    }

    /**
     * Run $read against one connection. Returns [result, null] on success,
     * or [$fallback, 'message'] when that database cannot be reached.
     */
    public static function attempt(string $connection, Closure $read, mixed $fallback = null): array
    {
        try {
            return [$read(DB::connection($connection)), null];
        } catch (QueryException|PDOException $e) {
            Log::warning("RoadSafe: {$connection} query failed", ['error' => $e->getMessage()]);

            return [$fallback, self::label($connection)." can't be loaded right now."];
        }
    }

    public static function isConnectionError(QueryException $e): bool
    {
        $message = strtolower($e->getMessage());

        foreach (['connection refused', 'timed out', 'could not connect', 'no connection could be made',
            'login timeout', 'tcp provider', 'getaddrinfo', 'name or service not known', 'server has gone away',
            'access denied', 'password authentication failed', 'login failed'] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }
}
