<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Itqan\TranslationEngine\Languages;
use Itqan\TranslationEngine\TranslationRegistry;
use Itqan\TranslationEngine\TranslationResolver;

/**
 * Screen wording in the user's language, through the translation engine.
 * Ui::t('nav', 'My approvals') reads config/ui_text.php "nav.my_approvals"; a key that is not
 * in that file yet shows the English as written, so a new label never breaks a page.
 */
final class Ui
{
    public static function t(string $group, string $english): string
    {
        $key = $group.'.'.self::key($english);
        if (config('ui_text.'.$key) === null) {
            return $english;
        }

        return app(TranslationResolver::class)->pageText($key);
    }

    public static function key(string $english): string
    {
        return Str::limit(Str::slug($english, '_'), 60, '');
    }

    /** The active languages for the switcher: code, short label, native name. */
    public static function languages(): array
    {
        return app(Languages::class)->active()
            ->map(fn ($l) => ['code' => $l->code, 'short' => $l->shortLabel(), 'name' => $l->native_name ?: $l->name])
            ->values()->all();
    }

    public static function current(): string
    {
        return app(Languages::class)->current();
    }

    public static function htmlLang(): string
    {
        return app(Languages::class)->htmlLang(self::current());
    }

    /** English text => published translation, for the page's language (empty for the source language). */
    public static function dictionary(): array
    {
        $code = self::current();
        if ($code === Languages::source() || ! Schema::hasTable('translations')) {
            return [];
        }

        return DB::table('translations')
            ->join('translation_sources', 'translation_sources.id', '=', 'translations.source_id')
            ->where('translations.locale', $code)->where('translation_sources.active', true)
            ->where('translation_sources.source_type', TranslationRegistry::TYPE_PAGE_TEXT)
            ->whereRaw("trim(translations.value) <> ''")
            ->pluck('translations.value', 'translation_sources.source_text')->all();
    }

    /** Changes when any translation does, so the browser knows when to fetch the dictionary again. */
    public static function dictionaryVersion(): string
    {
        $code = self::current();
        if ($code === Languages::source() || ! Schema::hasTable('translations')) {
            return 'source';
        }
        $row = DB::table('translations')->where('locale', $code)
            ->selectRaw('count(*) as n, max(updated_at) as t, max(revision) as r')->first();

        return $code.'-'.$row->n.'-'.md5((string) $row->t.$row->r);
    }
}
