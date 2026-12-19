<?php

namespace Itqan\TranslationEngine;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Sources\PageTextProvider;
use Itqan\TranslationEngine\Support\LocalDigits;
use Throwable;

/**
 * Puts the published translation of each field on a record for the public
 * pages (spec: step 4, display).
 *
 * Only published translations are shown, never suggestions waiting for
 * review. A translation written for older English stays on the site until it
 * is updated. A field with no translation stays in English. Nothing is saved:
 * the values only change on the copy of the record used for this page.
 */
class TranslationResolver
{
    /** @var array<string,array<string,array<string,array<string,string>>>> locale => type => key => field => value */
    private array $loaded = [];

    /** The request the values were read for, so a long-running process never shows old text. */
    private ?int $requestId = null;

    public function __construct(private readonly TranslationRegistry $registry) {}

    /**
     * @template T of Model
     *
     * @param  T  $model
     * @return T
     */
    public function apply(Model $model, ?string $locale = null): Model
    {
        $locale ??= app(Languages::class)->current();

        if ($locale === Languages::source()) {
            return $model;
        }

        $type = $this->registry->typeOf($model);
        $values = $type ? ($this->values($locale)[$type][(string) $model->getKey()] ?? []) : [];

        if ($type && LocalDigits::uses($locale)) {
            // Numbers in the language's own digits, also in fields that are only numbers (never sent to the translator).
            foreach ($this->registry->fieldsFor($model) as $field) {
                if (! array_key_exists($field->field, $values) && ! $field->hasWords() && preg_match('/[0-9]/', $field->text)) {
                    $values[$field->field] = $field->text;
                }
            }

            $values = array_map(fn (string $value) => LocalDigits::apply($value, $locale), $values);
        }

        if ($values === []) {
            return $model;
        }

        $settings = null;

        foreach ($values as $field => $value) {
            if (str_starts_with($field, 'settings.')) {
                $settings ??= is_array($model->settings) ? $model->settings : [];
                $settings[substr($field, strlen('settings.'))] = $value;
            } else {
                $model->setAttribute($field, $value);
            }
        }

        if ($settings !== null) {
            $model->setAttribute('settings', $settings);
        }

        return $model;
    }

    /**
     * Fixed wording of the page templates ("contact.name" in the page text config)
     * in the page's language: the published translation, else the English.
     */
    public function pageText(string $key, ?string $locale = null): string
    {
        $locale ??= app(Languages::class)->current();
        $english = PageTextProvider::english($key) ?? $key;

        if ($locale === Languages::source()) {
            return $english;
        }

        $value = $this->values($locale)[TranslationRegistry::TYPE_PAGE_TEXT][$key]['text'] ?? $english;

        return LocalDigits::apply($value, $locale);
    }

    /** @return array<string,array<string,array<string,string>>> type => key => field => value */
    private function values(string $locale): array
    {
        $requestId = spl_object_id(request());

        if ($this->requestId !== $requestId) {
            $this->loaded = [];
            $this->requestId = $requestId;
        }

        if (array_key_exists($locale, $this->loaded)) {
            return $this->loaded[$locale];
        }

        $map = [];

        try {
            if (Schema::hasTable('translations')) {
                Translation::query()
                    ->join('translation_sources', 'translation_sources.id', '=', 'translations.source_id')
                    ->where('translations.locale', $locale)
                    ->where('translation_sources.active', true)
                    ->get(['translation_sources.source_type', 'translation_sources.source_key', 'translation_sources.field', 'translations.value'])
                    ->each(function ($row) use (&$map): void {
                        if (trim((string) $row->value) !== '') {
                            $map[$row->source_type][$row->source_key][$row->field] = (string) $row->value;
                        }
                    });
            }
        } catch (Throwable $exception) {
            // The English page is always better than an error page.
            report($exception);
        }

        return $this->loaded[$locale] = $map;
    }
}
