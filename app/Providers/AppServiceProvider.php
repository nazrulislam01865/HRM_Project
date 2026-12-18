<?php

namespace App\Providers;

use App\Models\SentEmail;
use App\Models\User;
use App\Support\Access;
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

        foreach (Access::keys() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
        // Role requests and role changes are decided by a Super Admin only.
        Gate::define('access.approve', fn (User $user) => $user->isSuperAdmin());

        // Livewire actions marked #[RequiresPermission(...)] are refused unless the user holds one of the keys,
        // so a role that may only view a page cannot post its buttons' actions either.
        \Livewire\on('call', function ($component, $method) {
            if (! method_exists($component, $method)) {
                return;
            }
            foreach ((new \ReflectionMethod($component, $method))->getAttributes(\App\Support\RequiresPermission::class) as $attribute) {
                $keys = $attribute->newInstance()->keys;
                abort_unless(collect($keys)->contains(fn ($k) => auth()->user()?->can($k)), 403);
            }
        });
    }
}
