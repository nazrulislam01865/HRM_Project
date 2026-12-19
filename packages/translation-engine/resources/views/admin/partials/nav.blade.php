@php
  $pendingTotal = \Itqan\TranslationEngine\Models\TranslationSuggestion::query()->pending()->whereHas('source', fn ($q) => $q->where('active', true))->count();
  $problemCounts = app(\Itqan\TranslationEngine\TranslatorStatus::class)->counts();
  $problemTotal = $problemCounts['critical'] + $problemCounts['failed'];
  $tabs = [
    ['route' => 'translation-engine.index', 'label' => 'Overview', 'active' => request()->routeIs('translation-engine.index')],
    ['route' => 'translation-engine.review', 'label' => 'Review', 'count' => $pendingTotal, 'active' => request()->routeIs('translation-engine.review')],
    ['route' => 'translation-engine.list', 'label' => 'All translations', 'active' => request()->routeIs('translation-engine.list', 'translation-engine.show')],
    ['route' => 'translation-engine.glossary', 'label' => 'Glossary', 'active' => request()->routeIs('translation-engine.glossary')],
    ['route' => 'translation-engine.memory', 'label' => 'Memory', 'active' => request()->routeIs('translation-engine.memory')],
    ['route' => 'translation-engine.languages.index', 'label' => 'Languages', 'active' => request()->routeIs('translation-engine.languages.index', 'translation-engine.languages.edit')],
    ['route' => 'translation-engine.translator', 'label' => 'Translator', 'count' => $problemTotal, 'countLabel' => 'problems', 'active' => request()->routeIs('translation-engine.translator')],
  ];
@endphp
@php
  // The section the admin came from and the chosen language go with every tab,
  // so "Back to …" and the left menu stay the same while moving between tabs.
  $contextGroup = \Itqan\TranslationEngine\Http\Controllers\TranslationController::contextGroup();
  $tabQuery = array_filter([
    'group' => $contextGroup,
    'locale' => (is_string(request()->query('locale')) && request()->query('locale') !== \Itqan\TranslationEngine\Languages::source() && app(\Itqan\TranslationEngine\Languages::class)->find(request()->query('locale'))) ? request()->query('locale') : null,
  ]);
@endphp
<nav class="tr-tabs" aria-label="Translation pages">
  @foreach($tabs as $tab)
    <a href="{{ route($tab['route'], $tab['route'] === 'translation-engine.index' ? array_diff_key($tabQuery, ['locale' => 1]) : $tabQuery) }}"class="{{ $tab['active'] ? 'active' : '' }}" @if($tab['active']) aria-current="page" @endif>
      {{ $tab['label'] }}
      @if(($tab['count'] ?? 0) > 0)<span class="nav-count" aria-label="{{ $tab['count'] }} {{ $tab['countLabel'] ?? 'waiting' }}">{{ $tab['count'] }}</span>@endif
    </a>
  @endforeach
</nav>
@include('translation-engine::admin.partials.swap')
