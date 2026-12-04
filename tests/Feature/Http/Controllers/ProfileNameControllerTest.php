<?php

use App\Models\User;

test('guests cannot change a name', function () {
    $this->patch(route('admin.profile.name.update'), ['name' => 'New Name'])
        ->assertRedirect(route('login'));
});

test('a member can change their own name and nothing else', function () {
    $user = User::factory()->create(['name' => 'Old Name', 'email' => 'old@example.com', 'avatar_initials' => 'ON']);
    $other = User::factory()->create(['name' => 'Someone Else']);

    $this->actingAs($user)
        ->patch(route('admin.profile.name.update'), ['name' => '  New Name  ', 'email' => 'hacker@example.com'])
        ->assertRedirect(route('admin.profile'))
        ->assertSessionHas('status', 'Name updated.');

    expect($user->refresh())
        ->name->toBe('New Name')
        ->email->toBe('old@example.com')
        ->initials->toBe('NN')
        ->and($other->refresh()->name)->toBe('Someone Else');
});

test('requires a name', function () {
    $user = User::factory()->create(['name' => 'Old Name']);

    $this->actingAs($user)
        ->from(route('admin.profile'))
        ->patch(route('admin.profile.name.update'), ['name' => ''])
        ->assertRedirect(route('admin.profile'))
        ->assertSessionHasErrors('name');

    expect($user->refresh()->name)->toBe('Old Name');
});
