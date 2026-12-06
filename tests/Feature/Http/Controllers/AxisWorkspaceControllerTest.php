<?php

use App\Enums\WorkspaceRole;
use App\Enums\WorkStatus;
use App\Models\CtoReport;
use App\Models\Module;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\SalesAccessSeeder;

it('opens the workspace on the page matching each admin route', function (string $routeName, string $page) {
    $this->actingAs(User::factory()->create());

    $this->get(route($routeName))
        ->assertOk()
        ->assertViewIs('axis.workspace')
        ->assertViewHas('initialPage', $page)
        ->assertSee('<div id="page-'.$page.'" class="app-page active-page space-y-5">', false)
        ->assertSee('id="header-theme-toggle"', false)
        ->assertDontSee('id="header-typography-btn"', false);
})->with([
    'dashboard' => ['admin.dashboard', 'dashboard'],
    'setup' => ['admin.setup.index', 'setup'],
    'daily plan' => ['admin.daily-plan.index', 'daily-plan'],
    'profile' => ['admin.profile', 'profile'],
    'projects' => ['admin.projects.index', 'projects'],
    'modules' => ['admin.modules.index', 'modules'],
    'cto reports' => ['admin.reports.index', 'reports'],
    'team' => ['admin.team.index', 'team'],
]);

it('shows the combined setup lists and retains team management access', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.setup.index'))
        ->assertOk()
        ->assertSee('id="setup-projects-tbody"', false)
        ->assertSee('id="setup-products-tbody"', false)
        ->assertDontSee('id="setup-tasks-tbody"', false)
        ->assertSee("switchPage('team')", false);
});

it('shows Set Up and Team management as tabs in the same place', function () {
    $this->actingAs(User::factory()->create());

    $response = $this->get(route('admin.team.index'))->assertOk();

    // Both pages render the same tab bar; each marks its own tab as current.
    expect($response->getContent())
        ->toMatch('/id="setup-tab-overview-overview" onclick="switchPage\(\'setup\'\)"\s+aria-current="page"/')
        ->toMatch('/id="setup-tab-overview-team" onclick="switchPage\(\'team\'\)"\s+class=/')
        ->toMatch('/id="setup-tab-team-overview" onclick="switchPage\(\'setup\'\)"\s+class=/')
        ->toMatch('/id="setup-tab-team-team" onclick="switchPage\(\'team\'\)"\s+aria-current="page"/')
        ->not->toContain('team-back-to-setup');
});

it('replaces standalone project menus with Set Up and Daily Plan', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('id="nav-setup"', false)
        ->assertSee('id="nav-daily-plan"', false)
        ->assertDontSee('id="nav-projects"', false)
        ->assertDontSee('id="nav-modules"', false)
        ->assertDontSee('id="nav-task-detail"', false);
});

it('shows the selected-date task schedule on Daily Plan', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.daily-plan.index'))
        ->assertOk()
        ->assertSee('id="daily-plan-date"', false)
        ->assertSee('id="daily-plan-filter-bar"', false)
        ->assertSee('id="dp-flt-search"', false)
        ->assertSee('id="dp-flt-assignee"', false)
        ->assertSee('id="daily-plan-tasks-tbody"', false);
});

it('offers estimated time and an optional issue log in the Add new plan drawer', function () {
    $this->actingAs(User::factory()->leader()->create())
        ->get(route('admin.daily-plan.index'))
        ->assertOk()
        ->assertSee('id="dp-new-est"', false)
        ->assertSee('id="dp-new-issue-enc"', false)
        ->assertSee('id="dp-new-issue-fix"', false)
        ->assertDontSee('Or add existing tasks');
});

it('keeps adding existing tasks to the Daily Plan in its own Add task drawer', function () {
    $this->actingAs(User::factory()->leader()->create())
        ->get(route('admin.daily-plan.index'))
        ->assertOk()
        ->assertSee('id="daily-plan-add-task-btn"', false)
        ->assertSee('id="modal-daily-plan-add-task"', false)
        ->assertSee('id="dp-add-list"', false);
});

