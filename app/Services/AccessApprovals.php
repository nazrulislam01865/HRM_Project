<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\RoleChange;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Who gets which role, and what a role allows, both go through a Super Admin:
 * - A role request (main, extra permanent or temporary) waits for a Super Admin. Nobody approves their own request
 *   or a role for themselves.
 * - A change to a role's permissions waits for a different Super Admin.
 * - With only one active Super Admin, a request that Super Admin makes is applied at once as a compensating
 *   control: it is flagged in the audit log and every Admin is told.
 * - Removing a role takes access away, so it applies at once (and is logged).
 * - Temporary roles end by themselves after their last day; the holder and the requester are warned
 *   7 days and 1 day before.
 */
class AccessApprovals
{
    /** May $actor give this role at all? Nobody can hand out Super Admin or a role ranked at or above their own, except a Super Admin. */
    public function canGive(User $actor, Role $role): bool
    {
        return $role->is_active && ($actor->isSuperAdmin() || (! $role->is_system && $role->rank < $actor->rank()));
    }

    /** Why $actor may not ask for $role for $target, or null if they may. */
    public function refusal(User $actor, User $target, Role $role, string $kind): ?string
    {
        $grants = collect($target->accessGrants());

        return match (true) {
            $target->id === $actor->id => 'You cannot request a role for yourself.',
            $target->company_id !== $actor->company_id => 'This person is not in your company.',
            ! $target->is_active => $target->name.' cannot sign in. Reactivate the account first.',
            ! $role->is_active => $role->name.' is switched off.',
            $target->isSuperAdmin() && $kind !== 'main' => $target->name.' is a Super Admin and already has full access.',
            ! $actor->isSuperAdmin() && $target->rank() >= $actor->rank() => 'Only someone ranked above '.$target->name.' can change their roles.',
            ! $actor->isSuperAdmin() && ($role->is_system || $role->rank >= $actor->rank()) => 'You cannot give the '.$role->name.' role.',
            $role->is_system && $kind !== 'main' => 'Super Admin can only be a main role, not an extra or temporary one.',
            $kind === 'main' && $target->role_id === $role->id => $role->name.' is already their main role.',
            $kind === 'main' && $target->isSuperAdmin() && ! $role->is_system && $this->lastSuperAdmin($target) => 'There must always be at least one active Super Admin.',
            $kind !== 'main' && $grants->contains(fn ($g) => $g['role']->id === $role->id) => $target->name.' already has '.$role->name.'.',
            UserRole::withoutGlobalScopes()->where('user_id', $target->id)->where('role_id', $role->id)->where('status', 'pending')->exists() => 'A request for '.$role->name.' is already waiting for approval.',
            default => null,
        };
    }

    /**
     * Ask for a role. Returns the request; it is already applied when the sole Super Admin asked.
     *
     * @param  array{kind: string, starts_on: string, ends_on: ?string, scope: ?string, reason: string}  $data
     */
    public function request(User $actor, User $target, Role $role, array $data): UserRole
    {
        $assignment = UserRole::withoutGlobalScopes()->create([
            'company_id' => $target->company_id, 'user_id' => $target->id, 'role_id' => $role->id,
            'kind' => $data['kind'], 'status' => 'pending',
            'starts_on' => $data['kind'] === 'main' ? today() : $data['starts_on'],
            'ends_on' => $data['kind'] === 'temporary' ? $data['ends_on'] : null,
            'scope' => $data['kind'] === 'main' ? null : ($data['scope'] ?: null), 'department_id' => $data['department_id'] ?? null,
            'reason' => trim($data['reason']), 'requested_by' => $actor->id,
        ]);
        AuditLog::record('Role requested', 'User', $target->email, $this->describe($assignment));

        if ($this->soleSuperAdmin($actor)) {
            $this->decide($assignment, $actor, true, 'Applied without a second approver: there is only one Super Admin.', compensating: true);
        } else {
            $this->notify($this->approversFor($actor), 'Role request: '.$target->name,
                $actor->name.' asks for '.$role->name.' ('.UserRole::KINDS[$assignment->kind].') for '.$target->name.'.', route('access-approvals'),
                ['subject_type' => 'role_request', 'subject_id' => $assignment->id]);
        }

        return $assignment->fresh();
    }

