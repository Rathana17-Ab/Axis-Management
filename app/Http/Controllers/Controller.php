<?php

namespace App\Http\Controllers;

use App\Enums\WorkspacePermission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    /**
     * The team member operating the workspace: the switched-in session user,
     * or the first member with login access (the prototype "opens immediately").
     */
    protected function actingMember(): ?User
    {
        return static::currentWorkspaceUser();
    }

    /**
     * The member whose permissions apply, including legacy role-less sessions.
     */
    public static function currentWorkspaceUser(?User $fallbackUser = null): ?User
    {
        return $fallbackUser ?? User::currentWorkspaceUser();
    }

    /**
     * Require a workspace permission for role-assigned members.
     */
    protected function authorizeWorkspacePermission(WorkspacePermission $permission): void
    {
        $user = $this->actingMember();

        if ($user === null || ! $user->hasWorkspaceRole()) {
            return;
        }

        Gate::forUser($user)->authorize($permission->value);
    }

    /**
     * Whether the member may arrange the module list in their own browser.
     *
     * This only controls the drag handle and local order. Persisting the shared
     * order is a leader-only action enforced by ModuleController::reorder().
     */
    public static function canReorderModules(?User $user = null): bool
    {
        $user = $user ?? static::currentWorkspaceUser();

        if ($user === null) {
            return false;
        }

        if (! $user->hasWorkspaceRole()) {
            return true;
        }

        return collect([
            WorkspacePermission::RecordsManageAll,
            WorkspacePermission::RecordsViewAll,
            WorkspacePermission::RecordsViewShared,
        ])->contains(fn (WorkspacePermission $permission): bool => $user->hasWorkspacePermission($permission));
    }

    /**
     * Tasks and main tasks are open to every member. Only a member whose assigned role lacks the right to manage records is held back.
     */
    protected function authorizeTaskEditing(): void
    {
        $user = $this->actingMember();

        if ($user !== null && $user->hasWorkspaceRole() && ! $user->canAssignTasks()) {
            abort(403, 'Your role does not allow editing tasks.');
        }
    }

    /**
     * Require the right to plan the work (leaders, or a role with Manage all records / Assign tasks).
     */
    protected function authorizeTaskAssigning(string $message = 'Only leaders, or members allowed to assign tasks, can do this.'): void
    {
        $user = $this->actingMember();

        if ($user === null || ! $user->canAssignTasks()) {
            abort(403, $message);
        }
    }

    /**
     * Require a team-leader position for a privileged workspace action.
     */
    protected function authorizeTeamLeader(string $message = 'Only team leaders can perform this action.'): void
    {
        $user = $this->actingMember();

        if ($user === null || ! $user->isLeader()) {
            abort(403, $message);
        }
    }

    /**
     * Apply a workspace record gate (see AuthServiceProvider).
     */
    protected function authorizeWorkspaceRecord(string $ability, object $record): void
    {
        $user = $this->actingMember();

        if ($user === null) {
            return;
        }

        // The gates decide for role-less members too: they may view everything but only work on their own tasks.
        Gate::forUser($user)->authorize($ability, $record);
    }
}
