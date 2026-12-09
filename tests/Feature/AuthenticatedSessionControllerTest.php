<?php

use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\UserPresence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('shows the sign-in form to guests', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<section class="axis-modal w-full max-w-md overflow-hidden" aria-labelledby="login-title">', false)
        ->assertSee('Axis Management')
        ->assertSee('Project hub')
        ->assertSee('Sign in')
        ->assertSee('action="'.route('login.store').'"', false)
        ->assertSee('name="email"', false)
        ->assertSee('name="password"', false)
        ->assertSee('Forgot password?')
        ->assertSee('href="'.route('password.request').'"', false)
        ->assertDontSee('Switch user')
        ->assertDontSee('Create account')
        ->assertDontSee('Need an account?');
});

test('lets guests reveal the typed password with an eye button', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('id="login-password-toggle" data-password-toggle="login-password"', false)
        ->assertSee('aria-label="Show password"', false)
        ->assertSee('type="password"', false);
});

test('redirects signed-in users away from the sign-in form', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('login'))
        ->assertRedirect(RouteServiceProvider::HOME);
});

test('signs in with valid credentials and redirects to the dashboard', function () {
    $user = User::factory()->create(['email' => 'ti.tong@eocambo.dev']);

    $this->post(route('login.store'), [
        'email' => ' TI.TONG@EOCAMBO.DEV ',
        'password' => 'password',
    ])->assertRedirect(RouteServiceProvider::HOME);

    $this->assertAuthenticatedAs($user);
});

test('always signs in to the dashboard even when another page was requested first', function () {
    $user = User::factory()->create(['email' => 'intended@eocambo.dev']);

    $this->get(route('admin.team.index'))->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(RouteServiceProvider::HOME);

    $this->assertAuthenticatedAs($user);
});

test('rejects an incorrect password', function () {
    User::factory()->create([
        'email' => 'wrong-password@eocambo.dev',
        'password' => 'correct-password',
    ]);

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => 'wrong-password@eocambo.dev',
            'password' => 'not-the-password',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'The provided credentials do not match our records.']);

    $this->assertGuest();
});

test('rejects a locked account', function () {
    User::factory()->locked()->create(['email' => 'locked@eocambo.dev']);

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => 'locked@eocambo.dev',
            'password' => 'password',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('requires an email and password', function () {
    $this->from(route('login'))
        ->post(route('login.store'), [])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email', 'password']);

    $this->assertGuest();
});

test('rejects a malformed email array without authenticating', function () {
    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => ['not-an-email'],
            'password' => 'password',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('limits sign-in attempts per IP address even when the email changes', function () {
    for ($attempt = 1; $attempt <= 30; $attempt++) {
        $this->post(route('login.store'), [
            'email' => "throttle-{$attempt}@eocambo.dev",
            'password' => 'not-the-password',
        ])->assertFound();
    }

    $this->post(route('login.store'), [
        'email' => 'throttle-31@eocambo.dev',
        'password' => 'not-the-password',
    ])->assertTooManyRequests();
});

test('logs out and requires sign-in again for workspace pages', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
});

test('keeps a signed out member recently active after the session is removed', function () {
    $user = User::factory()->create();

    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'axis-test',
        'payload' => '',
        'last_activity' => now()->subMinutes(2)->timestamp,
    ]);

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    DB::table('sessions')->where('user_id', $user->id)->delete();

    $this->assertGuest();

    expect(app(UserPresence::class)->forUser($user))
        ->toMatchArray(['state' => 'away', 'label' => 'Last seen recently']);
});

test('still signs out when the presence lookup fails', function () {
    $this->mock(UserPresence::class)
        ->shouldReceive('recordSignOut')
        ->andThrow(new RuntimeException('cache table is missing'));

    $user = User::factory()->create();

    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'axis-test',
        'payload' => '',
        'last_activity' => now()->subMinutes(2)->timestamp,
    ]);

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('sends a member to sign-in instead of a 419 page when the logout token has expired', function () {
    $this->actingAs(User::factory()->create())
        ->withMiddleware()
        ->from(route('admin.dashboard'))
        ->post(route('logout'), ['_token' => 'stale-token'])
        ->assertRedirect(route('login'));
});

test('opening the logout address directly redirects instead of erroring', function () {
    $this->get('/logout')->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get('/logout')
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticated();
});

test('flags a member who signs in with a password that breaks the password rules', function () {
    $member = User::factory()->create(['email' => 'old@example.com', 'password' => 'weakpass']);

    $this->post(route('login.store'), ['email' => 'old@example.com', 'password' => 'weakpass'])
        ->assertRedirect(route('admin.dashboard'));

    expect($member->refresh()->password_needs_update)->toBeTrue();

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('id="password-update-notice"', false)
        ->assertSee('Your password is not secure enough.');
});

test('does not flag a member whose password meets the rules', function () {
    $member = User::factory()->create(['email' => 'new@example.com', 'password' => 'Str0ng!Passw0rd']);

    $this->post(route('login.store'), ['email' => 'new@example.com', 'password' => 'Str0ng!Passw0rd']);

    expect($member->refresh()->password_needs_update)->toBeFalse();

    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('id="password-update-notice"', false);
});

test('changing the password clears the notice', function () {
    $member = User::factory()->create(['password' => 'weakpass', 'password_needs_update' => true]);

    $this->actingAs($member)
        ->patch(route('admin.profile.password.update'), [
            'current_password' => 'weakpass',
            'password' => 'NewPassword1!',
            'password_confirmation' => 'NewPassword1!',
        ])->assertRedirect(route('admin.profile'));

    expect($member->refresh()->password_needs_update)->toBeFalse();
});
