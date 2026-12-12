<?php

use App\Enums\IssueStatus;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\MainTask;
use App\Models\Module;
use App\Models\Permission;
use App\Models\ProjectTask;
use App\Models\Role;
use App\Models\TaskIssueNote;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

beforeEach(function () {
    $this->actingAs(User::factory()->leader()->create());
});

describe('store', function () {
    it('creates a task at the end of the module list', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create(['name' => 'Ti Tong']);
        ProjectTask::factory()->for($module)->create(['sort_order' => 4]);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id,
            'name' => 'Audit Log Export',
            'description' => '*Export audit log',
            'emp_id' => $employee->id,
            'priority' => 'Medium',
            'progress' => 15,
            'est_hours' => 12,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Audit Log Export')
            ->assertJsonPath('data.status', 'Processing')
            ->assertJsonPath('data.estHours', 12);

        expect(ProjectTask::firstWhere('name', 'Audit Log Export')->sort_order)->toBe(5);
    });

    it('creates a task at 0% as not yet started unless a status is chosen', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create();

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id, 'name' => 'Fresh', 'emp_id' => $employee->id])
            ->assertCreated()
            ->assertJsonPath('data.status', 'Not yet started');

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id, 'name' => 'Chosen', 'emp_id' => $employee->id, 'status' => 'Finished'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'Finished')
            ->assertJsonPath('data.progress', 100);
    });

    it('marks a task created at 100% progress as completed', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create(['name' => 'Ti Tong']);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id,
            'name' => 'Done already',
            'emp_id' => $employee->id,
            'progress' => 100,
        ])->assertCreated()->assertJsonPath('data.status', 'Finished');
    });

    it('logs the initial issue against the new task', function (?string $resolution, string $expectedStatus) {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create(['name' => 'Ti Tong']);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id,
            'name' => 'Login',
            'emp_id' => $employee->id,
            'initial_issue' => ['encountered' => 'Safari auto-submits the form', 'resolution' => $resolution],
        ])
            ->assertCreated()
            ->assertJsonPath('data.issues.0.status', $expectedStatus)
            ->assertJsonPath('data.issues.0.author', 'Ti Tong');
    })->with([
        'with a fix' => ['Added type="button"', 'Resolved'],
        'without a fix' => [null, 'Open'],
    ]);

    it('returns 422 when the name and assignee are missing', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create(['name' => 'Ti Tong']);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'emp_id']);
    });

    it('lets a member add a task for themselves', function () {
        $member = User::factory()->create();
        $this->actingAs($member);
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id, 'name' => 'Mine', 'emp_id' => $member->id])
            ->assertCreated();

        expect($module->tasks()->count())->toBe(1);
    });

    it('lets a member create a task for someone else', function () {
        $this->actingAs(User::factory()->create());
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create();

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id, 'name' => 'For a colleague', 'emp_id' => $employee->id])
            ->assertCreated();

        expect($module->tasks()->count())->toBe(1);
    });

    it('lets a member with the assign tasks permission create a task for someone else', function () {
        $planner = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['key' => 'tasks.assign'], ['label' => 'Assign']));
        $planner->roles()->attach($role);
        $this->actingAs($planner);
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id, 'name' => 'Planned', 'emp_id' => User::factory()->create()->id])
            ->assertCreated();
    });
});

