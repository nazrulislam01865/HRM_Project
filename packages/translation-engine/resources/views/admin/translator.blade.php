@extends(config('translation.admin.layout'))

@section('title', 'Translator')

@section('content')
@include('translation-engine::admin.partials.back')
@php
  $stateClass = match ($state) {
    'operational' => 'tr-state-current',
    'demo' => 'tr-state-queued',
    'degraded', 'paused' => 'tr-state-outdated',
    default => 'tr-state-failed',
  };
  $money = fn ($value) => '$' . number_format((float) $value, (float) $value > 0 && (float) $value < 1 ? 4 : 2);
  $budgetUsed = $health['budget'] ? min(100, (int) floor($health['month_cost'] / max(0.0001, $health['budget']) * 100)) : null;
@endphp

<div class="page-head">
  <div>
    <h2>Translator.</h2>
    @if(config('translation.admin.show_help', true))<p>The service that writes the Bangla and Chinese translations. Check its health and costs, test the connection, switch it off, and see every problem in one place.</p>@endif
  </div>
</div>

@include('translation-engine::admin.partials.nav')

<section class="card api-status" aria-labelledby="api-status-title">
  <div class="api-status-head">
    <div>
      <p class="tr-kicker">{{ $integration->name }}</p>
      <h3 id="api-status-title">
        <span class="tr-state {{ $stateClass }}">{{ \Itqan\TranslationEngine\TranslatorStatus::LABELS[$state] ?? $state }}</span>
      </h3>
    </div>
    <div class="button-row">
      <form method="POST" action="{{ route('translation-engine.translator.test') }}">
        @csrf
        <button class="btn small" type="submit">Test connection</button>
      </form>
      @if($integration->circuitOpen())
        <form method="POST" action="{{ route('translation-engine.translator.resume') }}">
          @csrf
          <button class="btn small" type="submit">Resume now</button>
        </form>
      @endif
      <form method="POST" action="{{ route('translation-engine.translator.toggle') }}"
        onsubmit="return {{ $integration->enabled ? "confirm('Switch the translator off? Nothing will be sent to it. Work waits and continues when you switch it back on.')" : 'true' }}">
        @csrf
        <input type="hidden" name="enabled" value="{{ $integration->enabled ? 0 : 1 }}">
        <button class="btn small {{ $integration->enabled ? 'danger' : 'primary' }}" type="submit">{{ $integration->enabled ? 'Switch off' : 'Switch on' }}</button>
      </form>
    </div>
  </div>

  <dl class="tr-setup-list api-facts">
    <div>
      <dt>Translator</dt>
      <dd>
        @if($env['driver'] === 'fake')
          <strong>Demo</strong><span class="help">Free; not a real translation.</span>
        @else
          <strong>{{ $env['driver'] === 'openai' ? 'OpenAI' : $env['driver'] }}</strong>
          <span class="help">{{ $env['model'] ?: 'Model not set' }}</span>
        @endif
      </dd>
    </div>
    <div>
      <dt>API key</dt>
      <dd>{{ $env['key_hint'] ? 'Saved on the server (ends ' . $env['key_hint'] . ')' : 'Not set' }}<span class="help">{{ $env['key_source'] === 'admin' ? 'Set in this page. Stored encrypted, never shown.' : ($env['key_source'] === '.env' ? 'From .env on the server. Never shown here.' : 'Add it in the form below.') }}</span></dd>
    </div>
    <div>
      <dt>Last success / failure</dt>
      <dd>
        <span>{{ $integration->last_success_at?->diffForHumans() ?? 'never' }}</span>
        <span class="help">Failure: {{ $integration->last_failure_at?->diffForHumans() ?? 'never' }}</span>
      </dd>
    </div>
    <div>
      <dt>Making translations</dt>
      <dd>{{ $env['enabled'] ? 'On' : 'Off' }} <span class="help">{{ $env['enabled'] ? 'Queue: ' . $env['queue'] : 'English edits are tracked; nothing is translated' }}</span></dd>
    </div>
  </dl>
</section>

@include('translation-engine::admin.partials.notice-board', ['notices' => $notices, 'failed' => $failed, 'waiting' => $waiting, 'integration' => $integration])

