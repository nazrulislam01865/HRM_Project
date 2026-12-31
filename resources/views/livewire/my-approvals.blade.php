<div>
    <x-page-header title="My Approvals" subtitle="Requests waiting for your decision, sent to you or to someone you are covering for." :crumbs="['Workspace', 'My Approvals']">
        <a href="{{ route('delegations', ['from' => 'approvals']) }}" wire:navigate class="btn">My delegation</a>
    </x-page-header>
    @include('livewire.leave.flash')
    @error('process')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @if ($approvals->isEmpty())
        <div class="card py-10 text-center"><p class="font-medium text-slate-800">Nothing is waiting for you</p><p class="mt-1 text-sm text-slate-500">When a request is assigned to you, it appears here and you get a notification.</p></div>
    @endif
    <div class="space-y-3">
        @foreach ($approvals as $a)
            @php $request = $requests[$a->subject_id] ?? null; $request = $a->workflow === 'profile_changes' ? $request : null; $pending = collect($request?->changes)->where('decision', 'pending'); $card = $cards[$a->workflow][$a->subject_id] ?? null; @endphp
            <article class="card p-4" wire:key="a{{ $a->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0"><p class="font-semibold text-slate-900">{{ $a->about() }} <span class="font-normal text-slate-500">· {{ $a->processLabel() }}</span></p>
                        <p class="mt-0.5 text-xs text-slate-500">Sent {{ $a->created_at->diffForHumans() }} · You are the {{ $routing->typeLabel($a->resolved_as) }}@if ($a->approver_id && $a->approver_id !== $me->id) · covering for {{ $a->approver?->name }}@endif</p></div>
                    <span class="flex gap-2">@if (count($a->route ?? []) > 1)<span class="badge bg-slate-100 text-slate-700">Level {{ $a->step }} of {{ count($a->route) }}</span>@endif @include('livewire.partials.request-state', ['state' => $states[$a->id]])</span>
                </div>
                @if ($request?->reason)<p class="mt-2 text-sm text-slate-700"><span class="font-medium">Reason:</span> {{ $request->reason }}</p>@endif
                @if ($pending->isNotEmpty())
                    <ul class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
                        @foreach ($pending as $c)
                            <li class="grid gap-1 px-3 py-2 sm:grid-cols-[12rem_minmax(0,1fr)]"><span class="font-medium text-slate-700">{{ $c['label'] }}</span>
                                <span class="min-w-0 break-words text-slate-600">@if (\App\Support\Access::fieldGroup($c['key']) === 'identity' && ! \App\Support\Access::seesFields($me, $a->employee, 'identity'))<span class="text-slate-400">Hidden: your role does not show ID documents.</span>@else<span class="text-slate-400 line-through">{{ \Illuminate\Support\Str::limit((string) ($c['current'] ?? '') ?: 'empty', 80) }}</span> → <span class="font-medium text-slate-900">{{ \Illuminate\Support\Str::limit((string) ($c['requested'] ?? '') ?: 'empty', 120) }}</span>@endif</span></li>
                        @endforeach
                    </ul>
                @endif
                @if ($card)
                    <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">@foreach ($card as $label => $value)<div class="grid gap-1 px-3 py-2 sm:grid-cols-[12rem_minmax(0,1fr)]"><dt class="font-medium text-slate-700">{{ $label }}</dt><dd class="min-w-0 break-words text-slate-900">{{ $value }}</dd></div>@endforeach</dl>
                @endif
                <details class="mt-3"><summary class="cursor-pointer text-sm font-medium text-[var(--brand)]">Timeline</summary><div class="mt-2">@include('livewire.partials.request-timeline', ['rows' => $trails[$a->id]])</div></details>
                @if ($a->waitsForInfo())<p class="mt-3 rounded-md bg-violet-50 px-3 py-2 text-sm text-violet-900">You asked for information. It comes back to you after the requester answers.</p>
                @else
                    <div class="mt-3"><label for="ma-c{{ $a->id }}" class="label">Reason (required)</label><textarea id="ma-c{{ $a->id }}" rows="2" wire:model="comment.a{{ $a->id }}" class="input" maxlength="1000"></textarea>@error("comment.a{$a->id}")<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" wire:click="approve({{ $a->id }})" wire:loading.attr="disabled" class="btn-primary">Approve</button>
                        @if ($routing->mayAct($me, $a, 'reject'))<button type="button" wire:click="reject({{ $a->id }})" wire:loading.attr="disabled" class="btn text-red-700">Reject</button>@endif
                        @if ($a->requester_id && $routing->mayAct($me, $a, 'request_information'))<button type="button" wire:click="askInfo({{ $a->id }})" wire:loading.attr="disabled" class="btn">Request information</button>@endif
                    </div>
                @endif
            </article>
        @endforeach
    </div>
</div>
