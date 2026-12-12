<?php

use App\Http\Controllers\AuthenticatedSessionController;
use App\Http\Controllers\AxisWorkspaceController;
use App\Http\Controllers\CtoReportController;
use App\Http\Controllers\DailyPlanController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\FeatureUpgradeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MainTaskController;
use App\Http\Controllers\MeetingNoteController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\ProfileNameController;
use App\Http\Controllers\ProfilePasswordController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectTaskController;
use App\Http\Controllers\RecordShareController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TaskIssueNoteController;
use App\Http\Controllers\TeamAccessController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UserRoleController;
use App\Http\Controllers\WorkQueueController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthenticatedSessionController::class, 'create'])
    ->middleware('guest')->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware(['guest', 'throttle:login'])->name('login.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')->name('logout');
// Opening /logout directly (history, autocomplete, a restored tab, the Back button) is a GET;
// send it somewhere useful instead of a 405 error. Signing out itself stays POST-only.
Route::get('/logout', fn () => redirect()->route(auth()->check() ? 'admin.dashboard' : 'login'))
    ->name('logout.redirect');

Route::get('/forgot-password', [PasswordResetController::class, 'showRequestForm'])
    ->middleware('guest')->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'sendResetCode'])
    ->middleware(['guest', 'throttle:password-reset'])->name('password.email');
Route::get('/reset-password', [PasswordResetController::class, 'showResetForm'])
    ->middleware('guest')->name('password.reset');
Route::post('/reset-password/resend', [PasswordResetController::class, 'resendCode'])
    ->middleware(['guest', 'throttle:password-reset'])->name('password.resend');
Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])
    ->middleware(['guest', 'throttle:password-reset'])->name('password.update');

Route::get('/invitation/accept/{user}', [InvitationController::class, 'show'])
    ->middleware(['guest', 'signed', 'throttle:invitation'])->name('invitation.accept');
Route::post('/invitation/accept/{user}', [InvitationController::class, 'store'])
    ->middleware(['guest', 'signed', 'throttle:invitation'])->name('invitation.store');

