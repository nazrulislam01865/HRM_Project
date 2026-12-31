<div>
    <x-page-header title="Leave balances" subtitle="Days left and what happened to them." :crumbs="['Leave', 'Balances']">
        @can('leave_balances.export')<button type="button" wire:click="export" wire:loading.attr="disabled" class="btn">Export CSV</button>@endcan
    </x-page-header>
    @include('livewire.leave.flash')
    <div class="card mb-4 flex flex-wrap gap-3 p-4">
        <div class="min-w-[16rem] flex-1"><label class="label" for="emp">Employee</label>
            <select id="emp" wire:model.live="employee" class="input"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select></div>
        <div><label class="label" for="yr">Year</label>
            <select id="yr" wire:model.live="year" class="input">@foreach ([today()->year - 1, today()->year, today()->year + 1] as $y)<option value="{{ $y }}" @selected($y === $shownYear)>{{ $y }}</option>@endforeach</select></div>
    </div>

    @if ($selected)
        <p class="mb-3 text-sm text-slate-600">Plan: <span class="font-semibold">{{ $plan?->name ?? 'none assigned' }}</span></p>
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($balances as $b)
                @include('livewire.leave.balance-card', ['name' => $b['type']->name, 'unlimited' => $b['unlimited'], 'b' => $b])
            @empty
                <p class="card text-sm text-slate-500">No leave types for this person.</p>
            @endforelse
        </div>

        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-slate-900">History</h2>
            <div class="flex flex-wrap gap-2" role="group" aria-label="Show history of">
                <button type="button" wire:click="$set('type', null)" aria-pressed="{{ $type ? 'false' : 'true' }}" @class(['rounded-full border px-3 py-1 text-sm', 'border-brand bg-brand text-white' => ! $type, 'border-slate-300 bg-white text-slate-700' => $type])>All</button>
                @foreach ($balances as $b)
                    <button type="button" wire:click="$set('type', {{ $b['type']->id }})" aria-pressed="{{ $type === $b['type']->id ? 'true' : 'false' }}" @class(['rounded-full border px-3 py-1 text-sm', 'border-brand bg-brand text-white' => $type === $b['type']->id, 'border-slate-300 bg-white text-slate-700' => $type !== $b['type']->id])>{{ $b['type']->name }}</button>
                @endforeach
            </div>
        </div>
        <div class="mb-4">@include('livewire.leave.history')</div>

        <details class="card mb-4 p-0" wire:key="ledger">
            <summary class="cursor-pointer px-4 py-3 text-sm font-medium text-slate-700">Accounting records (for audit)</summary>
            <div class="overflow-x-auto border-t border-slate-100">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr><th class="th">Date</th><th class="th">Leave type</th><th class="th">Entry</th><th class="th">Days</th><th class="th">Reference</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($entries as $e)
                            <tr><td class="td">{{ $e->created_at->format('d M Y') }}</td><td class="td">{{ $e->type->name }}</td><td class="td">{{ ucfirst($e->kind) }}</td><td class="td">{{ $e->days > 0 ? '+' : '' }}{{ $e->days }}</td>
                                <td class="td">{{ $e->leave_request_id ? 'Request #'.$e->leave_request_id : ($e->balance_adjustment_id ? 'Adjustment #'.$e->balance_adjustment_id : 'Plan') }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
        @can('leave_plans.publish')
            @if ($selected->user_id !== auth()->id())
                <form wire:submit="override" class="card grid gap-3 p-4 sm:grid-cols-[1fr_2fr_auto] sm:items-end">
                    <div><label class="label" for="plan">Override plan</label><select id="plan" wire:model="planId" class="input"><option value="">Choose…</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>@error('planId')<p class="error">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="why">Reason</label><input id="why" wire:model="reason" class="input">@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
                    <button type="submit" class="btn">Save override</button>
                </form>
            @endif
        @endcan
    @endif
</div>