it('shows Project as project cards only; the products open on the Products page', function () {
    $this->actingAs(User::factory()->leader()->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('id="dash-groups"', false)
        ->assertDontSee('id="dash-project-view"', false)
        ->assertDontSee('id="dash-modules-cards"', false)
        ->assertDontSee('id="dash-product-select"', false);
});

it('splits the Daily Plan into a Plans list and a Tasks list with a switch', function () {
    $this->actingAs(User::factory()->leader()->create())
        ->get(route('admin.daily-plan.index'))
        ->assertOk()
        ->assertSee('id="dp-view-plans"', false)
        ->assertSee('id="dp-view-tasks"', false)
        ->assertSee('id="daily-plan-plans-tbody"', false)
        ->assertSee('id="daily-plan-tasks-tbody"', false)
        ->assertSee('Assigned by');
});

it('gives only leaders the Daily Plan editor and tells the page whether Telegram is set up', function (bool $isLeader) {
    config(['services.telegram.bot_token' => 'token', 'services.telegram.daily_plan_chat_id' => '-100123']);
    $member = $isLeader ? User::factory()->leader()->create() : User::factory()->create();

    $response = $this->actingAs($member)->get(route('admin.daily-plan.index'))
        ->assertOk()
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['telegramConfigured'] === true);

    $isLeader
        ? $response->assertSee('id="daily-plan-save"', false)->assertSee('id="daily-plan-add-btn"', false)
        : $response->assertDontSee('id="daily-plan-save"', false)->assertDontSee('id="daily-plan-add-btn"', false);
})->with(['leader' => true, 'member' => false]);

it('shows setup create actions only to leaders', function () {
    $this->actingAs(User::factory()->leader()->create());

    $this->get(route('admin.setup.index'))
        ->assertOk()
        ->assertSee('id="setup-create-project"', false)
        ->assertSee('id="setup-create-product"', false)
        ->assertDontSee('id="setup-create-task"', false);
});

it('hides setup create actions from non-leaders', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.setup.index'))
        ->assertOk()
        ->assertDontSee('id="setup-create-project"', false)
        ->assertDontSee('id="setup-create-product"', false)
        ->assertDontSee('id="setup-create-task"', false);
});

it('shows team management controls to a leader', function () {
    $this->actingAs(User::factory()->leader()->create());

    $this->get(route('admin.team.index'))
        ->assertOk()
        ->assertViewHas('canManageTeam', true)
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['canManageTeam'] === true)
        ->assertSee("openModal('modal-team-member')", false)
        ->assertSee("openModal('modal-department-create')", false)
        ->assertSee("openModal('modal-position-create')", false)
        ->assertSee('<th class="py-3 px-3 text-center">Actions</th>', false);
});

it('hides team management controls from a non-leader', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.team.index'))
        ->assertOk()
        ->assertViewHas('canManageTeam', false)
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['canManageTeam'] === false)
        ->assertDontSee("openModal('modal-team-member')", false)
        ->assertDontSee("openModal('modal-department-create')", false)
        ->assertDontSee("openModal('modal-position-create')", false)
        ->assertDontSee('<th class="py-3 px-3 text-center">Actions</th>', false);
});

it('exposes module management to a leader', function () {
    $this->actingAs(User::factory()->leader()->create());

    $this->get(route('admin.modules.index'))
        ->assertOk()
        ->assertViewHas('canManageModules', true)
        ->assertViewHas('bootstrap', function (array $bootstrap): bool {
            return $bootstrap['canManageModules'] === true
                && str_contains($bootstrap['routes']['modules.destroy'] ?? '', 'modules/');
        })
        ->assertSee("openModal('modal-add-project')", false)
        ->assertSee('openProjectEdit(viewingProjectId)', false);
});

it('does not expose module management to a non-leader', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.modules.index'))
        ->assertOk()
        ->assertViewHas('canManageModules', false)
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['canManageModules'] === false)
        ->assertDontSee("openModal('modal-add-project')", false)
        ->assertDontSee('openProjectEdit(viewingProjectId)', false);
});

it('exposes project creation to a leader', function () {
    $this->actingAs(User::factory()->leader()->create());

    $this->get(route('admin.projects.index'))
        ->assertOk()
        ->assertViewHas('canManageProjects', true)
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['canManageProjects'] === true)
        ->assertSee("openModal('drawer-project-create')", false);
});

