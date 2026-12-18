@props(['label', 'value', 'hint' => null, 'tone' => 'slate', 'href' => null])
@php
    $tones = ['slate' => 'bg-slate-100 text-slate-700', 'blue' => 'bg-blue-50 text-blue-700', 'violet' => 'bg-violet-50 text-violet-700', 'amber' => 'bg-amber-50 text-amber-800', 'green' => 'bg-emerald-50 text-emerald-700'];
@endphp
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" wire:navigate @endif class="card flex items-center gap-4 p-4 {{ $href ? 'transition hover:border-[var(--brand)] hover:shadow-md focus-visible:outline-2 focus-visible:outline-[var(--brand)]' : '' }}">
    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $tones[$tone] ?? $tones['slate'] }}" aria-hidden="true">{{ $icon ?? '' }}</span>
    <span class="min-w-0">
        <span class="block text-xs font-medium uppercase tracking-wide text-slate-500">{{ $label }}</span>
        <span class="block text-2xl font-bold text-slate-900">{{ $value }}</span>
        @if ($hint)<span class="block truncate text-xs text-slate-500">{{ $hint }}</span>@endif
    </span>
</{{ $href ? 'a' : 'div' }}>
