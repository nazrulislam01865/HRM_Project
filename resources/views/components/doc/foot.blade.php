@props(['footer' => null])
{{-- Document page footer (left / centre / right), as designed in the template builder. --}}
@php($slots = app(\App\Services\DocumentService::class)->footerHtml($footer))
@if (trim(strip_tags(implode('', array_map('strval', $slots)))) !== '')
    <div class="doc-foot-wrap"><div class="doc-foot">
        <span class="text-left">{{ $slots['left'] }}</span>
        <span class="text-center">{{ $slots['center'] }}</span>
        <span class="text-right">{{ $slots['right'] }}</span>
    </div></div>
@endif
