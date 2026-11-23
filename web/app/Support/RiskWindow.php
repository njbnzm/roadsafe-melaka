<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The AI model predicts the chance of another accident within 1, 7 or 30 days.
 * Pages showing risk let the officer pick which window to look at (?window=7).
 */
class RiskWindow
{
    public const OPTIONS = [1 => 'Next 24 hours', 7 => 'Next 7 days', 30 => 'Next 30 days'];
    public const DEFAULT = 30;

    public static function fromRequest(Request $request): int
    {
        $days = (int) $request->query('window', self::DEFAULT);

        return array_key_exists($days, self::OPTIONS) ? $days : self::DEFAULT;
    }

    public static function label(int $days): string
    {
        return self::OPTIONS[$days] ?? "Next {$days} days";
    }
}
