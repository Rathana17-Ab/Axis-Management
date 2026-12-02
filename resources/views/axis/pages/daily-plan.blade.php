<div id="page-daily-plan" @class(['app-page', 'active-page' => $initialPage === 'daily-plan', 'space-y-5'])>
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 pt-1">
        <div>
            <h1 class="text-xl font-bold text-white tracking-tight">Daily Plan</h1>
            <p class="text-xs text-slate-300/90 mt-1 max-w-3xl">
                @if ($canManageTasks)
                    Assign tasks for a day, then save to post the plan to the team's Telegram group.
                @else
                    The tasks planned for a selected date.
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <label for="daily-plan-date" class="text-xs font-medium text-slate-300">
                Plan date
                <input type="date" id="daily-plan-date" onchange="renderDailyPlan()" class="ent-input axis-select-control block mt-1">
            </label>
            @if ($canManageTasks)
                <label for="daily-plan-add-task" class="sr-only">Add a task to the plan</label>
                <select id="daily-plan-add-task" aria-label="Choose a task to add to the plan" class="ent-input axis-select-control w-64 max-w-full"></select>
                <button type="button" onclick="addDailyPlanTask()" class="btn-glass px-3.5 py-2 text-xs font-semibold">Add to plan</button>
                <button type="button" onclick="openDailyPlanTaskCreate()" class="btn-glass px-3.5 py-2 text-xs font-semibold">New task</button>
            @endif
        </div>
    </div>

    <section class="ent-card overflow-hidden" aria-labelledby="daily-plan-tasks-heading">
        <div class="px-5 py-4 border-b border-sky-400/15 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="daily-plan-tasks-heading" class="text-sm font-bold text-white">Planned tasks</h2>
                <p id="daily-plan-summary" class="text-xs text-slate-400 mt-1" aria-live="polite"></p>
            </div>
            <div id="daily-plan-telegram-status" class="text-xs text-right" aria-live="polite"></div>
        </div>
        <div id="daily-plan-filter-bar" class="px-5 py-3 border-b border-white/[0.06] flex flex-wrap items-center gap-2">
            <label class="axis-field-shell axis-command-search flex items-center">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" id="dp-flt-search" oninput="setDailyPlanFilter('search', this.value)"
                    placeholder="Search task, product or person…" aria-label="Search the plan">
                <button type="button" id="dp-flt-clear-search" onclick="document.getElementById('dp-flt-search').value = ''; setDailyPlanFilter('search', '')" class="hidden axis-field-shell__clear" aria-label="Clear search">&times;</button>
            </label>
            <select id="dp-flt-product" onchange="setDailyPlanFilter('product', this.value)" class="ent-input axis-select-control" aria-label="Filter by product">
                <option value="all">All products</option>
            </select>
            <select id="dp-flt-assignee" onchange="setDailyPlanFilter('assignee', this.value)" class="ent-input axis-select-control" aria-label="Filter by person">
                <option value="all">Everyone</option>
            </select>
            <select id="dp-flt-status" onchange="setDailyPlanFilter('status', this.value)" class="ent-input axis-select-control" aria-label="Filter by status">
                <option value="all">All statuses</option>
                @foreach (\App\Enums\WorkStatus::cases() as $workStatus)
                    <option value="{{ $workStatus->value }}">{{ $workStatus->value }}</option>
                @endforeach
            </select>
            <select id="dp-flt-priority" onchange="setDailyPlanFilter('priority', this.value)" class="ent-input axis-select-control" aria-label="Filter by priority">
                <option value="all">All priorities</option>
                @foreach (\App\Enums\TaskPriority::cases() as $taskPriority)
                    <option value="{{ $taskPriority->value }}">{{ $taskPriority->value }}</option>
                @endforeach
            </select>
            <button type="button" id="dp-flt-reset" onclick="clearDailyPlanFilters()" class="hidden btn-glass px-3 py-2 text-xs font-semibold">Clear filters</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full ent-table text-left border-collapse">
                <thead>
                    <tr>
                        <th class="py-3 px-3">Task</th>
                        <th class="py-3 px-3">Product</th>
                        <th class="py-3 px-3">Assigned to</th>
                        <th class="py-3 px-3">Priority</th>
                        <th class="py-3 px-3">Progress</th>
                        <th class="py-3 px-3">Status</th>
                        <th class="py-3 px-3">Task dates</th>
                        @if ($canManageTasks)
                            <th class="py-3 px-3"><span class="sr-only">Remove</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody id="daily-plan-tasks-tbody"></tbody>
            </table>
        </div>

        @if ($canManageTasks)
            <div class="px-5 py-4 border-t border-white/[0.06] flex flex-wrap items-center justify-end gap-3">
                <span id="daily-plan-save-hint" class="text-xs text-slate-400"></span>
                <button type="button" id="daily-plan-save" onclick="saveDailyPlan()" class="btn-primary-glass px-4 py-2 text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-brands fa-telegram text-sm" aria-hidden="true"></i>
                    <span id="daily-plan-save-label">Save &amp; send to Telegram</span>
                </button>
            </div>
        @endif
    </section>
</div>
