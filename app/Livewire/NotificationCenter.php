<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class NotificationCenter extends Component
{
    use WithPagination;

    public bool $unreadOnly = false;

    public string $feedback = '';

    public function updatedUnreadOnly(): void
    {
        $this->resetPage();
    }

    public function markRead(string $id): void
    {
        $notification = auth()->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $this->feedback = 'Notifikasi ditandai sudah dibaca.';
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications->markAsRead();

        $this->feedback = 'Semua notifikasi ditandai sudah dibaca.';
    }

    public function render(): View
    {
        $user = auth()->user();
        $query = $user->notifications();

        if ($this->unreadOnly) {
            $query->whereNull('read_at');
        }

        $notifications = $query->orderByDesc('created_at')->paginate(10);

        return view('livewire.notification-center', [
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
        ])->layout('layouts.app', ['title' => 'Notifikasi - Sistem Manajemen SOP']);
    }
}
