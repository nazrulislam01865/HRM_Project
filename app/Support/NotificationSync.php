<?php

namespace App\Support;

use App\Models\ApprovalAssignment;
use App\Models\EmployeeDocument;
use App\Models\ProfileChangeRequest;
use App\Models\User;

/**
 * Keeps the notifications list honest: an "action needed" notification (one with a
 * subject_type/subject_id in its data) is marked read automatically once that subject
 * is actually resolved, instead of waiting for the user to click "mark as read".
 */
class NotificationSync
{
    public static function reconcile(User $user): void
    {
        // Filtered in PHP, not SQL: the notifications table stores `data` as text, and a JSON
        // path where-clause on a plain text column fails on Postgres (SQLite tolerates it).
        $pending = $user->unreadNotifications()->get()->filter(fn ($n) => ($n->data['subject_type'] ?? null) !== null);

        foreach ($pending as $notification) {
            $type = $notification->data['subject_type'] ?? null;
            $id = $notification->data['subject_id'] ?? null;

            $resolved = match ($type) {
                'document' => ! EmployeeDocument::withoutGlobalScopes()->whereKey($id)->whereNull('accepted_at')->whereNull('declined_at')->where('status', 'sent')->exists(),
                // HR is told an employee asked for clarification: done once HR reopened, revoked or it was signed.
                'document_response' => ! EmployeeDocument::withoutGlobalScopes()->whereKey($id)->whereNotNull('declined_at')->whereNull('accepted_at')->where('status', 'sent')->exists() && ($notification->data['declined'] ?? false),
                'profile_change' => ProfileChangeRequest::withoutGlobalScopes()->whereKey($id)->where('status', '!=', 'pending')->exists(),
                // Role changes no longer wait for anyone.
                'role_request', 'role_change' => true,
                'approval' => ApprovalAssignment::withoutGlobalScopes()->whereKey($id)->where('status', '!=', 'pending')->exists(),
                default => false,
            };

            if ($resolved) {
                $notification->markAsRead();
            }
        }
    }
}
