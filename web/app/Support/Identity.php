<?php

namespace App\Support;

use Closure;

/**
 * Rules for the personal details people type: MyKad numbers, email domains, names.
 */
class Identity
{
    /** Email providers the public can sign up with. Schools and government (.edu.my, .gov.my) are also allowed. */
    public const EMAIL_DOMAINS = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.com.my', 'ymail.com', 'outlook.com', 'hotmail.com',
        'hotmail.my', 'live.com', 'live.com.my', 'msn.com', 'icloud.com', 'me.com', 'proton.me', 'protonmail.com',
    ];

    public const IC_PATTERN = '/^\d{6}-\d{2}-\d{4}$/';
    /** Mobile numbers of 10 to 15 digits, stored with one dash after the prefix: 012-3456789. */
    public const PHONE_PATTERN = '/^\d{3}-\d{7,12}$/';
    public const PHONE_MAX = 16; // 15 digits and the dash
    public const NAME_PATTERN = "/^[\\pL\\s'.@\\/-]+$/u";

    /** Accepts 900101045123 or 900101-04-5123 and returns 900101-04-5123. */
    public static function normaliseIc(?string $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return strlen($digits) === 12
            ? substr($digits, 0, 6).'-'.substr($digits, 6, 2).'-'.substr($digits, 8)
            : trim((string) $value);
    }

    /** Accepts 0123456789, 012 345 6789 or 012-3456789 (up to 15 digits) and returns 012-3456789. */
    public static function normalisePhone(?string $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return preg_match('/^\d{10,15}$/', $digits) ? substr($digits, 0, 3).'-'.substr($digits, 3) : trim((string) $value);
    }

    /** The first six digits of a MyKad are the birth date (YYMMDD); reject impossible dates like 991345. */
    public static function icRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! preg_match(self::IC_PATTERN, (string) $value)) {
                $fail('Enter the IC number as 12 digits, for example 900101-04-5123.');

                return;
            }
            [$yy, $mm, $dd] = [(int) substr($value, 0, 2), (int) substr($value, 2, 2), (int) substr($value, 4, 2)];
            $year = $yy > (int) now()->format('y') ? 1900 + $yy : 2000 + $yy;
            if (! checkdate($mm, $dd, $year)) {
                $fail('The first six digits of an IC number are the birth date (YYMMDD). Check them.');
            }
        };
    }

    public static function emailDomainRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $domain = strtolower(substr(strrchr((string) $value, '@') ?: '', 1));
            $allowed = in_array($domain, self::EMAIL_DOMAINS, true)
                || str_ends_with($domain, '.edu.my') || str_ends_with($domain, '.gov.my');
            if (! $allowed) {
                $fail('Use a personal email such as Gmail, Yahoo, Outlook or iCloud, or a .edu.my or .gov.my address.');
            }
        };
    }
}
