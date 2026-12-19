<?php

namespace Itqan\TranslationEngine\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Itqan\TranslationEngine\ChangeReport;
use Itqan\TranslationEngine\Console\RetryFailedCommand;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Models\TranslationMemory;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Itqan\TranslationEngine\Models\TranslationRevision;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\Models\TranslationSuggestion;
use Itqan\TranslationEngine\SharedMemory;
use Itqan\TranslationEngine\TranslationApprovalService;
use Itqan\TranslationEngine\TranslationConflict;
use Itqan\TranslationEngine\TranslationManager;
use Itqan\TranslationEngine\TranslationOverview;
use Itqan\TranslationEngine\TranslationRegistry;
use Itqan\TranslationEngine\TranslatorStatus;

/** Admin > Translations (spec 3.4): overview, all translations, review, memory. */
class TranslationController extends Controller
{
    public const STATUSES = [
        'all' => 'All',
        'pending' => 'Waiting for review',
        'outdated' => 'Outdated',
        'missing' => 'Missing',
        'queued' => 'Queued',
        'failed' => 'Failed',
        'current' => 'Up to date',
    ];

    public function __construct(
        private readonly TranslationManager $manager,
        private readonly TranslationApprovalService $approvals,
    ) {}

    public function index(TranslationOverview $overview): View
    {
        abort_unless(TranslationManager::ready(), 500, 'Please run the database migrations first (php artisan migrate).');

        return view('translation-engine::admin.index', [
            'rows' => $overview->perLanguage(),
            'memory' => $overview->memory(),
            'languages' => Language::query()->ordered()->get(),
            'settings' => $this->settingsStatus(),
            'groups' => $this->groups(),
            'board' => $this->board(),
        ]);
    }

    /** Data for the short notice board on the overview. */
    private function board(): array
    {
        $status = app(TranslatorStatus::class);

        if (! TranslatorStatus::ready()) {
            return ['notices' => [], 'failed' => collect(), 'failedTotal' => 0, 'waiting' => 0, 'integration' => null];
        }

        $integration = $status->integration();
        $notices = array_values(array_filter($status->notices($integration), fn (array $n) => $n['level'] === 'critical'));

        return [
            'notices' => $notices,
            'failed' => $status->failedQuery()->limit(3)->get(),
            'failedTotal' => $status->failedQuery()->count(),
            'waiting' => $status->waitingCount(),
            'integration' => $integration,
        ];
    }

    public function updateLanguage(Request $request, Language $language): RedirectResponse
    {
        abort_if($language->code === config('translation.source_locale', 'en'), 404);

        // Each switch is its own small form, so only the one sent is changed.
        if ($request->has('is_public')) {
            $language->forceFill(['is_public' => $request->boolean('is_public')])->save();

            return $this->backToAlert()->with('status', $language->is_public
                ? $language->name.' is now shown on the website. Visitors can pick it in the language menu.'
                : $language->name.' is hidden from visitors again. Admins can still preview it.');
        }

        $language->forceFill(['auto_translate' => $request->boolean('auto_translate')])->save();

        return $this->backToAlert()->with('status', $language->name.': new translations are '.($language->auto_translate ? 'made automatically.' : 'no longer made.'));
    }

