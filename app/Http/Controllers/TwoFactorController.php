<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TwoFactorController extends Controller
{
    /**
     * Start setup: create a secret that is not active until a code from the app is confirmed.
     */
    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $this->member($request);

        if ($user->hasTwoFactorEnabled()) {
            return back();
        }

        $user->forceFill([
            'two_factor_secret' => $twoFactor->generateSecret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('admin.profile')->with('two_factor_setup', true);
    }

    /**
     * Turn 2FA on once the user proves their authenticator app produces valid codes.
     */
    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $this->member($request);
        $request->validate(['code' => ['required', 'string']]);

        if ($user->two_factor_secret === null || $user->hasTwoFactorEnabled()) {
            return redirect()->route('admin.profile');
        }

        if (! $twoFactor->verify($user->two_factor_secret, (string) $request->input('code'))) {
            return redirect()->route('admin.profile')->with('two_factor_setup', true)
                ->withErrors(['code' => 'That code is not correct. Check the code in your app and try again.'], 'twoFactor');
        }

        $codes = $twoFactor->recoveryCodes();
        $user->forceFill([
            'two_factor_recovery_codes' => json_encode($codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return redirect()->route('admin.profile')
            ->with('status', 'Two-factor authentication is on.')
            ->with('two_factor_recovery_codes', $codes);
    }

    /**
     * Turn 2FA off again; needs the account password.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['password' => ['required', 'string', 'current_password']]);

        $this->member($request)->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('admin.profile')->with('status', 'Two-factor authentication is off.');
    }

    private function member(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
