<div>
    <x-page-header title="My approvals" subtitle="Requests assigned to you, or to someone you are covering for" :crumbs="['Workspace', 'My approvals']" />
    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    <div class="card overflow-x-auto p-0">
        <table class="table-stack min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50">
                <tr><th class="th">Request type</th><th class="th">Employee</th><th class="th">Assigned as</th><th class="th">Waiting since</th><th class="th">Decision</th></tr>
            </thead>
            <tbody>
                @forelse ($approvals as $a)
                    <tr wire:key="a{{ $a->id }}">
                        <td class="td">{{ config("approvals.workflows.{$a->workflow}.label", $a->workflow) }}</td>
                        <td class="td">{{ $a->employee?->display_name }}</td>
                        <td class="td text-sm text-slate-600">{{ config('approvals.approver_types')[$a->resolved_as] ?? 'Fallback approver' }}@if ($a->approver_id && $a->approver_id !== auth()->id()) <span class="text-xs">(covering for {{ $a->approver?->name }})</span>@endif</td>
                        <td class="td text-sm">{{ $a->created_at->diffForHumans() }}</td>
                        <td class="td">
                            <div class="flex flex-wrap items-start gap-2">
                                <button type="button" wire:click="approve({{ $a->id }})" wire:confirm="Approve all changes in this request?" class="btn-primary">Approve</button>
                                <div>
                                    <input type="text" wire:model="comment.{{ $a->id }}" placeholder="Reason, if rejecting" class="input w-48" aria-label="Rejection reason">
                                    @error("comment.{$a->id}")<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                                <button type="button" wire:click="reject({{ $a->id }})" class="btn">Reject</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="td py-8 text-center text-slate-500">Nothing is waiting for your approval.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
