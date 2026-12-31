<div>
    <x-page-header title="Approval Delegation" subtitle="Choose who decides while an approver is away. The delegate must already be allowed to approve the same requests." :crumbs="['Access and approval', 'Approval Delegation']">
        @if ($origin === 'approvals' || ! auth()->user()->can('approval_monitoring.view'))<a href="{{ route('approvals') }}" wire:navigate class="btn">My approvals</a>@else<a href="{{ route('approval-monitoring') }}" wire:navigate class="btn">Back to monitoring</a>@endif
        <button type="button" class="btn-primary" wire:click="open">New delegation</button>
    </x-page-header>
    @include('livewire.leave.flash')
    @php $states = ['active' => ['Active', 'bg-emerald-100 text-emerald-800'], 'scheduled' => ['Scheduled', 'bg-blue-100 text-blue-800'], 'standby' => ['Follows leave', 'bg-blue-100 text-blue-800'], 'ended' => ['Expired', 'bg-slate-200 text-slate-700'], 'off' => ['Revoked', 'bg-slate-200 text-slate-700']]; @endphp
    <section class="card overflow-x-auto p-0">
        <table class="table-stack w-full text-sm">
            <thead class="bg-slate-50"><tr><th class="th">From</th><th class="th">To</th><th class="th">Dates</th><th class="th">Processes</th><th class="th">Reason</th><th class="th">Status</th><th class="th"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($delegations as $d)
                    @php $state = $d->state(); @endphp
                    <tr wire:key="dl-{{ $d->id }}"><td class="td stack-title font-medium text-slate-900">{{ $d->approver?->name }}</td><td class="td" data-label="To">{{ $d->delegate?->name }}</td><td class="td" data-label="Dates">{{ \App\Livewire\ApprovalDelegations::when($d) }}</td><td class="td" data-label="Processes">{{ \App\Livewire\ApprovalDelegations::covered($d) }}</td><td class="td" data-label="Reason">{{ $d->reason }}</td>
                        <td class="td" data-label="Status"><span class="badge {{ $states[$state][1] }}">{{ $states[$state][0] }}</span></td>
                        <td class="td stack-actions"><div class="flex justify-end gap-2">@if (! in_array($state, ['ended', 'off']) && ($mayEdit || $d->approver_id === $me->id))<button type="button" class="btn" wire:click="open({{ $d->id }})">Edit</button><button type="button" class="btn text-red-700" wire:click="revoke({{ $d->id }})" wire:confirm="Revoke this delegation?">Revoke</button>@endif</div></td></tr>
                @empty
                    <tr><td colspan="7" class="td py-8 text-center text-slate-500">No delegation yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    @if ($panel)
        <x-side-panel :title="$editingId ? 'Edit delegation' : 'New delegation'" close="close">
            <form id="delegation-form" wire:submit="save" class="space-y-4 text-sm">
                <div><label class="label" for="da">From (approver)</label><select id="da" wire:model.live="approverId" class="input" @disabled(! $managesOthers)><option value="">Choose…</option>@foreach ($approvers as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>@error('approverId')<p class="error">{{ $message }}</p>@enderror</div>
                <fieldset><legend class="label">Processes</legend><p class="mb-1 text-xs text-slate-500">None selected means all of them.</p><div class="max-h-44 space-y-1 overflow-y-auto rounded-md border border-slate-200 p-2">@foreach ($choices as $p)<label class="flex items-center gap-2"><input type="checkbox" wire:model.live="processes" value="{{ $p }}" class="rounded border-slate-300"> <span>{{ config("approvals.processes.$p.label") }}</span></label>@endforeach</div></fieldset>
                <div><label class="label" for="dd">To (delegate)</label><select id="dd" wire:model="delegateId" class="input"><option value="">Choose…</option>@foreach ($delegates as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>@if ($delegates->isEmpty())<p class="mt-1 text-xs text-slate-500">Nobody else may approve all of these. Select fewer processes, or give someone the permission first.</p>@endif @error('delegateId')<p class="error">{{ $message }}</p>@enderror</div>
                <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="syncLeave" class="rounded border-slate-300"> <span>Follow their approved leave instead of fixed dates</span></label>
                @unless ($syncLeave)<div class="grid grid-cols-2 gap-3"><div><label class="label" for="ds">Start date</label><input id="ds" type="date" wire:model="startsOn" class="input">@error('startsOn')<p class="error">{{ $message }}</p>@enderror</div><div><label class="label" for="de">End date</label><input id="de" type="date" wire:model="endsOn" class="input">@error('endsOn')<p class="error">{{ $message }}</p>@enderror</div></div>@else @error('startsOn')<p class="error">{{ $message }}</p>@enderror @endunless
                <div><label class="label" for="dr">Reason</label><textarea id="dr" rows="2" wire:model="reason" class="input"></textarea>@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
            </form>
            <x-slot:footer><button type="button" class="btn" wire:click="close">Cancel</button><button type="submit" form="delegation-form" class="btn-primary" wire:loading.attr="disabled">Save delegation</button></x-slot:footer>
        </x-side-panel>
    @endif
</div>
