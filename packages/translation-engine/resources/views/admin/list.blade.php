@extends(config('translation.admin.layout'))

@section('title', 'All translations')

@section('content')
@include('translation-engine::admin.partials.back')
<div class="page-head">
  <div>
    <h2>All translations.</h2>
    @if(config('translation.admin.show_help', true))<p>Every English text with its translation. Open one to edit it, see its history or review a suggestion.</p>@endif
  </div>
</div>

@include('translation-engine::admin.partials.nav')
<div data-tr-live-region>
@include('translation-engine::admin.partials.languages', ['languages' => $languages, 'locale' => $locale])

<nav class="tr-filters" aria-label="Filter by status">
  @foreach(\Itqan\TranslationEngine\Http\Controllers\TranslationController::STATUSES as $key => $label)
    <a class="{{ $status === $key ? 'active' : '' }}" @if($status === $key) aria-current="true" @endif
       href="{{ request()->fullUrlWithQuery(['status' => $key, 'page' => null]) }}">
      {{ $label }} <span>{{ $counts[$key] ?? 0 }}</span>
    </a>
  @endforeach
</nav>

<form class="tr-search" method="GET" action="{{ route('translation-engine.list') }}" role="search">
  <input type="hidden" name="locale" value="{{ $locale }}">
  <input type="hidden" name="status" value="{{ $status }}">
  <div class="field">
    <label for="tr-group">Part of the site</label>
    <select id="tr-group" name="group" onchange="this.form.requestSubmit()">
      <option value="">Everything</option>
      @foreach($groups as $key => $name)
        <option value="{{ $key }}" @selected($group === $key)>{{ $name }}</option>
      @endforeach
    </select>
  </div>
  <div class="field">
    <label for="tr-q">Search English or translation</label>
    <input id="tr-q" type="search" name="q" value="{{ $search }}" placeholder="For example: consulting">
  </div>
  <button class="btn" type="submit">Search</button>
</form>

@php $languageName = $languages->firstWhere('code', $locale)?->name ?? $locale; @endphp

@if($sources->count())
  <ul class="tr-rows" role="list">
    @foreach($sources as $source)
      <li class="tr-row">
        <div class="tr-row-english">
          <p class="tr-kicker">{{ $source->label }}</p>
          <p class="tr-row-text">{{ \Illuminate\Support\Str::limit(strip_tags($source->source_text), 180) }}</p>
        </div>
        <div class="tr-row-translation" lang="{{ $locale }}">
          <p class="tr-kicker">{{ $languageName }}</p>
          @if($source->current_translation)
            <p class="tr-row-text">{{ \Illuminate\Support\Str::limit(strip_tags($source->current_translation->value), 180) }}</p>
          @else
            <p class="tr-row-text muted">No translation yet</p>
          @endif
        </div>
        <div class="tr-row-side">
          @include('translation-engine::admin.partials.state', ['state' => $source->state])
          <a class="btn small {{ $source->state === 'pending' ? 'primary' : '' }}"
             href="{{ route('translation-engine.show', ['source' => $source, 'locale' => $locale, 'back' => request()->fullUrl()]) }}">
            {{ $source->state === 'pending' ? 'Review' : 'Open' }}<span class="visually-hidden"> {{ $source->label }}</span>
          </a>
        </div>
      </li>
    @endforeach
  </ul>
@else
  <div class="empty-list-card">Nothing here{{ $status !== 'all' ? ' with this status' : '' }}{{ $search !== '' ? ' for “' . $search . '”' : '' }}.</div>
@endif

@if($sources->hasPages())
  {{ $sources->links('translation-engine::admin.partials.pagination') }}
@endif
</div>
@include('translation-engine::admin.partials.live')
@endsection
