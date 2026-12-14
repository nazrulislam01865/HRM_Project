<div>
    <x-page-header title="Notifications" :crumbs="['Workspace', 'Notifications']">
        <button wire:click="markAllAsRead" class="btn">Mark all as read</button>
    </x-page-header>

    <div class="mb-4 flex items-center gap-2 text-sm">
        <label for="show">Show</label>
        <select id="show" wire:model.live="show" class="input w-48">
            <option value="all">All notifications</option>
            <option value="unread">Unread only</option>
        </select>
    </div>

    <div class="card overflow-x-auto p-0">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50"><tr><th class="th">Notification</th><th class="th">Date</th><th class="th">Status</th><th class="th">Action</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($notifications as $notification)
                    <tr wire:key="n-{{ $notification->id }}">
                        <td class="td"><p class="font-medium">{{ $notification->data['title'] ?? '' }}</p><p class="text-xs text-slate-500">{{ $notification->data['body'] ?? '' }}</p></td>
                        <td class="td whitespace-nowrap">{{ $notification->created_at->format('j M Y') }}</td>
                        <td class="td"><span @class(['badge', 'bg-blue-100 text-blue-700' => ! $notification->read_at, 'bg-slate-100 text-slate-600' => $notification->read_at])>{{ $notification->read_at ? 'Read' : 'Unread' }}</span></td>
                        <td class="td">@unless ($notification->read_at)<button wire:click="markAsRead('{{ $notification->id }}')" class="btn">Mark as read</button>@endunless</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="td py-8 text-center text-slate-500">No notifications.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-3">{{ $notifications->links() }}</div>
    </div>
</div>
