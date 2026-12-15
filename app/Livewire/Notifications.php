<?php

namespace App\Livewire;

use App\Support\NotificationSync;
use Livewire\Component;
use Livewire\WithPagination;

class Notifications extends Component
{
    use WithPagination;

    public string $show = 'all';

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function markAsRead(string $id): void
    {
        auth()->user()->notifications()->whereKey($id)->first()?->markAsRead();
    }

    public function markAllAsRead(): void
    {
        // Only the informational ones: an action-needed notification is marked read by
        // NotificationSync, once the thing it points to is actually resolved.
        auth()->user()->unreadNotifications()->get()
            ->filter(fn ($n) => ($n->data['subject_type'] ?? null) === null)
            ->each->markAsRead();
    }

    public function render()
    {
        $user = auth()->user();
        NotificationSync::reconcile($user);
        $query = $this->show === 'unread' ? $user->unreadNotifications() : $user->notifications();

        return view('livewire.notifications', [
            'notifications' => $query->paginate(10),
            // Only plain updates can be marked read in bulk; items to act on clear themselves.
            'hasInformational' => $user->unreadNotifications()->get()->contains(fn ($n) => ($n->data['subject_type'] ?? null) === null),
        ]);
    }
}
