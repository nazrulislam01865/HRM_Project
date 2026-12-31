<div class="overflow-x-auto rounded-lg border border-slate-200">
    <table class="table-stack w-full text-sm">
        <thead class="bg-slate-50"><tr><th class="th">Information</th><th class="th">View</th><th class="th">Edit</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($rows as $r)
                <tr><td class="td stack-title"><span class="font-medium text-slate-900">{{ $r['label'] }}</span><span class="block text-xs font-normal text-slate-500">{{ $r['example'] }}</span></td>
                    @foreach (['view' => 'View', 'edit' => 'Edit'] as $k => $l)<td class="td" data-label="{{ $l }}"><span class="badge {{ $r[$k] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">{{ $r[$k] ? 'Allowed' : 'Restricted' }}</span></td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
</div>