    /** Approve or reject a waiting role request. */
    public function decide(UserRole $assignment, User $actor, bool $approve, ?string $note = null, bool $compensating = false): void
    {
        abort_unless($assignment->status === 'pending', 409, 'This request was already decided.');
        if (! $compensating) {
            abort_unless($actor->isSuperAdmin() && $actor->company_id === $assignment->company_id, 403);
            abort_if($assignment->requested_by === $actor->id || $assignment->user_id === $actor->id, 403, 'Nobody approves their own request.');
        }

        DB::transaction(function () use ($assignment, $actor, $approve, $note, $compensating) {
            $target = User::findOrFail($assignment->user_id);
            $role = $assignment->role;
            $error = $approve ? $this->stillValid($assignment, $target, $role) : null;
            if ($error) {
                $approve = false;
                $note = trim(($note ? $note.' ' : '').'Not applied: '.$error);
            }
            $status = ! $approve ? 'rejected' : ($assignment->kind === 'main' ? 'applied' : 'active');
            $assignment->forceFill(['status' => $status, 'decided_by' => $actor->id, 'decided_at' => now(),
                'decision_note' => $note, 'compensating' => $compensating && $approve])->save();

            $extra = [];
            if ($approve && $assignment->kind === 'main') {
                $extra['main role'] = ['from' => $target->role?->name, 'to' => $role->name];
                $target->forceFill(['role_id' => $role->id])->save();
            }
            AuditLog::record(match (true) {
                ! $approve => 'Role request rejected',
                $compensating => 'Role applied by sole Super Admin',
                default => 'Role request approved',
            }, 'User', $target->email, $this->describe($assignment) + $extra + array_filter(['note' => $note, 'compensating control' => $compensating && $approve ? 'yes' : null]));

            $people = User::whereIn('id', array_filter([$assignment->requested_by, $assignment->user_id]))->where('id', '!=', $actor->id)->get();
            $title = $approve ? $role->name.' approved for '.$target->name : $role->name.' not approved for '.$target->name;
            $body = $approve
                ? ($assignment->kind === 'temporary' ? 'Temporary role from '.$assignment->starts_on->format('d M Y').' to '.$assignment->ends_on->format('d M Y').'.' : 'The role is in effect'.($assignment->starts_on->isFuture() ? ' from '.$assignment->starts_on->format('d M Y') : ' now').'.')
                : ($note ?: 'The request was rejected.');
            $this->notify($people, $title, $body, route('users'));
            if ($compensating && $approve) {
                $this->notifyAdmins($actor, 'Role applied without a second approver',
                    $actor->name.' gave '.$role->name.' to '.$target->name.'. They are the only Super Admin, so it was applied at once and flagged for review.');
            }
        });
    }

    public function withdraw(UserRole $assignment, User $actor): void
    {
        abort_unless($assignment->status === 'pending' && $assignment->requested_by === $actor->id, 403);
        $assignment->forceFill(['status' => 'withdrawn', 'decided_by' => $actor->id, 'decided_at' => now()])->save();
        AuditLog::record('Role request withdrawn', 'User', $assignment->user?->email, $this->describe($assignment));
    }

    /** End an extra or temporary role now. Taking access away needs no approval. */
    public function revoke(UserRole $assignment, User $actor, string $reason): void
    {
        abort_unless($assignment->status === 'active' && $assignment->kind !== 'main', 409);
        $target = $assignment->user;
        abort_unless($actor->isSuperAdmin() || ($actor->can('users.update') && $target->rank() < $actor->rank() && $assignment->role->rank < $actor->rank()), 403);
        abort_if($target->id === $actor->id, 403);
        $assignment->forceFill(['status' => 'revoked', 'decided_by' => $actor->id, 'decided_at' => now(),
            'decision_note' => trim($reason) ?: null, 'ends_on' => $assignment->ends_on && $assignment->ends_on->lt(today()) ? $assignment->ends_on : today()->subDay()->max($assignment->starts_on)])->save();
        AuditLog::record('Role removed', 'User', $target->email, $this->describe($assignment) + array_filter(['reason' => trim($reason)]));
        $this->notify(collect([$target])->filter(fn ($u) => $u->id !== $actor->id), $assignment->role->name.' removed',
            $actor->name.' removed your '.$assignment->role->name.' role.'.($reason ? ' Reason: '.$reason : ''), route('dashboard'));
    }

