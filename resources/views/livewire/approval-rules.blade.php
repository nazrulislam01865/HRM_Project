<div>
    <x-page-header title="Approval workflows" subtitle="Who approves each kind of request, step by step. The approver is found from the employee's own record." :crumbs="['Settings', 'Workflows', 'Approval workflows']" />
    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif

    <div class="mb-5 grid gap-3 md:grid-cols-3">
        @foreach ($workflows as $key => $def)
            <button type="button" wire:click="choose('{{ $key }}')" aria-pressed="{{ $workflow === $key ? 'true' : 'false' }}" @class(['card p-4 text-left transition hover:border-slate-400', 'ring-2 ring-[var(--brand)]' => $workflow === $key])>
                <span class="flex items-center justify-between gap-2"><span class="font-semibold text-slate-900">{{ $def['label'] }}</span>
                    @if ($live[$key]->draft)<span class="badge bg-amber-100 text-amber-800">Draft</span>@endif</span>
                <span class="mt-1 block text-sm text-slate-600">
                    @if (! $live[$key]->required && ! ($def['always'] ?? false)) No approval needed
                    @else {{ collect($live[$key]->definition()['steps'])->map(fn ($s) => $types[$s['type']] ?? $s['type'])->implode(' → ') }} @endif
                </span>
            </button>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <section class="card p-5" aria-labelledby="ar-steps">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="ar-steps" class="font-semibold text-slate-900">{{ $workflows[$workflow]['label'] }}: normal steps</h2>
                    <span class="text-xs text-slate-500">{{ $isDraft ? 'Editing a draft · ' : '' }}{{ $rule->exists ? 'Live: version '.$rule->version : 'Built-in steps, not changed yet' }}</span>
                </div>
                @include('livewire.partials.approval-steps', ['path' => 'form.steps', 'steps' => $form['steps'], 'case' => null])
            </section>

            <section class="card p-5" aria-labelledby="ar-cases">
                <h2 id="ar-cases" class="font-semibold text-slate-900">Special cases</h2>
                <p class="mb-3 text-sm text-slate-500">Requests that match a case use its steps instead. The first match counts.</p>
                <div class="space-y-4">
                    @forelse ($form['cases'] as $c => $row)
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-4" wire:key="case-{{ $c }}-{{ count($form['cases']) }}">
                            <div class="mb-3 grid gap-3 sm:grid-cols-3">
                                <div><label class="label" for="case{{ $c }}n">Name</label><input id="case{{ $c }}n" type="text" wire:model="form.cases.{{ $c }}.name" class="input" placeholder="Long leave" @disabled(! $canEdit)>@error("form.cases.$c.name")<p class="error">{{ $message }}</p>@enderror</div>
                                <div><label class="label" for="case{{ $c }}f">When</label>
                                    <select id="case{{ $c }}f" wire:model.live="form.cases.{{ $c }}.field" class="input" @disabled(! $canEdit)>@foreach ($workflows[$workflow]['case_fields'] as $field)<option value="{{ $field }}">{{ config('approvals.case_fields')[$field] }}</option>@endforeach</select></div>
                                <div>
                                    @if ($row['field'] !== 'cancellation')
                                        <label class="label" for="case{{ $c }}v">Value</label>
                                        @if ($row['field'] === 'days')
                                            <input id="case{{ $c }}v" type="number" min="0" step="0.5" wire:model.live.debounce.500ms="form.cases.{{ $c }}.value" class="input" @disabled(! $canEdit)>
                                        @else
                                            @php $options = match ($row['field']) { 'leave_type' => $leaveTypes->pluck('name', 'id'), 'department' => $departments->pluck('name', 'id'), default => $employmentTypes->mapWithKeys(fn ($t) => [$t => $t]) }; @endphp
                                            <select id="case{{ $c }}v" wire:model.live="form.cases.{{ $c }}.value" class="input" @disabled(! $canEdit)><option value="">Choose…</option>@foreach ($options as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach</select>
                                        @endif
                                    @endif
                                    @error("form.cases.$c.value")<p class="error">{{ $message }}</p>@enderror
                                </div>
                            </div>
                            @include('livewire.partials.approval-steps', ['path' => "form.cases.$c.steps", 'steps' => $row['steps'], 'case' => $c])
                            @if ($canEdit)<button type="button" wire:click="removeCase({{ $c }})" class="btn mt-3 text-red-700">Remove this case</button>@endif
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No special cases. Every request uses the normal steps.</p>
                    @endforelse
                </div>
                @if ($canEdit && count($form['cases']) < 10)<button type="button" wire:click="addCase" class="btn mt-3">+ Add special case</button>@endif
            </section>

            <section class="card space-y-3 p-5" aria-labelledby="ar-options">
                <h2 id="ar-options" class="font-semibold text-slate-900">Options</h2>
                @unless ($workflows[$workflow]['always'] ?? false)
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model.live="form.required" class="mt-1" @disabled(! $canEdit)><span>Approval is needed. Switched off, every request is approved at once without anyone looking at it.</span></label>
                @endunless
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="form.skip_duplicate" class="mt-1" @disabled(! $canEdit)><span>Do not ask someone again when they already approved an earlier step.</span></label>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="form.reassign_pending" class="mt-1" @disabled(! $canEdit)><span>When the employee's Reporting Manager changes, send their waiting requests to the new manager.</span></label>
                @if ($canEdit)
                    <div class="border-t border-slate-200 pt-4">
                        <label class="label" for="ar-note">What changed (optional, kept in the history)</label>
                        <input id="ar-note" type="text" wire:model="note" maxlength="255" class="input">
                        @if ($errors->any())<p class="error mt-2" role="alert">Some fields need attention. Check the messages above.</p>@endif
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button type="button" wire:click="publish" wire:loading.attr="disabled" class="btn-primary">Publish</button>
                            <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="btn">Save draft</button>
                            @if ($isDraft)<button type="button" wire:click="discardDraft" wire:confirm="Discard this draft? The published steps stay as they are." class="btn">Discard draft</button>@endif
                        </div>
                    </div>
                @endif
            </section>
        </div>

        <aside class="space-y-5">
            <section class="card p-5 text-sm" aria-labelledby="ar-try">
                <h2 id="ar-try" class="font-semibold text-slate-900">Try it</h2>
                <p class="mb-3 text-slate-500">See who would get a request with the steps shown here. Nothing is sent.</p>
                <label class="label" for="try-e">Employee</label>
                <select id="try-e" wire:model.live="tryEmployee" class="input"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select>
                @if (in_array('days', $workflows[$workflow]['case_fields'], true))
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <div><label class="label" for="try-d">Days</label><input id="try-d" type="number" min="0.5" step="0.5" wire:model.live.debounce.400ms="try.days" class="input"></div>
                        <div><label class="label" for="try-t">Leave type</label><select id="try-t" wire:model.live="try.leave_type" class="input"><option value="">Any</option>@foreach ($leaveTypes as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
                    </div>
                @endif
                @if (in_array('cancellation', $workflows[$workflow]['case_fields'], true))
                    <label class="mt-3 flex items-center gap-2"><input type="checkbox" x-on:change="$wire.set('try.cancellation', $event.target.checked ? 'yes' : 'no')" @checked($try['cancellation'] === 'yes')> Cancels approved leave</label>
                @endif
                @if ($trial)
                    <div class="mt-4 border-t border-slate-200 pt-3" aria-live="polite">
                        @if ($trial['super'])<p class="mb-2 text-slate-600">Requests of HR approvers and Department Heads always go to a Super Admin.</p>@endif
                        @if ($trial['case'])<p class="mb-2 text-slate-600">Special case: {{ $trial['case'] }}</p>@endif
                        <ol class="space-y-2">
                            @forelse ($trial['steps'] as $i => $s)
                                <li class="flex gap-2"><span class="font-semibold text-slate-500">{{ $i + 1 }}.</span><span><span @class(['font-medium', 'text-slate-900' => $s['found'], 'text-red-700' => ! $s['found']])>{{ $s['who'] }}</span> <span class="text-slate-500">· {{ $s['type'] }}{{ $s['fallback'] ? ' (backup)' : '' }}</span></span></li>
                            @empty
                                <li class="text-slate-600">Approved at once, nobody is asked.</li>
                            @endforelse
                        </ol>
                    </div>
                @endif
            </section>

            <section class="card p-5 text-sm" aria-labelledby="ar-history">
                <h2 id="ar-history" class="mb-2 font-semibold text-slate-900">Version history</h2>
                @forelse ($versions as $v)
                    <div class="border-t border-slate-100 py-2 first:border-0" wire:key="v{{ $v->id }}">
                        <p class="flex items-center justify-between gap-2"><span class="font-medium text-slate-900">Version {{ $v->version }}{{ $v->version === $rule->version ? ' · live' : '' }}</span>
                            @if ($canEdit && $v->version !== $rule->version)<button type="button" wire:click="restore({{ $v->version }})" class="text-[var(--brand)] hover:underline">Use again</button>@endif</p>
                        <p class="text-slate-600">{{ collect($v->definition['steps'])->map(fn ($s) => $types[$s['type']] ?? $s['type'])->implode(' → ') }}</p>
                        <p class="text-xs text-slate-500">{{ $v->publisher?->name ?? 'System' }}, {{ $v->created_at->format('d M Y H:i') }}@if ($v->note) · {{ $v->note }}@endif</p>
                    </div>
                @empty
                    <p class="text-slate-500">Nothing published yet. The built-in steps are used.</p>
                @endforelse
            </section>

            <section class="card p-5 text-sm text-slate-700">
                <h2 class="mb-2 font-semibold text-slate-900">Always true</h2>
                <ul class="list-disc space-y-1.5 pl-5">
                    <li>Nobody approves their own request, or one they made for someone else.</li>
                    <li>A rejection at any step ends the request.</li>
                    <li>Requests of HR approvers and Department Heads go to a Super Admin.</li>
                    @foreach ($fixed as $def)<li>{{ $def['label'] }}: decided by a Super Admin.</li>@endforeach
                </ul>
            </section>
        </aside>
    </div>
</div>
