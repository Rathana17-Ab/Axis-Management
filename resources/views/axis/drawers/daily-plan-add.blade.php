{{-- Add a new plan to the Daily Plan: creates a task for the person and puts it in the plan. Filled by openDailyPlanAdd() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-add" mode="create" icon="fa-list-check" size="md" layer="240"
               title="Add new plan" description="Describe the work, who does it and when."
               submit="submitDailyPlanAdd(event)" submit-label="Add new plan">
    <x-axis.drawer.section title="New plan">
        <x-axis.drawer.field label="Product" for="dp-new-product" name="module" required span="full" hint="The plan is saved as a task in this product.">
            <select id="dp-new-product" class="axis-input" required>
                @foreach ($projects->sortBy('code') as $moduleOption)
                    <option value="{{ $moduleOption->id }}">{{ $moduleOption->code }} — {{ $moduleOption->name }}{{ $moduleOption->project ? ' ('.$moduleOption->project->name.')' : '' }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Assignee" for="dp-new-user" name="emp_id" required hint="Who will do the work.">
            <select id="dp-new-user" class="axis-input" required>
                @foreach ($assignees as $employee)
                    <option value="{{ $employee->id }}" @selected($employee->id === $currentUser?->id)>{{ $employee->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Assigned by" for="dp-new-assigned-by" name="assigned_by_id">
            <select id="dp-new-assigned-by" class="axis-input">
                <option value="">Not recorded</option>
                @foreach ($leaders as $leader)
                    <option value="{{ $leader->id }}" @selected($leader->id === $currentUser?->id)>{{ $leader->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Description" for="dp-new-desc" name="description" required span="full"
                             hint="The first line becomes the plan's name. Start a line with * for a main item, or - for a sub-item.">
            <textarea id="dp-new-desc" rows="4" placeholder="*Implement controller endpoint&#10;- Add unit tests" class="axis-input" required></textarea>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Start date → deadline" for="dp-new-schedule" name="deadline" span="full">
            <x-axis.date-range-field id="dp-new-schedule" start-id="dp-new-start" end-id="dp-new-end"
                                     :start="now()->toDateString()" :end="now()->toDateString()" />
        </x-axis.drawer.field>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Or add existing tasks" description="Tick open tasks to add them to the plan as they are.">
        <div class="col-span-full">
            <label class="axis-field-shell flex items-center w-full mb-3">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" id="dp-add-search" oninput="renderDailyPlanAddList()" placeholder="Search task or product…" aria-label="Search open tasks">
            </label>
            <div id="dp-add-list" class="space-y-4"></div>
        </div>
    </x-axis.drawer.section>
</x-axis.drawer>
