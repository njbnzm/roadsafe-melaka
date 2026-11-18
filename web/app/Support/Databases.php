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
        'users' => 'User Management (MySQL, Exabytes)',
        'reports' => 'Accident Report (SQL Server)',
        'cases' => 'Accident Case (MySQL, Exabytes)',
        'inspections' => 'Road Inspection (PostgreSQL)',
        'enforcement' => 'Traffic Enforcement (PostgreSQL, Ubuntu)',
    ];

    public static function label(?string $connection): string
    {
        return self::LABELS[$connection] ?? ($connection ?: 'a database');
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

            $offline = $e instanceof PDOException || self::isConnectionError($e);

            return [$fallback, self::label($connection).($offline
                ? ' is not reachable right now.'
                : ' answered, but this data could not be read. The table may be missing or out of date; see the log.')];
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
