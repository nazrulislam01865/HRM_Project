<?php

use App\Livewire\AccountSecurity;
use App\Livewire\Notifications;
use App\Models\Company;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Livewire;

function notify($user, string $title, bool $read = false): void
{
    DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(), 'type' => 'test', 'notifiable_type' => $user::class, 'notifiable_id' => $user->id,
        'data' => ['title' => $title, 'body' => 'b'], 'read_at' => $read ? now() : null,
    ]);
}

test('workspace pages open for any signed-in user and the sidebar shows the Workspace group', function () {
    $user = makeUser(Company::create(['name' => 'A', 'code' => 'A']));
    test()->actingAs($user);

    foreach (['/', '/notifications', '/account'] as $url) {
        test()->get($url)->assertOk()->assertSee('Workspace')->assertDontSee('My approvals')->assertDontSee('Employee directory');
    }
    test()->get('/approvals')->assertForbidden();

    test()->actingAs(makeUser($user->company, ['profile-changes.review']))->get('/approvals')->assertOk()->assertSee('My approvals');
});

test('notifications can be filtered, marked read, and belong to the user only', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company);
    $other = makeUser($company);
    notify($me, 'Mine unread');
    notify($me, 'Mine read', true);
    notify($other, 'Not mine');
    test()->actingAs($me);

    Livewire::test(Notifications::class)->assertSee('Mine unread')->assertSee('Mine read')->assertDontSee('Not mine')
        ->set('show', 'unread')->assertSee('Mine unread')->assertDontSee('Mine read')
        ->call('markAllAsRead')->assertDontSee('Mine unread');

    expect($me->unreadNotifications()->count())->toBe(0)->and($other->unreadNotifications()->count())->toBe(1);
});

test('a user cannot mark another users notification as read', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $me = makeUser($company);
    $other = makeUser($company);
    notify($other, 'Not mine');
    test()->actingAs($me);

    Livewire::test(Notifications::class)->call('markAsRead', $other->notifications()->first()->id);
    expect($other->unreadNotifications()->count())->toBe(1);
});

test('password change needs the current password and a strong new one', function () {
    $user = makeUser(Company::create(['name' => 'A', 'code' => 'A']));
    $user->update(['password' => 'OldPass123']);
    test()->actingAs($user);

    Livewire::test(AccountSecurity::class)
        ->set(['currentPassword' => 'wrong', 'newPassword' => 'NewPass123', 'newPasswordConfirmation' => 'NewPass123'])
        ->call('changePassword')->assertHasErrors('currentPassword');

    Livewire::test(AccountSecurity::class)
        ->set(['currentPassword' => 'OldPass123', 'newPassword' => 'short', 'newPasswordConfirmation' => 'short'])
        ->call('changePassword')->assertHasErrors('newPassword');

    Livewire::test(AccountSecurity::class)
        ->set(['currentPassword' => 'OldPass123', 'newPassword' => 'NewPass123', 'newPasswordConfirmation' => 'NewPass123'])
        ->call('changePassword')->assertHasNoErrors();

    expect(Hash::check('NewPass123', $user->fresh()->password))->toBeTrue();
});
