<x-axis.drawer id="drawer-project-view" mode="view" icon="fa-folder-open"
               breadcrumb="PROJ-0000" title="Product details" description=""
               :primary-action="$canManageModules ? 'openProjectEdit(viewingProjectId)' : null" submit-label="Edit">
    {{-- At a glance: the three things people open this drawer to check. --}}
    <section class="axis-drawer__section">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="dash-card-stat !p-3.5">
                <div class="axis-detail__label">Status</div>
                <div class="mt-2"><span data-project-view="status" class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold">—</span></div>
            </div>
            <div class="dash-card-stat !p-3.5" data-project-view-block="progress">
                <div class="axis-detail__label">Progress</div>
                <div data-project-view="progress" class="mt-1.5 font-mono text-xl font-semibold text-white">0%</div>
                <div class="mt-1 text-[11px] text-slate-400"><span data-project-view="tasksDone">0</span> of <span data-project-view="tasksTotal">0</span> tasks done</div>
            </div>
            <div class="dash-card-stat !p-3.5">
                <div class="axis-detail__label">Time left</div>
                <div data-project-view="timeLeft" class="mt-1.5 text-sm font-semibold text-white">—</div>
                <div class="mt-1 text-[11px] text-slate-400">Deadline <span data-project-view="deadlineShort">—</span></div>
            </div>
        </div>
        <div class="mt-3 h-2 overflow-hidden rounded-full bg-white/[0.08]" data-project-view-block="progressBar">
            <div data-project-view="progressBar" class="h-full rounded-full bg-sky-400" style="width: 0%"></div>
        </div>
    </section>

    <x-axis.drawer.section title="Overview">
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Customer</dt>
            <dd class="axis-detail__value mt-1"><span data-project-view="customer">—</span></dd>
        </div>
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Product</dt>
            <dd class="axis-detail__value mt-1"><span data-project-view="product">—</span></dd>
        </div>
        <div class="dash-card-stat !p-3.5 sm:col-span-2">
            <dt class="axis-detail__label">Lead</dt>
            <dd class="axis-detail__value mt-1.5 flex items-center gap-2">
                <span data-project-view="managerAvatar" class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-sky-500/15 text-xs font-semibold text-sky-200">—</span>
                <span data-project-view="manager">—</span>
            </dd>
        </div>
        <div class="dash-card-stat !p-3.5 sm:col-span-2">
            <dt class="axis-detail__label">Description</dt>
            <dd class="axis-detail__value mt-1 leading-relaxed"><span data-project-view="description" class="whitespace-pre-line">—</span></dd>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Schedule">
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Start date</dt>
            <dd class="axis-detail__value mt-1"><span data-project-view="startDate" class="font-mono">—</span></dd>
        </div>
        <div class="dash-card-stat !p-3.5">
            <dt class="axis-detail__label">Deadline</dt>
            <dd class="axis-detail__value mt-1"><span data-project-view="deadline" class="font-mono">—</span></dd>
        </div>
        <div class="dash-card-stat !p-3.5 sm:col-span-2">
            <dt class="axis-detail__label">Support ends</dt>
            <dd class="axis-detail__value mt-1"><span data-project-view="maintEnd">—</span></dd>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Team">
        <div data-project-view="team" class="sm:col-span-2 flex flex-wrap gap-2"></div>
        <button type="button" onclick="openProjectTaskList(viewingProjectId); AxisDrawer.close('drawer-project-view')" class="sm:col-span-2 justify-self-start text-sm text-sky-300 hover:text-sky-200 inline-flex items-center gap-1.5">
            Open the task list <i class="fa-solid fa-arrow-right text-xs"></i>
        </button>
    </x-axis.drawer.section>
</x-axis.drawer>