    /**
     * Save a role's new settings. Applied at once for the sole Super Admin (flagged), otherwise kept waiting
     * for a different Super Admin.
     *
     * @param  array<string, mixed>  $after  permissions, scopes and any of name, description, rank, is_active, protect_delete
     */
    public function changeRole(Role $role, User $actor, array $after, ?string $reason = null): RoleChange
    {
        abort_unless($actor->isSuperAdmin(), 403);
        abort_if(RoleChange::withoutGlobalScopes()->where('role_id', $role->id)->where('status', 'pending')->exists(), 409, 'A change to this role is already waiting for approval.');
        $change = RoleChange::withoutGlobalScopes()->create([
            'company_id' => $role->company_id, 'role_id' => $role->id, 'status' => 'pending',
            'before' => $this->snapshot($role), 'after' => $after + $this->snapshot($role), 'reason' => $reason ?: null, 'requested_by' => $actor->id,
        ]);
        if ($this->soleSuperAdmin($actor)) {
            $this->decideChange($change, $actor, true, 'Applied without a second approver: there is only one Super Admin.', compensating: true);
        } else {
            AuditLog::record('Role change requested', 'Role', $role->name, $this->describeChange($change));
            $this->notify($this->approversFor($actor), 'Role change: '.$role->name,
                $actor->name.' changed what '.$role->name.' may do. It needs a second Super Admin.', route('access-approvals'),
                ['subject_type' => 'role_change', 'subject_id' => $change->id]);
        }

        return $change->fresh();
    }

    public function decideChange(RoleChange $change, User $actor, bool $approve, ?string $note = null, bool $compensating = false): void
    {
        abort_unless($change->status === 'pending', 409, 'This change was already decided.');
        if (! $compensating) {
            abort_unless($actor->isSuperAdmin() && $actor->company_id === $change->company_id, 403);
            abort_if($change->requested_by === $actor->id, 403, 'Nobody approves their own change.');
        }
        DB::transaction(function () use ($change, $actor, $approve, $note, $compensating) {
            $role = $change->role;
            if ($approve) {
                $after = collect($change->after)->only(['permissions', 'scopes', 'name', 'description', 'rank', 'is_active', 'protect_delete'])->all();
                if ($role->isBuiltIn()) {
                    unset($after['name'], $after['rank'], $after['is_active'], $after['protect_delete']);
                }
                $role->update($after);
            }
            $change->forceFill(['status' => $approve ? 'applied' : 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(),
                'decision_note' => $note, 'compensating' => $compensating && $approve])->save();
            AuditLog::record(match (true) {
                ! $approve => 'Role change rejected',
                $compensating => 'Role access updated by sole Super Admin',
                default => 'Role access updated',
            }, 'Role', $role->name, $this->describeChange($change) + array_filter(['note' => $note, 'compensating control' => $compensating && $approve ? 'yes' : null]));

            if (! $compensating && $change->requester) {
                $this->notify(collect([$change->requester]), 'Role change '.($approve ? 'approved' : 'rejected').': '.$role->name,
                    $actor->name.($approve ? ' approved' : ' rejected').' your change.'.($note ? ' '.$note : ''), route('roles.permissions', $role));
            }
            if ($compensating && $approve) {
                $this->notifyAdmins($actor, 'Role changed without a second approver',
                    $actor->name.' changed what '.$role->name.' may do. They are the only Super Admin, so it was applied at once and flagged for review.');
            }
        });
    }

    public function withdrawChange(RoleChange $change, User $actor): void
    {
        abort_unless($change->status === 'pending' && $change->requested_by === $actor->id, 403);
        $change->forceFill(['status' => 'withdrawn', 'decided_by' => $actor->id, 'decided_at' => now()])->save();
        AuditLog::record('Role change withdrawn', 'Role', $change->role->name);
    }

    /**
     * Daily: end temporary roles after their last day, and warn the holder and the person who asked
     * 7 days and 1 day before. Returns [ended, warned].
     *
     * @return array{0: int, 1: int}
     */
    public function sweep(?Carbon $today = null): array
    {
        $today ??= today();
        $ended = 0;
        $warned = 0;
        $temporary = UserRole::withoutGlobalScopes()->with(['role', 'user'])->where('status', 'active')->where('kind', 'temporary')->whereNotNull('ends_on')->get();
        foreach ($temporary as $a) {
            $people = User::whereIn('id', array_filter([$a->user_id, $a->requested_by]))->get();
            if ($a->ends_on->lt($today)) {
                $a->forceFill(['status' => 'expired'])->save();
                AuditLog::create(['company_id' => $a->company_id, 'actor_name' => 'System', 'event' => 'Temporary role ended',
                    'record_type' => 'User', 'record_label' => $a->user?->email, 'changes' => $this->describe($a)]);
                $this->notify($people, $a->role->name.' has ended', 'The temporary '.$a->role->name.' role of '.$a->user?->name.' ended on '.$a->ends_on->format('d M Y').'.', route('users'));
                $ended++;

                continue;
            }
            $days = (int) $today->diffInDays($a->ends_on, false);
            $column = match (true) {
                $days <= 1 && ! $a->warned_day_at => 'warned_day_at',
                $days <= 7 && $days > 1 && ! $a->warned_week_at => 'warned_week_at',
                default => null,
            };
            if ($column) {
                $when = $days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : 'in '.$days.' days');
                $this->notify($people, $a->role->name.' ends '.$when,
                    'The temporary '.$a->role->name.' role of '.$a->user?->name.' ends on '.$a->ends_on->format('d M Y').'. To keep it longer, ask for an extension (a new request).', route('users', ['type' => 'expiring']));
                $a->forceFill([$column => now()])->save();
                $warned++;
            }
        }

