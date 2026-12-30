<div>
    <x-page-header title="Team leave requests" subtitle="Requests of the people you can see. You decide the ones assigned to you." :crumbs="['Leave', 'Team requests']">
        <select wire:model.live="status" class="input" aria-label="Status">
            <option value="all">All</option><option value="pending">Waiting</option><option value="approved">Approved</option><option value="rejected">Rejected</option>
        </select>
        @can('leave_requests.export')<button type="button" wire:click="export" wire:loading.attr="disabled" class="btn whitespace-nowrap">Export CSV</button>@endcan
    </x-page-header>
    @include('livewire.leave.flash')
    <div class="space-y-3">
        @forelse ($requests as $r)
            <article class="card p-4" wire:key="t-{{ $r->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="font-semibold text-slate-900">{{ $r->employee->display_name }} <span class="font-normal text-slate-500">· {{ $r->type->name }}</span></p>
                        <p class="text-sm text-slate-600">{{ $r->start_date->format('d M Y') }} to {{ $r->end_date->format('d M Y') }} · {{ $r->days }} day(s)</p>
                        @if ($private->contains($r->id))
                            <p class="mt-1 text-sm text-slate-700">{{ $r->reason }}</p>
                            @if ($r->attachment_path)<a class="text-sm text-[var(--brand)] hover:underline" href="{{ route('leave.file', $r->id) }}">{{ $r->attachment_name }}</a>@endif
                        @endif
                        @if ($r->decision_note)<p class="mt-1 text-sm text-slate-500">Note: {{ $r->decision_note }}</p>@endif
                    </div>
                    @include('livewire.leave.badge', ['status' => $r->status])
                </div>
                @if ($mine->contains($r->id))
                    <div class="mt-3 flex flex-wrap items-start gap-2">
                        <button type="button" class="btn-primary" wire:click="decide({{ $r->id }}, true)" wire:confirm="Approve this request?">Approve</button>
                        <div class="min-w-[14rem] flex-1">
                            <input type="text" class="input" wire:model="note.{{ $r->id }}" placeholder="Reason, if you reject" aria-label="Decision note">
                            @error("note.{$r->id}")<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <button type="button" class="btn" wire:click="decide({{ $r->id }}, false)">Reject</button>
                    </div>
                @endif
            </article>
        @empty
            <p class="card text-center text-sm text-slate-500">No requests.</p>
        @endforelse
    </div>
</div>
