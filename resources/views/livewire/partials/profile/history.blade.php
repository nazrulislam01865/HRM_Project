{{-- Profile change history. Needs: $requests, $employee. --}}
<livewire:rejected-changes :employee-id="$employee->id" :key="'rejected-'.$employee->id" />
<section class="card overflow-x-auto p-0">
    <h3 class="border-b border-slate-100 px-5 py-4 font-semibold text-slate-900">Profile change history</h3>
    <table class="min-w-full divide-y divide-slate-200">
        <thead class="bg-slate-50"><tr><th class="th">Requested</th><th class="th">Reason</th><th class="th">Changes</th><th class="th">Status</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($requests as $request)
                <tr>
                    <td class="td whitespace-nowrap">{{ $request->created_at->format('j M Y') }}</td>
                    <td class="td">{{ $request->reason }}</td>
                    <td class="td">@foreach ($request->changes as $c)@php $open = \App\Support\Access::seesChange(auth()->user(), $employee, $c['key']); @endphp<p>{{ $c['label'] }}: @if ($open){{ $c['current'] ?: '—' }} → {{ $c['requested'] ?: '—' }}@else<span class="text-slate-400">Hidden</span>@endif <span class="text-xs text-slate-500">({{ $c['decision'] }})</span></p>@endforeach</td>
                    <td class="td"><span class="capitalize">{{ $request->status }}</span>@if ($request->follow_up && ! in_array($request->follow_up, \App\Models\ProfileChangeRequest::UNRESOLVED, true))<span class="block text-xs text-slate-500">{{ ['fixed' => 'Sent again', 'kept' => 'Kept as it was', 'overturned' => 'Approved on second review', 'upheld' => 'Rejection kept on second review'][$request->follow_up] ?? '' }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="4" class="td py-6 text-center text-slate-500">No profile changes requested.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
