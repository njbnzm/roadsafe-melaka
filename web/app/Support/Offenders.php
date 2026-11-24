<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * A violation's offender is a person in the Case database (INVOLVED_PERSON), found by identity_id.
 * People stopped on patrol are stored there too, with no case. This fills in each violation's
 * offender_name and vehicle_plate from that table, or leaves the ID if the Case database is offline.
 */
class Offenders
{
    /** @param iterable<object> $violations rows with an identity_id */
    public static function attach(iterable $violations): void
    {
        $violations = collect($violations);
        $ids = $violations->pluck('identity_id')->filter()->unique()->values();
        [$people] = $ids->isEmpty() ? [collect()] : Databases::attempt('cases', fn ($db) => $db->table('INVOLVED_PERSON')
            ->whereIn('identity_id', $ids)->get(['identity_id', 'full_name', 'vehicle_plate_number_id'])->keyBy('identity_id'), collect());

        foreach ($violations as $v) {
            $person = $people[$v->identity_id] ?? null;
            $v->offender_name = $person->full_name ?? $v->identity_id;
            $v->vehicle_plate = $person->vehicle_plate_number_id ?? null;
        }
    }

    /** identity_ids whose name or plate contains $search, for the violation list search. */
    public static function matching(string $search): Collection
    {
        [$ids] = Databases::attempt('cases', fn ($db) => $db->table('INVOLVED_PERSON')
            ->where(fn ($q) => $q->where('full_name', 'like', "%{$search}%")->orWhere('vehicle_plate_number_id', 'like', "%{$search}%"))
            ->pluck('identity_id'), collect());

        return $ids;
    }
}
