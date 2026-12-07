<?php

use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

function invitationUrl(User $user, string $route = 'invitation.accept', int $hours = 48): string
{
    return URL::temporarySignedRoute($route, now()->addHours($hours), ['user' => $user->id]);
}

it('builds a 48 hour signed link that carries only the user id', function () {
    $user = User::factory()->create(['password' => null, 'email' => 'invitee@gmail.com']);

    $mail = (new UserInvitationNotification)->toMail($user);

    expect($mail->actionUrl)->toContain('/invitation/accept/'.$user->id)
        ->and($mail->actionUrl)->toContain('signature=')
        ->and($mail->actionUrl)->not->toContain('invitee')
        ->and($mail->actionUrl)->not->toContain('gmail');

    parse_str(parse_url($mail->actionUrl, PHP_URL_QUERY), $query);

    expect((int) $query['expires'])->toBeGreaterThan(now()->addHours(47)->timestamp)
        ->and((int) $query['expires'])->toBeLessThanOrEqual(now()->addHours(48)->timestamp);
});

it('shows the set-password form for a pending user', function () {
    $user = User::factory()->create(['password' => null, 'name' => 'Pending Person']);

    $this->get(invitationUrl($user))->assertOk()->assertSee('Pending Person')->assertSee('password_confirmation', false);
});

it('rejects an unsigned or tampered link', function () {
    $user = User::factory()->create(['password' => null]);

    $this->get(route('invitation.accept', $user))->assertForbidden();
    $this->get(invitationUrl($user).'x')->assertForbidden();
});

it('rejects an expired link', function () {
    $user = User::factory()->create(['password' => null]);

    $this->get(URL::temporarySignedRoute('invitation.accept', now()->subMinute(), ['user' => $user->id]))->assertForbidden();
});

it('sets the password, verifies the email and signs the user in', function () {
    $user = User::factory()->create(['password' => null, 'email_verified_at' => null]);

    $this->post(invitationUrl($user, 'invitation.store'), [
        'password' => 'GoodPass123!',
        'password_confirmation' => 'GoodPass123!',
    ])->assertRedirect(route('admin.dashboard'))->assertSessionHas('status');

    $user->refresh();

    expect(Hash::check('GoodPass123!', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

it('validates the password rules and confirmation', function () {
    $user = User::factory()->create(['password' => null]);

    $this->post(invitationUrl($user, 'invitation.store'), [
        'password' => 'short',
        'password_confirmation' => 'different',
    ])->assertSessionHasErrors('password');

    expect($user->refresh()->password)->toBeNull();
    $this->assertGuest();
});

it('cannot reuse a link once the password is set', function () {
    $user = User::factory()->create();

    $this->get(invitationUrl($user))->assertRedirect(route('login'));
    $this->post(invitationUrl($user, 'invitation.store'), [
        'password' => 'Another123Pass!',
        'password_confirmation' => 'Another123Pass!',
    ])->assertRedirect(route('login'));

    expect(Hash::check('Another123Pass!', $user->refresh()->password))->toBeFalse();
    $this->assertGuest();
});

it('does not let a pending user sign in without a password', function () {
    User::factory()->create(['password' => null, 'email' => 'pending@gmail.com']);

    $this->post(route('login.store'), ['email' => 'pending@gmail.com', 'password' => ''])->assertSessionHasErrors();
    $this->assertGuest();
});

it('embeds the Axis logo in the invitation email so the header image shows in Gmail', function () {
    $user = User::factory()->create(['password' => null]);

    $mail = (new UserInvitationNotification)->toMail($user);
    $email = (new Email)->from('a@example.com')->to('b@example.com')->text('x');

    foreach ($mail->callbacks as $callback) {
        $callback($email);
    }

    $logo = collect($email->getAttachments())->first(fn ($part) => $part->getFilename() === 'axis-logo');

    expect($logo)->not->toBeNull()
        ->and(file_get_contents(resource_path('views/vendor/mail/html/header.blade.php')))->toContain('cid:axis-logo');
});

it('exposes the resend invitation route to the workspace script', function () {
    $this->actingAs(User::factory()->leader()->create());

    $this->get(route('admin.team.index'))->assertOk()->assertSee('team.invitation', false);
});
