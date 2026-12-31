<div>
    <x-page-header title="Approval Workflows" subtitle="Decide which processes need approval and who approves them, level by level." :crumbs="['Access and approval', 'Approval Workflows']">
        <a href="{{ route('approval-rules.edit', ['process' => 'leave', 'tab' => 'test']) }}" wire:navigate class="btn">Test workflow</a>
    </x-page-header>
    @include('livewire.leave.flash')
    @php $tones = ['published' => 'bg-emerald-100 text-emerald-800', 'draft' => 'bg-amber-100 text-amber-800', 'direct' => 'bg-blue-100 text-blue-800', 'disabled' => 'bg-slate-200 text-slate-700']; @endphp
    <section class="card overflow-hidden p-0">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:max-w-2xl">
            <div><label class="label" for="ws">Mode or status</label><select id="ws" wire:model.live="state" class="input"><option value="">All</option>@foreach (\App\Livewire\ApprovalRules::STATES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label class="label" for="wm">Module</label><select id="wm" wire:model.live="module" class="input"><option value="">All modules</option>@foreach ($modules as $m)<option>{{ $m }}</option>@endforeach</select></div>
        </div>
        <div class="overflow-x-auto">
            <table class="table-stack w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Approval process</th><th class="th">Process mode</th><th class="th">Default approval path</th><th class="th">Status</th><th class="th"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $r)
                        <tr wire:key="w-{{ $r->key }}">
                            <td class="td stack-title"><span class="font-medium text-slate-900">{{ $r->def['label'] }}</span><span class="block text-xs font-normal text-slate-500">{{ $r->def['code'] }} · {{ $r->def['module'] }}</span></td>
                            <td class="td min-w-48" data-label="Process mode">
                                <select class="input" aria-label="Process mode: {{ $r->def['label'] }}" wire:change="changeMode('{{ $r->key }}', $event.target.value)" wire:confirm="Change this mode? It applies to new requests only." wire:key="m-{{ $r->key }}-{{ $r->rule->mode }}" @disabled(! $canEdit || ($r->def['locked'] ?? false))>
                                    @foreach (config('approvals.modes') as $k => $l)<option value="{{ $k }}" @selected($r->rule->mode === $k)>{{ $l }}</option>@endforeach
                                </select>
                                @if ($r->def['locked'] ?? false)<p class="mt-1 text-xs text-slate-500">Always needs approval with HR.</p>@endif
                            </td>
                            <td class="td" data-label="Default approval path">@if ($r->rule->mode === 'approval')<span class="text-slate-700">{{ implode(' › ', $r->path) }}</span>@else<span class="text-slate-500">{{ $r->rule->mode === 'direct' ? 'Applied at once, without approval' : 'No new requests can be sent' }}</span>@endif</td>
                            <td class="td" data-label="Status"><span class="badge {{ $tones[$r->state] }}">{{ \App\Livewire\ApprovalRules::STATES[$r->state] }}</span>
                                @if ($r->state === 'draft')<span class="mt-1 block text-xs text-slate-500">Needs no approval until it is published.</span>@elseif ($r->rule->draft)<span class="mt-1 block text-xs text-slate-500">A newer draft is saved.</span>@endif</td>
                            <td class="td stack-actions text-right">@if ($r->rule->mode === 'approval')<a href="{{ route('approval-rules.edit', $r->key) }}" wire:navigate class="btn whitespace-nowrap">{{ $canEdit ? 'Configure approval' : 'View approval' }}</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="td py-8 text-center text-slate-500">No process matches these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