<div class="grid two api-grid">
  <section class="card" aria-labelledby="api-health-title">
    <h3 id="api-health-title">Health, last 24 hours</h3>
    <ul class="api-stats">
      <li><strong>{{ $health['calls_24h'] }}</strong><span>translations asked for</span></li>
      <li><strong>{{ $health['success_rate'] === null ? '–' : $health['success_rate'] . '%' }}</strong><span>worked</span></li>
      <li><strong>{{ $health['retries_24h'] }}</strong><span>automatic retries</span></li>
      <li><strong>{{ $health['average_ms'] ? number_format($health['average_ms'] / 1000, 1) . ' s' : '–' }}</strong><span>average time</span></li>
    </ul>
    <p class="help">Temporary problems are retried 3 times (after about 5, 15 and 45 seconds). After {{ (int) config('integrations.defaults.circuit_failures') }} failures in a row, calls pause for {{ (int) ceil(config('integrations.defaults.circuit_cooldown') / 60) }} minutes.</p>
  </section>

  <section class="card" aria-labelledby="api-usage-title">
    <h3 id="api-usage-title">Usage this month</h3>
    <ul class="api-stats">
      <li><strong>{{ number_format($health['month_calls']) }}</strong><span>calls</span></li>
      <li><strong>{{ number_format($health['month_input_tokens']) }}</strong><span>tokens sent</span></li>
      <li><strong>{{ number_format($health['month_output_tokens']) }}</strong><span>tokens received</span></li>
      <li><strong>{{ $integration->hasPrices() ? $money($health['month_cost']) : '–' }}</strong><span>{{ $health['budget'] ? 'of ' . $money($health['budget']) . ' budget' : 'cost' }}</span></li>
    </ul>
    @if($budgetUsed !== null)
      <div class="tr-progress api-budget {{ $budgetUsed >= 80 ? 'is-high' : '' }}" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $budgetUsed }}" aria-label="Budget used">
        <span style="width: {{ $budgetUsed }}%"></span>
      </div>
      <p class="help">{{ $budgetUsed }}% of the monthly budget used. At 100% the translator pauses by itself until next month.</p>
    @else
      <p class="help">{{ $integration->hasPrices() ? 'No budget limit set.' : 'Set the prices below to see the cost and use a budget limit.' }}</p>
    @endif
  </section>
</div>

<form class="form-card api-settings" method="POST" action="{{ route('translation-engine.translator.connection') }}" aria-labelledby="api-connection-title" autocomplete="off">
  @csrf
  @method('PUT')
  <h3 id="api-connection-title">Service, model and key</h3>
  <p class="help">Leave the key empty to keep the current one.</p>
  <div class="form-grid">
    <div class="field">
      <label for="making">Making translations</label>
      <select id="making" name="making">
        <option value="on" @selected(old('making', $env['enabled'] ? 'on' : 'off') === 'on')>On: new and changed English is translated</option>
        <option value="off" @selected(old('making', $env['enabled'] ? 'on' : 'off') === 'off')>Off: English edits are tracked, nothing is translated</option>
      </select>
    </div>
    <div class="field">
      <label for="service">Service</label>
      <select id="service" name="service" onchange="document.getElementById('api-url-field').hidden = this.value !== 'compatible'">
        @php($chosen = old('service', $env['service']))
        <option value="openai" @selected($chosen === 'openai')>OpenAI</option>
        <option value="compatible" @selected($chosen === 'compatible')>Another AI with an OpenAI-style API</option>
        <option value="demo" @selected($chosen === 'demo')>Demo (free, not a real translation)</option>
      </select>
    </div>
    <div class="field" id="api-url-field" @if($chosen !== 'compatible') hidden @endif>
      <label for="api_url">Service address</label>
      <input id="api_url" name="api_url" type="url" maxlength="300" value="{{ old('api_url', $env['service'] === 'compatible' ? $env['url'] : '') }}" placeholder="https://api.example.com/v1/chat/completions">
      @error('api_url')<span class="help error">{{ $message }}</span>@enderror
      <span class="help">Must be https:// and a real website name. The key is sent only to this website.</span>
    </div>
    <div class="field">
      <label for="model">Model</label>
      <input id="model" name="model" maxlength="120" value="{{ old('model', $env['model']) }}" placeholder="e.g. gpt-6-luna" autocapitalize="off" spellcheck="false">
      @error('model')<span class="help error">{{ $message }}</span>@enderror
    </div>
    <div class="field">
      <label for="api_key">API key</label>
      <input id="api_key" name="api_key" type="password" maxlength="500" autocomplete="new-password" placeholder="{{ $env['key_hint'] ? 'Saved (ends ' . $env['key_hint'] . ')' : 'Paste the key' }}">
      @error('api_key')<span class="help error">{{ $message }}</span>@enderror
      <span class="help">Stored encrypted. It is never shown again, not even to admins.</span>
    </div>
  </div>
  <div class="button-row"><button class="btn primary" type="submit">Save service settings</button></div>
</form>

