        {{-- Horizontal navigation under the top header --}}
        @php
            /** @var list<array{0: string, 1: string, 2: string, 3: string}> $navigationPages [page id, label, onclick, icon svg paths] */
            $navigationPages = [
                ['dashboard', 'Main Task', "switchPage('dashboard')", '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>'],
                ['daily-plan', 'Daily Plan', "switchPage('daily-plan')", '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 15 2 2 4-4"/>'],
                ['daily-report', 'Daily Report', "openReportType('Daily')", '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>'],
                ['weekly-report', 'Weekly Report', "openReportType('Weekly')", '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M7 14h2m3 0h2m3 0h.01M7 17h2m3 0h2"/>'],
                ['meeting-notes', 'Meeting Notes', "switchPage('meeting-notes')", '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>'],
                ['setup', 'Set Up', "switchPage('setup')", '<path d="M4 21v-7m0-4V3m8 18v-9m0-4V3m8 18v-5m0-4V3"/><path d="M2 14h4m4-6h4m4 8h4"/>'],
            ];
        @endphp

        <nav class="axis-topbar--nav shrink-0 select-none" aria-label="Main menu">
            <div class="axis-nav-list" id="axis-nav-list">
                {{-- Highlight that slides to the active item (positioned by initNavIndicator in axis-workspace.js) --}}
                <span class="axis-nav-indicator" aria-hidden="true"></span>
                @foreach ($navigationPages as [$pageKey, $pageLabel, $pageAction, $pageIcon])
                    <button type="button" onclick="{{ $pageAction }}" id="nav-{{ $pageKey }}" class="sidebar-link axis-nav-link" aria-label="{{ $pageLabel }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" class="axis-nav-link__icon" aria-hidden="true">{!! $pageIcon !!}</svg>
                        <span>{{ $pageLabel }}</span>
                    </button>
                @endforeach
            </div>
        </nav>
