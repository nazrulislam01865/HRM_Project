@props(['employee' => null, 'name' => null, 'sub' => null, 'size' => 'h-9 w-9'])
{{-- Avatar with a name and a line under it (job title, role, or both). --}}
@php $label = $name ?? $employee?->display_name; @endphp
<span class="flex min-w-0 items-center gap-3">
    @if ($employee)
        <x-avatar :employee="$employee" :size="$size" />
    @else
        <span class="{{ $size }} flex shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600 ring-1 ring-slate-200" aria-hidden="true">{{ strtoupper(mb_substr((string) $label, 0, 1)) }}</span>
    @endif
    <span class="min-w-0">
        <span class="block truncate font-medium text-slate-900">{{ $label }}</span>
        @if ($sub)<span class="block truncate text-xs text-slate-500">{{ $sub }}</span>@endif
    </span>
</span>
