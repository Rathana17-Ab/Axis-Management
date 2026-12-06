<x-axis.drawer id="modal-add-project" mode="create" icon="fa-folder-plus"
               breadcrumb="Projects" title="New product"
               description="Add a product to a project. You can add tasks and teammates right after."
               submit="handleAddProject(event)" submit-label="Create product">
    <x-axis.drawer.section title="Product" description="What you're building and who it's for.">
        <x-axis.drawer.field label="Project" for="add-proj-project" name="project_id" required span="full">
            <select id="add-proj-project" class="axis-input" required>
                @foreach ($axisProjects as $axisProject)
                    <option value="{{ $axisProject->id }}">{{ $axisProject->name }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Product name" for="add-proj-name" name="name" required span="full">
            <input type="text" id="add-proj-name" placeholder="e.g. Axis Spa & Wellness" class="axis-input" required maxlength="255">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Customer" for="add-proj-customer" name="customer_name" required span="full">
            <input type="text" id="add-proj-customer" placeholder="e.g. Mr. CHE, Desanana Co.,Ltd" class="axis-input" required maxlength="255">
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
        <x-axis.drawer.field label="Lead" for="add-proj-manager" name="manager_name" required>
            <select id="add-proj-manager" class="axis-input" required>
                @foreach ($handlers as $handler)
                    <option value="{{ $handler }}">{{ $handler }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Status" for="add-proj-status" name="status" required>
            <select id="add-proj-status" class="axis-input" required>
                @foreach (\App\Enums\WorkStatus::cases() as $workStatus)
                    <option value="{{ $workStatus->value }}" @selected($workStatus === \App\Enums\WorkStatus::Processing)>{{ $workStatus->value }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Start date → deadline" for="add-proj-schedule" name="deadline" required span="full">
            <x-axis.date-range-field id="add-proj-schedule" start-id="add-proj-start" end-id="add-proj-deadline" :start="now()->toDateString()" :end="now()->addMonths(2)->endOfMonth()->toDateString()" />
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Team" for="add-proj-team" name="team_members" span="full" hint="Who works on this product. Shown in the product list and used by search.">
            <div id="add-proj-team" class="axis-team-picker" role="group" aria-label="Team">
                @foreach ($handlers as $handler)
                    <label class="axis-team-chip">
                        <input type="checkbox" value="{{ $handler }}">
                        <span>{{ $handler }}</span>
                    </label>
                @endforeach
            </div>
        </x-axis.drawer.field>
    </x-axis.drawer.section>
</x-axis.drawer>
