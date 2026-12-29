<div>
    <x-page-header title="Balance adjustments" subtitle="Add or deduct days with a reason. A Super Admin approves each one." :crumbs="['Leave', 'Adjustments']" />
    @include('livewire.leave.flash')
    @can('balance_adjustments.create')
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label" for="a-emp">Employee</label><select id="a-emp" wire:model="employeeId" class="input"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select>@error('employeeId')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="a-type">Leave type</label><select id="a-type" wire:model="typeId" class="input"><option value="">Choose…</option>@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>@error('typeId')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="a-dir">Change</label><select id="a-dir" wire:model="direction" class="input"><option value="add">Add days</option><option value="deduct">Deduct days</option></select></div>
            <div><label class="label" for="a-days">Days</label><input id="a-days" type="number" step="0.5" min="0.5" wire:model="days" class="input">@error('days')<p class="error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2 lg:col-span-3"><label class="label" for="a-why">Reason</label><input id="a-why" wire:model="reason" class="input">@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
            <div class="self-end"><button type="submit" class="btn-primary">Send for approval</button></div>
        </form>
    @endcan
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="bg-slate-50"><tr><th class="th">Employee</th><th class="th">Leave type</th><th class="th">Days</th><th class="th">Reason</th><th class="th">Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $a)
                    <tr wire:key="adj-{{ $a->id }}"><td class="td">{{ $a->employee->display_name }}</td><td class="td">{{ $a->type->name }} {{ $a->year }}</td><td class="td">{{ $a->days > 0 ? '+' : '' }}{{ $a->days }}</td>
                        <td class="td">{{ $a->reason }}@if ($a->decision_note) · {{ $a->decision_note }}@endif</td><td class="td">@include('livewire.leave.badge', ['status' => $a->status])</td></tr>
                @empty
                    <tr><td colspan="5" class="td text-center text-slate-500">No adjustments yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
