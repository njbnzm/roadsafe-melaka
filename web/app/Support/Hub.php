<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The website's side of the group Hub API (the lecturer's Live Query Kit, see hub/ in the repo).
 *
 * The Accident Report (SQL Server), Road Inspection and Traffic Enforcement (PostgreSQL) databases sit on
 * members' laptops. The website on Exabytes cannot reach them, so it calls the Hub API on the Host laptop
 * through an ngrok tunnel, and the Hub runs the named query from hub/queries.py on that database.
 * The two MySQL databases (Users, Cases) are on the Exabytes server itself and are read directly.
 *
 * Every value is sent as text. The Hub refuses empty values, so null travels as Hub::NULL and the SQL
 * turns it back into NULL with NULLIF(?, '__null__').
 */
class Hub
{
    public const SOURCES = ['reports', 'inspections', 'enforcement'];
    public const NULL = '__null__';
    public const ALL = 'all';

    /** Rows from one named SELECT, as objects (like Laravel's query builder returns). */
    public static function rows(string $source, string $query, array $params = []): Collection
    {
        $json = self::call('GET', "/api/{$source}/query/{$query}", $source, $params);

        return collect($json['rows'] ?? [])->map(fn ($row) => (object) $row);
    }

    public static function first(string $source, string $query, array $params = []): ?object
    {
        return self::rows($source, $query, $params)->first();
    }

    /** The first column of the first row, e.g. a COUNT(*) or MAX(id). */
    public static function value(string $source, string $query, array $params = []): mixed
    {
        $row = self::first($source, $query, $params);

        return $row ? array_values((array) $row)[0] : null;
    }

    /** One named INSERT / UPDATE / DELETE. Returns the number of rows changed. */
    public static function run(string $source, string $action, array $params = []): int
    {
        $json = self::call('POST', "/api/{$source}/action/{$action}", $source, $params);

        return (int) ($json['affected'] ?? 0);
    }

    /**
     * Next prefixed ID, e.g. RPT0151. $query returns the highest existing ID for that table.
     * The Hub runs one statement per call, so two people saving at the same instant could pick the same ID;
     * the insert then fails on the primary key and the page asks them to try again.
     */
    public static function nextId(string $source, string $query, string $prefix, int $width = 4): string
    {
        $last = self::value($source, $query);
        $number = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $number, $width, '0', STR_PAD_LEFT);
    }

    /**
     * A page of rows for a list: $listQuery takes the filters plus `offset` and `end` (rows offset+1 to end,
     * numbered with ROW_NUMBER), $countQuery takes the same filters and returns the total.
     */
    public static function page(string $source, string $listQuery, string $countQuery, array $params, int $perPage = 15): LengthAwarePaginator
    {
        $page = max(1, (int) request()->query('page', 1));
        $total = (int) self::value($source, $countQuery, $params);
        $offset = ($page - 1) * $perPage;
        $rows = $total ? self::rows($source, $listQuery, $params + ['offset' => $offset, 'end' => $offset + $perPage]) : collect();

        return new LengthAwarePaginator($rows, $total, $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    /**
     * Like Databases::attempt: run $read, and if the Hub or that database is offline return
     * [$fallback, message] so the rest of the page still works.
     */
    public static function attempt(string $source, Closure $read, mixed $fallback = null): array
    {
        try {
            return [$read(), null];
        } catch (HubException $e) {
            return [$fallback, Databases::label($e->source ?: $source)." can't be loaded right now."];
        }
    }

    /** Status of every laptop database (the Hub's /health). Never throws. */
    public static function health(): array
    {
        try {
            $response = self::client()->get(self::url('/health'));

            return $response->successful() ? ['ok' => true] + $response->json() : ['ok' => false, 'error' => 'HTTP '.$response->status()];
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => 'The Host laptop or its tunnel is offline.'];
        }
    }

    /**
     * The same query name on every laptop database at once (the kit's federated query).
     * Rows are merged and tagged with _source (the database's label in the Hub's .env).
     */
    public static function federated(string $query): Collection
    {
        $json = self::call('GET', "/api/federated/{$query}", 'reports', []);

        return collect($json['rows'] ?? [])->map(fn ($row) => (object) $row);
    }

    /** IDs as one comma-separated value, for the "in this list" queries (the Hub has no array parameters). */
    public static function list(iterable $ids): string
    {
        $ids = collect($ids)->filter()->unique()->map(fn ($id) => str_replace(',', '', (string) $id))->implode(',');

        return $ids === '' ? self::NULL : $ids;
    }

    /** A LIKE pattern for a search box, or one that matches everything. */
    public static function like(?string $search): string
    {
        $search = trim((string) $search);

        return $search === '' ? '%' : '%'.str_replace(['%', '_'], '', $search).'%';
    }

    private static function call(string $method, string $path, string $source, array $params): array
    {
        $params = array_map(fn ($v) => self::text($v), $params);
        try {
            $response = $method === 'GET'
                ? self::client()->get(self::url($path), $params)
                : self::client()->post(self::url($path), $params);
        } catch (ConnectionException $e) {
            Log::warning("RoadSafe Hub: {$path} unreachable", ['error' => $e->getMessage()]);
            throw new HubException($source, 'The Host laptop or its tunnel is offline.');
        }

        if (! $response->successful()) {
            $detail = $response->json('detail') ?? $response->body();
            Log::warning("RoadSafe Hub: {$path} failed", ['status' => $response->status(), 'detail' => $detail]);
            throw new HubException($source, is_string($detail) ? $detail : json_encode($detail), $response->status());
        }

        return $response->json() ?? [];
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '' => self::NULL,
            is_bool($value) => $value ? '1' : '0',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => (string) $value,
        };
    }

    private static function client()
    {
        return Http::withHeaders([
            'X-API-Key' => (string) config('services.hub.key'),
            'Accept' => 'application/json',
            'ngrok-skip-browser-warning' => '1',
        ])->connectTimeout(5)->timeout((int) config('services.hub.timeout', 15))->asJson();
    }

    private static function url(string $path): string
    {
        return rtrim((string) config('services.hub.url'), '/').$path;
    }
}
