<div id="page-meeting-notes" @class(['app-page', 'active-page' => $initialPage === 'meeting-notes', 'space-y-5'])>
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 pt-1">
        <div>
            <h1 class="text-xl font-bold text-white tracking-tight">Meeting Notes</h1>
            <p class="text-xs text-slate-300/90 mt-1 max-w-3xl">What was agreed in the team meetings. Open a note, read it, then confirm you have read it.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <label class="axis-field-shell axis-command-search flex items-center w-64">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" id="meeting-notes-search" oninput="setMeetingNotesSearch(this.value)" placeholder="Search notes…" aria-label="Search meeting notes">
            </label>
            <button type="button" id="meeting-notes-add-btn" onclick="openMeetingNoteDrawer()" class="btn-primary-glass h-11 px-4 rounded-xl text-xs font-semibold hidden items-center gap-2">
                <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>Write a note
            </button>
        </div>
    </div>

    <div id="meeting-notes-list" class="space-y-4" aria-live="polite"></div>
</div>
