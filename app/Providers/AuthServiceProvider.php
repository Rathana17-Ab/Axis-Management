<?php

namespace App\Providers;

use App\Enums\RecordShareAbility;
use App\Enums\WorkspacePermission;
use App\Http\Controllers\Controller;
use App\Models\CtoReport;
use App\Models\Module;
use App\Models\ProjectTask;
use App\Models\RecordShare;
use App\Models\User;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        foreach (WorkspacePermission::cases() as $permission) {
            Gate::define($permission->value, function (?User $user) use ($permission): bool {
                $user = Controller::currentWorkspaceUser($user);

                return $user !== null
                    && (! $user->hasWorkspaceRole() || $user->hasWorkspacePermission($permission));
            });
        }

        // Legacy users without a workspace role keep the existing open-console behavior.
        Gate::define('view-record', function (?User $user, object $record): bool {
            $user = Controller::currentWorkspaceUser($user);
            if ($user === null) {
                return false;
            }

            if (! $user->hasWorkspaceRole()) {
                return true;
            }

            if ($user->hasWorkspacePermission(WorkspacePermission::RecordsViewAll)) {
                return true;
            }

            return $this->hasViewAccess($user, $record);
        });

        Gate::define('update-record', function (?User $user, object $record): bool {
            $user = Controller::currentWorkspaceUser($user);
            if ($user === null) {
                return false;
            }

            // Reports are open to every member (see update-report); everything else needs planning rights or a task/share of their own.
            if ($record instanceof CtoReport) {
                return ! $user->hasWorkspaceRole() || $user->canAssignTasks() || $this->hasUpdateAccess($user, $record);
            }

            // Tasks are open to every member without an assigned role; a role limits them to its own rights and shares.
            if ($record instanceof ProjectTask && ! $user->hasWorkspaceRole()) {
                return true;
            }

            return $user->canAssignTasks() || $this->hasUpdateAccess($user, $record);
        });

        // Reports are personal records: leaders manage all of them, while other
        // members may change only the reports they filed themselves.
        Gate::define('update-report', function (?User $user, CtoReport $report): bool {
            $user = Controller::currentWorkspaceUser($user);

            return $user !== null && $report->isEditableBy($user);
        });
    }

    /**
     * Whether the user has a share (optionally with a specific ability) for the record.
     */
    private function hasShare(User $user, object $record, ?RecordShareAbility $ability = null): bool
    {
        if (! method_exists($record, 'getMorphClass') || ! isset($record->id)) {
            return false;
        }

        $query = RecordShare::query()
            ->where('user_id', $user->id)
            ->where('shareable_type', $record->getMorphClass())
            ->where('shareable_id', $record->id);

        if ($ability !== null) {
            $query->where('ability', $ability->value);
        }

        return $query->exists();
    }

    /**
     * Shares on a parent record also grant visibility of its children.
     */
    private function hasViewAccess(User $user, object $record): bool
    {
        if ($this->hasShare($user, $record)) {
            return true;
        }

        if ($record instanceof Module) {
            return Module::isVisibleTo($user, $record);
        }

        if ($record instanceof ProjectTask) {
            if ($record->emp_id === $user->id) {
                return true;
            }

            $module = $record->module;
            if ($module === null) {
                return false;
            }

            return in_array($user->name, $module->team_members ?? [], true)
                || $this->hasShare($user, $module)
                || ($module->project !== null && $this->hasShare($user, $module->project));
        }

        return false;
    }

    /**
     * Update access follows the same hierarchy, but requires the update ability.
     * A task's assignee can time-track and update their own task.
     */
    private function hasUpdateAccess(User $user, object $record): bool
    {
        if ($this->hasShare($user, $record, RecordShareAbility::Update)) {
            return true;
        }

        if ($record instanceof ProjectTask && $record->emp_id === $user->id) {
            return true;
        }

        if ($record instanceof Module) {
            return $record->project !== null
                && $this->hasShare($user, $record->project, RecordShareAbility::Update);
        }

        if ($record instanceof ProjectTask) {
            $module = $record->module;
            if ($module === null) {
                return false;
            }

            return $this->hasShare($user, $module, RecordShareAbility::Update)
                || ($module->project !== null && $this->hasShare($user, $module->project, RecordShareAbility::Update));
        }

        return false;
    }
}
