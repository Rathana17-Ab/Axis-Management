{{-- Preview of the message "Save & send to Telegram" posts for the whole day. Filled by openDailyPlanPreview() in axis-workspace.js. --}}
<x-axis.drawer id="modal-daily-plan-preview" mode="assign" icon="fa-paper-plane" size="lg" layer="240"
               breadcrumb="Daily Plan" title="Preview Telegram message"
               description="This is what will be posted to the team group, grouped by department."
               submit="sendDailyPlanFromPreview(event)" submit-label="Send to Telegram">
    <x-axis.drawer.section title="Message">
        <div class="col-span-full">
            <div class="flex items-center justify-between gap-3">
                <p id="dp-preview-note" class="text-xs text-slate-400">Format rewrites it in the standard layout. You can also edit it before sending.</p>
                <div class="flex shrink-0 items-center gap-2">
                    <button type="button" id="dp-preview-format-btn" onclick="formatDailyPlanPreview()"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10">
                        <i class="fa-solid fa-align-left text-[10px]" aria-hidden="true"></i><span>Format</span>
                    </button>
                    <button type="button" onclick="copyDailyPlanPreview()"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-sky-400/30 px-3 text-xs font-medium text-sky-300 hover:bg-sky-500/10">
                        <i class="fa-solid fa-copy text-[10px]" aria-hidden="true"></i>Copy
                    </button>
                </div>
            </div>
            <textarea id="dp-preview-text" rows="18" maxlength="4096" spellcheck="false" oninput="fitDailyPlanPreview()"
                      class="axis-input mt-3 w-full resize-y font-mono text-xs leading-relaxed" style="min-height: 18rem; height: auto;" aria-label="Telegram message"></textarea>
        </div>
    </x-axis.drawer.section>
</x-axis.drawer>
