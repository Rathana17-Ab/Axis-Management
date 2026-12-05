{{-- Read-only person card. Filled by openTeamMemberDetails() in axis-workspace.js through the data-member-view hooks. --}}
<x-axis.drawer id="drawer-team-member-view" mode="view" icon="fa-user" size="sm"
               breadcrumb="Team" title="Person details" description=""
               :primary-action="$canManageTeam ? 'openTeamMemberEditFromView()' : null" submit-label="Edit">
    <section class="axis-drawer__section axis-person">
        <div class="axis-person__head">
            <span class="axis-person__avatar" data-member-view="initials" aria-hidden="true">—</span>
            <div class="min-w-0">
                <p class="axis-person__name" data-member-view="name">—</p>
                <p class="axis-person__title" data-member-view="title">—</p>
                <div class="axis-person__chips">
                    <span class="axis-person__chip" data-member-view="status" data-state="active">—</span>
                    <span class="axis-person__presence" data-state="offline"><span class="axis-person__dot" aria-hidden="true"></span><span data-member-view="presence">—</span></span>
                </div>
            </div>
        </div>
    </section>

    <section class="axis-drawer__section">
        <h3 class="text-sm font-semibold text-white mb-1">Details</h3>
        <dl class="axis-person__rows">
            <div class="axis-person__row">
                <dt>Department</dt>
                <dd data-member-view="department">—</dd>
            </div>
            <div class="axis-person__row">
                <dt>Position</dt>
                <dd data-member-view="position">—</dd>
            </div>
            <div class="axis-person__row axis-person__row--block">
                <dt>Description</dt>
                <dd data-member-view="description" class="whitespace-pre-line">—</dd>
            </div>
        </dl>
    </section>

    <section class="axis-drawer__section">
        <h3 class="text-sm font-semibold text-white mb-1">Sign-in</h3>
        <dl class="axis-person__rows">
            <div class="axis-person__row">
                <dt>Login username</dt>
                <dd data-member-view="email" class="break-all">—</dd>
            </div>
            <div class="axis-person__row">
                <dt>Access</dt>
                <dd data-member-view="access">—</dd>
            </div>
        </dl>
    </section>

    <section class="axis-drawer__section">
        <h3 class="text-sm font-semibold text-white mb-3">Workload</h3>
        <dl class="axis-person__stats">
            <div>
                <dt>Open tasks</dt>
                <dd data-member-view="open">0</dd>
            </div>
            <div>
                <dt>Finished tasks</dt>
                <dd data-member-view="finished">0</dd>
            </div>
        </dl>
    </section>
</x-axis.drawer>

{{-- Big view of a person's photo, opened by clicking the avatar in the details drawer (openTeamMemberPhoto() in axis-workspace.js). --}}
<div id="modal-team-photo" class="axis-modal-overlay fixed inset-0 z-[260] hidden items-center justify-center p-4"
     role="dialog" aria-modal="true" aria-label="Profile photo preview"
     onclick="if (event.target === this) closeModal('modal-team-photo')"
     onkeydown="if (event.key === 'Escape') { event.stopPropagation(); closeModal('modal-team-photo') }">
    <div class="axis-modal relative" onclick="event.stopPropagation()">
        <button type="button" onclick="closeModal('modal-team-photo')"
                style="position:absolute;right:12px;top:12px;z-index:1"
                class="axis-topbar-icon-btn" aria-label="Close photo preview" data-autofocus>
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
        <img id="team-photo-large" src="" alt=""
             style="display:block;max-width:min(80vw,560px);max-height:70dvh;width:auto;height:auto;margin:auto"
             class="rounded-xl border border-sky-400/20 bg-sky-500/10 object-contain">
    </div>
</div>
