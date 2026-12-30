<div>
    @if (session('status') && $items->isEmpty())<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    @foreach ($items as $request)
        @php $reviewers = $request->follow_up === 'open' ? $request->secondReviewers() : collect(); @endphp
        <section class="card mb-4 border-l-4 {{ $request->follow_up === 'appealed' ? 'border-l-violet-400' : 'border-l-rose-400' }}" wire:key="rej-{{ $request->id }}" aria-labelledby="rej-h-{{ $request->id }}">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 id="rej-h-{{ $request->id }}" class="font-semibold text-slate-900">
                        {{ $request->follow_up === 'appealed' ? 'Second review in progress' : 'Rejected: action needed' }}
                    </h3>
                    <p class="text-xs text-slate-500">Rejected by {{ $request->decider?->name ?? 'HR' }} on {{ $request->decided_at?->format('d M Y') }}@if ($request->follow_up === 'appealed')  · second review asked {{ $request->appealed_at?->diffForHumans() }}@endif</p>
                </div>
                <span @class(['badge', 'bg-rose-100 text-rose-800' => $request->follow_up === 'open', 'bg-violet-100 text-violet-800' => $request->follow_up === 'appealed'])>{{ $request->follow_up === 'open' ? 'Waiting on '.($isMe ? 'you' : $employee->display_name) : 'Waiting on second reviewer' }}</span>
            </div>
            <ul class="mt-3 space-y-2">
                @foreach ($request->rejectedChanges() as $c)
                    <li class="rounded-lg bg-slate-50 p-3 text-sm">
                        <p class="font-medium text-slate-900">{{ $c['label'] }}</p>
                        <p class="text-slate-600">Asked for: {{ \App\Support\Access::seesChange(auth()->user(), $employee, $c['key']) ? ($c['requested'] ?: '—') : 'Hidden' }}</p>
                        @if (! empty($c['comment']))<p class="mt-1 text-rose-800"><span class="font-medium">Reason:</span> {{ $c['comment'] }}</p>@endif
                        @if ($isMe && $request->follow_up === 'open')
                            <a href="{{ route('employees.edit', ['employee' => $employee, 'tab' => \App\Livewire\RejectedChanges::tabFor($c['key'])]) }}" wire:navigate class="mt-2 inline-block text-sm font-medium text-[var(--brand)] hover:underline">Fix and send again</a>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($request->appeal_reply)
                <p class="mt-3 rounded-lg border border-slate-200 p-3 text-sm text-slate-700"><span class="font-medium">Second review kept the rejection:</span> {{ $request->appeal_reply }}</p>
            @endif
            @if ($request->appeal_note && $request->follow_up === 'appealed')
                <p class="mt-3 text-sm text-slate-600"><span class="font-medium">Note sent:</span> {{ $request->appeal_note }}</p>
            @endif

            @if ($isMe && $request->follow_up === 'open')
                @if ($appealing === $request->id)
                    <form wire:submit="appeal" class="mt-3 space-y-2">
                        <label class="label" for="appeal-{{ $request->id }}">Note for {{ $reviewers->pluck('name')->implode(', ') }}</label>
                        <textarea id="appeal-{{ $request->id }}" wire:model="note" rows="3" class="input" placeholder="Explain why this information is correct, e.g. what document proves it." required></textarea>
                        @error('note')<p class="error">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="appeal">Send for second review</button>
                            <button type="button" wire:click="cancelAppeal" class="btn">Cancel</button>
                        </div>
                    </form>
                @else
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($reviewers->isNotEmpty())
                            <button type="button" wire:click="startAppeal({{ $request->id }})" class="btn">Ask for a second review</button>
                        @endif
                        @if ($request->canKeep())
                            <button type="button" wire:click="keep({{ $request->id }})" wire:confirm="Keep your profile as it was and close this?" class="btn">Keep it as it was</button>
                        @endif
                    </div>
                    <p class="mt-2 text-xs text-slate-500">{{ $request->canKeep() ? 'Your profile counts as complete again once you fix this, keep it as it was, or a second review decides.' : 'Your profile counts as complete again once you fix this or a second review decides.' }}</p>
                @endif
            @endif
        </section>
    @endforeach
</div>
