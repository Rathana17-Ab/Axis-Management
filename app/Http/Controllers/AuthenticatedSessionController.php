<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Support\UserPresence;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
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

        Auth::login($member, $request->boolean('remember'));

        $this->flagPasswordThatBreaksTheRules($member, $credentials['password']);

        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    /**
     * Accounts created before the password rules existed may still use a weak password. The plain
     * password is only known here, so check it at sign-in and keep a flag that drives the notice.
     */
    private function flagPasswordThatBreaksTheRules(User $member, string $password): void
    {
        $breaksRules = Validator::make(['password' => $password], ['password' => [Password::defaults()]])->fails();

        if ($member->password_needs_update !== $breaksRules) {
            $member->forceFill(['password_needs_update' => $breaksRules])->save();
        }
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
