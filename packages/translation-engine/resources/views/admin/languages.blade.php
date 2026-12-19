@extends(config('translation.admin.layout'))

@section('title', 'Languages')

@section('inline_errors', '1')

@section('content')
@include('translation-engine::admin.partials.back')
<div class="page-head">
  <div>
    <h2>Languages.</h2>
    @if(config('translation.admin.show_help', true))<p>Add a language, check what it would cost, translate everything in the background, preview it, then show it to visitors. Every detail comes from a list of languages; you only check it.</p>@endif
  </div>
</div>

@include('translation-engine::admin.partials.nav')

<style>
  .lg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px 16px; align-items: start; margin-top: 12px; }
  .lg-grid .field { align-content: start; }
  .lg-grid .lg-wide { grid-column: 1 / -1; }
  .lg-grid .field input, .lg-grid .field select { width: 100%; box-sizing: border-box; }
  .lg-add { display: grid; gap: 16px; margin-bottom: 20px; }
  .lg-pick { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; }
  .lg-pick .field { flex: 1 1 260px; }
  .lg-figures { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 6px 0 0; padding: 0; list-style: none; }
  .lg-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
  details.lg-more summary { cursor: pointer; font-weight: 600; }
</style>

@if($errors->has('translate'))
  <p class="alert alert-error" role="alert">{{ $errors->first('translate') }}</p>
@endif

<form class="card lg-add" method="POST" action="{{ route('translation-engine.languages.store') }}" data-lg-form>
  @csrf
  <h3>Add a language</h3>
  <div class="lg-pick">
    <div class="field">
      <label for="lg-catalogue">Language</label>
      <select id="lg-catalogue" name="catalogue" data-lg-catalogue>
        <option value="">Choose a language…</option>
        @foreach($catalogue as $tag => $entry)
          <option value="{{ $tag }}" @selected(old('catalogue') === $tag)>{{ $entry['name'] }} · {{ $entry['native_name'] }}</option>
        @endforeach
        <option value="" data-lg-custom @selected(old('catalogue') === null && old('code'))>Another language (type its details)</option>
      </select>
    </div>
  </div>
  <details class="lg-more" data-lg-details @if($errors->any() || old('code')) open @endif>
    <summary>Details (filled in for you)</summary>
    @include('translation-engine::admin.partials.language-fields', ['language' => null, 'withCode' => true])
  </details>
  <div class="lg-actions">
    <button class="btn primary" type="submit">Add language</button>
    <span class="help">Nothing is translated or shown to users when it is added.</span>
  </div>
</form>

<ul class="tr-rows" role="list">
  @foreach($languages as $language)
    @php($estimate = $estimates[$language->code] ?? null)
    <li class="tr-row">
      <div>
        <p class="tr-kicker">{{ $language->code === $source ? 'Original' : ($language->is_public ? 'Shown to users' : 'Not shown to users yet') }}</p>
        <h3>{{ $language->name }} · <span lang="{{ $language->htmlLang() }}" dir="{{ $language->direction }}">{{ $language->native_name }}</span></h3>
        <ul class="lg-figures tr-meta">
          <li>Code {{ $language->code }}</li>
          <li>Address /{{ $language->code === $source ? '' : $language->slug }}</li>
          <li>{{ $language->script ?? '—' }}, {{ $language->direction === 'rtl' ? 'right to left' : 'left to right' }}</li>
          <li>Digits {{ $language->digits }}</li>
          @if($language->font_family)<li>Font {{ $language->font_family }}</li>@endif
        </ul>
        @if($estimate)
          <p class="tr-meta">
            Missing now: {{ number_format($estimate['texts']) }} texts in about {{ number_format($estimate['calls']) }} calls,
            about {{ number_format($estimate['input_tokens'] + $estimate['output_tokens']) }} tokens{{ $estimate['cost'] !== null ? ', about $' . number_format($estimate['cost'], $estimate['cost'] < 1 ? 4 : 2) : '' }}.
            @if($estimate['cost'] === null)<span class="muted">Set the model prices in Translator to see the cost.</span>@endif
          </p>
        @endif
      </div>
      <div class="tr-row-side lg-actions">
        @if($language->code !== $source)
          <a class="btn small" href="{{ route('translation-engine.languages.edit', $language) }}">Settings</a>
          @if(! $language->auto_translate && $language->is_active)
            <form method="POST" action="{{ route('translation-engine.languages.translate-all', $language) }}" onsubmit="return confirm(@js('Translate everything into ' . $language->name . ' now? Saved translations are reused first; the rest goes to the translator in batches.'))">
              @csrf
              <button class="btn small primary" type="submit" @disabled(! $enabled)>Translate everything</button>
            </form>
            @if(! $enabled)<span class="help">Translation is switched off. Turn it on under Translator.</span>@endif
          @elseif(($open[$language->code] ?? 0) > 0)
            <span class="tr-state tr-state-outdated">{{ number_format($open[$language->code]) }} {{ $open[$language->code] === 1 ? 'text' : 'texts' }} still to translate</span>
            <form method="POST" action="{{ route('translation-engine.languages.translate-all', $language) }}">
              @csrf
              <button class="btn small primary" type="submit" @disabled(! $enabled)>Finish translating</button>
            </form>
          @else
            <span class="tr-state tr-state-current">Translated automatically</span>
          @endif
        @endif
      </div>
    </li>
  @endforeach
</ul>

<script>
  // Picking a language fills its details from the list; "Another language" empties them.
  (function () {
    const form = document.querySelector('[data-lg-form]');
    if (! form) return;
    const catalogue = @json($catalogue);
    const select = form.querySelector('[data-lg-catalogue]');
    const details = form.querySelector('[data-lg-details]');
    const echo = form.querySelector('[data-lg-echo="slug"]');
    const fill = (entry) => {
      form.querySelectorAll('[data-lg]').forEach((input) => {
        const key = input.dataset.lg;
        input.value = entry ? (entry[key] ?? '') : (input.tagName === 'SELECT' ? input.value : '');
      });
      if (echo) echo.textContent = (entry && entry.slug) || 'xx';
    };
    select.addEventListener('change', () => {
      const custom = select.selectedOptions[0]?.hasAttribute('data-lg-custom');
      fill(custom ? null : catalogue[select.value]);
      if (custom) details.open = true;
    });
    form.querySelector('[data-lg="slug"]')?.addEventListener('input', (e) => { if (echo) echo.textContent = e.target.value || 'xx'; });
  })();
</script>
@include('translation-engine::admin.partials.live')
@endsection
