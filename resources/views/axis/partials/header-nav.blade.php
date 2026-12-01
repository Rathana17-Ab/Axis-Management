        {{-- Main navigation bar: one tab per page. switchPage() marks the active tab via #nav-{page} + .sidebar-link. --}}
        @php
            /** @var list<array{0: string, 1: string, 2: string, 3: string}> $navPages [page id, label, onclick, icon svg paths] */
            $navPages = [
                ['dashboard', 'Dashboard', "switchPage('dashboard')", '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>'],
                ['projects', 'Projects', "switchPage('projects')", '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>'],
                ['modules', 'Products', "switchPage('modules')", '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect width="8" height="4" x="8" y="2" rx="1"/>'],
                ['task-detail', 'Tasks', 'openProjectTaskList(activeProjectId)', '<rect width="6" height="6" x="3" y="5" rx="1"/><path d="m3 17 2 2 4-4"/><path d="M13 6h8"/><path d="M13 12h8"/><path d="M13 18h8"/>'],
                ['reports', 'Reports', "switchPage('reports')", '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/>'],
                ['team', 'Set Up', "switchPage('team')", '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
            ];
        @endphp

        <div class="axis-hnav shrink-0 select-none">
            <button type="button" onclick="switchPage('dashboard')" class="axis-hnav__brand" aria-label="Axis Management — dashboard">
                <img src="{{ asset('images/brand/axis-symbol-white.png') }}?v={{ filemtime(public_path('images/brand/axis-symbol-white.png')) }}" alt="" aria-hidden="true" width="40" height="40" class="axis-hnav__logo">
                <span class="axis-hnav__wordmark">Axis Management</span>
            </button>

            <span class="axis-hnav__divider" aria-hidden="true"></span>

            <nav class="axis-hnav__nav" aria-label="Pages">
                @foreach ($navPages as [$pageKey, $pageLabel, $pageAction, $pageIcon])
                    <button type="button" onclick="{{ $pageAction }}" id="nav-{{ $pageKey }}" class="sidebar-link axis-hnav__item">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $pageIcon !!}</svg>
                        <span>{{ $pageLabel }}</span>
                    </button>
                @endforeach
            </nav>
        </div>
