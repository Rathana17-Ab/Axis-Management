<?php

use App\Models\User;
use App\Support\TwoFactor;

function userWithTwoFactor(): array
{
    $secret = app(TwoFactor::class)->generateSecret();
    $user = User::factory()->create([
        'email' => 'tf@example.com',
        'password' => 'Secret123!',
        'two_factor_secret' => $secret,
        'two_factor_recovery_codes' => json_encode(['abcde-fghij']),
        'two_factor_confirmed_at' => now(),
    ]);

    return [$user, $secret];
}

it('produces the RFC 6238 reference code', function () {
    // RFC 6238 test vector: secret "12345678901234567890" at T=59 gives 94287082 (last 6 digits: 287082).
    $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    expect(app(TwoFactor::class)->code($secret, 59))->toBe('287082')
        ->and(app(TwoFactor::class)->verify($secret, '287082', 59))->toBeTrue()
        ->and(app(TwoFactor::class)->verify($secret, '000000', 59))->toBeFalse();
});

it('is off by default, so sign-in is unchanged', function () {
    $user = User::factory()->create(['email' => 'plain@example.com', 'password' => 'Secret123!']);

    $this->post(route('login.store'), ['email' => 'plain@example.com', 'password' => 'Secret123!'])
        ->assertRedirect(route('admin.dashboard'));
    $this->assertAuthenticatedAs($user);
});

it('lets a user set up and confirm two-factor from their profile', function () {
    $user = User::factory()->create(['password' => 'Secret123!']);
    $this->actingAs($user);

    $this->post(route('admin.profile.two-factor.store'))->assertRedirect(route('admin.profile'));
    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull()->and($user->hasTwoFactorEnabled())->toBeFalse();

    $this->post(route('admin.profile.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code', null, 'twoFactor');
    expect($user->refresh()->hasTwoFactorEnabled())->toBeFalse();

    $code = app(TwoFactor::class)->code($user->two_factor_secret);
    $this->post(route('admin.profile.two-factor.confirm'), ['code' => $code])->assertSessionHas('two_factor_recovery_codes');

    expect($user->refresh()->hasTwoFactorEnabled())->toBeTrue()
        ->and(json_decode($user->two_factor_recovery_codes, true))->toHaveCount(8);
});

it('asks for a code after the password and signs in only with a valid one', function () {
    [$user, $secret] = userWithTwoFactor();

    $this->post(route('login.store'), ['email' => 'tf@example.com', 'password' => 'Secret123!'])
        ->assertRedirect(route('two-factor.challenge'));
    $this->assertGuest();

    $this->post(route('two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post(route('two-factor.verify'), ['code' => app(TwoFactor::class)->code($secret)])->assertRedirect();
    $this->assertAuthenticatedAs($user);
});

it('accepts a recovery code once', function () {
    [$user] = userWithTwoFactor();

    $this->post(route('login.store'), ['email' => 'tf@example.com', 'password' => 'Secret123!']);
    $this->post(route('two-factor.verify'), ['code' => 'abcde-fghij'])->assertRedirect();
    $this->assertAuthenticatedAs($user);
    expect(json_decode($user->refresh()->two_factor_recovery_codes, true))->toBe([]);
});

it('does not reveal the challenge without a password step and rejects a wrong password', function () {
    userWithTwoFactor();

    $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => 'tf@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post(route('two-factor.verify'), ['code' => '123456'])->assertRedirect(route('login'));
    $this->assertGuest();
});

it('turns two-factor off only with the account password', function () {
    [$user] = userWithTwoFactor();
    $this->actingAs($user);

    $this->delete(route('admin.profile.two-factor.destroy'), ['password' => 'nope'])->assertSessionHasErrors('password', null, 'twoFactor');
    expect($user->refresh()->hasTwoFactorEnabled())->toBeTrue();

    $this->delete(route('admin.profile.two-factor.destroy'), ['password' => 'Secret123!'])->assertRedirect(route('admin.profile'));
    expect($user->refresh()->two_factor_secret)->toBeNull();
});

it('shows the two-factor card on the profile page', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.profile'))->assertOk()->assertSee('Two-factor authentication');
});