it('does not expose project creation to a non-leader', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.projects.index'))
        ->assertOk()
        ->assertViewHas('canManageProjects', false)
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['canManageProjects'] === false)
        ->assertDontSee("openModal('drawer-project-create')", false);
});

it('shows the module detail add-task button to a leader', function () {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();

    $this->get(route('admin.modules.details', $module))
        ->assertOk()
        ->assertViewHas('canManageTasks', true)
        ->assertViewHas('canManageModules', true)
        ->assertSee('openAddTaskFor(activeProjectId)', false)
        ->assertSee('openProjectEdit(activeProjectId)', false);
});

it('hides module edit controls from a non-leader on the details page', function () {
    $this->actingAs(User::factory()->create());
    $module = Module::factory()->create();

    $this->get(route('admin.modules.details', $module))
        ->assertOk()
        ->assertViewHas('canManageTasks', false)
        ->assertViewHas('canManageModules', false)
        ->assertDontSee('openAddTaskFor(activeProjectId)', false)
        ->assertDontSee('openProjectEdit(activeProjectId)', false);
});

it('marks only the acting member report as editable in the report list', function () {
    $member = User::factory()->create(['name' => 'Own Reporter']);
    $other = User::factory()->create(['name' => 'Other Reporter']);
    $ownReport = CtoReport::factory()->authoredBy($member)->create();
    $otherReport = CtoReport::factory()->authoredBy($other)->create();

    $flags = fn (array $bootstrap): bool => collect($bootstrap['ctoReports'])
        ->firstWhere('id', $ownReport->id)['canEdit'] === true
        && collect($bootstrap['ctoReports'])
            ->firstWhere('id', $otherReport->id)['canEdit'] === false;

    $this->actingAs($member)
        ->get(route('admin.reports.index'))
        ->assertOk()
        ->assertViewHas('bootstrap', $flags);
});

it('marks every report editable for a leader in the report list', function () {
    $leader = User::factory()->leader()->create(['name' => 'Team Leader']);
    $other = User::factory()->create(['name' => 'Other Reporter']);
    $report = CtoReport::factory()->authoredBy($other)->create();

    $this->actingAs($leader)
        ->get(route('admin.reports.index'))
        ->assertOk()
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => collect($bootstrap['ctoReports'])
            ->firstWhere('id', $report->id)['canEdit'] === true);
});

it('opens the module details page for the requested module', function () {
    $this->actingAs(User::factory()->create());
    $module = Module::factory()->create(['name' => 'Details Module']);
    $report = CtoReport::factory()->create(['module_name' => 'Details Module', 'summary' => 'Weekly verification summary']);

    $this->get(route('admin.modules.details', $module))
        ->assertOk()
        ->assertViewIs('axis.workspace')
        ->assertViewHas('initialPage', 'module-details')
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['activeProjectId'] === $module->id
            && $bootstrap['pageUrls']['module-details'] === '/admin/module-details/__ID__'
            && collect($bootstrap['ctoReports'])->contains(fn (array $data): bool => $data['id'] === $report->id
                && $data['module'] === 'Details Module'
                && $data['summary'] === 'Weekly verification summary'))
        ->assertSee('<div id="page-module-details" class="app-page active-page space-y-5">', false)
        ->assertSee('id="md-reports"', false)
        ->assertSee('id="md-reports-count"', false)
        ->assertSee('id="md-identity-badge"', false)
        ->assertSee('id="md-status-field"', false)
        ->assertSee('id="md-progress"', false)
        ->assertSee('id="md-timeline"', false)
        ->assertSee('id="md-tasks"', false)
        ->assertSee('id="md-issues"', false)
        ->assertSee('id="md-lead"', false)
        ->assertSee('id="md-team"', false)
        ->assertSee('id="md-customer"', false);
});

it('returns 404 for the module details of a missing module', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/module-details/999')->assertNotFound();
});

it('opens the task list detail for the requested project', function () {
    $this->actingAs(User::factory()->create());
    $project = Module::factory()->create();

    $this->get(route('admin.projects.tasks', $project))
        ->assertOk()
        ->assertViewHas('initialPage', 'task-detail')
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['activeProjectId'] === $project->id);
});

