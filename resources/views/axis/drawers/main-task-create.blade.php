<x-axis.drawer id="drawer-main-task-create" mode="create" icon="fa-list-check"
               breadcrumb="Main Task" title="New Main Task"
               description="Name the main task and choose the product that belongs to it."
               submit="handleAddMainTask(event)" submit-label="Create main task">
    <x-axis.drawer.section title="Main Task">
        <x-axis.drawer.field label="Main Task name" for="add-main-task-name" name="name" required span="full">
            <input type="text" id="add-main-task-name" placeholder="e.g. Laravel System" class="axis-input" required maxlength="255">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Product" for="add-main-task-product" name="product_ids" required span="full" hint="A main task always belongs to a product.">
            <select id="add-main-task-product" class="axis-input" required>
                <option value="">Select a product…</option>
                @foreach ($projects as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Assigned to" for="add-main-task-assigned-to" name="assigned_to_id" span="full">
            <select id="add-main-task-assigned-to" class="axis-input">
                <option value="">Nobody yet</option>
                @foreach ($assignees as $employee)
                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Assigned by" for="add-main-task-assigned-by" name="assigned_by_id" span="full" hint="Only leaders can assign.">
            <select id="add-main-task-assigned-by" class="axis-input">
                <option value="">Not recorded</option>
                @foreach ($leaders as $leader)
                    <option value="{{ $leader->id }}" @selected($leader->id === $currentUser?->id)>{{ $leader->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Planning">
        <x-axis.drawer.field label="Start date → deadline" for="add-main-task-schedule" name="deadline" span="full">
            <x-axis.date-range-field id="add-main-task-schedule" start-id="add-main-task-start" end-id="add-main-task-deadline" :start="now()->toDateString()" :end="now()->addMonth()->toDateString()" />
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Status" for="add-main-task-status" name="status">
            <select id="add-main-task-status" class="axis-input">
                @foreach (\App\Enums\WorkStatus::cases() as $workStatus)
                    <option value="{{ $workStatus->value }}">{{ $workStatus->value }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Priority" for="add-main-task-priority" name="priority">
            <select id="add-main-task-priority" class="axis-input">
                @foreach (\App\Enums\TaskPriority::cases() as $taskPriority)
                    <option value="{{ $taskPriority->value }}" @selected($taskPriority === \App\Enums\TaskPriority::Medium)>{{ $taskPriority->value }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Description" for="add-main-task-desc" name="description" span="full">
            <textarea id="add-main-task-desc" rows="3" placeholder="What this main task covers" class="axis-input" maxlength="5000"></textarea>
        </x-axis.drawer.field>
    </x-axis.drawer.section>
</x-axis.drawer>