<form class="form-card api-settings" method="POST" action="{{ route('translation-engine.translator.update') }}" aria-labelledby="api-settings-title">
  @csrf
  @method('PUT')
  <h3 id="api-settings-title">Settings</h3>
  <p class="help">Every change here is recorded in the history below.</p>
  <div class="form-grid">
    <div class="field">
      <label for="owner_name">Owner (responsible person)</label>
      <input id="owner_name" name="owner_name" value="{{ old('owner_name', $integration->owner_name) }}" maxlength="120" autocomplete="name">
    </div>
    <div class="field">
      <label for="alert_email">Alert email</label>
      <input id="alert_email" name="alert_email" type="email" value="{{ old('alert_email', $integration->alert_email) }}" maxlength="190" autocomplete="email">
      <span class="help">Gets an email when the key fails, credit runs out, the budget is used up or calls pause after failures. At most once an hour per problem.</span>
    </div>
    <div class="field">
      <label for="monthly_budget_usd">Monthly budget (USD)</label>
      <input id="monthly_budget_usd" name="monthly_budget_usd" type="number" min="0" step="0.01" inputmode="decimal" value="{{ old('monthly_budget_usd', $integration->monthly_budget_usd) }}" placeholder="No limit">
      <span class="help">When this month's cost reaches it, the translator pauses until next month. Empty = no limit.</span>
    </div>
    <div class="field api-prices">
      <span class="api-label">Model prices (USD per million tokens)</span>
      <div class="api-price-pair">
        <label for="input_price_per_million" class="sr-only">Input price</label>
        <input id="input_price_per_million" name="input_price_per_million" type="number" min="0" step="0.0001" inputmode="decimal" value="{{ old('input_price_per_million', $integration->input_price_per_million) }}" placeholder="Input">
        <label for="cached_input_price_per_million" class="sr-only">Cached input price</label>
        <input id="cached_input_price_per_million" name="cached_input_price_per_million" type="number" min="0" step="0.0001" inputmode="decimal" value="{{ old('cached_input_price_per_million', $integration->cached_input_price_per_million) }}" placeholder="Cached">
        <label for="output_price_per_million" class="sr-only">Output price</label>
        <input id="output_price_per_million" name="output_price_per_million" type="number" min="0" step="0.0001" inputmode="decimal" value="{{ old('output_price_per_million', $integration->output_price_per_million) }}" placeholder="Output">
      </div>
      <span class="help">Copy them from OpenAI's pricing page for {{ $env['model'] ?: 'your model' }}. Input, cached input and output. Cached input is the cheaper price for the repeated start of the instructions; empty = charged as normal input. Used for cost, the budget and estimates.</span>
    </div>
  </div>
  <div class="button-row"><button class="btn primary" type="submit">Save settings</button></div>
</form>

<section class="card api-log" aria-labelledby="api-log-title">
  <h3 id="api-log-title">Activity log</h3>
  <p class="help">The last {{ $calls->count() }} calls. One tracking ID joins a call and its retries. The text sent and the key are never stored.</p>
  @if($calls->isEmpty())
    <p class="tr-meta">No calls yet.</p>
  @else
    <div class="table-wrap">
      <table class="admin-table api-table">
        <thead>
          <tr><th scope="col">When</th><th scope="col">What</th><th scope="col">Result</th><th scope="col">Time</th><th scope="col">Tokens</th><th scope="col">Tracking ID</th></tr>
        </thead>
        <tbody>
          @foreach($calls as $call)
            <tr>
              <td>{{ $call->created_at?->format('d M H:i:s') }}</td>
              <td>{{ $call->operation === 'test_connection' ? 'Connection test' : 'Translate' }}<span class="help">Try {{ $call->attempt }}@if($call->reference) · {{ \Illuminate\Support\Str::limit($call->reference, 40) }}@endif</span></td>
              <td>
                <span class="tr-state {{ match ($call->outcome) { 'success' => 'tr-state-current', 'retrying' => 'tr-state-queued', default => 'tr-state-failed' } }}">{{ match ($call->outcome) { 'success' => 'Worked', 'retrying' => 'Retrying', default => 'Failed' } }}</span>
                @if($call->error_category)<span class="help">{{ \Itqan\ApiGateway\ApiCallException::label($call->error_category) }}@if($call->http_status) ({{ $call->http_status }})@endif</span>@endif
              </td>
              <td>{{ $call->duration_ms !== null ? number_format($call->duration_ms / 1000, 1) . ' s' : '–' }}</td>
              <td>{{ $call->input_tokens !== null ? number_format($call->input_tokens) . ' / ' . number_format((int) $call->output_tokens) : '–' }}@if($call->cost_usd !== null)<span class="help">{{ $money($call->cost_usd) }}</span>@endif</td>
              <td><code class="api-id" title="{{ $call->correlation_id }}">{{ \Illuminate\Support\Str::limit($call->correlation_id, 8, '') }}</code></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</section>

<section class="card api-changes" aria-labelledby="api-changes-title">
  <h3 id="api-changes-title">Settings history</h3>
  @forelse($changes as $change)
    <p class="tr-meta">
      {{ $change->created_at?->format('d M Y, H:i') }} · {{ $change->user?->name ?? 'Someone' }} changed <strong>{{ $fields[$change->field] ?? ucfirst($change->field) }}</strong>
      from “{{ $change->old_value ?? 'empty' }}” to “{{ $change->new_value ?? 'empty' }}”.
    </p>
  @empty
    <p class="tr-meta">No changes yet.</p>
  @endforelse
</section>
@endsection