        return [$ended, $warned];
    }

    /** Is $actor the only active Super Admin (so nobody else can approve)? */
    public function soleSuperAdmin(User $actor): bool
    {
        return $actor->isSuperAdmin() && User::superAdmins($actor->company_id)->where('id', '!=', $actor->id)->isEmpty();
    }

    public function lastSuperAdmin(User $user): bool
    {
        return User::superAdmins($user->company_id)->where('id', '!=', $user->id)->isEmpty();
    }

    /** @return array<string, mixed> */
    public function snapshot(Role $role): array
    {
        return ['permissions' => $role->grants(), 'scopes' => $role->scopes ?? [], 'name' => $role->name, 'description' => $role->description,
            'rank' => $role->rank, 'is_active' => $role->is_active, 'protect_delete' => $role->protect_delete];
    }

    private function stillValid(UserRole $a, User $target, Role $role): ?string
    {
        return match (true) {
            ! $target->is_active => $target->name.' can no longer sign in.',
            ! $role->is_active => $role->name.' was switched off.',
            $a->kind === 'temporary' && $a->ends_on?->lt(today()) => 'its end date has passed.',
            $a->kind === 'main' && $target->isSuperAdmin() && ! $role->is_system && $this->lastSuperAdmin($target) => 'there must always be at least one active Super Admin.',
            default => null,
        };
    }

    /** @return Collection<int, User> Super Admins other than $actor: who a request or role change from $actor goes to */
    public function approversFor(User $actor): Collection
    {
        return User::superAdmins($actor->company_id)->where('id', '!=', $actor->id)->values();
    }

    private function notifyAdmins(User $actor, string $title, string $body): void
    {
        $this->notify(User::withPermission('audit.view', $actor->company_id)->where('id', '!=', $actor->id)->where('is_active', true), $title, $body, route('audit', ['search' => 'Super Admin']));
    }

    /** @param  iterable<User>  $people */
    private function notify(iterable $people, string $title, string $body, string $url, array $extra = []): void
    {
        foreach (collect($people)->unique('id') as $user) {
            DatabaseNotification::forceCreate([
                'id' => (string) Str::uuid(), 'type' => 'access-control',
                'notifiable_type' => User::class, 'notifiable_id' => $user->id,
                'data' => ['title' => $title, 'body' => $body, 'action_url' => $url] + $extra,
            ]);
        }
    }

    /** @return array<string, string> */
    private function describe(UserRole $a): array
    {
        return array_filter([
            'role' => $a->role?->name,
            'type' => UserRole::KINDS[$a->kind] ?? $a->kind,
            'dates' => $a->kind === 'main' ? null : $a->starts_on->format('d M Y').' to '.($a->ends_on?->format('d M Y') ?? 'no end date'),
            'reach' => $a->scope ? config('access.scopes')[$a->scope] ?? $a->scope : null,
            'department' => $a->department?->name,
            'reason' => $a->reason,
        ]);
    }

    /** @return array<string, mixed> */
    private function describeChange(RoleChange $change): array
    {
        $d = $change->diff();

        return array_filter([
            'permissions added' => $d['added'],
            'permissions removed' => $d['removed'],
            'reach' => collect($d['scopes'])->map(fn ($v) => ['from' => $v['from'] ?? '—', 'to' => $v['to'] ?? '—'])->all(),
            'settings' => collect($d['fields'])->map(fn ($v) => ['from' => is_bool($v['from']) ? ($v['from'] ? 'on' : 'off') : (string) $v['from'], 'to' => is_bool($v['to']) ? ($v['to'] ? 'on' : 'off') : (string) $v['to']])->all(),
            'reason' => $change->reason,
        ]);
    }
}
