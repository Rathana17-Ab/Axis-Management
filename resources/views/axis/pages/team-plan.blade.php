<div id="page-team-plan" @class(['app-page', 'active-page' => $initialPage === 'team-plan', 'space-y-5'])>
    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pt-1">
        <div>
            <h1 class="text-xl font-bold text-white tracking-tight">Team Plan</h1>
            <p class="text-xs text-slate-300/90 mt-1 max-w-3xl">
                Everyone's saved plans for the selected date. Tick the plans to include, then send them to the group. A plan added here is saved under the person who adds it. Other people's plans are never changed here.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="axis-view-switch axis-view-switch--labeled axis-view-switch--plan inline-flex items-center" role="group" aria-label="Daily Plan pages">
                <span class="axis-plan-pill" aria-hidden="true"></span>
                <button type="button" onclick="switchPage('daily-plan')" class="axis-view-switch__btn" aria-pressed="false">Individual</button>
                <button type="button" onclick="switchPage('team-plan')" class="axis-view-switch__btn is-active" aria-pressed="true">Team</button>
            </div>
            <label for="team-plan-date" class="sr-only">Plan date</label>
            <span class="axis-date-pick">
                <i class="fa-regular fa-calendar axis-date-pick__icon" aria-hidden="true"></i>
                <input type="date" id="team-plan-date" oninput="dailyPlanDateInput(this)" onchange="dailyPlanDateInput(this)" onblur="dailyPlanDateBlur(this)" aria-label="Plan date" class="ent-input h-11 w-48 pr-3 rounded-xl">
            </span>
            @if ($canPlanOwn)
                <button type="button" onclick="openTeamPlanAdd()" class="btn-primary-glass h-11 px-4 rounded-xl text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>Add new plan
                </button>
            @endif
        </div>
    </div>

    <section class="ent-card" aria-labelledby="team-plan-heading">
        <div class="px-5 py-4 border-b border-sky-400/15 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="team-plan-heading" class="text-sm font-bold text-white">Team plan</h2>
                <p id="team-plan-summary" class="text-xs text-slate-400 mt-1" aria-live="polite"></p>
            </div>
            <div id="team-plan-telegram-status" class="text-xs text-right" aria-live="polite"></div>
        </div>

        <div class="axis-command-bar px-5 py-3 border-b border-white/[0.06]">
            <label for="team-plan-department" class="sr-only">Filter by department</label>
            <select id="team-plan-department" onchange="setDailyPlanTeamDepartment(this.value)" class="ent-input axis-select-control w-full sm:w-72" aria-label="Filter by department">
                <option value="all">All departments</option>
            </select>
        </div>

        <div id="dp-team-panel">
            <div id="dp-team-banner" class="hidden px-5 py-3 text-xs text-amber-300 border-b border-white/[0.06]"></div>
            <div id="dp-team-list" class="px-5 py-4 space-y-5"></div>
            <div id="dp-team-footer" class="hidden px-5 py-4 border-t border-white/[0.06]"><div class="flex flex-wrap items-center justify-end gap-3">
                <span id="dp-team-hint" class="text-xs text-slate-400"></span>
                <button type="button" onclick="copyDailyPlanTeam()" class="btn-glass px-4 py-2 text-xs font-semibold inline-flex items-center gap-2" title="Copy the ticked plans as text">
                    <i class="fa-solid fa-copy text-sm" aria-hidden="true"></i><span>Copy</span>
                </button>
                <button type="button" onclick="openDailyPlanTeamPreview()" class="btn-glass px-4 py-2 text-xs font-semibold inline-flex items-center gap-2" title="Check and edit the message before sending it">
                    <span class="axis-preview-icon" aria-hidden="true"><i class="fa-regular fa-file-lines"></i><i class="fa-solid fa-magnifying-glass"></i></span><span>Preview</span>
                </button>
                <button type="button" id="dp-team-send" onclick="openDailyPlanTeamPreview()" class="btn-primary-glass px-4 py-2 text-xs font-semibold inline-flex items-center gap-2">
                    <i class="fa-brands fa-telegram text-sm" aria-hidden="true"></i><span>Send to group</span>
                </button>
            </div></div>
        </div>
    </section>
</div>
