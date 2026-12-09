{{-- Add or edit a plan that lives only in the Daily Plan (no product, not a task). Filled by openDailyPlanAdd() / editDailyPlanRow() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-add" mode="create" icon="fa-list-check" size="md" layer="240"
               title="Add new plan" description="Describe the work and the product it belongs to."
               submit="submitDailyPlanAdd(event)" submit-label="Add new plan">
    <x-axis.drawer.section title="New plan">
        <x-axis.drawer.field label="Recipient" for="dp-new-recipient" name="recipient" span="full">
            <input type="text" id="dp-new-recipient" value="Dear Bong please check activity plan:" maxlength="100" class="axis-input" oninput="syncDailyPlanTelegram()">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Plan name" for="dp-new-title" name="title" required span="full">
            <input type="text" id="dp-new-title" maxlength="255" placeholder="e.g. Implement controller endpoint" class="axis-input" required
                   oninput="syncDailyPlanOtherTask(); syncDailyPlanTelegram()">
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Product" for="dp-new-product" name="product_id" span="full">
            <select id="dp-new-product" class="axis-input" onchange="syncDailyPlanTelegram()">
                <option value="">No product</option>
                @foreach ($projects->sortBy('name') as $product)
                    <option value="{{ $product->id }}">{{ $product->name }}{{ $product->project ? ' ('.$product->project->name.')' : '' }}</option>
                @endforeach
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Plan date" for="dp-new-date" name="start_date" span="full">
            <span class="axis-date-pick">
                <i class="fa-regular fa-calendar axis-date-pick__icon" aria-hidden="true"></i>
                <input type="date" id="dp-new-date" class="axis-input">
            </span>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Department" for="dp-new-department" name="department" span="full">
            <select id="dp-new-department" class="axis-input" onchange="syncDailyPlanTelegram()">
                <option value="">No department</option>
            </select>
        </x-axis.drawer.field>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Other task">
        <div class="col-span-full">
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs text-slate-400">Add the plan name first, then list any sub tasks.</p>
                <button type="button" id="dp-new-other-toggle" onclick="addDailyPlanOtherTask()" disabled
                        class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10 disabled:cursor-not-allowed disabled:opacity-40">
                    <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>Add sub task
                </button>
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
            </div>
        </div>
    </x-axis.drawer.section>

    <x-axis.drawer.section title="Telegram message">
        <div class="col-span-full">
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs text-slate-400">Written from the fields above as you fill them in. Edit it to change what Telegram shows; clear it to follow the fields again.</p>
                <div class="flex shrink-0 items-center gap-2">
                    <button type="button" onclick="formatDailyPlanTelegram()"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10">
                        <i class="fa-solid fa-align-left text-[10px]" aria-hidden="true"></i>Format
                    </button>
                    <button type="button" onclick="loadDailyPlanSample()"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10">
                        <i class="fa-solid fa-wand-magic-sparkles text-[10px]" aria-hidden="true"></i>Load sample plan
                    </button>
                </div>
            </div>
            <textarea id="dp-new-tg" rows="6" maxlength="2000" class="axis-input mt-3" aria-label="Telegram message" oninput="markDailyPlanTelegramEdited(this)"
                      placeholder="Implement controller endpoint&#10;• Create the controller and route&#10;• Add validation&#10;• Write tests"></textarea>
        </div>
    </x-axis.drawer.section>
</x-axis.drawer>
