{{-- What happened to a request, level by level. $rows (ApprovalAssignment of one request, oldest first), $routing. --}}
<ol class="space-y-2 border-l-2 border-slate-200 pl-4 text-sm">
    <li><span class="font-medium text-slate-900">Submitted</span> <span class="text-slate-500">{{ $rows->first()->requester?->name }} · {{ $rows->first()->created_at->format('d M Y, H:i') }}</span></li>
    @foreach ($rows as $row)
        @foreach ($row->history ?? [] as $h)<li class="text-slate-600"><span class="font-medium">{{ $h['event'] ?? 'Approval reassigned' }}</span> <span class="text-slate-500">{{ $h['from'] ?? '' }} · {{ $h['by'] ?? 'System' }} · {{ \Carbon\Carbon::parse($h['at'])->format('d M Y, H:i') }}</span>@if ($h['reason'] ?? null)<p>“{{ $h['reason'] }}”</p>@endif</li>@endforeach
        @if ($row->info_question)<li class="rounded-md bg-slate-50 p-2"><p><span class="font-medium">Question:</span> {{ $row->info_question }}</p>@if ($row->info_reply)<p><span class="font-medium">Answer:</span> {{ $row->info_reply }}</p>@endif</li>@endif
        <li>
            @if ($row->status === 'pending')<span class="font-medium text-amber-800">Level {{ $row->step }}: {{ $row->isBlocked() ? 'on hold, no eligible approver' : 'with '.$routing->label($row) }}</span> <span class="text-slate-500">since {{ $row->created_at->format('d M Y, H:i') }}</span>
            @elseif ($row->resolved_as === 'automatic')<span class="font-medium text-emerald-800">Applied without approval</span>
            @else<span @class(['font-medium', 'text-emerald-800' => $row->status === 'approved', 'text-red-800' => $row->status === 'rejected', 'text-slate-700' => $row->status === 'withdrawn'])>{{ $row->status === 'withdrawn' ? 'Withdrawn' : 'Level '.$row->step.': '.$row->status }}{{ $row->decider ? ' by '.$row->decider->name : '' }}</span> <span class="text-slate-500">{{ $row->decided_at?->format('d M Y, H:i') }}</span>@if ($row->note)<p class="text-slate-600">“{{ $row->note }}”</p>@endif @endif
        </li>
    @endforeach
    @if (($last = $rows->last())->status === 'pending')
        @foreach (array_slice($last->route ?? [], $last->step) as $s)<li class="text-slate-500">Then level {{ $last->step + $loop->iteration }}: {{ $routing->stepLabel(\App\Models\ApprovalRule::step($s)) }}</li>@endforeach
    @endif
</ol>
