{{-- "Back to Our products" (or any section the admin came from), on every translation tab. --}}
@if(($contextGroup = \Itqan\TranslationEngine\Http\Controllers\TranslationController::contextGroup()) && ($editPage = \Itqan\TranslationEngine\Http\Controllers\TranslationController::editPageFor($contextGroup)))
  <p class="tr-back"><a href="{{ $editPage['url'] }}">← Back to {{ $editPage['label'] }}</a></p>
@endif
