<x-axis.drawer id="drawer-team-member-view" mode="view" icon="fa-user" size="sm"
               breadcrumb="Team" title="Person details" description=""
               :primary-action="$canManageTeam ? 'openTeamMemberEditFromView()' : null" submit-label="Edit">
    <x-axis.drawer.section title="Profile">
        <dl class="contents">
            <x-axis.drawer.detail label="Name"><span data-member-view="name">—</span></x-axis.drawer.detail>
            <x-axis.drawer.detail label="Job title"><span data-member-view="title">—</span></x-axis.drawer.detail>
            <x-axis.drawer.detail label="Department"><span data-member-view="department">—</span></x-axis.drawer.detail>
            <x-axis.drawer.detail label="Position"><span data-member-view="position">—</span></x-axis.drawer.detail>
            <x-axis.drawer.detail label="Status"><span data-member-view="status">—</span></x-axis.drawer.detail>
            <x-axis.drawer.detail label="Activity"><span data-member-view="presence">—</span></x-axis.drawer.detail>
            <x-axis.drawer.detail label="Description" span="full"><span data-member-view="description" class="whitespace-pre-line">—</span></x-axis.drawer.detail>
        </dl>
    </x-axis.drawer.section>
    <x-axis.drawer.section title="Sign-in">
        <dl class="contents">
            <x-axis.drawer.detail label="Login username" span="full"><span data-member-view="email" class="font-mono break-all">—</span></x-axis.drawer.detail>
            <x-axis.drawer.detail label="Access"><span data-member-view="access">—</span></x-axis.drawer.detail>
        </dl>
    </x-axis.drawer.section>
    <x-axis.drawer.section title="Workload">
        <dl class="contents">
            <x-axis.drawer.detail label="Open tasks"><span data-member-view="open" class="font-mono">0</span></x-axis.drawer.detail>
            <x-axis.drawer.detail label="Finished tasks"><span data-member-view="finished" class="font-mono">0</span></x-axis.drawer.detail>
        </dl>
    </x-axis.drawer.section>
</x-axis.drawer>
