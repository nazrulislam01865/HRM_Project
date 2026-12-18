<?php

namespace App\Support;

/**
 * Where a "Back" button should go. Pages pass ?from=<key> on links so the
 * back button returns to the screen the user actually came from.
 */
class BackLink
{
    /** @return array{0: string, 1: string}|null [label, url] */
    public static function for(?string $from, array $params = []): ?array
    {
        $user = auth()->user();

        return match ($from) {
            'notifications' => ['Back to Notifications', route('notifications')],
            'tracking' => $user?->can('tracking.view')
                ? ['Back to Tracking', route('documents.tracking', array_filter(['employee' => $params['employee'] ?? null]))] : null,
            'approvals' => $user?->can('profile_changes.view') ? ['Back to Correction Requests', route('profile-changes')] : null,
            'directory' => $user?->can('directory.view') ? ['Back to Employees', route('employees')] : null,
            'dashboard' => ['Back to Dashboard', route('dashboard')],
            default => null,
        };
    }

    /** Append ?from=… to an internal URL. */
    public static function tag(string $url, string $from): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'from='.$from;
    }
}
