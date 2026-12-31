<div>
    <x-page-header title="Violations and adjustments" subtitle="What the attendance rules propose. Nothing is deducted until HR approves it." :crumbs="['Attendance', 'Month end', 'Violations and adjustments']">
        @can('attendance_violations.create')@unless ($closed)<button type="button" wire:click="evaluate" wire:loading.attr="disabled" class="btn-primary">Check this month</button>@endunless @endcan
    </x-page-header>
    @include('livewire.leave.flash')
    @error('month')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    <div class="card mb-4 grid gap-3 p-4 sm:flex">
        @include('livewire.attendance.month-filter')
        <div><label class="label" for="st">Status</label><select id="st" wire:model.live="status" class="input"><option value="">All</option>@foreach (\App\Models\AttendanceViolation::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
    </div>
    @if ($closed)<p class="mb-4 rounded-md border border-slate-200 bg-slate-50 px-4 py-2 text-sm text-slate-700">This month is closed. Reopen it under Monthly closing to change something.</p>@endif

    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="bg-slate-50"><tr><th class="th">Employee</th><th class="th">Violation</th><th class="th">Number of days</th><th class="th">Action</th><th class="th">Days deducted</th><th class="th">Status</th><th class="th text-right">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $v)
                    <tr wire:key="v-{{ $v->id }}">
                        <td class="td font-medium text-slate-900">{{ $v->employee->display_name }} <span class="block text-xs font-normal text-slate-500">{{ $v->employee->employee_code }} · {{ $v->reference() }}</span></td>
                        <td class="td">{{ \App\Models\AttendanceViolation::RULES[$v->rule] }}</td><td class="td tabular-nums">{{ count($v->dates) }}</td>
                        <td class="td">{{ \App\Models\AttendanceViolation::ACTIONS[$v->action] }}@if ($v->leaveType)<span class="block text-xs text-slate-500">{{ $v->leaveType->name }}</span>@endif</td>
                        <td class="td tabular-nums">{{ $v->days }}</td>
                        <td class="td">@include('livewire.attendance.penalty-badge', ['status' => $v->status])</td>
                        <td class="td text-right"><button type="button" class="{{ $v->status === 'pending' && ! $closed && auth()->user()->can('attendance_violations.approve') ? 'btn-primary' : 'btn' }}" wire:click="review({{ $v->id }})">{{ $v->status === 'pending' && ! $closed && auth()->user()->can('attendance_violations.approve') ? 'Review' : 'Details' }}</button></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="td text-center text-slate-500">Nothing here. Press “Check this month” to compare the month with the attendance rules.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($reviewed)
        @php $own = $reviewed->employee->user_id === auth()->id(); $may = ! $closed && ! $own && auth()->user()->can('attendance_violations.approve'); @endphp
        <x-modal :title="$reviewed->employee->display_name" :subtitle="$reviewed->reference()" close="close" :scroll="true" wire:key="review-{{ $reviewed->id }}">
            <div class="space-y-5 px-4 py-4 text-sm sm:px-6">
                <div class="flex flex-wrap items-center gap-2"><span class="font-semibold text-slate-900">{{ \App\Models\AttendanceViolation::RULES[$reviewed->rule] }}</span>@include('livewire.attendance.penalty-badge', ['status' => $reviewed->status])</div>
                <dl class="grid grid-cols-2 gap-3">
                    <div><dt class="text-slate-500">Proposed action</dt><dd class="font-semibold">{{ \App\Models\AttendanceViolation::ACTIONS[$reviewed->action] }}</dd></div>
                    <div><dt class="text-slate-500">Days deducted</dt><dd class="font-semibold">{{ $reviewed->days }}</dd></div>
                    <div><dt class="text-slate-500">Policy</dt><dd class="font-semibold">{{ $reviewed->terms['policy'] }}</dd></div>
                    @if ($reviewed->rule === 'late')<div><dt class="text-slate-500">Rule</dt><dd class="font-semibold"><span>{{ $reviewed->terms['threshold'] }} late days</span> · <span>{{ \App\Models\AttendancePolicy::LATE_TRIGGERS[$reviewed->terms['trigger']] }}</span></dd></div>@endif
                </dl>
                <section><h3 class="mb-2 font-semibold text-slate-900">Days</h3>
                    <ul class="flex flex-wrap gap-2">@foreach ($reviewed->dates as $date)<li class="badge bg-slate-100 text-slate-700">{{ \Carbon\Carbon::parse($date)->format('D, d M Y') }}</li>@endforeach</ul>
                    @can('attendance_records.view')<a class="mt-2 inline-block text-[var(--brand)] hover:underline" wire:navigate href="{{ route('attendance.dashboard', ['from' => $reviewed->month->toDateString(), 'to' => $reviewed->month->copy()->endOfMonth()->toDateString(), 'search' => $reviewed->employee->employee_code]) }}">See these days in the dashboard</a>@endcan</section>
                @if ($reviewed->decision_note)<p><span class="text-slate-500">Reason</span> · {{ $reviewed->decision_note }}</p>@endif
                @if ($reviewed->reversal_note)<p><span class="text-slate-500">Taken back</span> · {{ $reviewed->reversal_note }}</p>@endif
                @if ($own)<p class="text-slate-600">This is about you, so somebody else decides it.</p>@endif

                @if (in_array($reviewed->id, $asked))<p class="rounded-md bg-amber-50 px-3 py-2 text-amber-900">Sent for approval. It is posted once every level has approved it.</p>@php $may = false; @endphp @endif
                @error('process')<p class="error">{{ $message }}</p>@enderror
                @if ($may && $reviewed->status === 'pending')
                    <div class="grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-2">
                        <div><label class="label" for="act">Action</label><select id="act" wire:model.live="action" class="input">@foreach (\App\Models\AttendanceViolation::ACTIONS as $key => $label)@if ($reviewed->days > 0 || $key === 'warning')<option value="{{ $key }}">{{ $label }}</option>@endif @endforeach</select>@error('action')<p class="error">{{ $message }}</p>@enderror</div>
                        @if ($action !== 'warning')<div><label class="label" for="dd">Days to deduct</label><input id="dd" type="number" min="0.5" step="0.5" max="{{ $reviewed->days }}" wire:model="days" class="input">@error('days')<p class="error">{{ $message }}</p>@enderror</div>@endif
                        @if ($action === 'leave')<div class="sm:col-span-2"><label class="label" for="lt">Leave type to deduct from</label><select id="lt" wire:model.live="typeId" class="input"><option value="">Choose…</option>@foreach ($types as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>@if ($left !== null)<p class="mt-1 text-xs text-slate-500"><span>{{ $left }} day(s) available</span></p>@endif @error('typeId')<p class="error">{{ $message }}</p>@enderror</div>@endif
                    </div>
                @endif
                @if ($may && in_array($reviewed->status, ['pending', 'approved']))
                    <div><label class="label" for="why">Reason</label><textarea id="why" rows="3" wire:model="note" class="input"></textarea><p class="mt-1 text-xs text-slate-500">The employee sees this.</p>@error('note')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="flex flex-wrap justify-end gap-2">
                        @if ($reviewed->status === 'pending')
                            <button type="button" class="btn" wire:click="decide({{ $reviewed->id }}, false)" wire:loading.attr="disabled">Reject</button>
                            <button type="button" class="btn-primary" wire:click="decide({{ $reviewed->id }}, true)" wire:confirm="Send this penalty for approval?" wire:loading.attr="disabled">Finalize</button>
                        @else
                            <button type="button" class="btn" wire:click="reverse({{ $reviewed->id }})" wire:confirm="Take this penalty back?" wire:loading.attr="disabled">Take back</button>
                        @endif
                    </div>
                @endif
            </div>
        </x-modal>
    @endif
</div>
