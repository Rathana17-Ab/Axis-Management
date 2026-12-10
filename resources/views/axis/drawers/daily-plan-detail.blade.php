{{-- Read-only details of a plan in the Daily Plan. Filled by openDailyPlanRowDetail() in axis-workspace.js through the data-dp-view hooks. --}}
<x-axis.drawer id="modal-daily-plan-detail" mode="view" icon="fa-list-check" size="sm" layer="220"
               breadcrumb="Daily Plan" title="Plan details" description=""
               :primary-action="$canManageTasks ? 'editDailyPlanFromDetail()' : null" submit-label="Edit">
    <section class="axis-drawer__section">
        <h3 class="text-base font-semibold text-white" data-dp-view="title">—</h3>
        <p class="mt-1 text-xs text-slate-400" data-dp-view="date">—</p>
    </section>

    <section class="axis-drawer__section">
        <h3 class="text-sm font-semibold text-white mb-1">Details</h3>
        <dl class="axis-person__rows">
            <div class="axis-person__row">
                <dt>Product</dt>
                <dd data-dp-view="product">—</dd>
            </div>
            <div class="axis-person__row">
                <dt>Department</dt>
                <dd data-dp-view="department">—</dd>
            </div>
            <div class="axis-person__row">
                <dt>People</dt>
                <dd data-dp-view="person">—</dd>
            </div>
            <div class="axis-person__row">
                <dt>Assigned by</dt>
                <dd data-dp-view="assignedBy">—</dd>
            </div>
            <div class="axis-person__row">
                <dt>Start date</dt>
                <dd data-dp-view="startDate">—</dd>
            </div>
            <div class="axis-person__row">
                <dt>Deadline</dt>
                <dd data-dp-view="deadline">—</dd>
            </div>
        </dl>
    </section>

    <section class="axis-drawer__section">
        <h3 class="text-sm font-semibold text-white mb-2">Sub tasks <span class="ml-1 text-xs font-normal text-slate-400" data-dp-view="subTaskCount"></span></h3>
        <ul class="space-y-1.5 text-sm text-slate-200" data-dp-view="subTasks"></ul>
    </section>

    <section class="axis-drawer__section">
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                <h3 class="text-sm font-semibold text-white">Telegram message</h3>
                <p class="mt-0.5 text-xs text-slate-400">See the message for this plan, edit it and send it.</p>
            </div>
            <button type="button" onclick="openDailyPlanPreviewFromDetail()"
                    class="btn-glass inline-flex shrink-0 items-center gap-2 px-3.5 py-2 text-xs font-semibold">
                <span class="axis-preview-icon" aria-hidden="true"><i class="fa-regular fa-file-lines"></i><i class="fa-solid fa-magnifying-glass"></i></span>Preview
            </button>
        </div>
    </section>
</x-axis.drawer>
