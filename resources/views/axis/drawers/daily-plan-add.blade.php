{{-- Add or edit a plan that lives only in the Daily Plan (no product, not a task). Filled by openDailyPlanAdd() / editDailyPlanRow() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-add" mode="create" icon="fa-list-check" size="md" layer="240"
               title="Add new plan" description="Describe the work, who does it and when."
               submit="submitDailyPlanAdd(event)" submit-label="Add new plan">
    <x-axis.drawer.section title="New plan">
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
        <x-axis.drawer.field label="Estimated time (hours)" for="dp-new-est" name="est_hours"
                             hint="Hours of actual work, not calendar time. Compared with the task's timer.">
            <input type="number" id="dp-new-est" value="8" min="0" step="0.5" class="axis-input sm:max-w-[200px]">
        </x-axis.drawer.field>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Ran into an issue?" description="Optional. Log it now and it'll show up in the task's notes.">
        <x-axis.drawer.field label="What went wrong" for="dp-new-issue-enc" name="initial_issue.encountered" span="full">
            <textarea id="dp-new-issue-enc" rows="3" placeholder="e.g. Safari submits the form twice" class="axis-input" maxlength="10000"></textarea>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="How to fix it" for="dp-new-issue-fix" name="initial_issue.resolution" span="full">
            <textarea id="dp-new-issue-fix" rows="3" placeholder="Leave blank if it isn't fixed yet" class="axis-input" maxlength="10000"></textarea>
        </x-axis.drawer.field>
    </x-axis.drawer.section>
</x-axis.drawer>
