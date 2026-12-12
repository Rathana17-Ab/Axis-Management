{{-- Write or edit a meeting note (leaders and planners). Filled by openMeetingNoteDrawer() in axis-workspace.js. --}}
<x-axis.drawer id="modal-meeting-note" mode="create" icon="fa-clipboard-list" size="lg" layer="240"
               breadcrumb="Meeting Notes" title="Write a note" description="Everyone can read it. Keep your headings and bullets as you type them."
               submit="submitMeetingNote(event)" submit-label="Publish note">
    <x-axis.drawer.section title="Note">
        <x-axis.drawer.field label="Title" for="mn-title" name="title" required span="full">
            <input type="text" id="mn-title" maxlength="255" placeholder="e.g. Meeting note" class="axis-input" required>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Meeting date" for="mn-date" name="meeting_date" required span="full">
            <span class="axis-date-pick w-full">
                <i class="fa-regular fa-calendar axis-date-pick__icon" aria-hidden="true"></i>
                <input type="date" id="mn-date" class="axis-input w-full" required>
            </span>
        </x-axis.drawer.field>
        <x-axis.drawer.field label="Note" for="mn-body" name="body" required span="full">
            <textarea id="mn-body" rows="16" maxlength="20000" class="axis-input leading-relaxed" required
                      placeholder="1- Update V2:&#10;&#10;• Axis Hotel PMS : (business and starter version)&#10;=> Deadline: 30/Dec/2026"></textarea>
        </x-axis.drawer.field>
    </x-axis.drawer.section>
</x-axis.drawer>
