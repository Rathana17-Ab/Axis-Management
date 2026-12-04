{{-- Other tasks of a plan. Opened by ticking "Other task" under a plan's name; filled and saved by openDailyPlanOtherTasks() / submitDailyPlanOtherTasks() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-other-tasks" mode="edit" icon="fa-list-check" size="sm" layer="250"
               title="Other task" description="Sub tasks of this plan."
               submit="submitDailyPlanOtherTasks(event)" submit-label="Save changes"
               on-close="untickDailyPlanOtherTasks()">
    <x-axis.drawer.section title="Sub tasks">
        <div class="col-span-full space-y-2">
            <button type="button" id="dp-other-add" onclick="addDailyPlanOtherTaskRow()"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-sky-400/30 text-xs text-sky-300 hover:bg-sky-500/10"
                    title="Add a sub task" aria-label="Add a sub task">
                <i class="fa-solid fa-plus"></i>
            </button>
            <ol id="dp-other-list" class="divide-y divide-white/[0.06] rounded-xl border border-white/[0.08]"></ol>
        </div>
    </x-axis.drawer.section>
</x-axis.drawer>
