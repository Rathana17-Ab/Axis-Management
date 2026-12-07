<?php

namespace App\Services;

use App\Enums\EmployeeStatus;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Module;
use App\Models\ProjectTask;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Exception as PhpSpreadsheetException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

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

    private const MAX_ROWS = 500;

    private const MAX_COLUMNS = 50;

    private const MAX_ERRORS = 50;

    private const HEADER_ALIASES = [
        'name' => [
            'name', 'task name', 'task title', 'title', 'task', 'tasks', 'activity', 'to do', 'todo',
            'subject', 'work item', 'work item name', 'action item',
        ],
        'description' => ['description', 'task description', 'details', 'detail', 'notes', 'task details'],
        'assignee_email' => [
            'assignee_email', 'assignee email', 'assignee', 'assignee name', 'employee', 'employee name',
            'handler', 'handler name', 'owner', 'assigned to', 'assigned to email', 'assigned employee',
            'developer', 'resource',
        ],
        'assigned_by_email' => [
            'assigned_by_email', 'assigned by email', 'assigned by', 'assigned by name', 'assigner',
            'leader', 'created by',
        ],
        'priority' => ['priority', 'task priority', 'importance', 'urgency'],
        'status' => ['status', 'task status', 'work status', 'state'],
        'progress' => ['progress', 'progress %', 'progress percent', 'completion', 'completion %', 'percent complete'],
        'start_date' => ['start_date', 'start date', 'started on', 'begin date'],
        'deadline' => ['deadline', 'due date', 'end date', 'target date', 'finish date'],
        'est_hours' => [
            'est_hours', 'est hours', 'estimated hours', 'hours', 'hours estimate', 'time estimate',
            'estimated time', 'estimate hours',
        ],
    ];

    /**
     * Validate the complete file before creating any tasks.
     *
     * @return EloquentCollection<int, ProjectTask>
     */
    public function import(Module $module, UploadedFile $file, ?int $mainTaskId = null): EloquentCollection
    {
        return $this->persistRows($module, $this->readRows($file), $mainTaskId);
    }

    /**
     * Read and normalize task rows for the import preview without persisting them.
     *
     * @return list<array<string, string|null>>
     */
    public function preview(UploadedFile $file): array
    {
        return array_map(
            static fn (array $row): array => $row['data'],
            $this->readRows($file),
        );
    }

    /**
     * Import task rows entered or edited in the preview table.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return EloquentCollection<int, ProjectTask>
     */
    public function importRows(Module $module, array $rows, ?int $mainTaskId = null): EloquentCollection
    {
        $normalizedRows = [];

        foreach (array_values($rows) as $index => $row) {
            $normalizedRows[] = [
                'line' => $index + 1,
                'data' => $this->normalizeRow($row),
            ];
        }

        return $this->persistRows($module, $normalizedRows, $mainTaskId);
    }

    /**
     * @return list<array{line: int, data: array<string, string|null>}>
     */
    private function readRows(UploadedFile $file): array
    {
        $path = $file->getRealPath();

        if ($path === false) {
            $this->reject(['The uploaded task list could not be read.']);
        }

        $spreadsheet = null;

        try {
            $reader = IOFactory::createReaderForFile($path);

            if ($reader instanceof Csv) {
                $reader->setDelimiter($this->guessCsvDelimiter($path));
            }

            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $spreadsheet = $reader->load($path);
            $worksheet = $spreadsheet->getActiveSheet();

            if ($worksheet->getHighestDataRow() > self::MAX_ROWS + 20) {
                $this->reject(['A task import may contain no more than '.self::MAX_ROWS.' task rows.']);
            }

            if (Coordinate::columnIndexFromString($worksheet->getHighestDataColumn()) > self::MAX_COLUMNS) {
                $this->reject(['A task import may contain no more than '.self::MAX_COLUMNS.' columns.']);
            }

            return $this->normalizeWorksheetRows($worksheet);
        } catch (PhpSpreadsheetException $exception) {
            $this->reject(['The task list could not be read. Save it as CSV, XLS, or XLSX and try again.']);
        } finally {
            $spreadsheet?->disconnectWorksheets();
        }
    }

    private function guessCsvDelimiter(string $path): string
    {
        $contents = file_get_contents($path, false, null, 0, 65536);

        if ($contents === false) {
            $this->reject(['The uploaded task list could not be read.']);
        }

        $lines = preg_split('/\r\n|\n|\r/', $contents) ?: [];
        $bestDelimiter = ',';
        $bestMatchCount = 0;

        foreach ([',', ';', "\t", '|'] as $delimiter) {
            foreach (array_slice($lines, 0, 20) as $line) {
                $headers = str_getcsv($line, $delimiter, '"', '');
                $matchCount = $this->headerMatchCount($headers);

                if ($matchCount > $bestMatchCount) {
                    $bestDelimiter = $delimiter;
                    $bestMatchCount = $matchCount;
                }
            }
        }

        return $bestDelimiter;
    }

    /**
     * @param  list<mixed>  $headers
     */
    private function headerMatchCount(array $headers): int
    {
        $aliases = $this->headerAliases();
        $matches = [];

        foreach ($headers as $index => $header) {
            $header = trim((string) $header);
            if ($index === 0) {
                $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
            }

            $canonicalHeader = $aliases[$this->normalizeHeader($header)] ?? null;

            if ($canonicalHeader !== null) {
                $matches[$canonicalHeader] = true;
            }
        }

        return count($matches);
    }

    /**
     * @return list<array{line: int, data: array<string, string|null>}>
     */
    private function normalizeWorksheetRows(Worksheet $worksheet): array
    {
        $sheetRows = array_values($worksheet->toArray(null, false, false, false));
        $headerIndex = null;
        $headerMap = [];

        foreach (array_slice($sheetRows, 0, 20, true) as $index => $candidate) {
            if ($this->isBlankRow($candidate)) {
                continue;
            }

            $candidateMap = $this->mapHeaders($candidate);

            if (in_array('name', $candidateMap, true)) {
                $headerIndex = $index;
                $headerMap = $candidateMap;

                break;
            }
        }

        if ($headerIndex === null) {
            $this->reject(['The task list must include a header row with a task name column.']);
        }

        $rows = [];

        foreach (array_slice($sheetRows, $headerIndex + 1, null, true) as $index => $values) {
            if ($this->isBlankRow($values)) {
                continue;
            }

            $data = array_fill_keys(self::HEADERS, null);

            foreach ($headerMap as $headerIndex => $canonicalHeader) {
                $data[$canonicalHeader] = $this->normalizeCellValue(
                    $canonicalHeader,
                    $values[$headerIndex] ?? null,
                );
            }

            $cellText = implode('', array_map(
                static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
                $values,
            ));

            if (! mb_check_encoding($cellText, 'UTF-8')) {
                $this->reject(['Row '.($index + 1).' must use UTF-8 encoding.']);
            }

            $rows[] = [
                'line' => $index + 1,
                'data' => $data,
            ];

            if (count($rows) > self::MAX_ROWS) {
                $this->reject(['A task import may contain no more than '.self::MAX_ROWS.' task rows.']);
            }
        }

        if ($rows === []) {
            $this->reject(['The task list does not contain any task rows.']);
        }

        return $rows;
    }

    /**
     * @param  list<mixed>  $headers
     * @return array<int, string>
     */
    private function mapHeaders(array $headers): array
    {
        $aliases = $this->headerAliases();

        $mappedHeaders = [];

        foreach ($headers as $index => $header) {
            $header = trim((string) $header);
            if ($index === 0) {
                $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
            }

            $normalizedHeader = $this->normalizeHeader($header);

            if (isset($aliases[$normalizedHeader])) {
                $mappedHeaders[$index] = $aliases[$normalizedHeader];
            }
        }

        $mappedCanonicalHeaders = array_values($mappedHeaders);

        if (count($mappedCanonicalHeaders) !== count(array_unique($mappedCanonicalHeaders))) {
            $this->reject(['The task list contains multiple columns for the same task field. Keep only one of each.']);
        }

        return $mappedHeaders;
    }

    /**
     * @return array<string, string>
     */
    private function headerAliases(): array
    {
        $aliases = [];

        foreach (self::HEADER_ALIASES as $canonicalHeader => $names) {
            foreach ($names as $name) {
                $aliases[$this->normalizeHeader($name)] = $canonicalHeader;
            }
        }

        return $aliases;
    }

    private function normalizeHeader(string $header): string
    {
        $normalized = Str::lower(Str::ascii(trim($header)));

        return trim(preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? '', '_');
    }

    /**
     * @param  list<mixed>  $row
     */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalizeCellValue(string $header, mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        return match ($header) {
            'priority' => $this->normalizePriority($text),
            'status' => $this->normalizeStatus($text),
            'progress' => $this->normalizeProgress($text),
            'start_date', 'deadline' => $this->normalizeDate($value, $text),
            'est_hours' => $this->normalizeHours($text),
            default => $text,
        };
    }

    private function normalizePriority(string $value): string
    {
        return match (Str::slug($value, '_')) {
            'high', 'urgent', 'critical', 'blocker' => TaskPriority::High->value,
            'medium', 'normal', 'standard', 'moderate' => TaskPriority::Medium->value,
            'low', 'minor' => TaskPriority::Low->value,
            default => $value,
        };
    }

    private function normalizeStatus(string $value): string
    {
        return match (Str::slug($value, '_')) {
            'not_yet_started', 'not_started', 'todo', 'to_do', 'new', 'open', 'pending' => WorkStatus::NotStarted->value,
            'processing', 'in_progress', 'inprogress', 'ongoing', 'started', 'in_development' => WorkStatus::Processing->value,
            'finished', 'complete', 'completed', 'done', 'closed' => WorkStatus::Finished->value,
            default => $value,
        };
    }

    private function normalizeProgress(string $value): string
    {
        $normalized = preg_replace('/\s*%(\s*(complete|completed|done))?$/i', '', $value);

        return trim($normalized ?? $value);
    }

    private function normalizeHours(string $value): string
    {
        $normalized = preg_replace('/\s*(hours?|hrs?)$/i', '', $value);

        return trim($normalized ?? $value);
    }

    private function normalizeDate(mixed $value, string $text): string
    {
        if ((is_int($value) || is_float($value)) && $value > 0 && $value < 2958466) {
            return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
        }

        $formats = [
            '!Y-m-d', '!Y/m/d', '!Y.m.d', '!m/d/Y', '!d/m/Y', '!m-d-Y', '!d-m-Y',
            '!m/d/y', '!d/m/y', '!m-d-y', '!d-m-y', '!j M Y', '!M j, Y',
            '!Y-m-d H:i:s', '!m/d/Y H:i:s', '!d/m/Y H:i:s',
        ];

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $text);
            $errors = DateTimeImmutable::getLastErrors();

            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return $text;
    }

    private function normalizeRow(array $row): array
    {
        $normalizedRow = array_fill_keys(self::HEADERS, null);

        foreach (self::HEADERS as $header) {
            if (array_key_exists($header, $row)) {
                $normalizedRow[$header] = $this->normalizeCellValue($header, $row[$header]);
            }
        }

        return $normalizedRow;
    }

    /**
     * @param  list<array{line: int, data: array<string, mixed>}>  $rows
     * @return EloquentCollection<int, ProjectTask>
     */
    private function persistRows(Module $module, array $rows, ?int $mainTaskId = null): EloquentCollection
    {
        $validatedRows = $this->validateRows($rows);
        $usersByIdentity = $this->findActiveUsers($validatedRows);
        $importRows = $this->resolveAssignments($validatedRows, $usersByIdentity);

        $tasks = DB::transaction(function () use ($module, $importRows, $mainTaskId): EloquentCollection {
            $nextSortOrder = (int) $module->tasks()->max('sort_order') + 1;
            $tasks = new EloquentCollection;

            foreach ($importRows as $row) {
                $data = $row['data'];
                $progress = filled($data['progress'] ?? null) ? (float) $data['progress'] : 0.0;
                $task = $module->tasks()->make([
                    'name' => $data['name'],
                    'main_task_id' => $mainTaskId,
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
     * @param  list<array{line: int, data: array<string, string|null>}>  $rows
     * @return list<array{line: int, data: array<string, mixed>}>
     */
    private function validateRows(array $rows): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'assignee_email' => ['required', 'string', 'max:255'],
            'assigned_by_email' => ['nullable', 'string', 'max:255'],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'status' => ['nullable', Rule::enum(WorkStatus::class)],
            'progress' => ['nullable', 'numeric', 'between:0,100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'deadline' => ['nullable', 'date_format:Y-m-d'],
            'est_hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ];
        $messages = [
            'name.required' => 'Task name is required.',
            'assignee_email.required' => 'Assignee email or full name is required.',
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
        $identities = [];

        foreach ($rows as $row) {
            $identities[] = Str::lower(trim($row['data']['assignee_email']));

            if (filled($row['data']['assigned_by_email'] ?? null)) {
                $identities[] = Str::lower(trim($row['data']['assigned_by_email']));
            }
        }

        $usersByIdentity = [];
        foreach (array_chunk(array_values(array_unique($identities)), 400) as $identityChunk) {
            $users = User::query()
                ->where('status', EmployeeStatus::Active->value)
                ->where(function ($query) use ($identityChunk): void {
                    $query->whereIn(DB::raw('LOWER(email)'), $identityChunk)
                        ->orWhereIn(DB::raw('LOWER(name)'), $identityChunk);
                })
                ->get(['id', 'email', 'name', 'position']);

            foreach ($users as $user) {
                $usersByIdentity[Str::lower($user->email)][$user->id] = $user;
                $usersByIdentity[Str::lower($user->name)][$user->id] = $user;
            }
        }

        return array_map('array_values', $usersByIdentity);
    }

    /**
     * @param  list<array{line: int, data: array<string, mixed>}>  $rows
     * @param  array<string, list<User>>  $usersByIdentity
     * @return list<array{line: int, data: array<string, mixed>, assignee: User, assignedBy: User|null}>
     */
    private function resolveAssignments(array $rows, array $usersByIdentity): array
    {
        $importRows = [];
        $errors = [];

        foreach ($rows as $row) {
            $data = $row['data'];
            $rowErrors = [];
            $assigneeMatches = $usersByIdentity[Str::lower(trim($data['assignee_email']))] ?? [];
            $assignee = count($assigneeMatches) === 1 ? $assigneeMatches[0] : null;

            if ($assignee === null) {
                $rowErrors[] = count($assigneeMatches) > 1
                    ? 'Assignee matches multiple active employees. Use an email address to identify the person.'
                    : 'Assignee must match an active employee by email or full name.';
            }

            $assignedBy = null;
            $assignedByEmail = $data['assigned_by_email'] ?? null;

            if (filled($assignedByEmail)) {
                $assignedByMatches = $usersByIdentity[Str::lower(trim($assignedByEmail))] ?? [];
                $assignedByCandidate = count($assignedByMatches) === 1 ? $assignedByMatches[0] : null;

                if ($assignedByCandidate === null || ! $assignedByCandidate->isLeader()) {
                    $rowErrors[] = 'Assigned by must match an active leader by email or full name.';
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
