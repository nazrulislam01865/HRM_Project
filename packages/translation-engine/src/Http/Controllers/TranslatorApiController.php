<?php

namespace Itqan\TranslationEngine\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Itqan\ApiGateway\Models\ApiSettingChange;
use Itqan\TranslationEngine\Console\RetryFailedCommand;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\TranslatorSetting;
use Itqan\TranslationEngine\Providers\OpenAiTranslationProvider;
use Itqan\TranslationEngine\TranslationManager;
use Itqan\TranslationEngine\TranslatorSettings;
use Itqan\TranslationEngine\TranslatorStatus;

/**
 * Admin > Translations > Translator: the translator API's state, health,
 * usage, settings, notice board and activity log (API standard items 6, 7,
 * 8, 12, 22, 24, 25, 26). The API key is never shown, only its last 4 characters.
 */
class TranslatorApiController extends Controller
{
    /** Settings an admin may change here; every change is recorded. */
    private const FIELDS = [
        'owner_name' => 'Owner',
        'alert_email' => 'Alert email',
        'monthly_budget_usd' => 'Monthly budget (USD)',
        'input_price_per_million' => 'Input price per million tokens (USD)',
        'cached_input_price_per_million' => 'Cached input price per million tokens (USD)',
        'output_price_per_million' => 'Output price per million tokens (USD)',
    ];

    public function __construct(private readonly TranslatorStatus $status) {}

    public function show(): View
    {
        abort_unless(TranslationManager::ready() && TranslatorStatus::ready(), 500, 'Please run the database migrations first (php artisan migrate).');

        $integration = $this->status->integration();
        $health = $this->status->health($integration);
        $key = (string) config('translation.api.key');

        return view('translation-engine::admin.translator', [
            'integration' => $integration,
            'health' => $health,
            'state' => $this->status->state($integration, $health),
            'notices' => $this->status->notices($integration),
            'failed' => $this->status->failedQuery()->paginate(15)->withQueryString(),
            'waiting' => $this->status->waitingCount(),
            'calls' => $this->status->recentCalls($integration),
            'changes' => ApiSettingChange::query()->where('integration_key', $integration->key)->with('user')->latest('id')->limit(15)->get(),
            'languages' => Language::query()->ordered()->get(),
            'env' => [
                'enabled' => (bool) config('translation.enabled'),
                'driver' => (string) config('translation.driver'),
                'model' => (string) config('translation.api.model'),
                'key_hint' => TranslatorSettings::hint($key),
                'key_source' => TranslatorSettings::keySource(),
                'service' => TranslatorSettings::currentService(),
                'url' => (string) config('translation.api.url'),
                'queue' => config('translation.queue.connection') ?: config('queue.default'),
            ],
            'fields' => self::FIELDS + [
                'making' => 'Making translations',
                'service' => 'Service',
                'api_url' => 'Service address',
                'model' => 'Model',
                'api_key' => 'API key',
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'owner_name' => ['nullable', 'string', 'max:120'],
            'alert_email' => ['nullable', 'email', 'max:190'],
            'monthly_budget_usd' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'input_price_per_million' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'cached_input_price_per_million' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'output_price_per_million' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        $integration = $this->status->integration();
        $changed = 0;

        foreach (self::FIELDS as $field => $label) {
            $old = $integration->getRawOriginal($field);
            $new = isset($data[$field]) && $data[$field] !== '' ? trim((string) $data[$field]) : null;

            if ($this->same($old, $new)) {
                continue;
            }

            $integration->{$field} = $new;
            $this->audit($request, $field, $old, $new);
            $changed++;
        }

        $integration->save();

        return $this->back()->with('status', $changed ? 'Settings saved ('.$changed.' '.($changed === 1 ? 'change' : 'changes').', recorded in the history).' : 'Nothing changed.');
    }

    /**
     * Service, model, address, API key and the master on/off. Saved values win over
     * .env. The key is stored encrypted, never shown again and never written to the
     * history (only "changed").
     */
    public function connection(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'making' => ['required', 'in:on,off'],
            'service' => ['required', 'in:openai,compatible,demo'],
            'api_url' => ['nullable', 'string', 'max:300'],
            'model' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._:\\/\\-]+$/'],
            'api_key' => ['nullable', 'string', 'max:500'],
        ]);

        if (! Schema::hasTable('translator_settings')) {
            return $this->back()->withErrors(['translator' => 'These settings cannot be saved yet: the database needs updating first (php artisan migrate).'])->withInput($request->except('api_key'));
        }

        $service = $data['service'];
        $url = trim((string) ($data['api_url'] ?? ''));
        $key = trim((string) ($data['api_key'] ?? ''));

        if ($service === 'compatible') {
            if ($problem = TranslatorSettings::addressProblem($url)) {
                return $this->back()->withErrors(['api_url' => $problem])->withInput($request->except('api_key'));
            }
        } else {
            $url = '';
        }

        if ($key !== '' && preg_match('/\s/', $key)) {
            return $this->back()->withErrors(['api_key' => 'The key must not contain spaces.'])->withInput($request->except('api_key'));
        }

        $row = TranslatorSetting::slot(TranslatorSetting::PRIMARY);
        $changes = [
            'making' => [$row->enabled === null ? null : ($row->enabled ? 'on' : 'off'), $data['making']],
            'service' => [$row->service, $service],
            'api_url' => [$row->api_url, $url !== '' ? $url : null],
            'model' => [$row->model, trim((string) ($data['model'] ?? '')) ?: null],
        ];

        $row->enabled = $data['making'] === 'on';
        $row->service = $service;
        $row->api_url = $url !== '' ? $url : null;
        $row->model = $changes['model'][1];

        if ($key !== '') {
            $changes['api_key'] = [TranslatorSettings::hint((string) $row->api_key), TranslatorSettings::hint($key)];
            $row->api_key = $key;
        }

        $row->save();
        TranslatorSettings::forget();
        TranslatorSettings::apply();

        $count = 0;
        foreach ($changes as $field => [$old, $new]) {
            if (! $this->same($old, $new)) {
                $this->audit($request, $field, $old, $new);
                $count++;
            }
        }

        return $this->back()->with('status', $count ? 'Translator saved ('.$count.' '.($count === 1 ? 'change' : 'changes').', recorded in the history). The next translation uses it.' : 'Nothing changed.');
    }

