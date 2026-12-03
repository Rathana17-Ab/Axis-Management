{{-- Add Task to the Daily Plan: tick open tasks that already exist and put them in the plan as they are. Filled by openDailyPlanAddTask() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-add-task" mode="create" icon="fa-list-check" size="md" layer="240"
               title="Add task" description="Tick open tasks to add them to the plan as they are."
               submit="submitDailyPlanAddTask(event)" submit-label="Add to plan">
    <x-axis.drawer.section title="Open tasks">
        <div class="col-span-full">
            <label class="axis-field-shell flex items-center w-full mb-3">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" id="dp-add-search" oninput="renderDailyPlanAddList()" placeholder="Search task or product…" aria-label="Search open tasks">
            </label>
            <div id="dp-add-list" class="space-y-4"></div>
        </div>
    </x-axis.drawer.section>
</x-axis.drawer>
