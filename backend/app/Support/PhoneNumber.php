<?php

namespace App\Support;

/**
 * Normalises phone numbers to E.164 (e.g. +8801712345678).
 *
 * Accepted Bangladeshi input formats: 01712345678, 8801712345678, +8801712345678,
 * 008801712345678, with optional spaces/dashes. International numbers are only
 * accepted when voting.phone.allow_international is enabled.
 */
final class PhoneNumber
{
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $raw = trim($input);
        $hasPlus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw);

        if ($digits === '' || $digits === null) {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hasPlus = true;
        }

        // Bangladesh mobile numbers: 01[3-9]XXXXXXXX
        if (preg_match('/^(?:880)?(1[3-9]\d{8})$/', $digits, $m) && ($hasPlus ? str_starts_with($digits, '880') : true)) {
            return '+880'.$m[1];
        }
        if (preg_match('/^0(1[3-9]\d{8})$/', $digits, $m)) {
            return '+880'.$m[1];
        }

        if (config('voting.phone.allow_international') && $hasPlus && preg_match('/^[1-9]\d{7,14}$/', $digits)) {
            return '+'.$digits;
        }

        return null;
    }

    /** Masks a number for display/logging: +88017*****678 */
    public static function mask(?string $phone): ?string
    {
        if (! $phone || strlen($phone) < 8) {
            return $phone;
        }

        return substr($phone, 0, 6).str_repeat('*', strlen($phone) - 9).substr($phone, -3);
    }
}
