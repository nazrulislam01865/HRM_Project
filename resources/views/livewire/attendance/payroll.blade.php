<div>
    <x-page-header title="Payroll handoff" subtitle="Days payroll has to know about. Days only: no salary is calculated here." :crumbs="['Attendance', 'Month end', 'Payroll handoff']">
        @can('payroll_handoff.export')<button type="button" wire:click="export" wire:loading.attr="disabled" class="btn-primary" @disabled(! $closed || ! $mayExport)>Export payroll CSV</button>@endcan
        @if ($closed && ! $mayExport && ! $asked) @can('payroll_handoff.update')<button type="button" wire:click="submit" wire:loading.attr="disabled" class="btn">Send for approval</button>@endcan @endif
    </x-page-header>
    @include('livewire.leave.flash')
    <div class="card mb-4 grid gap-3 p-4 sm:flex">@include('livewire.attendance.month-filter')</div>
    @error('process')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @if ($closed && ! $mayExport)<p class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">{{ $asked ? 'The handoff is waiting for approval. The export opens once it is approved.' : 'Send the handoff for approval first. Then it can be exported.' }}</p>@endif
    @unless ($closed)
        <p class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900"><span>This month is still open. Close it first, then export.</span>@can('attendance_closing.view')<a href="{{ route('attendance.closing', ['month' => $start->format('Y-m')]) }}" wire:navigate class="font-medium underline">Monthly closing</a>@endcan</p>
    @endunless
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat p-4"><p class="stat-label">Items</p><p class="stat-value">{{ $rows->count() }}</p></div>
        <div class="stat p-4"><p class="stat-label">Adjustment days</p><p class="stat-value">{{ $rows->sum('days') }}</p></div>
    </div>
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="bg-slate-50"><tr><th class="th">Employee</th><th class="th">Adjustment days</th><th class="th">Type</th><th class="th">Reference</th><th class="th">Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $r)
                    <tr wire:key="p-{{ $r['reference'] }}">
                        <td class="td font-medium text-slate-900">{{ $r['employee']->display_name }} <span class="block text-xs font-normal text-slate-500">{{ $r['employee']->employee_code }}</span></td>
                        <td class="td tabular-nums">{{ $r['days'] }}</td><td class="td">{{ $r['type'] }}</td><td class="td">{{ $r['reference'] }}</td>
                        <td class="td"><span class="badge {{ $exported ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800' }}">{{ $exported ? 'Exported' : ($closed ? 'Ready' : 'Month still open') }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="td text-center text-slate-500">No adjustment days in this month.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-sm text-slate-600">The file always holds the whole month. After reopening and closing again, export it again; the new file replaces the old one.</p>
</div>
