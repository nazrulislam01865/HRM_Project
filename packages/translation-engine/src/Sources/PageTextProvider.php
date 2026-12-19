<?php

namespace Itqan\TranslationEngine\Sources;

use Illuminate\Database\Eloquent\Model;
use Itqan\TranslationEngine\Contracts\SourceProvider;
use Itqan\TranslationEngine\TranslatableField;

/**
 * The fixed wording of the page templates, from one config array
 * (config('translation.page_text.config')): "group" => ["name" => [text, where]].
 * There is no record: the source key is "group.name".
 */
class PageTextProvider implements SourceProvider
{
    public const TYPE = 'page_text';

    public const GROUP = 'page_text';

    public function types(): array
    {
        return [];
    }

    public function all(): iterable
    {
        $key = config('translation.page_text.config');

        if (! is_string($key) || $key === '') {
            return [];
        }

        $fields = [];

        foreach ((array) config($key, []) as $group => $entries) {
            foreach ((array) $entries as $name => $entry) {
                [$text, $where] = array_pad(array_values((array) $entry), 2, (string) $name);

                $fields[] = TranslatableField::make(
                    self::TYPE,
                    $group.'.'.$name,
                    'text',
                    (string) $text,
                    'text',
                    // Tells the translator where it is shown.
                    'page: '.$where,
                    true,
                    self::GROUP,
                    'Page wording › '.$where,
                );
            }
        }

        return $fields;
    }

    public function fieldsFor(Model $model): array
    {
        return [];
    }

    public function dependents(Model $model): iterable
    {
        return [];
    }

    public function groups(): array
    {
        return [self::GROUP => ['label' => 'Page wording (forms, buttons, messages)', 'url' => null]];
    }

    /** The source-language text of one entry ("group.name"), or null if there is none. */
    public static function english(string $key): ?string
    {
        $config = config('translation.page_text.config');
        $entry = is_string($config) && $config !== '' ? config($config.'.'.$key) : null;

        return $entry === null ? null : (string) (is_array($entry) ? (array_values($entry)[0] ?? '') : $entry);
    }
}
