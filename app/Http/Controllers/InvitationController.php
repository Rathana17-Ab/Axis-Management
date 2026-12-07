<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class InvitationController extends Controller
{
    /**
     * Show the form where an invited user chooses their password.
     */
    public function show(User $user): View|RedirectResponse
    {
        if (! $user->isPendingInvitation()) {
            return $this->alreadyAccepted();
        }

        return view('auth.accept-invitation', ['user' => $user]);
    }

    /**
     * Save the chosen password, verify the email, and sign the user in.
     */
    public function store(Request $request, User $user): RedirectResponse
    {
        if (! $user->isPendingInvitation()) {
            return $this->alreadyAccepted();
        }

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user->forceFill([
            'password' => $validated['password'],
            'email_verified_at' => now(),
        ])->save();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('admin.dashboard')->with('status', 'Your account is ready. Welcome to Axis Management.');
    }

    /**
     * A link whose password is already set cannot be used again.
     */
    private function alreadyAccepted(): RedirectResponse
    {
        return redirect()->route('login')->with('status', 'This invitation has already been used. Please sign in.');
    }
}
