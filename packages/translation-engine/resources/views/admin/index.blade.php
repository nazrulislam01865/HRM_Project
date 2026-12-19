@extends(config('translation.admin.layout'))

@section('title', 'Translations')

@section('content')
@include('translation-engine::admin.partials.back')
<div class="page-head">
  <div>
    <h2>Translations.</h2>
    @if(config('translation.admin.show_help', true))<p>Copies of the English text in other languages. English stays the original. Each language is checked and approved on its own, and nothing is shown to users until a language is switched on.</p>@endif
  </div>
</div>

@include('translation-engine::admin.partials.nav')
<div data-tr-live-region>

@if($board['notices'] !== [] || $board['failedTotal'] > 0)
  @include('translation-engine::admin.partials.notice-board', $board + ['compact' => true])
@endif

<section class="card tr-setup" aria-labelledby="tr-setup-title">
  <h3 id="tr-setup-title">Setup</h3>
  <dl class="tr-setup-list">
    <div>
      <dt>Making translations</dt>
      <dd>
        <span class="tr-state {{ $settings['enabled'] ? 'tr-state-current' : 'tr-state-missing' }}">{{ $settings['enabled'] ? 'On' : 'Off' }}</span>
        @unless($settings['enabled'])@if(config('translation.admin.show_help', true))<span class="help">English edits are still tracked. Turn it on in Translations > Translator.</span>@endif@endunless
      </dd>
    </div>
    <div>
      <dt>Translator</dt>
      <dd>
        @if($settings['driver'] === 'fake')
          <strong>Demo</strong> <span class="help">Free. It does not translate: it puts “[বাংলা ডেমো]” or “[中文演示]” in front of the English so you can try the workflow.</span>
        @else
          <strong>{{ ucfirst($settings['driver']) }}</strong>@if($settings['model']) · {{ $settings['model'] }}@endif
        @endif
      </dd>
    </div>
    <div>
      <dt>API key</dt>
      <dd>{{ $settings['key_set'] ? 'Saved on the server (ends ' . $settings['key_hint'] . ')' : 'Not set (not needed for the demo)' }}</dd>
    </div>
    <div>
      <dt>Background queue</dt>
      <dd>{{ $settings['queue'] }} <a class="help" href="{{ route('translation-engine.translator') }}">Health, costs and settings →</a></dd>
    </div>
  </dl>
</section>

<div class="grid two tr-language-grid">
  @foreach($rows as $row)
    @php
      $language = $row['language'];
      $percent = $row['total'] > 0 ? (int) floor($row['current'] / $row['total'] * 100) : 0;
      $link = fn ($status) => route('translation-engine.list', ['locale' => $language->code, 'status' => $status]);
    @endphp
    <section class="card tr-language" aria-labelledby="tr-lang-{{ $language->code }}">
      <div class="tr-language-head">
        <div>
          <h3 id="tr-lang-{{ $language->code }}">{{ $language->name }}</h3>
          <p class="tr-native" lang="{{ $language->code }}">{{ $language->native_name }}</p>
        </div>
        <div class="metric">{{ $percent }}%</div>
      </div>
      <div class="tr-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="{{ $language->name }} up to date">
        <span style="width: {{ $percent }}%"></span>
      </div>
      <p class="help">{{ $row['current'] }} of {{ $row['total'] }} English fields have an up-to-date translation.</p>

      <ul class="tr-counts">
        <li><a href="{{ route('translation-engine.review', ['locale' => $language->code]) }}"><strong>{{ $row['pending'] }}</strong> waiting for review</a></li>
        <li><a href="{{ $link('outdated') }}"><strong>{{ $row['outdated'] }}</strong> outdated</a></li>
        <li><a href="{{ $link('missing') }}"><strong>{{ $row['missing'] }}</strong> missing</a></li>
        <li><a href="{{ $link('queued') }}"><strong>{{ $row['queued'] }}</strong> queued</a></li>
        <li><a href="{{ $link('failed') }}"><strong>{{ $row['failed'] }}</strong> failed</a></li>
        <li><span><strong>{{ $row['reused'] }}</strong> reused for free</span></li>
      </ul>

      <form class="tr-switch" method="POST" action="{{ route('translation-engine.languages.update', $language) }}">
        @csrf
        @method('PUT')
        <label class="check-row">
          <input type="hidden" name="auto_translate" value="0">
          <input type="checkbox" name="auto_translate" value="1" @checked($language->auto_translate) onchange="this.form.requestSubmit()">
          <span>Make new {{ $language->name }} translations when English changes</span>
        </label>
        <noscript><button class="btn small" type="submit">Save</button></noscript>
      </form>
      @php($siteUrl = app(\Itqan\TranslationEngine\Languages::class)->homeUrl($language->code))
      @if($siteUrl)
        <form class="tr-switch" method="POST" action="{{ route('translation-engine.languages.update', $language) }}">
          @csrf
          @method('PUT')
          <label class="check-row">
            <input type="hidden" name="is_public" value="0">
            <input type="checkbox" name="is_public" value="1" @checked($language->is_public)
              onchange="if (this.checked && ! confirm('Show {{ $language->name }} to every visitor? Fields without a published translation stay in English.')) { this.checked = false; return; } this.form.requestSubmit()">
            <span>Show {{ $language->name }} to users</span>
          </label>
          <noscript><button class="btn small" type="submit">Save</button></noscript>
        </form>
        <div class="tr-site-link">
          <a class="btn small" href="{{ $siteUrl }}" target="_blank" rel="noopener">{{ $language->is_public ? 'Open' : 'Preview' }} {{ parse_url($siteUrl, PHP_URL_PATH) }} ↗</a>
          <span class="help">{{ $language->is_public ? 'Users can choose it in the language menu.' : 'Only signed-in admins can open it. Users do not see it yet.' }} Only published translations show; anything else stays in English.</span>
        </div>
      @endif
    </section>
  @endforeach
</div>

<section class="card tr-memory-card" aria-labelledby="tr-memory-title">
  <div>
    <h3 id="tr-memory-title">Translation memory</h3>
    <p>{{ $memory['entries'] }} saved translations ({{ $memory['demo'] }} demo). They were reused {{ $memory['hits'] }} times instead of asking the translator again.</p>
  </div>
  <a class="btn" href="{{ route('translation-engine.memory') }}">Open memory</a>
</section>
</div>
@include('translation-engine::admin.partials.live')
@endsection
