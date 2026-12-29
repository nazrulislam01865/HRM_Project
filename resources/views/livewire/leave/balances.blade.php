<div>
    <x-page-header title="Leave balances" subtitle="Entitlement, balance and every ledger row." :crumbs="['Leave', 'Balances']" />
    @include('livewire.leave.flash')
    <div class="card mb-4 flex flex-wrap gap-3 p-4">
        <div class="min-w-[16rem] flex-1"><label class="label" for="emp">Employee</label>
            <select id="emp" wire:model.live="employee" class="input"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select></div>
        <div><label class="label" for="yr">Year</label>
            <select id="yr" wire:model.live="year" class="input">@foreach ([today()->year - 1, today()->year, today()->year + 1] as $y)<option value="{{ $y }}" @selected($y === $shownYear)>{{ $y }}</option>@endforeach</select></div>
    </div>

    @if ($selected)
        <p class="mb-3 text-sm text-slate-600">Plan: <span class="font-semibold">{{ $plan?->name ?? 'none assigned' }}</span></p>
        <div class="card mb-4 overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Leave type</th><th class="th">Allocated</th><th class="th">Used</th><th class="th">Pending</th><th class="th">Available</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($balances as $b)
                        <tr><td class="td">{{ $b['type']->name }}</td><td class="td">{{ $b['allocated'] }}</td><td class="td">{{ $b['used'] }}</td><td class="td">{{ $b['pending'] }}</td><td class="td font-semibold">{{ $b['available'] }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="td text-center text-slate-500">No leave types for this person.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card mb-4 overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Date</th><th class="th">Leave type</th><th class="th">Entry</th><th class="th">Days</th><th class="th">Reference</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($entries as $e)
                        <tr><td class="td">{{ $e->created_at->format('d M Y') }}</td><td class="td">{{ $e->type->name }}</td><td class="td">{{ ucfirst($e->kind) }}</td><td class="td">{{ $e->days > 0 ? '+' : '' }}{{ $e->days }}</td>
                            <td class="td">{{ $e->leave_request_id ? 'Request #'.$e->leave_request_id : ($e->balance_adjustment_id ? 'Adjustment #'.$e->balance_adjustment_id.' · '.$e->note : 'Plan') }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="td text-center text-slate-500">No entries in {{ $shownYear }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @can('leave_setup.update')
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
