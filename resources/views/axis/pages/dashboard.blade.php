                <!-- ===================================================================== -->
                <!-- PAGE 0: DASHBOARD (`dashboard`) — product overview, filled by renderDashboard() -->
                <!-- ===================================================================== -->
                <div id="page-dashboard" @class(['app-page', 'active-page' => $initialPage === 'dashboard', 'space-y-5'])>

                    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pt-1">
                        <div>
                            <h1 class="text-xl font-bold text-white tracking-tight">Main Task</h1>
                            <p id="dash-subtitle" class="text-xs text-slate-300/90 mt-1 max-w-3xl">Main tasks group the work of a product. Each one has its own tasks, owner and deadline.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 max-w-full">
                            @if ($canManageProjects)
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

                    <!-- Project cards, filled by renderDashboardGroups(). Hidden for now: the page is a blank board. -->
                    <!-- Main tasks created so far, filled by renderMainTasksBoard() -->
                    <div id="main-tasks-board" class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 lg:grid-cols-3"></div>

                    <div id="dash-groups" hidden style="display:none" class="grid grid-cols-1 gap-4 md:grid-cols-3" role="group" aria-label="Projects"></div>

                </div>
