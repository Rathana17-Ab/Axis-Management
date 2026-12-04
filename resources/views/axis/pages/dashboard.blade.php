                <!-- ===================================================================== -->
                <!-- PAGE 0: DASHBOARD (`dashboard`) — product overview, filled by renderDashboard() -->
                <!-- ===================================================================== -->
                <div id="page-dashboard" @class(['app-page', 'active-page' => $initialPage === 'dashboard', 'space-y-5'])>

                    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 pt-1">
                        <div>
                            <h1 class="text-xl font-bold text-white tracking-tight">Main Task</h1>
                            <p class="text-xs text-slate-300/90 mt-1 max-w-3xl">Product overview.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 max-w-full">
                            <div class="relative shrink-0" id="dash-product-picker">
                                <button type="button" id="dash-product-picker-btn" onclick="toggleDashboardProductPicker()" class="btn-glass px-3.5 py-2 text-xs font-medium flex items-center gap-2" aria-haspopup="true" aria-expanded="false" aria-controls="dash-product-picker-menu">
                                    <i class="fa-solid fa-cubes text-[11px]" aria-hidden="true"></i>
                                    <span id="dash-product-picker-label">All products</span>
                                    <i class="fa-solid fa-chevron-down text-[9px] opacity-70" aria-hidden="true"></i>
                                </button>
                                <div id="dash-product-picker-menu" class="hidden ent-card axis-account-menu absolute left-0 z-40 mt-2 w-64 max-w-[calc(100vw-24px)] p-1.5" role="group" aria-label="Choose which products to show">
                                    <label class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-semibold hover:bg-white/10">
                                        <input type="checkbox" id="dash-product-all" onchange="setDashboardAllProducts()">
                                        <span>All products</span>
                                    </label>
                                    <div class="my-1 border-t border-white/10" aria-hidden="true"></div>
                                    <div id="dash-product-picker-list" class="max-h-64 overflow-y-auto"></div>
                                </div>
                            </div>
                            <select id="dash-product-select" onchange="setDashboardSelectedProduct(this.value)" class="ent-input h-9 w-48 max-w-full px-3 text-xs" aria-label="Select a product">
                                <option value="all">All products</option>
                            </select>
                            <button type="button" onclick="switchPage('reports')" class="btn-glass px-3.5 py-2 text-xs font-medium flex items-center gap-2">
                                <i class="fa-solid fa-file-lines text-[11px]" aria-hidden="true"></i>
                                <span>Reports</span>
                            </button>
                        </div>
                    </div>

                    <!-- 1. Products, with every card visible and wrapped -->
                    <div class="space-y-2" data-dashboard-row="modules">
                        <div id="dash-modules-toolbar" class="ent-card flex w-full flex-wrap items-center gap-2 px-3 py-2.5" aria-labelledby="dash-modules-title">
                            <input type="search" id="dash-module-search" oninput="setDashboardModuleSearch(this.value)"
                                   placeholder="Search products…" aria-label="Search products"
                                   class="ent-input h-8 w-36 sm:w-52 grow px-2 text-[11px] rounded-lg">
                            <select id="dash-module-project-filter" onchange="setDashboardModuleProjectFilter(this.value)" class="ent-input h-8 px-2 text-[11px] rounded-lg max-w-[140px]" aria-label="Filter products by project">
                                <option value="all">All projects</option>
                                @foreach ($axisProjects as $axisProject)
                                    <option value="{{ $axisProject->id }}">{{ $axisProject->name }}</option>
                                @endforeach
                            </select>
                            <select id="dash-module-status-filter" onchange="setDashboardModuleStatusFilter(this.value)" class="ent-input h-8 px-2 text-[11px] rounded-lg max-w-[130px]" aria-label="Filter products by status">
                                <option value="all">All statuses</option>
                                @foreach (\App\Enums\WorkStatus::cases() as $workStatus)
                                    <option value="{{ $workStatus->value }}">{{ $workStatus->value }}</option>
                                @endforeach
                            </select>
                            <label class="flex items-center gap-2 text-[11px] text-slate-400 shrink-0">
                                Order by
                                <select id="dash-modules-order" onchange="setDashboardModuleOrder(this.value)" class="ent-input h-8 px-2 text-[11px] rounded-lg" aria-label="Order products by">
                                    <option value="order:asc" selected>Order number</option>
                                    <option value="deadline:asc">Deadline</option>
                                    <option value="name:asc">Name</option>
                                    <option value="progress:desc">Progress</option>
                                    <option value="issues:desc">Open issues</option>
                                </select>
                            </label>
                        </div>
                        <section class="ent-card overflow-hidden" aria-labelledby="dash-modules-title">
                            <div class="px-5 py-4 border-b border-sky-400/15 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-sky-500/15 border border-sky-400/30 flex items-center justify-center text-sky-300">
                                        <i class="fa-solid fa-cubes text-xs" aria-hidden="true"></i>
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <h2 id="dash-modules-title" class="text-sm font-bold text-white">Products</h2>
                                            <span id="dash-modules-count" class="px-2 py-0.5 rounded-full bg-emerald-500/15 border border-emerald-400/30 text-emerald-300 text-xs font-semibold">0 products</span>
                                        </div>
                                        <p class="text-xs text-slate-400">
                                            Choose one product from the dropdown or tick multiple products in "All products". Click a card to open its task list.
                                            <span id="dash-modules-sort-label" class="text-slate-500">· Sorted by: Order number</span>
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <div id="dash-modules-cards" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 p-5"></div>
                        </section>
                    </div>

                </div>
