{{-- Add Task to the Daily Plan: tick open tasks that already exist and put them in the plan as they are. Filled by openDailyPlanAddTask() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-add-task" mode="create" icon="fa-list-check" size="md" layer="240"
               title="Add task" description="Tick open tasks to add them to the plan as they are."
               submit="submitDailyPlanAddTask(event)" submit-label="Add to plan">
    <x-axis.drawer.section title="Open tasks">
        <div class="col-span-full">
            <div class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_13rem]">
                <label class="axis-field-shell flex min-w-0 items-center">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="text" id="dp-add-search" oninput="renderDailyPlanAddList()" placeholder="Search task or product…" aria-label="Search open tasks">
                </label>
                <select id="dp-add-product" onchange="renderDailyPlanAddList()" class="ent-input axis-select-control !h-11 !w-full !min-w-0 !max-w-none" aria-label="Filter by product">
                    <option value="all">All products</option>
                </select>
            </div>
            <div id="dp-add-list" class="space-y-4"></div>
        </div>
    </x-axis.drawer.section>
</x-axis.drawer>
