{{-- Add or edit a plan that lives only in the Daily Plan (no product, not a task). Filled by openDailyPlanAdd() / editDailyPlanRow() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-add" mode="create" icon="fa-list-check" size="md" layer="240"
               title="Add new plan" description="Describe the work and the product it belongs to."
               submit="submitDailyPlanAdd(event)" submit-label="Add new plan">
    <x-slot:toolbar>
        <div class="flex items-center gap-1.5 p-1 rounded-xl bg-slate-950/60 border border-white/[0.08]">
            <button type="button" id="dp-mode-paste-tab" onclick="setDailyPlanDrawerMode('paste')" class="flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold bg-sky-500/20 text-sky-300 border border-sky-400/30 transition-all flex items-center justify-center gap-1.5">
                <i class="fa-solid fa-wand-magic-sparkles text-xs" aria-hidden="true"></i>
                <span>Smart Telegram Paste</span>
            </button>
            <button type="button" id="dp-mode-form-tab" onclick="setDailyPlanDrawerMode('form')" class="flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold text-slate-400 hover:text-white transition-all flex items-center justify-center gap-1.5">
                <i class="fa-solid fa-sliders text-xs" aria-hidden="true"></i>
                <span>Structured Form</span>
            </button>
        </div>
    </x-slot:toolbar>

    <div id="dp-panel-paste" class="mb-6 border-b border-sky-400/10 pb-6">
    <x-axis.drawer.section title="Raw Telegram message">
        <div class="col-span-full">
            <div class="flex items-center justify-between gap-3">
                <label for="dp-paste-text" class="text-xs font-medium text-slate-300">Paste the plan as it came from Telegram</label>
                <button type="button" onclick="loadDailyPlanSample()" class="text-[11px] text-sky-400 hover:text-sky-300 font-medium flex items-center gap-1 shrink-0">
                    <i class="fa-solid fa-lightbulb text-[10px]" aria-hidden="true"></i>
                    <span>Load sample plan</span>
                </button>
            </div>
            <textarea id="dp-paste-text" rows="10" maxlength="4000" class="axis-input mt-1.5 font-mono text-xs leading-relaxed" aria-label="Pasted Telegram plan"
                      onpaste="setTimeout(fillDailyPlanFromPaste, 0)"
                      placeholder="Dear Bong please check activity plan:&#10;ERP &amp; Website team on 09-Dec-2026&#10;&#10;1. Krot Thida&#10;• Axis Hotel PMS Business V2 : Production Testing&#10;- End-to-end: Departure and checkout&#10;- End-to-end: Reception and cashier shift&#10;- End-to-end: Groups and rooming list&#10;- End-to-end: Reporting"></textarea>
            <div class="flex items-center justify-between gap-2 pt-3">
                <button type="button" onclick="fillDailyPlanFromPaste()" class="btn-primary-glass px-4 py-2 text-xs font-semibold flex items-center gap-2">
                    <i class="fa-solid fa-wand-magic-sparkles text-xs" aria-hidden="true"></i>
                    <span>Parse &amp; Auto-fill Fields</span>
                </button>
                <span id="dp-paste-status" class="text-xs text-slate-400 italic">Ready to parse</span>
            </div>
        </div>
    </x-axis.drawer.section>
    </div>

    <div id="dp-panel-form">
    <x-axis.drawer.section title="Plan details">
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
        <x-axis.drawer.field label="People" for="dp-new-user" name="user_id">
            <select id="dp-new-user" class="axis-input" onchange="syncDailyPlanTelegram()">
                <option value="">No one</option>
            </select>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Department" for="dp-new-department" name="department">
            <select id="dp-new-department" class="axis-input" onchange="syncDailyPlanTelegram()">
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

    <x-axis.drawer.section title="Sub tasks">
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

    <x-axis.drawer.section title="Formatted Telegram Summary">
        <div class="col-span-full">
            <p class="text-xs text-slate-400">Written from the fields above. Edit it freely; clear it to follow the fields again.</p>
            <textarea id="dp-new-tg" rows="10" maxlength="2000" class="axis-input mt-3 font-mono text-xs leading-relaxed" aria-label="Formatted Telegram summary" oninput="markDailyPlanTelegramEdited(this)"
                      placeholder="Dear Bong please check activity plan:&#10;ERP &amp; Website team on 09-Dec-2026&#10;&#10;1. Krot Thida&#10;• Axis Hotel PMS Business V2 : Production Testing&#10;- End-to-end: Departure and checkout&#10;- End-to-end: Reception and cashier shift&#10;- End-to-end: Groups and rooming list&#10;- End-to-end: Reporting"></textarea>
        </div>
    </x-axis.drawer.section>
    </div>
</x-axis.drawer>
