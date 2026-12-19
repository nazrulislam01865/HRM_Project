<?php

namespace Itqan\TranslationEngine;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Itqan\TranslationEngine\Support\Scripts;
use Locale;

/**
 * The curated list of languages an admin picks from (resources/catalogue),
 * and the rules for a language that is not on it.
 */
class LanguageCatalogue
{
    /** @var array<string,array<string,mixed>>|null */
    private ?array $entries = null;

    /** @return array<string,array<string,mixed>> tag => entry, the project's copy first if it published one */
    public function all(): array
    {
        if ($this->entries === null) {
            $published = function_exists('config_path') ? config_path('translation-languages.php') : null;
            $this->entries = require $published && is_file($published) ? $published : __DIR__.'/../resources/catalogue/languages.php';
        }

        return $this->entries;
    }

    /** @return array<string,mixed>|null */
    public function get(string $tag): ?array
    {
        return $this->all()[$tag] ?? null;
    }

    /**
     * The language row's attributes for a catalogue entry.
     *
     * @return array<string,mixed>
     */
    public function attributes(string $tag): array
    {
        $entry = $this->get($tag) ?? throw new \InvalidArgumentException('"'.$tag.'" is not in the language catalogue.');

        return [
            'code' => $tag,
            'name' => $entry['name'],
            'native_name' => $entry['native'],
            'slug' => $entry['slug'],
            'script' => $entry['script'],
            'html_lang' => $entry['html'] ?? $tag,
            'short_label' => $entry['short'],
            'prompt_name' => $entry['prompt'],
            'digits' => $entry['digits'] ?? 'latn',
            'font_family' => $entry['font'] ?? null,
            'direction' => Scripts::direction($entry['script']),
        ];
    }

    /** Marker of the free demo translator for a language. */
    public function demoMarker(string $tag, ?string $native = null): string
    {
        $demo = $this->get($tag)['demo'] ?? null;

        return '['.($demo ?: (($native ?: $tag).' demo')).']';
    }

    /**
     * Checks the details of a language (from the catalogue or typed by an admin).
     * The code must be a valid BCP 47 tag; the slug must be free and not a
     * reserved word; the script must be a known ISO 15924 code.
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed> the cleaned values
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?int $ignoreId = null): array
    {
        $table = (new Models\Language)->getTable();
        $reserved = array_map('strtolower', (array) config('translation.locale.reserved_slugs', []));

        $clean = Validator::make($data, [
            'code' => ['required', 'string', 'max:10', 'regex:/^[a-zA-Z]{2,3}(-[a-zA-Z]{4})?(-([a-zA-Z]{2}|[0-9]{3}))?$/', 'unique:'.$table.',code'.($ignoreId ? ','.$ignoreId : '')],
            'name' => ['required', 'string', 'max:60'],
            'native_name' => ['required', 'string', 'max:60'],
            'slug' => ['required', 'string', 'max:20', 'regex:/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', 'not_in:'.implode(',', $reserved), 'unique:'.$table.',slug'.($ignoreId ? ','.$ignoreId : '')],
            'script' => ['required', 'string', 'in:'.implode(',', Scripts::known())],
            'html_lang' => ['nullable', 'string', 'max:20'],
            'short_label' => ['required', 'string', 'max:12'],
            'prompt_name' => ['required', 'string', 'max:120'],
            'digits' => ['required', 'string', 'in:'.implode(',', Scripts::numberingSystems())],
            'font_family' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9 ]+$/'],
        ], [
            'code.regex' => 'Use a language code such as fr, pt-BR or zh-Hant (BCP 47).',
            'slug.regex' => 'Use 2 or 3 small letters, then optionally a dash and a region (fr, pt-br, zh-cn).',
            'slug.not_in' => 'This address is used by another page of the site.',
            'font_family.regex' => 'Use a font name of letters, digits and spaces, such as Noto Sans Arabic.',
        ])->validate();

        // ICU must know the language part of the code.
        $language = Locale::getPrimaryLanguage(str_replace('-', '_', $clean['code']));
        if ($language === null || Locale::getDisplayLanguage($language, 'en') === $language) {
            throw ValidationException::withMessages(['code' => 'This language code is not known. Check it against the BCP 47 list.']);
        }

        $clean['html_lang'] = $clean['html_lang'] ?: $clean['code'];
        $clean['direction'] = Scripts::direction($clean['script']);

        return $clean;
    }
}
