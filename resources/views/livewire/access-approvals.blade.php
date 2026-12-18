<div>
    <x-page-header title="Access approvals" subtitle="Role requests and role permission changes waiting for a Super Admin. Nobody approves their own request." :crumbs="['Reporting & Admin', 'Access approvals']" />

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">{{ session('error') }}</div>@endif

    <div class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200" role="tablist" aria-label="Approvals">
        @foreach (['requests' => ['Role requests', $requests->count()], 'changes' => ['Role changes', $changes->count()], 'history' => ['Recent decisions', null]] as $key => [$label, $count])
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="setTab('{{ $key }}')"
                    @class(['-mb-px flex shrink-0 items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium', 'border-[var(--brand)] text-slate-900' => $tab === $key, 'border-transparent text-slate-500 hover:text-slate-800' => $tab !== $key])>
                {{ $label }}
                @if ($count)<span class="badge bg-amber-100 text-amber-800">{{ $count }}</span>@endif
            </button>
        @endforeach
    </div>

    @if ($tab === 'requests')
        <div class="space-y-3" role="tabpanel">
            @forelse ($requests as $r)
                @php $own = $r->requested_by === auth()->id() || $r->user_id === auth()->id(); @endphp
                <article class="card" wire:key="r-{{ $r->id }}">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0 space-y-1 text-sm">
                            <h2 class="text-base font-semibold text-slate-900">{{ $r->role->name }} for {{ $r->user->name }}</h2>
                            <p class="flex flex-wrap gap-1.5">
                                <span class="badge bg-slate-100 text-slate-700">{{ \App\Models\UserRole::KINDS[$r->kind] }}</span>
                                @if ($r->kind !== 'main')<span class="badge bg-slate-100 text-slate-700">{{ $r->starts_on->format('d M Y') }} – {{ $r->ends_on?->format('d M Y') ?? 'no end date' }}</span>@endif
                                @if ($r->scope)<span class="badge bg-slate-100 text-slate-700">Scope: {{ $scopeLabels[$r->scope] }}</span>@endif
                                @if ($r->role->sensitiveKeys())<span class="badge bg-rose-100 text-rose-800">Opens sensitive data</span>@endif
                            </p>
                            <p class="text-slate-600">Main role today: {{ $r->user->role?->name ?? 'none' }} · asked by {{ $r->requester?->name ?? '—' }} {{ $r->created_at->diffForHumans() }}</p>
                            <p class="rounded-md bg-slate-50 px-3 py-2 text-slate-700">“{{ $r->reason }}”</p>
                            <a href="{{ route('roles.permissions', $r->role) }}" wire:navigate class="inline-block text-xs font-medium text-[var(--brand)] hover:underline">See what {{ $r->role->name }} may do</a>
                        </div>
                        <div class="w-full shrink-0 space-y-2 lg:w-80">
                            @if ($own)
                                <p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">You asked for this or it is for you, so another Super Admin must decide.</p>
                            @else
                                <label class="label" for="note-r{{ $r->id }}">Note <span class="font-normal text-slate-500">(needed to reject)</span></label>
                                <textarea id="note-r{{ $r->id }}" wire:model="notes.r{{ $r->id }}" rows="2" class="input"></textarea>
                                @error('notes.r'.$r->id)<p class="error">{{ $message }}</p>@enderror
                                <div class="flex gap-2">
                                    <button type="button" wire:click="decideRequest({{ $r->id }}, false)" class="btn flex-1 text-red-700 hover:bg-red-50">Reject</button>
                                    <button type="button" wire:click="decideRequest({{ $r->id }}, true)" class="btn-primary flex-1">Approve</button>
                                </div>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="card py-10 text-center text-sm text-slate-500">No role requests waiting.</div>
            @endforelse
        </div>
    @elseif ($tab === 'changes')
        <div class="space-y-3" role="tabpanel">
            @forelse ($changes as $c)
                @php $d = $c->diff(); $own = $c->requested_by === auth()->id(); @endphp
                <article class="card" wire:key="c-{{ $c->id }}">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0 space-y-2 text-sm">
                            <h2 class="text-base font-semibold text-slate-900">Change to {{ $c->role->name }}</h2>
                            <p class="text-slate-600">Asked by {{ $c->requester?->name ?? '—' }} {{ $c->created_at->diffForHumans() }}</p>
                            @if ($c->reason)<p class="rounded-md bg-slate-50 px-3 py-2 text-slate-700">“{{ $c->reason }}”</p>@endif
                            @php $name = fn ($k) => ($branches[explode('.', $k)[0]]['label'] ?? $k).': '.($labels[explode('.', $k)[1] ?? ''] ?? $k); @endphp
                            @if ($d['added'])
                                <div><p class="font-medium text-emerald-800">Adds</p><ul class="mt-1 flex flex-wrap gap-1">@foreach ($d['added'] as $k)<li class="badge bg-emerald-100 text-emerald-900">{{ $name($k) }}</li>@endforeach</ul></div>
                            @endif
                            @if ($d['removed'])
                                <div><p class="font-medium text-red-800">Removes</p><ul class="mt-1 flex flex-wrap gap-1">@foreach ($d['removed'] as $k)<li class="badge bg-red-100 text-red-900">{{ $name($k) }}</li>@endforeach</ul></div>
                            @endif
                            @if ($d['scopes'])
                                <div><p class="font-medium text-slate-800">Data scope</p><ul class="mt-1 space-y-0.5">@foreach ($d['scopes'] as $b => $s)<li>{{ $branches[$b]['label'] ?? $b }}: {{ $scopeLabels[$s['from']] ?? '—' }} → {{ $scopeLabels[$s['to']] ?? '—' }}</li>@endforeach</ul></div>
                            @endif
                            @if ($d['fields'])
                                <div><p class="font-medium text-slate-800">Settings</p><ul class="mt-1 space-y-0.5">@foreach ($d['fields'] as $f => $v)<li>{{ str_replace('_', ' ', $f) }}: {{ is_bool($v['from']) ? ($v['from'] ? 'on' : 'off') : ($v['from'] ?? '—') }} → {{ is_bool($v['to']) ? ($v['to'] ? 'on' : 'off') : ($v['to'] ?? '—') }}</li>@endforeach</ul></div>
                            @endif
                        </div>
                        <div class="w-full shrink-0 space-y-2 lg:w-80">
                            @if ($own)
                                <p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">You made this change, so another Super Admin must decide. You can withdraw it on the role's page.</p>
                            @else
                                <label class="label" for="note-c{{ $c->id }}">Note <span class="font-normal text-slate-500">(needed to reject)</span></label>
                                <textarea id="note-c{{ $c->id }}" wire:model="notes.c{{ $c->id }}" rows="2" class="input"></textarea>
                                @error('notes.c'.$c->id)<p class="error">{{ $message }}</p>@enderror
                                <div class="flex gap-2">
                                    <button type="button" wire:click="decideChange({{ $c->id }}, false)" class="btn flex-1 text-red-700 hover:bg-red-50">Reject</button>
                                    <button type="button" wire:click="decideChange({{ $c->id }}, true)" class="btn-primary flex-1">Approve</button>
                                </div>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="card py-10 text-center text-sm text-slate-500">No role changes waiting.</div>
            @endforelse
        </div>
    @else
        <section class="card p-0" role="tabpanel">
            <table class="table-stack min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50"><tr><th scope="col" class="th">When</th><th scope="col" class="th">What</th><th scope="col" class="th">Type</th><th scope="col" class="th">Result</th><th scope="col" class="th">Decided by</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($history as $h)
                        <tr>
                            <td class="td whitespace-nowrap" data-label="When">{{ $h['when']->format('d M Y, H:i') }}</td>
                            <td class="td stack-title font-medium text-slate-800">{{ $h['what'] }}</td>
                            <td class="td" data-label="Type">{{ $h['kind'] }}</td>
                            <td class="td" data-label="Result"><span class="flex flex-wrap justify-end gap-1 md:justify-start">{{ $h['status'] }}@if ($h['flag'])<span class="badge bg-orange-100 text-orange-800" title="Applied by the only Super Admin, without a second approver">Flagged</span>@endif</span></td>
                            <td class="td" data-label="Decided by">{{ $h['by'] ?? 'System' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="td py-8 text-center text-slate-500">No decisions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @endif
</div>
