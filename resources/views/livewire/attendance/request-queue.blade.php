<div>
    <x-page-header :title="$title" subtitle="Requests of the people you can see. You decide the ones assigned to you." :crumbs="['Attendance', $title]">
        <select wire:model.live="status" class="input" aria-label="Status">
            <option value="all">All</option><option value="pending">Waiting</option><option value="approved">Approved</option><option value="rejected">Rejected</option>
        </select>
    </x-page-header>
    @include('livewire.leave.flash')
    <div class="space-y-3">
        @forelse ($requests as $r)
            <article class="card p-4" wire:key="q-{{ $r->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <p class="font-semibold text-slate-900">{{ $r->employee->display_name }} <span class="font-normal text-slate-500">{{ $r->employee->employee_code }}</span></p>
                    @include('livewire.leave.badge', ['status' => $r->status])
                </div>
                <dl class="mt-2 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($cards[$r->id] ?? [] as $label => $value)<div><dt class="text-slate-500">{{ $label }}</dt><dd class="text-slate-900">{{ $value }}</dd></div>@endforeach
                    @if ($r->decision_note)<div><dt class="text-slate-500">Note</dt><dd>{{ $r->decision_note }}</dd></div>@endif
                </dl>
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
