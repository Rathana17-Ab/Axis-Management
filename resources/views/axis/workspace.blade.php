@extends('layouts.axis')

@section('content')
    <!-- Toast Notifications -->
    <div id="toast-container" role="status" aria-live="polite" class="fixed bottom-4 right-4 z-[300] flex flex-col gap-2 pointer-events-none"></div>

    <!-- ===================================================================== -->
    <!-- MAIN AUTHENTICATED WORKSPACE (Opens Immediately)                      -->
    <!-- ===================================================================== -->
    <div class="flex-1 flex flex-col h-full w-full min-w-0 overflow-hidden">
        @include('axis.partials.header')
        @include('axis.partials.header-nav')

        @if ($currentUser?->password_needs_update)
            <div id="password-update-notice" role="alert" class="flex flex-wrap items-center justify-between gap-3 border-b border-amber-400/25 bg-amber-500/10 px-5 py-2.5">
                <p class="flex items-center gap-2.5 text-xs text-amber-100">
                    <i class="fa-solid fa-shield-halved text-amber-300" aria-hidden="true"></i>
                    <span><strong class="font-semibold">Your password is not secure enough.</strong> It does not meet our current password rules. Please change it to keep your account safe.</span>
                </p>
                <a href="{{ route('admin.profile') }}" class="btn-glass h-8 px-3 text-xs font-semibold inline-flex items-center">Change password</a>
            </div>
        @endif

        <!-- SCROLLABLE PAGE VIEWPORT -->
        <main id="axis-main" class="flex-1 overflow-y-auto p-5">

                @include('axis.pages.dashboard')
                @include('axis.pages.setup')
                @include('axis.pages.daily-plan')
                @include('axis.pages.team-plan')
                @include('axis.pages.meeting-notes')
                @include('axis.pages.projects')
                @include('axis.pages.modules')
                @include('axis.pages.module-details')
                @include('axis.pages.task-detail')
                @include('axis.pages.reports')
                @include('axis.pages.team')
                @include('axis.pages.profile')
                @include('axis.pages.roles')
                @include('axis.pages.work-queues')
                @include('axis.pages.sharing')
                @include('axis.pages.p18')

        </main>
    </div>
    <div id="axis-scroll-controls" class="fixed bottom-3 right-2 z-[60] hidden flex flex-col gap-1 opacity-50 transition-opacity hover:opacity-100 focus-within:opacity-100"
         role="group" aria-label="Page scroll controls">
        <button type="button" id="axis-scroll-top" class="axis-topbar-icon-btn !h-7 !w-7 !rounded-lg !text-[11px] disabled:opacity-40 disabled:cursor-not-allowed"
                aria-label="Scroll to top" title="Scroll to top" onclick="scrollWorkspaceMain('top')">
            <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
        </button>
        <button type="button" id="axis-scroll-bottom" class="axis-topbar-icon-btn !h-7 !w-7 !rounded-lg !text-[11px] disabled:opacity-40 disabled:cursor-not-allowed"
                aria-label="Scroll to bottom" title="Scroll to bottom" onclick="scrollWorkspaceMain('bottom')">
            <i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
        </button>
    </div>

    <!-- ===================================================================== -->
    <!-- MODALS & SLIDE-OVER DRAWERS                                           -->
    <!-- ===================================================================== -->
    @include('axis.partials.command-palette')

    {{-- Universal drawers (resources/views/components/axis/drawer.blade.php) --}}
    @include('axis.drawers.project-create')
    @include('axis.drawers.axis-project-edit')
    @include('axis.drawers.add-project')
    @include('axis.drawers.main-task-create')
    @include('axis.drawers.main-task-edit')
    @include('axis.drawers.main-task-view')
    @include('axis.drawers.project-view')
    @include('axis.drawers.project-edit')
    @include('axis.drawers.create-task')
    @include('axis.drawers.import-tasks')
    @include('axis.drawers.daily-plan-add')
    @include('axis.drawers.team-plan-add')
    @include('axis.drawers.meeting-note')
    @include('axis.drawers.daily-plan-other-tasks')
    @include('axis.drawers.daily-plan-detail')
    @include('axis.drawers.daily-plan-preview')
    @include('axis.drawers.task-edit')
    @include('axis.drawers.dev-issue')
    @include('axis.drawers.report')
    @include('axis.drawers.report-view')
    @include('axis.drawers.team-member')
    @include('axis.drawers.team-member-view')
    @include('axis.drawers.team-member-edit')
    @include('axis.drawers.team-member-password')
    @include('axis.drawers.department-edit')
    @include('axis.drawers.position-edit')
    @include('axis.drawers.confirm')

    {{-- Dialogs that are not CRUD drawers --}}
    @include('axis.modals.department-create')
    @include('axis.modals.position-create')
@endsection

@push('scripts')
    <script>
        window.AxisBootstrap = @json($bootstrap);
    </script>
    <script src="{{ asset('js/axis-workspace.js') }}?v={{ filemtime(public_path('js/axis-workspace.js')) }}"></script>
@endpush