it('shows task management controls to a leader', function () {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();

    $this->get(route('admin.projects.tasks', $module))
        ->assertOk()
        ->assertViewHas('canManageTasks', true)
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['canManageTasks'] === true)
        ->assertSee('id="td-actions-header"', false)
        ->assertSee('<th class="py-3 pl-3 pr-8">Notes</th>', false)
        ->assertSee("openModal('modal-create-task')", false);
});

it('hides task management controls from a non-leader', function () {
    $this->actingAs(User::factory()->create());
    $module = Module::factory()->create();

    $this->get(route('admin.projects.tasks', $module))
        ->assertOk()
        ->assertViewHas('canManageTasks', false)
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['canManageTasks'] === false)
        ->assertDontSee('id="td-actions-header"', false)
        ->assertSee('<th class="py-3 pl-3 pr-5">Notes</th>', false)
        ->assertDontSee("openModal('modal-create-task')", false)
        ->assertSee('Review task progress, timing and notes.', false)
        ->assertDontSee('Click any field to change it.', false);
});

it('returns 404 for the task list of a missing project', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/admin/project-task-list/999')->assertNotFound();
});

it('offers every active team member as an assignee and only leaders as assigners in the new task drawer', function () {
    $developer = User::factory()->create(['name' => 'Dev One']);
    $leader = User::factory()->leader()->create(['name' => 'Lead One']);
    $this->actingAs($leader);
    User::factory()->inactive()->create(['name' => 'Former Dev']);

    $response = $this->get(route('admin.projects.index'));

    $response->assertViewHas(
        'assignees',
        fn ($assignees): bool => $assignees->pluck('id')->all() === [$developer->id, $leader->id]
    )->assertViewHas(
        'handlers',
        fn ($handlers): bool => $handlers->all() === ['Dev One', 'Lead One']
    );

    $html = $response->getContent();
    preg_match('/<select id="new-task-handler"[^>]*>(.*?)<\/select>/s', $html, $assignees);
    preg_match('/<select id="new-task-assigned-by"[^>]*>(.*?)<\/select>/s', $html, $assigners);

    expect($assignees[1])
        ->toContain('Dev One')
        ->toContain('Lead One')
        ->not->toContain('Former Dev')
        ->toMatch('/<option value="'.$leader->id.'"[^>]*selected/')
        ->and($assigners[1])
        ->toContain('Lead One')
        ->not->toContain('Dev One')
        ->toMatch('/<option value="'.$leader->id.'"[^>]*selected/');
});

