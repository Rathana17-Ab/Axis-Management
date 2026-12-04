<x-axis.drawer id="drawer-task-import" mode="create" icon="fa-file-import" size="md"
               breadcrumb="Tasks" title="Import tasks"
               description="Add up to 500 tasks to the product currently open in Task List."
               submit="importProjectTasks(event)" submit-label="Import tasks" busy-label="Importing…">
    <x-axis.drawer.section title="CSV file">
        <x-axis.drawer.field label="Upload CSV" for="task-import-file" name="file" required span="full"
                             hint="Use a UTF-8 CSV file no larger than 2 MB. The import is all-or-nothing; invalid rows add no tasks.">
            <input type="file" id="task-import-file" name="file" accept=".csv,text/csv" class="axis-input text-xs" required>
        </x-axis.drawer.field>

        <div class="sm:col-span-2 flex flex-col gap-2">
            <button type="button" onclick="downloadTaskImportTemplate()" class="btn-glass self-start px-3 py-2 text-xs font-semibold inline-flex items-center gap-2">
                <i class="fa-solid fa-download" aria-hidden="true"></i>
                Download CSV template
            </button>
            <p class="text-xs text-slate-400">
                Required columns: <code>name</code> and <code>assignee_email</code>. Optional columns:
                <code>description</code>, <code>assigned_by_email</code>, <code>priority</code>, <code>status</code>,
                <code>progress</code>, <code>start_date</code>, <code>deadline</code>, and <code>est_hours</code>.
            </p>
            <p class="text-xs text-slate-400">
                Use High, Medium, or Low for priority; Not yet started, Processing, or Finished for status;
                and YYYY-MM-DD for dates. Assignees must be active employees; assigned-by emails must belong to active leaders.
            </p>
        </div>

        <div id="task-import-errors" class="hidden sm:col-span-2 rounded-xl border border-red-300 bg-red-50 p-3 text-xs text-red-700 dark:border-rose-400/30 dark:bg-rose-500/10 dark:text-rose-200" role="alert">
            <p class="font-semibold">No tasks were imported. Fix these CSV issues and try again:</p>
            <ul id="task-import-error-list" class="mt-2 list-disc space-y-1 pl-5"></ul>
        </div>
    </x-axis.drawer.section>
</x-axis.drawer>
