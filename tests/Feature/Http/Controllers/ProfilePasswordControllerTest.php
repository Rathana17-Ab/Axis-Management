<?php

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Hash;

test('guests cannot change a password', function () {
    $this->patch(route('admin.profile.password.update'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('rejects an incorrect current password', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)
        ->from(route('admin.profile'))
        ->patch(route('admin.profile.password.update'), [
            'current_password' => 'not-the-password',
            'password' => 'NewPassword1!',
            'password_confirmation' => 'NewPassword1!',
        ])
        ->assertRedirect(route('admin.profile'))
        ->assertSessionHasErrors(['current_password' => 'The password is incorrect.']);

    expect(Hash::check('old-password', $user->refresh()->password))->toBeTrue();
});

test('requires a confirmed new password of at least eight characters', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)
        ->from(route('admin.profile'))
        ->patch(route('admin.profile.password.update'), [
            'current_password' => 'old-password',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])
        ->assertRedirect(route('admin.profile'))
        ->assertSessionHasErrors(['password']);

    expect(Hash::check('old-password', $user->refresh()->password))->toBeTrue();
});

test('changes the password and accepts the new credentials on sign-in', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)
        ->patch(route('admin.profile.password.update'), [
            'current_password' => 'old-password',
            'password' => 'NewPassword1!',
            'password_confirmation' => 'NewPassword1!',
        ])
        ->assertRedirect(route('admin.profile'));

    $user->refresh();

    expect(Hash::check('NewPassword1!', $user->password))->toBeTrue()
        ->and(Hash::check('old-password', $user->password))->toBeFalse();

    $this->post(route('logout'))->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'NewPassword1!',
    ])->assertRedirect(RouteServiceProvider::HOME);

    $this->assertAuthenticatedAs($user);
});

test('rejects new passwords missing mixed case, a number or a symbol', function (string $weak) {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)
        ->from(route('admin.profile'))
        ->patch(route('admin.profile.password.update'), [
            'current_password' => 'old-password',
            'password' => $weak,
            'password_confirmation' => $weak,
        ])
        ->assertSessionHasErrors(['password']);

    expect(Hash::check('old-password', $user->refresh()->password))->toBeTrue();
})->with(['all lowercase' => 'lowercase1!', 'no number' => 'NoNumbersHere!', 'no letters' => '12345678!', 'no symbol' => 'NewPassword1']);

test('rejects a new password that matches the current one', function () {
    $user = User::factory()->create(['password' => 'OldPassword1']);

    $this->actingAs($user)
        ->from(route('admin.profile'))
        ->patch(route('admin.profile.password.update'), [
            'current_password' => 'OldPassword1',
            'password' => 'OldPassword1',
            'password_confirmation' => 'OldPassword1',
        ])
        ->assertSessionHasErrors(['password' => 'Choose a password that is different from your current one.']);
});
