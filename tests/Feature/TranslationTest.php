<?php

use App\Models\Company;

test('a user switches to Chinese and the menu is shown in Chinese', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    $user = makeUser($company);

    test()->actingAs($user)->get('/notifications')->assertOk()->assertSee('Notifications')->assertSee('lang="en"', false);

    test()->post('/locale', ['locale' => 'zh-CN'])->assertRedirect();
    expect($user->fresh()->locale)->toBe('zh-CN');

    test()->get('/notifications')->assertOk()->assertSee('通知')->assertSee('退出登录')->assertSee('lang="zh-Hans"', false);
});

test('only active languages can be chosen', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company))->post('/locale', ['locale' => 'fr'])->assertStatus(422);
});

test('only a Super Admin opens the translation screens by default', function () {
    $company = Company::create(['name' => 'A', 'code' => 'A']);
    test()->actingAs(makeUser($company, ['company.view']))->get('/translations')->assertForbidden();
    test()->actingAs(makeUser($company, ['translations.update']))->get('/translations')->assertOk();
});
