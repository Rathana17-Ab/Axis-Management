{{-- Add plan on the Team Plan page. Opened by openTeamPlanAdd() in axis-workspace.js. The message is built from the chosen people's saved plans for the date. --}}
<x-axis.drawer id="modal-team-plan-add" mode="create" icon="fa-list-check" size="md" layer="240"
               breadcrumb="Team Plan" title="Add plan" description="">
    <x-axis.drawer.section title="Date">
        <div class="col-span-full">
            <label for="team-plan-date-filter" class="text-xs font-medium text-slate-300">Show the plans saved for</label>
            <span class="axis-date-pick mt-1.5 block">
                <i class="fa-regular fa-calendar axis-date-pick__icon" aria-hidden="true"></i>
                <input type="date" id="team-plan-date-filter" onchange="setTeamPlanDate(this.value)" class="axis-input w-full pr-3">
            </span>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="People">
        <div class="col-span-full">
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs text-slate-400">Choose the people this plan is for.</p>
                <button type="button" onclick="toggleTeamPlanPeoplePicker()"
                        class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10">
                    <i class="fa-solid fa-user-plus text-[10px]" aria-hidden="true"></i>Add people
                </button>
            </div>
            <div id="team-plan-people-picker" class="mt-3 hidden">
                <label for="team-plan-people-pick" class="sr-only">Choose a person</label>
                <select id="team-plan-people-pick" class="axis-input w-full" data-searchable onchange="pickTeamPlanPerson(this.value)"></select>
            </div>
            <ul id="team-plan-people-list" class="mt-3 hidden divide-y divide-white/[0.06] overflow-hidden rounded-xl border border-white/[0.08] text-sm"></ul>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Plans on this date">
        <div id="team-plan-plans" class="col-span-full text-sm text-slate-300"></div>
    </x-axis.drawer.section>

    <x-slot:footer>
        <button type="button" data-drawer-close class="btn-glass axis-drawer__btn">Cancel</button>
        <button type="button" id="team-plan-preview-btn" onclick="previewTeamPlan()" class="btn-glass axis-drawer__btn inline-flex items-center gap-2">
            <span class="axis-preview-icon" aria-hidden="true"><i class="fa-regular fa-file-lines"></i><i class="fa-solid fa-magnifying-glass"></i></span><span>Preview</span>
        </button>
        <button type="button" id="team-plan-save-btn" onclick="saveTeamPlan()" class="btn-glass axis-drawer__btn inline-flex items-center gap-2">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Save</span>
        </button>
        <button type="button" id="team-plan-send-btn" onclick="sendTeamPlan()" class="btn-primary-glass axis-drawer__btn inline-flex items-center gap-2">
            <i class="fa-brands fa-telegram" aria-hidden="true"></i><span>Send to Telegram</span>
        </button>
    </x-slot:footer>
</x-axis.drawer>
