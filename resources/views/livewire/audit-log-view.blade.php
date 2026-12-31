<div>
    <x-page-header title="Audit & History" subtitle="A read-only record of who did what, and when. Entries can't be edited or removed." :crumbs="['Reporting & Admin', 'Audit log']" />

    <section class="card mb-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2"><label class="label">Search actor or record</label><input wire:model.live.debounce.300ms="search" class="input"></div>
            <div><label class="label">Event</label><select wire:model.live="event" class="input"><option value="">All events</option>@foreach ($events as $e)<option>{{ $e }}</option>@endforeach</select></div>
            <div><label class="label">From</label><input type="date" wire:model.live="from" class="input"></div>
            <div><label class="label">To</label><input type="date" wire:model.live="to" class="input"></div>
        </div>
        <div class="mt-3 flex gap-2">@can('audit.export')<button wire:click="export" class="btn">Export CSV</button>@endcan<button onclick="window.print()" class="btn">Print</button></div>
    </section>

    <section class="card overflow-x-auto p-0">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50"><tr><th class="th">When</th><th class="th">Event</th><th class="th">Actor</th><th class="th">Record</th><th class="th">Change</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($logs as $log)
                    <tr wire:key="log-{{ $log->id }}">
                        <td class="td whitespace-nowrap text-slate-600">{{ $log->created_at->format('d M Y, H:i') }}</td>
                        <td class="td font-medium">{{ $log->event }}</td>
                        <td class="td">{{ $log->actor_name ?? 'System' }}</td>
                        <td class="td">{{ trim($log->record_type.' '.$log->record_label) ?: '—' }}</td>
                        <td class="td text-slate-600">{{ \App\Livewire\AuditLogView::summarize($log->changes) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="td py-6 text-center text-slate-500">No matching entries.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="px-4 py-2 text-xs text-slate-500">Showing the latest {{ count($logs) }} entries. Narrow the filters or export for more.</p>
    </section>
</div>
