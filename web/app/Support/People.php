<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Turns user IDs stored in other databases into names from the User database.
 * If the User database is offline, the IDs are shown as they are.
 */
class People
{
    /** @return Collection<string, string> user_id => full_name */
    public static function names(iterable $ids): Collection
    {
        $ids = collect($ids)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        [$names] = Databases::attempt('users', fn ($db) => $db->table('USERS')
            ->whereIn('user_id', $ids)
            ->pluck('full_name', 'user_id'), collect());

        return $names;
    }
}
