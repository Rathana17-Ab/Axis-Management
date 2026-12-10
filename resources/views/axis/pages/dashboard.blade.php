                <!-- ===================================================================== -->
                <!-- PAGE 0: DASHBOARD (`dashboard`) — product overview, filled by renderDashboard() -->
                <!-- ===================================================================== -->
                <div id="page-dashboard" @class(['app-page', 'active-page' => $initialPage === 'dashboard', 'space-y-5'])>

                    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pt-1">
                        <div>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                <h1 class="text-xl font-bold text-white tracking-tight">Main Task</h1>
                                <div class="relative z-40">
                                    <button type="button" id="dash-product-chip" onclick="toggleDashProductMenu()" class="axis-product-chip axis-product-chip--select"
                                            aria-haspopup="listbox" aria-expanded="false" aria-controls="dash-product-menu" title="Change the product" hidden></button>
                                    <div id="dash-product-menu" class="axis-module-menu hidden" onkeydown="handleDashProductKey(event)">
                                        <div id="dash-product-list" role="listbox" aria-label="Products"></div>
                                    </div>
                                </div>
                            </div>
                            <p id="dash-subtitle" class="text-xs text-slate-300/90 mt-1 max-w-3xl">Main tasks group the work of a product. Each one has its own tasks, owner and deadline.</p>
                            <!-- Small counts under the subtitle: main tasks of the picked product, all products, all tasks. Filled by renderMainTasksOverall(). -->
                            <div id="main-task-overall" class="mt-2.5 flex flex-wrap items-center gap-2" aria-label="Counts"></div>
                        </div>
                        <div class="axis-page-actions flex flex-wrap items-center gap-2 max-w-full">
                            <select id="mt-flt-maintask" onchange="setMainTaskFilter('mainTask', this.value)" class="ent-input axis-select-control" aria-label="Filter by main task" hidden>
                                <option value="all">All main tasks</option>
                            </select>
                            @if ($canAddMainTasks)
                                <button type="button" onclick="openMainTaskCreateFor(boardProductId())" class="btn-primary-glass px-3.5 py-2 text-xs font-semibold flex items-center gap-2">
                                    <i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i>
                                    <span>Add new Main Task</span>
                                </button>
                            @endif
                            <button type="button" onclick="switchPage('reports')" class="btn-glass px-3.5 py-2 text-xs font-medium flex items-center gap-2">
                                <i class="fa-solid fa-file-lines text-[11px]" aria-hidden="true"></i>
                                <span>Reports</span>
                            </button>
                        </div>
                    </div>

                    <!-- Main Task filters: narrow the cards of the picked product. Applied by renderMainTasksBoard(). -->
                    <div id="main-task-filter-bar" class="sticky-filter-dock axis-command-bar flex flex-wrap items-center gap-2">
                        <label class="axis-field-shell axis-command-search flex items-center">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <input type="text" id="mt-flt-search" oninput="setMainTaskFilter('search', this.value)" placeholder="Search by name, description or person…" aria-label="Search main tasks">
                            <button type="button" id="mt-flt-clear-search" onclick="setMainTaskFilter('search', ''); document.getElementById('mt-flt-search').value = ''" class="hidden axis-field-shell__clear" aria-label="Clear search">&times;</button>
                        </label>
                        <select id="mt-flt-status" onchange="setMainTaskFilter('status', this.value)" class="ent-input axis-select-control" aria-label="Status">
                            <option value="all">All statuses</option>
                            @foreach (\App\Enums\WorkStatus::cases() as $workStatus)
                                <option value="{{ $workStatus->value }}">{{ $workStatus->value }}</option>
                            @endforeach
                        </select>
                        <select id="mt-flt-priority" onchange="setMainTaskFilter('priority', this.value)" class="ent-input axis-select-control" aria-label="Priority">
                            <option value="all">All priorities</option>
                            @foreach (\App\Enums\TaskPriority::cases() as $taskPriority)
                                <option value="{{ $taskPriority->value }}">{{ $taskPriority->value }}</option>
                            @endforeach
                        </select>
                        <select id="mt-flt-assignee" onchange="setMainTaskFilter('assignee', this.value)" class="ent-input axis-select-control" aria-label="Team">
                            <option value="all">All team</option>
                        </select>
                        <select id="mt-flt-sort" onchange="setMainTaskFilter('sort', this.value)" class="ent-input axis-select-control" aria-label="Sort by">
                            <option value="newest">Newest first</option>
                            <option value="name">Name (A–Z)</option>
                            <option value="deadline">Deadline (soonest)</option>
                            <option value="progress-desc">Progress (highest)</option>
                            <option value="progress-asc">Progress (lowest)</option>
                            <option value="priority">Priority (high first)</option>
                        </select>
                        <div class="axis-command-actions flex items-center gap-1.5">
                            <button type="button" onclick="resetMainTaskFilters()" class="btn-glass text-xs font-semibold flex items-center gap-1.5 shrink-0" title="Reset all filters">
                                <i class="fa-solid fa-rotate-left text-[10px]" aria-hidden="true"></i>
                                <span>Reset</span>
                            </button>
                        </div>
                    </div>

                    <!-- Tasks of the picked product that sit outside every main task: a way to find and delete them. Filled by renderMainTasksBoard(). -->
                    <div id="mt-loose-note" class="axis-loose-note" hidden></div>

                    <!-- Project cards, filled by renderDashboardGroups(). Hidden for now: the page is a blank board. -->
                    <!-- Main tasks created so far, filled by renderMainTasksBoard() -->
                    <div id="main-tasks-board" class="grid grid-cols-1 items-stretch gap-4 sm:grid-cols-2 lg:grid-cols-3"></div>

                    <div id="dash-groups" hidden style="display:none" class="grid grid-cols-1 gap-4 md:grid-cols-3" role="group" aria-label="Projects"></div>

                </div>
