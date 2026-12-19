<?php

namespace Itqan\TranslationEngine\Support;

use Itqan\TranslationEngine\Languages;

/**
 * Writes numbers in the digits a language normally uses on the web: the
 * numbering system on its row (from the CLDR default, e.g. Bangla ০১২৩৪৫৬৭৮৯;
 * Chinese and English use 0-9).
 *
 * Only the visible text changes. HTML tags, web addresses, email addresses
 * and digits that are part of a Latin word or code ("B2B", "ISO9001",
 * "Web3") are left exactly as they are.
 */
final class LocalDigits
{
    /** Parts that must never change: tags, links, emails, web addresses. */
    private const KEEP = '~(<[^>]*>|https?://\S+|www\.\S+|[\w.+-]+@[\w-]+(?:\.[\w-]+)+|\b[\w-]+(?:\.[a-z]{2,})+\b\S*)~iu';

    public static function uses(string $locale): bool
    {
        return app(Languages::class)->digits($locale) !== null;
    }

    public static function apply(string $text, string $locale): string
    {
        $digits = app(Languages::class)->digits($locale);

        if ($digits === null || ! preg_match('/[0-9]/', $text)) {
            return $text;
        }

        $parts = preg_split(self::KEEP, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue; // a kept part
            }

            $parts[$i] = preg_replace_callback(
                '/(?<![A-Za-z0-9])[0-9]+(?![A-Za-z0-9])/',
                fn (array $m) => strtr($m[0], array_combine(range(0, 9), $digits)),
                $part
            );
        }

        return implode('', $parts);
    }

    /** Back to 0-9, for anything that has to read the number (counters, sorting). */
    public static function toLatin(string $text): string
    {
        foreach (Scripts::allDigits() as $digits) {
            $text = strtr($text, array_combine($digits, range(0, 9)));
        }

        return $text;
    }
}
