<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Support\UserPresence;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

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

        if (! Auth::attempt([...$credentials, 'can_login' => true], $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    /**
     * End the current session and return to sign-in.
     */
    public function destroy(Request $request, UserPresence $presence): RedirectResponse
    {
        $user = $request->user();
        $lastActivity = $user?->sessions()->max('last_activity');

        Auth::guard('web')->logout();

        if ($user !== null && $lastActivity !== null) {
            $presence->recordSignOut($user, (int) $lastActivity);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
