<?php

namespace Itqan\TranslationEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Itqan\TranslationEngine\Languages;
use Itqan\TranslationEngine\Support\Scripts;

/**
 * One language of the project. Everything the engine and the pages need to
 * know about it is on this row (filled from the catalogue when it is added),
 * so adding a language never needs a code change.
 */
class Language extends Model
{
    protected $fillable = [
        'code',
        'name',
        'native_name',
        'slug',
        'script',
        'html_lang',
        'short_label',
        'prompt_name',
        'digits',
        'font_family',
        'direction',
        'is_default',
        'is_active',
        'auto_translate',
        'is_public',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'auto_translate' => 'boolean',
            'is_public' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Direction always follows the writing system.
        static::saving(function (Language $language): void {
            if ($language->script) {
                $language->direction = Scripts::direction($language->script);
            }
        });

        // The per-request list of languages is read again after a change.
        static::saved(fn () => app(Languages::class)->flush());
        static::deleted(fn () => app(Languages::class)->flush());
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /** Languages that get translations made (never the source language). */
    public function scopeTargets(Builder $query): Builder
    {
        return $query->where('code', '!=', Languages::source())
            ->where('is_active', true);
    }

    /** No capital letters in its writing (Bangla, Chinese, Arabic...): memory ignores capitals in the source. */
    public function isCaseless(): bool
    {
        return Scripts::caseless($this->script);
    }

    /** The value for <html lang>. */
    public function htmlLang(): string
    {
        return $this->html_lang ?: $this->code;
    }

    /** How the translator is told the language. */
    public function promptName(): string
    {
        return $this->prompt_name ?: $this->name;
    }

    public function shortLabel(): string
    {
        return $this->short_label ?: strtoupper($this->code);
    }
}
