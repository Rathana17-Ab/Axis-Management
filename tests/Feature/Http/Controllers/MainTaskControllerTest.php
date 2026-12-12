<?php

use App\Models\MainTask;
use App\Models\Module;
use App\Models\Permission;
use App\Models\ProjectTask;
use App\Models\Role;
use App\Models\TaskIssueNote;
use App\Models\User;

describe('store', function () {
    it('creates a main task under the chosen product', function () {
        $this->actingAs(User::factory()->leader()->create());
        $product = Module::factory()->create();

        $this->postJson(route('admin.api.main-tasks.store'), [
            'name' => 'Laravel System',
            'product_ids' => [$product->id],
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Laravel System')
            ->assertJsonPath('data.productIds', [$product->id]);

        expect(MainTask::where('module_id', $product->id)->count())->toBe(1);
    });

    it('lets one product hold many main tasks', function () {
        $this->actingAs(User::factory()->leader()->create());
        $product = Module::factory()->create();

        foreach (['Laravel System', 'Video record'] as $name) {
            $this->postJson(route('admin.api.main-tasks.store'), ['name' => $name, 'product_ids' => [$product->id]])
                ->assertCreated();
        }

        expect(MainTask::where('module_id', $product->id)->pluck('name')->all())->toEqualCanonicalizing(['Laravel System', 'Video record']);
    });

    it('accepts at most one product', function () {
        $this->actingAs(User::factory()->leader()->create());
        $products = Module::factory()->count(2)->create();

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'X', 'product_ids' => $products->pluck('id')->all()])
            ->assertUnprocessable()->assertJsonValidationErrors(['product_ids']);
    });

    it('requires a product', function () {
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app'])
            ->assertUnprocessable()->assertJsonValidationErrors(['product_ids']);

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app', 'product_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['product_ids']);
    });

    it('allows a name that another main task already has', function () {
        $this->actingAs(User::factory()->leader()->create());
        MainTask::factory()->create(['name' => 'Mobile app']);

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app', 'product_ids' => [Module::factory()->create()->id]])->assertCreated();

        expect(MainTask::where('name', 'Mobile app')->count())->toBe(2);
    });

    it('requires a name and existing products', function () {
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app', 'product_ids' => [999999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['product_ids.0']);

        $this->postJson(route('admin.api.main-tasks.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    });

    it('lets a member add a main task', function () {
        $this->actingAs(User::factory()->create());
        $product = Module::factory()->create();

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app', 'product_ids' => [$product->id]])
            ->assertCreated();

        expect(MainTask::where('module_id', $product->id)->count())->toBe(1);
    });
});

describe('update', function () {
    it('renames a main task and moves it to another product', function () {
        $this->actingAs(User::factory()->leader()->create());
        $mainTask = MainTask::factory()->create(['name' => 'Mobile app']);
        $old = Module::factory()->create();
        $mainTask->update(['module_id' => $old->id]);
        $new = Module::factory()->create();

        $this->patchJson(route('admin.api.main-tasks.update', $mainTask), [
            'name' => 'Mobile apps',
            'product_ids' => [$new->id],
        ])->assertOk()->assertJsonPath('data.name', 'Mobile apps')->assertJsonPath('data.productIds', [$new->id]);

        expect($mainTask->fresh()->module_id)->toBe($new->id);
    });

    it('moves the tasks of a main task along with it to the new product', function () {
        $this->actingAs(User::factory()->leader()->create());
        $old = Module::factory()->create();
        $new = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $old->id]);
        $task = ProjectTask::factory()->create(['module_id' => $old->id, 'main_task_id' => $mainTask->id]);

        $this->patchJson(route('admin.api.main-tasks.update', $mainTask), ['product_ids' => [$new->id]])->assertOk();

        expect($task->fresh()->module_id)->toBe($new->id);
    });

    it('refuses to create a task without a main task', function () {
        expect(fn () => ProjectTask::factory()->create(['main_task_id' => null]))
            ->toThrow(InvalidArgumentException::class);
    });

    it('allows renaming to a name another main task already has', function () {
        $this->actingAs(User::factory()->leader()->create());
        $mainTask = MainTask::factory()->create(['name' => 'Mobile app']);
        MainTask::factory()->create(['name' => 'Video record']);

        $this->patchJson(route('admin.api.main-tasks.update', $mainTask), ['name' => 'Video record'])
            ->assertOk()->assertJsonPath('data.name', 'Video record');
    });

    it('does not let a main task be left without a product', function () {
        $this->actingAs(User::factory()->leader()->create());
        $mainTask = MainTask::factory()->create();

        $this->patchJson(route('admin.api.main-tasks.update', $mainTask), ['product_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['product_ids']);
    });

    it('lets a member edit a main task', function () {
        $this->actingAs(User::factory()->create());

        $this->patchJson(route('admin.api.main-tasks.update', MainTask::factory()->create()), ['name' => 'X'])
            ->assertOk()->assertJsonPath('data.name', 'X');
    });
});

describe('destroy', function () {
    it('deletes the main task and keeps its products', function () {
        $this->actingAs(User::factory()->leader()->create());
        $mainTask = MainTask::factory()->create();
        $product = Module::factory()->create();
        $mainTask->update(['module_id' => $product->id]);

        $this->deleteJson(route('admin.api.main-tasks.destroy', $mainTask))->assertNoContent();

        expect(MainTask::count())->toBe(0)
            ->and($product->fresh())->not->toBeNull();
    });

    it('lets a member delete a main task', function () {
        $this->actingAs(User::factory()->create());
        $mainTask = MainTask::factory()->create();

        $this->deleteJson(route('admin.api.main-tasks.destroy', $mainTask))->assertNoContent();

        expect(MainTask::find($mainTask->id))->toBeNull();
    });
});

describe('assignment', function () {
    it('saves who the main task is assigned to and by, and can change them', function () {
        $leader = User::factory()->leader()->create(['name' => 'Kong Rathana']);
        $worker = User::factory()->create(['name' => 'Wonyoung']);
        $other = User::factory()->create(['name' => 'Sombath Sopha']);
        $this->actingAs($leader);

        $id = $this->postJson(route('admin.api.main-tasks.store'), [
            'name' => 'Mobile app',
            'product_ids' => [Module::factory()->create()->id],
            'assigned_to_id' => $worker->id,
            'assigned_by_id' => $leader->id,
        ])->assertCreated()
            ->assertJsonPath('data.assignedTo', 'Wonyoung')
            ->assertJsonPath('data.assignedBy', 'Kong Rathana')
            ->json('data.id');

        $this->patchJson(route('admin.api.main-tasks.update', $id), ['assigned_to_id' => $other->id])
            ->assertOk()
            ->assertJsonPath('data.assignedTo', 'Sombath Sopha')
            ->assertJsonPath('data.assignedBy', 'Kong Rathana');

        $this->patchJson(route('admin.api.main-tasks.update', $id), ['assigned_to_id' => null])
            ->assertOk()->assertJsonPath('data.assignedTo', null);
    });

    it('rejects a user that does not exist', function () {
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app', 'product_ids' => [Module::factory()->create()->id], 'assigned_to_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors(['assigned_to_id']);
    });
});

describe('independent tasks', function () {
    it('keeps a task with the main task it was created in', function () {
        $this->actingAs(User::factory()->leader()->create());
        $product = Module::factory()->create();
        $first = MainTask::factory()->create(['module_id' => $product->id]);
        $second = MainTask::factory()->create(['module_id' => $product->id]);
        $worker = User::factory()->create();

        $this->postJson(route('admin.api.tasks.store', $product), [
            'name' => 'Only for the first',
            'emp_id' => $worker->id,
            'main_task_id' => $first->id,
        ])->assertCreated()->assertJsonPath('data.mainTaskId', $first->id);

        expect($first->tasks()->count())->toBe(1)
            ->and($second->tasks()->count())->toBe(0);
    });

    it('deletes the tasks of a main task with it and leaves other tasks alone', function () {
        $this->actingAs(User::factory()->leader()->create());
        $mainTask = MainTask::factory()->create();
        $other = MainTask::factory()->create();
        $task = ProjectTask::factory()->create(['main_task_id' => $mainTask->id]);
        TaskIssueNote::factory()->create(['project_task_id' => $task->id]);
        $kept = ProjectTask::factory()->create(['main_task_id' => $other->id]);

        $this->deleteJson(route('admin.api.main-tasks.destroy', $mainTask))->assertNoContent();

        expect(ProjectTask::find($task->id))->toBeNull()
            ->and(TaskIssueNote::count())->toBe(0)
            ->and(ProjectTask::find($kept->id))->not->toBeNull();
    });
});

describe('details', function () {
    it('saves description, dates, status and priority and can change them', function () {
        $this->actingAs(User::factory()->leader()->create());

        $id = $this->postJson(route('admin.api.main-tasks.store'), [
            'name' => 'Mobile app',
            'product_ids' => [Module::factory()->create()->id],
            'description' => 'Everything for the mobile release',
            'start_date' => '2026-12-01',
            'deadline' => '2027-01-31',
            'status' => 'Processing',
            'priority' => 'High',
        ])->assertCreated()
            ->assertJsonPath('data.description', 'Everything for the mobile release')
            ->assertJsonPath('data.startDate', '2026-12-01')
            ->assertJsonPath('data.deadline', '2027-01-31')
            ->assertJsonPath('data.status', 'Processing')
            ->assertJsonPath('data.priority', 'High')
            ->json('data.id');

        $this->patchJson(route('admin.api.main-tasks.update', $id), ['status' => 'Finished', 'priority' => 'Low'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Finished')
            ->assertJsonPath('data.priority', 'Low')
            ->assertJsonPath('data.deadline', '2027-01-31');
    });

    it('defaults to not yet started with medium priority', function () {
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.main-tasks.store'), ['name' => 'Mobile app', 'product_ids' => [Module::factory()->create()->id]])
            ->assertCreated()
            ->assertJsonPath('data.status', 'Not yet started')
            ->assertJsonPath('data.priority', 'Medium');
    });

    it('rejects a deadline before the start date and unknown values', function () {
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.main-tasks.store'), [
            'name' => 'Mobile app',
            'product_ids' => [Module::factory()->create()->id],
            'start_date' => '2026-12-10',
            'deadline' => '2026-12-01',
            'status' => 'Nope',
            'priority' => 'Urgent',
        ])->assertUnprocessable()->assertJsonValidationErrors(['deadline', 'status', 'priority']);
    });
});

describe('import into a main task', function () {
    it('keeps imported tasks inside the main task and refuses another product main task', function () {
        $leader = User::factory()->leader()->create(['name' => 'Zhang linghe']);
        $this->actingAs($leader);
        $product = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $product->id]);
        $elsewhere = MainTask::factory()->create(['module_id' => Module::factory()->create()->id]);
        $rows = [['name' => 'Imported task', 'assignee_email' => 'Zhang linghe']];

        $this->postJson(route('admin.api.tasks.import', $product), ['rows' => $rows, 'main_task_id' => $mainTask->id])
            ->assertCreated()
            ->assertJsonPath('data.0.mainTaskId', $mainTask->id);

        expect($mainTask->tasks()->count())->toBe(1);

        $this->postJson(route('admin.api.tasks.import', $product), ['rows' => $rows, 'main_task_id' => $elsewhere->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['main_task_id']);
    });
});

it('lets a member with the assign tasks permission change any field of a main task', function () {
    $planner = User::factory()->create();
    $role = Role::factory()->create();
    $role->permissions()->attach(Permission::query()->firstOrCreate(['key' => 'tasks.assign'], ['label' => 'Assign']));
    $planner->roles()->attach($role);
    $this->actingAs($planner);
    $mainTask = MainTask::factory()->create();

    $this->patchJson(route('admin.api.main-tasks.update', $mainTask), ['status' => 'Finished', 'priority' => 'Low', 'deadline' => '2027-03-01'])
        ->assertOk()
        ->assertJsonPath('data.priority', 'Low');

    $this->patchJson(route('admin.api.main-tasks.update', $mainTask), ['name' => 'Renamed'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed');
});

it('reports the latest change of a main task or any task in it as its last update', function () {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
    $task = ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id]);
    MainTask::query()->whereKey($mainTask->id)->update(['updated_at' => '2026-12-01 09:00:00']);
    ProjectTask::query()->whereKey($task->id)->update(['updated_at' => '2026-12-11 17:00:00']);

    expect(MainTask::query()->withMax('tasks', 'updated_at')->find($mainTask->id)->lastActivityAt()->toDateTimeString())->toBe('2026-12-11 17:00:00')
        ->and(MainTask::find($mainTask->id)->lastActivityAt()->toDateTimeString())->toBe('2026-12-11 17:00:00');
});
