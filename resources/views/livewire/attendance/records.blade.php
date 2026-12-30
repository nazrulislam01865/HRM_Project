<div>
    <x-page-header title="Attendance dashboard" subtitle="The people you can see, day by day." :crumbs="['Attendance', 'Attendance dashboard']">
        @can('attendance_records.export')<button type="button" wire:click="export" wire:loading.attr="disabled" class="btn">Export CSV</button>@endcan
    </x-page-header>
    @include('livewire.leave.flash')
    <div class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-5">
        <div><label class="label" for="from">From</label><input id="from" type="date" wire:model.live="from" class="input"></div>
        <div><label class="label" for="to">To</label><input id="to" type="date" wire:model.live="to" class="input"></div>
        <div><label class="label" for="dep">Department</label><select id="dep" wire:model.live="department" class="input"><option value="">All</option>@foreach ($departments as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
        <div><label class="label" for="st">Status</label><select id="st" wire:model.live="status" class="input"><option value="">All</option><option value="exceptions">All exceptions</option>@foreach (\App\Models\AttendanceDay::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
        <div class="col-span-2 lg:col-span-1"><label class="label" for="q">Name or ID</label><input id="q" type="search" wire:model.live.debounce.400ms="search" class="input"></div>
    </div>

    @foreach (['attendance_corrections' => ['attendance.corrections', 'Corrections waiting for you'], 'wfh_requests' => ['attendance.wfh-requests', 'Work from home requests waiting for you']] as $key => [$route, $label])
        @if ($waiting->get($key) && auth()->user()->can($key.'.view'))
            <p class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900"><span><span class="font-semibold">{{ $waiting[$key] }}</span> <span>{{ $label }}</span></span><a href="{{ route($route, ['status' => 'pending']) }}" wire:navigate class="font-medium underline">Review</a></p>
        @endif
    @endforeach

    @if ($penalties->isNotEmpty())
        <p class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900"><span><span class="font-semibold">{{ $penalties->count() }}</span> <span>Penalty proposals waiting for HR</span></span><a href="{{ route('attendance.violations', ['month' => $penalties->first()->format('Y-m')]) }}" wire:navigate class="font-medium underline">Review</a></p>
    @endif

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($kpis as $label => $value)<div class="stat p-4"><p class="stat-label">{{ $label }}</p><p class="stat-value">{{ $value }}</p></div>@endforeach
    </div>

    <div class="mb-4 grid gap-4 lg:grid-cols-2">
        <section class="card p-5"><h2 class="mb-3 font-semibold text-slate-900">Days by status</h2>
            @forelse ($counts as $key => $n)
                <div class="mb-2 grid grid-cols-[9rem_1fr_3rem] items-center gap-2 text-sm" title="{{ \App\Models\AttendanceDay::STATUSES[$key] }}: {{ $n }}">
                    <span class="text-slate-600">{{ \App\Models\AttendanceDay::STATUSES[$key] }}</span>
                    <span class="block"><span class="block h-3 rounded-r bg-brand" style="width: {{ max(1, round($n / $counts->max() * 100)) }}%"></span></span>
                    <span class="text-right tabular-nums text-slate-900">{{ $n }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-500">Nothing recorded for this period.</p>
            @endforelse</section>
        <section class="card p-5"><h2 class="mb-3 font-semibold text-slate-900">Not checked in today</h2>
            @if ($notIn->isEmpty())
                <p class="text-sm text-slate-500">Nobody is missing.</p>
            @else
                <ul class="max-h-56 space-y-1 overflow-y-auto text-sm">@foreach ($notIn as $e)<li wire:key="n-{{ $e->id }}">{{ $e->display_name }} <span class="text-slate-500">{{ $e->employee_code }}</span></li>@endforeach</ul>
            @endif</section>
    </div>

    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="bg-slate-50"><tr><th class="th">Employee</th><th class="th">Department</th><th class="th">Date</th><th class="th">Status</th><th class="th">Check in</th><th class="th">Check out</th><th class="th">Net work</th><th class="th text-right">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $d)
                    <tr wire:key="r-{{ $d->id }}">
                        <td class="td font-medium text-slate-900">{{ $d->employee->display_name }} <span class="block text-xs font-normal text-slate-500">{{ $d->employee->employee_code }}</span></td>
                        <td class="td">{{ $d->employee->department?->name }}</td><td class="td whitespace-nowrap">{{ $d->work_date->format('d M Y') }}</td>
                        <td class="td">@include('livewire.attendance.badge', ['status' => $d->status])</td>
                        <td class="td tabular-nums">{{ $d->clock('check_in') }}</td><td class="td tabular-nums">{{ $d->clock('check_out') }}</td><td class="td whitespace-nowrap tabular-nums">{{ $d->hours() }}</td>
                        <td class="td text-right"><button type="button" class="btn" wire:click="$set('detailId', {{ $d->id }})">Details</button></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="td text-center text-slate-500">No days match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>

    @if ($detail) @include('livewire.attendance.details', ['heading' => $detail->employee->display_name]) @endif
</div>
