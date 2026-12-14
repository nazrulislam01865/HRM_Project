<?php

namespace App\Livewire;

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
        auth()->user()->unreadNotifications->markAsRead();
    }

    public function render()
    {
        $user = auth()->user();
        $query = $this->show === 'unread' ? $user->unreadNotifications() : $user->notifications();

        return view('livewire.notifications', ['notifications' => $query->paginate(10)]);
    }
}
