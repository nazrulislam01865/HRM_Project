# ITQAN translation module: "translate the whole page" patch

**Goal.** Today a screen only translates if each text is listed in the page-text config and wrapped in `@ui('group.key')`.
Add an automatic mode: scan the views for fixed English wording, register it as `page_text` sources, and swap it in the
browser from a dictionary. Nothing in the module's existing behaviour changes; the mode is off unless configured.

Proven in HRM (about 1,200 texts, Livewire pages, 153 tests passing). The HRM code lives in
`app/Console/Commands/ScanScreenText.php`, `app/Support/Ui.php` (`dictionary()`, `dictionaryVersion()`),
`resources/views/partials/page-translator.blade.php`, and the `/locale/dictionary` route in `routes/web.php`.

Paths below are inside `packages/translation-engine/` (ITQAN: `app/Translation/...`; adjust namespaces).

---

## 1. Config (`config/translation.php`), new keys

```php
'screens' => [
    'enabled'    => false,                          // turn the mode on per project
    'scan_paths' => [resource_path('views')],       // folders of Blade views to scan
    'class_paths'=> [app_path()],                   // PHP folders scanned for flash/audit/label strings
    'skip'       => ['translation-admin', '/emails/'], // path fragments to ignore
    'file'       => database_path('translations/screens.php'), // generated registry
],
```

## 2. Scan command: `translation:scan-screens` (new `Console/ScanScreensCommand.php`)

Copy HRM's `ScanScreenText.php`, with these changes:
- read paths and the output file from `config('translation.screens.*')`;
- the key is `Str::limit(Str::slug($text, '_'), 40, '').'_'.substr(md5($text), 0, 6)` (the md5 suffix keeps keys unique);
- output file format: `'key' => ['English text', 'where it is shown']`; the command only adds, never removes;
- `--dry-run` prints counts.

What it extracts:
- Blade: text between tags, plus `placeholder`, `title`, `aria-label`, `alt`, `label`, `hint`, `description`, `heading`,
  `subtitle`, `empty`, `legend`, `message` attributes. It strips `{{-- --}}`, `@php`, `<script>`, `<style>` and directive
  arguments first.
- PHP: `flash('status'|'error'|'warning', '...')`, `->with('status', '...')`, `withMessages([...])`, `abort(n, '...')`,
  `'label'|'title'|'heading'|'description' => '...'`, and any audit-log "record('Event name')" call (configurable regex list).
- Dropped as noise: anything containing `{ } $ @ -> :: => \`, anything with fewer than two letters, and numbers or symbols only.

Known limit: text with variables inside (for example "Showing 1 to 10 of 18") is skipped by design.

## 3. Register the scanned texts as page text

In `PageTextProvider` (or `config('translation.page_text.config')` loading), when `screens.enabled` is true, merge the
generated file in as group `screens`:

```php
$entries['screens'] = is_file($f = config('translation.screens.file')) ? require $f : [];
```

Keys become `screens.<key>`, so `translation:sync` and the admin "Page text" screens work unchanged.

## 4. Dictionary service (new `PageDictionary.php`)

```php
class PageDictionary
{
    /** English text => published translation for $locale. Empty for the source language. */
    public static function for(string $locale): array
    {
        if ($locale === Languages::source()) return [];
        return DB::table('translations')
            ->join('translation_sources', 'translation_sources.id', '=', 'translations.source_id')
            ->where('translations.locale', $locale)
            ->where('translation_sources.active', true)
            ->where('translation_sources.source_type', TranslationRegistry::TYPE_PAGE_TEXT)
            ->whereRaw("trim(translations.value) <> ''")
            ->pluck('translations.value', 'translation_sources.source_text')->all();
    }

    /** Changes whenever a translation changes; used as the cache version. */
    public static function version(string $locale): string
    {
        $r = DB::table('translations')->where('locale', $locale)
            ->selectRaw('count(*) as n, max(updated_at) as t, max(revision) as r')->first();
        return $locale.'-'.$r->n.'-'.md5($r->t.$r->r);
    }
}
```

## 5. Route (package `routes/web.php`, public, `web` middleware only)

```php
Route::get(config('translation.screens.route', 'translation/dictionary').'/{locale}', function (string $locale) {
    abort_unless(Language::where('code', $locale)->where('active', true)->exists(), 404);
    return response()->json(['v' => PageDictionary::version($locale), 'd' => (object) PageDictionary::for($locale)])
        ->setEtag(md5(PageDictionary::version($locale)))
        ->header('Cache-Control', 'private, max-age=0, must-revalidate');
})->name('translation-engine.dictionary');
```

Note: HRM's route uses the signed-in user's locale instead of a URL parameter. Either is fine; the URL form is more reusable.

## 6. Blade component (new `resources/views/components/page-translator.blade.php`)

Usage in the host layout, once, before `</body>`: `<x-translation-engine::page-translator :locale="$locale" />`.
It renders nothing for the source language. Copy the script from HRM's `resources/views/partials/page-translator.blade.php`:
- loads the dictionary from `localStorage` first (instant), then refreshes it from the route and re-applies if it changed;
- walks text nodes plus `placeholder`, `title`, `aria-label`, `alt`; skips `script, style, textarea, code, pre, svg,
  [data-no-translate]` and the translation admin container;
- matches on the whitespace-normalised English text and keeps the original leading and trailing whitespace;
- a `MutationObserver` (batched with `requestAnimationFrame`) re-translates added nodes, changed text and changed
  attributes, so Livewire and Alpine updates are covered;
- replace the HRM-specific `.translation-admin` skip with `config('translation.admin.container_class')`.

## 7. Seeding starter translations (optional but useful)

HRM's `hrm:translations-seed` fills a language from a JSON file of `English => translation` using
`TranslationApprovalService::saveManual($source, $locale, $value, null, null)`. A generic
`translation:import-json {locale} {file}` command would let any project preload translations without the AI translator.

## 8. Tests to add
- scan finds text between tags, attributes and flash messages, and ignores `{{ }}` / `@php` / script content;
- dictionary returns only published, active, non-empty translations and is empty for the source language;
- dictionary route 404s for an inactive or unknown language and returns the same ETag until a translation changes;
- the component renders nothing for the source language and the script for others.

## Limits to document
- Exact-match only: text with variables, database values, dates and relative times are not translated.
- Text built in PHP that the scan regexes do not cover must be added by hand (HRM keeps a small `zh-CN.extra.json`
  merged in as group `extra`) or wrapped with `@ui()`.
- Re-run `translation:scan-screens` after adding or changing screens; new texts stay in the source language until
  translated (manually or by the AI translator).
