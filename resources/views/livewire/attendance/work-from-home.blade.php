<div>
    <x-page-header title="Work from home" subtitle="Once approved, you can check in from home on those days." :crumbs="['Attendance', 'Work from home']">
        @if ($me) @can('my_attendance.create')<button type="button" wire:click="ask" class="btn-primary">+ Ask for work from home</button>@endcan @endif
    </x-page-header>
    @include('livewire.leave.flash')
    @if (! $me)
        <p class="card text-sm text-slate-600">Your login has no employee record, so there are no requests to show.</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Dates</th><th class="th">Working days</th><th class="th">Reason</th><th class="th">Status</th><th class="th">Note</th><th class="th text-right">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($requests as $r)
                        <tr wire:key="w-{{ $r->id }}">
                            <td class="td whitespace-nowrap">{{ $r->start_date->format('d M Y') }}@if (! $r->start_date->isSameDay($r->end_date)) to {{ $r->end_date->format('d M Y') }}@endif</td>
                            <td class="td">{{ $r->days }}</td><td class="td">{{ $r->reason }}</td><td class="td">@include('livewire.leave.badge', ['status' => $r->status])</td><td class="td">{{ $r->decision_note }}</td>
                            <td class="td text-right">
                                @if ($r->status === 'pending')<button type="button" class="btn" wire:click="withdraw({{ $r->id }})" wire:confirm="Withdraw this request?">Withdraw</button>@endif
                                @if ($r->status === 'approved' && $r->start_date->gt(today()))<button type="button" class="btn" wire:click="cancel({{ $r->id }})" wire:confirm="Cancel and work from the office on these days?">Cancel</button>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="td text-center text-slate-500">No work from home requests yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($asking)
        <x-modal title="Ask for work from home" close="close" wire:key="wfh-modal">
            <form wire:submit="submit" class="max-h-[75dvh] space-y-4 overflow-y-auto px-6 py-5">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="from">Start date</label><input id="from" type="date" wire:model.live="from" class="input">@error('from')<p class="error">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="to">End date</label><input id="to" type="date" wire:model.live="to" class="input">@error('to')<p class="error">{{ $message }}</p>@enderror</div>
                </div>
                <div><label class="label" for="reason">Reason</label><textarea id="reason" rows="3" wire:model="reason" class="input"></textarea>@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
                @if ($daysOff)<p class="error" aria-live="polite">These dates are all weekends or holidays.</p>@endif
                @foreach ($errors->get('form') as $message)<p class="error">{{ $message }}</p>@endforeach
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                    <button type="submit" class="btn-primary" @disabled($daysOff) wire:loading.attr="disabled" wire:target="submit">Send for approval</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
