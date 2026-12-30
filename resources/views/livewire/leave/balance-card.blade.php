{{-- One leave type at a glance. $name, $unlimited, and $b with allocated, used, pending, available. --}}
<div class="stat">
    <p class="stat-label">{{ $name }}</p>
    @if ($unlimited)
        <p class="stat-value">No limit</p>
    @else
        <p class="stat-value"><span data-no-translate>{{ $b['available'] }}</span> <span class="text-sm font-normal text-slate-500">days left</span></p>
        @php $whole = max($b['allocated'], $b['used'] + $b['pending'], 0.1); @endphp
        <div class="mt-3 flex h-2 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
            <span class="bg-slate-500" style="width: {{ max(0, $b['used']) / $whole * 100 }}%"></span>
            <span class="bg-amber-400" style="width: {{ max(0, $b['pending']) / $whole * 100 }}%"></span>
        </div>
    @endif
    <dl class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
        @unless ($unlimited)<div class="flex items-center gap-1"><dt>Total</dt><dd class="font-semibold text-slate-900">{{ $b['allocated'] }}</dd></div>@endunless
        <div class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-slate-500" aria-hidden="true"></span><dt>Used</dt><dd class="font-semibold text-slate-900">{{ $b['used'] }}</dd></div>
        <div class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-400" aria-hidden="true"></span><dt>Waiting</dt><dd class="font-semibold text-slate-900">{{ $b['pending'] }}</dd></div>
    </dl>
</div>
