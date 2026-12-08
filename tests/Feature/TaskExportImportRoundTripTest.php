<?php

use App\Models\MainTask;
use App\Models\Module;
use App\Models\User;
use Illuminate\Http\UploadedFile;

it('imports a file in the exported column layout and keeps description and assigned by', function () {
    $leader = User::factory()->leader()->create(['name' => 'Boss Leader']);
    $developer = User::factory()->create(['name' => 'Dev Person']);
    $this->actingAs($leader);
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $csv = "\xEF\xBB\xBF".'"Task ID","Task Name","Description","Handler","Assigned By","Priority","Status","Progress %","Start Date","End Date","Est Hours","Actual Time","Dev Notes Count","Main Task","Product"'."\r\n"
        .'"TASK-8","Hotel dashboard","Show today","Dev Person","Boss Leader","High","Finished","100%","2027-01-01","2027-02-04","4","1:00:03","0","","Axis"';

    $response = $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
    ])->assertCreated();

    $response->assertJsonPath('data.0.assignedBy', 'Boss Leader')
        ->assertJsonPath('data.0.description', 'Show today')
        ->assertJsonPath('data.0.handler', 'Dev Person');

    $this->assertDatabaseHas('project_tasks', [
        'name' => 'Hotel dashboard',
        'assigned_by_id' => $leader->id,
        'emp_id' => $developer->id,
    ]);
});

it('accepts any active person as the lead and leaves unknown names empty', function () {
    $this->actingAs(User::factory()->leader()->create());
    $developer = User::factory()->create(['name' => 'Dev Person']);
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $csv = "Task Name,Handler,Assigned By\nFirst,Dev Person,Dev Person\nSecond,Nobody Here,Ghost Person";

    $response = $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
    ])->assertCreated()->assertJsonPath('imported', 2);

    $response->assertJsonPath('data.0.assignedBy', $developer->name)
        ->assertJsonPath('data.1.assignedBy', null)
        ->assertJsonPath('data.1.handler', '');
});

it('reads columns by their data when the headers are not recognised', function () {
    $leader = User::factory()->leader()->create(['name' => 'Boss Leader']);
    $developer = User::factory()->create(['name' => 'Dev Person']);
    $this->actingAs($leader);
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $csv = implode("\n", [
        'Col A,Col B,Col C,Col D,Col E,Col F,Col G,Col H',
        'Build the hotel dashboard page,Show today arrivals and departures for the front desk team,Dev Person,Boss Leader,urgent,done,2027-01-05,2027-02-04',
        'Write release notes,Summarise what changed in this version for customers and staff,Dev Person,Boss Leader,low,in progress,2027-03-01,2027-03-10',
    ]);

    $response = $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
    ])->assertCreated()->assertJsonPath('imported', 2);

    $response->assertJsonPath('data.0.name', 'Build the hotel dashboard page')
        ->assertJsonPath('data.0.description', 'Show today arrivals and departures for the front desk team')
        ->assertJsonPath('data.0.handler', 'Dev Person')
        ->assertJsonPath('data.0.assignedBy', 'Boss Leader')
        ->assertJsonPath('data.0.priority', 'High')
        ->assertJsonPath('data.0.status', 'Finished')
        ->assertJsonPath('data.0.startDate', '2027-01-05')
        ->assertJsonPath('data.0.endDate', '2027-02-04')
        ->assertJsonPath('data.1.status', 'Processing')
        ->assertJsonPath('data.1.priority', 'Low');
});

it('reads a plain list of names with no header at all', function () {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', "Fix the login page\nAdd export button\n"),
    ])->assertCreated()->assertJsonPath('imported', 2)->assertJsonPath('data.0.name', 'Fix the login page');
});

it('imports an issue note column as an open issue note on the task', function () {
    $leader = User::factory()->leader()->create(['name' => 'Boss Leader']);
    $this->actingAs($leader);
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $csv = "Task Name,Description,Issue Notes\nBuild dashboard,Show today,Charts break on empty data\nPlain task,,";

    $response = $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
    ])->assertCreated()->assertJsonPath('imported', 2);

    $response->assertJsonPath('data.0.description', 'Show today')
        ->assertJsonPath('data.0.issues.0.encountered', 'Charts break on empty data')
        ->assertJsonPath('data.0.issues.0.status', 'Open')
        ->assertJsonPath('data.0.issues.0.author', 'Boss Leader')
        ->assertJsonCount(0, 'data.1.issues');
});

it('previews the issue note column and imports edited manual rows with it', function () {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'rows' => [['name' => 'Manual task', 'issue_note' => 'Needs API access']],
    ])->assertCreated()->assertJsonPath('data.0.issues.0.encountered', 'Needs API access');
});