it('renders only the module, project, task and team lists on the dashboard', function () {
    $this->actingAs(User::factory()->create());
    Module::factory()->create(['name' => 'Zeta Module', 'sort_order' => 2]);
    Module::factory()->create(['name' => 'Alpha Module', 'sort_order' => 1]);

    $response = $this->get(route('admin.dashboard'));
    $html = $response->getContent();

    $response->assertOk()
        ->assertDontSee('id="dash-kpi-strip"', false)
        ->assertSee('id="dash-modules-toolbar" class="ent-card flex w-full flex-wrap items-center gap-2 px-3 py-2.5"', false)
        ->assertSee('id="dash-modules-cards" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 p-5"', false)
        ->assertSee('<h2 id="dash-modules-title" class="text-sm font-bold text-white">Modules</h2>', false)
        ->assertSee('id="dash-modules-order"', false)
        ->assertSee('id="dash-module-search"', false)
        ->assertSee('id="dash-module-project-filter"', false)
        ->assertSee('id="dash-module-status-filter"', false)
        ->assertSee('id="dash-modules-count"', false)
        ->assertSee('id="dash-modules-sort-label"', false)
        ->assertSee('Order number')
        ->assertSee('Click a card to open the module details page.')
        ->assertSee('id="dash-project-toolbar"', false)
        ->assertSee('id="dash-project-cards" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 p-5"', false)
        ->assertSee('<h2 id="dash-project-title" class="text-sm font-bold text-white">Project list</h2>', false)
        ->assertSee('id="dash-project-order"', false)
        ->assertSee('id="dash-project-search"', false)
        ->assertSee('id="dash-project-status-filter"', false)
        ->assertSee('id="dash-project-count"', false)
        ->assertSee('id="dash-project-sort-label"', false)
        ->assertSee('Click a card to open the Projects page.')
        ->assertSee('id="dash-task-toolbar"', false)
        ->assertSee('<h2 id="dash-task-title" class="text-sm font-bold text-white">Task list</h2>', false)
        ->assertSee('id="dash-task-cards" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 p-5"', false)
        ->assertSee('id="dash-task-order"', false)
        ->assertSee('id="dash-task-search"', false)
        ->assertSee('id="dash-task-module-filter"', false)
        ->assertSee('id="dash-task-status-filter"', false)
        ->assertSee('id="dash-task-priority-filter"', false)
        ->assertSee('id="dash-task-count"', false)
        ->assertSee('id="dash-task-sort-label"', false)
        ->assertSee('Click a card to open the Tasks page.')
        ->assertSee('id="dash-team-body"', false)
        ->assertSee('Team workload')
        ->assertDontSee('SoundFX', false)
        ->assertDontSee('id="audio-control-wrapper"', false)
        ->assertDontSee('id="modal-sound-lab"', false)
        ->assertDontSee('Sound effects', false)
        ->assertSee('aria-label="Scroll projects right"', false)
        ->assertSee('aria-label="Scroll tasks right"', false)
        ->assertDontSee('aria-label="Scroll modules right"', false)
        ->assertDontSee('id="dash-modules-card"', false);

    expect(strpos($html, 'dash-modules-toolbar'))->toBeLessThan(strpos($html, 'dash-project-toolbar'))
        ->and(strpos($html, 'dash-project-toolbar'))->toBeLessThan(strpos($html, 'dash-task-toolbar'))
        ->and(strpos($html, 'dash-task-toolbar'))->toBeLessThan(strpos($html, 'dash-team-title'));

    $bootstrap = $response->viewData('bootstrap');
    expect(collect($bootstrap['projects'])->pluck('sortOrder')->sort()->values()->all())->toBe([1, 2])
        ->and($bootstrap['axisProjects'])->not->toBeEmpty()
        ->and(collect($bootstrap['axisProjects'])->first())->toHaveKey('moduleCount');
});

it('hydrates running timers with server-accurate elapsed seconds', function () {
    $this->actingAs(User::factory()->create());
    $this->freezeTime();
    $task = ProjectTask::factory()->running()->create(['act_seconds' => 100]);
    $this->travel(90)->seconds();

    $this->get(route('admin.projects.index'))
        ->assertViewHas('bootstrap', function (array $bootstrap) use ($task): bool {
            $projects = json_decode(json_encode($bootstrap['projects']), true);
            $hydrated = collect($projects)->flatMap(fn (array $p): array => $p['tasks'])->firstWhere('id', $task->id);

            return $hydrated['actSeconds'] === 190 && $hydrated['running'] === true;
        });
});

it('escapes user content in the hydrated state so it cannot break out of the script tag', function () {
    $this->actingAs(User::factory()->create());
    Module::factory()->create(['name' => '</script><script>alert(1)</script>']);

    $this->get(route('admin.projects.index'))
        ->assertOk()
        ->assertDontSee('</script><script>alert(1)', false);
});

it('shows the signed-in team member as the acting user', function () {
    User::factory()->create(['name' => 'First Member']);
    $member = User::factory()->create(['name' => 'Switched Member']);

    $this->actingAs($member)
        ->get(route('admin.projects.index'))
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['currentUserId'] === $member->id)
        ->assertSee('Switched Member');
});

it('offers module reordering to a signed-in Sales Person', function () {
    $this->seed(SalesAccessSeeder::class);
    $sales = User::factory()->create();
    $sales->roles()->attach(Role::query()->where('slug', WorkspaceRole::SalesPerson->value)->firstOrFail());

    $this->actingAs($sales)
        ->get(route('admin.modules.index'))
        ->assertOk()
        ->assertViewHas('bootstrap', fn (array $bootstrap): bool => $bootstrap['canReorderModules'] === true
            && $bootstrap['canManageModules'] === false
            && $bootstrap['canManageProjects'] === false);
});

