<?php

namespace App\Services\Leave;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

class Notify
{
    public static function employee(Employee $employee, string $title, string $body, string $url): void
    {
        if ($employee->user_id) {
            self::user($employee->user_id, $title, $body, $url);
        }
    }

    public static function user(int $userId, string $title, string $body, string $url): void
    {
        DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), 'type' => 'leave', 'notifiable_type' => User::class, 'notifiable_id' => $userId,
            'data' => ['title' => $title, 'body' => $body, 'action_url' => $url]]);
    }
}
