<div>
    <x-page-header title="Monthly closing" subtitle="Close a month when everything is decided. A closed month cannot change any more." :crumbs="['Attendance', 'Month end', 'Monthly closing']" />
    @include('livewire.leave.flash')
    @error('month')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    <div class="card mb-4 flex flex-wrap items-end justify-between gap-3 p-4">
        @include('livewire.attendance.month-filter')
        <span class="badge {{ $closed ? 'bg-slate-200 text-slate-700' : 'bg-emerald-100 text-emerald-800' }}">{{ $closed ? 'Closed' : 'Open' }}</span>
    </div>

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($overview as $label => $n)<div class="stat p-4"><p class="stat-label">{{ $label }}</p><p class="stat-value">{{ $n }}</p></div>@endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card p-5"><h2 class="mb-3 font-semibold text-slate-900">Before closing</h2>
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach (['leave' => ['Leave requests waiting', 'leave.requests', 'leave_requests.view', []], 'corrections' => ['Corrections waiting', 'attendance.corrections', 'attendance_corrections.view', ['status' => 'pending']],
                    'penalties' => ['Penalty proposals waiting', 'attendance.violations', 'attendance_violations.view', ['month' => $start->format('Y-m')]]] as $key => [$label, $route, $permission, $query])
                    <li class="flex items-center justify-between gap-3 py-2.5" wire:key="w-{{ $key }}">
                        <span class="flex items-center gap-2"><span class="badge {{ $waiting[$key] ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">{{ $waiting[$key] ?: 'OK' }}</span> <span>{{ $label }}</span></span>
                        @if ($waiting[$key] && auth()->user()->can($permission))<a href="{{ route($route, $query) }}" wire:navigate class="font-medium text-[var(--brand)] hover:underline">Review</a>@endif
                    </li>
                @endforeach
                <li class="flex items-center gap-2 py-2.5"><span class="badge {{ $over ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $over ? 'OK' : '!' }}</span> <span>{{ $over ? 'The month is over' : 'This month is not over yet.' }}</span></li>
            </ul>
            <p class="mt-3 text-sm text-slate-600">Closing first counts missing days and checks the attendance rules once more. New proposals have to be decided too.</p>
        </section>
        <section class="card p-5"><h2 class="mb-3 font-semibold text-slate-900">{{ $closed ? 'Reopen this month' : 'Close this month' }}</h2>
            @error('process')<p class="error mb-3">{{ $message }}</p>@enderror
            @if ($asked)
                <p class="text-sm text-slate-700">Sent for approval by {{ $asked->requester?->name }} on {{ $asked->created_at->format('d M Y') }}. The month closes once it is approved.</p>
            @elseif (auth()->user()->can($closed ? 'attendance_closing.override' : 'attendance_closing.update'))
                <label class="label" for="note">{{ $closed ? 'Reason' : 'Closing note' }}</label>
                <textarea id="note" rows="3" wire:model="note" class="input"></textarea>
                @error('note')<p class="error">{{ $message }}</p>@enderror
                <div class="mt-3 flex justify-end">
                    @if ($closed)
                        <button type="button" class="btn" wire:click="reopen" wire:confirm="Reopen this month? Payroll needs a new file afterwards." wire:loading.attr="disabled">Reopen</button>
                    @else
                        <button type="button" class="btn-primary" wire:click="lock" wire:confirm="Submit this month for closing? Once approved, nobody can change its attendance." wire:loading.attr="disabled" @disabled(! $over)>Submit closing</button>
                    @endif
                </div>
            @else
                <p class="text-sm text-slate-600">Your role can look at this, but not change it.</p>
            @endif
            @if ($closed) @can('payroll_handoff.view')<a href="{{ route('attendance.payroll', ['month' => $start->format('Y-m')]) }}" wire:navigate class="text-sm font-medium text-[var(--brand)] hover:underline">Go to Payroll handoff</a>@endcan @endif
        </section>
    </div>

    <h2 class="mb-2 mt-6 font-semibold text-slate-900">History</h2>
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="bg-slate-50"><tr><th class="th">When</th><th class="th">What</th><th class="th">Who</th><th class="th">Note</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($history as $h)
                    <tr wire:key="h-{{ $h->id }}"><td class="td whitespace-nowrap">{{ $h->created_at->format('d M Y, H:i') }}</td><td class="td">{{ \App\Models\AttendanceClosing::ACTIONS[$h->action] }}</td><td class="td">{{ $h->creator?->name }}</td><td class="td">{{ $h->note }}</td></tr>
                @empty
                    <tr><td colspan="4" class="td text-center text-slate-500">This month was never closed.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
