<x-axis.drawer id="modal-add-project" mode="create" icon="fa-folder-plus"
               breadcrumb="Main Tasks" title="New product"
               description="Add a product to a main task. You can add tasks and teammates right after."
               submit="handleAddProject(event)" submit-label="Create product">
    <x-axis.drawer.section title="Product" description="What you're building and who it's for.">
        <x-axis.drawer.field label="Main Task" for="add-proj-project" name="project_id" required span="full">
            <select id="add-proj-project" class="axis-input" required>
                @foreach ($axisProjects as $axisProject)
                    <option value="{{ $axisProject->id }}">{{ $axisProject->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Product name" for="add-proj-name" name="name" required span="full">
            <input type="text" id="add-proj-name" placeholder="e.g. Axis Spa & Wellness" class="axis-input" required maxlength="255">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Description" for="add-proj-desc" name="description" span="full">
            <textarea id="add-proj-desc" rows="3" placeholder="What this product does" class="axis-input" maxlength="5000"></textarea>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Default product" for="add-proj-default" name="is_default" span="full">
            <label class="flex items-center gap-2 text-xs text-slate-300">
                <input type="checkbox" id="add-proj-default" value="1" class="h-4 w-4 accent-sky-400">
                <span>Show this product first in the product picker</span>
            </label>
        </x-axis.drawer.field>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Planning">
        <x-axis.drawer.field label="Start date" for="add-proj-start" name="start_date">
            <input type="date" id="add-proj-start" value="{{ now()->toDateString() }}" class="axis-input">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Deadline" for="add-proj-deadline" name="deadline" required>
            <input type="date" id="add-proj-deadline" value="{{ now()->addMonths(2)->endOfMonth()->toDateString() }}" class="axis-input" required>
        </x-axis.drawer.field>
    </x-axis.drawer.section>
</x-axis.drawer>