Route::redirect('/', '/admin/dashboard');

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    // Workspace shell: each URL hydrates the full state and opens the matching page.
    Route::get('/dashboard', [AxisWorkspaceController::class, 'index'])->name('dashboard');
    Route::get('/setup', [AxisWorkspaceController::class, 'index'])->name('setup.index');
    Route::get('/daily-plan', [AxisWorkspaceController::class, 'index'])->name('daily-plan.index');
    Route::get('/meeting-notes', [AxisWorkspaceController::class, 'index'])->name('meeting-notes.index');
    Route::get('/team-plan', [AxisWorkspaceController::class, 'index'])->name('team-plan.index');
    Route::get('/profile', [AxisWorkspaceController::class, 'index'])->name('profile');
    Route::post('/profile/photo', [ProfilePhotoController::class, 'store'])->name('profile.photo.store');
    Route::delete('/profile/photo', [ProfilePhotoController::class, 'destroy'])->name('profile.photo.destroy');
    Route::patch('/profile/name', [ProfileNameController::class, 'update'])->name('profile.name.update');
    Route::patch('/profile/password', [ProfilePasswordController::class, 'update'])->name('profile.password.update');
    Route::get('/project', [AxisWorkspaceController::class, 'index'])->name('projects.index');
    Route::get('/modules', [AxisWorkspaceController::class, 'index'])->name('modules.index');
    Route::get('/module-details/{module}', [AxisWorkspaceController::class, 'showModuleDetails'])->name('modules.details');
    Route::get('/project-task-list/{module}', [AxisWorkspaceController::class, 'showTaskList'])->name('projects.tasks');
    Route::get('/cto-reports', [AxisWorkspaceController::class, 'index'])->name('reports.index');

    // Team remains open as in the original workspace; only the new administration pages are permission-gated.
    Route::get('/user-management', [AxisWorkspaceController::class, 'index'])->name('team.index');
    Route::get('/roles-teams', [AxisWorkspaceController::class, 'index'])
        ->middleware(['workspace.session', 'workspace.can:administration.access'])->name('roles.index');
    Route::get('/work-queues', [AxisWorkspaceController::class, 'index'])
        ->middleware(['workspace.session', 'workspace.can:queues.view_all,queues.view_shared'])->name('work-queues.index');
    Route::get('/record-sharing', [AxisWorkspaceController::class, 'index'])
        ->middleware(['workspace.session', 'workspace.can:records.view_all,records.view_shared'])->name('sharing.index');
    Route::get('/p18', [AxisWorkspaceController::class, 'index'])
        ->middleware(['workspace.session', 'workspace.can:p18.view'])->name('p18.index');

    // JSON endpoints for real-time inline editing & persistence (CSRF-protected via the web group).
    Route::prefix('api')->name('api.')->group(function () {
        Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::patch('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

        Route::post('/main-tasks', [MainTaskController::class, 'store'])->name('main-tasks.store');
        Route::patch('/main-tasks/{mainTask}', [MainTaskController::class, 'update'])->name('main-tasks.update');
        Route::delete('/main-tasks/{mainTask}', [MainTaskController::class, 'destroy'])->name('main-tasks.destroy');

        Route::post('/modules', [ModuleController::class, 'store'])->name('modules.store');
        Route::patch('/modules/{module}', [ModuleController::class, 'update'])->name('modules.update');
        Route::delete('/modules/{module}', [ModuleController::class, 'destroy'])->name('modules.destroy');
        Route::post('/modules/reorder', [ModuleController::class, 'reorder'])->name('modules.reorder');

        Route::post('/modules/{module}/tasks', [ProjectTaskController::class, 'store'])->name('tasks.store');
        Route::post('/modules/{module}/tasks/import-preview', [ProjectTaskController::class, 'previewImport'])->name('tasks.import.preview');
        Route::post('/modules/{module}/tasks/import', [ProjectTaskController::class, 'import'])->name('tasks.import');
        Route::patch('/tasks/{task}', [ProjectTaskController::class, 'update'])->name('tasks.update');
        Route::post('/tasks/{task}/timer/toggle', [ProjectTaskController::class, 'toggleTimer'])->name('tasks.timer.toggle');
        Route::post('/tasks/{task}/timer/reset', [ProjectTaskController::class, 'resetTimer'])->name('tasks.timer.reset');
        Route::delete('/tasks/{task}', [ProjectTaskController::class, 'destroy'])->name('tasks.destroy');

        Route::post('/tasks/{task}/issues', [TaskIssueNoteController::class, 'store'])->name('issues.store');
        Route::patch('/issues/{issue}', [TaskIssueNoteController::class, 'update'])->name('issues.update');
        Route::post('/issues/{issue}/cycle-status', [TaskIssueNoteController::class, 'cycleStatus'])->name('issues.cycle');
        Route::delete('/issues/{issue}', [TaskIssueNoteController::class, 'destroy'])->name('issues.destroy');

        Route::get('/daily-plans/{date}', [DailyPlanController::class, 'show'])->name('daily-plans.show');
        Route::put('/daily-plans/{date}', [DailyPlanController::class, 'update'])->name('daily-plans.update');
        Route::get('/daily-plans/{date}/text', [DailyPlanController::class, 'copyText'])->name('daily-plans.text');
        Route::post('/daily-plans/{date}/team-items', [DailyPlanController::class, 'addToTeam'])->name('daily-plans.team.add');
        Route::delete('/daily-plans/{date}/team-items/{item}', [DailyPlanController::class, 'removeFromTeam'])->name('daily-plans.team.remove');
        Route::post('/daily-plans/{date}/send', [DailyPlanController::class, 'send'])->name('daily-plans.send');

        Route::get('/meeting-notes', [MeetingNoteController::class, 'index'])->name('meeting-notes.list');
        Route::post('/meeting-notes', [MeetingNoteController::class, 'store'])->name('meeting-notes.store');
        Route::patch('/meeting-notes/{meetingNote}', [MeetingNoteController::class, 'update'])->name('meeting-notes.update');
        Route::delete('/meeting-notes/{meetingNote}', [MeetingNoteController::class, 'destroy'])->name('meeting-notes.destroy');
        Route::post('/meeting-notes/{meetingNote}/read', [MeetingNoteController::class, 'read'])->name('meeting-notes.read');

        Route::post('/cto-reports', [CtoReportController::class, 'store'])->name('reports.store');
        Route::get('/cto-reports/{report}', [CtoReportController::class, 'show'])->name('reports.show');
        Route::patch('/cto-reports/{report}', [CtoReportController::class, 'update'])->name('reports.update');
        Route::delete('/cto-reports/{report}', [CtoReportController::class, 'destroy'])->name('reports.destroy');
        Route::post('/cto-reports/{report}/telegram', [CtoReportController::class, 'sendToTelegram'])->name('reports.telegram');

        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::get('/positions', [PositionController::class, 'index'])->name('positions.index');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
        Route::get('/telegram-link', [NotificationController::class, 'telegramStatus'])->name('telegram-link.status');
        Route::post('/telegram-link', [NotificationController::class, 'telegramCode'])->name('telegram-link.code');
        Route::post('/telegram-link/check', [NotificationController::class, 'telegramCheck'])->name('telegram-link.check');
        Route::delete('/telegram-link', [NotificationController::class, 'telegramUnlink'])->name('telegram-link.unlink');
        Route::get('/presence', [AxisWorkspaceController::class, 'presence'])->name('presence.index');

        Route::middleware('team.leader')->group(function () {
            Route::post('/team-members', [TeamAccessController::class, 'store'])->name('team.store');
            Route::patch('/team-members/{user}', [TeamAccessController::class, 'update'])->name('team.update');
            Route::post('/team-members/{user}/invitation', [TeamAccessController::class, 'resendInvitation'])
                ->middleware('throttle:invitation-resend')->name('team.invitation');
            Route::patch('/team-members/{user}/toggle-login', [TeamAccessController::class, 'toggleLogin'])->name('team.toggle-login');
            Route::patch('/team-members/{user}/password', [TeamAccessController::class, 'resetPassword'])->name('team.password');
            Route::delete('/team-members/{user}', [TeamAccessController::class, 'destroy'])->name('team.destroy');

            Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
            Route::patch('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
            Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

            Route::post('/positions', [PositionController::class, 'store'])->name('positions.store');
            Route::patch('/positions/{position}', [PositionController::class, 'update'])->name('positions.update');
            Route::delete('/positions/{position}', [PositionController::class, 'destroy'])->name('positions.destroy');
        });

        Route::patch('/team-members/{user}/roles', [UserRoleController::class, 'update'])
            ->middleware(['workspace.session', 'workspace.can:users.manage'])->name('user-roles.update');

        Route::get('/roles', [RoleController::class, 'index'])
            ->middleware(['workspace.session', 'workspace.can:roles.manage'])->name('roles.index');

        Route::get('/teams', [TeamController::class, 'index'])
            ->middleware(['workspace.session', 'workspace.can:teams.manage'])->name('teams.index');
        Route::post('/teams', [TeamController::class, 'store'])
            ->middleware(['workspace.session', 'workspace.can:teams.manage'])->name('teams.store');
        Route::patch('/teams/{team}', [TeamController::class, 'update'])
            ->middleware(['workspace.session', 'workspace.can:teams.manage'])->name('teams.update');
        Route::patch('/teams/{team}/members', [TeamController::class, 'syncMembers'])
            ->middleware(['workspace.session', 'workspace.can:teams.manage'])->name('teams.members');
        Route::delete('/teams/{team}', [TeamController::class, 'destroy'])
            ->middleware(['workspace.session', 'workspace.can:teams.manage'])->name('teams.destroy');

        Route::get('/work-queues', [WorkQueueController::class, 'index'])
            ->middleware(['workspace.session', 'workspace.can:queues.view_all,queues.view_shared'])->name('work-queues.index');
        Route::post('/work-queues', [WorkQueueController::class, 'store'])
            ->middleware(['workspace.session', 'workspace.can:work_queues.manage'])->name('work-queues.store');
        Route::patch('/work-queues/{workQueue}', [WorkQueueController::class, 'update'])
            ->middleware(['workspace.session', 'workspace.can:work_queues.manage'])->name('work-queues.update');
        Route::patch('/work-queues/{workQueue}/members', [WorkQueueController::class, 'syncMembers'])
            ->middleware(['workspace.session', 'workspace.can:work_queues.manage'])->name('work-queues.members');
        Route::delete('/work-queues/{workQueue}', [WorkQueueController::class, 'destroy'])
            ->middleware(['workspace.session', 'workspace.can:work_queues.manage'])->name('work-queues.destroy');

        Route::get('/record-shares', [RecordShareController::class, 'index'])
            ->middleware(['workspace.session', 'workspace.can:records.view_all,records.view_shared'])->name('record-shares.index');
        Route::post('/record-shares', [RecordShareController::class, 'store'])
            ->middleware(['workspace.session', 'workspace.can:records.manage_all'])->name('record-shares.store');
        Route::delete('/record-shares/{recordShare}', [RecordShareController::class, 'destroy'])
            ->middleware(['workspace.session', 'workspace.can:records.manage_all'])->name('record-shares.destroy');

        Route::get('/feature-upgrades', [FeatureUpgradeController::class, 'index'])
            ->middleware(['workspace.session', 'workspace.can:p18.view'])->name('feature-upgrades.index');
        Route::patch('/feature-upgrades/{featureUpgrade}', [FeatureUpgradeController::class, 'update'])
            ->middleware(['workspace.session', 'workspace.can:p18.manage'])->name('feature-upgrades.update');
    });
});
