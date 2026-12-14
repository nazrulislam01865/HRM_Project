<?php

namespace App\Providers;

use App\Models\SentEmail;
use App\Models\User;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Keep a copy of every outgoing email for the "Sent emails" screen.
        Event::listen(MessageSent::class, function (MessageSent $event) {
            $message = $event->message;
            $to = collect($message->getTo())->map(fn ($a) => $a->getAddress())->implode(', ');
            $companyId = auth()->user()?->company_id ?? User::where('email', $message->getTo()[0]?->getAddress())->value('company_id');

            SentEmail::create([
                'company_id' => $companyId, 'to_address' => $to, 'subject' => (string) $message->getSubject(),
                'html' => $message->getHtmlBody(),
                'attachments' => collect($message->getAttachments())->map(fn ($p) => $p->getFilename())->values()->all(),
                'mailer' => config('mail.default'),
            ]);
        });

        foreach (array_keys(config('permissions')) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
    }
}
