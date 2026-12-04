<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfileNameController extends Controller
{
    /**
     * Change the signed-in user's own display name. Nothing else about the account changes.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();

        // Stored initials would go on showing the old name, so let them follow the new one.
        $user->update(['name' => trim($validated['name']), 'avatar_initials' => null]);

        return redirect()->route('admin.profile')->with('status', 'Name updated.');
    }
}
