<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class TwoFactorChallengeController extends Controller
{
    public const SESSION_KEY = 'two_factor.user_id';

    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has(self::SESSION_KEY)) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    /**
     * Finish signing in with an authenticator code, or with one of the single-use recovery codes.
     */
    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $userId = $request->session()->get(self::SESSION_KEY);
        $user = $userId ? User::query()->find($userId) : null;

        if ($user === null || ! $user->hasTwoFactorEnabled() || ! $user->can_login) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('login');
        }

        $request->validate(['code' => ['required', 'string', 'max:64']]);
        $input = trim((string) $request->input('code'));

        $valid = $twoFactor->verify($user->two_factor_secret, $input) || $this->useRecoveryCode($user, $input);

        if (! $valid) {
            throw ValidationException::withMessages(['code' => 'That code is not correct.']);
        }

        $remember = (bool) $request->session()->pull('two_factor.remember', false);
        $request->session()->forget(self::SESSION_KEY);
        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    private function useRecoveryCode(User $user, string $input): bool
    {
        $codes = json_decode((string) $user->two_factor_recovery_codes, true) ?: [];
        $input = strtolower($input);

        foreach ($codes as $index => $code) {
            if (hash_equals((string) $code, $input)) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => json_encode(array_values($codes))])->save();

                return true;
            }
        }

        return false;
    }
}
