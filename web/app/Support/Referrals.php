<?php

namespace App\Support;

/**
 * When traffic police refer a case to road inspection, the request goes into INSPECTION_SCHEDULE
 * (status Requested) and the reason into the case's INVESTIGATION_LOG as
 * "Referred to road inspection (SCH0012): <note>", written by the referring officer.
 * This reads those log entries back so inspection pages can show the note and who sent it.
 */
class Referrals
{
    public const PREFIX = 'Referred to road inspection';

    public static function findings(string $scheduleId, string $note): string
    {
        return self::PREFIX." ({$scheduleId}): {$note}";
    }

    /** Sets request_note and requested_by on each schedule row that came from a referral. */
    public static function attach(iterable $schedules): void
    {
        $schedules = collect($schedules);
        $caseIds = $schedules->pluck('case_id')->filter()->unique()->values();
        [$logs] = $caseIds->isEmpty() ? [collect()] : Databases::attempt('cases', fn ($db) => $db->table('INVESTIGATION_LOG')
            ->whereIn('case_id', $caseIds)->where('findings', 'like', self::PREFIX.' (%')
            ->get(['findings', 'officer_id']), collect());

        $byId = [];
        foreach ($logs as $log) {
            if (preg_match('/^'.preg_quote(self::PREFIX, '/').' \((\w+)\): (.*)$/s', $log->findings, $m)) {
                $byId[$m[1]] = ['note' => $m[2], 'by' => $log->officer_id];
            }
        }
        foreach ($schedules as $s) {
            $s->request_note = $byId[$s->schedule_id]['note'] ?? null;
            $s->requested_by = $byId[$s->schedule_id]['by'] ?? null;
        }
    }
}
