@php
    $levelStyles = [
        'mandatory' => 'peer-checked:bg-red-600 peer-checked:text-white peer-checked:ring-red-600',
        'optional' => 'peer-checked:bg-[var(--brand)] peer-checked:text-white peer-checked:ring-[var(--brand)]',
        'not_needed' => 'peer-checked:bg-slate-600 peer-checked:text-white peer-checked:ring-slate-600',
        'inherit' => 'peer-checked:bg-white peer-checked:text-slate-900 peer-checked:ring-2 peer-checked:ring-slate-400',
    ];
    $badge = ['mandatory' => 'bg-red-50 text-red-700 ring-red-200', 'optional' => 'bg-slate-100 text-slate-600 ring-slate-200', 'not_needed' => 'bg-white text-slate-400 ring-slate-200'];
    $scopeBtn = fn ($active) => 'flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-sm transition '.($active ? 'bg-[var(--brand)] font-semibold text-white' : 'text-slate-700 hover:bg-slate-100');
@endphp
<div>
    <x-page-header title="Document Requirements" subtitle="Decide, for each role, which documents employees must upload, which are optional and which are not needed." :crumbs="['Master Data Setup', 'Document', 'Document requirements']">
        <a href="{{ route('document-setup') }}" wire:navigate class="btn">Document setup</a>
    </x-page-header>

    <div class="grid gap-4 lg:grid-cols-[16rem_minmax(0,1fr)]">
        {{-- Who the rules are for --}}
        <aside class="card h-fit p-3 lg:sticky lg:top-20">
            <button type="button" wire:click="selectScope('all')" class="{{ $scopeBtn($scope === 'all') }}">
                <span>All employees <span class="block text-xs font-normal opacity-80">Default for everyone</span></span>
            </button>

            <p class="mb-1 mt-4 px-3 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Access roles</p>
            @foreach ($roles as $role)
                @php $key = 'role:'.$role->id; @endphp
                <button type="button" wire:click="selectScope('{{ $key }}')" wire:key="{{ $key }}" class="{{ $scopeBtn($scope === $key) }}">
                    <span class="truncate">{{ $role->name }}</span>
                    @if ($overrides[$key] ?? 0)<span class="shrink-0 rounded-full px-1.5 text-[11px] {{ $scope === $key ? 'bg-white/20' : 'bg-amber-100 text-amber-800' }}" title="Rules set for this role">{{ $overrides[$key] }}</span>@endif
                </button>
            @endforeach

            <p class="mb-1 mt-4 px-3 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Job positions</p>
            <input type="search" wire:model.live.debounce.300ms="positionSearch" placeholder="Search positions…" aria-label="Search positions" class="input mb-2 h-8 text-sm">
            <div class="max-h-[22rem] overflow-y-auto">
                @forelse ($positions as $department => $list)
                    <p class="px-3 pb-0.5 pt-2 text-xs text-slate-400">{{ $department }}</p>
                    @foreach ($list as $position)
                        @php $key = 'position:'.$position->id; @endphp
                        <button type="button" wire:click="selectScope('{{ $key }}')" wire:key="{{ $key }}" class="{{ $scopeBtn($scope === $key) }}">
                            <span class="truncate">{{ $position->name }}</span>
                            @if ($overrides[$key] ?? 0)<span class="shrink-0 rounded-full px-1.5 text-[11px] {{ $scope === $key ? 'bg-white/20' : 'bg-amber-100 text-amber-800' }}" title="Rules set for this position">{{ $overrides[$key] }}</span>@endif
                        </button>
                    @endforeach
                @empty
                    <p class="px-3 py-2 text-sm text-slate-500">No positions found.</p>
                @endforelse
            </div>
        </aside>

        {{-- The rules --}}
        <form wire:submit="save" class="card min-w-0 p-0">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h3 class="font-semibold text-slate-900">{{ $scopeName }}</h3>
                    <p class="text-sm text-slate-500">
                        {{ $affected }} {{ \Illuminate\Support\Str::plural('employee', $affected) }}.
                        @if ($scopeType === 'all')
                            These rules apply to everyone unless a role or position below says otherwise.
                        @elseif ($scopeType === 'role')
                            “Use default” follows All employees. A job position rule, where set, wins over this role.
                        @else
                            “Use default” follows the employee's access role, then All employees. Position rules win over everything else.
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-1 text-xs" role="group" aria-label="Set every document at once">
                    <span class="self-center text-slate-500">Set all:</span>
                    @foreach (['mandatory' => 'Mandatory', 'optional' => 'Optional', 'not_needed' => 'Not needed'] + ($scopeType === 'all' ? [] : ['inherit' => 'Use default']) as $level => $label)
                        <button type="button" wire:click="setAll('{{ $level }}')" class="rounded-md border border-slate-200 px-2 py-1 text-slate-600 hover:bg-slate-50">{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            <div class="text-sm">
                <div class="hidden bg-slate-50 px-5 py-2.5 font-medium text-slate-600 xl:grid xl:grid-cols-[minmax(12rem,1fr)_auto] xl:gap-4"><span>Document</span><span>Requirement</span></div>
                <div class="divide-y divide-slate-100">
                        <div class="grid gap-2 px-5 py-3 xl:grid-cols-[minmax(12rem,1fr)_auto] xl:items-center xl:gap-4 bg-slate-50/50">
                            <div><span class="font-medium text-slate-900">NID / Passport</span><p class="text-xs text-slate-500">Required from every employee.</p></div>
                            <div><span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-red-200">Always mandatory</span></div>
                        </div>
                        @forelse ($docs as $doc)
                            <div wire:key="req-{{ $scope }}-{{ $doc->id }}" @class(['grid gap-2 px-5 py-3 xl:grid-cols-[minmax(12rem,1fr)_auto] xl:items-center xl:gap-4', 'opacity-60' => ! $doc->is_active])>
                                <div>
                                    <span class="font-medium text-slate-900">{{ $doc->name }}</span>
                                    @unless ($doc->is_active)<span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-500">Inactive — hidden from employees</span>@endunless
                                    @if ($doc->instructions)<p class="text-xs text-slate-500">{{ $doc->instructions }}</p>@endif
                                </div>
                                <div>
                                    <fieldset>
                                        <legend class="sr-only">Requirement for {{ $doc->name }}</legend>
                                        <div class="inline-flex flex-wrap gap-1.5">
                                            @foreach (\App\Models\DocumentRequirement::LEVELS + ($scopeType === 'all' ? [] : ['inherit' => 'Use default']) as $level => $label)
                                                <label class="cursor-pointer">
                                                    <input type="radio" wire:model="levels.{{ $doc->id }}" value="{{ $level }}" class="peer sr-only">
                                                    <span class="inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-medium text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-[var(--brand)] {{ $levelStyles[$level] }}">
                                                        {{ $label }}
                                                        @if ($level === 'inherit')
                                                            <span class="ml-1.5 rounded-full px-1.5 py-px text-[10px] ring-1 {{ $badge[$inherited[$doc->id]] }}">{{ \App\Models\DocumentRequirement::LEVELS[$inherited[$doc->id]] }}</span>
                                                        @endif
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                </div>
                            </div>
                        @empty
                            <p class="px-5 py-8 text-center text-slate-500">No documents set up yet. <a href="{{ route('document-setup') }}" wire:navigate class="text-[var(--brand)] hover:underline">Add them in Document setup.</a></p>
                        @endforelse
                        <div class="grid gap-2 px-5 py-3 xl:grid-cols-[minmax(12rem,1fr)_auto] xl:items-center xl:gap-4 bg-slate-50/50">
                            <div><span class="font-medium text-slate-900">Additional documents</span><p class="text-xs text-slate-500">Anything else the employee wants to share.</p></div>
                            <div><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 ring-1 ring-slate-200">Always optional</span></div>
                        </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
                <p class="text-xs text-slate-500">Mandatory documents must be uploaded before an employee can submit their profile. Profiles already submitted are not reopened.</p>
                @can('document_requirements.update')<button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">Save requirements</span>
                    <span wire:loading wire:target="save">Saving…</span>
                </button>@endcan
            </div>
        </form>
    </div>
</div>
