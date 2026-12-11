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
        ->assertJsonPath('data.0.handler', 'Dev Person')
        ->assertJsonPath('data.0.actSeconds', 3603);

    $this->assertDatabaseHas('project_tasks', [
        'name' => 'Hotel dashboard',
        'act_seconds' => 3603,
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

it('reads the Actual Time column in several formats and moves a task with logged time into Processing', function () {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $csv = "Task Name,Actual Time\nClock format,0:45:10\nHours and minutes,1h 30m\nPlain hours,2\nNot a time,soon\nNo time,";

    $response = $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
    ])->assertCreated()->assertJsonPath('imported', 5);

    $response->assertJsonPath('data.0.actSeconds', 2710)
        ->assertJsonPath('data.0.status', 'Processing')
        ->assertJsonPath('data.1.actSeconds', 5400)
        ->assertJsonPath('data.2.actSeconds', 7200)
        ->assertJsonPath('data.3.actSeconds', 0)
        ->assertJsonPath('data.3.status', 'Not yet started')
        ->assertJsonPath('data.4.actSeconds', 0);
});

it('imports Actual Time typed into the preview table rows', function () {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'rows' => [['name' => 'Manual task', 'actual_time' => '2:00:00']],
    ])->assertCreated()->assertJsonPath('data.0.actSeconds', 7200);
});

it('recognises column headers that differ in case, spacing, spelling or wording', function (string $header, string $field) {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $values = [
        'name' => 'Build report', 'priority' => 'Low', 'status' => 'Finished', 'progress' => '100',
        'start_date' => '2027-01-05', 'deadline' => '2027-02-04', 'est_hours' => '6', 'actual_time' => '1:30:00',
    ];
    $csv = "Task Name,{$header}\nBuild report,{$values[$field]}";

    $response = $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
    ])->assertCreated();

    $path = [
        'priority' => 'data.0.priority', 'status' => 'data.0.status', 'start_date' => 'data.0.startDate',
        'deadline' => 'data.0.endDate', 'est_hours' => 'data.0.estHours', 'actual_time' => 'data.0.actSeconds',
        'progress' => 'data.0.progress',
    ][$field];
    $expected = ['priority' => 'Low', 'status' => 'Finished', 'start_date' => '2027-01-05', 'deadline' => '2027-02-04', 'est_hours' => 6, 'actual_time' => 5400, 'progress' => 100][$field];

    $response->assertJsonPath($path, $expected);
})->with([
    'dead line with a space' => ['Dead Line', 'deadline'],
    'upper case deadline' => ['DEADLINE', 'deadline'],
    'misspelt deadline' => ['Deadlin', 'deadline'],
    'due date with extra words' => ['Task Due Date', 'deadline'],
    'start date lower case' => ['start  date', 'start_date'],
    'misspelt start date' => ['Strat Date', 'start_date'],
    'swapped letters in priority' => ['Prioirty', 'priority'],
    'misspelt status' => ['Staus', 'status'],
    'misspelt progress' => ['Progres %', 'progress'],
    'singular hour' => ['Hour', 'est_hours'],
    'estimate' => ['Estimation', 'est_hours'],
    'actual time lower case' => ['actual time', 'actual_time'],
    'misspelt actual time' => ['Actaul Time', 'actual_time'],
    'time spent' => ['Hours Spent', 'actual_time'],
]);

it('does not mistake the exported ID and count columns for the task name or notes', function () {
    $this->actingAs(User::factory()->leader()->create());
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $csv = "Task ID,Task Name,Dev Notes Count,Main Task,Product\nTASK-8,Real name,3,Board,Axis";

    $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
    ])->assertCreated()->assertJsonPath('data.0.name', 'Real name')->assertJsonCount(0, 'data.0.issues');
});

it('works out which column is which from the values when the headers say nothing', function () {
    $leader = User::factory()->leader()->create(['name' => 'Boss Leader']);
    $this->actingAs($leader);
    $module = Module::factory()->create();
    $mainTask = MainTask::factory()->create(['module_id' => $module->id]);

    $csv = implode("\n", [
        'A,B,C,D,E,F,G',
        '1,Build the hotel dashboard page for the front desk team,6,1:30:00,dev@example.com,2027-01-05,2027-02-04',
        '2,Write release notes for the new version this week,4.5,0:45:10,dev@example.com,2027-03-01,2027-03-10',
        '3,Fix the login redirect after the password reset flow,8,2:00:00,dev@example.com,2027-03-02,2027-03-12',
    ]);

    $response = $this->postJson(route('admin.api.tasks.import', $module), ['main_task_id' => $mainTask->id,
        'file' => UploadedFile::fake()->createWithContent('tasks.csv', $csv),
    ])->assertCreated()->assertJsonPath('imported', 3);

    $response->assertJsonPath('data.0.name', 'Build the hotel dashboard page for the front desk team')
        ->assertJsonPath('data.0.estHours', 6)
        ->assertJsonPath('data.0.actSeconds', 5400)
        ->assertJsonPath('data.1.estHours', 4.5)
        ->assertJsonPath('data.1.actSeconds', 2710)
        ->assertJsonPath('data.0.startDate', '2027-01-05')
        ->assertJsonPath('data.0.endDate', '2027-02-04');
});
