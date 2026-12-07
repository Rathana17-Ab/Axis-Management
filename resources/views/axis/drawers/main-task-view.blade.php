<x-axis.drawer id="drawer-main-task-view" mode="view" icon="fa-list-check"
               breadcrumb="Main Task" title="Main Task details" description=""
               :primary-action="$canManageProjects ? 'openMainTaskEdit(viewingMainTaskId)' : null" submit-label="Edit">
    {{-- At a glance: status, progress from its own tasks, and time left. Filled by openMainTaskDetails(). --}}
    <section class="axis-drawer__section">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="dash-card-stat !p-3.5">
                <div class="axis-detail__label">Status</div>
                <div class="mt-2"><span data-mt-view="status" class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold">—</span></div>
            </div>
            <div class="dash-card-stat !p-3.5" data-mt-progress-block>
                <div class="axis-detail__label">Progress</div>
                <div data-mt-view="progress" class="mt-1.5 font-mono text-xl font-semibold text-white">0%</div>
                <div class="mt-1 text-[11px] text-slate-400"><span data-mt-view="tasksDone">0</span> of <span data-mt-view="tasksTotal">0</span> tasks done</div>
            </div>
            <div class="dash-card-stat !p-3.5">
                <div class="axis-detail__label">Time left</div>
                <div data-mt-view="timeLeft" class="mt-1.5 text-sm font-semibold text-white">—</div>
                <div class="mt-1 text-[11px] text-slate-400">Deadline <span data-mt-view="deadlineShort">—</span></div>
            </div>
        </div>
        <div class="mt-3 h-2 overflow-hidden rounded-full bg-white/[0.08]" data-mt-progress-block>
            <div data-mt-view="progressBar" class="h-full rounded-full bg-sky-400" style="width: 0%"></div>
        </div>
    </section>

    <x-axis.drawer.section title="Overview">
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Product</dt>
            <dd class="axis-detail__value mt-1"><span data-mt-view="product">—</span></dd>
        </div>
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Priority</dt>
            <dd class="axis-detail__value mt-1"><span data-mt-view="priority">—</span></dd>
        </div>
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Assigned to</dt>
            <dd class="axis-detail__value mt-1.5 flex items-center gap-2" data-mt-view="assignedTo">—</dd>
        </div>
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Assigned by</dt>
            <dd class="axis-detail__value mt-1.5 flex items-center gap-2" data-mt-view="assignedBy">—</dd>
        </div>
        <div class="dash-card-stat !p-3.5 sm:col-span-2">
            <dt class="axis-detail__label">Description</dt>
            <dd class="axis-detail__value mt-1 leading-relaxed"><span data-mt-view="description" class="whitespace-pre-line">—</span></dd>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Schedule">
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Start date</dt>
            <dd class="axis-detail__value mt-1"><span data-mt-view="startDate" class="font-mono">—</span></dd>
        </div>
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Deadline</dt>
            <dd class="axis-detail__value mt-1"><span data-mt-view="deadline" class="font-mono">—</span></dd>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Tasks">
        <ul data-mt-view="tasks" class="sm:col-span-2 divide-y divide-white/[0.06]"></ul>
        <button type="button" onclick="openMainTask(viewingMainTaskId); AxisDrawer.close('drawer-main-task-view')" class="sm:col-span-2 justify-self-start text-sm text-sky-300 hover:text-sky-200 inline-flex items-center gap-1.5">
            Open the task list <i class="fa-solid fa-arrow-right text-xs" aria-hidden="true"></i>
        </button>
    </x-axis.drawer.section>
</x-axis.drawer>
