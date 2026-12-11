<x-axis.drawer id="drawer-task-import" mode="create" icon="fa-file-import" size="lg"
               breadcrumb="Tasks" title="Import tasks"
               description="Add up to 5,000 tasks to the product currently open in Task List. Upload a task list to preview it, or enter rows manually."
               submit="importProjectTasks(event)" submit-label="Import tasks" busy-label="Importing…">
    <x-axis.drawer.section title="Add task rows" description="CSV, Excel, and Google Sheets exports are supported. Common task-list headers and values are normalized automatically.">
        <x-axis.drawer.field label="Main task" for="task-import-main-task" name="main_task_id" required span="full" hint="Every imported task is added to this main task of the product.">
            <select id="task-import-main-task" class="axis-input" required></select>
        </x-axis.drawer.field>

        <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs leading-relaxed text-slate-400">
                Match people by email or full name. A name or email that does not match one active person is left blank instead of blocking the import.
            </p>
            <button type="button" id="task-import-manual-toggle" onclick="startManualTaskImport()"
                    class="btn-glass shrink-0 px-3 py-2 text-xs font-semibold">
                Enter manually
            </button>
        </div>

        <div class="sm:col-span-2 space-y-3">
            <x-axis.drawer.field label="Upload a task list" for="task-import-file" name="file" span="full"
                                 hint="CSV, TSV, TXT, XLS, XLSX, or ODS up to 10 MB. Only a task name is needed; anything that cannot be matched is left blank.">
                <input type="file" id="task-import-file" name="file"
                       accept=".csv,.tsv,.txt,.xls,.xlsx,.ods"
                       class="axis-input text-xs">
            </x-axis.drawer.field>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="task-import-preview-button" onclick="previewTaskImport(event)"
                        class="btn-primary-glass inline-flex items-center gap-2 px-3 py-2 text-xs font-semibold">
                    <span data-task-import-preview-spinner class="hidden" aria-hidden="true"><i class="fa-solid fa-circle-notch animate-spin"></i></span>
                    <span data-task-import-preview-label>Preview file</span>
                </button>
                <button type="button" onclick="downloadTaskImportTemplate()"
                        class="btn-glass inline-flex items-center gap-2 px-3 py-2 text-xs font-semibold">
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    Download template
                </button>
            </div>
        </div>

        <div id="task-import-table-panel" class="hidden sm:col-span-2 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h4 class="text-sm font-semibold text-white">Review task rows</h4>
                    <p id="task-import-row-count" class="mt-1 text-xs text-slate-400"></p>
                </div>
                <button type="button" id="task-import-add-row" onclick="addTaskImportRow()"
                        class="btn-glass px-3 py-2 text-xs font-semibold">
                    Add row
                </button>
            </div>

            <div class="max-w-full overflow-x-auto rounded-lg border border-slate-700/70" role="region"
                 aria-label="Editable task import preview" tabindex="0">
                <table class="min-w-[1300px] w-full border-collapse text-left text-xs">
                    <thead class="bg-slate-800/80 text-slate-300">
                        <tr>
                            <th scope="col" class="px-3 py-2 font-semibold">Task name</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Description</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Assignee</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Assigned by</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Priority</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Status</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Progress</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Start date</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Deadline</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Hours</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Actual Time</th>
                            <th scope="col" class="px-3 py-2 font-semibold">Issue note</th>
                            <th scope="col" class="px-3 py-2 font-semibold"><span class="sr-only">Remove</span></th>
                        </tr>
                    </thead>
                    <tbody id="task-import-table-body" class="divide-y divide-slate-700/60 bg-slate-900/40"></tbody>
                </table>
            </div>
            <p class="text-xs leading-relaxed text-slate-400">
                Priority, status, progress, and dates are normalized where possible. Any invalid or unmatched values are reported before tasks are saved.
            </p>
        </div>

        <div id="task-import-errors" class="hidden sm:col-span-2 rounded-xl border border-red-300 bg-red-50 p-3 text-xs text-red-700 dark:border-rose-400/30 dark:bg-rose-500/10 dark:text-rose-200" role="alert">
            <p class="font-semibold">No tasks were imported. Fix these issues and try again:</p>
            <ul id="task-import-error-list" class="mt-2 list-disc space-y-1 pl-5"></ul>
        </div>
    </x-axis.drawer.section>
</x-axis.drawer>
