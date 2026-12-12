{{-- Add or edit a plan that lives only in the Daily Plan (no product, not a task). Filled by openDailyPlanAdd() / editDailyPlanRow() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-add" mode="create" icon="fa-list-check" size="md" layer="240"
               title="Add new plan" description="Describe the work and the product it belongs to."
               submit="submitDailyPlanAdd(event)" submit-label="Add new plan">
    <div id="dp-panel-form">
    <x-axis.drawer.section title="Plan details">
        <x-axis.drawer.field label="Recipient" for="dp-new-recipient" name="recipient" span="full">
            <input type="text" id="dp-new-recipient" value="Dear Bong please check activity plan:" maxlength="100" class="axis-input" oninput="syncDailyPlanTelegram()">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Product" for="dp-new-product" name="product_id" span="full">
            <select id="dp-new-product" class="axis-input" onchange="syncDailyPlanTelegram(); refreshDailyPlanTaskPicker()" @disabled($projects->isEmpty())>
                <option value="">{{ $projects->isEmpty() ? 'No product yet' : 'Choose a product' }}</option>
                @foreach ($projects->sortBy('name') as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}{{ $product->project ? ' ('.$product->project->name.')' : '' }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="People" for="dp-new-user" name="user_id">
            <select id="dp-new-user" class="axis-input" onchange="pickDailyPlanPerson()">
                <option value="">No one</option>
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Department" for="dp-new-department" name="department">
            <select id="dp-new-department" class="axis-input" onchange="changeDailyPlanDepartment()">
                <option value="">No department</option>
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Plan date" for="dp-new-date" name="start_date" span="full">
            <span class="axis-date-pick w-full">
                <i class="fa-regular fa-calendar axis-date-pick__icon" aria-hidden="true"></i>
                <input type="date" id="dp-new-date" class="axis-input w-full" onchange="syncDailyPlanTelegram()">
            </span>
        </x-axis.drawer.field>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Plan">
        <x-axis.drawer.field label="Plan name" for="dp-new-title" name="title" required span="full">
            <input type="text" id="dp-new-title" maxlength="255" placeholder="e.g. Implement controller endpoint" class="axis-input" required
                   oninput="syncDailyPlanOtherTask(); syncDailyPlanTelegram()">
        </x-axis.drawer.field>
        <div class="col-span-full">
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs text-slate-400">Add the plan name first, then list any sub tasks.</p>
                <div class="flex shrink-0 items-center gap-2">
                <button type="button" id="dp-new-other-toggle" onclick="addDailyPlanOtherTask()" disabled
                        class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10 disabled:cursor-not-allowed disabled:opacity-40">
                    <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>Add sub task
                </button>
                </div>
            </div>
            <div id="dp-new-other-table" class="mt-3 hidden overflow-hidden rounded-xl border border-white/[0.08]">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-white/[0.08] text-left text-xs text-slate-400">
                            <th class="w-10 px-3 py-2 font-medium">#</th>
                            <th class="px-3 py-2 font-medium">Sub task</th>
                            <th class="w-10 px-3 py-2"><span class="sr-only">Remove</span></th>
                        </tr>
                    </thead>
                    <tbody id="dp-new-other-body" class="divide-y divide-white/[0.06]"></tbody>
                </table>
                <button type="button" onclick="addDailyPlanOtherTask()" class="flex w-full items-center gap-2 border-t border-white/[0.08] px-3 py-2 text-xs font-medium text-sky-300 hover:bg-sky-500/10">
                    <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>Add another sub task
                </button>
            </div>
        </div>
        <div id="dp-more-plans-wrap" class="col-span-full">
            <div id="dp-more-plans" class="space-y-3"></div>
            <button type="button" id="dp-add-plan-btn" onclick="addDailyPlanExtraPlan()" disabled
                    class="mt-3 inline-flex h-8 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10 disabled:cursor-not-allowed disabled:opacity-40">
                <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>Add another plan
            </button>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Tasks">
        <div class="col-span-full">
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs text-slate-400">Tasks from Main task, listed by the person chosen above. Each task has its own sub tasks.</p>
                <button type="button" id="dp-new-task-toggle" onclick="toggleDailyPlanTaskPicker()"
                        class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10">
                    <i class="fa-solid fa-list-check text-[10px]" aria-hidden="true"></i>Add task
                </button>
            </div>
            <div id="dp-new-task-picker" class="mt-3 hidden">
                <label for="dp-new-task-main" class="text-xs font-medium text-slate-300">Main task</label>
                <select id="dp-new-task-main" class="axis-input mt-1.5 w-full" onchange="refreshDailyPlanTaskPicker(true)"></select>
                <label for="dp-new-task-pick" class="mt-3 block text-xs font-medium text-slate-300">Task</label>
                <select id="dp-new-task-pick" class="axis-input mt-1.5 w-full" onchange="pickDailyPlanTask(this.value)"></select>
            </div>
            <div id="dp-new-tasks-list" class="mt-3 space-y-3"></div>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Formatted Telegram Summary">
        <div class="col-span-full">
            <p class="text-xs text-slate-400">Written from the fields above. Edit it freely; clear it to follow the fields again.</p>
            <textarea id="dp-new-tg" rows="10" maxlength="2000" class="axis-input mt-3 font-mono text-xs leading-relaxed" aria-label="Formatted Telegram summary" oninput="markDailyPlanTelegramEdited(this)"
                      placeholder="The message appears here as you fill in the fields above."></textarea>
        </div>
    </x-axis.drawer.section>
    </div>
</x-axis.drawer>
