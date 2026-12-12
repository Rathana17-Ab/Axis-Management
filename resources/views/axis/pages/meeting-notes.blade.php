<div id="page-meeting-notes" @class(['app-page', 'active-page' => $initialPage === 'meeting-notes', 'space-y-5'])>
    <div class="flex flex-wrap items-start justify-between gap-4 pt-1">
        <div>
            <h1 class="text-xl font-bold text-white tracking-tight">Meeting Notes</h1>
            <p class="text-xs text-slate-300/90 mt-1 max-w-3xl">What was agreed in the team meetings. Open a note, read it, then confirm you have read it.</p>
        </div>
        <button type="button" id="meeting-notes-add-btn" onclick="openMeetingNoteDrawer()" class="btn-primary-glass h-11 px-4 rounded-xl text-xs font-semibold hidden items-center gap-2">
            <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>Write a note
        </button>
    </div>

    <section class="ent-card axis-profile-card" aria-label="Filter meeting notes">
        <div class="flex flex-wrap items-center gap-3 p-3">
            <label class="axis-field-shell axis-command-search flex items-center">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" id="meeting-notes-search" oninput="setMeetingNotesSearch(this.value)" placeholder="Search notes…" aria-label="Search meeting notes">
            </label>
            <select id="meeting-notes-read-filter" onchange="setMeetingNotesReadFilter(this.value)" class="ent-input axis-select-control" aria-label="Filter by read status">
                <option value="all">All notes</option>
                <option value="unread">Unread</option>
                <option value="read">Read</option>
            </select>
            <select id="meeting-notes-period-filter" onchange="setMeetingNotesPeriod(this.value)" class="ent-input axis-select-control" aria-label="Filter by meeting date">
                <option value="all">All time</option>
                <option value="week">This week</option>
                <option value="month">This month</option>
            </select>
            <button type="button" id="meeting-notes-clear" onclick="clearMeetingNotesFilters()" class="hidden btn-glass h-11 px-3 text-xs font-semibold whitespace-nowrap">Clear filters</button>
        </div>
    </section>

    <div id="meeting-notes-list" class="space-y-4" aria-live="polite"></div>
</div>