it('renders the top header bar with page title, live save status and reload', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.projects.index'))
        ->assertOk()
        ->assertSee('class="axis-topbar"', false)
        ->assertDontSee('id="header-page-icon"', false)
        ->assertSee('aria-keyshortcuts="Meta+K Control+K"', false)
        ->assertSee('id="header-page-title"', false)
        ->assertSee('id="header-global-search"', false)
        ->assertSee('aria-controls="axis-command-palette"', false)
        ->assertSee('id="axis-command-palette"', false)
        ->assertSee('role="combobox"', false)
        ->assertSee('id="header-sync-pill"', false)
        ->assertSee('aria-label="Reload the latest data"', false)
        ->assertSee('id="header-create-btn"', false)
        ->assertSee('onclick="switchPage(\'profile\')"', false)
        ->assertSee('aria-label="View profile"', false)
        ->assertSee('id="header-profile-btn"', false)
        ->assertSee('aria-haspopup="menu"', false)
        ->assertSee('aria-controls="header-profile-menu"', false)
        ->assertSee('id="header-profile-menu"', false)
        ->assertSee('id="header-profile-sign-out"', false)
        ->assertSee('id="sidebar-profile-btn"', false)
        ->assertSee('aria-controls="sidebar-profile-menu"', false)
        ->assertSee('id="sidebar-profile-menu"', false)
        ->assertSee('id="sidebar-profile-sign-out"', false)
        ->assertDontSee('<form method="POST" action="'.route('logout').'" class="shrink-0">', false)
        ->assertDontSee('<form method="POST" action="'.route('logout').'" class="w-full">', false)
        ->assertDontSee('Switch user');
});

it('requires authentication to open the profile page', function () {
    $this->get(route('admin.profile'))
        ->assertRedirect(route('login'));
});

it('shows profile details, photo upload, password change, and a separate sign-out action', function () {
    $member = User::factory()->create([
        'name' => 'Smith Profile',
        'email' => 'smith.profile@eocambo.dev',
        'job_title' => 'Deployment Lead',
        'description' => 'Handles releases',
        'avatar_path' => 'avatars/profile.png',
    ]);

    $this->actingAs($member)
        ->get(route('admin.profile'))
        ->assertOk()
        ->assertViewHas('initialPage', 'profile')
        ->assertSee('<div id="page-profile" class="app-page active-page space-y-5">', false)
        ->assertSee('Profile photo')
        ->assertSee('id="profile-photo"', false)
        ->assertSee('accept="image/jpeg,image/png,image/webp"', false)
        ->assertSee('>Choose file</label>', false)
        ->assertSee('id="profile-photo-name"', false)
        ->assertSee('No file chosen')
        ->assertSee('storage/avatars/profile.png')
        ->assertSee('Login username')
        ->assertSee('sm•••••@eocambo.dev')
        ->assertSee('Deployment Lead')
        ->assertSee('Handles releases')
        ->assertSee('id="profile-photo-upload"', false)
        ->assertSee("onclick=\"openModal('modal-profile-photo')\"", false)
        ->assertSee('id="modal-profile-photo"', false)
        ->assertSee('aria-label="Close photo preview"', false)
        ->assertSee('Remove photo')
        ->assertSee('Change password')
        ->assertSee('name="current_password"', false)
        ->assertSee('name="password"', false)
        ->assertSee('name="password_confirmation"', false)
        ->assertSee('id="profile-password-update"', false)
        ->assertSee('id="profile-sign-out"', false)
        ->assertSee('action="'.route('logout').'"', false)
        ->assertSee('aria-label="Sign out"', false)
        ->assertDontSee('value="password"', false);
});

it('shows the uploaded photo in the header and sidebar account menus', function () {
    $member = User::factory()->create(['avatar_path' => 'avatars/account-menu.png']);
    $avatarUrl = $member->avatarUrl;

    $this->actingAs($member)
        ->get(route('admin.profile'))
        ->assertOk()
        ->assertSee('<img id="top-avatar" src="'.$avatarUrl.'"', false)
        ->assertSee('<img id="sb-avatar" src="'.$avatarUrl.'"', false)
        ->assertDontSee('<span id="top-avatar"', false)
        ->assertDontSee('<span id="sb-avatar"', false);
});

