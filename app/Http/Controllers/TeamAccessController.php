<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTeamMemberRequest;
use App\Http\Requests\UpdateTeamMemberLoginRequest;
use App\Http\Requests\UpdateTeamMemberRequest;
use App\Http\Resources\TeamMemberResource;
use App\Models\Department;
use App\Models\Position;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Throwable;

class TeamAccessController extends Controller
{
    /**
     * Add an engineering team member and email them an invitation to choose their own password.
     */
    public function store(StoreTeamMemberRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $member = User::create([
            ...$validated,
            ...$this->directoryAttributes($validated),
            'password' => null,
            'can_login' => true,
        ]);

        return TeamMemberResource::make($member)
            ->additional(['meta' => ['inviteSent' => $this->sendInvitation($member)]])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Send the invitation email again to a member who has not accepted yet.
     */
    public function resendInvitation(User $user): JsonResponse
    {
        if (! $user->isPendingInvitation()) {
            return response()->json(['message' => "{$user->name} has already set a password."], 422);
        }

        if (! $this->sendInvitation($user)) {
            return response()->json(['message' => 'The invitation email could not be sent. Check the mail settings and try again.'], 502);
        }

        return response()->json(['data' => ['message' => "Invitation sent to {$user->email}."]]);
    }

    /**
     * Email the invitation; a mail failure is reported but never loses the new member.
     */
    private function sendInvitation(User $member): bool
    {
        try {
            $member->notify(new UserInvitationNotification);

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * Update an employee's department, position, description or active/inactive status.
     */
    public function update(UpdateTeamMemberRequest $request, User $user): TeamMemberResource
    {
        $validated = $request->validated();

        $user->update([...$validated, ...$this->directoryAttributes($validated)]);

        return TeamMemberResource::make($user);
    }

    /**
     * Enable or lock a team member's login access.
     */
    public function toggleLogin(User $user): TeamMemberResource
    {
        $user->update(['can_login' => ! $user->can_login]);

        return TeamMemberResource::make($user);
    }

    /**
     * Remove a person from the team directory.
     */
    public function destroy(User $user): JsonResponse
    {
        if (Auth::id() === $user->id) {
            return response()->json([
                'message' => 'You cannot remove the account you are signed in as.',
            ], 409);
        }

        $name = $user->name;
        $departmentId = $user->department_id;
        $positionId = $user->position_id;

        $user->delete();

        return response()->json([
            'data' => [
                'message' => "Removed {$name} from the team.",
                'departmentId' => $departmentId,
                'positionId' => $positionId,
            ],
        ]);
    }

    /**
     * Create or replace a member's password without ever returning it.
     */
    public function resetPassword(UpdateTeamMemberLoginRequest $request, User $user): JsonResponse
    {
        $validated = $request->validated();

        $user->update([
            'email' => $validated['email'] ?? $user->email,
            'password' => $validated['password'],
            'can_login' => true,
        ]);

        return response()->json([
            'data' => [
                'message' => "Sign-in details saved for {$user->name}.",
                'username' => $user->email,
                'active' => $user->can_login,
            ],
        ]);
    }

    /**
     * Resolve directory selections into both the new links and the legacy columns
     * that still drive task assignment and task pickers.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function directoryAttributes(array $validated): array
    {
        $attributes = [];

        if (array_key_exists('department_id', $validated)) {
            $department = Department::query()->find($validated['department_id']);
            $attributes['department_id'] = $department?->id;

            if ($department !== null) {
                $attributes['department'] = $department->name;
            }
        } elseif (array_key_exists('department', $validated)) {
            $attributes['department'] = $validated['department'];
            $departmentId = Department::query()->where('name', $validated['department'])->value('id');

            if ($departmentId !== null) {
                $attributes['department_id'] = $departmentId;
            }
        }

        if (array_key_exists('position_id', $validated)) {
            $position = Position::query()->find($validated['position_id']);
            $attributes['position_id'] = $position?->id;

            if ($position !== null) {
                $attributes['position'] = $position->legacyPosition();
            }
        } elseif (array_key_exists('position', $validated)) {
            $attributes['position'] = $validated['position'];
            $positionId = Position::query()->where('code', $validated['position'])->value('id');

            if ($positionId !== null) {
                $attributes['position_id'] = $positionId;
            }
        }

        return $attributes;
    }
}
