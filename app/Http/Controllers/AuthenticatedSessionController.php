<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Support\UserPresence;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the workspace sign-in form.
     */
    public function create(): View
    {
        return view('axis.login');
    }

    /**
     * Authenticate a team member and start a fresh session.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);

        if (! Auth::validate([...$credentials, 'can_login' => true])) {
            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        $member = User::query()->where('email', $credentials['email'])->first();

        // Members who turned on two-factor sign-in finish with a code before a session is created.
        if ($member?->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, $member->id);
            $request->session()->put('two_factor.remember', $request->boolean('remember'));

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($member, $request->boolean('remember'));

        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    /**
     * End the current session and return to sign-in.
     */
    public function destroy(Request $request, UserPresence $presence): RedirectResponse
    {
        $user = $request->user();

        Auth::guard('web')->logout();

        if ($user !== null) {
            $this->recordSignOutPresence($presence, $user);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Remember when the member was last active. Presence is cosmetic, so a failure here
     * (for example a missing sessions or cache table) is reported but never blocks sign-out.
     */
    private function recordSignOutPresence(UserPresence $presence, User $user): void
    {
        try {
            $lastActivity = $user->sessions()->max('last_activity');

            if ($lastActivity !== null) {
                $presence->recordSignOut($user, (int) $lastActivity);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
