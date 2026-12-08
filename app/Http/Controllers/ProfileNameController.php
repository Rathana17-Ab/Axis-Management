<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfileNameController extends Controller
{
    /**
     * Change the signed-in user's own name, job title and description. Email, department,
     * position and sign-in access stay admin-managed and are never read from the request.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $changes = ['name' => trim($validated['name'])];

        foreach (['job_title', 'description'] as $field) {
            if (array_key_exists($field, $validated)) {
                $changes[$field] = filled($validated[$field]) ? trim($validated[$field]) : null;
            }
        }

        // Stored initials would go on showing the old name, so let them follow the new one.
        $user->update($changes + ['avatar_initials' => null]);

        return redirect()->route('admin.profile')->with('status', 'Profile updated.');
    }
}
