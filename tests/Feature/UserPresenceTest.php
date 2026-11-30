<?php

use App\Models\User;
use App\Support\UserPresence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('maps session activity to online recently and offline states', function () {
    $presence = app(UserPresence::class);
    $now = CarbonImmutable::parse('2026-11-30 12:00:00');

    expect($presence->makeState($now->subMinutes(2)->timestamp, $now))
        ->toMatchArray(['state' => 'online', 'label' => 'online'])
        ->and($presence->makeState($now->subMinutes(2)->timestamp, $now, true))
        ->toMatchArray(['state' => 'away', 'label' => 'Last seen recently'])
        ->and($presence->makeState($now->subMinutes(12)->timestamp, $now))
        ->toMatchArray(['state' => 'away', 'label' => 'Last seen recently'])
        ->and($presence->makeState($now->subMinutes(45)->timestamp, $now))
        ->toMatchArray(['state' => 'offline', 'label' => 'offline'])
        ->and($presence->makeState(null, $now))
        ->toMatchArray(['state' => 'offline', 'label' => 'offline']);
});

test('returns the current presence of every team member', function () {
    $user = User::factory()->create();
    $recentUser = User::factory()->create();
    $signedOutUser = User::factory()->create();
    $idleUser = User::factory()->create();

    DB::table('sessions')->insert([
        [
            'id' => Str::random(40),
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'axis-test',
            'payload' => '',
            'last_activity' => now()->subMinute()->timestamp,
        ],
        [
            'id' => Str::random(40),
            'user_id' => $recentUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'axis-test',
            'payload' => '',
            'last_activity' => now()->subMinutes(12)->timestamp,
        ],
    ]);

    app(UserPresence::class)->recordSignOut($signedOutUser, now()->subMinutes(2)->timestamp);

    $this->actingAs($user)
        ->get(route('admin.api.presence.index'))
        ->assertOk()
        ->assertJsonPath("presence.{$user->id}.state", 'online')
        ->assertJsonPath("presence.{$user->id}.label", 'online')
        ->assertJsonPath("presence.{$recentUser->id}.state", 'away')
        ->assertJsonPath("presence.{$recentUser->id}.label", 'Last seen recently')
        ->assertJsonPath("presence.{$signedOutUser->id}.state", 'away')
        ->assertJsonPath("presence.{$signedOutUser->id}.label", 'Last seen recently')
        ->assertJsonPath("presence.{$idleUser->id}.state", 'offline')
        ->assertJsonPath("presence.{$idleUser->id}.label", 'offline');
});

test('uses the sign out activity when no live session remains', function () {
    $user = User::factory()->create();
    $lastActivity = now()->subMinutes(2)->timestamp;
    $presence = app(UserPresence::class);

    $presence->recordSignOut($user, $lastActivity);

    expect($presence->forUser($user))
        ->toMatchArray(['state' => 'away', 'label' => 'Last seen recently']);
});

test('hydrates team members with their presence state', function () {
    $user = User::factory()->create();

    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'axis-test',
        'payload' => '',
        'last_activity' => now()->subMinute()->timestamp,
    ]);

    $response = $this->actingAs($user)->get(route('admin.team.index'));

    $response->assertOk()
        ->assertViewHas('bootstrap')
        ->assertSee('axis-presence--online', false);
});
