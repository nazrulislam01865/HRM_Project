<div>
    <x-page-header title="My Requests" subtitle="What you sent, who has it now, and what you still have to answer." :crumbs="['Workspace', 'My Requests']">
        <button type="button" class="btn-primary" wire:click="toggleNew">New request</button>
    </x-page-header>
    @include('livewire.leave.flash')
    @error('process')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    <div class="mb-4 max-w-xs"><label class="label" for="mrs">Status</label><select id="mrs" wire:model.live="status" class="input"><option value="">All</option>@foreach (\App\Services\SlaEngine::STATES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div class="space-y-3">
        @foreach ($drafts as $d)
            <article class="card flex flex-wrap items-center justify-between gap-3 p-4" wire:key="d-{{ $d->id }}">
                <div><h2 class="font-semibold text-slate-900">Leave Application</h2><p class="text-sm text-slate-600">{{ $d->type->name }} · {{ $d->start_date->format('d M Y') }} to {{ $d->end_date->format('d M Y') }}</p></div>
                <div class="flex flex-wrap items-center gap-2">@include('livewire.partials.request-state', ['state' => 'draft'])<a class="btn" wire:navigate href="{{ route('leave.mine', ['from' => $d->id]) }}">Continue</a><button type="button" class="btn text-red-700" wire:click="deleteDraft({{ $d->id }})" wire:confirm="Delete this draft?">Delete draft</button></div>
            </article>
        @endforeach
        @foreach ($requests as $r)
            @php $last = $r->last; $card = $cards[$last->workflow][$last->subject_id] ?? []; $leave = $r->subject instanceof \App\Models\LeaveRequest ? $r->subject : null; @endphp
            <article class="card p-4" wire:key="mr-{{ $last->workflow }}-{{ $last->subject_id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0"><h2 class="font-semibold text-slate-900">{{ $last->processLabel() }}</h2><p class="text-sm text-slate-600">{{ collect([$card['Request'] ?? null, $card['Dates'] ?? null])->filter()->implode(' · ') }}</p>
                        @if ($leave?->replaces_id)<p class="text-xs text-slate-500">Replaces an earlier request.</p>@endif</div>
                    @include('livewire.partials.request-state', ['state' => $r->state])
                </div>
                @if ($last->waitsForInfo())
                    <div class="mt-3 rounded-md bg-violet-50 p-3 text-sm text-violet-900"><p class="font-medium">The approver asks:</p><p>{{ $last->info_question }}</p></div>
                @endif
                <details class="mt-3" @if ($last->status === 'pending') open @endif><summary class="cursor-pointer text-sm font-medium text-[var(--brand)]">Timeline</summary><div class="mt-2">@include('livewire.partials.request-timeline', ['rows' => $r->rows])</div></details>
                @if ($last->waitsForInfo() || $r->withdraw)
                    <div class="mt-3"><label class="label" for="reply-{{ $last->id }}">{{ $last->waitsForInfo() ? 'Your answer, or the reason to withdraw' : 'Reason to withdraw' }}</label><textarea id="reply-{{ $last->id }}" rows="2" wire:model="reply.{{ $last->id }}" class="input" maxlength="1000"></textarea>@error("reply.{$last->id}")<p class="error">{{ $message }}</p>@enderror</div>
                @endif
                <div class="mt-3 flex flex-wrap gap-2">
                    @if ($last->waitsForInfo())<button type="button" class="btn-primary" wire:click="resubmit({{ $last->id }})" wire:loading.attr="disabled">Resubmit</button>@endif
                    @if ($leave?->status === 'pending')<a class="btn" wire:navigate href="{{ route('leave.mine', ['from' => $leave->id]) }}">Edit request</a>@endif
                    @if ($r->withdraw)<button type="button" class="btn" wire:click="withdraw({{ $last->id }})" wire:loading.attr="disabled">Withdraw</button>@endif
                    @if ($leave?->status === 'rejected' && ($last->settings['reject'] ?? 'return') === 'return')<a class="btn" wire:navigate href="{{ route('leave.mine', ['from' => $leave->id]) }}">Create new request</a>@endif
                    @if ($leave?->status === 'approved' && $leave->start_date->gt(today()))<a class="btn" wire:navigate href="{{ route('leave.mine') }}">Request a cancellation</a>@endif
                </div>
            </article>
        @endforeach
        @if ($requests->isEmpty() && $drafts->isEmpty())<div class="card py-10 text-center text-sm text-slate-500">No requests here yet.</div>@endif
    </div>
    @if ($choosing)
        <x-side-panel title="New request" subtitle="Choose what you want to ask for." close="toggleNew">
            <ul class="space-y-2">@forelse ($startable as $s)<li><a href="{{ $s['url'] }}" wire:navigate class="block rounded-lg border border-slate-200 px-4 py-3 hover:border-[var(--brand)]"><span class="block font-medium text-slate-900">{{ $s['label'] }}</span><span class="block text-xs text-slate-500">{{ $s['module'] }}</span></a></li>@empty<li class="text-sm text-slate-500">Your role cannot send any request.</li>@endforelse</ul>
        </x-side-panel>
    @endif
</div>
