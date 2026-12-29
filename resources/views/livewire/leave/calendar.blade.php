<div>
    <x-page-header title="Team leave calendar" subtitle="Dashed entries are still waiting for a decision." :crumbs="['Leave', 'Calendar']">
        <button type="button" class="btn" wire:click="shift(-1)" aria-label="Previous month">‹</button>
        <span class="self-center text-sm font-semibold">{{ $start->format('F Y') }}</span>
        <button type="button" class="btn" wire:click="shift(1)" aria-label="Next month">›</button>
    </x-page-header>
    {{-- Phones: a month grid does not fit, so list the days that have something on them. --}}
    <ul class="card divide-y divide-slate-100 p-0 text-sm md:hidden">
        @php $listed = false; @endphp
        @for ($day = $start->copy(); $day->month === $start->month; $day->addDay())
            @php $key = $day->toDateString(); @endphp
            @continue(! isset($holidays[$key]) && ! isset($days[$key]))
            @php $listed = true; @endphp
            <li class="flex gap-3 px-4 py-3" wire:key="m-{{ $key }}">
                <p class="w-16 shrink-0 font-semibold text-slate-700">{{ $day->format('D j') }}</p>
                <div class="min-w-0 flex-1 space-y-1">
                    @foreach ($holidays[$key] ?? [] as $h)<p class="text-violet-700">{{ $h->name }}</p>@endforeach
                    @foreach ($days[$key] ?? [] as $r)
                        <p @class(['rounded px-2 py-0.5', 'bg-emerald-100 text-emerald-900' => $r->status !== 'pending', 'border border-dashed border-amber-400 text-amber-900' => $r->status === 'pending'])>{{ $r->employee->display_name }}{{ $r->half_day ? ' ½' : '' }}{{ $showType ? ' · '.$r->type->name : '' }}</p>
                    @endforeach
                </div>
            </li>
        @endfor
        @unless ($listed)<li class="px-4 py-3 text-slate-600">No leave or holidays this month.</li>@endunless
    </ul>
    <div class="card hidden overflow-x-auto p-2 md:block">
        <div class="grid min-w-[42rem] grid-cols-7 gap-1 text-xs">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<div class="px-1 py-1 font-semibold text-slate-500">{{ $d }}</div>@endforeach
            @for ($i = 1; $i < $start->dayOfWeekIso; $i++)<div></div>@endfor
            @for ($day = $start->copy(); $day->month === $start->month; $day->addDay())
                @php $key = $day->toDateString(); @endphp
                <div @class(['min-h-20 rounded-md border p-1', 'border-slate-200' => ! $day->isToday(), 'border-[var(--brand)]' => $day->isToday(), 'bg-slate-50' => $day->isWeekend() || isset($holidays[$key])]) wire:key="d-{{ $key }}">
                    <p class="font-semibold text-slate-700">{{ $day->day }}</p>
                    @foreach ($holidays[$key] ?? [] as $h)<p class="truncate text-violet-700" title="{{ $h->name }}">{{ $h->name }}</p>@endforeach
                    @foreach ($days[$key] ?? [] as $r)
                        <p @class(['mt-0.5 truncate rounded px-1', 'bg-emerald-100 text-emerald-900' => $r->status !== 'pending', 'border border-dashed border-amber-400 text-amber-900' => $r->status === 'pending'])
                           title="{{ $r->employee->display_name }}{{ $showType ? ' · '.$r->type->name : '' }}">{{ $r->employee->display_name }}{{ $r->half_day ? ' ½' : '' }}</p>
                    @endforeach
                </div>
            @endfor
        </div>
    </div>
</div>
