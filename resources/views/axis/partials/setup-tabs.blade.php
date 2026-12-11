{{--
    Set Up heading and section tabs, shared by the Set Up overview and Team management pages
    so switching between them keeps the title and tabs in the same place.

    @var string $setupTab 'overview' or 'team'
--}}
@php
    /** @var list<array{0: string, 1: string, 2: string}> $setupTabs [tab key, label, page id] */
    $setupTabs = [
        ['overview', 'Overview', 'setup'],
        ['team', 'Team management', 'team'],
    ];
@endphp
<div class="space-y-4 pt-1">
    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 min-h-[44px]">
        <div>
            <h1 class="text-xl font-bold text-white tracking-tight">Set Up</h1>
            <p class="text-xs text-slate-300/90 mt-1 max-w-3xl">Manage projects, products, and team access.</p>
        </div>
        @if ($setupTab === 'overview')
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if ($canManageProjects)
                    <button type="button" id="setup-create-project" onclick="openModal('drawer-project-create')" class="btn-primary-glass px-4 py-2 text-xs font-semibold flex items-center gap-2">
                        <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>
                        <span>New project</span>
                    </button>
                @endif
                @if ($canAddModules)
                    <button type="button" id="setup-create-product" onclick="openModal('modal-add-project')" class="btn-primary-glass px-4 py-2 text-xs font-semibold flex items-center gap-2">
                        <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>
                        <span>New product</span>
                    </button>
                @endif
            </div>
        @endif
    </div>

    <nav class="flex items-center gap-1 border-b border-white/[0.08] overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" aria-label="Set Up sections">
        @foreach ($setupTabs as [$tabKey, $tabLabel, $tabPage])
            <button type="button" id="setup-tab-{{ $setupTab }}-{{ $tabKey }}" onclick="switchPage('{{ $tabPage }}')"
                @if ($setupTab === $tabKey) aria-current="page" @endif
                @class([
                    '-mb-px inline-flex min-h-[44px] items-center rounded-t-lg border-b-2 px-4 text-sm font-semibold whitespace-nowrap transition-colors hover:bg-white/[0.04] focus-visible:outline focus-visible:outline-2 focus-visible:outline-sky-400',
                    'border-sky-400 text-white' => $setupTab === $tabKey,
                    'border-transparent text-slate-400 hover:text-slate-200 hover:border-white/20' => $setupTab !== $tabKey,
                ])>{{ $tabLabel }}</button>
        @endforeach
    </nav>
</div>