describe('import', function () {
    it('imports valid CSV rows into the selected module in file order', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create([
            'name' => 'CSV Developer',
            'email' => 'csv-developer@example.com',
        ]);
        $leader = User::factory()->leader()->create([
            'name' => 'CSV Leader',
            'email' => 'csv-leader@example.com',
        ]);
        ProjectTask::factory()->for($module)->create(['sort_order' => 4]);
        $csv = implode("\r\n", [
            "\xEF\xBB\xBFname,description,assignee_email,assigned_by_email,priority,status,progress,start_date,deadline,est_hours",
            '"Audit, export","Keep ""quoted"" text",CSV-DEVELOPER@example.com,csv-leader@example.com,Medium,Processing,35,2026-12-04,2026-12-15,12',
            'Defaulted task,,csv-developer@example.com,,,,,,,',
        ]);

        $this->post(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('data.0.name', 'Audit, export')
            ->assertJsonPath('data.0.status', 'Processing')
            ->assertJsonPath('data.1.priority', 'High')
            ->assertJsonPath('data.1.status', 'Not yet started');

        $tasks = ProjectTask::query()->where('module_id', $module->id)->orderBy('sort_order')->get();
        $importedTask = $tasks->get(1);
        $defaultedTask = $tasks->get(2);

        expect($tasks->pluck('sort_order')->all())->toBe([4, 5, 6])
            ->and($importedTask->name)->toBe('Audit, export')
            ->and($importedTask->description)->toBe('Keep "quoted" text')
            ->and($importedTask->emp_id)->toBe($employee->id)
            ->and($importedTask->assigned_by_id)->toBe($leader->id)
            ->and($importedTask->priority)->toBe(TaskPriority::Medium)
            ->and($importedTask->status)->toBe(WorkStatus::Processing)
            ->and($importedTask->progress)->toBe(35.0)
            ->and($importedTask->start_date->toDateString())->toBe('2026-12-04')
            ->and($importedTask->deadline->toDateString())->toBe('2026-12-15')
            ->and($defaultedTask->priority)->toBe(TaskPriority::High)
            ->and($defaultedTask->status)->toBe(WorkStatus::NotStarted)
            ->and($defaultedTask->est_hours)->toBe(8.0);
    });

    it('normalizes common task-list headers and values and resolves assignees by full name', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create([
            'name' => 'CSV Developer',
            'email' => 'csv-developer@example.com',
        ]);
        $csv = implode("\r\n", [
            'Tasks exported from another system',
            'Task Name,Handler,Priority,Status,Progress %,Start Date,End Date,Est Hours,Unneeded field',
            'Imported task,CSV Developer,Critical,Done,70%,12/04/2026,12/15/2026,3 hours,ignored',
        ]);

        $this->post(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('data.0.name', 'Imported task')
            ->assertJsonPath('data.0.handler', 'CSV Developer')
            ->assertJsonPath('data.0.priority', 'High')
            ->assertJsonPath('data.0.status', 'Finished')
            ->assertJsonPath('data.0.progress', 100);

        $task = $module->tasks()->firstOrFail();

        expect($task->emp_id)->toBe($employee->id)
            ->and($task->start_date->toDateString())->toBe('2026-12-04')
            ->and($task->deadline->toDateString())->toBe('2026-12-15')
            ->and($task->est_hours)->toBe(3.0);
    });

    it('previews normalized XLSX task rows without creating tasks', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Task Title', 'Priority', 'State', 'Progress', 'Due Date'],
            ['Excel task', 'Normal', 'In Progress', '40%', 46371],
        ]);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'axis-task-import-');

        try {
            IOFactory::createWriter($spreadsheet, 'Xlsx')->save($temporaryPath);
            $content = file_get_contents($temporaryPath);
        } finally {
            $spreadsheet->disconnectWorksheets();
            unlink($temporaryPath);
        }

        $this->post(route('admin.api.tasks.import.preview', $module), [
            'file' => UploadedFile::fake()->createWithContent('tasks.xlsx', $content),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Excel task')
            ->assertJsonPath('data.0.assignee_email', null)
            ->assertJsonPath('data.0.priority', 'Medium')
            ->assertJsonPath('data.0.status', 'Processing')
            ->assertJsonPath('data.0.progress', '40')
            ->assertJsonPath('data.0.deadline', '2026-12-15');

        expect($module->tasks()->count())->toBe(0);
    });

    it('lets members preview task lists', function () {
        $this->actingAs(User::factory()->create());
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

        $this->post(route('admin.api.tasks.import.preview', $module), [
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', "Task Name\nImported task"),
        ], ['Accept' => 'application/json'])
            ->assertOk();
    });

    it('imports edited task rows entered manually', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create(['email' => 'manual-developer@example.com']);

        $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'rows' => [[
                'name' => 'Manually entered task',
                'assignee_email' => $employee->email,
                'priority' => 'urgent',
                'status' => 'done',
                'progress' => '100%',
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('imported', 1)
            ->assertJsonPath('data.0.priority', 'High')
            ->assertJsonPath('data.0.status', 'Finished')
            ->assertJsonPath('data.0.progress', 100);
    });

    it('imports every row and leaves an inactive or unknown assignee empty with a warning', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        User::factory()->create(['email' => 'active@example.com']);
        User::factory()->inactive()->create(['email' => 'inactive@example.com']);
        $csv = implode("\n", [
            'name,assignee_email',
            'Valid row,active@example.com',
            'Unmatched row,inactive@example.com',
        ]);

        $this->post(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('data.1.handler', '')
            ->assertJsonPath('warnings.0', 'No active user matched the team member "inactive@example.com"; those tasks were left without one.');

        expect($module->tasks()->count())->toBe(2);
    });

    it('leaves an unreadable CSV date empty and still imports the task', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create(['email' => 'developer@example.com']);
        $csv = implode("\n", [
            'name,assignee_email,start_date',
            "Imported task,{$employee->email},2026-13-40",
        ]);

        $this->post(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.0.startDate', null);

        expect($module->tasks()->count())->toBe(1);
    });
    it('lets a member import task CSV files', function () {
        $this->actingAs(User::factory()->create());
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create(['email' => 'developer@example.com']);
        $csv = implode("\n", [
            'name,assignee_email',
            "Imported task,{$employee->email}",
        ]);

        $this->post(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
        ], ['Accept' => 'application/json'])
            ->assertCreated();

        expect($module->tasks()->count())->toBe(1);
    });

    it('forbids a member whose role lacks record management permission from importing', function () {
        $member = User::factory()->create();
        $member->roles()->attach(Role::factory()->create());
        $this->actingAs($member);
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $employee = User::factory()->create(['email' => 'developer@example.com']);
        $csv = implode("\n", [
            'name,assignee_email',
            "Imported task,{$employee->email}",
        ]);

        $this->post(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
        ], ['Accept' => 'application/json'])
            ->assertForbidden();

        expect($module->tasks()->count())->toBe(0);
    });

    it('requires authentication to import task CSV files', function () {
        Auth::logout();
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

        $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', "name,assignee_email\nTask,person@example.com"),
        ])->assertUnauthorized();

        expect($module->tasks()->count())->toBe(0);
    });

    it('returns 422 when the uploaded file is not a spreadsheet or text list', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

        $this->post(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
            'file' => UploadedFile::fake()->createWithContent('tasks.pdf', "name,assignee_email\nTask,person@example.com"),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        expect($module->tasks()->count())->toBe(0);
    });
});