    public function list(Request $request): View
    {
        abort_unless(TranslationManager::ready(), 500, 'Please run the database migrations first (php artisan migrate).');

        $languages = $this->targets();
        $locale = $this->locale($request, $languages);
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'all';
        $group = (string) $request->query('group', '');
        $search = trim((string) $request->query('q', ''));

        $query = TranslationSource::query()
            ->where('active', true)
            ->when($group !== '', fn (Builder $q) => $q->where('group_key', $group))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('source_text', 'like', '%'.$search.'%')
                ->orWhere('label', 'like', '%'.$search.'%')
                ->orWhereHas('translations', fn (Builder $q) => $q->where('locale', $locale)->where('value', 'like', '%'.$search.'%'))));

        $this->filterByStatus($query, $status, $locale);

        $sources = $query->orderBy('group_key')->orderBy('id')->paginate(25)->withQueryString();
        $this->attachState($sources->getCollection(), $locale);

        return view('translation-engine::admin.list', [
            'sources' => $sources,
            'languages' => $languages,
            'locale' => $locale,
            'status' => $status,
            'group' => $group,
            'search' => $search,
            'groups' => $this->groups(),
            'counts' => $this->statusCounts($locale, $group),
        ]);
    }

    public function review(Request $request): View
    {
        $languages = $this->targets();
        $locale = $this->locale($request, $languages);

        $suggestions = TranslationSuggestion::query()
            ->pending()
            ->where('locale', $locale)
            ->whereHas('source', fn (Builder $q) => $q->where('active', true))
            ->with('source')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        $published = Translation::query()
            ->where('locale', $locale)
            ->whereIn('source_id', $suggestions->getCollection()->pluck('source_id'))
            ->get()
            ->keyBy('source_id');

        return view('translation-engine::admin.review', [
            'suggestions' => $suggestions,
            'published' => $published,
            'languages' => $languages,
            'locale' => $locale,
            'pendingCounts' => $this->pendingCounts(),
        ]);
    }

    public function show(Request $request, TranslationSource $source): View
    {
        $languages = $this->targets();
        $locale = $this->locale($request, $languages);

        $translation = Translation::query()->where('source_id', $source->id)->where('locale', $locale)->first();

        return view('translation-engine::admin.show', [
            'source' => $source,
            'languages' => $languages,
            'locale' => $locale,
            'translation' => $translation,
            'suggestion' => TranslationSuggestion::query()->pending()->where('source_id', $source->id)->where('locale', $locale)->latest('id')->first(),
            'lastRequest' => TranslationRequest::query()->where('source_id', $source->id)->where('locale', $locale)->latest('id')->first(),
            'revisions' => $translation ? $translation->revisions()->with('author')->limit(20)->get() : collect(),
            'pendingCounts' => TranslationSuggestion::query()->pending()->where('source_id', $source->id)
                ->selectRaw('locale, count(*) as total')->groupBy('locale')->pluck('total', 'locale'),
            'canGenerate' => $this->manager->enabled(),
            'back' => $this->safeBack($request),
        ]);
    }

    public function update(Request $request, TranslationSource $source, string $locale): RedirectResponse
    {
        $this->assertTarget($locale);

        $data = $request->validate([
            'value' => ['required', 'string', 'max:20000'],
            'revision' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->attempt(
            fn () => $this->approvals->saveManual($source, $locale, $data['value'], isset($data['revision']) ? (int) $data['revision'] : null, $request->user()?->id),
            'Translation saved and published.',
        );
    }

    public function decide(Request $request, TranslationSuggestion $suggestion): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'edit', 'keep'])],
            'value' => ['nullable', 'required_if:decision,edit', 'string', 'max:20000'],
        ]);

        $userId = $request->user()?->id;

        // Each language is decided on its own: say so when another one still waits for this field.
        $others = TranslationSuggestion::query()->pending()
            ->where('source_id', $suggestion->source_id)
            ->where('locale', '!=', $suggestion->locale)
            ->pluck('locale')->unique();
        $also = $others->isEmpty() ? '' : ' '.Language::query()->whereIn('code', $others)->ordered()->pluck('name')->join(', ', ' and ')
            .' still '.($others->count() === 1 ? 'has' : 'have').' a suggestion for this field waiting; switch language above to decide it.';

        $response = match ($data['decision']) {
            'accept' => $this->attempt(fn () => $this->approvals->accept($suggestion, $userId), 'Suggestion accepted. It replaced the published translation.'.$also),
            'edit' => $this->attempt(fn () => $this->approvals->accept($suggestion, $userId, (string) $data['value']), 'Your edited translation replaced the published one.'.$also),
            'keep' => $this->attempt(fn () => $this->approvals->keepExisting($suggestion, $userId), 'Kept the existing translation. The suggestion was closed and will not be made again.'.$also),
        };

        return $response;
    }

    public function restore(Request $request, TranslationRevision $revision): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->approvals->restore($revision, $request->user()?->id),
            'Version '.$revision->revision.' is live again (saved as a new version).',
        );
    }

    public function regenerate(TranslationSource $source, string $locale): RedirectResponse
    {
        $this->assertTarget($locale);

        if (! $this->manager->enabled()) {
            return $this->backToAlert()->withErrors(['translation' => 'Making translations is switched off. Turn it on in Admin > Translations > Translator.']);
        }

        if (! $source->active) {
            return $this->backToAlert()->withErrors(['translation' => 'This English field is empty or hidden, so it is not translated.']);
        }

        $this->manager->requestFresh($source, $locale);

        return $this->backToAlert()->with('status', 'A fresh translation was requested. It appears here as a suggestion; the published text stays until you accept it.');
    }

    public function retry(TranslationRequest $translationRequest): RedirectResponse
    {
        if ($translationRequest->status !== TranslationRequest::FAILED) {
            return $this->backToAlert()->withErrors(['translation' => 'Only failed work can be tried again.']);
        }

        if (! $this->manager->enabled()) {
            return $this->backToAlert()->withErrors(['translation' => 'Making translations is switched off. Turn it on in Admin > Translations > Translator.']);
        }

        RetryFailedCommand::reset($translationRequest);
        $this->manager->dispatch([$translationRequest]);

        return $this->backToAlert()->with('status', 'Queued again.');
    }

    public function memory(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $locale = (string) $request->query('locale', '');

        $entries = TranslationMemory::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('source_text', 'like', '%'.$search.'%')->orWhere('value', 'like', '%'.$search.'%')))
            ->when($locale !== '', fn (Builder $q) => $q->where('target_locale', $locale))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('translation-engine::admin.memory', [
            'entries' => $entries,
            'search' => $search,
            'locale' => $locale,
            'languages' => $this->targets(),
        ]);
    }

    public function toggleMemory(TranslationMemory $memory): RedirectResponse
    {
        $memory->forceFill(['reusable' => ! $memory->reusable])->save();

        // Switched off here: not offered to other projects either (shared memory).
        if (! $memory->reusable) {
            app(SharedMemory::class)->withdraw($memory->memory_key);
        }

        return $this->backToAlert()->with('status', $memory->reusable
            ? 'This saved translation may be reused again.'
            : 'This saved translation will not be reused. It is kept for the record.');
    }

    /** @param callable():mixed $action */
    private function attempt(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (TranslationConflict $e) {
            return $this->backToAlert()->withInput()->withErrors(['translation' => $e->getMessage()]);
        }

        return $this->backToAlert()->with('status', $success);
    }

    /** Back to the same page, scrolled to the message, so the result is seen even on a phone. */
    private function backToAlert(): RedirectResponse
    {
        return redirect()->to(strtok(url()->previous(), '#').'#admin-alert');
    }

    /** @return Collection<int,Language> */
    private function targets(): Collection
    {
        return Language::query()->targets()->ordered()->get();
    }

    private function locale(Request $request, Collection $languages): string
    {
        $locale = (string) $request->query('locale', '');

        return $languages->contains('code', $locale) ? $locale : (string) ($languages->first()->code ?? '');
    }

    private function assertTarget(string $locale): void
    {
        abort_unless(Language::query()->targets()->where('code', $locale)->exists(), 404);
    }

    private function filterByStatus(Builder $query, string $status, string $locale): void
    {
        $translated = fn (Builder $q) => $q->where('locale', $locale);

        match ($status) {
            'missing' => $query->whereDoesntHave('translations', $translated),
            'current' => $query->whereHas('translations', fn (Builder $q) => $q->where('locale', $locale)->whereColumn('translations.source_hash', 'translation_sources.source_hash')),
            'outdated' => $query->whereHas('translations', fn (Builder $q) => $q->where('locale', $locale)->whereColumn('translations.source_hash', '!=', 'translation_sources.source_hash')),
            'pending' => $query->whereHas('suggestions', fn (Builder $q) => $q->where('locale', $locale)->where('status', TranslationSuggestion::PENDING)),
            'queued' => $query->whereHas('requests', fn (Builder $q) => $q->where('locale', $locale)->whereIn('status', TranslationRequest::OPEN)),
            'failed' => $query->whereHas('requests', fn (Builder $q) => $q->where('locale', $locale)->where('status', TranslationRequest::FAILED)
                ->whereColumn('translation_requests.source_version', 'translation_sources.source_version')),
            default => null,
        };
    }

    /** @return array<string,int> */
    private function statusCounts(string $locale, string $group): array
    {
        $counts = [];

        foreach (array_keys(self::STATUSES) as $status) {
            $query = TranslationSource::query()->where('active', true)->when($group !== '', fn (Builder $q) => $q->where('group_key', $group));
            $this->filterByStatus($query, $status, $locale);
            $counts[$status] = $query->count();
        }

        return $counts;
    }

    /** Loads the translation, waiting suggestion and newest work of each source in a few queries. */
    private function attachState(Collection $sources, string $locale): void
    {
        $ids = $sources->pluck('id');

        $translations = Translation::query()->where('locale', $locale)->whereIn('source_id', $ids)->get()->keyBy('source_id');
        $suggestions = TranslationSuggestion::query()->pending()->where('locale', $locale)->whereIn('source_id', $ids)->get()->keyBy('source_id');
        $requests = TranslationRequest::query()->where('locale', $locale)->whereIn('source_id', $ids)->orderBy('id')->get()->keyBy('source_id');

        foreach ($sources as $source) {
            $translation = $translations->get($source->id);
            $suggestion = $suggestions->get($source->id);
            $request = $requests->get($source->id);

            $source->setAttribute('current_translation', $translation);
            $source->setAttribute('pending_suggestion', $suggestion);
            $source->setAttribute('state', self::state($source, $translation, $suggestion, $request));
        }
    }

    /**
     * The admin page where the English of this part of the site is edited,
     * for the "Back to …" link. Null for an unknown part.
     *
     * @return array{url:string,label:string}|null
     */
    public static function editPageFor(?string $group): ?array
    {
        if ($group === null || $group === '') {
            return null;
        }

        // From the source providers: the readable name and the page where the source text is edited.
        $entry = app(TranslationRegistry::class)->groups()[$group] ?? null;

        return $entry !== null && ($entry['url'] ?? null) !== null
            ? ['url' => (string) $entry['url'], 'label' => (string) $entry['label']]
            : null;
    }

    /**
     * The part of the site the admin came from (?group=landing_products, or the
     * field being viewed). Kept on every translation tab so the "Back to …" link
     * and the left menu still show that section. Null when there is none.
     */
    public static function contextGroup(): ?string
    {
        $request = request();

        // Worked out once per request (the menu, the tabs and the back link all ask).
        if ($request->attributes->has('translation_context_group')) {
            return $request->attributes->get('translation_context_group');
        }

        $group = (string) $request->query('group', '');
        $source = $request->route('source');

        if ($group === '' && $source instanceof TranslationSource) {
            $group = (string) $source->group_key;
        }

        $group = $group !== '' && self::editPageFor($group) !== null ? $group : null;
        $request->attributes->set('translation_context_group', $group);

        return $group;
    }

    /**
     * Where a field sits on the site, for the Review cards: the section's name
     * (with a link to edit its English) and the field's own name.
     *
     * @return array{section:string,url:?string,field:string}
     */
    public static function placeOf(TranslationSource $source): array
    {
        $edit = self::editPageFor($source->group_key);
        $label = (string) $source->label;
        $section = $edit['label'] ?? (string) ($source->group_key ?: 'Website');
        $field = str_starts_with($label, $section.' › ') ? substr($label, strlen($section.' › ')) : $label;

        return ['section' => $section, 'url' => $edit['url'] ?? null, 'field' => $field !== '' ? $field : $label];
    }

    /** Where a translation came from, in plain words. */
    public static function originLabel(?string $origin): string
    {
        return [
            'ai' => 'AI translation',
            'fake' => 'Demo text',
            'memory' => 'From saved memory',
            'history' => 'Earlier approved version',
            'manual' => 'Written by an admin',
            'restored' => 'Restored older version',
        ][$origin] ?? ucfirst((string) $origin);
    }

    public static function state(TranslationSource $source, ?Translation $translation, ?TranslationSuggestion $suggestion, ?TranslationRequest $request): string
    {
        return match (true) {
            $suggestion !== null => 'pending',
            $request && $request->source_version === $source->source_version && $request->status === TranslationRequest::FAILED => 'failed',
            $request && in_array($request->status, TranslationRequest::OPEN, true) => 'queued',
            $translation && $translation->isCurrentFor($source) => 'current',
            $translation !== null => 'outdated',
            default => 'missing',
        };
    }

    /** @return array<string,string> group key => readable name */
    private function groups(): array
    {
        $names = array_map(fn (array $entry) => (string) ($entry['list_label'] ?? $entry['label']), app(TranslationRegistry::class)->groups());

        $used = TranslationSource::query()->where('active', true)->distinct()->pluck('group_key')->filter()->all();

        return collect($names)->filter(fn ($name, $key) => in_array($key, $used, true))->all();
    }

    /** @return array<string,int> */
    private function pendingCounts(): array
    {
        return TranslationSuggestion::query()->pending()
            ->whereHas('source', fn (Builder $q) => $q->where('active', true))
            ->selectRaw('locale, count(*) as total')->groupBy('locale')->pluck('total', 'locale')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Live status for the loading indicators: how much work is still being done, and,
     * for the fields named in ?ids=, what happened to each language so far.
     * Read-only, cheap, and never contains text or keys.
     */
    public function progress(Request $request, ChangeReport $report): JsonResponse
    {
        $ids = collect(explode(',', (string) $request->query('ids')))
            ->filter(fn ($id) => ctype_digit(trim($id)))->map(fn ($id) => (int) $id)->unique()->take(200)->values()->all();

        return response()->json([
            'open' => TranslationRequest::query()->whereIn('status', TranslationRequest::OPEN)->count(),
            'summary' => $ids !== [] ? $report->summary($ids) : null,
        ])->header('Cache-Control', 'no-store');
    }

    /** @return array<string,mixed> what the admin may see about the setup (never the key itself) */
    private function settingsStatus(): array
    {
        $key = (string) config('translation.api.key');

        return [
            'enabled' => $this->manager->enabled(),
            'driver' => (string) config('translation.driver'),
            'model' => config('translation.api.model'),
            'key_set' => $key !== '',
            'key_hint' => $key !== '' ? '…'.substr($key, -4) : null,
            'queue' => config('translation.queue.connection') ?: config('queue.default'),
        ];
    }

    private function safeBack(Request $request): string
    {
        $back = (string) $request->query('back', '');

        return str_starts_with($back, route('translation-engine.index')) ? $back : route('translation-engine.list', ['locale' => $request->query('locale')]);
    }
}
