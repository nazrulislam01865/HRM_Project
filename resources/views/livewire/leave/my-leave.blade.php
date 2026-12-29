<div>
    <x-page-header title="My leave" :subtitle="$plan ? 'Plan: '.$plan->name.($approver ? ' · Approver: '.$approver->name : '') : null" :crumbs="['Leave', 'My leave']">
        @if ($plan) @can('my_leave.create')<button type="button" wire:click="apply" class="btn-primary">+ Apply for leave</button>@endcan @endif
    </x-page-header>
    @include('livewire.leave.flash')

    @if (! $me)
        <p class="card text-sm text-slate-600">Your login has no employee record, so there is no leave to show.</p>
    @elseif (! $plan)
        <p class="card text-sm text-slate-600">No leave plan applies to you yet. Ask HR to assign one.</p>
    @else
        <div class="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($cards as $c)
                <div class="stat">
                    <p class="stat-label">{{ $c['rule']->type->name }}</p>
                    @if ($c['rule']->annual_days === null)
                        <p class="stat-value">No quota</p>
                        <p class="stat-hint">{{ $c['used'] }} used · {{ $c['pending'] }} pending</p>
                    @else
                        <p class="stat-value">{{ $c['available'] }} <span class="text-sm font-normal text-slate-500">available</span></p>
                        <p class="stat-hint">{{ $c['allocated'] }} allocated · {{ $c['used'] }} used · {{ $c['pending'] }} pending</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($me)
        <div class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Type</th><th class="th">Dates</th><th class="th">Days</th><th class="th">Status</th><th class="th">Note</th><th class="th text-right">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($requests as $r)
                        <tr wire:key="lr-{{ $r->id }}">
                            <td class="td">{{ $r->type->name }}</td>
                            <td class="td whitespace-nowrap">{{ $r->start_date->format('d M Y') }}@if (! $r->start_date->isSameDay($r->end_date)) to {{ $r->end_date->format('d M Y') }}@endif</td>
                            <td class="td">{{ $r->days }}</td>
                            <td class="td">@include('livewire.leave.badge', ['status' => $r->status])</td>
                            <td class="td">{{ $r->decision_note }}@if ($r->attachment_path) <a class="text-[var(--brand)] hover:underline" href="{{ route('leave.file', $r->id) }}">{{ $r->attachment_name }}</a>@endif</td>
                            <td class="td text-right">
                                @if ($r->status === 'pending')<button type="button" class="btn" wire:click="withdraw({{ $r->id }})" wire:confirm="Withdraw this request?">Withdraw</button>@endif
                                @if ($r->status === 'approved' && $r->start_date->gt(today()))<button type="button" class="btn" wire:click="cancel({{ $r->id }})" wire:confirm="Ask to cancel this approved leave?">Cancel leave</button>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="td text-center text-slate-500">No leave requests yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($applying)
        <x-modal title="Apply for leave" close="close" wire:key="apply-modal">
            <form wire:submit="submit" class="max-h-[75dvh] space-y-4 overflow-y-auto px-6 py-5">
                <div><label class="label" for="type">Leave type</label>
                    <select id="type" wire:model.live="typeId" class="input"><option value="">Choose…</option>@foreach ($cards as $c)<option value="{{ $c['rule']->leave_type_id }}">{{ $c['rule']->type->name }}</option>@endforeach</select>
                    @error('typeId')<p class="error">{{ $message }}</p>@enderror</div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="from">Start date</label><input id="from" type="date" wire:model.live="from" class="input">@error('from')<p class="error">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="to">End date</label><input id="to" type="date" wire:model.live="to" class="input">@error('to')<p class="error">{{ $message }}</p>@enderror</div>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="half"> Half day</label>
                <div><label class="label" for="reason">Reason</label><textarea id="reason" rows="3" wire:model="reason" class="input"></textarea>@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="file">Evidence (PDF or image, optional unless asked)</label><input id="file" type="file" wire:model="file" class="input">@error('file')<p class="error">{{ $message }}</p>@enderror</div>
                @if ($preview)
                    <div class="rounded-lg bg-slate-50 p-3 text-sm" aria-live="polite">
                        <p><span class="font-semibold">{{ $preview['days'] }}</span> working day(s) will be charged.
                            @if ($preview['available'] !== null) {{ $preview['available'] }} available, {{ round($preview['available'] - $preview['days'], 1) }} after this request.@endif</p>
                        @foreach ($preview['errors'] as $message)<p class="error">{{ $message }}</p>@endforeach
                    </div>
                @endif
                @foreach ($errors->get('form') as $message)<p class="error">{{ $message }}</p>@endforeach
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled">Submit application</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
