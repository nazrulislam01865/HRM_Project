<div>
    <x-page-header :title="$title" :subtitle="$subtitle" :crumbs="[$section, 'Setup', $title]">
        @can($branch.'.create')<button type="button" wire:click="open" class="btn-primary">+ Add</button>@endcan
    </x-page-header>
    @include('livewire.leave.flash')

    <div class="space-y-4">
        @forelse ($extra['cards'] as $card)
            @php $p = $card['policy']; @endphp
            <article class="card p-0" wire:key="policy-{{ $p->id }}">
                <header class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-lg font-semibold text-slate-900">{{ $p->name }}</h2>
                            <span @class(['badge', 'bg-emerald-100 text-emerald-800' => ! $card['unused'], 'bg-amber-100 text-amber-800' => $card['unused']])>{{ $card['unused'] ? 'Not in use' : 'In use' }}</span>
                        </div>
                        <p class="text-sm text-slate-500">{{ 'Starts on '.$p->effective_from->format('d M Y').'.' }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="test({{ $p->id }})" class="btn">Test rules</button>
                        @can($branch.'.update')<button type="button" wire:click="open({{ $p->id }})" class="btn-primary">Edit</button>@endcan
                        @can($branch.'.delete')<button type="button" wire:click="delete({{ $p->id }})" wire:confirm="Delete this? This cannot be undone." class="btn text-red-700 hover:bg-red-50">Delete</button>@endcan
                    </div>
                </header>

                @if ($card['unused'])
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-100 bg-amber-50 px-5 py-3 text-sm text-amber-900" role="status">
                        <p>@foreach ($card['unused'] as $why)<span class="mr-2">{{ $why }}</span>@endforeach</p>
                        @can('attendance_assignment.view')<a href="{{ route('attendance.assignment') }}" wire:navigate class="font-semibold underline">Open assignment rules</a>@endcan
                    </div>
                @endif

                <dl class="grid grid-cols-2 gap-px bg-slate-100 sm:grid-cols-4">
                    @foreach ($card['facts'] as $label => $value)
                        <div class="bg-white px-5 py-3"><dt class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $label }}</dt><dd class="mt-1 text-xl font-semibold text-slate-900">{{ $value }}</dd></div>
                    @endforeach
                </dl>

                <dl class="divide-y divide-slate-100 border-t border-slate-100 text-sm">
                    @foreach (['Late penalty' => $card['late'], 'Absent day' => $card['absent'], 'Given to' => $card['assigned']] as $label => $value)
                        <div class="grid gap-1 px-5 py-3 sm:grid-cols-[10rem_1fr]"><dt class="text-slate-500">{{ $label }}</dt><dd class="font-medium text-slate-900">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </article>
        @empty
            <div class="card text-center text-slate-500">Nothing here yet.</div>
        @endforelse
    </div>

    @if ($test = $extra['test'])
        <x-modal title="Test rules" :subtitle="$test['name']" close="closeTest" :scroll="true" wire:key="test-modal">
            <div class="space-y-6 px-4 py-5 sm:px-6">
                <p class="text-sm text-slate-500">Change the numbers to see what would happen. Nothing is saved.</p>
                <section>
                    <h3 class="mb-3 text-sm font-semibold text-slate-900">One day</h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div><label class="label" for="try-s">Shift starts</label><input id="try-s" type="time" wire:model.live="tryStart" class="input"></div>
                        <div><label class="label" for="try-i">Check in</label><input id="try-i" type="time" wire:model.live="tryIn" class="input"></div>
                    </div>
                    @if ($test['day'])
                        <div class="mt-3 flex items-start gap-3 rounded-lg border border-slate-200 p-3 text-sm" aria-live="polite">
                            <span class="badge shrink-0 {{ $test['late'] ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">{{ $test['late'] ? 'Late' : 'On time' }}</span>
                            <p class="text-slate-700">{{ $test['day'] }}</p>
                        </div>
                    @endif
                </section>
                <section>
                    <h3 class="mb-3 text-sm font-semibold text-slate-900">One month</h3>
                    <label class="label" for="try-l">Late days in a month</label><input id="try-l" type="number" min="0" max="31" wire:model.live="tryLate" class="input">
                    <div class="mt-3 rounded-lg border p-3 text-sm {{ $test['penalised'] ? 'border-red-200 bg-red-50' : 'border-slate-200' }}" aria-live="polite">
                        <p class="font-semibold text-slate-900">{{ $test['month'] }}</p>
                        <p class="mt-1 text-slate-600">{{ $test['rule'] }}</p>
                    </div>
                </section>
                <p class="text-xs text-slate-500">Nothing is taken automatically. HR approves or rejects each proposal under Violations and adjustments.</p>
            </div>
        </x-modal>
    @endif

    @include('livewire.leave.setup-modal')
</div>
