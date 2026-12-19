<?php

namespace Itqan\TranslationEngine;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Models\TranslationGlossaryTerm;
use Throwable;

/**
 * The glossary: words that are never translated. They are sent to the
 * translator with every call, and a machine translation that changes one
 * is rejected and tried again (hand-written translations are not checked,
 * so an admin can still choose otherwise).
 */
class TranslationGlossary
{
    /** @return list<string> longest first, so "ITQAN Consulting" is checked before "ITQAN" */
    public function terms(): array
    {
        try {
            $terms = Schema::hasTable('translation_glossary_terms')
                ? TranslationGlossaryTerm::query()->pluck('term')->all()
                : (array) config('translation.glossary', []);
        } catch (Throwable) {
            $terms = (array) config('translation.glossary', []);
        }

        // Always the same order (longest first, then A-Z), so the instructions sent to the
        // translator are identical from call to call and the API's prompt caching applies.
        usort($terms, fn (string $a, string $b) => [mb_strlen($b), $a] <=> [mb_strlen($a), $b]);

        return array_values($terms);
    }

    /**
     * The glossary words to send with a text. A small glossary is sent whole, so
     * the instructions stay identical between calls (cheaper with prompt caching);
     * a large one only with the words the text contains (fewer tokens per call).
     * The size limit is config translation.cost.full_glossary_terms.
     *
     * @return list<string>
     */
    public function termsFor(string $text): array
    {
        $terms = $this->terms();

        return count($terms) <= (int) config('translation.cost.full_glossary_terms', 80)
            ? $terms
            : $this->termsIn($text, $terms);
    }

    /** Glossary words in the English (as written there). @return list<string> */
    public function termsIn(string $source, ?array $terms = null): array
    {
        $found = [];

        foreach ($terms ?? $this->terms() as $term) {
            if (preg_match($this->pattern($term), $source, $match)) {
                $found[] = $match[0];
            }
        }

        return array_values(array_unique($found));
    }

    /** Glossary words of the English that the translation does not keep exactly. @return list<string> */
    public function missing(string $source, string $value, ?array $terms = null): array
    {
        return array_values(array_filter(
            $this->termsIn($source, $terms),
            fn (string $term) => ! str_contains($value, $term)
        ));
    }

    /** Is the whole English text one glossary word? (then it is rightly not translated) */
    public function isTerm(string $source): bool
    {
        $source = trim(strip_tags($source));

        foreach ($this->terms() as $term) {
            if (mb_strtolower($term) === mb_strtolower($source)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Published translations that do not keep a glossary word, per word.
     *
     * @return array<string,Collection<int,Translation>> term => translations
     */
    public function brokenTranslations(): array
    {
        $terms = $this->terms();
        $broken = [];
        foreach ($terms as $term) {
            $broken[$term] = collect(); // one list per word
        }

        Translation::query()
            ->with('source')
            ->whereHas('source', fn ($q) => $q->where('active', true))
            ->get()
            ->each(function (Translation $translation) use ($terms, &$broken): void {
                foreach ($terms as $term) {
                    if ($this->missing((string) $translation->source->source_text, (string) $translation->value, [$term]) !== []) {
                        $broken[$term]->push($translation);
                    }
                }
            });

        return $broken;
    }

    /** The word on its own (not part of a longer word), any capitals. */
    private function pattern(string $term): string
    {
        return '/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/iu';
    }
}
