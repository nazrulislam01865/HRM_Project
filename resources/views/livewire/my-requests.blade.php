<div>
    <x-page-header title="My requests" subtitle="What you asked for and who has it now" :crumbs="['Workspace', 'My requests']" />
    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif

    @if (! $me)
        <p class="card text-sm text-slate-600">Your login has no employee record, so there are no requests to show.</p>
    @endif
    <div class="space-y-3">
        @foreach ($requests as $r)
            @php $last = $r['last']; $card = $cards[$r['workflow']][$r['subject']] ?? []; @endphp
            <article class="card p-4" wire:key="mr-{{ $r['workflow'] }}-{{ $r['subject'] }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="font-semibold text-slate-900">{{ config("approvals.workflows.{$r['workflow']}.label") }}</h2>
                        <p class="text-sm text-slate-600">{{ collect([$card['Request'] ?? null, $card['Dates'] ?? null])->filter()->implode(' · ') }}</p>
                    </div>
                    <span @class(['badge', 'bg-amber-100 text-amber-800' => $last->status === 'pending', 'bg-green-100 text-green-800' => $last->status === 'approved', 'bg-red-100 text-red-800' => $last->status === 'rejected', 'bg-slate-100 text-slate-700' => $last->status === 'withdrawn'])>{{ ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'][$last->status] ?? $last->status }}</span>
                </div>
                <ol class="mt-3 space-y-2 border-l-2 border-slate-200 pl-4 text-sm">
                    <li><span class="font-medium text-slate-900">Sent</span> <span class="text-slate-500">{{ $r['rows']->first()->created_at->format('d M Y H:i') }}</span></li>
                    @foreach ($r['rows'] as $row)
                        <li>
                            @if ($row->status === 'pending')
                                <span class="font-medium text-amber-800">With {{ $routing->label($row) }}</span> <span class="text-slate-500">since {{ $row->created_at->format('d M Y') }}</span>
                            @elseif ($row->status === 'withdrawn')
                                <span class="font-medium text-slate-700">Withdrawn by you</span> <span class="text-slate-500">{{ $row->decided_at?->format('d M Y H:i') }}</span>
                            @else
                                <span @class(['font-medium', 'text-green-800' => $row->status === 'approved', 'text-red-800' => $row->status === 'rejected'])>{{ $row->status === 'approved' ? 'Approved' : 'Rejected' }}{{ $row->decider ? ' by '.$row->decider->name : ' automatically' }}</span> <span class="text-slate-500">{{ $row->decided_at?->format('d M Y H:i') }}</span>
                                @if ($row->note)<p class="text-slate-600">“{{ $row->note }}”</p>@endif
                            @endif
                            @if ($row->info_question)
                                <div class="mt-2 rounded-md border border-slate-200 bg-slate-50 p-3">
                                    <p class="text-slate-800"><span class="font-medium">Question:</span> {{ $row->info_question }}</p>
                                    @if ($row->info_reply)
                                        <p class="mt-1 text-slate-600"><span class="font-medium">Your answer:</span> {{ $row->info_reply }}</p>
                                    @elseif ($row->waitsForInfo())
                                        <label class="label mt-2" for="reply-{{ $row->id }}">Your answer</label>
                                        <textarea id="reply-{{ $row->id }}" rows="2" wire:model="reply.{{ $row->id }}" class="input"></textarea>
                                        @error("reply.{$row->id}")<p class="error">{{ $message }}</p>@enderror
                                        <button type="button" wire:click="answer({{ $row->id }})" wire:loading.attr="disabled" class="btn-primary mt-2">Send answer</button>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                    @foreach ($r['next'] as $step)
                        <li class="text-slate-500">Then {{ $step['who'] }}</li>
                    @endforeach
                </ol>
            </article>
        @endforeach
        @if ($me && $requests->isEmpty())
            <div class="card py-10 text-center text-sm text-slate-500">You have not sent any requests yet.</div>
        @endif
    </div>
</div>
