<div class="overflow-x-auto rounded-lg border border-slate-200">
    <table class="table-stack w-full text-sm">
        <thead class="bg-slate-50"><tr><th class="th">Operation</th><th class="th">Granted scope</th><th class="th">Source role</th><th class="th">Result</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($actions as $a)
                <tr><td class="td stack-title"><span>{{ $a['item'] }}</span> · <span>{{ $a['action'] }}</span></td><td class="td" data-label="Granted scope">{{ $a['scope'] ?? '—' }}</td><td class="td" data-label="Source role">{{ $a['role'] ?? '—' }}</td><td class="td" data-label="Result"><span class="badge {{ $a['allowed'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">{{ $a['allowed'] ? 'Allowed' : 'Restricted' }}</span></td></tr>
            @empty
                <tr><td colspan="4" class="td py-6 text-center text-slate-500">Nothing matches.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
