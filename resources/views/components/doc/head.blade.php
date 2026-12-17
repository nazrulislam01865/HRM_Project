@props(['company' => null, 'title' => ''])
{{-- Document page header: logo, name and colour come from Company setup. --}}
<div class="doc-head flex flex-wrap items-center gap-x-2 gap-y-1">
    @if ($company?->logo_path)
        <img src="{{ asset('storage/'.$company->logo_path) }}" alt="" class="h-7 w-auto max-w-[7rem] shrink-0 object-contain">
    @else
        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded bg-brand text-[10px] font-bold text-white">{{ strtoupper(substr($company?->name ?: 'HR', 0, 2)) }}</span>
    @endif
    <span class="text-brand">{{ strtoupper($company?->name ?? '') }}</span>
    <span class="text-slate-400">|</span>
    <span>{{ strtoupper($title) }}</span>
</div>
