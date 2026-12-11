<?php

namespace App\Services;

use App\Enums\EmployeeStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Module;
use App\Models\ProjectTask;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        'actual_time',
        'issue_note',
    ];

    /**
     * Words that may surround a column's real name without changing its meaning ("Task Deadline Date").
     */
    private const FILLER_WORDS = ['task', 'tasks', 'the', 'of', 'date', 'dates', 'time', 'name', 'field', 'column', 'col', 'by', 'for', 'a', 'an', 'item'];

    private const MAX_ROWS = 5000;

    private const MAX_COLUMNS = 200;

    private const MAX_ERRORS = 50;

    private const HEADER_ALIASES = [
        'name' => [
            'name', 'task name', 'task title', 'title', 'task', 'tasks', 'activity', 'to do', 'todo',
            'subject', 'work item', 'work item name', 'action item', 'summary', 'item', 'story', 'ticket', 'feature', 'deliverable', 'work',
            'job', 'job name', 'activity name', 'topic', 'objective',
        ],
        'description' => ['description', 'task description', 'details', 'detail', 'task details', 'remark', 'remarks', 'desc', 'descriptions', 'information', 'info', 'explanation', 'scope', 'specification'],
        'issue_note' => [
            'issue_note', 'issue note', 'issue notes', 'issues', 'issue', 'dev note', 'dev notes', 'developer note', 'developer notes',
            'note', 'notes', 'comment', 'comments', 'problem', 'problems', 'bug', 'bugs', 'blocker', 'blockers', 'encountered',
        ],
        'assignee_email' => [
            'assignee_email', 'assignee email', 'assignee', 'assignee name', 'employee', 'employee name',
            'handler', 'handler name', 'owner', 'assigned to', 'assigned to email', 'assigned employee',
            'developer', 'resource', 'assigned', 'assign to', 'assigned person', 'responsible', 'person in charge', 'pic', 'staff', 'member',
            'team member', 'engineer', 'programmer', 'worker', 'doer', 'dev',
        ],
        'assigned_by_email' => [
            'assigned_by_email', 'assigned by email', 'assigned by', 'assigned by name', 'assigner',
            'leader', 'lead', 'created by', 'manager', 'requester', 'reporter', 'assigner name', 'assign by', 'assigned from', 'given by',
            'delegated by', 'supervisor', 'requested by', 'task leader', 'team lead', 'team leader',
        ],
        'priority' => ['priority', 'task priority', 'importance', 'urgency', 'prio', 'priority level'],
        'status' => ['status', 'task status', 'work status', 'state', 'stage', 'task state', 'current status', 'progress status', 'condition', 'phase'],
        'progress' => ['progress', 'progress %', 'progress percent', 'completion', 'completion %', 'percent complete', 'percent', 'complete', 'done',
            'percentage', 'pct', 'percent done', 'progress percentage',
        ],
        'start_date' => [
            'start_date', 'start date', 'start', 'started on', 'begin date', 'begin', 'from', 'start day', 'starting date', 'begin on',
            'planned start', 'kick off', 'kickoff', 'commence', 'commencement date', 'date started',
        ],
        'deadline' => [
            'deadline', 'due date', 'due', 'end date', 'end', 'target date', 'finish date', 'finish', 'dead line', 'due on', 'end day',
            'ending date', 'planned end', 'completion date', 'delivery date', 'target', 'eta', 'expected date', 'finish on',
        ],
        'est_hours' => [
            'est_hours', 'est hours', 'estimated hours', 'hours', 'hours estimate', 'time estimate',
            'estimated time', 'estimate hours', 'est', 'estimate', 'estimated', 'estimation', 'planned hours', 'plan hours',
            'budget hours', 'allocated hours', 'man hours', 'manhours', 'est time', 'planned time',
        ],
        'actual_time' => [
            'actual_time', 'actual time', 'actual', 'actual hours', 'act time', 'time spent', 'spent time', 'time logged', 'logged time',
            'time tracked', 'tracked time', 'worked time', 'time worked', 'hours spent', 'spent hours', 'actual spent', 'actual duration',
            'real time', 'time taken', 'taken time', 'timer', 'elapsed', 'elapsed time', 'working time',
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
                $reader->setInputEncoding(Csv::GUESS_ENCODING);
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
        return count(array_unique($this->mapHeaders($headers)));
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
            [$headerIndex, $headerMap] = $this->guessHeaderRow($sheetRows);
        }

        $bodyRows = array_slice($sheetRows, $headerIndex + 1);

        // With no readable headers the first column is assumed to be the name, unless it is only a row number.
        if ($headerMap === [0 => 'name'] && $this->looksLikeRunningNumber(array_values(array_filter(array_column($bodyRows, 0), 'is_scalar')))) {
            $headerMap = [];
        }

        $headerMap = $this->inferUnmappedColumns($bodyRows, $headerMap);

        $rows = [];

        foreach (array_slice($sheetRows, $headerIndex + 1, null, true) as $index => $values) {
            if ($this->isBlankRow($values)) {
                continue;
            }

            $data = array_fill_keys(self::HEADERS, null);

            foreach ($headerMap as $headerIndex => $canonicalHeader) {
                $data[$canonicalHeader] ??= $this->normalizeCellValue(
                    $canonicalHeader,
                    $values[$headerIndex] ?? null,
                );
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
     * Columns whose header is not recognised are matched by what they contain: statuses, priorities, dates,
     * percentages, hours, people who exist in the team, and the longest free text for the description.
     * Only task fields that no header already claimed are filled.
     *
     * @param  list<list<mixed>>  $bodyRows
     * @param  array<int, string>  $headerMap
     * @return array<int, string>
     */
    private function inferUnmappedColumns(array $bodyRows, array $headerMap): array
    {
        $bodyRows = array_values(array_filter($bodyRows, fn (array $row): bool => ! $this->isBlankRow($row)));

        if ($bodyRows === []) {
            return $headerMap;
        }

        $columnCount = max(array_map('count', array_slice($bodyRows, 0, 200)));
        $people = $this->activePeopleKeys();
        $claimed = array_flip($headerMap);
        $found = ['status' => [], 'priority' => [], 'progress' => [], 'date' => [], 'person' => [], 'hours' => [], 'clock' => [], 'number' => [], 'text' => []];

        for ($column = 0; $column < $columnCount; $column++) {
            if (isset($headerMap[$column])) {
                continue;
            }

            $values = [];

            foreach (array_slice($bodyRows, 0, 200) as $row) {
                $value = $row[$column] ?? null;

                if (is_scalar($value) && trim((string) $value) !== '') {
                    $values[] = $value;
                }
            }

            if ($values === []) {
                continue;
            }

            $share = fn (callable $test): float => count(array_filter($values, $test)) / count($values);
            $text = static fn (mixed $value): string => trim((string) $value);

            if ($share(fn ($v): bool => in_array($this->normalizeStatus($text($v)), array_column(WorkStatus::cases(), 'value'), true)) >= 0.6) {
                $found['status'][] = $column;
            } elseif ($share(fn ($v): bool => TaskPriority::tryFrom($this->normalizePriority($text($v))) !== null) >= 0.6) {
                $found['priority'][] = $column;
            } elseif ($share(fn ($v): bool => preg_match('/^\d+(\.\d+)?\s*%$/', $text($v)) === 1) >= 0.6) {
                $found['progress'][] = $column;
            } elseif ($share(fn ($v): bool => preg_match('/^\d+:\d{2}(:\d{2})?$/', $text($v)) === 1) >= 0.6) {
                $found['clock'][] = $column;
            } elseif ($share(fn ($v): bool => $this->looksLikeDate($v)) >= 0.6) {
                $found['date'][] = $column;
            } elseif ($share(fn ($v): bool => isset($people[$this->personKey($v)]) || filter_var($text($v), FILTER_VALIDATE_EMAIL) !== false) >= 0.5) {
                $found['person'][] = $column;
            } elseif ($share(fn ($v): bool => preg_match('/^\d+(\.\d+)?\s*(hours?|hrs?|h)$/i', $text($v)) === 1) >= 0.8) {
                $found['hours'][] = $column;
            } elseif ($share(fn ($v): bool => is_numeric($text($v)) && (float) $text($v) >= 0 && (float) $text($v) <= 999) >= 0.8 && ! $this->looksLikeRunningNumber($values)) {
                $found['number'][$column] = $values;
            } else {
                $found['text'][$column] = array_sum(array_map(static fn ($v): int => mb_strlen((string) $v), $values)) / count($values);
            }
        }

        $assign = function (string $field, int $column) use (&$headerMap, &$claimed): void {
            if (! isset($claimed[$field])) {
                $headerMap[$column] = $field;
                $claimed[$field] = true;
            }
        };

        foreach ($found['status'] as $column) {
            $assign('status', $column);
        }

        foreach ($found['priority'] as $column) {
            $assign('priority', $column);
        }

        foreach ($found['progress'] as $column) {
            $assign('progress', $column);
        }

        // Clock-style values (1:30:00) are logged time; "4h" style columns are the estimate first, then the actual time.
        foreach ($found['clock'] as $column) {
            $assign('actual_time', $column);
        }

        foreach ($found['hours'] as $position => $column) {
            $assign($position === 0 && ! isset($claimed['est_hours']) ? 'est_hours' : 'actual_time', $column);
        }

        // A bare number column is a progress figure when it looks like percentages (steps of 5 reaching 0 or 100), otherwise hours.
        foreach ($found['number'] as $column => $values) {
            $numbers = array_map('floatval', $values);
            $looksLikePercent = max($numbers) <= 100
                && array_filter($numbers, static fn (float $n): bool => fmod($n, 5.0) !== 0.0) === []
                && (in_array(100.0, $numbers, true) || in_array(0.0, $numbers, true));

            if ($looksLikePercent && ! isset($claimed['progress'])) {
                $assign('progress', $column);
            } else {
                $assign(isset($claimed['est_hours']) ? 'actual_time' : 'est_hours', $column);
            }
        }

        foreach ($found['date'] as $position => $column) {
            $assign(count($found['date']) === 1 || $position > 0 ? 'deadline' : 'start_date', $column);
        }

        foreach ($found['person'] as $position => $column) {
            $assign($position === 0 ? 'assignee_email' : 'assigned_by_email', $column);
        }

        if (! isset($claimed['description']) && $found['text'] !== []) {
            arsort($found['text']);
            $column = array_key_first($found['text']);

            if (! isset($claimed['name'])) {
                $assign('name', $column);
            } elseif ($found['text'][$column] >= 20) {
                $assign('description', $column);
            }
        }

        return $headerMap;
    }

    /**
     * A column of whole numbers that only counts up (1, 2, 3 …) is a row number or ID, not hours or progress.
     *
     * @param  list<mixed>  $values
     */
    private function looksLikeRunningNumber(array $values): bool
    {
        if (count($values) < 3) {
            return false;
        }

        $numbers = array_map('floatval', $values);

        return count(array_unique($numbers)) === count($numbers)
            && array_filter($numbers, static fn (float $n): bool => floor($n) !== $n) === []
            && $numbers === array_values(array_unique($numbers))
            && $numbers === (static function (array $sorted): array {
                sort($sorted);

                return $sorted;
            })($numbers);
    }

    /**
     * True when any cell is clearly data rather than a label: a date, status, priority, percentage or a known person.
     *
     * @param  list<mixed>  $row
     */
    private function rowHasTypedCell(array $row): bool
    {
        $people = $this->activePeopleKeys();

        foreach ($row as $cell) {
            if (! is_scalar($cell) || trim((string) $cell) === '') {
                continue;
            }

            $text = trim((string) $cell);

            if ($this->looksLikeDate($cell)
                || isset($people[$this->personKey($cell)])
                || in_array($this->normalizeStatus($text), array_column(WorkStatus::cases(), 'value'), true)
                || TaskPriority::tryFrom($this->normalizePriority($text)) !== null
                || preg_match('/^\d+(\.\d+)?\s*%$/', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeDate(mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            return $value > 20000 && $value < 2958466;
        }

        $text = trim((string) $value);

        return ! is_numeric($text) && $this->isValidDate($this->normalizeDate($value, $text));
    }

    /**
     * @return array<string, true>
     */
    private function activePeopleKeys(): array
    {
        $keys = [];

        foreach (User::query()->where('status', EmployeeStatus::Active->value)->get(['name', 'email']) as $user) {
            $keys[$this->personKey($user->name)] = true;
            $keys[$this->personKey($user->email)] = true;
        }

        return $keys;
    }

    /**
     * Problems that did not stop the import (skipped rows, unmatched people, ignored values).
     *
     * @var list<string>
     */
    private array $warnings = [];

    /**
     * Messages about data that was skipped or left blank during the last import or preview.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * A file without a recognisable "task name" header is still read: the first row is the header when it
     * names any known field (the name then sits in the first unrecognised column), and otherwise every row is a task name.
     *
     * @param  list<list<mixed>>  $sheetRows
     * @return array{0: int, 1: array<int, string>}
     */
    private function guessHeaderRow(array $sheetRows): array
    {
        foreach (array_slice($sheetRows, 0, 20, true) as $index => $candidate) {
            if ($this->isBlankRow($candidate)) {
                continue;
            }

            $map = $this->mapHeaders($candidate);

            if ($map === []) {
                $next = null;

                foreach (array_slice($sheetRows, $index + 1, null, true) as $following) {
                    if (! $this->isBlankRow($following)) {
                        $next = $following;

                        break;
                    }
                }

                $looksLikeHeader = $next !== null
                    && ! $this->rowHasTypedCell($candidate)
                    && $this->rowHasTypedCell($next);

                return $looksLikeHeader ? [$index, [0 => 'name']] : [-1, [0 => 'name']];
            }

            foreach ($candidate as $column => $cell) {
                if (! isset($map[$column]) && is_scalar($cell) && trim((string) $cell) !== '') {
                    $map[$column] = 'name';

                    return [$index, $map];
                }
            }

            $map[0] = 'name';

            return [$index, $map];
        }

        $this->reject(['The task list does not contain any task rows.']);
    }

    /**
     * @param  list<mixed>  $headers
     * @return array<int, string>
     */
    private function mapHeaders(array $headers): array
    {
        $aliases = $this->headerAliases();
        $normalizedHeaders = [];

        foreach ($headers as $index => $header) {
            $header = trim((string) $header);
            if ($index === 0) {
                $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
            }

            $normalizedHeaders[$index] = $this->normalizeHeader($header);
        }

        $mappedHeaders = [];

        foreach ($normalizedHeaders as $index => $normalizedHeader) {
            if (isset($aliases[$normalizedHeader])) {
                $mappedHeaders[$index] = $aliases[$normalizedHeader];
            }
        }

        // Headers that are not an exact known name are matched by sound-alike: spacing, case, typos and extra words.
        $claimed = array_flip($mappedHeaders);

        foreach ($normalizedHeaders as $index => $normalizedHeader) {
            if (isset($mappedHeaders[$index]) || $normalizedHeader === '') {
                continue;
            }

            $field = $this->guessHeaderField($normalizedHeader);

            if ($field !== null && ! isset($claimed[$field])) {
                $mappedHeaders[$index] = $field;
                $claimed[$field] = true;
            }
        }

        ksort($mappedHeaders);

        return $mappedHeaders;
    }

    /**
     * Best guess for a header that is not an exact alias: the same letters with different spacing ("Dead Line"),
     * a small typo or swapped letters ("Prioirty"), or the known name plus harmless words ("Task Deadline Date").
     * Returns null when nothing is close enough or two different columns are equally close.
     */
    private function guessHeaderField(string $normalizedHeader): ?string
    {
        $compact = str_replace('_', '', $normalizedHeader);

        if (strlen($compact) < 4) {
            return null;
        }

        $headerTokens = explode('_', $normalizedHeader);
        $scores = [];

        foreach (self::HEADER_ALIASES as $field => $names) {
            foreach ($names as $name) {
                $alias = $this->normalizeHeader($name);
                $aliasCompact = str_replace('_', '', $alias);
                $score = null;

                if ($compact === $aliasCompact) {
                    $score = 0.0;
                } elseif (strlen($aliasCompact) >= 4 && abs(strlen($compact) - strlen($aliasCompact)) <= 2) {
                    $distance = $this->editDistance($compact, $aliasCompact);

                    if ($distance <= max(1, intdiv(strlen($aliasCompact), 5))) {
                        $score = (float) $distance;
                    }
                }

                if ($score === null && $field !== 'name' && strlen($aliasCompact) >= 5) {
                    $aliasTokens = explode('_', $alias);

                    if (array_diff($aliasTokens, $headerTokens) === [] && array_diff(array_diff($headerTokens, $aliasTokens), self::FILLER_WORDS) === []) {
                        $score = 1.5;
                    }
                }

                if ($score !== null && $score < ($scores[$field] ?? INF)) {
                    $scores[$field] = $score;
                }
            }
        }

        if ($scores === []) {
            return null;
        }

        asort($scores);
        $fields = array_keys($scores);
        $best = $scores[$fields[0]];

        if (isset($fields[1]) && $scores[$fields[1]] === $best) {
            return null;
        }

        return $fields[0];
    }

    /**
     * Edit distance in which swapping two neighbouring letters counts as one change.
     */
    private function editDistance(string $a, string $b): int
    {
        $lengthA = strlen($a);
        $lengthB = strlen($b);
        $table = [];

        for ($i = 0; $i <= $lengthA; $i++) {
            $table[$i][0] = $i;
        }

        for ($j = 0; $j <= $lengthB; $j++) {
            $table[0][$j] = $j;
        }

        for ($i = 1; $i <= $lengthA; $i++) {
            for ($j = 1; $j <= $lengthB; $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $table[$i][$j] = min($table[$i - 1][$j] + 1, $table[$i][$j - 1] + 1, $table[$i - 1][$j - 1] + $cost);

                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $table[$i][$j] = min($table[$i][$j], $table[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $table[$lengthA][$lengthB];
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
                    'emp_id' => $row['assignee']?->id,
                    'assigned_by_id' => $row['assignedBy']?->id,
                    'est_hours' => filled($data['est_hours'] ?? null) ? (float) $data['est_hours'] : 8,
                    'act_seconds' => filled($data['actual_time'] ?? null) ? (int) $data['actual_time'] : 0,
                    'sort_order' => $nextSortOrder++,
                ]);

                $task->applyProgress($progress);

                if (filled($data['status'] ?? null)) {
                    $task->applyStatus(WorkStatus::from($data['status']));
                }

                $task->save();

                if (filled($data['issue_note'] ?? null)) {
                    $task->issueNotes()->create([
                        'category' => config('axis.issue_categories')[0],
                        'severity' => IssueSeverity::Medium,
                        'status' => IssueStatus::Open,
                        'encountered' => $data['issue_note'],
                        'author_name' => auth()->user()?->name ?? 'Import',
                    ]);
                }

                $tasks->push($task);
            }

            return $tasks->load(['issueNotes', 'employee', 'assignedBy']);
        });

        return $tasks;
    }

    /**
     * Clean every row instead of rejecting the file: only a task name is needed, and any value that cannot be
     * understood is left blank (the task default applies) and reported as a warning.
     *
     * @param  list<array{line: int, data: array<string, string|null>}>  $rows
     * @return list<array{line: int, data: array<string, mixed>}>
     */
    private function validateRows(array $rows): array
    {
        $this->warnings = [];
        $cleanRows = [];

        foreach ($rows as $row) {
            $data = $row['data'];
            $name = trim((string) ($data['name'] ?? ''));

            if ($name === '') {
                $this->warnings[] = "Row {$row['line']} was skipped because it has no task name.";

                continue;
            }

            $data['name'] = mb_substr($name, 0, 255);
            $data['description'] = filled($data['description'] ?? null) ? mb_substr((string) $data['description'], 0, 10000) : null;
            $data['issue_note'] = filled($data['issue_note'] ?? null) ? mb_substr((string) $data['issue_note'], 0, 10000) : null;

            if (filled($data['priority'] ?? null) && TaskPriority::tryFrom((string) $data['priority']) === null) {
                $this->warnings[] = "Row {$row['line']}: priority \"{$data['priority']}\" was not recognised, so the default was used.";
                $data['priority'] = null;
            }

            if (filled($data['status'] ?? null) && WorkStatus::tryFrom((string) $data['status']) === null) {
                $this->warnings[] = "Row {$row['line']}: status \"{$data['status']}\" was not recognised, so the default was used.";
                $data['status'] = null;
            }

            if (filled($data['progress'] ?? null)) {
                $data['progress'] = is_numeric($data['progress']) ? (string) max(0, min(100, (float) $data['progress'])) : null;
            }

            foreach (['start_date', 'deadline'] as $dateField) {
                if (filled($data[$dateField] ?? null) && ! $this->isValidDate((string) $data[$dateField])) {
                    $this->warnings[] = "Row {$row['line']}: {$dateField} \"{$data[$dateField]}\" is not a date, so it was left empty.";
                    $data[$dateField] = null;
                }
            }

            if (filled($data['est_hours'] ?? null)) {
                $data['est_hours'] = $this->parseHours((string) $data['est_hours']);
            }

            if (filled($data['actual_time'] ?? null)) {
                $seconds = $this->parseActualSeconds((string) $data['actual_time']);

                if ($seconds === null) {
                    $this->warnings[] = "Row {$row['line']}: actual time \"{$data['actual_time']}\" is not a time, so it was left empty.";
                }

                $data['actual_time'] = $seconds === null ? null : (string) $seconds;
            }

            $cleanRows[] = ['line' => $row['line'], 'data' => $data];
        }

        if ($cleanRows === []) {
            $this->reject(['The task list does not contain any task rows with a task name.']);
        }

        return $cleanRows;
    }

    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * Accepts 4, 4.5, "4h", "1:30" or "1:00:03" and returns hours as a number, or null when unreadable.
     */
    private function parseHours(string $value): ?string
    {
        $value = trim($value);

        if (is_numeric($value)) {
            return (string) max(0, min(999999, (float) $value));
        }

        if (preg_match('/^(\d+):(\d{1,2})(?::(\d{1,2}))?$/', $value, $parts) === 1) {
            return (string) round(((int) $parts[1]) + ((int) $parts[2]) / 60 + ((int) ($parts[3] ?? 0)) / 3600, 2);
        }

        return null;
    }

    /**
     * Accepts "1:00:03" or "1:30" (hours:minutes), "2h", "45m", "1h 30m" or a plain number of hours and returns whole seconds, or null when unreadable.
     */
    private function parseActualSeconds(string $value): ?int
    {
        $value = trim($value);

        if (is_numeric($value)) {
            return (int) round(max(0, min(999999, (float) $value)) * 3600);
        }

        if (preg_match('/^(\d+):(\d{1,2})(?::(\d{1,2}))?$/', $value, $parts) === 1) {
            return ((int) $parts[1]) * 3600 + ((int) $parts[2]) * 60 + (int) ($parts[3] ?? 0);
        }

        if (preg_match('/^(?:(\d+(?:\.\d+)?)\s*(?:hours?|hrs?|h))?\s*(?:(\d+)\s*(?:minutes?|mins?|m))?$/i', $value, $parts) === 1 && ($parts[1] ?? '').($parts[2] ?? '') !== '') {
            return (int) round(((float) ($parts[1] ?? 0)) * 3600 + ((int) ($parts[2] ?? 0)) * 60);
        }

        return null;
    }

    private function personKey(mixed $value): string
    {
        return Str::lower(trim(preg_replace('/\s+/', ' ', (string) $value) ?? ''));
    }

    /**
     * @param  list<array{line: int, data: array<string, mixed>}>  $rows
     * @return array<string, list<User>>
     */
    private function findActiveUsers(array $rows): array
    {
        $identities = [];

        foreach ($rows as $row) {
            foreach (['assignee_email', 'assigned_by_email'] as $field) {
                if (filled($row['data'][$field] ?? null)) {
                    $identities[] = $this->personKey($row['data'][$field]);
                }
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
                $usersByIdentity[$this->personKey($user->email)][$user->id] = $user;
                $usersByIdentity[$this->personKey($user->name)][$user->id] = $user;
            }
        }

        return array_map('array_values', $usersByIdentity);
    }

    /**
     * Match the assignee and the person who assigned each task to an active user by email or full name.
     * Anyone who cannot be matched uniquely is left empty (and reported) instead of rejecting the file.
     *
     * @param  list<array{line: int, data: array<string, mixed>}>  $rows
     * @param  array<string, list<User>>  $usersByIdentity
     * @return list<array{line: int, data: array<string, mixed>, assignee: User|null, assignedBy: User|null}>
     */
    private function resolveAssignments(array $rows, array $usersByIdentity): array
    {
        $importRows = [];
        $unmatched = ['assignee_email' => [], 'assigned_by_email' => []];

        foreach ($rows as $row) {
            $data = $row['data'];
            $people = [];

            foreach (['assignee_email', 'assigned_by_email'] as $field) {
                $people[$field] = null;

                if (! filled($data[$field] ?? null)) {
                    continue;
                }

                $matches = $usersByIdentity[$this->personKey($data[$field])] ?? [];

                if (count($matches) === 1) {
                    $people[$field] = $matches[0];
                } else {
                    $unmatched[$field][trim((string) $data[$field])] = true;
                }
            }

            $importRows[] = [
                'line' => $row['line'],
                'data' => $data,
                'assignee' => $people['assignee_email'],
                'assignedBy' => $people['assigned_by_email'],
            ];
        }

        foreach (['assignee_email' => 'team member', 'assigned_by_email' => 'lead'] as $field => $label) {
            if ($unmatched[$field] !== []) {
                $this->warnings[] = 'No active user matched the '.$label.' '.implode(', ', array_map(static fn (string $name): string => "\"{$name}\"", array_slice(array_keys($unmatched[$field]), 0, 10))).'; those tasks were left without one.';
            }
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
