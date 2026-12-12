<?php

use App\Enums\RecordShareAbility;
use App\Enums\WorkspaceRole;
use App\Enums\WorkStatus;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\RecordShare;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\SalesAccessSeeder;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

describe('store', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->leader()->create());
    });

    it('creates a module at the top of the custom order with the next code and no tasks', function () {
        $this->freezeTime();
        $kong = User::factory()->leader()->create(['name' => 'Kong Rathana']);
        $this->actingAs($kong);
        $existing = Module::factory()->create(['code' => 'PROJ-1888', 'sort_order' => 1]);
        $project = Project::factory()->create(['name' => 'EOT Axis']);
        User::factory()->create(['name' => 'Ti Tong']);

        $response = $this->postJson(route('admin.api.modules.store'), [
            'project_id' => $project->id,
            'name' => 'Axis Payroll',
            'customer_name' => 'Ms. Dara',
            'manager_name' => 'Ti Tong',
            'deadline' => now()->addDays(10)->toDateString(),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'PROJ-1889')
            ->assertJsonPath('data.sortOrder', 1)
            ->assertJsonPath('data.projBadge', 'A')
            ->assertJsonPath('data.custBadge', 'M')
            ->assertJsonPath('data.team', ['Ti Tong', 'Kong Rathana'])
            ->assertJsonPath('data.overdue', '10 days remaining')
            ->assertJsonPath('data.tasks', [])
            ->assertJsonPath('data.projectId', $project->id)
            ->assertJsonPath('data.customer', 'Ms. Dara')
            ->assertJsonPath('data.customerSub', '(Axis Client)')
            ->assertJsonPath('data.product', 'Axis Core Suite')
            ->assertJsonPath('data.manager', 'Ti Tong')
            ->assertJsonPath('data.status', 'Processing');

        $module = Module::firstWhere('code', 'PROJ-1889');
        expect($module->project_id)->toBe($project->id)
            ->and($module->sort_order)->toBe(1)
            ->and($existing->fresh()->sort_order)->toBe(2)
            ->and($module->status)->toBe(WorkStatus::Processing)
            ->and($module->tasks()->count())->toBe(0);
    });

    it('shows a newly created module first in the workspace module list', function () {
        $project = Project::factory()->create();
        $zeta = Module::factory()->create(['code' => 'PROJ-1887', 'name' => 'Zeta Module', 'sort_order' => 1]);
        $alpha = Module::factory()->create(['code' => 'PROJ-1888', 'name' => 'Alpha Module', 'sort_order' => 2]);

        $createdId = $this->postJson(route('admin.api.modules.store'), [
            'project_id' => $project->id,
            'name' => 'Axis Payroll',
            'customer_name' => 'Ms. Dara',
            'manager_name' => 'Ti Tong',
            'deadline' => now()->addDays(10)->toDateString(),
        ])->assertCreated()->json('data.id');

        $bootstrap = $this->get(route('admin.dashboard'))->viewData('bootstrap');
        $moduleData = collect($bootstrap['projects']);

        expect($moduleData->pluck('id')->all())->toBe([$createdId, $zeta->id, $alpha->id])
            ->and($moduleData->pluck('sortOrder')->all())->toBe([1, 2, 3]);
    });

    it('stores the module description and start date', function () {
        $project = Project::factory()->create();

        $this->postJson(route('admin.api.modules.store'), [
            'project_id' => $project->id,
            'name' => 'Axis Commerce',
            'description' => 'Online ordering',
            'customer_name' => 'Ms. Dara',
            'manager_name' => 'Ti Tong',
            'start_date' => '2026-12-01',
            'deadline' => '2027-03-01',
        ])
            ->assertCreated()
            ->assertJsonPath('data.description', 'Online ordering')
            ->assertJsonPath('data.startDate', '2026-12-01');
    });

    it('returns 422 when the deadline is before the default start date', function () {
        $this->freezeTime();
        $project = Project::factory()->create();

        $this->postJson(route('admin.api.modules.store'), [
            'project_id' => $project->id,
            'name' => 'Axis Payroll',
            'customer_name' => 'Ms. Dara',
            'manager_name' => 'Ti Tong',
            'deadline' => now()->subDay()->toDateString(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deadline');

        expect(Module::count())->toBe(0);
    });

    it('returns 422 when the required module fields are missing', function () {
        $this->postJson(route('admin.api.modules.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['project_id', 'name', 'customer_name', 'manager_name', 'deadline']);

        expect(Module::count())->toBe(0);
    });

    it('forbids a plain member from creating a module', function () {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('admin.api.modules.store'), ['project_id' => Project::factory()->create()->id, 'name' => 'Axis Payroll', 'customer_name' => 'Ms. Dara', 'manager_name' => 'Ti Tong', 'deadline' => now()->addDays(10)->toDateString()])
            ->assertForbidden();

        expect(Module::count())->toBe(0);
    });

    it('lets a non-leader planner create a module and puts them on its team', function () {
        $member = User::factory()->create(['name' => 'Sok Dev']);
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['key' => 'tasks.assign'], ['label' => 'Assign']));
        $member->roles()->attach($role);
        $this->actingAs($member);
        $project = Project::factory()->create();

        $this->postJson(route('admin.api.modules.store'), [
            'project_id' => $project->id,
            'name' => 'Axis Payroll',
            'customer_name' => 'Ms. Dara',
            'manager_name' => 'Ti Tong',
            'deadline' => now()->addDays(10)->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.team', ['Ti Tong', 'Sok Dev']);

        expect(Module::count())->toBe(1);
    });
});

describe('update', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->leader()->create());
    });

    it('updates the project status', function () {
        $module = Module::factory()->create();

        $this->patchJson(route('admin.api.modules.update', $module), ['status' => 'Finished'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Finished');

        expect($module->fresh()->status)->toBe(WorkStatus::Finished);
    });

    it('does not let a non-leader update a module', function () {
        $this->actingAs(User::factory()->create());
        $module = Module::factory()->create(['status' => WorkStatus::Processing]);

        $this->patchJson(route('admin.api.modules.update', $module), ['status' => 'Finished'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only team leaders can change a module status.');

        expect($module->fresh()->status)->toBe(WorkStatus::Processing);
    });

    it('recalculates the overdue label when the deadline moves into the past', function () {
        $this->freezeTime();
        $module = Module::factory()->create();

        $this->patchJson(route('admin.api.modules.update', $module), ['deadline' => now()->subDays(3)->toDateString()])
            ->assertOk()
            ->assertJsonPath('data.overdue', '3 days overdue');
    });

    it('returns 422 when the new deadline is before the module start date', function () {
        $module = Module::factory()->create(['start_date' => '2026-12-01']);

        $this->patchJson(route('admin.api.modules.update', $module), ['deadline' => '2026-11-30'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deadline');
    });

    it('derives the overdue label from the current date rather than a stale snapshot', function () {
        $this->freezeTime();
        $module = Module::factory()->create([
            'deadline' => now()->addDays(4)->toDateString(),
            'overdue_label' => '90 days remaining',
        ]);

        $bootstrap = $this->get(route('admin.dashboard'))->viewData('bootstrap');
        $moduleData = collect($bootstrap['projects'])->firstWhere('id', $module->id);

        expect($moduleData['overdue'])->toBe('4 days remaining');
    });

    it('replaces the team attendees', function () {
        $module = Module::factory()->create(['team_members' => ['Ti Tong']]);

        $this->patchJson(route('admin.api.modules.update', $module), ['team_members' => ['Ti Tong', 'Sopha Eot']])
            ->assertOk();

        expect($module->fresh()->team_members)->toBe(['Ti Tong', 'Sopha Eot']);
    });

    it('updates the name, customer and project, refreshing the list badges', function () {
        $module = Module::factory()->create(['name' => 'Old name', 'customer_name' => 'Old customer']);
        $project = Project::factory()->create(['name' => 'EOT Axis']);

        $this->patchJson(route('admin.api.modules.update', $module), [
            'project_id' => $project->id,
            'name' => 'Spa Booking',
            'customer_name' => 'Ms. Dara',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Spa Booking')
            ->assertJsonPath('data.customer', 'Ms. Dara')
            ->assertJsonPath('data.projectId', $project->id)
            ->assertJsonPath('data.projectName', 'EOT Axis')
            ->assertJsonPath('data.projBadge', 'S')
            ->assertJsonPath('data.custBadge', 'M');
    });

    it('returns 422 for a blank name or customer and an unknown project', function () {
        $module = Module::factory()->create();

        $this->patchJson(route('admin.api.modules.update', $module), ['name' => '', 'customer_name' => '', 'project_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'customer_name', 'project_id']);
    });

    it('returns 422 for an unknown status', function () {
        $module = Module::factory()->create();

        $this->patchJson(route('admin.api.modules.update', $module), ['status' => 'Archived'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    });
});

describe('destroy', function () {
    it('lets a leader delete an empty module', function () {
        $this->actingAs(User::factory()->leader()->create());
        $module = Module::factory()->create();

        $this->deleteJson(route('admin.api.modules.destroy', $module))->assertNoContent();

        $this->assertModelMissing($module);
    });

    it('does not let a non-leader delete a module', function () {
        $this->actingAs(User::factory()->create());
        $module = Module::factory()->create();

        $this->deleteJson(route('admin.api.modules.destroy', $module))
            ->assertForbidden()
            ->assertJsonPath('message', 'Only team leaders can delete modules.');

        $this->assertModelExists($module);
    });

    it('refuses to delete a module that still has tasks', function () {
        $this->actingAs(User::factory()->leader()->create());
        $module = Module::factory()->create();
        ProjectTask::factory()->for($module)->create();

        $this->deleteJson(route('admin.api.modules.destroy', $module))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This module still has tasks. Remove them before deleting it.');

        $this->assertModelExists($module);
        expect($module->tasks()->count())->toBe(1);
    });

    it('deletes a module together with its tasks once the leader confirms', function () {
        $this->actingAs(User::factory()->leader()->create());
        $module = Module::factory()->create();
        $tasks = ProjectTask::factory()->for($module)->count(2)->create();

        $this->deleteJson(route('admin.api.modules.destroy', $module), ['delete_tasks' => true])->assertNoContent();

        $this->assertModelMissing($module);
        $tasks->each(fn (ProjectTask $task) => $this->assertModelMissing($task));
    });
});

describe('reorder', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->leader()->create());
    });

    it('persists the submitted custom order', function () {
        $modules = collect([1, 2, 3])->map(fn (int $order): Module => Module::factory()->create(['sort_order' => $order]));
        $orderedIds = [$modules[2]->id, $modules[0]->id, $modules[1]->id];

        $this->postJson(route('admin.api.modules.reorder'), ['ordered_ids' => $orderedIds])
            ->assertOk()
            ->assertJsonPath('data.0.id', $modules[2]->id)
            ->assertJsonPath('data.0.sortOrder', 1)
            ->assertJsonPath('data.2.id', $modules[1]->id)
            ->assertJsonPath('data.2.sortOrder', 3);

        expect($modules[2]->fresh()->sort_order)->toBe(1)
            ->and($modules[0]->fresh()->sort_order)->toBe(2)
            ->and($modules[1]->fresh()->sort_order)->toBe(3);
    });

    it('does not let a non-leader save module order', function () {
        $member = User::factory()->create(['can_login' => true]);
        $this->actingAs($member);
        $modules = collect([1, 2])->map(fn (int $order): Module => Module::factory()->create(['sort_order' => $order]));

        $this->postJson(route('admin.api.modules.reorder'), ['ordered_ids' => [$modules[1]->id, $modules[0]->id]])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only team leaders can save the module order.');

        expect($modules[0]->fresh()->sort_order)->toBe(1)
            ->and($modules[1]->fresh()->sort_order)->toBe(2);
    });

    it('rejects an incomplete order without changing the saved order', function () {
        $modules = collect([1, 2])->map(fn (int $order): Module => Module::factory()->create(['sort_order' => $order]));

        $this->postJson(route('admin.api.modules.reorder'), ['ordered_ids' => [$modules[0]->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ordered_ids');

        expect($modules[0]->fresh()->sort_order)->toBe(1)
            ->and($modules[1]->fresh()->sort_order)->toBe(2);
    });

    it('rejects duplicate ids', function () {
        $modules = collect([1, 2])->map(fn (int $order): Module => Module::factory()->create(['sort_order' => $order]));

        $this->postJson(route('admin.api.modules.reorder'), ['ordered_ids' => [$modules[0]->id, $modules[0]->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ordered_ids.1');
    });

    it('rejects unknown module ids', function () {
        $module = Module::factory()->create(['sort_order' => 1]);

        $this->postJson(route('admin.api.modules.reorder'), ['ordered_ids' => [$module->id, 999999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ordered_ids.1');
    });
});

describe('reorder access', function () {
    beforeEach(function () {
        $this->seed(SalesAccessSeeder::class);
    });

    $salesPerson = fn (): User => tap(User::factory()->create(), function (User $user): void {
        $user->roles()->attach(Role::query()->where('slug', WorkspaceRole::SalesPerson->value)->firstOrFail());
    });

    it('does not let a Sales Person save module order', function () use ($salesPerson) {
        $sales = $salesPerson();
        $visible = collect([
            Module::factory()->create(['name' => 'Alpha visible', 'sort_order' => 1, 'team_members' => []]),
            Module::factory()->create(['name' => 'Beta visible', 'sort_order' => 2, 'team_members' => []]),
        ]);
        $hidden = Module::factory()->create(['name' => 'Gamma hidden', 'sort_order' => 3, 'team_members' => []]);

        $visible->each(function (Module $module) use ($sales): void {
            RecordShare::factory()->create([
                'shareable_type' => $module->getMorphClass(),
                'shareable_id' => $module->id,
                'user_id' => $sales->id,
                'ability' => RecordShareAbility::View,
            ]);
        });

        $this->actingAs($sales)
            ->postJson(route('admin.api.modules.reorder'), ['ordered_ids' => [$visible[1]->id, $visible[0]->id]])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only team leaders can save the module order.');

        expect($visible[0]->fresh()->sort_order)->toBe(1)
            ->and($visible[1]->fresh()->sort_order)->toBe(2)
            ->and($hidden->fresh()->sort_order)->toBe(3);
    });

    it('does not let a Sales Person save an order that includes a module they cannot see', function () use ($salesPerson) {
        $sales = $salesPerson();
        $visible = Module::factory()->create(['name' => 'Alpha visible', 'sort_order' => 1, 'team_members' => []]);
        $hidden = Module::factory()->create(['name' => 'Gamma hidden', 'sort_order' => 2, 'team_members' => []]);

        RecordShare::factory()->create([
            'shareable_type' => $visible->getMorphClass(),
            'shareable_id' => $visible->id,
            'user_id' => $sales->id,
            'ability' => RecordShareAbility::View,
        ]);

        $this->actingAs($sales)
            ->postJson(route('admin.api.modules.reorder'), ['ordered_ids' => [$hidden->id, $visible->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ordered_ids');

        expect($visible->fresh()->sort_order)->toBe(1)
            ->and($hidden->fresh()->sort_order)->toBe(2);
    });

    it('forbids reordering for a member whose role has no module view permission', function () {
        $role = Role::factory()->create();
        $member = User::factory()->create();
        $member->roles()->attach($role);
        $modules = collect([1, 2])->map(fn (int $order): Module => Module::factory()->create(['sort_order' => $order]));

        $this->actingAs($member)
            ->postJson(route('admin.api.modules.reorder'), ['ordered_ids' => $modules->pluck('id')->all()])
            ->assertForbidden();

        expect($modules[0]->fresh()->sort_order)->toBe(1)
            ->and($modules[1]->fresh()->sort_order)->toBe(2);
    });
});

describe('default product', function () {
    it('keeps a single default product when a new one is created as the default', function () {
        $this->actingAs(User::factory()->leader()->create(['name' => 'Kong Rathana']));
        $previous = Module::factory()->create(['is_default' => true]);

        $this->postJson(route('admin.api.modules.store'), [
            'project_id' => $previous->project_id,
            'name' => 'Axis Payroll',
            'customer_name' => 'Ms. Dara',
            'manager_name' => 'Kong Rathana',
            'deadline' => now()->addDays(10)->toDateString(),
            'is_default' => true,
        ])->assertCreated()->assertJsonPath('data.isDefault', true);

        expect(Module::where('is_default', true)->pluck('name')->all())->toBe(['Axis Payroll']);
    });

    it('moves the default to the product being updated', function () {
        $this->actingAs(User::factory()->leader()->create());
        $previous = Module::factory()->create(['is_default' => true]);
        $module = Module::factory()->create();

        $this->patchJson(route('admin.api.modules.update', $module), ['is_default' => true])
            ->assertOk()
            ->assertJsonPath('data.isDefault', true);

        expect($previous->fresh()->is_default)->toBeFalse()
            ->and($module->fresh()->is_default)->toBeTrue();
    });
});

describe('store with status and team', function () {
    it('saves the chosen status and team along with the lead', function () {
        $this->actingAs(User::factory()->leader()->create(['name' => 'Kong Rathana']));
        $project = Project::factory()->create();

        $this->postJson(route('admin.api.modules.store'), [
            'project_id' => $project->id,
            'name' => 'Axis Payroll',
            'customer_name' => 'Ms. Dara',
            'manager_name' => 'Zhang linghe',
            'status' => WorkStatus::NotStarted->value,
            'team_members' => ['Wonyoung', 'Sombath Sopha'],
            'deadline' => now()->addDays(10)->toDateString(),
        ])->assertCreated()
            ->assertJsonPath('data.status', WorkStatus::NotStarted->value);

        $module = Module::where('name', 'Axis Payroll')->firstOrFail();
        expect($module->team_members)->toContain('Zhang linghe', 'Wonyoung', 'Sombath Sopha');
    });
});
