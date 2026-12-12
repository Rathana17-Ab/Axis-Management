<div id="page-daily-plan" @class(['app-page', 'active-page' => $initialPage === 'daily-plan', 'space-y-5'])>
    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pt-1">
        <div>
            <h1 class="text-xl font-bold text-white tracking-tight">Daily Plan</h1>
            <p class="text-xs text-slate-300/90 mt-1 max-w-3xl">
                @if ($canPlanOwn)
                    Plan the day and save it. The Team Plan page gathers everyone's saved plans for the group.
                @else
                    The plans for a selected date.
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="axis-view-switch axis-view-switch--labeled axis-view-switch--plan inline-flex items-center" role="group" aria-label="Daily Plan pages">
                <span class="axis-plan-pill" aria-hidden="true"></span>
                <button type="button" onclick="switchPage('daily-plan')" class="axis-view-switch__btn is-active" aria-pressed="true">Individual</button>
                <button type="button" onclick="switchPage('team-plan')" class="axis-view-switch__btn" aria-pressed="false">Team</button>
            </div>
            <label for="daily-plan-date" class="sr-only">Plan date</label>
            <span class="axis-date-pick">
                <i class="fa-regular fa-calendar axis-date-pick__icon" aria-hidden="true"></i>
                <input type="date" id="daily-plan-date" oninput="dailyPlanDateInput(this)" onchange="dailyPlanDateInput(this)" onblur="dailyPlanDateBlur(this)" aria-label="Plan date" class="ent-input h-11 w-48 pr-3 rounded-xl">
            </span>
            @if ($canPlanOwn)
                <button type="button" id="daily-plan-add-btn" onclick="openDailyPlanAdd()" class="btn-primary-glass h-11 px-4 rounded-xl text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>Add new plan
                </button>
            @endif
        </div>
    </div>

    <section class="ent-card" aria-labelledby="daily-plan-tasks-heading">
        <div class="px-5 py-4 border-b border-sky-400/15 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="daily-plan-tasks-heading" class="text-sm font-bold text-white">Daily plans</h2>
                <p id="daily-plan-summary" class="text-xs text-slate-400 mt-1" aria-live="polite"></p>
            </div>
        </div>
        <div id="daily-plan-filter-bar" data-dp-view="plans" class="sticky-filter-dock axis-command-bar axis-daily-plan-filter-bar">
            <label class="axis-field-shell axis-command-search flex items-center">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" id="dp-flt-search" oninput="setDailyPlanFilter('search', this.value)"
                    placeholder="Search plan or person…" aria-label="Search plans or people">
                <button type="button" id="dp-flt-clear-search" onclick="document.getElementById('dp-flt-search').value = ''; setDailyPlanFilter('search', '')" class="hidden axis-field-shell__clear" aria-label="Clear search">&times;</button>
            </label>
            <select id="dp-flt-plan-name" onchange="setDailyPlanFilter('planName', this.value)" class="ent-input axis-select-control" aria-label="Filter by plan name">
                <option value="all">All plans</option>
            </select>
            <button type="button" id="dp-flt-reset" onclick="clearDailyPlanFilters()" class="hidden btn-glass h-11 px-3 text-xs font-semibold whitespace-nowrap">Clear filters</button>
        </div>
        <div class="overflow-x-auto" data-dp-view="plans">
            <table class="w-full min-w-[960px] ent-table axis-wide-table text-left border-collapse">
                <thead>
                    <tr>
                        <th class="py-3 px-3 axis-sticky-left">Plan</th>
                        <th class="py-3 px-3">Product</th>
                        <th class="py-3 px-3">Department</th>
                        <th class="py-3 px-3">People</th>
                        <th class="py-3 px-3">Tasks</th>
                        <th class="py-3 px-3">Sub tasks</th>
                        <th class="py-3 px-3">Plan date</th>
                        @if ($canPlanOwn)
                            <th class="py-3 px-3 text-right axis-sticky-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody id="daily-plan-plans-tbody"></tbody>
            </table>
        </div>

        @if ($canPlanOwn)
            <div id="dp-individual-footer" data-dp-view="plans" class="px-5 py-4 border-t border-white/[0.06] flex flex-wrap items-center justify-end gap-3">
                <span id="daily-plan-save-hint" class="text-xs text-slate-400"></span>
                <button type="button" id="daily-plan-save" onclick="saveDailyPlan()" class="btn-primary-glass px-4 py-2 text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-solid fa-floppy-disk text-sm" aria-hidden="true"></i>
                    <span id="daily-plan-save-label">Save plan</span>
                </button>
            </div>
        @endif
    </section>
</div>
