<div id="page-setup" @class(['app-page', 'active-page' => $initialPage === 'setup', 'space-y-5'])>
    @include('axis.partials.setup-tabs', ['setupTab' => 'overview'])

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 items-start">
        <section class="ent-card overflow-hidden" aria-labelledby="setup-projects-heading">
            <div class="axis-panel-link px-5 py-4 border-b border-sky-400/15 flex items-center justify-between gap-3" onclick="switchPage('projects')">
                <div class="min-w-0">
                    <h2 id="setup-projects-heading" class="text-sm font-bold text-white">Projects <span id="setup-projects-count" class="ml-1.5 text-xs font-medium text-slate-400"></span></h2>
                    <p class="text-xs text-slate-400 mt-1">Projects that group products.</p>
                </div>
                <button type="button" onclick="event.stopPropagation(); switchPage('projects')" class="axis-panel-link__action shrink-0 text-xs font-semibold text-sky-300 hover:text-sky-200 inline-flex items-center gap-1.5">
                    View all projects <i class="fa-solid fa-arrow-right text-[10px] axis-link-arrow" aria-hidden="true"></i>
                </button>
            </div>
            <div class="overflow-x-auto overflow-y-hidden">
                <table class="w-full table-fixed ent-table text-left border-collapse">
                    <colgroup><col><col class="w-36"><col class="w-24"><col class="w-28"></colgroup>
                    <thead>
                        <tr>
                            <th class="py-3 px-4">Project</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-center">Products</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="setup-projects-tbody"></tbody>
                </table>
            </div>
        </section>

        <section class="ent-card overflow-hidden" aria-labelledby="setup-products-heading">
            <div class="axis-panel-link px-5 py-4 border-b border-sky-400/15 flex items-center justify-between gap-3" onclick="switchPage('modules')">
                <div class="min-w-0">
                    <h2 id="setup-products-heading" class="text-sm font-bold text-white">Products <span id="setup-products-count" class="ml-1.5 text-xs font-medium text-slate-400"></span></h2>
                    <p class="text-xs text-slate-400 mt-1">Products and their projects.</p>
                </div>
                <button type="button" onclick="event.stopPropagation(); switchPage('modules')" class="axis-panel-link__action shrink-0 text-xs font-semibold text-sky-300 hover:text-sky-200 inline-flex items-center gap-1.5">
                    View all products <i class="fa-solid fa-arrow-right text-[10px] axis-link-arrow" aria-hidden="true"></i>
                </button>
            </div>
            <div class="overflow-x-auto overflow-y-hidden">
                <table class="w-full table-fixed ent-table text-left border-collapse">
                    <colgroup><col><col class="w-32"><col class="w-36"><col class="w-28"></colgroup>
                    <thead>
                        <tr>
                            <th class="py-3 px-4">Product</th>
                            <th class="py-3 px-3">Project</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="setup-products-tbody"></tbody>
                </table>
            </div>
        </section>
    </div>
</div>
