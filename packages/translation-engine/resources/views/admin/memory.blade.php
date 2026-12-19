@extends(config('translation.admin.layout'))

@section('title', 'Translation memory')

@section('content')
@include('translation-engine::admin.partials.back')
<div class="page-head">
  <div>
    <h2>Memory.</h2>
    @if(config('translation.admin.show_help', true))<p>Every machine translation is saved here for good, so the same English is never paid for twice, even after a restart or a cleared cache. Switch off an entry that should not be reused; it is kept for the record.</p>@endif
    @php($sharedMemory = app(\Itqan\TranslationEngine\SharedMemory::class))
    @if(config('translation.admin.show_help', true))<p class="tr-meta">
      @if($sharedMemory->enabled())
        Shared with other projects of the same client (scope “{{ $sharedMemory->scope() }}”): their translations are reused here, and this project's are offered to them. Entries you switch off here are not offered any more.
      @else
        Kept for this project only. Projects of the same client can share one memory (TRANSLATION_SHARED_MEMORY in .env).
      @endif
    </p>@endif
  </div>
</div>

@include('translation-engine::admin.partials.nav')

<form class="tr-search" method="GET" action="{{ route('translation-engine.memory') }}" role="search">
  @if($contextGroup = \Itqan\TranslationEngine\Http\Controllers\TranslationController::contextGroup())<input type="hidden" name="group" value="{{ $contextGroup }}">@endif
  <div class="field">
    <label for="tm-locale">Language</label>
    <select id="tm-locale" name="locale" onchange="this.form.requestSubmit()">
      <option value="">All</option>
      @foreach($languages as $language)
        <option value="{{ $language->code }}" @selected($locale === $language->code)>{{ $language->name }}</option>
      @endforeach
    </select>
  </div>
  <div class="field">
    <label for="tm-q">Search English or translation</label>
    <input id="tm-q" type="search" name="q" value="{{ $search }}">
  </div>
  <button class="btn" type="submit">Search</button>
</form>

@if($entries->count())
  <ul class="tr-rows" role="list">
    @foreach($entries as $entry)
      <li class="tr-row {{ $entry->reusable ? '' : 'is-off' }}">
        <div class="tr-row-english">
          <p class="tr-kicker">English · {{ str_replace('_', ' ', $entry->context_key) }}</p>
          <p class="tr-row-text">{{ \Illuminate\Support\Str::limit(strip_tags($entry->source_text), 180) }}</p>
        </div>
        <div class="tr-row-translation" lang="{{ $entry->target_locale }}">
          <p class="tr-kicker">{{ $languages->firstWhere('code', $entry->target_locale)?->name ?? $entry->target_locale }}</p>
          <p class="tr-row-text">{{ \Illuminate\Support\Str::limit(strip_tags($entry->value), 180) }}</p>
          <p class="tr-meta">{{ $entry->provider === 'fake' ? 'Demo text' : ucfirst($entry->provider) . ($entry->model ? ' · ' . $entry->model : '') }}{{ $entry->origin === 'shared' ? ' · from ' . ($entry->provenance['shared_from'] ?? 'another project') : '' }} · reused {{ $entry->hit_count }} {{ \Illuminate\Support\Str::plural('time', $entry->hit_count) }} · {{ $entry->created_at?->format('d M Y') }}</p>
        </div>
        <div class="tr-row-side">
          <span class="tr-state {{ $entry->reusable ? 'tr-state-current' : 'tr-state-missing' }}">{{ $entry->reusable ? 'Reused' : 'Not reused' }}</span>
          <form method="POST" action="{{ route('translation-engine.memory.toggle', $entry) }}">
            @csrf
            @method('PATCH')
            <button class="btn small" type="submit">{{ $entry->reusable ? 'Stop reusing' : 'Allow reuse' }}</button>
          </form>
        </div>
      </li>
    @endforeach
  </ul>
@else
  <div class="empty-list-card">No saved translations{{ $search !== '' ? ' for “' . $search . '”' : ' yet' }}.</div>
@endif

@if($entries->hasPages())
  {{ $entries->links('translation-engine::admin.partials.pagination') }}
@endif
@endsection
