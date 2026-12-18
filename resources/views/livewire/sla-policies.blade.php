<div>
    @php
        $canEdit = auth()->user()->can('sla.update');
        $switch = 'relative mt-0.5 h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-[var(--brand)] peer-checked:after:translate-x-5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--brand)]';
        $moduleTones = ['bg-emerald-100 text-emerald-800', 'bg-violet-100 text-violet-800', 'bg-sky-100 text-sky-800', 'bg-amber-100 text-amber-900', 'bg-rose-100 text-rose-800'];
        $tone = fn ($m) => $moduleTones[crc32((string) $m) % count($moduleTones)];
    @endphp
    <x-page-header title="SLA Timer & Auto-Escalation Policy" subtitle="Configure SLA deadlines, automatic reminders, fallback escalation rules, and background scheduler settings." :crumbs="['Settings', 'Workflows', 'SLA & Auto-Escalation']">
        @can('sla.create')<button type="button" wire:click="open" class="btn-primary">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            Create SLA Policy</button>@endcan
        @can('sla.update')<button type="button" wire:click="runCheck" class="btn" wire:loading.attr="disabled" wire:target="runCheck">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
            Run Manual Check</button>@endcan
        <a href="#sla-engine" class="btn">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.343 3.94c.09-.542.56-.94 1.11-.94h1.093c.55 0 1.02.398 1.11.94l.149.894c.07.424.384.764.78.93.398.164.855.142 1.205-.108l.737-.527a1.125 1.125 0 011.45.12l.773.774c.39.389.44 1.002.12 1.45l-.527.737c-.25.35-.272.806-.107 1.204.165.397.505.71.93.78l.893.15c.543.09.94.56.94 1.109v1.094c0 .55-.397 1.02-.94 1.11l-.893.149c-.425.07-.765.383-.93.78-.165.398-.143.854.107 1.204l.527.738c.32.447.269 1.06-.12 1.45l-.774.773a1.125 1.125 0 01-1.449.12l-.738-.527c-.35-.25-.806-.272-1.203-.107-.397.165-.71.505-.781.929l-.149.894c-.09.542-.56.94-1.11.94h-1.094c-.55 0-1.019-.398-1.11-.94l-.148-.894c-.071-.424-.384-.764-.781-.93-.398-.164-.854-.142-1.204.108l-.738.527c-.447.32-1.06.269-1.45-.12l-.773-.774a1.125 1.125 0 01-.12-1.45l.527-.737c.25-.35.273-.806.108-1.204-.165-.397-.505-.71-.93-.78l-.894-.15c-.542-.09-.94-.56-.94-1.109v-1.094c0-.55.398-1.02.94-1.11l.894-.149c.424-.07.765-.383.93-.78.165-.398.143-.854-.107-1.204l-.527-.738a1.125 1.125 0 01.12-1.45l.773-.773a1.125 1.125 0 011.45-.12l.737.527c.35.25.807.272 1.204.107.397-.165.71-.505.78-.929l.15-.894z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            Settings</a>
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    @if ($checkResult)<div class="mb-4 rounded-md border border-blue-200 bg-blue-50 px-4 py-2 text-sm text-blue-800" role="status">{{ $checkResult }}</div>@endif

    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-4"><p class="text-sm text-slate-600">Active SLA Policies</p><p class="mt-1 text-xl font-bold text-slate-900">{{ $stats['active'] }} {{ \Illuminate\Support\Str::plural('Rule', $stats['active']) }} Active</p></div>
        <div class="card p-4"><p class="text-sm text-slate-600">Escalation Scheduler</p>
            <p class="mt-1 flex items-center gap-2 text-xl font-bold text-slate-900"><span class="h-2.5 w-2.5 rounded-full {{ $healthy ? 'bg-emerald-500' : 'bg-amber-500' }}" aria-hidden="true"></span>{{ $healthy ? 'Running (Every 15 mins)' : 'Not running' }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-600">Overdue Alerts Today</p><p class="mt-1 text-xl font-bold text-slate-900">{{ $stats['escalatedToday'] }} Escalated</p></div>
        <div class="card p-4"><p class="text-sm text-slate-600">Pending Requests Tracked</p><p class="mt-1 text-xl font-bold text-slate-900">{{ $stats['pending'] }} Monitored</p></div>
    </div>

    <section class="card mb-5 p-0">
        <h2 class="border-b border-slate-200 px-4 py-3 font-semibold text-slate-900">Automated Workflow SLA &amp; Escalation Rules</h2>
        <div class="overflow-x-auto">
            <table class="table-stack min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th scope="col" class="th">Workflow Name &amp; Module</th>
                        <th scope="col" class="th">Workflow Step</th>
                        <th scope="col" class="th">SLA Threshold</th>
                        <th scope="col" class="th">Auto-Reminder</th>
                        <th scope="col" class="th">Escalation Action &amp; Target</th>
                        <th scope="col" class="th">Scheduler Status</th>
                        <th scope="col" class="th">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($policies as $p)
                        <tr wire:key="sla-{{ $p->id }}" class="align-middle">
                            <td class="td stack-title"><p class="font-medium text-slate-900">{{ $workflows[$p->workflow]['label'] ?? $p->workflow }}</p><span class="badge mt-1 {{ $tone($workflows[$p->workflow]['module'] ?? '') }}">{{ $workflows[$p->workflow]['module'] ?? '' }}</span></td>
                            <td class="td" data-label="Step">{{ $p->step }}</td>
                            <td class="td whitespace-nowrap" data-label="SLA threshold">{{ $p->threshold_hours }} Hours</td>
                            <td class="td whitespace-nowrap" data-label="Reminder">{{ $p->reminder_hours ? 'After '.$p->reminder_hours.'h (In-app)' : 'Before the limit (In-app)' }}</td>
                            <td class="td" data-label="Escalates to">{{ $p->escalate_to === 'hr' ? 'Escalate to ' : 'Auto-route to ' }}{{ $targets[$p->escalate_to] }}</td>
                            <td class="td" data-label="Scheduler"><span @class(['badge', 'bg-emerald-100 text-emerald-800' => $p->is_active, 'bg-slate-200 text-slate-600' => ! $p->is_active])>{{ $p->is_active ? 'Active (Every 15 min)' : 'Off' }}</span></td>
                            <td class="td stack-actions">
                                @if ($canEdit)
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button" wire:click="open({{ $p->id }})" class="whitespace-nowrap text-sm font-medium text-[var(--brand)] hover:underline" aria-label="Edit SLA policy {{ $p->step }}">Edit</button>
                                        <x-row-menu :label="'More actions for '.$p->step">
                                            <button type="button" wire:click="toggleActive({{ $p->id }})" role="menuitem" class="block w-full px-3 py-2 text-left hover:bg-slate-50">{{ $p->is_active ? 'Switch off' : 'Switch on' }}</button>
                                        </x-row-menu>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="td py-10 text-center text-slate-500">No SLA policy yet. Create one so overdue approvals do not wait forever.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section id="sla-engine" class="card scroll-mt-4" aria-labelledby="engine-h">
        <h2 id="engine-h" class="mb-4 font-semibold text-slate-900">Background Escalation Engine Status</h2>
        <div class="grid gap-6 lg:grid-cols-2">
            <dl class="space-y-4 text-sm">
                <div>
                    <dt class="font-semibold text-slate-900">Scheduler Status</dt>
                    <dd class="text-slate-600">
                        @if ($healthy){{ 'Healthy / Active • Last Checked: '.$stats['lastRun']->diffForHumans().' ('.$stats['lastRun']->format('M d, Y, H:i').')' }}
                        @elseif ($stats['lastRun']){{ 'Not running • Last checked '.$stats['lastRun']->diffForHumans().'. The server job that runs every minute may be switched off.' }}
                        @else Not run yet. Press Run Manual Check, and make sure the server runs the Laravel scheduler every minute.@endif
                    </dd>
                </div>
                <div><dt class="font-semibold text-slate-900">Pending Requests Monitored</dt><dd class="text-slate-600">{{ $stats['pending'] }} Active requests tracked</dd></div>
                <div><dt class="font-semibold text-slate-900">Overdue &amp; Escalated Today</dt><dd class="text-slate-600">{{ $stats['escalatedToday'] }} {{ \Illuminate\Support\Str::plural('request', $stats['escalatedToday']) }} auto-escalated to fallback</dd></div>
            </dl>
            <div class="space-y-4">
                @foreach ([
                    'skip_weekends' => ['Skip Weekends & Public Holidays in SLA calculations', 'SLA timers pause during non-working days.'],
                    'warn_enabled' => ['Send In-App Alert Before Escalation', 'Alert the approver '.$settings['warn_before_hours'].' hours prior to fallback routing.'],
                    'log_to_audit' => ['Log Escalation Events to Audit Trail', 'Each escalation is written to the audit log.'],
                    'auto_reject' => ['Auto-Reject on Escalation Timeout', 'If nobody decides one more SLA period after escalation, the request is rejected and the employee can fix it or ask for a second review.'],
                ] as $key => [$label, $hint])
                    <label class="flex items-start justify-between gap-4 {{ $canEdit ? 'cursor-pointer' : 'cursor-not-allowed opacity-70' }}">
                        <span class="text-sm font-medium text-slate-900">{{ $label }}<span class="block text-xs font-normal text-slate-500">{{ $hint }}</span></span>
                        <input type="checkbox" class="peer sr-only" role="switch" @checked($settings[$key]) @disabled(! $canEdit) wire:change="setting('{{ $key }}', $event.target.checked)">
                        <span aria-hidden="true" class="{{ $switch }}"></span>
                    </label>
                @endforeach
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="label" for="sla-warn">Alert hours before escalating</label>
                        <input id="sla-warn" type="number" min="0" max="72" value="{{ $settings['warn_before_hours'] }}" class="input w-28" @disabled(! $canEdit) wire:change="saveWarnHours($event.target.value)">
                    </div>
                    <div>
                        <label class="label" for="sla-holidays">Public holidays <span class="font-normal text-slate-500">(YYYY-MM-DD, one per line)</span></label>
                        <textarea id="sla-holidays" rows="3" class="input font-mono text-xs" @disabled(! $canEdit) wire:change="saveHolidays($event.target.value)" placeholder="2026-12-25">{{ implode("\n", $settings['holidays']) }}</textarea>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if ($panel)
        <x-side-panel :title="$editingId ? 'Edit SLA policy' : 'Create SLA policy'" close="close">
            <form id="sla-form" wire:submit="save" class="space-y-5">
                <div>
                    <label class="label" for="sla-wf">Workflow</label>
                    <select id="sla-wf" wire:model="workflow" class="input">@foreach ($workflows as $key => $w)<option value="{{ $key }}">{{ $w['label'] }} ({{ $w['module'] }})</option>@endforeach</select>
                    @error('workflow')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="sla-step">Workflow step <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input id="sla-step" wire:model="step" class="input" required>
                    @error('step')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="sla-limit">SLA limit (hours) <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="sla-limit" type="number" min="1" max="720" wire:model="thresholdHours" class="input" required>
                        @error('thresholdHours')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="sla-rem">Remind after (hours)</label>
                        <input id="sla-rem" type="number" min="1" wire:model="reminderHours" class="input">
                        @error('reminderHours')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="label" for="sla-to">Escalation target</label>
                    <select id="sla-to" wire:model="escalateTo" class="input" aria-describedby="sla-to-hint">@foreach ($targets as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                    <p id="sla-to-hint" class="mt-1 text-xs text-slate-500">If that person is missing or away, it goes to the next person who is available.</p>
                </div>
                <label class="flex cursor-pointer items-center justify-between gap-4 text-sm text-slate-700">Active
                    <input type="checkbox" wire:model="isActive" class="peer sr-only" role="switch">
                    <span aria-hidden="true" class="{{ str_replace('mt-0.5 ', '', $switch) }}"></span>
                </label>
            </form>
            <x-slot:footer>
                <button type="button" wire:click="close" class="btn">Cancel</button>
                <button type="submit" form="sla-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">Save policy</button>
            </x-slot:footer>
        </x-side-panel>
    @endif
</div>
