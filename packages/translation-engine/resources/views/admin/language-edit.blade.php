@extends(config('translation.admin.layout'))

@section('title', $language->name . ' settings')

@section('inline_errors', '1')

@section('content')
<p><a href="{{ route('translation-engine.languages.index') }}">← Languages</a></p>
<div class="page-head">
  <div>
    <h2>{{ $language->name }}.</h2>
    @if(config('translation.admin.show_help', true))<p>Code {{ $language->code }}: it stays the same, because every translation is saved under it.</p>@endif
  </div>
</div>

<style>
  .lg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px 16px; align-items: start; margin-top: 12px; }
  .lg-grid .field { align-content: start; }
  .lg-grid .lg-wide { grid-column: 1 / -1; }
  .lg-grid .field input, .lg-grid .field select { width: 100%; box-sizing: border-box; }
</style>

<form class="card" method="POST" action="{{ route('translation-engine.languages.settings', $language) }}">
  @csrf
  @method('PUT')
  @include('translation-engine::admin.partials.language-fields', ['language' => $language, 'withCode' => false])
  <p style="margin-top:16px"><button class="btn primary" type="submit">Save</button></p>
</form>
@endsection