describe('assignment', function () {
    it('records the leader who assigned the task', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $developer = User::factory()->create(['name' => 'Phal Kristar']);
        $leader = User::factory()->leader()->create(['name' => 'Maco Buntheoun']);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id,
            'name' => 'Sales pipeline report',
            'emp_id' => $developer->id,
            'assigned_by_id' => $leader->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.employeeId', $developer->id)
            ->assertJsonPath('data.handler', 'Phal Kristar')
            ->assertJsonPath('data.assignedById', $leader->id)
            ->assertJsonPath('data.assignedBy', 'Maco Buntheoun');

        expect(ProjectTask::firstWhere('name', 'Sales pipeline report'))
            ->module_id->toBe($module->id)
            ->assignedBy->name->toBe('Maco Buntheoun');
    });

    it('lets a leader assign a task to themselves', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $leader = User::factory()->leader()->create(['name' => 'Lead One']);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id,
            'name' => 'Own task',
            'emp_id' => $leader->id,
            'assigned_by_id' => $leader->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.employeeId', $leader->id)
            ->assertJsonPath('data.handler', 'Lead One')
            ->assertJsonPath('data.assignedById', $leader->id)
            ->assertJsonPath('data.assignedBy', 'Lead One');
    });

    it('returns 422 when assigning to an inactive employee or by an inactive leader', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $formerDeveloper = User::factory()->inactive()->create();
        $formerLeader = User::factory()->leader()->inactive()->create();

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id,
            'name' => 'Sales pipeline report',
            'emp_id' => $formerDeveloper->id,
            'assigned_by_id' => $formerLeader->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'emp_id' => 'Choose an active employee.',
                'assigned_by_id' => 'Only an active leader can assign tasks.',
            ]);

        expect(ProjectTask::count())->toBe(0);
    });

    it('returns 422 when the assigner is not a leader', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);
        $developer = User::factory()->create();
        $anotherDeveloper = User::factory()->create();

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id,
            'name' => 'Not allowed',
            'emp_id' => $developer->id,
            'assigned_by_id' => $anotherDeveloper->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_by_id' => 'Only an active leader can assign tasks.']);
    });

    it('returns 422 for an assignee who does not exist', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

        $this->postJson(route('admin.api.tasks.store', $module), ['main_task_id' => $mainTask->id, 'name' => 'Ghost', 'emp_id' => 999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['emp_id' => 'Choose an active employee.']);
    });

    it('reassigns a task to another leader-approved assigner', function () {
        $task = ProjectTask::factory()->create();
        $leader = User::factory()->leader()->create();

        $this->patchJson(route('admin.api.tasks.update', $task), ['assigned_by_id' => $leader->id])
            ->assertOk()
            ->assertJsonPath('data.assignedById', $leader->id);
    });
});