it('keeps initials in the account menus when no photo is uploaded', function () {
    $member = User::factory()->create(['avatar_path' => null]);

    $this->actingAs($member)
        ->get(route('admin.profile'))
        ->assertOk()
        ->assertSee('<span id="top-avatar"', false)
        ->assertSee('<span id="sb-avatar"', false)
        ->assertDontSee('<img id="top-avatar"', false)
        ->assertDontSee('<img id="sb-avatar"', false)
        ->assertDontSee('id="modal-profile-photo"', false)
        ->assertDontSee("openModal('modal-profile-photo')", false);
});

it('renders a theme menu with Dark, Light, Warm Paper and Light Mint and applies the saved theme before first paint', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.projects.index'))
        ->assertOk()
        ->assertSee('id="header-theme-toggle"', false)
        ->assertSee('onclick="toggleThemeMenu()"', false)
        ->assertSee('id="header-theme-menu"', false)
        ->assertSee('data-theme-option="dark"', false)
        ->assertSee('data-theme-option="light"', false)
        ->assertSee('data-theme-option="paper"', false)
        ->assertSee('data-theme-option="mint"', false)
        ->assertSee('Warm Paper')
        ->assertSee('Light Mint')
        ->assertSee("localStorage.getItem('axis.theme')", false)
        ->assertSee("setAttribute('data-theme', theme)", false);
});

it('does not render the typography inspector', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.projects.index'))
        ->assertOk()
        ->assertSee('id="header-theme-toggle"', false)
        ->assertDontSee('id="header-typography-btn"', false)
        ->assertDontSee('id="axis-typography-popover"', false)
        ->assertDontSee('data-axis-typography-inspector', false)
        ->assertDontSee('Typography inspector')
        ->assertSee('family=Inter:wght@100..900', false);
});

it('shows the live in-progress count in the projects metadata pills', function () {
    $this->actingAs(User::factory()->create());
    Module::factory()->count(2)->create();
    Module::factory()->create(['status' => WorkStatus::Finished]);

    $this->get(route('admin.projects.index'))
        ->assertSee('<span id="meta-active-count">2 active</span>', false);
});

it('shows the task page without the overall summary cards', function () {
    $this->actingAs(User::factory()->create());
    $project = Module::factory()->create();

    $this->get(route('admin.projects.tasks', $project))
        ->assertOk()
        ->assertSee('id="tasks-tbody"', false)
        ->assertDontSee('id="task-kpi-strip"', false)
        ->assertDontSee('Overall progress');
});

it('does not show a fabricated notification count on the header bell', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.projects.index'))
        ->assertOk()
        ->assertSee('aria-label="Reports"', false)
        ->assertDontSee('3 Logs')
        ->assertDontSee('Reports, 3 new');
});

it('fills the projects status banner from live data instead of fixed text', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.projects.index'))
        ->assertOk()
        ->assertSee('id="axis-attention-title"', false)
        ->assertDontSee("Everything's up to date")
        ->assertDontSee('axis-topbar__decor', false);
});

it('lets the new task drawer pick any module, labelled with its project', function () {
    $this->actingAs(User::factory()->create());
    $project = Project::factory()->create(['name' => 'EOT Axis']);
    $sales = Module::factory()->for($project)->create(['code' => 'PROJ-1888', 'name' => 'Axis Sales']);
    Module::factory()->for($project)->create(['code' => 'PROJ-1889', 'name' => 'Axis Hotel Commerce']);

    $this->get(route('admin.projects.tasks', $sales))
        ->assertOk()
        ->assertSee('id="new-task-module"', false)
        ->assertSeeInOrder(['PROJ-1888 — Axis Sales (EOT Axis)', 'PROJ-1889 — Axis Hotel Commerce (EOT Axis)']);
});

it('shows the Add new Main Task button to leaders only', function () {
    $this->actingAs(User::factory()->leader()->create());
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Add new Main Task');

    $this->actingAs(User::factory()->create());
    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('Add new Main Task');
});
