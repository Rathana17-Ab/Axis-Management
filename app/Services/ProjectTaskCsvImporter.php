<?php

namespace App\Services;

use App\Enums\EmployeeStatus;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Module;
use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectTaskCsvImporter
{
    private const HEADERS = [
        'name',
        'description',
        'assignee_email',
        'assigned_by_email',
        'priority',
        'status',
        'progress',
        'start_date',
        'deadline',
        'est_hours',
    ];

    private const REQUIRED_HEADERS = ['name', 'assignee_email'];

    private const MAX_ROWS = 500;

    private const MAX_ERRORS = 50;

    /**
     * Validate the complete file before creating any tasks.
     *
     * @return EloquentCollection<int, ProjectTask>
     */
    public function import(Module $module, UploadedFile $file): EloquentCollection
    {
        $rows = $this->readRows($file);
        $validatedRows = $this->validateRows($rows);
        $usersByEmail = $this->findActiveUsers($validatedRows);
        $importRows = $this->resolveAssignments($validatedRows, $usersByEmail);

        $tasks = DB::transaction(function () use ($module, $importRows): EloquentCollection {
            $nextSortOrder = (int) $module->tasks()->max('sort_order') + 1;
            $tasks = new EloquentCollection;

            foreach ($importRows as $row) {
                $data = $row['data'];
                $progress = filled($data['progress'] ?? null) ? (float) $data['progress'] : 0.0;
                $task = $module->tasks()->make([
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'priority' => filled($data['priority'] ?? null)
                        ? TaskPriority::from($data['priority'])
                        : TaskPriority::High,
                    'start_date' => $data['start_date'] ?? null,
                    'deadline' => $data['deadline'] ?? null,
                    'emp_id' => $row['assignee']->id,
                    'assigned_by_id' => $row['assignedBy']?->id,
                    'est_hours' => filled($data['est_hours'] ?? null) ? (float) $data['est_hours'] : 8,
                    'sort_order' => $nextSortOrder++,
                ]);

                $task->applyProgress($progress);

                if (filled($data['status'] ?? null)) {
                    $task->applyStatus(WorkStatus::from($data['status']));
                }

                $task->save();
                $tasks->push($task);
            }

            return $tasks->load(['issueNotes', 'employee', 'assignedBy']);
        });

        return $tasks;
    }

    /**
     * @return list<array{line: int, data: array<string, string|null>}>
     */
    private function readRows(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $handle = $path === false ? false : fopen($path, 'rb');

        if ($handle === false) {
            $this->reject(['The uploaded CSV file could not be read.']);
        }

        try {
            $header = fgetcsv($handle, null, ',', '"', '');

            if ($header === false || $header === [null]) {
                $this->reject(['The CSV file must contain a header row.']);
            }

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($header[0] ?? '')) ?? '';

            if (! mb_check_encoding(implode('', array_map(static fn ($value): string => (string) $value, $header)), 'UTF-8')) {
                $this->reject(['The CSV header must use UTF-8 encoding.']);
            }

            $headers = array_map(
                static fn ($value): string => Str::lower(trim((string) $value)),
                $header,
            );

            if (in_array('', $headers, true)) {
                $this->reject(['Every CSV column must have a header.']);
            }

            if (count($headers) !== count(array_unique($headers))) {
                $this->reject(['The CSV file contains duplicate column headers.']);
            }

            $missingHeaders = array_values(array_diff(self::REQUIRED_HEADERS, $headers));
            if ($missingHeaders !== []) {
                $this->reject(['The CSV file must include these required columns: '.implode(', ', $missingHeaders).'.']);
            }

            $unknownHeaders = array_values(array_diff($headers, self::HEADERS));
            if ($unknownHeaders !== []) {
                $this->reject([
                    'Unsupported CSV columns: '.implode(', ', $unknownHeaders).'. Download the template for supported columns.',
                ]);
            }

            $rows = [];
            $errors = [];
            $rowNumber = 1;

            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $rowNumber++;

                if (count($values) === 1 && ($values[0] === null || trim((string) $values[0]) === '')) {
                    continue;
                }

                if (count($values) > count($headers)) {
                    $errors[] = "Row {$rowNumber} contains more values than there are headers.";

                    continue;
                }

                $values = array_pad($values, count($headers), null);
                $cells = array_map(static fn ($value): ?string => $value === null ? null : trim((string) $value), $values);
                $cellText = implode('', array_map(static fn (?string $value): string => $value ?? '', $cells));

                if (! mb_check_encoding($cellText, 'UTF-8')) {
                    $errors[] = "Row {$rowNumber} must use UTF-8 encoding.";

                    continue;
                }

                if (count(array_filter($cells, static fn (?string $value): bool => $value !== null && $value !== '')) === 0) {
                    continue;
                }

                $data = array_combine($headers, $cells);

                if ($data === false) {
                    $errors[] = "Row {$rowNumber} could not be matched to the CSV headers.";

                    continue;
                }

                $rows[] = [
                    'line' => $rowNumber,
                    'data' => $data,
                ];

                if (count($rows) > self::MAX_ROWS) {
                    $this->reject(['A CSV import may contain no more than '.self::MAX_ROWS.' task rows.']);
                }
            }

            if ($errors !== []) {
                $this->reject($errors);
            }

            if ($rows === []) {
                $this->reject(['The CSV file does not contain any task rows.']);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<array{line: int, data: array<string, string|null>}>  $rows
     * @return list<array{line: int, data: array<string, mixed>}>
     */
    private function validateRows(array $rows): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'assignee_email' => ['required', 'email', 'max:255'],
            'assigned_by_email' => ['nullable', 'email', 'max:255'],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'status' => ['nullable', Rule::enum(WorkStatus::class)],
            'progress' => ['nullable', 'numeric', 'between:0,100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'deadline' => ['nullable', 'date_format:Y-m-d'],
            'est_hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ];
        $messages = [
            'name.required' => 'Task name is required.',
            'assignee_email.required' => 'Assignee email is required.',
        ];
        $validatedRows = [];
        $errors = [];

        foreach ($rows as $row) {
            $validator = Validator::make($row['data'], $rules, $messages);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $errors[] = "Row {$row['line']}: {$message}";
                }

                continue;
            }

            $validatedRows[] = [
                'line' => $row['line'],
                'data' => $validator->validated(),
            ];
        }

        if ($errors !== []) {
            $this->reject($errors);
        }

        return $validatedRows;
    }

    /**
     * @param  list<array{line: int, data: array<string, mixed>}>  $rows
     * @return array<string, list<User>>
     */
    private function findActiveUsers(array $rows): array
    {
        $emails = [];

        foreach ($rows as $row) {
            $emails[] = Str::lower($row['data']['assignee_email']);

            if (filled($row['data']['assigned_by_email'] ?? null)) {
                $emails[] = Str::lower($row['data']['assigned_by_email']);
            }
        }

        $usersByEmail = [];
        foreach (array_chunk(array_values(array_unique($emails)), 400) as $emailChunk) {
            $users = User::query()
                ->where('status', EmployeeStatus::Active->value)
                ->whereIn(DB::raw('LOWER(email)'), $emailChunk)
                ->get(['id', 'email', 'position']);

            foreach ($users as $user) {
                $usersByEmail[Str::lower($user->email)][] = $user;
            }
        }

        return $usersByEmail;
    }

    /**
     * @param  list<array{line: int, data: array<string, mixed>}>  $rows
     * @param  array<string, list<User>>  $usersByEmail
     * @return list<array{line: int, data: array<string, mixed>, assignee: User, assignedBy: User|null}>
     */
    private function resolveAssignments(array $rows, array $usersByEmail): array
    {
        $importRows = [];
        $errors = [];

        foreach ($rows as $row) {
            $data = $row['data'];
            $rowErrors = [];
            $assigneeMatches = $usersByEmail[Str::lower($data['assignee_email'])] ?? [];
            $assignee = count($assigneeMatches) === 1 ? $assigneeMatches[0] : null;

            if ($assignee === null) {
                $rowErrors[] = count($assigneeMatches) > 1
                    ? 'Assignee email matches multiple active employees.'
                    : 'Assignee email must match an active employee.';
            }

            $assignedBy = null;
            $assignedByEmail = $data['assigned_by_email'] ?? null;

            if (filled($assignedByEmail)) {
                $assignedByMatches = $usersByEmail[Str::lower($assignedByEmail)] ?? [];
                $assignedByCandidate = count($assignedByMatches) === 1 ? $assignedByMatches[0] : null;

                if ($assignedByCandidate === null || ! $assignedByCandidate->isLeader()) {
                    $rowErrors[] = 'Assigned-by email must match an active leader.';
                } else {
                    $assignedBy = $assignedByCandidate;
                }
            }

            if ($rowErrors !== []) {
                foreach ($rowErrors as $message) {
                    $errors[] = "Row {$row['line']}: {$message}";
                }

                continue;
            }

            $importRows[] = [
                'line' => $row['line'],
                'data' => $data,
                'assignee' => $assignee,
                'assignedBy' => $assignedBy,
            ];
        }

        if ($errors !== []) {
            $this->reject($errors);
        }

        return $importRows;
    }

    /**
     * @param  list<string>  $messages
     */
    private function reject(array $messages): never
    {
        $hasAdditionalErrors = count($messages) > self::MAX_ERRORS;
        $messages = array_slice($messages, 0, self::MAX_ERRORS);

        if ($hasAdditionalErrors) {
            $messages[] = 'Additional errors may exist; fix the listed rows and try again.';
        }

        throw ValidationException::withMessages(['file' => $messages]);
    }
}
