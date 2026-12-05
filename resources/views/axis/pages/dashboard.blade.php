                <!-- ===================================================================== -->
                <!-- PAGE 0: DASHBOARD (`dashboard`) — product overview, filled by renderDashboard() -->
                <!-- ===================================================================== -->
                <div id="page-dashboard" @class(['app-page', 'active-page' => $initialPage === 'dashboard', 'space-y-5'])>

                    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pt-1">
                        <div>
                            <h1 class="text-xl font-bold text-white tracking-tight">Main Task</h1>
                            <p id="dash-subtitle" class="text-xs text-slate-300/90 mt-1 max-w-3xl">Your main tasks. Open one to see its products on the Products page.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 max-w-full">
                            <button type="button" onclick="switchPage('reports')" class="btn-glass px-3.5 py-2 text-xs font-medium flex items-center gap-2">
                                <i class="fa-solid fa-file-lines text-[11px]" aria-hidden="true"></i>
                                <span>Reports</span>
                            </button>
                        </div>
                    </div>

                    <!-- Main task cards, filled by renderDashboardGroups() -->
                    <div id="dash-groups" class="grid grid-cols-1 gap-4 md:grid-cols-3" role="group" aria-label="Main Tasks"></div>

                </div>
