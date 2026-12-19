<?php

namespace Itqan\TranslationEngine;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Support\Scripts;
use Throwable;

/**
 * The project's active languages, read once and kept until one changes.
 * Every language fact the engine uses (slug, digits, direction, script)
 * comes from here, never from a list in code.
 */
class Languages
{
    private ?Collection $languages = null;

    public static function source(): string
    {
        return (string) config('translation.source_locale', 'en');
    }

    /** @return Collection<int,Language> active languages, in order, the source language included */
    public function active(): Collection
    {
        // Tests change languages directly in the database, so they always read them fresh.
        if ($this->languages !== null && ! app()->runningUnitTests()) {
            return $this->languages;
        }

        try {
            $languages = Schema::hasTable((new Language)->getTable())
                ? Language::query()->where('is_active', true)->ordered()->get()
                : collect();
        } catch (Throwable) {
            $languages = collect();
        }

        return $this->languages = $languages;
    }

    /**
     * Route pattern for a language slug: two or three letters with an optional
     * region ("fr", "zh-cn"), never one of the reserved words. Any language added
     * in the admin works with no route change; an unknown slug is "not found".
     */
    public static function routePattern(): string
    {
        $reserved = array_map(fn (string $word) => preg_quote(strtolower($word), '#'), (array) config('translation.locale.reserved_slugs', []));

        return ($reserved !== [] ? '(?!(?:'.implode('|', $reserved).')$)' : '').'[a-z]{2,3}(?:-[a-z0-9]{2,8})?';
    }

    /** The language this request is shown in: the app locale when it is an active language, else the source. */
    public function current(): string
    {
        $code = app()->getLocale();

        return $code !== self::source() && $this->find($code) !== null ? $code : self::source();
    }

    /** A language's home page (config translation.locale.home_route), for "View on site" links. Null when there is none. */
    public function homeUrl(string $code): ?string
    {
        $route = config('translation.locale.home_route');
        $slug = $this->slug($code);

        return is_string($route) && $slug !== null && Route::has($route) ? route($route, ['locale' => $slug]) : null;
    }

    public function flush(): void
    {
        $this->languages = null;
    }

    public function find(string $code): ?Language
    {
        return $this->active()->firstWhere('code', $code);
    }

    public function findBySlug(string $slug): ?Language
    {
        return $this->active()->first(fn (Language $language) => $language->slug === $slug && $language->code !== self::source());
    }

    /** @return array<string,string> slug => code, for languages other than the source */
    public function slugs(): array
    {
        return $this->active()
            ->filter(fn (Language $language) => $language->code !== self::source() && $language->slug)
            ->mapWithKeys(fn (Language $language) => [$language->slug => $language->code])
            ->all();
    }

    public function slug(string $code): ?string
    {
        return $code === self::source() ? null : $this->find($code)?->slug;
    }

    /** @return list<string>|null the ten digits a language writes, or null for 0-9 */
    public function digits(string $code): ?array
    {
        return Scripts::digits($this->find($code)?->digits);
    }

    public function caseless(string $code): bool
    {
        return (bool) $this->find($code)?->isCaseless();
    }

    public function direction(string $code): string
    {
        return $this->find($code)?->direction ?: 'ltr';
    }

    /** Type settings for the language's writing system (see Scripts::typography), or null. */
    public function typography(string $code): ?array
    {
        $script = $this->find($code)?->script;
        $set = Scripts::typography($script);

        return $set === null ? null : array_replace($set, (array) config('translation.typography.'.$set['group'], []));
    }

    public function htmlLang(string $code): string
    {
        return $this->find($code)?->htmlLang() ?? $code;
    }

    public function short(string $code): string
    {
        return $this->find($code)?->shortLabel() ?? strtoupper($code);
    }

    public function promptName(string $code): string
    {
        return $this->find($code)?->promptName() ?? $code;
    }
}
