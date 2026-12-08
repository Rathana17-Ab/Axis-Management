                <!-- ===================================================================== -->
                <!-- PAGE 2: TASK LIST DETAIL (`task-detail` - `admin/project-task-list`)  -->
                <!-- ===================================================================== -->
                <div id="page-task-detail" @class(['app-page axis-task-detail-page', 'active-page' => $initialPage === 'task-detail', 'space-y-5'])>

                    <!-- 1. MODULE HEADER (plain, no card): back link, name + status, key facts, actions (filled by renderTaskDetailPage) -->
                    <div class="axis-task-detail-header ent-card flex flex-wrap items-start justify-between gap-x-6 gap-y-4 p-5">
                        <div class="flex-1 min-w-[min(100%,420px)]">
                            <button type="button" onclick="leaveTaskPage()" class="axis-hero-back">
                                <i class="fa-solid fa-chevron-left text-[10px]" aria-hidden="true"></i>
                                <span id="td-back-label">All products</span>
                            </button>

                            <div class="mt-3 flex items-center gap-4">
                            <span class="axis-hero-icon" aria-hidden="true"><i class="fa-solid fa-cubes"></i></span>
                            <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                {{-- The title is the product switcher (toggleModuleSwitcher / renderModuleSwitcher) --}}
                                <div class="relative z-40">
                                    <h1 class="text-2xl font-bold text-white tracking-tight">
                                        <button type="button" id="td-switch-btn" onclick="toggleModuleSwitcher()" class="axis-module-switch"
                                            aria-haspopup="listbox" aria-expanded="false" aria-controls="td-switch-menu" title="Switch product">
                                            <span id="td-title">Axis Core System</span>
                                            <i class="fa-solid fa-chevron-down axis-module-switch__chevron" aria-hidden="true"></i>
                                        </button>
                                    </h1>
                                    <div id="td-switch-menu" class="axis-module-menu hidden" onkeydown="handleModuleSwitcherKey(event)">
                                        <input type="search" id="td-switch-search" class="axis-input axis-module-menu__search hidden" placeholder="Find a product…"
                                            aria-label="Find a product" oninput="renderModuleSwitcher(this.value)">
                                        <div id="td-switch-list" role="listbox" aria-label="Products"></div>
                                    </div>
                                </div>
                                <span id="td-code-badge" class="axis-hero-code">PROJ-1888</span>
                                <span id="td-status-badge" class="px-2.5 py-0.5 rounded-full border text-xs font-semibold">—</span>
                            </div>
                            <p id="td-subline" class="mt-1 text-sm text-slate-400">Tasks, who's on them, time tracked, and any issues along the way.</p>
                            </div>
                            </div>

                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($canManageModules)
                                <button type="button" onclick="openProjectEdit(activeProjectId)" class="btn-glass axis-hero-action" title="Edit this product's details and team">
                                    <i class="fa-solid fa-pen-to-square text-xs" aria-hidden="true"></i>
                                    <span>Edit</span>
                                </button>
                            @endif
                            <button type="button" onclick="exportActiveTasksCSV()" class="btn-glass axis-hero-action">
                                <i class="fa-solid fa-download text-xs" aria-hidden="true"></i>
                                <span>Export</span>
                            </button>
                            @if ($canEditTaskList)
                                <button type="button" onclick="openTaskImportDrawer()" class="btn-glass axis-hero-action">
                                    <i class="fa-solid fa-file-import text-xs" aria-hidden="true"></i>
                                    <span>Import</span>
                                </button>
                            @endif
                            <button type="button" onclick="openDevIssueDrawer()" class="btn-glass axis-hero-action">
                                <i class="fa-solid fa-bug text-xs" aria-hidden="true"></i>
                                <span>Issues</span>
                            </button>
                            @if ($canEditTaskList)
                                <button type="button" onclick="openModal('modal-create-task')" class="btn-primary-glass axis-hero-action">
                                    <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                                    <span>New task</span>
                                </button>
                            @endif
                        </div>
                        <dl class="axis-hero-meta axis-task-detail-meta">
                            <div>
                                <dt><i class="fa-regular fa-building" aria-hidden="true"></i>Customer</dt>
                                <dd id="td-company">—</dd>
                            </div>
                            <div>
                                <dt><i class="fa-solid fa-layer-group" aria-hidden="true"></i>Product</dt>
                                <dd id="td-domain-pill">—</dd>
                            </div>
                            <div>
                                <dt><i class="fa-regular fa-user" aria-hidden="true"></i>Lead</dt>
                                <dd id="td-mgr-pill">—</dd>
                            </div>
                            <div>
                                <dt><i class="fa-regular fa-calendar" aria-hidden="true"></i>Deadline</dt>
                                <dd><span id="td-dl-pill">—</span> <span id="td-dl-left" class="text-xs font-medium"></span></dd>
                            </div>
                            <div id="td-progress-tile">
                                <dt><span><i class="fa-solid fa-chart-line" aria-hidden="true"></i>Progress</span><span id="td-progress-count" class="axis-hero-meta__count" title="Tasks / done"></span></dt>
                                <dd><span id="td-progress-text">—</span></dd>
                                <div class="axis-hero-meta__bar" aria-hidden="true"><span id="td-progress-bar" style="width:0%"></span></div>
                            </div>
                        </dl>
                    </div>

                    <!-- 4. Task filters: search, grouped filters and view actions -->
                    <div id="sticky-task-filter-bar" class="sticky-filter-dock axis-command-bar axis-task-detail-toolbar">
                        <label class="axis-field-shell axis-command-search flex items-center">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <input type="text" id="task-inline-search"
                                oninput="renderTasksTableRows()"
                                placeholder="Search tasks or people…"
                                aria-label="Search tasks">
                            <button type="button" id="td-clear-search-btn" onclick="clearSingleTaskFilter('search')" class="hidden axis-field-shell__clear" aria-label="Clear search">&times;</button>
                        </label>
                        <div class="axis-task-detail-filters">
                            <select id="td-flt-issue" onchange="setTaskIssueFilter(this.value)" class="ent-input axis-select-control" aria-label="Show">
                                <option value="all" id="cnt-tasks-all">All tasks</option>
                                <option value="running" id="cnt-tasks-running">Timer running</option>
                                <option value="open" id="cnt-tasks-open">Open issues</option>
                                <option value="resolved" id="cnt-tasks-resolved">Fixed</option>
                            </select>
                            <select id="td-flt-maintask" onchange="renderTasksTableRows(true)" class="ent-input axis-select-control" aria-label="Main task" hidden>
                                <option value="all">All main tasks</option>
                            </select>
                            <select id="td-flt-handler" onchange="renderTasksTableRows(true)" class="ent-input axis-select-control" aria-label="Assignee">
                                <option value="all">Everyone</option>
                            </select>
                            <select id="td-flt-status" onchange="renderTasksTableRows(true)" class="ent-input axis-select-control" aria-label="Status">
                                <option value="all">All statuses</option>
                                @foreach (\App\Enums\WorkStatus::cases() as $workStatus)
                                <option value="{{ $workStatus->value }}">{{ $workStatus->value }}</option>
                                @endforeach
                            </select>
                            <select id="td-flt-priority" onchange="renderTasksTableRows(true)" class="ent-input axis-select-control" aria-label="Priority">
                                <option value="all">All priorities</option>
                                <option value="High">High</option>
                                <option value="Medium">Medium</option>
                                <option value="Low">Low</option>
                            </select>
                            <select id="td-flt-sort" onchange="renderTasksTableRows(true)" class="ent-input axis-select-control" aria-label="Sort by">
                                <option value="default">Default order</option>
                                <option value="progress-desc">Progress (high → low)</option>
                                <option value="progress-asc">Progress (low → high)</option>
                                <option value="hours-desc">Time logged (most first)</option>
                                <option value="priority">Priority (high → low)</option>
                                <option value="deadline-asc">Deadline (soonest first)</option>
                                <option value="deadline-desc">Deadline (latest first)</option>
                            </select>
                        </div>
                        <div class="axis-command-actions flex items-center gap-1.5">
                            <div class="axis-view-switch inline-flex items-center" role="group" aria-label="View">
                                <button type="button" id="td-view-table-btn" onclick="setTaskDetailViewMode('table')" class="axis-view-switch__btn is-active" title="Table view" aria-label="Table view">
                                    <i class="fa-solid fa-table-list"></i>
                                </button>
                                <button type="button" id="td-view-cards-btn" onclick="setTaskDetailViewMode('cards')" class="axis-view-switch__btn" title="Card view" aria-label="Card view">
                                    <i class="fa-solid fa-grip"></i>
                                </button>
                            </div>
                            <button type="button" onclick="resetTaskDetailFilters()" class="btn-glass text-xs font-semibold flex items-center gap-1.5 shrink-0" title="Reset filters">
                                <i class="fa-solid fa-rotate-left text-[10px]" aria-hidden="true"></i>
                                <span>Reset</span>
                            </button>
                        </div>
                    </div>

                    <!-- Active task filters: removable chips -->
                    <div id="td-active-chips-bar" class="hidden axis-filter-strip flex-wrap items-center gap-1.5">
                        <div id="td-active-chips-list" class="flex flex-wrap items-center gap-1.5"></div>
                        <button type="button" onclick="resetTaskDetailFilters()" class="axis-filter-clear">Clear all</button>
                    </div>

                    <!-- 5. FEATURE & TASK LIST WORKSPACE CARD -->
                    <div id="td-results-card" class="ent-card overflow-hidden">
                        <!-- Task list heading -->
                        <div class="axis-task-list-heading px-5 py-3.5 border-b border-sky-400/15 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                    <h2 class="axis-task-list-title text-sm font-bold text-white">Task list</h2>
                                    <span id="td-showing-count-pill" class="axis-task-list-count">Showing 4 of 4 tasks</span>
                                </div>
                                <p class="text-xs text-slate-400">{{ $canEditTaskList ? 'Click any field to change it. Changes save automatically.' : 'Review task progress, timing and notes.' }}</p>
                            </div>

                        </div>

                        <!-- TABLE VIEW: wide table; task name and actions stay pinned while the middle scrolls -->
                        <div id="td-table-view-wrap" class="overflow-x-auto axis-hscroll">
                            <table class="w-full ent-table axis-wide-table axis-task-table text-left border-collapse">
                                <thead>
                                    <tr>
                                        <th class="py-3 pl-5 pr-3 axis-sticky-left">Task</th>
                                        <th class="py-3 px-3">Status</th>
                                        <th class="py-3 px-3">Progress</th>
                                        <th class="py-3 px-3">Assignee</th>
                                        <th class="py-3 px-3">Assigned by</th>
                                        <th class="py-3 px-3">Priority</th>
                                        <th class="py-3 px-3">Time</th>
                                        <th class="py-3 px-3" aria-sort="none" data-task-sort="deadline">
                                            <button type="button" onclick="sortTasksByDeadline()" class="axis-sort-btn">
                                                <span>Deadline</span>
                                                <i class="fa-solid fa-sort" aria-hidden="true"></i>
                                            </button>
                                        </th>
                                        <th class="py-3 pl-3 {{ $canEditTaskList ? 'pr-8' : 'pr-5' }}">Notes</th>
                                        @if ($canEditTaskList)
                                            <th id="td-actions-header" class="py-3 pl-3 pr-5 axis-sticky-right text-right">Actions</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody id="tasks-tbody"></tbody>
                            </table>
                        </div>

                        <!-- BENTO CARD GRID VIEW CONTAINER (Hidden by default) -->
                        <div id="td-cards-view-wrap" class="hidden p-5 grid grid-cols-1 md:grid-cols-2 gap-4"></div>
                    </div>
                </div>
