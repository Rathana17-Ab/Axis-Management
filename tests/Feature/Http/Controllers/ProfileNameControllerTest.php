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
        ->assertSessionHas('status', 'Profile updated.');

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

test('a member can edit their job title and description but not admin-managed fields', function () {
    $user = User::factory()->create(['job_title' => 'Developer', 'description' => null, 'can_login' => true]);

    $this->actingAs($user)
        ->patch(route('admin.profile.name.update'), [
            'name' => $user->name,
            'job_title' => '  Senior Developer ',
            'description' => 'Backend work.',
            'position' => 'leader',
            'can_login' => false,
        ])
        ->assertRedirect(route('admin.profile'));

    expect($user->refresh())
        ->job_title->toBe('Senior Developer')
        ->description->toBe('Backend work.')
        ->can_login->toBeTrue();
});

test('leaving the optional details out keeps them unchanged, and blank clears them', function () {
    $user = User::factory()->create(['job_title' => 'Developer', 'description' => 'Keep me']);

    $this->actingAs($user)->patch(route('admin.profile.name.update'), ['name' => 'Same Person']);
    expect($user->refresh())->job_title->toBe('Developer')->description->toBe('Keep me');

    $this->actingAs($user)->patch(route('admin.profile.name.update'), ['name' => 'Same Person', 'description' => '']);
    expect($user->refresh()->description)->toBeNull();
});

test('saving only the job title and description leaves the name alone', function () {
    $user = User::factory()->create(['name' => 'Keep Name', 'avatar_initials' => 'KN']);

    $this->actingAs($user)
        ->patch(route('admin.profile.name.update'), ['job_title' => 'Lead Developer', 'description' => 'Hello'])
        ->assertRedirect(route('admin.profile'))
        ->assertSessionHasNoErrors();

    expect($user->refresh())
        ->name->toBe('Keep Name')
        ->avatar_initials->toBe('KN')
        ->job_title->toBe('Lead Developer');
});
