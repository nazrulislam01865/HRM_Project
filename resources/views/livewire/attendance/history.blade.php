<div>
    <x-page-header title="My attendance history" subtitle="Your days as they were counted. Something wrong? Ask for a correction." :crumbs="['Attendance', 'My attendance history']">
        @if ($me && ! $closed) @can('my_attendance.create')<button type="button" wire:click="correct" class="btn-primary">Request correction</button>@endcan @endif
    </x-page-header>
    @include('livewire.leave.flash')

    @if (! $me)
        <p class="card text-sm text-slate-600">Your login has no employee record, so there is no attendance to show.</p>
    @else
        <div class="card mb-4 grid gap-3 p-4 sm:flex">
            <div><label class="label" for="month">Month</label><input id="month" type="month" wire:model.live="month" class="input"></div>
            <div><label class="label" for="st">Status</label><select id="st" wire:model.live="status" class="input"><option value="">All</option>@foreach (\App\Models\AttendanceDay::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
        </div>
        @if ($closed)<p class="mb-4 rounded-md border border-slate-200 bg-slate-50 px-4 py-2 text-sm text-slate-700">This month is closed. Corrections are possible only after HR reopens it.</p>@endif
        <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
            @foreach ($kpis as $label => $value)<div class="stat p-4"><p class="stat-label">{{ $label }}</p><p class="stat-value">{{ $value }}</p></div>@endforeach
        </div>
        <div class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Date</th><th class="th">Status</th><th class="th">Check in</th><th class="th">Check out</th><th class="th">Net work</th><th class="th">Note</th><th class="th text-right">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($days as $d)
                        <tr wire:key="d-{{ $d->id }}">
                            <td class="td whitespace-nowrap">{{ $d->work_date->format('D, d M Y') }}</td>
                            <td class="td">@include('livewire.attendance.badge', ['status' => $d->status])</td>
                            <td class="td tabular-nums">{{ $d->clock('check_in') }}</td><td class="td tabular-nums">{{ $d->clock('check_out') }}</td><td class="td whitespace-nowrap tabular-nums">{{ $d->hours() }}</td>
                            <td class="td">{{ $d->note }}</td>
                            <td class="td text-right"><button type="button" class="btn" wire:click="$set('detailId', {{ $d->id }})">Details</button>
                                @if (! $closed && in_array($d->status, \App\Models\AttendanceDay::EXCEPTIONS)) @can('my_attendance.create')<button type="button" class="btn" wire:click="correct('{{ $d->work_date->toDateString() }}')">Correct</button>@endcan @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="td text-center text-slate-500">Nothing recorded for this month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($penalties->isNotEmpty())
            <h2 class="mb-2 mt-6 font-semibold text-slate-900">Penalties this month</h2>
            <div class="space-y-3">
                @foreach ($penalties as $p)
                    <div class="card p-4 text-sm" wire:key="p-{{ $p->id }}">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-semibold text-slate-900">{{ \App\Models\AttendanceViolation::RULES[$p->rule] }}</span><span>{{ \App\Models\AttendanceViolation::ACTIONS[$p->action] }}</span>@if ($p->days)<span>{{ $p->days }} day(s)</span>@endif @if ($p->leaveType)<span>{{ $p->leaveType->name }}</span>@endif @include('livewire.attendance.penalty-badge', ['status' => $p->status])</div>
                        <p class="mt-1 text-slate-600">@foreach ($p->dates as $date)<span class="mr-2 inline-block">{{ \Carbon\Carbon::parse($date)->format('d M Y') }}</span>@endforeach</p>
                        <p class="mt-1">{{ $p->reversal_note ?? $p->decision_note }}</p>
                    </div>
                @endforeach
            </div>
        @endif
        @if ($corrections->isNotEmpty())
            <h2 class="mb-2 mt-6 font-semibold text-slate-900">My corrections</h2>
            <div class="card overflow-x-auto p-0">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr><th class="th">Date</th><th class="th">What happened</th><th class="th">Original</th><th class="th">Proposed</th><th class="th">Status</th><th class="th">Note</th><th class="th text-right">Actions</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($corrections as $c)
                            <tr wire:key="c-{{ $c->id }}">
                                <td class="td whitespace-nowrap">{{ $c->work_date->format('d M Y') }}</td><td class="td">{{ \App\Models\AttendanceCorrection::TYPES[$c->type] }}</td>
                                <td class="td">{{ \App\Services\Attendance\Corrections::original($c) }}</td><td class="td">{{ \App\Services\Attendance\Corrections::proposed($c) }}</td>
                                <td class="td">@include('livewire.leave.badge', ['status' => $c->status])</td><td class="td">{{ $c->decision_note }}</td>
                                <td class="td text-right">@if ($c->status === 'pending')<button type="button" class="btn" wire:click="withdraw({{ $c->id }})" wire:confirm="Withdraw this request?">Withdraw</button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    @if ($detail) @include('livewire.attendance.details') @endif

    @if ($correcting)
        <x-modal title="Request correction" subtitle="Your punches stay as they are. The approved times are used to count the day." close="close" wire:key="correct-modal">
            <form wire:submit="submit" class="max-h-[75dvh] space-y-4 overflow-y-auto px-6 py-5">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="cdate">Date</label><input id="cdate" type="date" max="{{ now($schedule->timezone)->toDateString() }}" wire:model.live="date" class="input">@error('date')<p class="error">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="ctype">What happened</label><select id="ctype" wire:model="type" class="input"><option value="">Choose…</option>@foreach (\App\Models\AttendanceCorrection::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('type')<p class="error">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="cin">Check-in time</label><input id="cin" type="time" wire:model="in" class="input">@error('in')<p class="error">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="cout">Check-out time</label><input id="cout" type="time" wire:model="out" class="input">@error('out')<p class="error">{{ $message }}</p>@enderror</div>
                </div>
                <div><label class="label" for="creason">Reason</label><textarea id="creason" rows="3" wire:model="reason" class="input"></textarea>@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
                @foreach ($errors->get('form') as $message)<p class="error">{{ $message }}</p>@endforeach
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled">Send for approval</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
