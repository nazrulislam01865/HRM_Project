<div>
    @php $canDecide = auth()->user()->can('profile_changes.approve'); @endphp
    <x-page-header :title="$canDecide ? 'Review Profile Changes' : 'Team Profile Changes'" :crumbs="['Onboarding & Profile', 'Profile correction requests']">
        <a href="{{ route('employees') }}" wire:navigate class="text-sm text-[var(--brand)]">Employee Directory</a>
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    @if ($appeals->isNotEmpty())
        <section class="card mb-4 border-l-4 border-l-violet-400" aria-labelledby="appeals-h">
            <h2 id="appeals-h" class="font-semibold text-slate-900">Second review asked ({{ $appeals->count() }})</h2>
            <p class="mb-3 text-sm text-slate-500">These employees disagree with a rejection and asked you, as the person above the reviewer, to look again.</p>
            <ul class="space-y-3">
                @foreach ($appeals as $a)
                    <li class="rounded-lg border border-slate-200 p-3 text-sm" wire:key="appeal-{{ $a->id }}">
                        <p class="font-medium text-slate-900">{{ $a->employee->display_name }} <span class="font-normal text-slate-500">· rejected by {{ $a->decider?->name ?? 'HR' }} {{ $a->decided_at?->format('d M Y') }}</span></p>
                        <ul class="mt-2 space-y-1">
                            @foreach ($a->rejectedChanges() as $c)
                                <li>{{ $c['label'] }}: {{ $c['current'] ?: '—' }} → <span class="font-medium">{{ $c['requested'] ?: '—' }}</span>@if (! empty($c['comment']))<span class="block text-xs text-rose-700">Rejection reason: {{ $c['comment'] }}</span>@endif</li>
                            @endforeach
                        </ul>
                        <p class="mt-2 rounded bg-violet-50 p-2 text-violet-900"><span class="font-medium">Employee's note:</span> {{ $a->appeal_note }}</p>
                        @if ($canDecide)
                            <div class="mt-3 grid gap-2 sm:grid-cols-[1fr_auto_auto] sm:items-start">
                                <div>
                                    <label class="sr-only" for="reply-{{ $a->id }}">Reply if you keep the rejection</label>
                                    <input id="reply-{{ $a->id }}" wire:model="appealReply.{{ $a->id }}" class="input" placeholder="Reply if you keep the rejection">
                                    @error('appealReply.'.$a->id)<p class="error">{{ $message }}</p>@enderror
                                </div>
                                <button type="button" wire:click="uphold({{ $a->id }})" class="btn">Keep rejection</button>
                                <button type="button" wire:click="overturn({{ $a->id }})" wire:confirm="Approve these changes and apply them to the profile?" class="btn-primary">Approve changes</button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="card mb-4">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">Profile change requests</h2>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (['pending' => 'All Pending', 'approved' => 'Approved', 'partial' => 'Partially Approved', 'rejected' => 'Rejected'] as $key => $label)
                        <button type="button" wire:click="setTab('{{ $key }}')"
                                @class(['btn', 'border-[var(--brand)] bg-blue-50 text-[var(--brand)]' => $tab === $key])>
                            {{ $label }} ({{ $counts[$key] }})
                        </button>
                    @endforeach
                </div>
            </div>
            @if (! $canDecide)
                <p class="max-w-md text-sm text-slate-500">Changes your team has asked for. HR reviews and decides them; you are kept informed.</p>
            @else
            <div class="flex flex-wrap items-center gap-3">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:click="toggleSelectAllAcrossEmployees" @checked($allAcrossSelected)>
                    Select all across employees
                </label>
                <button wire:click="approveAllSelected" class="btn-primary disabled:opacity-50" @disabled(collect($selected)->flatten()->isEmpty())>
                    Approve All Selected ({{ collect($selected)->flatten()->count() }})
                </button>
                <button class="btn opacity-50" disabled title="Each employee's rejection needs its own comment — reject from their card below.">Reject Selected</button>
            </div>
            @endif
        </div>

        @forelse ($requests as $request)
            @php
                $pendingKeys = collect($request->changes)->where('decision', 'pending')->pluck('key')->all();
                $picked = $selected[$request->id] ?? [];
                $isRejecting = $rejecting[$request->id] ?? false;
                $badge = match ($request->status) {
                    'approved' => 'bg-green-100 text-green-700',
                    'rejected' => 'bg-red-100 text-red-700',
                    'partial' => 'bg-amber-100 text-amber-700',
                    default => 'bg-amber-100 text-amber-700',
                };
                $label = match ($request->status) {
                    'approved' => 'Approved', 'rejected' => 'Rejected', 'partial' => 'Partially Approved', default => 'Pending',
                };
            @endphp
            <section class="mb-5 rounded-xl border border-slate-200 p-4" wire:key="req-{{ $request->id }}">
                <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold">{{ $request->employee->display_name }} · {{ $request->employee->employee_code }}</p>
                    <span class="badge {{ $badge }}">{{ $label }}</span>
                </div>
                <p class="mb-3 text-sm text-slate-600">Employee reason: {{ $request->reason }}</p>
                <div class="overflow-x-auto rounded-lg border border-slate-100">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="th">Section / field</th>
                                <th class="th">Current</th>
                                <th class="th">Requested</th>
                                <th class="th">Decision</th>
                                <th class="th text-right">
                                    @if ($canDecide && $pendingKeys !== [])
                                        <label class="inline-flex items-center gap-1.5 font-normal">
                                            <input type="checkbox" wire:click="toggleRequestAll({{ $request->id }})"
                                                   @checked(count(array_intersect($pendingKeys, $picked)) === count($pendingKeys))>
                                            Select all
                                        </label>
                                    @endif
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($request->changes as $change)
                                @php
                                    $rowBadge = match ($change['decision']) {
                                        'approved' => 'bg-green-100 text-green-700',
                                        'rejected' => 'bg-red-100 text-red-700',
                                        default => 'bg-amber-100 text-amber-700',
                                    };
                                @endphp
                                <tr>
                                    <td class="td">{{ $change['label'] }}</td>
                                    @if (\App\Support\Access::seesChange(auth()->user(), $request->employee, $change['key']))
                                        <td class="td">{{ $change['current'] ?: '—' }}</td>
                                        <td class="td">{{ $change['requested'] ?: '—' }}</td>
                                    @else
                                        <td class="td text-slate-400" colspan="2">Hidden: your role does not show this information.</td>
                                    @endif
                                    <td class="td"><span class="badge {{ $rowBadge }} capitalize">{{ $change['decision'] }}</span></td>
                                    <td class="td text-right">
                                        @if (! $canDecide)
                                        @elseif ($change['decision'] === 'pending')
                                            <input type="checkbox" wire:model="selected.{{ $request->id }}" value="{{ $change['key'] }}">
                                        @else
                                            <svg class="ml-auto h-4 w-4 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                        @endif
                                    </td>
                                </tr>
                                @if (($change['decision'] === 'rejected') && ($change['comment'] ?? null))
                                    <tr><td colspan="5" class="td bg-red-50 text-xs text-red-700">Rejection comment: {{ $change['comment'] }}</td></tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @error("selected.$request->id") <p class="error mt-2">{{ $message }}</p> @enderror

                @if ($isRejecting)
                    <div class="mt-3">
                        <label class="label">Rejection Comment <span class="text-red-600">*</span></label>
                        <p class="mb-1 text-xs text-slate-500">Mandatory when rejecting selected changes</p>
                        <textarea wire:model.live.debounce.400ms="comment.{{ $request->id }}" rows="2" class="input"
                                  placeholder="Explain what's missing or wrong, so the employee knows what to fix."></textarea>
                        @error("comment.$request->id") <p class="error">{{ $message }}</p> @enderror
                    </div>
                @endif

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm text-slate-500">
                        @if ($canDecide){{ count($picked) }} of {{ count($pendingKeys) }} pending changes selected @else {{ count($pendingKeys) }} pending @endif
                        @if ($request->decided_at) &middot; Decision date: {{ $request->decided_at->format('j M Y') }} @endif
                        &middot; <a href="{{ route('employees.show', ['employee' => $request->employee_id, 'from' => 'approvals']) }}" wire:navigate class="text-[var(--brand)]">See employee profile and history</a>
                    </p>
                    @if ($canDecide)
                    <div class="flex gap-2">
                        @if ($isRejecting)
                            <button wire:click="cancelReject({{ $request->id }})" class="btn">Cancel</button>
                            <button wire:click="decide({{ $request->id }}, 'rejected')" class="btn bg-red-600 text-white hover:bg-red-700 disabled:opacity-50" @disabled(trim($comment[$request->id] ?? '') === '')>
                                Confirm Reject ({{ count($picked) }})
                            </button>
                        @else
                            <button wire:click="decide({{ $request->id }}, 'approved')" class="btn-primary disabled:opacity-50" @disabled($picked === [])>Approve Selected ({{ count($picked) }})</button>
                            <button wire:click="startReject({{ $request->id }})" class="btn disabled:opacity-50" @disabled($picked === [])>Reject Selected ({{ count($picked) }})</button>
                        @endif
                    </div>
                    @endif
                </div>
            </section>
        @empty
            <div class="py-8 text-center text-sm text-slate-500">No requests in this view.</div>
        @endforelse

        @if ($requests->total() > 0)
            <div class="mt-2 flex flex-wrap items-center justify-between gap-3 text-sm">
                <span class="text-slate-600">Showing {{ $requests->firstItem() }}-{{ $requests->lastItem() }} of {{ $requests->total() }} employee requests</span>
                <nav class="flex items-center gap-1" aria-label="Pages">
                    <button type="button" wire:click="previousPage" @disabled($requests->onFirstPage()) class="btn disabled:opacity-50">Previous</button>
                    @php
                        $last = max(1, $requests->lastPage());
                        $current = $requests->currentPage();
                        $pages = array_values(array_filter(range(1, $last), fn ($p) => $p === 1 || $p === $last || abs($p - $current) <= 2));
                    @endphp
                    @foreach ($pages as $i => $page)
                        @if ($i > 0 && $page - $pages[$i - 1] > 1)<span class="px-1 text-slate-400">…</span>@endif
                        <button type="button" wire:click="gotoPage({{ $page }})" aria-current="{{ $page === $current ? 'page' : 'false' }}"
                                @class(['btn min-w-9', 'border-[var(--brand)] bg-blue-50 text-[var(--brand)]' => $page === $current])>{{ $page }}</button>
                    @endforeach
                    <button type="button" wire:click="nextPage" @disabled(! $requests->hasMorePages()) class="btn disabled:opacity-50">Next</button>
                </nav>
            </div>
        @endif
    </div>
</div>
