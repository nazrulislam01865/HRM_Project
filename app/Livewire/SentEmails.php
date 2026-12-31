<?php

namespace App\Livewire;

use App\Models\SentEmail;
use Livewire\Component;

class SentEmails extends Component
{
    public ?int $openId = null;

    public function open(int $id): void
    {
        $this->openId = $this->openId === $id ? null : SentEmail::findOrFail($id)->id;
    }

    public function render()
    {
        return view('livewire.sent-emails', [
            'emails' => SentEmail::latest('sent_at')->latest('id')->limit(100)->get(),
            'opened' => $this->openId ? SentEmail::find($this->openId) : null,
            // The text of an invitation holds a temporary password.
            'showsText' => auth()->user()->isSuperAdmin(),
            'mailer' => config('mail.default'),
        ]);
    }
}
