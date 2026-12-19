<?php

namespace Itqan\TranslationEngine;

use Itqan\TranslationEngine\Support\Scripts;

/**
 * Checks a translation before it is saved or published (spec 2.9). Returns
 * a list of problems in plain words; an empty list means it is fine.
 */
class TranslationValidator
{
    /** Tags the site allows in headings and text. */
    private const ALLOWED_TAGS = ['br', 'span', 'strong', 'b', 'em', 'i', 'u', 'a'];

    /** @return list<string> */
    public function problems(string $source, string $value, string $format, string $locale): array
    {
        $problems = [];
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        if (trim(strip_tags($value)) === '') {
            return ['The translation is empty.'];
        }

        // Names, brands and web addresses are rightly kept exactly as in English.
        // Only the punctuation may differ ("HTML, CSS" and the Chinese "HTML、CSS" are the same names).
        $keptAsIs = (trim($value) === trim(str_replace(["\r\n", "\r"], "\n", $source)) || $this->sameLettersAndDigits($source, $value))
            && ($this->looksLikeName($source) || app(TranslationGlossary::class)->isTerm($source));

        // A list of technology or product names ("HTML, CSS, JavaScript") has nothing to translate.
        // The translator may reword it a little in Latin letters ("HTML, CSS and JS"); that is fine
        // as long as it stays short and has no other writing system in it.
        if (! $keptAsIs && $this->looksLikeName($source) && preg_match('/[,;\/·|]/u', $source)) {
            $plain = strip_tags($value);
            $keptAsIs = ! preg_match('/[^\p{Latin}\p{N}\s\p{P}\p{S}]/u', $plain)
                && mb_strlen($plain) <= mb_strlen(strip_tags($source)) * 2 + 10;
        }

        // A real translation contains letters of the language's writing system (none to check for Latin).
        $language = app(Languages::class)->find($locale);
        $letters = Scripts::lettersPattern($language?->script);

        if ($letters !== null && TranslatableField::textHasWords($source) && ! $keptAsIs
            && ! preg_match($letters, strip_tags($value))) {
            $problems[] = 'It does not look like '.preg_replace('/\s*\(.*\)$/', '', (string) $language->name).' text.';
        }

        $sourceLength = mb_strlen(strip_tags($source));
        $valueLength = mb_strlen(strip_tags($value));
        if ($sourceLength >= 20 && ($valueLength < $sourceLength * 0.15 || $valueLength > $sourceLength * 4 + 40)) {
            $problems[] = 'Its length is far from the English, so part may be missing or added.';
        }

        if (in_array($format, ['lines', 'pairs'], true)) {
            $sourceLines = $this->lines($source);
            $valueLines = $this->lines($value);

            if (count($sourceLines) !== count($valueLines)) {
                $problems[] = 'The English has '.count($sourceLines).' lines but the translation has '.count($valueLines).'. Keep one line for each English line.';
            } elseif ($format === 'pairs') {
                foreach ($sourceLines as $i => $line) {
                    if (str_contains($line, '|') !== str_contains($valueLines[$i], '|')) {
                        $problems[] = 'Line '.($i + 1).' must keep the " | " between heading and text, like the English.';
                        break;
                    }
                }
            } else {
                // Story text: a line may start with a mark ("## " or "### " heading, "- " bullet,
                // "1. " numbered item, "> " quote). The translation keeps each line's mark.
                foreach ($sourceLines as $i => $line) {
                    $mark = $this->lineMark($line);

                    if ($mark !== $this->lineMark($valueLines[$i])) {
                        $problems[] = 'Line '.($i + 1).($mark !== '' ? ' must keep the "'.$mark.'" mark at its start, like the English.' : ' must not start with a heading, list or quote mark, like the English.');
                        break;
                    }
                }
            }
        }

        if ($this->tags($source) !== $this->tags($value)) {
            $problems[] = 'The formatting marks ('.(implode(', ', array_map(fn ($t) => '<'.$t.'>', array_unique($this->tags($source)))) ?: 'none').') must match the English.';
        }

        if ($this->hasUnsafeHtml($value)) {
            $problems[] = 'It contains HTML that is not allowed. Only <br>, <em>, <strong>, <b>, <i>, <u>, <a> and <span> may be used.';
        }

        foreach ($this->urls($source) as $url) {
            if (! str_contains($value, $url)) {
                $problems[] = 'The link '.$url.' must stay exactly as in the English.';
            }
        }

        if ($this->placeholders($source) !== $this->placeholders($value)) {
            $problems[] = 'Placeholders such as :name or {name} must stay exactly as in the English.';
        }

        return $problems;
    }

    /** @return list<string> non-empty lines */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
    }

    /** The mark a story line starts with: "## ", "### ", "- ", "1. " (any number) or "> "; "" for a paragraph. */
    private function lineMark(string $line): string
    {
        if (! preg_match('/^\s*(#{2,3} |- |> |\d+\. )/', $line, $m)) {
            return '';
        }

        return preg_match('/^\d+\. $/', $m[1]) ? '1. ' : $m[1];
    }

    /** @return list<string> opening tag names, sorted */
    private function tags(string $text): array
    {
        preg_match_all('/<\s*([a-z0-9]+)\b[^>]*>/i', $text, $m);
        $tags = array_map('strtolower', $m[1]);
        sort($tags);

        return $tags;
    }

    private function hasUnsafeHtml(string $text): bool
    {
        preg_match_all('/<\s*\/?\s*([a-z0-9]+)/i', $text, $m);

        foreach ($m[1] as $tag) {
            if (! in_array(strtolower($tag), self::ALLOWED_TAGS, true)) {
                return true;
            }
        }

        return (bool) preg_match('/\son[a-z]+\s*=|javascript:|<\s*\/?\s*(script|style|iframe)/i', $text);
    }

    /** @return list<string> */
    private function urls(string $text): array
    {
        preg_match_all('~https?://[^\s<>"\']+~i', $text, $m);

        return array_values(array_unique($m[0]));
    }

    /** @return list<string> */
    private function placeholders(string $text): array
    {
        preg_match_all('/(?<![\w:]):[a-z_]+\b|\{[a-z_]+\}|%[sd]/i', $text, $m);
        $found = $m[0];
        sort($found);

        return $found;
    }

    /**
     * A short name, brand or web address ("Md. Rafiqul Islam", "Fleetman PLUS",
     * "pmwaypoint.com", "LinkedIn ↗"): every word is capitalised, a number,
     * a symbol or a web address. A normal sentence ("Hello there") is not.
     */
    /** Same letters and digits, with only spaces and punctuation changed. */
    private function sameLettersAndDigits(string $a, string $b): bool
    {
        $strip = fn (string $t): string => mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', strip_tags($t)));

        return $strip($a) !== '' && $strip($a) === $strip($b);
    }

    private function looksLikeName(string $source): bool
    {
        $words = preg_split('/\s+/u', trim(strip_tags($source)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === [] || count($words) > 6) {
            return false;
        }

        foreach ($words as $word) {
            $word = trim($word, ".,;:!?()\"'");
            $ok = $word === ''
                || ! preg_match('/\p{L}/u', $word)                       // numbers, ©, ↗, &
                || preg_match('/^\p{Lu}/u', $word)                        // Capitalised
                || preg_match('/^[\w-]+(\.[\w-]+)+(\/\S*)?$/u', $word);   // web address

            if (! $ok) {
                return false;
            }
        }

        return true;
    }
}
