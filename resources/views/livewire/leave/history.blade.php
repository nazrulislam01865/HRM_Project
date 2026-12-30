{{-- Balance history, newest first. $history from BalanceHistory, $unlimited = type ids with no quota. --}}
<ul class="card divide-y divide-slate-100 p-0">
    @forelse ($history as $item)
        @php
            $request = $item['request'];
            $change = $item['change'];
            $shown = abs($change) == 0 ? 0 : abs($change);
        @endphp
        <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-4 py-4 sm:px-5" wire:key="h-{{ $item['key'] }}">
            <div class="min-w-0 flex-1 basis-60">
                <p class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-slate-900">{{ $item['title'] }}</span>
                    @if ($request) @include('livewire.leave.badge', ['status' => $request->status]) @endif
                </p>
                <p class="mt-0.5 text-sm text-slate-600">
                    @if ($request)
                        <span>{{ $request->start_date->format('d M Y') }}@unless ($request->start_date->isSameDay($request->end_date)) to {{ $request->end_date->format('d M Y') }}@endunless</span>
                        @if ($request->half_day) · <span>Half day</span> @endif
                    @else
                        <span>{{ $item['type'] }}</span>
                    @endif
                </p>
                <ol class="mt-2 space-y-1 border-l border-slate-200 pl-4">
                    @foreach ($item['steps'] as $step)
                        <li class="relative text-xs text-slate-600">
                            <span @class(['absolute -left-[1.22rem] top-1 h-2 w-2 rounded-full ring-2 ring-white',
                                'bg-slate-400' => $step['tone'] === 'slate', 'bg-emerald-500' => $step['tone'] === 'emerald', 'bg-red-500' => $step['tone'] === 'red',
                                'bg-blue-500' => $step['tone'] === 'blue', 'bg-amber-400' => $step['tone'] === 'amber']) aria-hidden="true"></span>
                            <span class="font-medium text-slate-800">{{ $step['label'] }}</span>
                            @if ($step['at']) · <span>{{ $step['at']->format('d M Y, H:i') }}</span> @endif
                            @if ($step['by']) · <span data-no-translate>{{ $step['by'] }}</span> @endif
                        </li>
                    @endforeach
                </ol>
                @if ($item['note'])<p class="mt-2 rounded-md bg-slate-50 px-3 py-1.5 text-xs text-slate-700" data-no-translate>{{ $item['note'] }}</p>@endif
            </div>
            <div class="flex w-full items-baseline justify-between gap-3 border-t border-slate-100 pt-2 sm:block sm:w-auto sm:border-0 sm:pt-0 sm:text-right">
                @if ($shown == 0)
                    <p class="text-base font-bold text-slate-500">No days used</p>
                @else
                    <p @class(['text-lg font-bold tabular-nums', 'text-amber-700' => $item['held'], 'text-emerald-700' => ! $item['held'] && $change > 0, 'text-slate-900' => ! $item['held'] && $change < 0])>
                        <span data-no-translate>{{ $change > 0 ? '+' : '−' }}{{ $shown }}</span> <span>{{ $shown == 1 ? 'day' : 'days' }}</span></p>
                    @if ($item['held'])<p class="text-xs text-amber-700">On hold</p>@endif
                @endif
                @unless (in_array($item['type_id'], $unlimited))<p class="mt-0.5 text-xs text-slate-500"><span>Balance after</span> <span class="font-semibold" data-no-translate>{{ $item['after'] }}</span></p>@endunless
            </div>
        </li>
    @empty
        <li class="px-5 py-8 text-center text-sm text-slate-500">Nothing has happened on this balance yet.</li>
    @endforelse
</ul>
