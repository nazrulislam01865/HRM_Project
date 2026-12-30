<div>
    <x-page-header title="My approvals" subtitle="Requests waiting for your decision: assigned to you, to someone you are covering for, or (Super Admins) role requests from others" :crumbs="['Workspace', 'My approvals']" />
    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif

    @if ($total === 0)
        <div class="card py-10 text-center">
            <svg class="mx-auto h-10 w-10 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <p class="mt-2 font-medium text-slate-800">Nothing is waiting for you</p>
            <p class="mt-1 text-sm text-slate-500">When a request is assigned to you, it appears here and you get a notification.</p>
        </div>
    @endif

    @if ($approvals->isNotEmpty())
        <section class="mb-6" aria-labelledby="ma-requests">
            <h2 id="ma-requests" class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">Employee requests ({{ $approvals->count() }})</h2>
            <div class="space-y-3">
                @foreach ($approvals as $a)
                    @php $request = $requests[$a->subject_id] ?? null; $pending = collect($request?->changes)->where('decision', 'pending'); @endphp
                    <article class="card p-4" wire:key="a{{ $a->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-900">{{ $a->employee?->display_name }} <span class="font-normal text-slate-500">· {{ config("approvals.workflows.{$a->workflow}.label", $a->workflow) }}</span></p>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    Sent {{ $a->created_at->diffForHumans() }} · {{ $a->resolved_as === 'reassigned' ? 'Reassigned to you' : 'You are the '.(config('approvals.approver_types')[$a->resolved_as] ?? 'HR Representative') }}
                                    @if ($a->approver_id && $a->approver_id !== auth()->id()) · covering for {{ $a->approver?->name }}@endif
                                </p>
                            </div>
                            <span class="badge bg-amber-100 text-amber-800">{{ $a->waitsForInfo() ? 'Waiting for an answer' : 'Pending' }}{{ count($a->route ?? []) > 1 ? ' · step '.$a->step.' of '.count($a->route) : '' }}</span>
                        </div>
                        @foreach ($trails[$a->id] as $done)<p class="mt-2 text-sm text-green-800">Approved by {{ $done->decider?->name ?? 'System' }} on {{ $done->decided_at?->format('d M Y') }}{{ $done->note ? ': “'.$done->note.'”' : '' }}</p>@endforeach
                        @if ($a->info_question)<p class="mt-2 text-sm text-slate-700"><span class="font-medium">Question:</span> {{ $a->info_question }}<br><span class="font-medium">Answer:</span> {{ $a->info_reply ?? 'not yet' }}</p>@endif
                        @if ($request?->reason)<p class="mt-2 text-sm text-slate-700"><span class="font-medium">Reason:</span> {{ $request->reason }}</p>@endif
                        @if ($pending->isNotEmpty())
                            <ul class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
                                @foreach ($pending as $c)
                                    <li class="grid gap-1 px-3 py-2 sm:grid-cols-[12rem_minmax(0,1fr)]">
                                        <span class="font-medium text-slate-700">{{ $c['label'] }}</span>
                                        <span class="min-w-0 break-words text-slate-600">@if (\App\Support\Access::fieldGroup($c['key']) === 'identity' && ! \App\Support\Access::seesFields(auth()->user(), $a->employee, 'identity'))<span class="text-slate-400">Hidden: your role does not show ID documents.</span>@else<span class="text-slate-400 line-through">{{ \Illuminate\Support\Str::limit((string) ($c['current'] ?? '') ?: 'empty', 80) }}</span> → <span class="font-medium text-slate-900">{{ \Illuminate\Support\Str::limit((string) ($c['requested'] ?? '') ?: 'empty', 120) }}</span>@endif</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($card = $cards[$a->workflow][$a->subject_id] ?? null)
                            <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
                                @foreach ($card as $label => $value)
                                    <div class="grid gap-1 px-3 py-2 sm:grid-cols-[12rem_minmax(0,1fr)]"><dt class="font-medium text-slate-700">{{ $label }}</dt><dd class="min-w-0 break-words text-slate-900">{{ $value }}</dd></div>
                                @endforeach
                            </dl>
                        @endif
                        <div class="mt-3 flex flex-wrap items-start gap-2">
                            <button type="button" wire:click="approve({{ $a->id }})" wire:confirm="{{ $a->workflow === 'profile_changes' ? 'Approve every change in this request?' : 'Approve this request?' }}" wire:loading.attr="disabled" class="btn-primary">Approve</button>
                            <div class="min-w-[14rem] flex-1">
                                <label for="ma-c{{ $a->id }}" class="sr-only">Reason or question</label>
                                <input id="ma-c{{ $a->id }}" type="text" wire:model="comment.a{{ $a->id }}" placeholder="Reason, if you reject, or a question" class="input">
                                @error("comment.a{$a->id}")<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <button type="button" wire:click="reject({{ $a->id }})" wire:loading.attr="disabled" class="btn">Reject</button>
                            @if (config("approvals.workflows.{$a->workflow}.own") && $a->employee?->user_id)<button type="button" wire:click="askInfo({{ $a->id }})" wire:loading.attr="disabled" class="btn">Ask for information</button>@endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    @if ($roleRequests->isNotEmpty())
        <section class="mb-6" aria-labelledby="ma-roles">
            <h2 id="ma-roles" class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">Role requests ({{ $roleRequests->count() }})</h2>
            <div class="space-y-3">
                @foreach ($roleRequests as $r)
                    <article class="card p-4" wire:key="r{{ $r->id }}">
                        <p class="font-semibold text-slate-900">{{ $r->role?->name }} for {{ $r->user?->name }} <span class="font-normal text-slate-500">· {{ \App\Models\UserRole::KINDS[$r->kind] ?? $r->kind }}</span></p>
                        <p class="mt-0.5 text-xs text-slate-500">Asked by {{ $r->requester?->name ?? 'unknown' }} {{ $r->created_at->diffForHumans() }}@if ($r->kind === 'temporary' && $r->ends_on) · {{ $r->starts_on->format('d M Y') }} to {{ $r->ends_on->format('d M Y') }}@endif</p>
                        @if ($r->reason)<p class="mt-2 text-sm text-slate-700"><span class="font-medium">Reason:</span> {{ $r->reason }}</p>@endif
                        <div class="mt-3 flex flex-wrap items-start gap-2">
                            <button type="button" wire:click="decideRole({{ $r->id }}, true)" wire:confirm="Give {{ $r->role?->name }} to {{ $r->user?->name }}?" wire:loading.attr="disabled" class="btn-primary">Approve</button>
                            <div class="min-w-[14rem] flex-1">
                                <label for="ma-r{{ $r->id }}" class="sr-only">Reason for rejecting</label>
                                <input id="ma-r{{ $r->id }}" type="text" wire:model="comment.r{{ $r->id }}" placeholder="Reason, if you reject" class="input">
                                @error("comment.r{$r->id}")<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <button type="button" wire:click="decideRole({{ $r->id }}, false)" wire:loading.attr="disabled" class="btn">Reject</button>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    @if ($roleChanges->isNotEmpty())
        <section aria-labelledby="ma-changes">
            <h2 id="ma-changes" class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">Role permission changes ({{ $roleChanges->count() }})</h2>
            <div class="space-y-3">
                @foreach ($roleChanges as $c)
                    <article class="card flex flex-wrap items-center justify-between gap-3 p-4" wire:key="c{{ $c->id }}">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-900">Permissions of {{ $c->role?->name }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">Changed by {{ $c->requester?->name ?? 'unknown' }} {{ $c->created_at->diffForHumans() }}@if ($c->reason) · {{ $c->reason }}@endif</p>
                        </div>
                        <a href="{{ route('access-approvals', ['tab' => 'changes']) }}" wire:navigate class="btn-primary">Review the changes</a>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</div>
