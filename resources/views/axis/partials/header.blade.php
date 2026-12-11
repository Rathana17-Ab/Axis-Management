            <!-- ===================================================================== -->
            <!-- TOP HEADER — flat Axis Sales top bar (.axis-topbar*, axis-sales-theme)  -->
            <!-- Items collapse by the bar's own width (container queries, .tb-* in     -->
            <!-- axis-sales-theme.css), so the pinned sidebar never makes them overlap. -->
            <!-- Element ids are driven by updateDynamicHeader(), the timer loop,      -->
            <!-- and the live save-status listener.                                    -->
            <!-- ===================================================================== -->
            <div class="axis-topbar-wrap shrink-0 z-40 relative select-none">
                <header class="axis-topbar">

                    <!-- Brand: logo and name (the name hides on narrow bars, the logo always shows) -->
                    <div class="axis-topbar__brand">
                        <button type="button" onclick="switchPage('dashboard')" class="axis-topbar__logo" aria-label="Axis Management — Project">
                            <img src="{{ asset('images/brand/axis-symbol-white.png') }}?v={{ filemtime(public_path('images/brand/axis-symbol-white.png')) }}" alt="" aria-hidden="true" width="40" height="40" class="block w-10 h-10 object-contain">
                        </button>
                        <div class="tb-show-md min-w-0">
                            <div class="text-[16px] font-semibold text-white leading-tight whitespace-nowrap">Axis Management</div>
                            <div class="text-xs text-slate-400 mt-0.5 whitespace-nowrap">Project hub</div>
                        </div>
                    </div>

                    <span class="axis-topbar__divider tb-show-sm" aria-hidden="true"></span>

                    <!-- Page title + breadcrumb -->
                    <div class="axis-topbar__heading">
                        <div class="axis-topbar__subtitle flex items-center gap-1.5 min-w-0">
                            <button type="button" id="header-section-label" onclick="openHeaderSection()" class="axis-topbar__crumb truncate">Project Management</button>
                        </div>
                        <div class="flex items-center gap-2 min-w-0">
                            <h2 id="header-page-title" class="axis-topbar__title truncate">Projects</h2>
                            <span id="header-page-badge" class="tb-show-lg inline-flex items-center px-2 h-5 rounded-full text-xs font-medium bg-sky-500/15 text-sky-300 border border-sky-400/25 shrink-0 whitespace-nowrap">{{ $axisProjects->count() }} projects</span>
                        </div>
                    </div>

                    <span class="axis-topbar__divider tb-show-lg" aria-hidden="true"></span>

                    <!-- Search · running timer · save status -->
                    <div class="axis-topbar__middle flex items-center gap-2">
                        <button type="button" id="header-global-search" onclick="openCommandPalette()"
                            class="axis-topbar-pill axis-topbar-pill--search tb-search-full"
                            aria-haspopup="dialog" aria-controls="axis-command-palette" aria-keyshortcuts="Meta+K Control+K">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <span class="flex-1 text-left text-slate-400 truncate">Search anything…</span>
                            <kbd id="header-search-shortcut" class="text-xs font-mono text-sky-300/80 bg-white/[0.06] border border-sky-400/20 px-1.5 py-0.5 rounded shrink-0">⌘K</kbd>
                        </button>
                        <button type="button" onclick="openCommandPalette()" class="axis-topbar-icon-btn tb-search-icon" aria-label="Search" aria-haspopup="dialog" aria-controls="axis-command-palette">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        </button>

                        <span id="header-sync-pill" class="axis-topbar-pill axis-topbar-pill--status tb-show-md shrink-0" data-state="idle" role="status" aria-live="polite" title="Up to date">
                            <i class="fa-regular fa-circle-check" aria-hidden="true"></i>
                            <span id="header-sync-label" class="tb-show-xl">Up to date</span>
                        </span>

                    </div>

                    <!-- Actions -->
                    <div class="flex items-center gap-2 shrink-0">
                        <select id="header-module-select" onchange="jumpToProduct(this.value)" class="ent-input tb-show-xl h-11 px-3.5 w-48 text-sm shrink-0" aria-label="Select a product">
                            <option value="">Select product…</option>
                        </select>

                        <button type="button" id="header-create-btn" onclick="triggerHeaderContextCreate(this)" class="axis-topbar-create btn-primary-glass" title="Create" aria-label="Create">
                            <svg id="header-create-icon" class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                <line x1="12" y1="5" x2="12" y2="19"></line>
                                <line x1="5" y1="12" x2="19" y2="12"></line>
                            </svg>
                            <span id="header-create-label" class="tb-show-xl">New project</span>
                        </button>

                        <span class="axis-topbar__divider tb-show-md" aria-hidden="true"></span>

                        <button type="button" class="axis-topbar-icon-btn tb-show-sm" onclick="refreshWorkspaceData(this)" title="Reload the latest data" aria-label="Reload the latest data">
                            <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                        </button>

                        <button type="button" onclick="switchPage('reports')" class="axis-topbar-icon-btn tb-show-xs" title="Reports" aria-label="Reports">
                            <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
                        </button>

                        <div class="relative shrink-0">
                            <button type="button" id="header-notification-btn" onclick="toggleNotificationMenu()" class="axis-topbar-icon-btn relative" aria-label="Notifications" title="Notifications" aria-haspopup="menu" aria-expanded="false" aria-controls="header-notification-menu">
                                <i class="fa-regular fa-bell" aria-hidden="true"></i>
                                <span id="header-notification-badge" class="hidden absolute -right-1 -top-1 min-w-[16px] rounded-full bg-rose-500 px-1 text-center text-[10px] font-semibold leading-4 text-white" aria-hidden="true"></span>
                            </button>

                            <div id="header-notification-menu" class="hidden ent-card axis-account-menu absolute right-0 z-40 mt-2 w-80 max-w-[calc(100vw-24px)] overflow-hidden" role="dialog" aria-label="Notifications">
                                <div class="flex items-center justify-between gap-3 px-4 py-3">
                                    <span class="text-sm font-semibold text-white">Notifications</span>
                                    <button type="button" id="notification-read-all" onclick="markAllNotificationsRead()" class="text-xs font-medium text-sky-300 hover:text-sky-200">Mark all as read</button>
                                </div>
                                <div class="border-t border-white/10" aria-hidden="true"></div>
                                <ul id="notification-list" class="max-h-96 overflow-y-auto"></ul>
                            </div>
                        </div>

                        <div class="relative shrink-0">
                            <button type="button" id="header-theme-toggle" onclick="toggleThemeMenu()" class="axis-topbar-icon-btn" aria-label="Theme: Dark. Change theme" title="Theme: Dark" aria-haspopup="menu" aria-expanded="false" aria-controls="header-theme-menu">
                                <i class="fa-solid fa-moon" aria-hidden="true"></i>
                            </button>

                            <div id="header-theme-menu" class="hidden ent-card axis-account-menu absolute right-0 z-40 mt-2 w-60 max-w-[calc(100vw-24px)] overflow-hidden p-1.5" role="menu" aria-label="Choose a theme">
                                @foreach ([['dark', 'Dark', 'Navy surfaces'], ['light', 'Light', 'Cool white surfaces'], ['mint', 'Light Mint', 'Soft mint surfaces'], ['midnight', 'Midnight', 'Black surfaces, violet accents']] as [$themeKey, $themeLabel, $themeHint])
                                    <button type="button" role="menuitemradio" aria-checked="false" data-theme-option="{{ $themeKey }}" data-profile-menu-item onclick="setTheme('{{ $themeKey }}')"
                                            class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left transition-colors hover:bg-white/10">
                                        <span class="axis-theme-swatch axis-theme-swatch--{{ $themeKey }}" aria-hidden="true"></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm font-medium">{{ $themeLabel }}</span>
                                            <span class="block text-[11px] opacity-70">{{ $themeHint }}</span>
                                        </span>
                                        <i class="fa-solid fa-check text-xs invisible" data-theme-check aria-hidden="true"></i>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div class="relative shrink-0">
                            <button type="button" id="header-profile-btn" onclick="toggleProfileMenu()" class="axis-topbar-pill axis-topbar-profile shrink-0" title="Account menu" aria-label="View profile" aria-haspopup="menu" aria-expanded="false" aria-controls="header-profile-menu">
                                @if ($currentUser?->avatarUrl)
                                    <img id="top-avatar" src="{{ $currentUser->avatarUrl }}"
                                         alt="{{ $currentUser->name }}'s profile photo"
                                         class="h-7 w-7 shrink-0 rounded-[10px] border border-sky-400/25 bg-sky-500/10 object-cover">
                                @else
                                    <span id="top-avatar" class="w-7 h-7 rounded-[10px] bg-gradient-to-br from-[#2F6FD6] to-[#2EC6E8] text-white font-bold text-xs flex items-center justify-center shrink-0">
                                        {{ $currentUser?->initials }}
                                    </span>
                                @endif
                                <span id="top-username" class="tb-show-2xl font-medium whitespace-nowrap">{{ $currentUser?->name }}</span>
                                <i class="fa-solid fa-chevron-down text-[10px] text-slate-300 shrink-0" aria-hidden="true"></i>
                            </button>

                            <div id="header-profile-menu" class="hidden ent-card axis-account-menu absolute right-0 z-40 mt-2 w-72 max-w-[calc(100vw-24px)] overflow-hidden" role="menu" aria-labelledby="header-profile-btn">
                                {{-- Who is signed in --}}
                                <div class="flex items-center gap-3 px-4 py-4" role="none">
                                    @if ($currentUser?->avatarUrl)
                                        <img src="{{ $currentUser->avatarUrl }}" alt="" aria-hidden="true"
                                             class="h-11 w-11 shrink-0 rounded-xl border border-sky-400/25 bg-sky-500/10 object-cover">
                                    @else
                                        <span class="h-11 w-11 shrink-0 rounded-xl bg-gradient-to-br from-[#2F6FD6] to-[#2EC6E8] text-white font-bold text-sm flex items-center justify-center" aria-hidden="true">
                                            {{ $currentUser?->initials }}
                                        </span>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-white truncate">{{ $currentUser?->name }}</div>
                                        @if (filled($currentUser?->job_title))
                                            <div class="text-xs text-slate-300 truncate mt-0.5">{{ $currentUser->job_title }}</div>
                                        @endif
                                        <div class="text-xs text-slate-400 truncate mt-0.5">@if ($currentUser?->email)<button type="button" class="axis-email-reveal" data-masked="{{ $currentUser->maskedEmail }}" data-full="{{ $currentUser->email }}" aria-pressed="false" title="Click to show your full email" onclick="toggleOwnEmail(this)">{{ $currentUser->maskedEmail }}</button>@endif</div>
                                    </div>
                                </div>
                                <div class="border-t border-white/10" aria-hidden="true"></div>
                                <div class="p-1.5">
                                    <button type="button" role="menuitem" data-profile-menu-item onclick="switchPage('profile')" class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-medium text-slate-100 transition-colors hover:bg-white/10 hover:text-white">
                                        <i class="fa-regular fa-user w-4 text-center text-sm text-slate-300" aria-hidden="true"></i>
                                        <span>Profile</span>
                                    </button>
                                </div>
                                <div class="border-t border-white/10" aria-hidden="true"></div>
                                <form method="POST" action="{{ route('logout') }}" class="p-1.5">
                                    @csrf
                                    <button type="submit" id="header-profile-sign-out" role="menuitem" data-profile-menu-item class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-medium text-rose-300 transition-colors hover:bg-white/10">
                                        <i class="fa-solid fa-right-from-bracket w-4 text-center text-sm" aria-hidden="true"></i>
                                        <span>Sign out</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </header>
            </div>
