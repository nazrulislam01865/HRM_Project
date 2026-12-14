<div>
    <x-page-header title="My approvals" subtitle="Requests waiting for your decision" :crumbs="['Workspace', 'My approvals']" />
    <div class="card overflow-x-auto p-0">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50">
                <tr><th class="th">Reference</th><th class="th">Request type</th><th class="th">Employee</th><th class="th">Status</th><th class="th">Actions</th></tr>
            </thead>
            <tbody>
                @forelse ($approvals as $approval)
                    <tr><td class="td">{{ $approval->reference }}</td></tr>
                @empty
                    <tr><td colspan="5" class="td py-8 text-center text-slate-500">Nothing is waiting for your approval. Leave, WFH and profile change requests will appear here once those modules are built.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