    /** Switch the translator off or on. Off keeps all work waiting; on also clears a pause after failures. */
    public function toggle(Request $request): RedirectResponse
    {
        $integration = $this->status->integration();
        $on = $request->boolean('enabled');

        $integration->forceFill(['enabled' => $on] + ($on ? ['circuit_open_until' => null, 'consecutive_failures' => 0] : []))->save();
        $this->audit($request, 'enabled', $on ? 'off' : 'on', $on ? 'on' : 'off');

        if ($on) {
            // Config was loaded before this save; refresh so enabled() sees "on", then
            // catch up on English that was edited while translation was off.
            TranslatorSettings::forget();
            TranslatorSettings::apply();
            $manager = app(TranslationManager::class);
            $manager->dispatch($manager->queueOutdated());
        }

        return $this->back()->with('status', $on
            ? 'Translator switched on. Waiting work starts within 5 minutes.'
            : 'Translator switched off. Nothing is sent; work waits until you switch it on.');
    }

    /** Ends a pause after repeated failures, once the cause is fixed. */
    public function resume(Request $request): RedirectResponse
    {
        $integration = $this->status->integration();
        $integration->forceFill(['circuit_open_until' => null, 'consecutive_failures' => 0])->save();
        $this->audit($request, 'circuit', 'paused', 'resumed');

        return $this->back()->with('status', 'Resumed. Waiting work starts within 5 minutes.');
    }

    public function test(OpenAiTranslationProvider $provider): RedirectResponse
    {
        if (config('translation.driver') !== 'openai') {
            return $this->back()->with('status', 'The demo translator is in use (TRANSLATION_DRIVER=fake). It needs no connection. Set TRANSLATION_DRIVER=openai to test OpenAI.');
        }

        $result = $provider->testConnection();
        $message = $result['message'].($result['correlation_id'] ? ' Tracking ID: '.$result['correlation_id'] : '');

        return $result['ok']
            ? $this->back()->with('status', $message)
            : $this->back()->withErrors(['translator' => $message]);
    }

    public function retryFailed(TranslationManager $manager): RedirectResponse
    {
        if (! $manager->enabled()) {
            return $this->back()->withErrors(['translator' => 'Making translations is switched off. Turn it on in Admin > Translations > Translator.']);
        }

        $failed = $this->status->failedQuery()->get();

        foreach ($failed as $request) {
            RetryFailedCommand::reset($request);
        }

        $manager->dispatch($failed->all());

        return $this->back()->with('status', $failed->count().' failed '.($failed->count() === 1 ? 'translation' : 'translations').' queued again.');
    }

    private function audit(Request $request, string $field, mixed $old, mixed $new): void
    {
        ApiSettingChange::query()->create([
            'integration_key' => $this->status->integration()->key,
            'user_id' => $request->user()?->id,
            'field' => $field,
            'old_value' => $old === null ? null : mb_substr((string) $old, 0, 255),
            'new_value' => $new === null ? null : mb_substr((string) $new, 0, 255),
        ]);
    }

    private function same(mixed $old, mixed $new): bool
    {
        if ($old === null || $new === null) {
            return $old === $new;
        }

        return is_numeric($old) && is_numeric($new) ? (float) $old === (float) $new : (string) $old === (string) $new;
    }

    private function back(): RedirectResponse
    {
        // The same page it was sent from, so a ?group=… (Back to …) is kept.
        $previous = (string) strtok(url()->previous(), '#');
        $page = route('translation-engine.translator');

        return redirect()->to((str_starts_with($previous, $page) ? $previous : $page).'#admin-alert');
    }
}