describe('update', function () {
    it('finishes the main task when its last open task is finished', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id, 'status' => WorkStatus::Processing]);
        ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::Finished, 'progress' => 100]);
        $last = ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::Processing, 'progress' => 50]);

        $this->patchJson(route('admin.api.tasks.update', $last), ['progress' => 100])
            ->assertOk()
            ->assertJsonPath('data.mainTaskStatus', 'Finished');

        expect($mainTask->fresh()->status)->toBe(WorkStatus::Finished);
    });

    it('leaves the main task alone while a task inside it is still open', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id, 'status' => WorkStatus::Processing]);
        ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::Processing, 'progress' => 10]);
        $other = ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::Processing, 'progress' => 50]);

        $this->patchJson(route('admin.api.tasks.update', $other), ['progress' => 100])
            ->assertOk()
            ->assertJsonPath('data.mainTaskStatus', 'Processing');

        expect($mainTask->fresh()->status)->toBe(WorkStatus::Processing);
    });

    it('moves the main task to Processing when its first task starts', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id, 'status' => WorkStatus::NotStarted]);
        $task = ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::NotStarted, 'progress' => 0]);
        ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::NotStarted, 'progress' => 0]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['status' => 'Processing'])
            ->assertOk()
            ->assertJsonPath('data.mainTaskStatus', 'Processing');

        expect($mainTask->fresh()->status)->toBe(WorkStatus::Processing);
    });

    it('returns the main task to Not yet started when every task is reset', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id, 'status' => WorkStatus::Processing]);
        $task = ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::Processing, 'progress' => 30]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['status' => 'Not yet started'])
            ->assertOk()
            ->assertJsonPath('data.mainTaskStatus', 'Not yet started');
    });

    it('completes the task when progress reaches 100%', function () {
        $task = ProjectTask::factory()->create();

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 100])
            ->assertOk()
            ->assertJsonPath('data.status', 'Finished');
    });

    it('moves a pending task into progress when progress is logged', function () {
        $task = ProjectTask::factory()->pending()->create();

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 10])
            ->assertOk()
            ->assertJsonPath('data.status', 'Processing');
    });

    it('keeps two decimal places when task progress is updated', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Processing, 'progress' => 15]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 15.35])
            ->assertOk()
            ->assertJsonPath('data.progress', 15.35)
            ->assertJsonPath('data.status', 'Processing');

        expect($task->fresh()->progress)->toBe(15.35);
    });

    it('stops the timer and banks elapsed time when the task is completed', function () {
        $this->freezeTime();
        $task = ProjectTask::factory()->running()->create(['act_seconds' => 60]);
        $this->travel(30)->seconds();

        $this->patchJson(route('admin.api.tasks.update', $task), ['status' => 'Finished'])
            ->assertOk()
            ->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.running', false)
            ->assertJsonPath('data.actSeconds', 90);
    });

    it('resets progress when a completed task goes back to pending', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Finished, 'progress' => 100]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['status' => 'Not yet started'])
            ->assertOk()
            ->assertJsonPath('data.progress', 0);
    });

    it('sets a task back to not yet started when its progress is set to 0%', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Processing, 'progress' => 40]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 0])
            ->assertOk()
            ->assertJsonPath('data.status', 'Not yet started')
            ->assertJsonPath('data.progress', 0);
    });

    it('keeps a task processing at 0% while its timer is running', function () {
        $task = ProjectTask::factory()->running()->create(['status' => WorkStatus::Processing, 'progress' => 40]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 0])
            ->assertOk()
            ->assertJsonPath('data.status', 'Processing');
    });

    it('keeps a task processing at 0% once time has been logged on it', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Processing, 'progress' => 40, 'act_seconds' => 90, 'is_running' => false]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 0])
            ->assertOk()
            ->assertJsonPath('data.status', 'Processing');
    });

    it('reopens a finished task when its progress drops below 100%', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Finished, 'progress' => 100]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 60])
            ->assertOk()
            ->assertJsonPath('data.status', 'Processing')
            ->assertJsonPath('data.progress', 60);
    });

    it('never shows a processing task as 100% done', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Finished, 'progress' => 100]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['status' => 'Processing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Processing')
            ->assertJsonPath('data.progress', 99);
    });

    it('resets any progress when a task is set back to not yet started', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Processing, 'progress' => 40]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['status' => 'Not yet started'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Not yet started')
            ->assertJsonPath('data.progress', 0);
    });

    it('updates the inline-editable fields', function () {
        $task = ProjectTask::factory()->create();
        $sopha = User::factory()->create(['name' => 'Sopha Eot']);

        $this->patchJson(route('admin.api.tasks.update', $task), [
            'name' => 'Renamed',
            'emp_id' => $sopha->id,
            'priority' => 'Low',
            'est_hours' => 33,
            'deadline' => '2026-12-31',
        ])
            ->assertOk()
            ->assertJsonPath('data.handler', 'Sopha Eot')
            ->assertJsonPath('data.endDate', '2026-12-31');

        $task->refresh();
        expect($task->name)->toBe('Renamed')
            ->and($task->emp_id)->toBe($sopha->id)
            ->and($task->est_hours)->toBe(33.0)
            ->and($task->deadline->toDateString())->toBe('2026-12-31');
    });

    it('lets the chosen status win when the edit drawer sends progress and status together', function () {
        $task = ProjectTask::factory()->create();

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 40, 'status' => 'Finished'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Finished')
            ->assertJsonPath('data.progress', 100);

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 100, 'status' => 'Processing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Processing')
            ->assertJsonPath('data.progress', 99);
    });

    it('returns 422 for progress above 100', function () {
        $task = ProjectTask::factory()->create();

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 101])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('progress');
    });
});

