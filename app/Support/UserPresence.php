<?php

namespace App\Support;

use App\Enums\UserPresence as PresenceState;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Derives lightweight presence from session activity and sign-out history.
 */
class UserPresence
{
    /** A member is online while any session was active in the last five minutes. */
    private const ONLINE_MINUTES = 5;

    /** A member is recently active for up to 30 minutes after their last request. */
    private const RECENTLY_MINUTES = 30;

    /** Sign-out clears the session row, so retain its last activity briefly. */
    private const LAST_SEEN_CACHE_KEY = 'axis.presence.last-seen.%d';

    /**
     * Attach a transient presence value to each user for resource serialization.
     *
     * @param  Collection<int, User>  $users
     */
    public function applyToUsers(Collection $users): void
    {
        $userIds = $users->pluck('id')->all();
        $lastActivityByUser = User::query()
            ->join('sessions', 'sessions.user_id', '=', 'users.id')
            ->whereIn('users.id', $userIds)
            ->selectRaw('users.id AS user_id, MAX(sessions.last_activity) AS last_activity')
            ->groupBy('users.id')
            ->pluck('last_activity', 'user_id');
        $cachedLastSeen = Cache::many(array_map(
            fn (int $userId): string => $this->lastSeenKey($userId),
            $userIds,
        ));

        foreach ($users as $user) {
            $user->setAttribute('presence', $this->presenceFor(
                $lastActivityByUser->get($user->id),
                $cachedLastSeen[$this->lastSeenKey($user->id)] ?? null,
            ));
        }
    }

    /**
     * @param  array{state: string, label: string, lastSeenAt: string|null}  $presence
     * @return array{state: string, label: string, lastSeenAt: string|null}
     */
    public function forUser(User $user, ?array $presence = null): array
    {
        if ($presence !== null) {
            return $presence;
        }

        return $this->presenceFor(
            $user->sessions()->max('last_activity'),
            Cache::get($this->lastSeenKey($user->id)),
        );
    }

    /**
     * Keep a short-lived last-seen value so a signed-out member briefly shows as recently active.
     */
    public function recordSignOut(User $user, ?int $lastActivity): void
    {
        if ($lastActivity === null) {
            return;
        }

        $expiresAt = CarbonImmutable::createFromTimestamp($lastActivity)
            ->addMinutes(self::RECENTLY_MINUTES);

        if ($expiresAt->lessThanOrEqualTo(CarbonImmutable::now())) {
            return;
        }

        Cache::put($this->lastSeenKey($user->id), [
            'lastActivity' => $lastActivity,
            'signedOut' => true,
        ], $expiresAt);
    }

    /**
     * @return array{state: string, label: string, lastSeenAt: string|null}
     */
    public function makeState(?int $lastActivity, ?CarbonImmutable $now = null, bool $signedOut = false): array
    {
        $now = $now ?? CarbonImmutable::now();
        $lastSeenAt = $lastActivity === null ? null : CarbonImmutable::createFromTimestamp($lastActivity);

        if ($lastSeenAt === null || $lastSeenAt->lessThanOrEqualTo($now->subMinutes(self::RECENTLY_MINUTES))) {
            return [
                'state' => PresenceState::Offline->value,
                'label' => 'offline',
                'lastSeenAt' => $lastSeenAt?->toIso8601String(),
            ];
        }

        if (! $signedOut && $lastSeenAt->greaterThan($now->subMinutes(self::ONLINE_MINUTES))) {
            return [
                'state' => PresenceState::Online->value,
                'label' => 'online',
                'lastSeenAt' => $lastSeenAt->toIso8601String(),
            ];
        }

        return [
            'state' => PresenceState::Away->value,
            'label' => 'Last seen recently',
            'lastSeenAt' => $lastSeenAt->toIso8601String(),
        ];
    }

    /**
     * @return array{state: string, label: string, lastSeenAt: string|null}
     */
    private function presenceFor(int|string|null $sessionActivity, mixed $cachedLastSeen): array
    {
        $liveActivity = $this->toTimestamp($sessionActivity);
        $cached = $this->cachedLastSeen($cachedLastSeen);

        if ($cached === null) {
            return $this->makeState($liveActivity);
        }

        if ($liveActivity !== null && $liveActivity > $cached['lastActivity']) {
            return $this->makeState($liveActivity);
        }

        return $this->makeState($cached['lastActivity'], null, $cached['signedOut']);
    }

    /**
     * @return array{lastActivity: int, signedOut: bool}|null
     */
    private function cachedLastSeen(mixed $value): ?array
    {
        if (! is_array($value) || ! array_key_exists('lastActivity', $value)) {
            return null;
        }

        return [
            'lastActivity' => (int) $value['lastActivity'],
            'signedOut' => (bool) ($value['signedOut'] ?? false),
        ];
    }

    private function toTimestamp(int|string|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function lastSeenKey(int $userId): string
    {
        return sprintf(self::LAST_SEEN_CACHE_KEY, $userId);
    }
}
