<?php

namespace Itqan\TranslationEngine\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Itqan\TranslationEngine\CostEstimator;
use Itqan\TranslationEngine\LanguageCatalogue;
use Itqan\TranslationEngine\Languages;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\Support\Scripts;
use Itqan\TranslationEngine\TranslationManager;

/**
 * Admin > Translations > Languages: the project's languages as data. A
 * language is picked from the catalogue (every technical detail filled in)
 * or typed by hand, checked, estimated, translated in bulk, previewed and
 * then shown to visitors. No code change is needed for a new language.
 */
class LanguageController extends Controller
{
    /** Fields an admin may set on a language. */
    private const FIELDS = ['code', 'name', 'native_name', 'slug', 'script', 'html_lang', 'short_label', 'prompt_name', 'digits', 'font_family'];

    public function __construct(private readonly LanguageCatalogue $catalogue) {}

    public function index(CostEstimator $estimator): View
    {
        abort_unless(TranslationManager::ready(), 500, 'Please run the database migrations first (php artisan migrate).');

        $languages = Language::query()->ordered()->get();
        $used = $languages->pluck('code')->all();

        return view('translation-engine::admin.languages', [
            'languages' => $languages,
            'source' => Languages::source(),
            // Only for languages not translated yet: that is when the estimate is needed (and it reads every text).
            'estimates' => $languages->where('code', '!=', Languages::source())->where('auto_translate', false)->mapWithKeys(fn (Language $language) => [$language->code => $estimator->forLanguage($language)]),
            'catalogue' => collect($this->catalogue->all())->except($used)->map(fn (array $entry, string $tag) => $this->catalogue->attributes($tag))->sortBy('name'),
            // Work still waiting per language, e.g. after a run that stopped part way.
            'open' => $languages->where('code', '!=', Languages::source())->mapWithKeys(fn (Language $language) => [$language->code => self::openWork($language)->count()]),
            'scripts' => Scripts::known(),
            'numbering' => Scripts::numberingSystems(),
            'enabled' => app(TranslationManager::class)->enabled(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // From the catalogue: its details, with anything the admin changed on the form.
        $input = $request->only(self::FIELDS);

        if (($tag = $request->input('catalogue')) && $this->catalogue->get((string) $tag)) {
            $input = array_merge($this->catalogue->attributes((string) $tag), array_filter($input, fn ($value) => $value !== null && $value !== ''));
        }

        $data = $this->catalogue->validate($input);

        $language = Language::query()->create($data + [
            'is_default' => false,
            'is_active' => true,
            // Nothing is translated or shown until the admin chooses to.
            'auto_translate' => false,
            'is_public' => false,
            'sort_order' => (int) Language::query()->max('sort_order') + 10,
        ]);

        Log::info('[Translation] Language added: '.$language->code, ['user_id' => $request->user()?->getAuthIdentifier()]);

        return redirect()->route('translation-engine.languages.index')->with('status', $language->name.' is added. Nothing is translated or shown yet: check the estimate below, then choose "Translate everything".');
    }

    public function edit(Language $language): View
    {
        return view('translation-engine::admin.language-edit', [
            'language' => $language,
            'scripts' => Scripts::known(),
            'numbering' => Scripts::numberingSystems(),
            'source' => Languages::source(),
        ]);
    }

    public function update(Request $request, Language $language): RedirectResponse
    {
        // The code cannot change: every translation is saved under it.
        $data = $this->catalogue->validate(['code' => $language->code] + $request->only(self::FIELDS), $language->id);
        unset($data['code']);

        $language->fill($data)->save();

        Log::info('[Translation] Language settings changed: '.$language->code, ['user_id' => $request->user()?->getAuthIdentifier()]);

        return redirect()->route('translation-engine.languages.index')->with('status', $language->name.' is saved.');
    }

    /**
     * Turns on automatic translation for a language and queues everything it
     * is missing. Saved memory is used first; the rest is sent in batches.
     */
    public function translateAll(Request $request, Language $language, TranslationManager $manager): RedirectResponse
    {
        abort_if($language->code === Languages::source() || ! $language->is_active, 404);

        if (! $manager->enabled()) {
            return back()->withErrors(['translate' => 'Translation is switched off (TRANSLATION_ENABLED=false in .env). Nothing was queued.']);
        }

        $language->forceFill(['auto_translate' => true])->save();
        $queued = 0;

        // Work left from an earlier run (stopped part way) is sent again first.
        $leftover = self::openWork($language)->get()->all();
        $manager->dispatchInBackground($leftover);
        $queued += count($leftover);

        TranslationSource::query()->where('active', true)->chunkById(200, function ($sources) use ($manager, $language, &$queued): void {
            // The whole chunk is queued before any job runs, so each job finds companions to send in the same call.
            $created = [];
            foreach ($sources as $source) {
                array_push($created, ...$manager->queueMissing($source, [$language->code]));
            }
            $manager->dispatchInBackground($created);
            $queued += count($created);
        });

        Log::info('[Translation] Translate everything: '.$language->code.', '.$queued.' queued', ['user_id' => $request->user()?->getAuthIdentifier()]);

        $response = redirect()->route('translation-engine.languages.index')->with('status', $queued > 0
            ? $queued.' texts are queued for '.$language->name.'. They are translated in the background, several to a call; reload this page to see how many are left. New English is translated from now on as well.'
            : 'Nothing is missing in '.$language->name.'. New English is translated from now on.');

        if ($manager->runsInRequest()) {
            // The work runs after this answer; these let the browser move on without waiting for it.
            $response->headers->set('Connection', 'close');
            $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
        }

        return $response;
    }

    /** Waiting work for a language that is due, and work whose claim ran out (e.g. stopped by a time limit). */
    public static function openWork(Language $language): Builder
    {
        $now = now();

        return TranslationRequest::query()
            ->where('locale', $language->code)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', TranslationRequest::PENDING)
                    ->where(fn ($q) => $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', $now)))
                ->orWhere(fn ($q) => $q->where('status', TranslationRequest::PROCESSING)->where('lease_expires_at', '<', $now)));
    }
}
