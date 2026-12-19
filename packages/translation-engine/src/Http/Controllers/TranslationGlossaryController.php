<?php

namespace Itqan\TranslationEngine\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Itqan\ApiGateway\Models\ApiSettingChange;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\TranslationGlossaryTerm;
use Itqan\TranslationEngine\TranslationGlossary;
use Itqan\TranslationEngine\TranslationManager;
use Itqan\TranslationEngine\TranslatorStatus;

/**
 * Admin > Translations > Glossary: words that are never translated
 * (brand, product and people's names). Every change is recorded in the
 * translator's settings history.
 */
class TranslationGlossaryController extends Controller
{
    public function __construct(private readonly TranslationGlossary $glossary) {}

    public function index(): View
    {
        abort_unless(TranslationManager::ready(), 500, 'Please run the database migrations first (php artisan migrate).');

        return view('translation-engine::admin.glossary', [
            'terms' => TranslationGlossaryTerm::query()->orderBy('term')->get(),
            'broken' => $this->glossary->brokenTranslations(),
            'languages' => Language::query()->ordered()->get()->keyBy('code'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['term' => trim((string) $request->input('term'))]);

        $data = $request->validate([
            'term' => ['required', 'string', 'min:2', 'max:100', Rule::unique('translation_glossary_terms', 'term'), function (string $attribute, string $value, $fail): void {
                if (TranslationGlossaryTerm::query()->whereRaw('lower(term) = ?', [mb_strtolower($value)])->exists()) {
                    $fail('“'.$value.'” is already in the glossary.');
                }
            }],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['term' => 'word']);

        $term = TranslationGlossaryTerm::query()->create([
            'term' => $data['term'],
            'note' => $data['note'] ?? null,
            'created_by' => $request->user()?->id,
        ]);

        $this->audit($request, null, $term->term);

        $broken = $this->glossary->brokenTranslations()[$term->term]->count();

        return $this->back()->with('status', '“'.$term->term.'” added. New translations will keep it as written.'
            .($broken > 0 ? ' '.$broken.' published '.Str::plural('translation', $broken).' change it: use “Translate again” below.' : ''));
    }

    public function destroy(Request $request, TranslationGlossaryTerm $term): RedirectResponse
    {
        $term->delete();
        $this->audit($request, $term->term, null);

        return $this->back()->with('status', '“'.$term->term.'” removed. New translations may translate it.');
    }

    /** Asks for new translations of the published texts that change this word; they arrive in Review. */
    public function retranslate(TranslationGlossaryTerm $term, TranslationManager $manager): RedirectResponse
    {
        $translations = $this->glossary->brokenTranslations()[$term->term] ?? collect();

        foreach ($translations as $translation) {
            $manager->requestFresh($translation->source, $translation->locale);
        }

        $count = $translations->count();

        return $this->back()->with('status', $count > 0
            ? $count.' '.Str::plural('text', $count).' sent to the translator again. The new versions wait in Review for your approval.'
            : 'Nothing to translate again: every published translation keeps “'.$term->term.'”.');
    }

    private function audit(Request $request, ?string $old, ?string $new): void
    {
        ApiSettingChange::query()->create([
            'integration_key' => TranslatorStatus::MAIN,
            'user_id' => $request->user()?->id,
            'field' => 'glossary',
            'old_value' => $old,
            'new_value' => $new,
        ]);
    }

    private function back(): RedirectResponse
    {
        // The same page it was sent from, so a ?group=… (Back to …) is kept.
        $previous = (string) strtok(url()->previous(), '#');
        $page = route('translation-engine.glossary');

        return redirect()->to((str_starts_with($previous, $page) ? $previous : $page).'#admin-alert');
    }
}
