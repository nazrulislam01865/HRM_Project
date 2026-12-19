<?php

namespace Itqan\TranslationEngine;

use Illuminate\Support\Str;

/** One source-language field as a source provider sees it right now (not yet saved). */
final class TranslatableField
{
    public function __construct(
        public readonly string $sourceType,
        public readonly string $sourceKey,
        public readonly string $field,
        public readonly string $text,
        public readonly string $contextKey,
        public readonly string $format,
        public readonly bool $active,
        public readonly string $groupKey,
        public readonly string $label,
    ) {}

    /**
     * Builds a field the way the engine expects it: line endings made the same
     * (a re-save never looks like a change), the format worked out from the
     * text, a context hint for the translator, and inactive when there are no
     * words to translate.
     *
     * @param  string  $type  text, textarea, html, lines or pairs
     */
    public static function make(string $sourceType, string $sourceKey, string $field, string $text, string $type = 'text', ?string $context = null, bool $active = true, string $group = '', string $label = ''): self
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        $format = match (true) {
            $type === 'lines' => 'lines',
            $type === 'pairs' => 'pairs',
            $type === 'html' || $text !== strip_tags($text) => 'html',
            default => 'text',
        };

        $context ??= match (true) {
            $field === 'label' => 'section_label',
            $field === 'button_text' => 'button_label',
            $field === 'badge' => 'tag_label',
            $type === 'html' => 'heading',
            $type === 'lines' => 'list',
            $type === 'pairs' => 'heading_text_list',
            $type === 'textarea' => 'body_text',
            default => 'short_text',
        };

        return new self(
            $sourceType,
            $sourceKey,
            $field,
            $text,
            mb_substr($context, 0, 80),
            $format,
            $active && self::textHasWords($text) && ! self::isPrivateField($field),
            $group,
            Str::limit(strip_tags($label !== '' ? $label : $field), 250, '…'),
        );
    }

    public function identity(): string
    {
        return $this->sourceType.':'.$this->sourceKey.':'.$this->field;
    }

    /** Has words to translate (not empty, not only numbers, symbols or a link). */
    public function hasWords(): bool
    {
        return self::textHasWords($this->text);
    }

    public static function textHasWords(string $text): bool
    {
        return (bool) preg_match('/\p{L}/u', strip_tags($text));
    }

    /** Personal data and secrets are never sent out, even if a field is marked by mistake. */
    public static function isPrivateField(string $field): bool
    {
        $name = strtolower((string) Str::afterLast($field, '.'));

        return in_array($name, array_map('strtolower', (array) config('translation.never_translate_fields', [])), true);
    }
}
