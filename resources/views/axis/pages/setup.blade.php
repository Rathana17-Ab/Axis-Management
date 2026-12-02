<div id="page-setup" @class(['app-page', 'active-page' => $initialPage === 'setup', 'space-y-5'])>
    @include('axis.partials.setup-tabs', ['setupTab' => 'overview'])

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <section class="ent-card overflow-hidden" aria-labelledby="setup-projects-heading">
            <div class="px-5 py-4 border-b border-sky-400/15">
                <h2 id="setup-projects-heading" class="text-sm font-bold text-white">Projects</h2>
                <p class="text-xs text-slate-400 mt-1">Top-level projects that group products.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full ent-table text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="py-3 px-3">Project</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-right">Products</th>
                            <th class="py-3 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="setup-projects-tbody"></tbody>
                </table>
            </div>
        </section>

        <section class="ent-card overflow-hidden" aria-labelledby="setup-products-heading">
            <div class="px-5 py-4 border-b border-sky-400/15">
                <h2 id="setup-products-heading" class="text-sm font-bold text-white">Products</h2>
                <p class="text-xs text-slate-400 mt-1">Products and their parent projects.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full ent-table text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="py-3 px-3">Product</th>
                            <th class="py-3 px-3">Project</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="setup-products-tbody"></tbody>
                </table>
            </div>
        </section>
    </div>
</div>