describe('non-leader task controls', function () {
    it('lets the assignee edit their own task', function () {
        $member = User::factory()->create();
        $this->actingAs($member);
        $task = ProjectTask::factory()->create(['description' => 'Original details', 'emp_id' => $member->id]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['description' => 'Developer edit'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Developer edit');

        expect($task->fresh()->description)->toBe('Developer edit');
    });

    it('lets a member re-plan a task: assignee, assigner and deadline', function () {
        $member = User::factory()->create();
        $this->actingAs($member);
        $task = ProjectTask::factory()->create(['emp_id' => $member->id, 'deadline' => '2026-12-20']);
        $leader = User::factory()->leader()->create();

        $this->patchJson(route('admin.api.tasks.update', $task), ['name' => 'Dev edit', 'status' => 'Finished', 'progress' => 100, 'deadline' => '2026-12-20'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Dev edit')
            ->assertJsonPath('data.status', 'Finished');

        $this->patchJson(route('admin.api.tasks.update', $task), ['emp_id' => $leader->id, 'deadline' => '2026-12-31'])->assertOk();
        expect($task->fresh()->emp_id)->toBe($leader->id)
            ->and($task->fresh()->deadline->toDateString())->toBe('2026-12-31');
    });

    it("lets a member edit someone else's task", function () {
        $this->actingAs(User::factory()->create());
        $task = ProjectTask::factory()->create(['description' => 'Original details']);

        $this->patchJson(route('admin.api.tasks.update', $task), ['description' => 'Updated'])->assertOk();

        expect($task->fresh()->description)->toBe('Updated');
    });

    it('lets a leader change leader-only task fields', function () {
        $task = ProjectTask::factory()->create();
        $developer = User::factory()->create(['name' => 'Dev One']);
        $leader = User::factory()->leader()->create(['name' => 'Lead One']);

        $this->patchJson(route('admin.api.tasks.update', $task), [
            'name' => 'Leader edit',
            'priority' => 'Low',
            'status' => 'Finished',
            'progress' => 100,
            'emp_id' => $developer->id,
            'assigned_by_id' => $leader->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Leader edit')
            ->assertJsonPath('data.priority', 'Low')
            ->assertJsonPath('data.status', 'Finished')
            ->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.handler', 'Dev One')
            ->assertJsonPath('data.assignedBy', 'Lead One');
    });

    it('forbids a member whose role is limited from controlling or deleting a task that is not theirs', function () {
        $member = User::factory()->create();
        $member->roles()->attach(Role::factory()->create());
        $this->actingAs($member);
        $task = ProjectTask::factory()->create(['is_running' => false]);

        $this->postJson(route('admin.api.tasks.timer.toggle', $task))->assertForbidden();
        $this->deleteJson(route('admin.api.tasks.destroy', $task))->assertForbidden();

        $this->assertModelExists($task);
    });

    it('lets the assignee delete their task and control its timer', function () {
        $member = User::factory()->create();
        $this->actingAs($member);
        $task = ProjectTask::factory()->create(['is_running' => false, 'emp_id' => $member->id]);

        $this->postJson(route('admin.api.tasks.timer.toggle', $task))->assertOk();
        $this->postJson(route('admin.api.tasks.timer.reset', $task))->assertOk();
        $this->deleteJson(route('admin.api.tasks.destroy', $task))->assertNoContent();

        $this->assertModelMissing($task);
    });
});

describe('timer', function () {
    it('moves a 0% task back to not yet started when its logged time is reset', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Processing, 'progress' => 0, 'act_seconds' => 90, 'is_running' => false]);

        $this->postJson(route('admin.api.tasks.timer.reset', $task))
            ->assertOk()
            ->assertJsonPath('data.actSeconds', 0)
            ->assertJsonPath('data.status', 'Not yet started');
    });

    it('stops the timer when a running task is set back to not yet started', function () {
        $this->freezeTime();
        $task = ProjectTask::factory()->create([
            'status' => WorkStatus::Processing,
            'progress' => 40,
            'is_running' => true,
            'timer_started_at' => now(),
        ]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['status' => 'Not yet started'])
            ->assertOk()
            ->assertJsonPath('data.running', false);

        $task->refresh();
        expect($task->is_running)->toBeFalse()
            ->and($task->timer_started_at)->toBeNull();
    });

    it('keeps a task with progress processing when its logged time is reset', function () {
        $task = ProjectTask::factory()->create(['status' => WorkStatus::Processing, 'progress' => 30, 'act_seconds' => 90, 'is_running' => false]);

        $this->postJson(route('admin.api.tasks.timer.reset', $task))
            ->assertOk()
            ->assertJsonPath('data.status', 'Processing');
    });

    it('starts the timer and moves a pending task into progress', function () {
        $this->freezeTime();
        $task = ProjectTask::factory()->pending()->create();

        $this->postJson(route('admin.api.tasks.timer.toggle', $task))
            ->assertOk()
            ->assertJsonPath('data.running', true)
            ->assertJsonPath('data.status', 'Processing');

        expect($task->fresh()->timer_started_at->toDateTimeString())->toBe(now()->toDateTimeString());
    });

    it('does not start the timer for a finished task', function () {
        $task = ProjectTask::factory()->create([
            'status' => WorkStatus::Finished,
            'progress' => 100,
            'act_seconds' => 90,
            'is_running' => false,
            'timer_started_at' => null,
        ]);

        $this->postJson(route('admin.api.tasks.timer.toggle', $task))
            ->assertOk()
            ->assertJsonPath('data.status', 'Finished')
            ->assertJsonPath('data.running', false)
            ->assertJsonPath('data.actSeconds', 90);

        expect($task->fresh()->timer_started_at)->toBeNull()
            ->and($task->fresh()->is_running)->toBeFalse();
    });

    it('pauses a stale running timer on a finished task', function () {
        $this->freezeTime();
        $task = ProjectTask::factory()->create([
            'status' => WorkStatus::Finished,
            'progress' => 100,
            'act_seconds' => 60,
            'is_running' => true,
            'timer_started_at' => now(),
        ]);
        $this->travel(30)->seconds();

        $this->postJson(route('admin.api.tasks.timer.toggle', $task))
            ->assertOk()
            ->assertJsonPath('data.running', false)
            ->assertJsonPath('data.actSeconds', 90);

        expect($task->fresh()->is_running)->toBeFalse()
            ->and($task->fresh()->timer_started_at)->toBeNull();
    });

    it('pauses the timer and accumulates the elapsed seconds', function () {
        $this->freezeTime();
        $task = ProjectTask::factory()->running()->create(['act_seconds' => 3600]);
        $this->travel(125)->seconds();

        $this->postJson(route('admin.api.tasks.timer.toggle', $task))
            ->assertOk()
            ->assertJsonPath('data.running', false)
            ->assertJsonPath('data.actSeconds', 3725);

        expect($task->fresh())
            ->act_seconds->toBe(3725)
            ->timer_started_at->toBeNull();
    });

    it('resets the logged time and stops the timer', function () {
        $task = ProjectTask::factory()->running()->create(['act_seconds' => 500]);

        $this->postJson(route('admin.api.tasks.timer.reset', $task))
            ->assertOk()
            ->assertJsonPath('data.actSeconds', 0)
            ->assertJsonPath('data.running', false);
    });

    it('keeps the timer running when an unrelated field is edited', function () {
        $this->freezeTime();
        $task = ProjectTask::factory()->running()->create(['act_seconds' => 120]);
        $startedAt = $task->timer_started_at->toDateTimeString();
        $this->travel(30)->seconds();

        $this->patchJson(route('admin.api.tasks.update', $task), ['name' => 'Renamed while timing'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed while timing')
            ->assertJsonPath('data.running', true)
            ->assertJsonPath('data.actSeconds', 150);

        $task->refresh();
        expect($task->name)->toBe('Renamed while timing')
            ->and($task->act_seconds)->toBe(120)
            ->and($task->is_running)->toBeTrue()
            ->and($task->timer_started_at->toDateTimeString())->toBe($startedAt);
    });

    it('banks elapsed time when progress reaches 100', function () {
        $this->freezeTime();
        $task = ProjectTask::factory()->running()->create(['act_seconds' => 60]);
        $this->travel(30)->seconds();

        $this->patchJson(route('admin.api.tasks.update', $task), ['progress' => 100])
            ->assertOk()
            ->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.status', 'Finished')
            ->assertJsonPath('data.running', false)
            ->assertJsonPath('data.actSeconds', 90);

        $task->refresh();
        expect($task->act_seconds)->toBe(90)
            ->and($task->is_running)->toBeFalse()
            ->and($task->timer_started_at)->toBeNull();
    });
});

describe('destroy', function () {
    it('finishes the main task when deleting the only open task leaves every other task finished', function () {
        $module = Module::factory()->create();
        $mainTask = MainTask::factory()->create(['module_id' => $module->id, 'status' => WorkStatus::Processing]);
        ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::Finished, 'progress' => 100]);
        $open = ProjectTask::factory()->for($module)->create(['main_task_id' => $mainTask->id, 'status' => WorkStatus::Processing, 'progress' => 20]);

        $this->deleteJson(route('admin.api.tasks.destroy', $open))->assertNoContent();

        expect($mainTask->fresh()->status)->toBe(WorkStatus::Finished);
    });

    it('deletes the task together with its issue notes', function () {
        $note = TaskIssueNote::factory()->create();

        $this->deleteJson(route('admin.api.tasks.destroy', $note->task))->assertNoContent();

        $this->assertModelMissing($note->task);
        $this->assertModelMissing($note);
    });
});

it('formats the live actual time as HH:MM:SS', function () {
    $this->freezeTime();
    $task = ProjectTask::factory()->running()->create(['act_seconds' => 50710]);
    $this->travel(5)->seconds();

    expect($task->fresh()->formattedActTime())->toBe('14:05:15');
});

it('cycles issue statuses in prototype order', function (IssueStatus $from, IssueStatus $to) {
    expect($from->next())->toBe($to);
})->with([
    'open → investigating' => [IssueStatus::Open, IssueStatus::Investigating],
    'investigating → resolved' => [IssueStatus::Investigating, IssueStatus::Resolved],
    'resolved → open' => [IssueStatus::Resolved, IssueStatus::Open],
]);

describe('main task requirement', function () {
    it('refuses a new task without a main task', function () {
        $module = Module::factory()->create();
        $employee = User::factory()->create();
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.tasks.store', $module), ['name' => 'Loose', 'emp_id' => $employee->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('main_task_id');

        expect($module->tasks()->count())->toBe(0);
    });

    it('refuses a main task that belongs to another product', function () {
        $module = Module::factory()->create();
        $foreign = MainTask::factory()->create(['module_id' => Module::factory()->create()->id]);
        $employee = User::factory()->create();
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.tasks.store', $module), ['name' => 'Wrong', 'emp_id' => $employee->id, 'main_task_id' => $foreign->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('main_task_id');
    });

    it('refuses an import without a main task but still previews a file without one', function () {
        $module = Module::factory()->create();
        $this->actingAs(User::factory()->leader()->create());

        $this->postJson(route('admin.api.tasks.import', $module), ['rows' => [['Task Name' => 'Loose']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('main_task_id');

        $this->post(route('admin.api.tasks.import.preview', $module), [
            'file' => UploadedFile::fake()->createWithContent('tasks.csv', "Task Name\nPreview only\n"),
        ], ['Accept' => 'application/json'])->assertOk();

        expect($module->tasks()->count())->toBe(0);
    });
});

describe('actual time', function () {
    it('lets the logged time be set by hand', function () {
        $task = ProjectTask::factory()->create(['act_seconds' => 100]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['act_seconds' => 5400])
            ->assertOk()
            ->assertJsonPath('data.actSeconds', 5400);

        expect($task->fresh()->act_seconds)->toBe(5400);
    });

    it('keeps a running timer going from the time that was set', function () {
        $task = ProjectTask::factory()->create(['act_seconds' => 100, 'is_running' => true, 'timer_started_at' => now()->subHours(3)]);

        $this->patchJson(route('admin.api.tasks.update', $task), ['act_seconds' => 7200])->assertOk();

        $task->refresh();
        expect($task->is_running)->toBeTrue()
            ->and($task->liveActSeconds())->toBeBetween(7200, 7210);
    });

    it('rejects a negative actual time', function () {
        $task = ProjectTask::factory()->create();

        $this->patchJson(route('admin.api.tasks.update', $task), ['act_seconds' => -5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('act_seconds');
    });
});
