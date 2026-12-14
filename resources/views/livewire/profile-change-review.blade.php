<div>
    <x-page-header title="Review Profile Changes" subtitle="Approve or reject each requested change" :crumbs="['Employee Onboarding & Profile', 'Profile correction requests']" />

    @forelse ($requests as $request)
        <section class="card mb-4" wire:key="req-{{ $request->id }}">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <p class="font-semibold">{{ $request->employee->display_name }} · {{ $request->employee->employee_code }}</p>
                <span class="badge bg-slate-100 text-slate-700 capitalize">{{ $request->status }}</span>
            </div>
            <p class="mb-3 text-sm text-slate-600">Employee reason: {{ $request->reason }}</p>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50"><tr><th class="th"></th><th class="th">Section / field</th><th class="th">Current</th><th class="th">Requested</th><th class="th">Decision</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($request->changes as $change)
                            <tr>
                                <td class="td">@if ($change['decision'] === 'pending')<input type="checkbox" wire:model="selected.{{ $request->id }}" value="{{ $change['key'] }}">@endif</td>
                                <td class="td">{{ $change['label'] }}</td>
                                <td class="td">{{ $change['current'] ?: '—' }}</td>
                                <td class="td">{{ $change['requested'] ?: '—' }}</td>
                                <td class="td capitalize">{{ $change['decision'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($request->status === 'pending')
                @error("selected.$request->id") <p class="error">{{ $message }}</p> @enderror
                <div class="mt-3 flex gap-2">
                    <button wire:click="decide({{ $request->id }}, 'approved')" class="btn-primary">Approve selected</button>
                    <button wire:click="decide({{ $request->id }}, 'rejected')" class="btn">Reject selected</button>
                </div>
            @endif
            <a href="{{ route('employees.show', $request->employee) }}" wire:navigate class="mt-3 inline-block text-sm text-[var(--brand)]">See employee profile and history</a>
        </section>
    @empty
        <div class="card text-center text-sm text-slate-500">No profile change requests.</div>
    @endforelse
</div>
