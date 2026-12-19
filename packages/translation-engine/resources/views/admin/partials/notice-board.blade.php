{{--
  Notice board (API standard item 6): problems that need an admin.
  Needs: $notices, $failed (paginator or collection), $failedTotal, $waiting, $integration.
  $compact = true shows a short version with a link to the Translator page.
--}}
@php
  $compact = $compact ?? false;
  $failedTotal = $failedTotal ?? (method_exists($failed, 'total') ? $failed->total() : $failed->count());
  $languageNames = \Itqan\TranslationEngine\Models\Language::query()->pluck('name', 'code');
  $hasProblems = $notices !== [] || $failedTotal > 0;
@endphp
<section class="card api-board {{ $hasProblems ? 'has-problems' : '' }}" aria-labelledby="api-board-title">
  <div class="api-board-head">
    <div>
      <h3 id="api-board-title">Notice board</h3>
      <p class="help">
        @if(! $hasProblems)
          No problems. {{ $waiting > 0 ? $waiting . ' translations are waiting and will run by themselves.' : 'Everything that was asked for has run.' }}
        @else
          {{ $failedTotal }} failed {{ \Illuminate\Support\Str::plural('translation', $failedTotal) }}@if($waiting > 0) · {{ $waiting }} waiting to run by themselves @endif
          · owner: {{ $integration->owner_name ?: 'not set' }}
        @endif
      </p>
    </div>
    @if($failedTotal > 0)
      <form method="POST" action="{{ route('translation-engine.retry-failed') }}" onsubmit="return confirm('Try all {{ $failedTotal }} failed translations again?')">
        @csrf
        <button class="btn small" type="submit">Try all again</button>
      </form>
    @endif
  </div>

  @foreach($notices as $notice)
    <div class="api-notice is-{{ $notice['level'] }}" role="{{ $notice['level'] === 'critical' ? 'alert' : 'status' }}">
      <span class="api-notice-level">{{ $notice['level'] === 'critical' ? 'Critical' : 'Check' }}</span>
      <div><strong>{{ $notice['title'] }}.</strong> {{ $notice['text'] }}</div>
    </div>
  @endforeach

  @if($failedTotal > 0)
    <ul class="api-failures">
      @foreach($compact ? $failed->take(3) : $failed as $request)
        @php($critical = in_array($request->error_category, \Itqan\ApiGateway\ApiCallException::CRITICAL, true))
        <li class="api-failure">
          <div class="api-failure-main">
            <p class="api-failure-title">
              <span class="tr-state {{ $critical ? 'tr-state-failed' : 'tr-state-outdated' }}">{{ $critical ? 'Critical' : 'Failed' }}</span>
              <a href="{{ route('translation-engine.show', ['source' => $request->source_id, 'locale' => $request->locale]) }}">{{ $request->source?->label ?? 'Field #' . $request->source_id }}</a>
            </p>
            <p class="api-failure-reason"><strong>{{ \Itqan\ApiGateway\ApiCallException::label($request->error_category) }}:</strong> {{ \Illuminate\Support\Str::limit((string) $request->error, 220) }}</p>
            <p class="tr-meta">
              {{ $languageNames[$request->locale] ?? $request->locale }} · {{ $request->updated_at?->format('d M, H:i') }} · {{ $request->attempts }} {{ \Illuminate\Support\Str::plural('try', $request->attempts) }}
              @if($request->correlation_id) · <span class="api-id" title="Tracking ID: find it in the activity log">ID {{ \Illuminate\Support\Str::limit($request->correlation_id, 8, '') }}</span>@endif
            </p>
          </div>
          <form method="POST" action="{{ route('translation-engine.retry', $request) }}">
            @csrf
            <button class="btn small" type="submit">Try again</button>
          </form>
        </li>
      @endforeach
    </ul>
    @if($compact && $failedTotal > 3)
      <p class="help"><a href="{{ route('translation-engine.translator') }}#api-board-title">See all {{ $failedTotal }} on the Translator page →</a></p>
    @elseif(! $compact && method_exists($failed, 'links'))
      {{ $failed->links('translation-engine::admin.partials.pagination') }}
    @endif
  @endif
</section>
