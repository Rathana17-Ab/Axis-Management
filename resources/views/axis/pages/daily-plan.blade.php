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
        <div class="flex flex-wrap items-center gap-2">
            <label for="daily-plan-date" class="sr-only">Plan date</label>
            <span class="axis-date-pick">
                <i class="fa-regular fa-calendar axis-date-pick__icon" aria-hidden="true"></i>
                <input type="date" id="daily-plan-date" oninput="dailyPlanDateInput(this)" onchange="dailyPlanDateInput(this)" onblur="dailyPlanDateBlur(this)" aria-label="Plan date" class="ent-input h-11 w-48 pr-3 rounded-xl">
            </span>
            @if ($canManageTasks)
                <button type="button" id="daily-plan-add-btn" data-dp-view="plans" onclick="openDailyPlanAdd()" class="axis-view-off btn-primary-glass h-11 px-4 rounded-xl text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>Add new plan
                </button>
                <button type="button" id="daily-plan-add-task-btn" data-dp-view="tasks" onclick="openDailyPlanAddTask()" class="btn-primary-glass h-11 px-4 rounded-xl text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>Add task
                </button>
                <button type="button" data-dp-view="tasks" onclick="openDailyPlanTaskCreate()" class="btn-primary-glass h-11 px-4 rounded-xl text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>New task
                </button>
            @endif
        </div>
    </div>

    <div class="axis-view-switch axis-view-switch--labeled inline-flex items-center" role="tablist" aria-label="Daily Plan view">
        <button type="button" role="tab" id="dp-view-plans" data-dp-switch="plans" aria-selected="false" onclick="setDailyPlanView('plans')" class="axis-view-switch__btn">
            <i class="fa-regular fa-clipboard" aria-hidden="true"></i>Plans <span class="axis-view-switch__count" id="dp-view-count-plans">0</span>
        </button>
        <button type="button" role="tab" id="dp-view-tasks" data-dp-switch="tasks" aria-selected="true" onclick="setDailyPlanView('tasks')" class="axis-view-switch__btn is-active">
            <i class="fa-solid fa-list-check" aria-hidden="true"></i>Tasks <span class="axis-view-switch__count" id="dp-view-count-tasks">0</span>
        </button>
    </div>

    <section class="ent-card" aria-labelledby="daily-plan-tasks-heading">
        <div class="px-5 py-4 border-b border-sky-400/15 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="daily-plan-tasks-heading" class="text-sm font-bold text-white">Planned tasks</h2>
                <p id="daily-plan-summary" class="text-xs text-slate-400 mt-1" aria-live="polite"></p>
            </div>
            <div id="daily-plan-telegram-status" class="text-xs text-right" aria-live="polite"></div>
        </div>
        <div id="daily-plan-filter-bar" class="sticky-filter-dock axis-command-bar axis-daily-plan-filter-bar">
            <label class="axis-field-shell axis-command-search flex items-center">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" id="dp-flt-search" oninput="setDailyPlanFilter('search', this.value)"
                    placeholder="Search task, product or person…" aria-label="Search the plan">
                <button type="button" id="dp-flt-clear-search" onclick="document.getElementById('dp-flt-search').value = ''; setDailyPlanFilter('search', '')" class="hidden axis-field-shell__clear" aria-label="Clear search">&times;</button>
            </label>
            <select id="dp-flt-plan-name" data-dp-view="plans" onchange="setDailyPlanFilter('planName', this.value)" class="ent-input axis-select-control" aria-label="Filter by plan name">
                <option value="all">All plans</option>
            </select>
            <select id="dp-flt-product" data-dp-view="tasks" onchange="setDailyPlanFilter('product', this.value)" class="ent-input axis-select-control" aria-label="Filter by product">
                <option value="all">All products</option>
            </select>
            <select id="dp-flt-assignee" data-dp-view="tasks" onchange="setDailyPlanFilter('assignee', this.value)" class="ent-input axis-select-control" aria-label="Filter by person">
                <option value="all">Everyone</option>
            </select>
            <select id="dp-flt-status" data-dp-view="tasks" onchange="setDailyPlanFilter('status', this.value)" class="ent-input axis-select-control" aria-label="Filter by status">
                <option value="all">All statuses</option>
                @foreach (\App\Enums\WorkStatus::cases() as $workStatus)
                    <option value="{{ $workStatus->value }}">{{ $workStatus->value }}</option>
                @endforeach
            </select>
            <select id="dp-flt-priority" data-dp-view="tasks" onchange="setDailyPlanFilter('priority', this.value)" class="ent-input axis-select-control" aria-label="Filter by priority">
                <option value="all">All priorities</option>
                @foreach (\App\Enums\TaskPriority::cases() as $taskPriority)
                    <option value="{{ $taskPriority->value }}">{{ $taskPriority->value }}</option>
                @endforeach
            </select>
            <button type="button" id="dp-flt-reset" onclick="clearDailyPlanFilters()" class="hidden btn-glass h-11 px-3 text-xs font-semibold whitespace-nowrap">Clear filters</button>
        </div>
        <div class="overflow-x-auto" data-dp-view="tasks">
            <table class="w-full min-w-[1200px] ent-table axis-wide-table text-left border-collapse">
                <thead>
                    <tr>
                        <th class="py-3 px-3 axis-sticky-left">Task</th>
                        <th class="py-3 px-3">Product</th>
                        <th class="py-3 px-3">Assigned to</th>
                        <th class="py-3 px-3">Assigned by</th>
                        <th class="py-3 px-3">Priority</th>
                        <th class="py-3 px-3">Progress</th>
                        <th class="py-3 px-3">Status</th>
                        <th class="py-3 px-3">Task dates</th>
                        @if ($canManageTasks)
                            <th class="py-3 px-3 text-right axis-sticky-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody id="daily-plan-tasks-tbody"></tbody>
            </table>
        </div>
        <div class="overflow-x-auto axis-view-off" data-dp-view="plans">
            <table class="w-full min-w-[960px] ent-table axis-wide-table text-left border-collapse">
                <thead>
                    <tr>
                        <th class="py-3 px-3 axis-sticky-left">Plan</th>
                        <th class="py-3 px-3">Product</th>
                        <th class="py-3 px-3">Department</th>
                        <th class="py-3 px-3">People</th>
                        <th class="py-3 px-3">Sub tasks</th>
                        <th class="py-3 px-3">Plan date</th>
                        @if ($canManageTasks)
                            <th class="py-3 px-3 text-right axis-sticky-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody id="daily-plan-plans-tbody"></tbody>
            </table>
        </div>

        @if ($canManageTasks)
            <div class="px-5 py-4 border-t border-white/[0.06] flex flex-wrap items-center justify-end gap-3">
                <span id="daily-plan-save-hint" class="text-xs text-slate-400"></span>
                <button type="button" onclick="copyDailyPlanTelegram()" class="btn-glass px-4 py-2 text-xs font-semibold inline-flex items-center gap-2" title="Copy the plan as text to paste into any Telegram chat">
                    <i class="fa-solid fa-copy text-sm" aria-hidden="true"></i>
                    <span>Copy for Telegram</span>
                </button>
                <button type="button" onclick="openDailyPlanPreview()" class="btn-glass px-4 py-2 text-xs font-semibold inline-flex items-center gap-2" title="Check and edit the Telegram message before sending it">
                    <span class="axis-preview-icon" aria-hidden="true"><i class="fa-regular fa-file-lines"></i><i class="fa-solid fa-magnifying-glass"></i></span>
                    <span>Preview</span>
                </button>
                <button type="button" id="daily-plan-save" onclick="saveDailyPlan()" class="btn-primary-glass px-4 py-2 text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-brands fa-telegram text-sm" aria-hidden="true"></i>
                    <span id="daily-plan-save-label">Save &amp; send to Telegram</span>
                </button>
            </div>
        @endif
    </section>
</div>
