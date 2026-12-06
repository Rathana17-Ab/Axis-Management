<x-axis.drawer id="drawer-main-task-edit" mode="edit" icon="fa-list-check"
               breadcrumb="Main Task" title="Edit Main Task"
               description="Change the name or the product of this main task."
               submit="handleUpdateMainTask(event)">
    <x-axis.drawer.section title="Main Task">
        <x-axis.drawer.field label="Main Task name" for="edit-main-task-name" name="name" required span="full">
            <input type="text" id="edit-main-task-name" class="axis-input" required maxlength="255">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Product" for="edit-main-task-product" name="product_ids" required span="full" hint="A main task always belongs to a product.">
            <select id="edit-main-task-product" class="axis-input" required>
                <option value="">Select a product…</option>
                @foreach ($projects as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Assigned to" for="edit-main-task-assigned-to" name="assigned_to_id" span="full">
            <select id="edit-main-task-assigned-to" class="axis-input">
                <option value="">Nobody yet</option>
                @foreach ($assignees as $employee)
                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Assigned by" for="edit-main-task-assigned-by" name="assigned_by_id" span="full" hint="Only leaders can assign.">
            <select id="edit-main-task-assigned-by" class="axis-input">
                <option value="">Not recorded</option>
                @foreach ($leaders as $leader)
                    <option value="{{ $leader->id }}" >{{ $leader->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Planning">
        <x-axis.drawer.field label="Start date → deadline" for="edit-main-task-schedule" name="deadline" span="full">
            <x-axis.date-range-field id="edit-main-task-schedule" start-id="edit-main-task-start" end-id="edit-main-task-deadline" />
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Status" for="edit-main-task-status" name="status">
            <select id="edit-main-task-status" class="axis-input">
                @foreach (\App\Enums\WorkStatus::cases() as $workStatus)
                    <option value="{{ $workStatus->value }}">{{ $workStatus->value }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Priority" for="edit-main-task-priority" name="priority">
            <select id="edit-main-task-priority" class="axis-input">
                @foreach (\App\Enums\TaskPriority::cases() as $taskPriority)
                    <option value="{{ $taskPriority->value }}" @selected($taskPriority === \App\Enums\TaskPriority::Medium)>{{ $taskPriority->value }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Description" for="edit-main-task-desc" name="description" span="full">
            <textarea id="edit-main-task-desc" rows="3" placeholder="What this main task covers" class="axis-input" maxlength="5000"></textarea>
        </x-axis.drawer.field>
    </x-axis.drawer.section>
</x-axis.drawer>
