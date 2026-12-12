// =====================================================================
// EOT CoreSystem — Axis Project Management workspace (Axis Suite v4.5)
// State is hydrated from Laravel (`window.AxisBootstrap`, rendered by
// resources/views/axis/workspace.blade.php) and every mutation is
// applied optimistically, then persisted through `window.AxisAPI`.
// =====================================================================
const AXIS_BOOT = window.AxisBootstrap || {};

// 1. Hydrate from the Laravel controller instead of hardcoded arrays
const HANDLERS = AXIS_BOOT.handlers || [];
let projects = AXIS_BOOT.projects || [];
let ctoReports = AXIS_BOOT.ctoReports || [];
let teamMembers = AXIS_BOOT.teamMembers || [];
let departments = AXIS_BOOT.departments || [];
let positions = AXIS_BOOT.positions || [];
// CTO model: Project (e.g. EOT Axis) → Module (`projects` above) → Task, assigned to an employee by a leader.
let axisProjects = AXIS_BOOT.axisProjects || [];
let mainTasks = AXIS_BOOT.mainTasks || [];
/** Product picked in the header picker; the Main Task board shows only that product's main tasks. */
const HEADER_PRODUCT_KEY = 'axis.headerProductId';
/** The header product survives a refresh (per browser tab); a fresh visit falls back to the default product. */
let headerProductId = (() => { try { return parseInt(sessionStorage.getItem(HEADER_PRODUCT_KEY), 10) || null; } catch (_) { return null; } })();
function setHeaderProductId(id) {
    headerProductId = id || null;
    try { headerProductId ? sessionStorage.setItem(HEADER_PRODUCT_KEY, String(headerProductId)) : sessionStorage.removeItem(HEADER_PRODUCT_KEY); } catch (_) { /* storage unavailable: keep it for this page only */ }
}
/** Set while the task page is showing one main task's own tasks (null = the whole product). */
let activeMainTaskId = null;
/** True only on the list of a product's tasks that belong to no main task. A product's whole task list is never shown. */
let looseTaskView = false;

/** The tasks the task page works on: the main task's own, or all of the product's. */
function pageTasks(product) {
    const all = product.tasks || [];
    if (activeMainTaskId) return all.filter(t => t.mainTaskId === activeMainTaskId);
    return looseTaskView ? all.filter(t => !t.mainTaskId) : all;
}

/** Average completion of a task list (0 when empty), the same rule as a product's progress. */
function tasksCompletion(tasks) {
    return tasks.length ? +(tasks.reduce((sum, t) => sum + (parseFloat(t.progress) || 0), 0) / tasks.length).toFixed(2) : 0;
}

// Sales workspace access state, hydrated by AxisWorkspaceController.
let workspaceRoles = AXIS_BOOT.roles || [];
let workspaceTeams = AXIS_BOOT.teams || [];
let workQueues = AXIS_BOOT.workQueues || [];
let recordShares = AXIS_BOOT.recordShares || [];
let featureUpgrades = AXIS_BOOT.featureUpgrades || [];
const workspacePermissionKeys = AXIS_BOOT.permissions || [];
const workspaceIsSignedIn = AXIS_BOOT.isSignedIn === true;
const hasAssignedWorkspaceRole = (AXIS_BOOT.roleKeys || []).length > 0;
// Role-less members keep the legacy open console only while signed in; guests get no admin abilities.
const workspaceCan = permission => workspaceIsSignedIn && (!hasAssignedWorkspaceRole || workspacePermissionKeys.includes(permission));
const canViewQueues = () => workspaceCan('queues.view_all') || workspaceCan('queues.view_shared');
const canViewSharing = () => workspaceCan('records.view_all') || workspaceCan('records.view_shared');
const canViewP18 = () => workspaceCan('p18.view');
const canManageQueues = () => workspaceCan('work_queues.manage');
const canManageRecords = () => workspaceCan('records.manage_all');
const canReorderModules = AXIS_BOOT.canReorderModules !== false;
const canManageP18 = () => workspaceCan('p18.manage');
const canManageAdministration = () => workspaceCan('administration.access');
const canManageTeam = AXIS_BOOT.canManageTeam === true;
const canManageTasks = AXIS_BOOT.canManageTasks === true;
// Every member can add, change, remove and post their own rows of the Daily Plan; planners manage everyone's.
const canPlanOwn = AXIS_BOOT.canPlanOwn === true;

/** Whether the signed-in member may change a Daily Plan row that belongs to this person. */
function canEditPlanRowOf(userId) {
    return canManageTasks || (canPlanOwn && userId === AXIS_BOOT.currentUserId);
}
const canEditTaskList = AXIS_BOOT.canEditTaskList === true;
const canManageModules = AXIS_BOOT.canManageModules === true;
const canAddModules = AXIS_BOOT.canAddModules === true;
const canManageProjects = AXIS_BOOT.canManageProjects === true;
const canAddMainTasks = AXIS_BOOT.canAddMainTasks === true;
// Every member can add a task for themselves; only planners (canEditTaskList) can assign or re-plan.
const canAddOwnTask = AXIS_BOOT.canAddOwnTask === true;
const canCreateTask = canEditTaskList || canAddOwnTask;

/** Planners can work on every task; other members only on the tasks assigned to them. */
function canWorkOnTask(taskOrId) {
    if (canEditTaskList) return true;
    const task = typeof taskOrId === 'object' ? taskOrId : findTaskById(taskOrId);
    return Boolean(task) && task.employeeId === AXIS_BOOT.currentUserId;
}

// Only active employees can be given work; `keepIds` keeps a currently assigned (now inactive) person selectable.
const employees = (keepIds = []) => teamMembers
    .filter(m => m.status !== 'inactive' || keepIds.includes(m.id))
    .sort((a, b) => a.name.localeCompare(b.name));
const leaders = (keepIds = []) => employees(keepIds).filter(m => m.position === 'leader');
// Shared status for projects, modules and tasks (CTO sheet).
const WORK_STATUSES = ['Not yet started', 'Processing', 'Finished'];
const workStatusOptions = current => WORK_STATUSES
    .map(status => `<option value="${status}" ${current === status ? 'selected' : ''}>${status}</option>`).join('');
const employeeName = id => (teamMembers.find(m => m.id === Number(id)) || {}).name || '';

projects.forEach(p => (p.tasks || []).forEach(t => {
    if (!Array.isArray(t.issues)) t.issues = [];
    t._timerClientStart = t.running ? Date.now() : null;
}));

// Non-leaders may arrange modules in their own browser only; leaders save the shared order.
const localModuleOrderKey = `axis.moduleOrder.${AXIS_BOOT.currentUserId ?? 'guest'}`;

function applyLocalModuleOrder() {
    if (canManageModules || !canReorderModules) return;

    let savedOrder = null;
    try {
        savedOrder = JSON.parse(localStorage.getItem(localModuleOrderKey) || 'null');
    } catch (_) {
        return;
    }

    if (!Array.isArray(savedOrder)) return;

    const byId = new Map(projects.map(p => [p.id, p]));
    const ordered = savedOrder.map(id => byId.get(Number(id))).filter(Boolean);
    const isComplete = ordered.length === projects.length
        && new Set(ordered.map(p => p.id)).size === projects.length;
    if (!isComplete) return;

    projects = ordered;
    projects.forEach((p, index) => { p.sortOrder = index + 1; });
}

applyLocalModuleOrder();

// =====================================================================
// HELPER: ESCAPE USER-SUPPLIED TEXT BEFORE INTERPOLATING INTO innerHTML
// =====================================================================
function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/** Encode a value as a JS string literal safe inside an inline on*="" attribute. */
function jsArg(value) {
    return escapeHtml(JSON.stringify(String(value ?? '')));
}

/** Presence is a quiet caption beneath the employee name. */
function presenceMarkup(member) {
    const state = ['online', 'away', 'offline'].includes(member?.presence?.state) ? member.presence.state : 'offline';
    const label = member?.presence?.label || (state === 'away' ? 'Last seen recently' : state);
    const lastSeen = member?.presence?.lastSeenAt;
    const title = lastSeen ? ` title="Last seen ${escapeHtml(lastSeen)}"` : '';
    return `<span class="axis-presence axis-presence--${state}" data-presence-user="${member.id}"${title}><span class="axis-presence__dot" aria-hidden="true"></span><span>${escapeHtml(label)}</span></span>`;
}

/** Refresh only the presence captions, leaving the rendered table untouched. */
async function refreshPresence() {
    try {
        const body = await AxisAPI.request(AxisAPI.url('presence.index'), 'GET');
        const presenceById = body?.presence || {};
        teamMembers.forEach(member => {
            if (presenceById[member.id]) member.presence = presenceById[member.id];
        });
        document.querySelectorAll('[data-presence-user]').forEach(element => {
            const presence = presenceById[element.dataset.presenceUser];
            const state = presence?.state;
            if (!['online', 'away', 'offline'].includes(state)) return;
            element.className = `axis-presence axis-presence--${state}`;
            element.lastElementChild.textContent = presence?.label || (state === 'away' ? 'Last seen recently' : state);
            if (presence.lastSeenAt) {
                element.title = `Last seen ${presence.lastSeenAt}`;
            }
        });
    } catch (_) {
        // Keep the last known state when the presence endpoint is unavailable.
    }
}

// =====================================================================
// 2. UNIVERSAL CSRF FETCH WRAPPER (`window.AxisAPI`)
// =====================================================================
/**
 * Press-and-hold row selection for list tables. Hold a row (mouse or touch) to start selecting;
 * then tap rows to tick them. A bar above the table offers Select all, Cancel and the delete action.
 * Rows opt in with data-select-id; the checks are drawn by CSS, so no table markup has to change.
 *
 * @param {{tbodyId: string, noun: string, nounPlural?: string, actionLabel?: string, breadcrumb: string,
 *   confirm: (ids: string[]) => {title: string, message: string, confirmLabel: string},
 *   deleteMany: (ids: string[]) => Promise<string[]>}} cfg deleteMany resolves with the ids it really removed.
 */
window.AxisRowSelect = (() => {
    const LONG_PRESS_MS = 500;

    function attach(cfg) {
        const tbody = document.getElementById(cfg.tbodyId);
        const table = tbody?.closest('table') || tbody;
        if (!tbody || !table || tbody.dataset.rowSelect) return;
        tbody.dataset.rowSelect = '1';

        const selected = new Set();
        let mode = false;
        let fired = false;
        let timer = null;
        let startX = 0;
        let startY = 0;
        const plural = cfg.nounPlural || `${cfg.noun}s`;

        const bar = document.createElement('div');
        bar.className = 'axis-selection-bar hidden flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-400/20 bg-sky-500/10 px-4 py-2.5';
        bar.setAttribute('role', 'status');
        bar.innerHTML = `
            <span data-rs="count" class="text-xs font-semibold text-white"></span>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-rs="all" class="btn-glass h-8 px-3 text-xs font-semibold">Select all</button>
                <button type="button" data-rs="cancel" class="btn-glass h-8 px-3 text-xs font-semibold">Cancel</button>
                <button type="button" data-rs="delete" class="btn-glass h-8 px-3 text-xs font-semibold text-rose-300 inline-flex items-center gap-1.5 disabled:opacity-50">
                    <i class="fa-solid fa-trash-can text-[10px]" aria-hidden="true"></i><span>${escapeHtml(cfg.actionLabel || 'Delete selected')}</span>
                </button>
            </div>`;
        const wrapper = table.closest('.overflow-x-auto') || table;
        wrapper.parentElement.insertBefore(bar, wrapper);

        const rows = () => [...tbody.querySelectorAll('[data-select-id]')];
        const allIds = () => rows().map(row => row.dataset.selectId);

        function refresh() {
            const ids = allIds();
            [...selected].forEach(id => { if (!ids.includes(id)) selected.delete(id); });
            if (mode && !ids.length) mode = false;
            rows().forEach(row => row.toggleAttribute('data-selected', selected.has(row.dataset.selectId)));
            table.classList.toggle('axis-selecting', mode);
            bar.classList.toggle('hidden', !mode);
            bar.classList.toggle('flex', mode);
            bar.querySelector('[data-rs="count"]').textContent = `${selected.size} selected`;
            bar.querySelector('[data-rs="delete"]').disabled = selected.size === 0;
            const everyTicked = ids.length > 0 && ids.every(id => selected.has(id));
            bar.querySelector('[data-rs="all"]').textContent = everyTicked ? 'Deselect all' : 'Select all';
        }

        function exit() {
            mode = false;
            selected.clear();
            refresh();
        }

        async function removeSelected() {
            const ids = [...selected];
            if (!ids.length) return;
            const confirmed = await AxisDrawer.confirm({ breadcrumb: cfg.breadcrumb, ...cfg.confirm(ids) });
            if (!confirmed) return;
            let done = [];
            try {
                done = (await cfg.deleteMany(ids)).map(String);
            } catch (err) {
                AxisAPI.fail(err);
            }
            done.forEach(id => selected.delete(id));
            if (!selected.size) mode = false;
            refresh();
            const failed = ids.length - done.length;
            const name = done.length === 1 ? cfg.noun : plural;
            showToast(failed ? `Removed ${done.length} ${name}; ${failed} could not be removed` : `${done.length} ${name} removed`);
        }

        bar.querySelector('[data-rs="all"]').addEventListener('click', () => {
            const ids = allIds();
            const everyTicked = ids.length > 0 && ids.every(id => selected.has(id));
            ids.forEach(id => (everyTicked ? selected.delete(id) : selected.add(id)));
            refresh();
        });
        bar.querySelector('[data-rs="cancel"]').addEventListener('click', exit);
        bar.querySelector('[data-rs="delete"]').addEventListener('click', removeSelected);
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && mode) exit(); });

        const cancelTimer = () => { clearTimeout(timer); timer = null; };
        tbody.addEventListener('pointerdown', e => {
            fired = false;
            if (e.button !== undefined && e.button !== 0) return;
            if (e.target.closest('button, a, input, select, textarea, label')) return;
            const row = e.target.closest('[data-select-id]');
            if (!row) return;
            startX = e.clientX;
            startY = e.clientY;
            cancelTimer();
            timer = setTimeout(() => {
                timer = null;
                fired = true;
                window.getSelection?.()?.removeAllRanges();
                mode = true;
                selected.add(row.dataset.selectId);
                refresh();
            }, LONG_PRESS_MS);
        });
        tbody.addEventListener('pointermove', e => {
            if (timer && Math.hypot(e.clientX - startX, e.clientY - startY) > 8) cancelTimer();
        });
        ['pointerup', 'pointercancel', 'pointerleave', 'dragstart'].forEach(type => tbody.addEventListener(type, cancelTimer));
        tbody.addEventListener('contextmenu', e => { if (fired || mode) e.preventDefault(); });

        // While selecting, a click anywhere on a row ticks it instead of opening it or using its controls.
        tbody.addEventListener('mousedown', e => { if (mode && e.target.closest('select, input, textarea')) e.preventDefault(); }, true);
        tbody.addEventListener('click', e => {
            if (!mode) return;
            e.preventDefault();
            e.stopPropagation();
            if (fired) { fired = false; return; }
            const row = e.target.closest('[data-select-id]');
            if (!row) return;
            const id = row.dataset.selectId;
            if (selected.has(id)) selected.delete(id); else selected.add(id);
            refresh();
        }, true);

        new MutationObserver(refresh).observe(tbody, { childList: true });
    }

    return { attach };
})();

window.AxisAPI = {
    routes: AXIS_BOOT.routes || {},
    debounceTimers: {},

    /** Build an endpoint URL from a named route template, e.g. url('tasks.update', 102). */
    url(name, id) {
        const tpl = this.routes[name];
        if (!tpl) throw new Error(`Unknown Axis route: ${name}`);
        if (Array.isArray(id)) return id.reduce((url, part) => url.replace('__ID__', encodeURIComponent(part)), tpl);
        return id === undefined ? tpl : tpl.replace('__ID__', encodeURIComponent(id));
    },

    pending: 0,
    lastFailedAt: null,

    /** Broadcast save activity so the UI (context bar "Up to date" pill) reflects real sync state. */
    notifySync() {
        document.dispatchEvent(new CustomEvent('axis:sync', { detail: { pending: this.pending, failed: this.lastFailedAt !== null } }));
    },

    async request(url, method = 'POST', payload = {}) {
        const isWrite = method !== 'GET';
        if (isWrite) { this.pending++; this.notifySync(); }
        try {
            const body = await this.send(url, method, payload);
            if (isWrite) this.lastFailedAt = null;
            return body;
        } catch (err) {
            if (isWrite && err.status !== 422) this.lastFailedAt = Date.now();
            throw err;
        } finally {
            if (isWrite) { this.pending--; this.notifySync(); }
        }
    },

    async send(url, method, payload) {
        const isFormData = payload instanceof FormData;
        const headers = {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        };
        if (!isFormData) headers['Content-Type'] = 'application/json';

        // A request that never answers must not leave a save spinning (or the next save waiting) forever.
        // Uploads get longer than ordinary requests.
        const timeoutMs = isFormData ? 120000 : 30000;
        let res;
        try {
            res = await fetch(url, {
                method,
                credentials: 'same-origin',
                headers,
                body: method === 'GET' ? undefined : isFormData ? payload : JSON.stringify(payload),
                signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout ? AbortSignal.timeout(timeoutMs) : undefined
            });
        } catch (error) {
            if (error && error.name === 'TimeoutError') {
                const timeoutError = new Error('The server took too long to answer. Check your connection and try again.');
                timeoutError.status = 0;
                throw timeoutError;
            }
            throw error;
        }
        if (res.status === 204) return null;
        const body = await res.json().catch(() => null);
        if (!res.ok) {
            const firstError = body && body.errors ? Object.values(body.errors)[0]?.[0] : null;
            const err = new Error(firstError || (body && body.message) || `HTTP ${res.status}`);
            err.status = res.status;
            err.body = body;
            throw err;
        }
        return body;
    },

    /**
     * Resolve the server id of an entity. Entities created optimistically carry a
     * `_pending` promise until the server responds with their real id.
     */
    async idOf(entity) {
        if (entity && entity._pending) await entity._pending;
        if (entity && entity._failed) throw new Error('This item was never saved to the server');
        return entity.id;
    },

    /** Persist after the user pauses typing/scrubbing (per entity + field key). */
    debounce(key, fn, wait = 450) {
        clearTimeout(this.debounceTimers[key]);
        this.debounceTimers[key] = setTimeout(fn, wait);
    },

    /** Uniform failure feedback; `rollback` restores the optimistic change. */
    fail(err, rollback) {
        console.error('[AxisAPI]', err);
        if (typeof rollback === 'function') rollback();
        showToast(`Couldn't save: ${err.message || 'network error'}`, 'error');
    }
};

/**
 * Fields the server derives from an update (status side-effects & the server-accurate chronometer).
 * User-editable fields are NOT merged back, so an in-flight debounced edit of another field
 * (e.g. typing a task name while a timer toggle response arrives) is never clobbered.
 */
const SERVER_DERIVED_TASK_FIELDS = ['status', 'progress', 'running', 'actSeconds'];

/** Seconds to display for a task: banked time plus the current wall-clock run segment. */
function taskLiveSeconds(t) {
    if (!t) return 0;
    const banked = parseInt(t.actSeconds, 10) || 0;
    if (!t.running || !t._timerClientStart) return banked;
    return banked + Math.max(0, Math.floor((Date.now() - t._timerClientStart) / 1000));
}

/** Rebase the client stopwatch onto an authoritative server payload (or a local snapshot). */
function setTaskTimerState(t, actSeconds, running) {
    t.actSeconds = Math.max(0, parseInt(actSeconds, 10) || 0);
    t.running = Boolean(running);
    t._timerClientStart = t.running ? Date.now() : null;
    return t;
}

/** Merge the authoritative server copy into a local task (`full` for newly created tasks). */
function mergeServerTask(t, serverTask, full = false) {
    if (!t || !serverTask) return t;
    if (full) {
        const keepIssues = t.issues;
        Object.assign(t, serverTask);
        if (!Array.isArray(serverTask.issues)) t.issues = keepIssues || [];
        setTaskTimerState(t, serverTask.actSeconds ?? t.actSeconds, serverTask.running ?? t.running);
        return t;
    }
    SERVER_DERIVED_TASK_FIELDS.forEach(field => {
        if (field in serverTask) t[field] = serverTask[field];
    });
    if ('running' in serverTask || 'actSeconds' in serverTask) {
        setTaskTimerState(t, serverTask.actSeconds ?? t.actSeconds, serverTask.running ?? t.running);
    }
    return t;
}

function findTaskById(taskId) {
    return findTaskWithModule(taskId).t;
}

/**
 * Find a task and the product (module) it belongs to, wherever it is viewed from.
 *
 * @returns {{p: object|null, t: object|null}}
 */
/** An email for display: the first two letters, a fixed run of dots, then the domain. The real value is only used in edit fields. */
function maskEmail(email) {
    const text = String(email || '');
    const at = text.indexOf('@');
    if (!text) return '';
    const local = at === -1 ? text : text.slice(0, at);
    return `${local.slice(0, 2)}•••••${at === -1 ? '' : text.slice(at)}`;
}

/** Whether a team member is the signed-in user (people can see their own full email). */
function isOwnAccount(member) {
    return Boolean(member) && member.id === AXIS_BOOT.currentUserId;
}

/** Email for a list: masked for everyone else, masked with a click-to-show button for the signed-in user's own. */
function emailDisplayHtml(member) {
    if (!member?.email) return '';
    const masked = escapeHtml(maskEmail(member.email));
    if (!isOwnAccount(member)) return masked;
    return `<button type="button" class="axis-email-reveal" data-masked="${masked}" data-full="${escapeHtml(member.email)}"
            aria-pressed="false" title="Click to show your full email" onclick="toggleOwnEmail(this)">${masked}</button>`;
}

/** Show or hide the full email on the button the signed-in user clicked. */
/** Profile: swap a field between its text and its inline edit form (job title, description). */
window.toggleProfileField = function(key) {
    const field = document.querySelector(`[data-profile-field="${key}"]`);
    if (!field) return;
    const form = field.querySelector('[data-profile-form]');
    const opening = form.hidden;
    form.hidden = !opening;
    field.querySelectorAll('[data-profile-view]').forEach(el => { el.hidden = opening; });
    if (opening) form.querySelector('input, textarea')?.focus();
};

window.toggleOwnEmail = function(button) {
    const shown = button.getAttribute('aria-pressed') === 'true';
    button.textContent = shown ? button.dataset.masked : button.dataset.full;
    button.setAttribute('aria-pressed', shown ? 'false' : 'true');
    button.title = shown ? 'Click to show your full email' : 'Click to hide your full email';
};

function findTaskWithModule(taskId) {
    for (const p of projects) {
        const t = (p.tasks || []).find(x => x.id === taskId);
        if (t) return { p, t };
    }
    return { p: null, t: null };
}

/** Task progress is stored with two decimals; keep typed values consistent with that. */
function normalizeProgress(raw) {
    if (raw === '' || raw === null || raw === undefined) return null;
    const value = Number(raw);
    if (!Number.isFinite(value)) return null;
    return Math.min(100, Math.max(0, Math.round(value * 100) / 100));
}

/** Show a stored progress percentage without rounding it to a whole number. */
function formatProgressValue(raw) {
    const value = normalizeProgress(raw);
    return value === null ? '0' : String(value);
}

let activeProjectId = AXIS_BOOT.activeProjectId || (projects[0] ? projects[0].id : null);
let currentUser = teamMembers.find(m => m.id === AXIS_BOOT.currentUserId) || teamMembers[0] || { name: 'Guest', position: 'Developer', email: '', active: true };
let tickerId = null;
let taskIssueFilter = 'all'; // 'all' | 'running' | 'open' | 'resolved'
let taskDetailViewMode = 'table'; // 'table' | 'cards'
let activeDrawerTaskId = (() => {
    const p = projects.find(x => x.id === activeProjectId);
    const withIssues = p ? p.tasks.find(t => t.issues.length > 0) : null;
    return withIssues ? withIssues.id : (p && p.tasks[0] ? p.tasks[0].id : null);
})();
let drawerFilterMode = 'all';

// =====================================================================
// HELPER: FORMAT SECONDS TO HH:MM:SS
// =====================================================================
/** Whole seconds from "1:30:00", "1:30", "1h 30m", "45m" or a plain number of hours; null when it is not a time. */
function parseTimeInput(raw) {
    const text = String(raw ?? '').trim();
    if (text === '') return 0;
    if (/^\d+(\.\d+)?$/.test(text)) return Math.round(parseFloat(text) * 3600);
    const clock = text.match(/^(\d+):(\d{1,2})(?::(\d{1,2}))?$/);
    if (clock) {
        if (Number(clock[2]) > 59 || Number(clock[3] || 0) > 59) return null;
        return Number(clock[1]) * 3600 + Number(clock[2]) * 60 + Number(clock[3] || 0);
    }
    const words = text.match(/^(?:(\d+(?:\.\d+)?)\s*(?:hours?|hrs?|h))?\s*(?:(\d+)\s*(?:minutes?|mins?|m))?$/i);
    if (words && (words[1] || words[2])) return Math.round(Number(words[1] || 0) * 3600 + Number(words[2] || 0) * 60);
    return null;
}

function formatHMS(totalSeconds) {
    const sec = Math.max(0, parseInt(totalSeconds, 10) || 0);
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    return [h, m, s].map(v => String(v).padStart(2, '0')).join(':');
}

/**
 * A task of a video main task keeps its progress for that main task only: it is left out of the progress of
 * its product and of the project. A main task is a video one when its name says video.
 */
function countsTowardProductProgress(task) {
    const mainTask = task.mainTaskId ? mainTasks.find(mt => mt.id === task.mainTaskId) : null;
    return !(mainTask && /video/i.test(mainTask.name || ''));
}

function computeProjectCompletion(proj) {
    const tasks = (proj.tasks || []).filter(countsTowardProductProgress);
    if (tasks.length === 0) return 0;
    const total = tasks.reduce((acc, t) => acc + (parseFloat(t.progress) || 0), 0);
    return +(total / tasks.length).toFixed(2);
}

// =====================================================================
// BULLETPROOF GLOBAL PAGE ROUTER (`window.switchPage`)
// =====================================================================
let activePageId = 'projects';

window.updateDynamicHeader = function(pageId) {
    const previousPageId = lastShownPageId;
    activePageId = pageId || activePageId || 'projects';
    lastShownPageId = activePageId;
    // Fallback keeps the header working when no module exists yet (fresh, empty workspace)
    const activeProj = projects.find(p => p.id === activeProjectId) || projects[0] || { id: '', code: '', name: 'Tasks', tasks: [] };

    const headerConfig = {
        'dashboard': {
            section: 'Overview',
            route: 'admin/dashboard',
            title: 'Main Task',
            badge: 'Axis v4.5',
            searchPlaceholder: 'Search main tasks…',
            createLabel: 'New main task',
            createModal: 'drawer-main-task-create'
        },
        'setup': {
            section: 'Workspace',
            route: 'admin/setup',
            title: 'Set Up',
            badge: `${axisProjects.length} projects · ${projects.length} products`,
            searchPlaceholder: 'Search projects, products, or tasks…'
        },
        'daily-plan': {
            section: 'Planning',
            route: 'admin/daily-plan',
            title: 'Daily Plan',
            badge: 'Tasks by date',
            searchPlaceholder: 'Search planned tasks…'
        },
        'meeting-notes': {
            section: 'Planning',
            route: 'admin/meeting-notes',
            title: 'Meeting Notes',
            badge: `${meetingNotes.length} note${meetingNotes.length === 1 ? '' : 's'}`,
            searchPlaceholder: 'Search meeting notes…'
        },
        'team-plan': {
            section: 'Planning',
            route: 'admin/team-plan',
            title: 'Team Plan',
            badge: 'Saved plans by date',
            searchPlaceholder: 'Search saved plans…'
        },
        'profile': {
            section: 'Account',
            route: 'admin/profile',
            title: 'Profile',
            badge: currentUser.positionName || currentUser.title || 'Member',
            searchPlaceholder: 'Search your workspace…'
        },
        'projects': {
            section: 'Project Management',
            route: 'admin/project',
            title: 'Projects',
            badge: `${axisProjects.length} project${axisProjects.length === 1 ? '' : 's'}`,
            searchPlaceholder: 'Search projects…',
            createLabel: 'New project',
            createModal: 'drawer-project-create'
        },
        'modules': {
            section: moduleProjectFilterName() || 'Project Management',
            route: 'admin/modules',
            title: 'Products',
            badge: `${projects.length} product${projects.length === 1 ? '' : 's'}`,
            searchPlaceholder: 'Search products…',
            createLabel: 'New product',
            createModal: 'modal-add-project'
        },
        'module-details': {
            section: activeProj.projectName || 'Project Management',
            route: `admin/module-details/${activeProj.id}`,
            title: 'Product details',
            badge: activeProj.code || 'Product',
            searchPlaceholder: 'Search products…'
        },
        'task-detail': {
            section: activeProj.projectName || 'Project Management',
            route: `admin/project-task-list/${activeProj.id}?code=${activeProj.code}`,
            title: `${activeProj.name} · Tasks`,
            badge: `${activeProj.code} · ${(activeProj.tasks || []).length} tasks`,
            searchPlaceholder: `Search ${activeProj.name} tasks…`,
            createLabel: 'New task',
            createModal: 'modal-create-task'
        },
        'reports': {
            section: 'Reports',
            route: 'admin/cto-reports',
            title: 'Reports',
            badge: `${ctoReports.length} reports`,
            searchPlaceholder: 'Search reports…',
            createLabel: 'New report',
            createModal: 'modal-report'
        },
        'team': {
            section: 'Admin',
            route: 'admin/user-management',
            title: 'Team',
            badge: `${teamMembers.length} people`,
            searchPlaceholder: 'Search people…',
            createLabel: 'Add person',
            createModal: 'modal-team-member'
        },
        'roles': {
            section: 'Administration',
            route: 'admin/roles-teams',
            title: 'Administration',
            badge: `${workspaceRoles.length} roles`,
            searchPlaceholder: 'Search roles or teams…'
        },
        'work-queues': {
            section: 'Sales operations',
            route: 'admin/work-queues',
            title: 'Work queues',
            badge: `${workQueues.length} queues`,
            searchPlaceholder: 'Search queues…'
        },
        'sharing': {
            section: 'Sales operations',
            route: 'admin/record-sharing',
            title: 'Record sharing',
            badge: `${recordShares.length} shares`,
            searchPlaceholder: 'Search shared records…'
        },
        'p18': {
            section: 'Sales operations',
            route: 'admin/p18',
            title: 'Access & upgrades',
            badge: `${featureUpgrades.length} features`,
            searchPlaceholder: 'Search features…'
        }
    };

    const cfg = headerConfig[activePageId] || headerConfig['projects'];

    const secEl = document.getElementById('header-section-label');
    const titleEl = document.getElementById('header-page-title');
    const badgeEl = document.getElementById('header-page-badge');
    const createLbl = document.getElementById('header-create-label');
    const hdrModSelect = document.getElementById('header-module-select');

    if (secEl) secEl.textContent = cfg.section;
    if (titleEl) titleEl.textContent = cfg.title;
    if (badgeEl) badgeEl.textContent = cfg.badge;
    if (createLbl) createLbl.textContent = cfg.createLabel;
    const createBtn = document.getElementById('header-create-btn');
    if (createBtn) {
        createBtn.title = cfg.createLabel;
        createBtn.setAttribute('aria-label', cfg.createLabel);
        const creatablePages = ['reports'];
        if (canManageProjects) creatablePages.push('projects');
        if (canAddModules) creatablePages.push('modules');
        if (canAddMainTasks) creatablePages.push('dashboard');
        if (canCreateTask) creatablePages.push('task-detail');
        if (activePageId === 'team' && canManageTeam) creatablePages.push('team');
        createBtn.classList.toggle('hidden', !creatablePages.includes(activePageId));
    }

    if (hdrModSelect) {
        populateModuleDropdowns();
        if (activePageId === 'task-detail') hdrModSelect.value = String(activeProj.id);
    }
    if (activePageId === 'daily-plan' || activePageId === 'team-plan') {
        renderDailyPlan();
        animateDailyPlanSwitch(previousPageId);
    }
};


// =====================================================================
// GLOBAL SEARCH / COMMAND PALETTE (`AxisSearch`) — ⌘K / Ctrl+K
// Searches pages, projects, tasks, issue notes,
// models, reports and people, plus quick actions. All data comes
// from the live client state, so it always reflects unsaved-to-reload edits.
// Recent choices are validated against that state; stale links from an older
// workspace/project are discarded instead of pointing at current records.
// =====================================================================
const IS_MAC = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);

const AxisSearch = (() => {
    const RECENT_KEY = 'axis.search.recent.v3';
    const LEGACY_RECENT_KEYS = ['axis.search.recent.v2'];
    const PER_GROUP = 6;
    const TYPE_STYLE = {
        page: { icon: 'fa-compass', cls: 'bg-slate-500/15 text-slate-200 border-white/10', label: 'Page' },
        action: { icon: 'fa-bolt', cls: 'bg-sky-500/15 text-sky-300 border-sky-400/25', label: 'Action' },
        project: { icon: 'fa-layer-group', cls: 'bg-cyan-500/15 text-cyan-300 border-cyan-400/25', label: 'Project' },
        module: { icon: 'fa-briefcase', cls: 'bg-sky-500/15 text-sky-300 border-sky-400/25', label: 'Product' },
        task: { icon: 'fa-list-check', cls: 'bg-sky-500/15 text-sky-300 border-sky-400/25', label: 'Task' },
        issue: { icon: 'fa-bug', cls: 'bg-amber-500/15 text-amber-300 border-amber-400/25', label: 'Note' },
        report: { icon: 'fa-file-lines', cls: 'bg-teal-500/15 text-teal-300 border-teal-400/25', label: 'Report' },
        person: { icon: 'fa-user', cls: 'bg-rose-500/15 text-rose-300 border-rose-400/25', label: 'Person' },
    };
    const GROUP_TITLES = {
        recent: 'Recent', action: 'Quick actions', page: 'Go to', project: 'Projects', module: 'Products', task: 'Tasks', issue: 'Issue notes',
        report: 'Reports', person: 'People',
    };
    const GROUP_ORDER = ['recent', 'action', 'project', 'module', 'task', 'issue', 'person', 'report', 'page'];

    let results = [];
    let activeIndex = 0;
    let returnFocus = null;

    try { LEGACY_RECENT_KEYS.forEach(key => localStorage.removeItem(key)); } catch (_) { /* storage unavailable */ }

    const el = id => document.getElementById(id);
    const normalize = v => String(v ?? '').toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '');

    /** Build the searchable index from current state. Each entry: { type, key, title, subtitle, haystack, run }. */
    function buildIndex() {
        const items = [];
        const pages = [
            ['dashboard', 'Main Task', 'Your main tasks'],
            ['projects', 'Projects', 'Every project and its products'],
            ['modules', 'Products', 'All products and their progress'],
            ['reports', 'Reports', 'Daily & weekly reports'],
            ['team', 'Team', 'People and sign-in access'],
        ];
        pages.forEach(([id, title, subtitle]) => items.push({
            type: 'page', key: id, title, subtitle, haystack: `${title} ${subtitle}`,
            run: () => switchPage(id),
        }));

        const activeProj = projects.find(p => p.id === activeProjectId);
        const quickActions = [];
        if (canManageProjects) {
            quickActions.push(['new-project', 'New project', 'Create a project that groups products', () => openModal('drawer-project-create')]);
        }
        if (canAddMainTasks) {
            quickActions.push(['new-main-task', 'New main task', 'Create a main task under a product', () => openMainTaskCreateFor(boardProductId())]);
        }
        if (canAddModules) {
            quickActions.push(['new-module', 'New product', 'Add a product to a project', () => openModal('modal-add-project')]);
        }
        if (canCreateTask) {
            quickActions.push(['new-task', 'New task', activeProj ? `Add a task to ${activeProj.name}` : 'Add a task to the current project', () => {
                if (activeProj) openProjectTaskList(activeProj.id);
                openModal('modal-create-task');
            }]);
        }
        if (canManageTeam) {
            quickActions.push(['add-person', 'Add a person', 'Invite someone to the team', () => openModal('modal-team-member')]);
        }
        quickActions.push(['new-daily-report', 'New daily report', 'Share today\'s progress', () => openCreateReportDrawer('Daily')]);
        quickActions.push(['new-weekly-report', 'New weekly report', 'Share this week\'s progress', () => openCreateReportDrawer('Weekly')]);
        quickActions.forEach(([key, title, subtitle, run]) => items.push({ type: 'action', key, title, subtitle, haystack: `${title} ${subtitle}`, run }));

        axisProjects.forEach(ap => items.push({
            type: 'project', key: ap.id, title: ap.name,
            subtitle: [`${modulesOfProject(ap.id).length} product${modulesOfProject(ap.id).length === 1 ? '' : 's'}`, ap.status, ap.description].filter(Boolean).join(' · '),
            meta: `${Math.round(axisProjectProgress(ap.id))}%`,
            haystack: [ap.name, ap.description, ap.status].join(' '),
            run: () => openModulesOfProject(ap.id),
        }));

        projects.forEach(p => {
            items.push({
                type: 'module', key: p.id, title: p.name,
                subtitle: `${p.code} · ${[p.customer, (p.customerSub || '').replace(/^\((.*)\)$/, '$1')].filter(Boolean).join(', ')} · Lead: ${p.manager}`,
                meta: `${Math.round(computeProjectCompletion(p))}%`,
                haystack: [p.name, p.code, p.customer, p.customerSub, p.manager, p.product, ...(p.team || [])].join(' '),
                team: (p.team || []).filter(m => m !== p.manager),
                run: () => jumpToProduct(p.id),
            });
            (p.tasks || []).forEach(t => {
                items.push({
                    type: 'task', key: t.id, title: t.name,
                    subtitle: `${p.name} · ${t.handler} · ${t.status}`,
                    meta: `${formatProgressValue(t.progress)}%`,
                    haystack: [t.name, t.description, t.handler, p.name, p.code, `task-${t.id}`].join(' '),
                    run: () => focusTaskRow(p.id, t.id),
                });
                (t.issues || []).forEach(i => items.push({
                    type: 'issue', key: i.id, title: i.encountered,
                    subtitle: `${t.name} · ${p.name} · ${i.status}`,
                    haystack: [i.encountered, i.resolution, i.type, i.author, t.name, p.name].join(' '),
                    run: () => { openTaskContext(p.id, t.id); openDevIssueDrawer(t.id); },
                }));
            });
        });

        ctoReports.forEach(r => items.push({
            type: 'report', key: r.id, title: r.summary, subtitle: `${r.type} · ${r.handler} · ${r.module} · ${r.date}`,
            haystack: [r.summary, r.handler, r.module, r.blocker, r.type].join(' '), run: () => switchPage('reports'),
        }));

        const people = new Map();
        teamMembers.forEach(m => people.set(m.name, [m.title, m.position === 'leader' ? 'Leader' : null, m.department, m.email ? (isOwnAccount(m) ? m.email : maskEmail(m.email)) : null].filter(Boolean).join(' · ')));
        HANDLERS.forEach(h => { if (!people.has(h)) people.set(h, 'Engineer'); });
        people.forEach((subtitle, name) => {
            const count = projects.filter(p => p.manager === name || (p.team || []).includes(name)).length;
            items.push({
                type: 'person', key: name, title: name, subtitle,
                meta: count ? `${count} project${count === 1 ? '' : 's'}` : '',
                haystack: `${name} ${subtitle}`,
                run: () => {
                    switchPage('modules');
                    const search = el('flt-search');
                    if (search) { search.value = name; renderProjectsTable(true); }
                },
            });
        });

        return items;
    }

    /** Every word must match; earlier / title / word-start matches rank higher. */
    function score(item, words, phrase) {
        const title = normalize(item.title);
        const hay = normalize(`${item.title} ${item.haystack}`);
        if (!words.every(w => hay.includes(w))) return 0;
        let s = 1;
        if (title === phrase) s += 100;
        else if (title.startsWith(phrase)) s += 60;
        else if (title.includes(phrase)) s += 30;
        words.forEach(w => {
            if (title.includes(w)) s += 10;
            if (new RegExp(`(^|\\s|[^a-z0-9])${w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`).test(title)) s += 6;
        });
        return s;
    }

    function highlight(text, words) {
        let html = escapeHtml(text);
        words.filter(Boolean).sort((a, b) => b.length - a.length).forEach(w => {
            const safe = escapeHtml(w).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            html = html.replace(new RegExp(`(${safe})(?![^<]*>)`, 'gi'), '<mark>$1</mark>');
        });
        return html;
    }

    function writeRecent(entries) {
        try { localStorage.setItem(RECENT_KEY, JSON.stringify(entries)); } catch (_) { /* storage unavailable: recent list is a convenience only */ }
    }

    /**
     * Recent entries are only kept when their key and title still match live
     * workspace data. Otherwise an old project could inherit a reused id and
     * appear to be linked to this project.
     */
    function readRecent(index = null) {
        try {
            const entries = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
            if (!index) return entries;

            const valid = entries.filter(r => index.some(i =>
                i.type === r.type && String(i.key) === String(r.key) && i.title === r.title));

            if (valid.length !== entries.length) writeRecent(valid);
            return valid;
        } catch (_) { return []; }
    }

    function remember(item) {
        if (item.type === 'action') return;
        const entry = { type: item.type, key: item.key, title: item.title };
        const next = [entry, ...readRecent().filter(r => !(r.type === item.type && String(r.key) === String(item.key)))].slice(0, 5);
        writeRecent(next);
    }

    function search(query) {
        const index = buildIndex();
        const recent = readRecent(index);
        const phrase = normalize(query).trim();
        if (!phrase) {
            const recentItems = recent
                .map(r => index.find(i => i.type === r.type && String(i.key) === String(r.key) && i.title === r.title))
                .filter(Boolean)
                .map(i => ({ ...i, group: 'recent' }));
            return [
                ...recentItems,
                ...index.filter(i => i.type === 'action').slice(0, 4).map(i => ({ ...i, group: 'action' })),
                ...index.filter(i => i.type === 'page').map(i => ({ ...i, group: 'page' })),
            ];
        }
        const words = phrase.split(/\s+/).filter(Boolean);
        const scored = index.map(i => ({ ...i, group: i.type, s: score(i, words, phrase) })).filter(i => i.s > 0);
        // Explain project matches that came from a teammate (not visible in the default subtitle)
        scored.forEach(i => {
            if (i.type !== 'project' || !i.team) return;
            const visible = normalize(`${i.title} ${i.subtitle}`);
            if (words.every(w => visible.includes(w))) return;
            const member = i.team.find(m => words.every(w => normalize(`${visible} ${m}`).includes(w)) && words.some(w => normalize(m).includes(w)));
            if (member) i.subtitle += ` · Team: ${member}`;
        });
        const out = [];
        GROUP_ORDER.forEach(g => {
            out.push(...scored.filter(i => i.group === g).sort((a, b) => b.s - a.s).slice(0, PER_GROUP));
        });
        // best overall match leads its own group order
        return out;
    }

    function render() {
        const query = el('axis-palette-input').value;
        const words = normalize(query).trim().split(/\s+/).filter(Boolean);
        results = search(query);
        activeIndex = Math.min(activeIndex, Math.max(0, results.length - 1));
        const box = el('axis-palette-results');

        if (results.length === 0) {
            box.innerHTML = `<div class="axis-palette__empty"><i class="fa-solid fa-magnifying-glass text-slate-500 text-lg mb-2 block"></i>No results for “${escapeHtml(query)}”.<div class="text-xs text-slate-500 mt-1">Try a project code, a person's name, or part of a task.</div></div>`;
            el('axis-palette-count').textContent = 'No results';
            el('axis-palette-input').removeAttribute('aria-activedescendant');
            return;
        }

        let html = '';
        let lastGroup = null;
        results.forEach((item, i) => {
            if (item.group !== lastGroup) {
                html += `<div class="axis-palette__group" role="presentation">${GROUP_TITLES[item.group]}</div>`;
                lastGroup = item.group;
            }
            const style = TYPE_STYLE[item.type];
            html += `<div id="axis-palette-opt-${i}" class="axis-palette__item" role="option" aria-selected="${i === activeIndex}" data-index="${i}">
                <span class="axis-palette__icon ${style.cls}" aria-hidden="true"><i class="fa-solid ${style.icon}"></i></span>
                <span class="min-w-0 flex-1">
                    <span class="axis-palette__title block">${highlight(item.title, words)}</span>
                    ${item.subtitle ? `<span class="axis-palette__subtitle block">${highlight(item.subtitle, words)}</span>` : ''}
                </span>
                <span class="axis-palette__meta">${escapeHtml(item.meta || (item.group === 'recent' ? style.label : ''))}</span>
            </div>`;
        });
        box.innerHTML = html;
        const matches = results.filter(r => r.group !== 'recent' && r.group !== 'action' && r.group !== 'page').length;
        el('axis-palette-count').textContent = query.trim() ? `${results.length} result${results.length === 1 ? '' : 's'}` : (matches ? '' : 'Type to search everything');
        syncActive(false);
    }

    function syncActive(scroll = true) {
        const box = el('axis-palette-results');
        box.querySelectorAll('[role="option"]').forEach(opt => opt.setAttribute('aria-selected', String(Number(opt.dataset.index) === activeIndex)));
        const active = el(`axis-palette-opt-${activeIndex}`);
        if (active) {
            el('axis-palette-input').setAttribute('aria-activedescendant', active.id);
            if (scroll) active.scrollIntoView({ block: 'nearest' });
        }
    }

    function choose(index) {
        const item = results[index];
        if (!item) return;
        remember(item);
        close(false);
        // run after the dialog has released focus so drawers/inputs can take it
        setTimeout(() => item.run(), 0);
    }

    function open() {
        const dialog = el('axis-command-palette');
        if (!dialog || !dialog.hidden) return;
        if (document.documentElement.classList.contains('axis-drawer-open')) return;
        returnFocus = document.activeElement;
        activeIndex = 0;
        const input = el('axis-palette-input');
        input.value = '';
        render();
        dialog.hidden = false;
        void dialog.offsetWidth;
        dialog.classList.add('is-open');
        document.documentElement.classList.add('axis-search-open');
        input.focus();
    }

    function close(restoreFocus = true) {
        const dialog = el('axis-command-palette');
        if (!dialog || dialog.hidden) return;
        dialog.classList.remove('is-open');
        document.documentElement.classList.remove('axis-search-open');
        setTimeout(() => { if (!dialog.classList.contains('is-open')) dialog.hidden = true; }, 180);
        if (restoreFocus && returnFocus && document.contains(returnFocus)) returnFocus.focus({ preventScroll: true });
    }

    function isOpen() {
        const dialog = el('axis-command-palette');
        return !!dialog && !dialog.hidden && dialog.classList.contains('is-open');
    }

    document.addEventListener('DOMContentLoaded', () => {
        const hint = el('header-search-shortcut');
        if (hint) hint.textContent = IS_MAC ? '⌘K' : 'Ctrl K';
        const input = el('axis-palette-input');
        if (!input) return;
        input.addEventListener('input', () => { activeIndex = 0; render(); });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!results.length) return;
                activeIndex = (activeIndex + (e.key === 'ArrowDown' ? 1 : -1) + results.length) % results.length;
                syncActive();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                choose(activeIndex);
            } else if (e.key === 'Tab') {
                e.preventDefault(); // keep focus inside the dialog
            }
        });
        const box = el('axis-palette-results');
        box.addEventListener('mousemove', (e) => {
            const opt = e.target.closest('[role="option"]');
            if (opt && Number(opt.dataset.index) !== activeIndex) { activeIndex = Number(opt.dataset.index); syncActive(false); }
        });
        box.addEventListener('click', (e) => {
            const opt = e.target.closest('[role="option"]');
            if (opt) choose(Number(opt.dataset.index));
        });
    });

    document.addEventListener('keydown', (e) => {
        const isShortcut = (IS_MAC ? e.metaKey : e.ctrlKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'k';
        if (isShortcut) {
            // Drawers trap focus; don't pull focus out from under an open form
            if (document.documentElement.classList.contains('axis-drawer-open')) return;
            e.preventDefault();
            isOpen() ? close() : open();
            return;
        }
        if (e.key === 'Escape' && isOpen()) {
            e.preventDefault();
            e.stopPropagation();
            close();
        }
    });

    return { open, close, isOpen };
})();

window.openCommandPalette = () => AxisSearch.open();
window.closeCommandPalette = () => AxisSearch.close();

/** Open a task in its main task's list and draw attention to its row. */
function focusTaskRow(projectId, taskId) {
    openTaskContext(projectId, taskId);
    const tableSearch = document.getElementById('task-inline-search');
    if (tableSearch && tableSearch.value) { tableSearch.value = ''; renderTasksTableRows(); }
    requestAnimationFrame(() => {
        const row = document.querySelector(`#tasks-tbody [data-task-row="${taskId}"]`);
        if (!row) return;
        row.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'center' });
        row.classList.remove('axis-row-flash');
        void row.offsetWidth;
        row.classList.add('axis-row-flash');
    });
}

window.triggerHeaderContextCreate = function() {
    if (activePageId === 'team' && !canManageTeam) return;
    if (activePageId === 'task-detail' && !canCreateTask) return;
    if (activePageId === 'modules' && !canAddModules) return;
    if (activePageId === 'dashboard' && !canAddMainTasks) return;
    if (activePageId === 'projects' && !canManageProjects) return;

    // Opens the create drawer for the current page straight away (no button text swap: it is an icon button)
    const openTargetModal = () => {
        if (activePageId === 'task-detail') {
            openModal('modal-create-task');
        } else if (activePageId === 'dashboard') {
            openMainTaskCreateFor(boardProductId());
        } else if (activePageId === 'projects') {
            openModal('drawer-project-create');
        } else if (activePageId === 'reports') {
            openCreateReportDrawer(document.getElementById('rep-type-filter')?.value === 'Weekly' ? 'Weekly' : 'Daily');
        } else if (activePageId === 'team') {
            openModal('modal-team-member');
        } else {
            openModal('modal-add-project');
        }
    };
    openTargetModal();
};

/** Breadcrumb section link: back to the current project's modules, or to the projects list. */
window.openHeaderSection = function() {
    const isModulePage = ['task-detail', 'module-details'].includes(activePageId);
    const projectId = isModulePage
        ? (projects.find(p => p.id === activeProjectId) || {}).projectId
        : activePageId === 'modules' ? Number(document.getElementById('flt-project')?.value) || null : null;
    if (projectId) {
        openModulesOfProject(projectId);
    } else if (['projects', 'modules', 'task-detail', 'module-details'].includes(activePageId)) {
        switchPage('projects');
    }
};

let workspaceScrollUpdateFrame = null;

function updateWorkspaceScrollControls() {
    const scroller = document.getElementById('axis-main');
    const controls = document.getElementById('axis-scroll-controls');
    const topButton = document.getElementById('axis-scroll-top');
    const bottomButton = document.getElementById('axis-scroll-bottom');

    if (!scroller || !controls) return;

    const canScroll = scroller.scrollHeight > scroller.clientHeight + 16;
    controls.classList.toggle('hidden', !canScroll);

    if (!canScroll) return;

    const atTop = scroller.scrollTop <= 16;
    const atBottom = scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 16;
    if (topButton) topButton.disabled = atTop;
    if (bottomButton) bottomButton.disabled = atBottom;
}

function scheduleWorkspaceScrollControlUpdate() {
    if (workspaceScrollUpdateFrame !== null) return;

    workspaceScrollUpdateFrame = requestAnimationFrame(() => {
        workspaceScrollUpdateFrame = null;
        updateWorkspaceScrollControls();
    });
}

function initWorkspaceScrollControls() {
    const scroller = document.getElementById('axis-main');
    if (!scroller) return;

    scroller.addEventListener('scroll', scheduleWorkspaceScrollControlUpdate, { passive: true });
    window.addEventListener('resize', scheduleWorkspaceScrollControlUpdate);

    const resizeObserver = window.ResizeObserver
        ? new ResizeObserver(scheduleWorkspaceScrollControlUpdate)
        : null;

    if (resizeObserver) {
        resizeObserver.observe(scroller);
        scroller.querySelectorAll('.app-page').forEach(page => resizeObserver.observe(page));
    }

    const mutationObserver = new MutationObserver(scheduleWorkspaceScrollControlUpdate);
    mutationObserver.observe(scroller, {
        attributes: true,
        attributeFilter: ['class', 'style'],
        childList: true,
        subtree: true
    });

    scheduleWorkspaceScrollControlUpdate();
}

window.scrollWorkspaceMain = function(edge) {
    const scroller = document.getElementById('axis-main');
    if (!scroller || !['top', 'bottom'].includes(edge)) return;

    scroller.scrollTo({
        top: edge === 'top' ? 0 : scroller.scrollHeight,
        behavior: prefersReducedMotion() ? 'auto' : 'smooth'
    });
};

window.switchPage = function(pageId, history = true) {
    if (pageId !== 'task-detail') { // a main task's own task list only lives on the task page
        activeMainTaskId = null;
        looseTaskView = false;
    }
    // Server-rendered flags decide which pages this session may open.
    const guardedPages = {
        roles: canManageAdministration,
        'work-queues': canViewQueues,
        sharing: canViewSharing,
        p18: canViewP18,
    };
    if (guardedPages[pageId] && !guardedPages[pageId]()) {
        if (typeof showToast === 'function') showToast('You do not have permission to open that section.');
        pageId = 'dashboard';
    }

    // Product pages need at least one product; with none yet, guide the user to create one first
    if (['task-detail', 'module-details'].includes(pageId) && projects.length === 0) {
        if (typeof showToast === 'function') showToast('Create a project and a product first, then add tasks to it.');
        pageId = 'projects';
    }
    // Coming into the products list with no project picked: start on the first project so the title names it.
    // "All projects" stays one tap away in the title's switcher.
    if (pageId === 'modules' && activePageId !== 'modules' && axisProjects.length > 0) {
        const projectFilter = document.getElementById('flt-project');
        if (projectFilter && (projectFilter.value || 'all') === 'all') projectFilter.value = String(axisProjects[0].id);
    }
    const allPages = document.querySelectorAll('.app-page');
    allPages.forEach(p => p.classList.remove('active-page'));

    const target = document.getElementById('page-' + pageId);
    if (target) {
        target.classList.add('active-page');
    }

    // Ensure only the appropriate navigation item appears active
    document.querySelectorAll('.sidebar-link').forEach(btn => {
        btn.classList.remove('nav-active');
    });
    const reportType = document.getElementById('rep-type-filter')?.value;
    // Pages that have no menu item of their own keep their parent item lit: a main task's task list belongs to Main Task.
    const NAV_PARENT = { team: 'setup', projects: 'setup', modules: 'setup', 'task-detail': 'dashboard', 'team-plan': 'daily-plan' };
    const activeNavId = pageId === 'reports' && ['Daily', 'Weekly'].includes(reportType)
        ? `nav-${reportType.toLowerCase()}-report`
        : 'nav-' + (NAV_PARENT[pageId] || pageId);
    const activeNav = document.getElementById(activeNavId);
    if (activeNav) {
        activeNav.classList.add('nav-active');
    }


    // Trigger fresh render for the destination page
    if (pageId === 'dashboard') {
        renderDashboard();
    }
    if (pageId === 'setup') {
        renderSetupPage();
    }
    if (pageId === 'projects') {
        prepareKpiEntrance('axis-project-kpi-strip');
        renderAxisProjectsPage();
    }
    if (pageId === 'modules') {
        prepareKpiEntrance();
        renderProjectsTable();
    }
    if (pageId === 'module-details') {
        renderModuleDetailsPage();
    }
    if (pageId === 'task-detail') {
        prepareKpiEntrance('task-kpi-strip');
        renderTaskDetailPage();
    }
    if (pageId === 'meeting-notes') loadMeetingNotes();
    if (pageId === 'reports') renderReportsPage();
    if (pageId === 'team') renderTeamTable();
    if (pageId === 'roles') renderRolesPage();
    if (pageId === 'work-queues') renderWorkQueuesPage();
    if (pageId === 'sharing') renderRecordSharesPage();
    if (pageId === 'p18') renderFeatureUpgradesPage();

    // Dynamically sync Top Header Title, Section Trail, Route, Search & Create Button
    updateDynamicHeader(pageId);
    syncQuickModulePercentages();

    // Keep the browser URL in sync with the Laravel route for this page (deep-linkable & refresh-safe)
    syncPageUrl(pageId, history);
    scheduleWorkspaceScrollControlUpdate();
};

function pageUrlFor(pageId) {
    const urls = AXIS_BOOT.pageUrls || {};
    if (['task-detail', 'module-details'].includes(pageId)) {
        return (urls[pageId] || '').replace('__ID__', encodeURIComponent(activeProjectId));
    }
    // The Daily and Weekly report links share one page, so the type is part of the URL; a refresh keeps the same list.
    if (pageId === 'reports' && urls.reports) {
        const reportType = document.getElementById('rep-type-filter')?.value;
        return ['Daily', 'Weekly'].includes(reportType) ? `${urls.reports}?type=${reportType.toLowerCase()}` : urls.reports;
    }
    if (pageId === 'modules' && urls.modules) {
        const projectFilter = document.getElementById('flt-project')?.value;
        return projectFilter && projectFilter !== 'all' ? `${urls.modules}?project=${encodeURIComponent(projectFilter)}` : urls.modules;
    }
    return urls[pageId] || null;
}

function syncPageUrl(pageId, mode) {
    const url = pageUrlFor(pageId);
    if (!url || mode === false) return;
    const state = { axisPage: pageId, projectId: activeProjectId, reportType: document.getElementById('rep-type-filter')?.value };
    if (mode === 'replace') {
        window.history.replaceState(state, '', url);
    } else if (window.location.pathname + window.location.search !== new URL(url, window.location.origin).pathname + new URL(url, window.location.origin).search) {
        window.history.pushState(state, '', url);
    }
}

window.addEventListener('popstate', (e) => {
    const st = e.state;
    if (!st || !st.axisPage) return;
    if (st.projectId) activeProjectId = st.projectId;
    const reportTypeSelect = document.getElementById('rep-type-filter');
    if (reportTypeSelect && st.reportType) reportTypeSelect.value = st.reportType;
    switchPage(st.axisPage, false);
});

/**
 * Slide the header menu highlight onto the active item. It follows `nav-active` wherever that class
 * is set, and the menu's own size changes; it only animates after its first placement.
 */
function initNavIndicator() {
    const list = document.getElementById('axis-nav-list');
    const indicator = list?.querySelector('.axis-nav-indicator');
    if (!list || !indicator) return;

    // Only touch the list's classes when they really change: the observer below watches them.
    const setListClass = (name, on) => {
        if (list.classList.contains(name) !== on) list.classList.toggle(name, on);
    };

    const place = () => {
        const active = list.querySelector('.axis-nav-link.nav-active');
        if (!active) {
            setListClass('has-indicator', false);
            return;
        }
        indicator.style.width = `${active.offsetWidth}px`;
        indicator.style.height = `${active.offsetHeight}px`;
        indicator.style.transform = `translate(${active.offsetLeft}px, ${active.offsetTop}px)`;
        setListClass('has-indicator', true);
        if (!list.classList.contains('is-animated')) {
            requestAnimationFrame(() => requestAnimationFrame(() => setListClass('is-animated', true)));
        }
        // On narrow screens the menu scrolls sideways: keep the active item in view.
        const scroller = list.parentElement;
        if (scroller && (active.offsetLeft < scroller.scrollLeft || active.offsetLeft + active.offsetWidth > scroller.scrollLeft + scroller.clientWidth)) {
            scroller.scrollTo({ left: Math.max(0, active.offsetLeft - 20), behavior: list.classList.contains('is-animated') ? 'smooth' : 'auto' });
        }
    };

    new MutationObserver(place).observe(list, { subtree: true, attributes: true, attributeFilter: ['class'] });
    if (window.ResizeObserver) new ResizeObserver(place).observe(list);
    document.fonts?.ready.then(place);
    place();
}
document.addEventListener('DOMContentLoaded', initNavIndicator);

/** A notice marked data-auto-dismiss (for example "Password updated.") fades out after that many milliseconds instead of staying on the page. */
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-auto-dismiss]').forEach(notice => {
        setTimeout(() => {
            notice.style.transition = 'opacity 0.4s ease';
            notice.style.opacity = '0';
            setTimeout(() => notice.remove(), 400);
        }, Number(notice.dataset.autoDismiss) || 5000);
    });
});

/** Opening a product always lands on its Main Tasks. The flow is product, then main task, then that main task's tasks. */
window.openProjectTaskList = function(projectId) {
    jumpToProduct(projectId);
};

/** The tasks of a product that sit in no main task (reached from the notice on the Main Task page). */
window.openLooseTasks = function(productId) {
    const found = projects.find(p => p.id === productId);
    if (found) activeProjectId = found.id;
    activeMainTaskId = null;
    looseTaskView = true;
    pendingTaskMainFilter = null;
    switchPage('task-detail');
};

/** Open one task in its own place: the list of its main task, or the tasks outside every main task. */
function openTaskContext(projectId, taskId) {
    const product = projects.find(p => p.id === projectId);
    const task = product?.tasks?.find(t => t.id === taskId);
    if (!product) return;
    if (task?.mainTaskId && mainTasks.some(m => m.id === task.mainTaskId)) {
        activeProjectId = product.id;
        activeMainTaskId = task.mainTaskId;
        looseTaskView = false;
        switchPage('task-detail');
        renderTaskDetailPage();
        return;
    }
    openLooseTasks(product.id);
}
window.openTaskContext = openTaskContext;

window.openModuleDetails = function(moduleId) {
    const found = projects.find(p => p.id === moduleId);
    if (found) {
        activeProjectId = found.id;
    }
    switchPage('module-details');
};

// ---------------------------------------------------------------------
// Theme: dark is the default; a saved light preference is applied before first paint
// ---------------------------------------------------------------------
const THEME_KEY = 'axis.theme';

/** The themes a person can pick. Light Mint is a light theme: it drops `.dark` and adds data-theme="mint". Midnight is a dark theme: it keeps `.dark` and adds data-theme="midnight". */
const THEMES = {
    dark: { label: 'Dark', icon: 'fa-moon' },
    light: { label: 'Light', icon: 'fa-sun' },
    mint: { label: 'Light Mint', icon: 'fa-seedling' },
    midnight: { label: 'Midnight', icon: 'fa-gem' },
};

/** Themes that also set a data-theme attribute on the root. */
const DATA_THEMES = ['mint', 'midnight'];

window.setTheme = function(theme, save = true) {
    if (!THEMES[theme]) theme = 'dark';
    const root = document.documentElement;
    root.classList.toggle('dark', theme === 'dark' || theme === 'midnight');
    if (DATA_THEMES.includes(theme)) root.setAttribute('data-theme', theme); else root.removeAttribute('data-theme');

    const button = document.getElementById('header-theme-toggle');
    if (button) {
        button.setAttribute('aria-label', `Theme: ${THEMES[theme].label}. Change theme`);
        button.title = `Theme: ${THEMES[theme].label}`;
        const icon = button.querySelector('i');
        if (icon) icon.className = `fa-solid ${THEMES[theme].icon}`;
    }
    document.querySelectorAll('[data-theme-option]').forEach(option => {
        const current = option.dataset.themeOption === theme;
        option.setAttribute('aria-checked', current ? 'true' : 'false');
        option.querySelector('[data-theme-check]')?.classList.toggle('invisible', !current);
    });

    if (save) {
        try { localStorage.setItem(THEME_KEY, theme); } catch (e) { /* keep for this visit */ }
        showToast(`Theme: ${THEMES[theme].label}`);
    }
};

function initTheme() {
    let theme = 'dark';
    try {
        const saved = localStorage.getItem(THEME_KEY);
        if (THEMES[saved]) theme = saved;
    } catch (e) { /* default to dark */ }
    setTheme(theme, false);
}

// =====================================================================
// DASHBOARD — the whole system at a glance (live data only)
// =====================================================================
/** Whole days from today to an ISO date (negative = past). */
function daysFromToday(iso) {
    const today = new Date(); today.setHours(0, 0, 0, 0);
    return Math.round((new Date(iso + 'T00:00:00') - today) / 86400000);
}

/** "1h 12m" style duration for totals (the table rows use HH:MM:SS). */
function formatDuration(totalSeconds) {
    const sec = Math.max(0, parseInt(totalSeconds, 10) || 0);
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    if (h === 0 && m === 0) return sec > 0 ? '< 1m' : '0m';
    return h ? `${h}h ${m}m` : `${m}m`;
}

function renderDashboard() {
    renderDashboardModules();
}

/** The Actions cell of a Set Up row: plain icons, right-aligned like the header. Nothing renders without buttons. */
function setupRowActionsHtml(name, buttonsHtml) {
    if (!buttonsHtml.trim()) return '';
    return `<div class="axis-row-actions" role="group" aria-label="Actions for ${escapeHtml(name)}">${buttonsHtml}</div>`;
}

const setupExpanded = { projects: false, products: false };

/**
 * Open or close the rest of a list with motion: the extra rows (everything after the first few, before the
 * "View all" row) fade and slide in when the list opens, and out before it closes.
 */
function toggleListRows(tbodyId, isOpen, setOpen, render) {
    const extraRows = () => [...(document.getElementById(tbodyId)?.rows || [])].slice(TEAM_PREVIEW_LIMIT, -1);
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (isOpen) {
        const rows = extraRows();
        if (reduceMotion || !rows.length) {
            setOpen(false);
            render();
            return;
        }
        rows.forEach((row, index) => {
            row.style.setProperty('--row-delay', `${Math.min(index, 8) * 25}ms`);
            row.classList.add('axis-row-out');
        });
        setTimeout(() => {
            setOpen(false);
            render();
        }, 220 + Math.min(rows.length, 9) * 25);
        return;
    }
    setOpen(true);
    render();
    if (reduceMotion) return;
    extraRows().forEach((row, index) => {
        row.style.setProperty('--row-delay', `${Math.min(index, 8) * 30}ms`);
        row.classList.add('axis-row-in');
    });
}

window.toggleSetupList = function(list) {
    toggleListRows(`setup-${list}-tbody`, setupExpanded[list], value => { setupExpanded[list] = value; }, renderSetupPage);
};

/** The row under a Set Up list that opens or closes the rest of it. */
function setupViewAllRow(list, total, noun) {
    if (total <= TEAM_PREVIEW_LIMIT) return '';
    return `<tr onclick="toggleSetupList('${list}')" class="cursor-pointer transition-colors hover:bg-white/[0.03]"><td colspan="4" class="py-3 px-3 text-center"><button type="button" class="text-xs font-medium text-sky-300 hover:text-sky-200">${setupExpanded[list] ? 'Show fewer' : `View all ${total} ${noun}`}</button></td></tr>`;
}

function renderSetupPage() {
    const projectBody = document.getElementById('setup-projects-tbody');
    const productBody = document.getElementById('setup-products-tbody');
    if (!projectBody || !productBody) return;
    const projectCount = document.getElementById('setup-projects-count');
    const productCount = document.getElementById('setup-products-count');
    if (projectCount) projectCount.textContent = axisProjects.length ? String(axisProjects.length) : '';
    if (productCount) productCount.textContent = projects.length ? String(projects.length) : '';

    projectBody.innerHTML = axisProjects.length
        ? (setupExpanded.projects ? axisProjects : axisProjects.slice(0, TEAM_PREVIEW_LIMIT)).map(project => `
            <tr class="transition-colors hover:bg-white/[0.03]">
                <td class="py-3 px-4 truncate">
                    <button type="button" onclick="openModulesOfProject(${project.id})" class="max-w-full truncate text-sm font-semibold text-sky-300 hover:text-sky-200 text-left">${escapeHtml(project.name)}</button>
                </td>
                <td class="py-3 px-3">${readOnlyTaskStatusHtml(project.status, project.name)}</td>
                <td class="py-3 px-3 text-center text-sm text-slate-300">${Number(project.moduleCount) || modulesOfProject(project.id).length}</td>
                <td class="py-3 px-4 text-right whitespace-nowrap">
                    ${setupRowActionsHtml(project.name, axisProjectManageButtonsHtml(project, Number(project.moduleCount) || modulesOfProject(project.id).length))}
                </td>
            </tr>`).join('') + setupViewAllRow('projects', axisProjects.length, 'projects')
        : '<tr><td colspan="4" class="py-6 px-3 text-center text-sm text-slate-400">No projects yet.</td></tr>';

    productBody.innerHTML = projects.length
        ? (setupExpanded.products ? projects : projects.slice(0, TEAM_PREVIEW_LIMIT)).map(product => `
            <tr class="transition-colors hover:bg-white/[0.03]">
                <td class="py-3 px-4 truncate">
                    <button type="button" onclick="jumpToProduct(${product.id})" class="max-w-full truncate text-sm font-semibold text-sky-300 hover:text-sky-200 text-left">${escapeHtml(product.name)}</button>
                </td>
                <td class="py-3 px-3 text-sm text-slate-300 truncate">${escapeHtml(product.projectName || '—')}</td>
                <td class="py-3 px-3">${readOnlyTaskStatusHtml(product.status, product.name)}</td>
                <td class="py-3 px-4 text-right whitespace-nowrap">
                    ${setupRowActionsHtml(product.name, moduleManageButtonsHtml(product))}
                </td>
            </tr>`).join('') + setupViewAllRow('products', projects.length, 'products')
        : '<tr><td colspan="4" class="py-6 px-3 text-center text-sm text-slate-400">No products yet.</td></tr>';
}

// =====================================================================
// MEETING NOTES — leaders and planners write them, everyone reads and confirms
// =====================================================================

let meetingNotes = [];
let meetingNotesSearch = '';
let meetingNotesRead = 'all';
let meetingNotesPeriod = 'all';
let meetingNotesLoaded = false;
let meetingNoteEditingId = null;

async function loadMeetingNotes() {
    try {
        const body = await AxisAPI.request(AxisAPI.url('meeting-notes.list'), 'GET');
        meetingNotes = body?.data || [];
    } catch (err) {
        showToast('Could not load the meeting notes.', 'error');
    }
    meetingNotesLoaded = true;
    renderMeetingNotes();
}

window.setMeetingNotesSearch = function(value) {
    meetingNotesSearch = String(value || '').trim().toLowerCase();
    renderMeetingNotes();
};

window.setMeetingNotesReadFilter = function(value) {
    meetingNotesRead = value || 'all';
    renderMeetingNotes();
};

window.setMeetingNotesPeriod = function(value) {
    meetingNotesPeriod = value || 'all';
    renderMeetingNotes();
};

/** Whether a meeting date (YYYY-MM-DD) is in this week (Monday to Sunday) or this month. */
function meetingDateInPeriod(date, period) {
    if (period === 'all') return true;
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    if (period === 'month') return date.slice(0, 7) === `${now.getFullYear()}-${pad(now.getMonth() + 1)}`;
    const monday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - ((now.getDay() + 6) % 7));
    const sunday = new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() + 6);
    const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    return date >= iso(monday) && date <= iso(sunday);
}

window.clearMeetingNotesFilters = function() {
    meetingNotesSearch = '';
    meetingNotesRead = 'all';
    meetingNotesPeriod = 'all';
    document.getElementById('meeting-notes-period-filter').value = 'all';
    document.getElementById('meeting-notes-search').value = '';
    document.getElementById('meeting-notes-read-filter').value = 'all';
    renderMeetingNotes();
};

function renderMeetingNotes() {
    const list = document.getElementById('meeting-notes-list');
    if (!list) return;
    document.getElementById('meeting-notes-add-btn')?.classList.toggle('hidden', !canManageTasks);
    document.getElementById('meeting-notes-add-btn')?.classList.toggle('inline-flex', canManageTasks);

    const filtering = Boolean(meetingNotesSearch) || meetingNotesRead !== 'all' || meetingNotesPeriod !== 'all';
    document.getElementById('meeting-notes-clear')?.classList.toggle('hidden', !filtering);
    const shown = meetingNotes.filter(note => (!meetingNotesSearch
        || [note.title, note.body, note.createdBy, note.meetingDate].some(value => String(value || '').toLowerCase().includes(meetingNotesSearch)))
        && (meetingNotesRead === 'all' || (meetingNotesRead === 'read') === note.read)
        && meetingDateInPeriod(note.meetingDate, meetingNotesPeriod));
    list.innerHTML = !meetingNotesLoaded ? '<p class="text-sm text-slate-400">Loading…</p>'
        : !meetingNotes.length ? `<div class="ent-card px-5 py-8 text-center text-sm text-slate-400">No meeting notes yet.${canManageTasks ? ' Use Write a note to add the first one.' : ''}</div>`
        : !shown.length ? '<div class="ent-card px-5 py-8 text-center text-sm text-slate-400">No notes match the filters.</div>'
        : shown.map(meetingNoteCardHtml).join('');

    if (activePageId === 'meeting-notes') {
        const badge = document.getElementById('header-page-badge');
        if (badge) badge.textContent = `${meetingNotes.length} note${meetingNotes.length === 1 ? '' : 's'}`;
    }
}

function meetingNoteCardHtml(note) {
    const readers = note.readers;
    const readersHtml = readers
        ? `<details class="text-xs text-slate-400">
                <summary class="cursor-pointer select-none hover:text-slate-200">Read by ${readers.length}</summary>
                <p class="mt-1.5 max-w-md leading-relaxed">${readers.length ? readers.map(r => escapeHtml(r.name)).join(', ') : 'Nobody yet.'}</p>
            </details>`
        : '';
    const actions = canManageTasks
        ? `<div class="flex shrink-0 items-center gap-1">
                <button type="button" onclick="openMeetingNoteDrawer(${note.id})" class="p-2 rounded-lg text-amber-400 hover:text-amber-200 hover:bg-white/[0.05] text-xs transition-colors" title="Edit" aria-label="Edit ${escapeHtml(note.title)}"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></button>
                <button type="button" onclick="deleteMeetingNote(${note.id})" class="p-2 rounded-lg text-rose-400 hover:text-rose-200 hover:bg-white/[0.05] text-xs transition-colors" title="Delete" aria-label="Delete ${escapeHtml(note.title)}"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
            </div>`
        : '';
    const status = note.read
        ? '<span class="inline-flex items-center h-6 px-2 rounded-full text-xs font-medium border text-emerald-300 bg-emerald-500/10 border-emerald-400/25">Read</span>'
        : '<span class="inline-flex items-center h-6 px-2 rounded-full text-xs font-medium border text-amber-300 bg-amber-500/10 border-amber-400/25">Unread</span>';
    const readButton = note.read
        ? '<span class="inline-flex items-center gap-1.5 text-xs text-emerald-300"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>You have read this</span>'
        : `<button type="button" onclick="markMeetingNoteRead(${note.id})" class="btn-primary-glass h-9 px-3.5 text-xs font-semibold inline-flex items-center gap-2"><i class="fa-regular fa-circle-check" aria-hidden="true"></i>I have read this</button>`;
    return `
        <article class="ent-card axis-profile-card">
            <header class="flex items-start gap-4 px-6 py-5">
                ${personAvatarHtml(note.createdBy, note.createdById, 'w-12 h-12')}
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="truncate text-base font-bold text-white">${escapeHtml(note.title)}</h2>
                        ${status}
                    </div>
                    <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-400">
                        <span class="inline-flex items-center gap-1.5"><i class="fa-regular fa-calendar" aria-hidden="true"></i>${escapeHtml(shortDate(note.meetingDate))}</span>
                        ${note.createdBy ? `<span class="inline-flex items-center gap-1.5"><i class="fa-regular fa-user" aria-hidden="true"></i>${escapeHtml(note.createdBy)}</span>` : ''}
                    </p>
                </div>
                ${actions}
            </header>
            <div class="mx-6 border-t border-white/[0.06]"></div>
            <div class="px-6 py-5 text-sm text-slate-200 leading-relaxed whitespace-pre-wrap break-words">${escapeHtml(note.body)}</div>
            <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-white/[0.06] px-6 py-3.5">
                ${readButton}
                ${readersHtml}
            </footer>
        </article>`;
}

window.markMeetingNoteRead = async function(id) {
    try {
        const body = await AxisAPI.request(AxisAPI.url('meeting-notes.read', id), 'POST');
        meetingNotes = meetingNotes.map(note => (note.id === id ? body.data : note));
        renderMeetingNotes();
    } catch (err) {
        showToast(err.message || 'Could not save that you read it.');
    }
};

window.openMeetingNoteDrawer = function(id = null) {
    if (!canManageTasks) return;
    const note = id === null ? null : meetingNotes.find(n => n.id === id);
    meetingNoteEditingId = note ? note.id : null;
    document.getElementById('mn-title').value = note?.title || '';
    document.getElementById('mn-date').value = note?.meetingDate || todayIsoDate();
    document.getElementById('mn-body').value = note?.body || '';
    AxisDrawer.configure('modal-meeting-note', note
        ? { title: 'Edit note', submitLabel: 'Save changes' }
        : { title: 'Write a note', submitLabel: 'Publish note' });
    AxisDrawer.open('modal-meeting-note');
};

window.submitMeetingNote = function(e) {
    e?.preventDefault();
    if (!canManageTasks) return;
    const payload = {
        title: document.getElementById('mn-title').value.trim(),
        meeting_date: document.getElementById('mn-date').value,
        body: document.getElementById('mn-body').value.replace(/\s+$/, ''),
    };
    const editingId = meetingNoteEditingId;
    AxisDrawer.submit('modal-meeting-note', async () => {
        const body = editingId === null
            ? await AxisAPI.request(AxisAPI.url('meeting-notes.store'), 'POST', payload)
            : await AxisAPI.request(AxisAPI.url('meeting-notes.update', editingId), 'PATCH', payload);
        await loadMeetingNotes();
        closeModal('modal-meeting-note');
        showToast(editingId === null ? 'Note published' : 'Note updated');
        return body;
    });
};

window.deleteMeetingNote = async function(id) {
    const note = meetingNotes.find(n => n.id === id);
    if (!note || !canManageTasks) return;
    const confirmed = await AxisDrawer.confirm({
        title: 'Delete this note?',
        breadcrumb: 'Meeting Notes',
        message: `"${note.title}" will be removed for everyone.`,
        confirmLabel: 'Delete note',
    });
    if (!confirmed) return;
    try {
        await AxisAPI.request(AxisAPI.url('meeting-notes.destroy', id), 'DELETE');
        meetingNotes = meetingNotes.filter(n => n.id !== id);
        renderMeetingNotes();
        showToast('Note deleted');
    } catch (err) {
        showToast(err.message || 'Could not delete the note.');
    }
};

// =====================================================================
// DAILY PLAN — assign tasks for a day; saving posts the plan to Telegram
// =====================================================================

/**
 * The saved plan for the selected date and the leader's working copy of its rows.
 * Until a plan is saved (or edited), the rows are the tasks scheduled on that date.
 */
const dailyPlanState = { date: null, loading: false, saving: false, saved: null, items: [], dirty: false, pollTimer: null, polls: 0, view: 'plans', previewIds: [] };
const telegramConfigured = AXIS_BOOT.telegramConfigured === true;
const DAILY_PLAN_MAX_POLLS = 20;

/* The Daily Plan lists only stand-alone plans (product tasks are not part of it). */
dailyPlanState.view = 'plans';

function todayIsoDate() {
    const today = new Date();
    return `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
}

/** The rows shown in the table: { key, standalone, product, task, userId, item }, one per plan. */
function dailyPlanRows() {
    const items = dailyPlanState.saved || dailyPlanState.dirty ? dailyPlanState.items : [];
    return items.map(item => {
        const product = item.productId ? projects.find(p => p.id === Number(item.productId)) : null;
        return { key: dailyPlanItemKey(item), standalone: true, product, task: planOnlyTask(item), userId: item.userId, item };
    });
}

/**
 * A plan can stand alone: it lives only in the Daily Plan and is not a task in any product.
 * Its row id is a key such as "new-1" (added now) or "plan-7" (saved); tasks use their own id.
 */
let dailyPlanKeyCounter = 0;
function newDailyPlanKey() {
    dailyPlanKeyCounter += 1;
    return `new-${dailyPlanKeyCounter}`;
}

function dailyPlanItemKey(item) {
    return item.taskId != null ? String(item.taskId) : String(item.key);
}

/** Shape a stand-alone plan like a task, so the table can draw it with the same code. */
function planOnlyTask(item) {
    const plan = item.plan || {};
    return {
        id: dailyPlanItemKey(item),
        standalone: true,
        name: plan.title || 'Plan',
        description: plan.description || '',
        priority: null,
        status: null,
        progress: null,
        startDate: plan.startDate || null,
        endDate: plan.deadline || null,
        estHours: plan.estHours ?? null,
        employeeId: item.userId ?? null,
        productId: item.productId ?? null,
        productName: item.productName || '',
        assignedById: plan.assignedById ?? null,
        linkedTasks: plan.tasks || [],
    };
}

/**
 * The id if it is an active employee, otherwise null. A task can still point at someone who has left
 * or no longer exists, and the server refuses to save the plan with such a person in it.
 */
function activeEmployeeId(id) {
    const member = teamMembers.find(m => m.id === Number(id));
    return member && member.status !== 'inactive' ? member.id : null;
}

/** What the server saves for each row: the whole plan. */
function dailyPlanPayloadItems(rows) {
    return rows.map(row => {
        const plan = row.item.plan || {};
        return {
            product_id: plan.productId ? Number(plan.productId) : null,
            title: plan.title,
            description: plan.description || null,
            telegram_message: plan.telegramMessage || null,
            user_id: activeEmployeeId(row.userId),
            assigned_by_id: activeEmployeeId(plan.assignedById),
            start_date: plan.startDate || null,
            deadline: plan.deadline || null,
            est_hours: plan.estHours ?? null,
            tasks: (plan.tasks || []).map(task => ({ id: task.id, sub_tasks: task.subTasks || [] })),
        };
    });
}

/** Copy the visible rows into the working copy before the leader changes it. */
function editDailyPlanRows(change) {
    dailyPlanState.items = dailyPlanRows().map(row => ({ ...row.item, userId: row.userId }));
    change(dailyPlanState.items);
    dailyPlanState.dirty = true;
    renderDailyPlanTable();
}

let dailyPlanDateTimer = null;

/**
 * The date field fires change for every valid value while a year is being typed (0002, 0020, 0202, 2026),
 * and with an empty value while a part is cleared. Wait until the typing settles on a real year, and never
 * refill the field mid-edit.
 */
window.dailyPlanDateInput = function(input) {
    clearTimeout(dailyPlanDateTimer);
    const year = Number(String(input.value || "").slice(0, 4));
    if (!input.value || year < 1900) return;
    dailyPlanDateTimer = setTimeout(() => {
        // A new date being opened is announced once its plan has loaded.
        announceDailyPlanLoad = input.value !== dailyPlanState.date;
        pendingDailyPlanDate = input.value;
        renderDailyPlan();
    }, 500);
};

let announceDailyPlanLoad = false;
/** The date typed into either page's date field. Both pages show the same day, so the field not being used follows it. */
let pendingDailyPlanDate = null;

function setDailyPlanDateFields(date) {
    ['daily-plan-date', 'team-plan-date'].forEach(id => {
        const field = document.getElementById(id);
        if (field) field.value = date;
    });
}

/** When the field is left empty or incomplete, put the plan's current date back. */
window.dailyPlanDateBlur = function(input) {
    if (!input.value && dailyPlanState.date) input.value = dailyPlanState.date;
};

/** The page that was open before the current one, so Daily Plan ↔ Team Plan knows which way to slide. */
let lastShownPageId = null;

/** Put the pill under the active label of a switch; with a starting label it glides there from it. */
function placePlanPill(pageId, fromPageId) {
    const page = document.getElementById(`page-${pageId}`);
    const group = page?.querySelector('.axis-view-switch--plan');
    const pill = group?.querySelector('.axis-plan-pill');
    const active = group?.querySelector('.axis-view-switch__btn.is-active');
    if (!pill || !active) return;
    const buttons = [...group.querySelectorAll('.axis-view-switch__btn')];
    const from = fromPageId ? buttons.find(btn => btn !== active) : null;
    const set = btn => {
        pill.style.left = `${btn.offsetLeft}px`;
        pill.style.width = `${btn.offsetWidth}px`;
    };
    pill.classList.remove('is-gliding');
    if (from && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        set(from);
        void pill.offsetWidth;
        pill.classList.add('is-gliding');
    }
    set(active);
}

/** Opening Individual or Team: the pill glides to its label and the list eases in from that side. */
function animateDailyPlanSwitch(previousPageId) {
    const planPages = ['daily-plan', 'team-plan'];
    const fromPlan = planPages.includes(previousPageId) && previousPageId !== activePageId;
    placePlanPill(activePageId, fromPlan ? previousPageId : null);
    if (!fromPlan || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const card = document.querySelector(`#page-${activePageId} > section.ent-card`);
    if (!card) return;
    card.classList.remove('axis-plan-slide-right', 'axis-plan-slide-left');
    void card.offsetWidth;
    card.classList.add(activePageId === 'team-plan' ? 'axis-plan-slide-right' : 'axis-plan-slide-left');
}

function renderDailyPlan() {
    if (!document.getElementById('daily-plan-plans-tbody') || !document.getElementById('dp-team-list')) return;

    const selectedDate = pendingDailyPlanDate || dailyPlanState.date || todayIsoDate();
    pendingDailyPlanDate = null;
    setDailyPlanDateFields(selectedDate);

    if (selectedDate === dailyPlanState.date) {
        renderDailyPlanTable();
        return;
    }
    if (!dailyPlanState.dirty) {
        loadDailyPlan(selectedDate);
        return;
    }

    // Keep the date until the leader decides what happens to the unsaved changes.
    const previousDate = dailyPlanState.date;
    setDailyPlanDateFields(previousDate);
    AxisDrawer.confirm({
        title: 'Discard unsaved changes?',
        breadcrumb: 'Daily Plan',
        message: `The plan for ${shortDate(previousDate)} has changes that are not saved.`,
        confirmLabel: 'Discard changes'
    }).then(confirmed => {
        if (!confirmed) return;
        setDailyPlanDateFields(selectedDate);
        dailyPlanState.dirty = false;
        loadDailyPlan(selectedDate);
    });
}

async function loadDailyPlan(date) {
    const announce = announceDailyPlanLoad;
    announceDailyPlanLoad = false;
    clearTimeout(dailyPlanState.pollTimer);
    Object.assign(dailyPlanState, { date, loading: true, saved: null, items: [], dirty: false, polls: 0 });
    dailyPlanTeam.unticked.clear();
    renderDailyPlanTable();
    try {
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.show', date), 'GET');
        if (dailyPlanState.date === date) {
            applySavedDailyPlan(body?.data || null);
            if (announce) {
                const rows = dailyPlanRows();
                const plans = rows.filter(row => row.standalone).length;
                showToast(`Showing ${shortDate(date)} · ${rows.length - plans} task${rows.length - plans === 1 ? '' : 's'}, ${plans} plan${plans === 1 ? '' : 's'}`, 'info');
            }
        }
    } catch (err) {
        if (dailyPlanState.date === date) showToast('Could not load the saved plan for this date.', 'error');
    } finally {
        if (dailyPlanState.date === date) {
            dailyPlanState.loading = false;
            renderDailyPlanTable();
        }
    }
}

/** Take the server's copy of the plan; a status check keeps the leader's unsaved edits. */
function applySavedDailyPlan(plan, { statusCheck = false } = {}) {
    dailyPlanState.saved = plan;
    if (!statusCheck) dailyPlanState.polls = 0;
    if (!statusCheck || !dailyPlanState.dirty) {
        dailyPlanState.items = plan ? plan.items.map(item => (item.taskId == null
            ? { taskId: null, key: `plan-${item.id}`, userId: item.userId, productId: item.productId, productName: item.productName, plan: { ...item.plan, productId: item.productId, tasks: item.tasks || [] } }
            : { taskId: item.taskId, userId: item.userId })) : [];
        dailyPlanState.dirty = false;
    }
    scheduleDailyPlanStatusCheck();
}

/** While the queue is posting to Telegram, check back every few seconds for the result. */
function scheduleDailyPlanStatusCheck() {
    clearTimeout(dailyPlanState.pollTimer);
    if (dailyPlanState.saved?.telegram?.status !== 'sending' || dailyPlanState.polls >= DAILY_PLAN_MAX_POLLS) return;

    const date = dailyPlanState.date;
    dailyPlanState.pollTimer = setTimeout(async () => {
        dailyPlanState.polls++;
        try {
            const body = await AxisAPI.request(AxisAPI.url('daily-plans.show', date), 'GET');
            if (dailyPlanState.date !== date) return;
            applySavedDailyPlan(body?.data || null, { statusCheck: true });
            renderDailyPlanTable();
        } catch (_) {
            if (dailyPlanState.date === date) scheduleDailyPlanStatusCheck();
        }
    }, 3000);
}

function dailyPlanTelegramStatusHtml(withRetry = false) {
    const telegram = dailyPlanState.saved?.telegram;
    if (!telegram?.status) return '';

    if (telegram.status === 'sent') {
        const at = telegram.sentAt ? new Date(telegram.sentAt) : null;
        const when = at ? ` · ${at.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}, ${at.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', hour12: false })}` : '';
        return `<span class="inline-flex items-center gap-1.5 text-emerald-300"><i class="fa-brands fa-telegram" aria-hidden="true"></i>Sent to Telegram${escapeHtml(when)}</span>`;
    }
    if (telegram.status === 'sending') {
        const stalled = dailyPlanState.polls >= DAILY_PLAN_MAX_POLLS;
        return `<span class="inline-flex items-center gap-1.5 text-sky-300"><i class="fa-brands fa-telegram" aria-hidden="true"></i>Sending to Telegram…</span>`
            + (stalled ? '<span class="block mt-0.5 text-slate-400">Still waiting. Check that the queue worker is running.</span>' : '');
    }
    const retry = withRetry && canManageTasks && !dailyPlanState.dirty && telegramConfigured
        ? ' <button type="button" onclick="sendDailyPlanAgain()" class="ml-1 font-semibold text-sky-300 hover:text-sky-200 underline underline-offset-2">Retry</button>'
        : '';
    return `<span class="text-rose-300">Not sent to Telegram</span>${retry}`
        + (telegram.error ? `<span class="block mt-0.5 max-w-sm text-slate-400">${escapeHtml(telegram.error)}</span>` : '');
}

/** "5 tasks · 3 people · 24h est" — what the day adds up to before the date/save note. */
function dailyPlanTotalsText(rows) {
    const noun = dailyPlanState.view === 'plans' ? 'plan' : 'task';
    const tasks = `${rows.length} ${noun}${rows.length === 1 ? '' : 's'}`;
    const people = new Set(rows.map(row => row.userId).filter(Boolean)).size;
    const estimated = rows.reduce((sum, row) => sum + (parseFloat(row.task.estHours) || 0), 0);
    const parts = [tasks];
    if (people > 0) parts.push(`${people} ${people === 1 ? 'person' : 'people'}`);
    if (estimated > 0) parts.push(`${Number(estimated.toFixed(2))}h est`);
    return parts.join(' · ');
}

function dailyPlanSummaryText(rows) {
    const totals = `${dailyPlanTotalsText(rows)} for ${shortDate(dailyPlanState.date)}`;
    if (dailyPlanState.loading) return 'Loading the plan…';
    if (dailyPlanState.dirty) return `${totals} · unsaved changes`;
    if (dailyPlanState.saved) {
        return `${totals}${dailyPlanState.saved.createdBy ? ` · saved by ${dailyPlanState.saved.createdBy}` : ''}`;
    }
    return canPlanOwn
        ? `${totals} · not saved yet`
        : `${totals} · no plan saved yet`;
}

/** The other tasks of a stand-alone plan: one per line of its description. */
function dailyPlanOtherTasks(task) {
    return (task.description || '').split('\n')
        .map(line => line.trim().replace(/^[*\-]\s*/, ''))
        .filter(Boolean)
        .filter((line, index) => !(index === 0 && line === (task.name || '').trim()));
}

/** Clicking the subtask link under a plan's name opens its list. */
window.openDailyPlanOtherTasks = function(key) {
    const row = dailyPlanRows().find(r => r.key === key);
    if (!row) return;
    dailyPlanOtherEditingKey = key;
    dailyPlanOtherEditable = canEditPlanRowOf(row.userId);
    AxisDrawer.configure('modal-daily-plan-other-tasks', { title: row.task.name || 'Other task', description: dailyPlanOtherEditable ? 'Edit, add or remove sub tasks.' : 'Sub tasks of this plan.' });
    const list = document.getElementById('dp-other-list');
    list.innerHTML = '';
    dailyPlanOtherTasks(row.task).forEach(task => addDailyPlanOtherTaskRow(task));
    document.getElementById('dp-other-add').classList.toggle('hidden', !dailyPlanOtherEditable);
    document.querySelector('#modal-daily-plan-other-tasks [data-drawer-submit]')?.classList.toggle('hidden', !dailyPlanOtherEditable);
    openModal('modal-daily-plan-other-tasks');
};

/** The plan whose sub tasks are open in the popup. */
let dailyPlanOtherEditingKey = null;
/** Whether the open sub task popup belongs to a plan the member may change. */
let dailyPlanOtherEditable = false;

/** One editable sub task row in the popup (empty unless given text). */
window.addDailyPlanOtherTaskRow = function(text) {
    const list = document.getElementById('dp-other-list');
    const item = document.createElement('li');
    item.className = 'flex items-center gap-2 px-3 py-2';
    item.innerHTML = `
        <span class="w-5 shrink-0 text-xs text-slate-500" data-other-number></span>
        <input type="text" maxlength="500" placeholder="Sub task" aria-label="Sub task" class="axis-input min-w-0 flex-1">
        <button type="button" class="shrink-0 text-slate-500 hover:text-rose-300" title="Remove" aria-label="Remove this sub task"><i class="fa-solid fa-xmark"></i></button>`;
    const input = item.querySelector('input');
    input.value = typeof text === 'string' ? text : '';
    input.readOnly = !dailyPlanOtherEditable;
    const remove = item.querySelector('button');
    remove.classList.toggle('hidden', !dailyPlanOtherEditable);
    remove.addEventListener('click', () => {
        item.remove();
        numberDailyPlanOtherRows();
    });
    list.appendChild(item);
    numberDailyPlanOtherRows();
    if (typeof text !== 'string') input.focus();
};

function numberDailyPlanOtherRows() {
    document.querySelectorAll('#dp-other-list [data-other-number]').forEach((cell, index) => { cell.textContent = index + 1; });
}

/** Save the edited sub tasks into the plan (one "* task" line each) and save the Daily Plan. */
window.submitDailyPlanOtherTasks = function(e) {
    if (!canPlanOwn) return;
    e?.preventDefault();
    const key = dailyPlanOtherEditingKey;
    const description = [...document.querySelectorAll('#dp-other-list input')]
        .map(input => input.value.trim()).filter(Boolean).map(task => `*${task}`).join('\n');

    AxisDrawer.submit('modal-daily-plan-other-tasks', async () => {
        await persistDailyPlanChange(items => {
            const existing = items.find(x => dailyPlanItemKey(x) === key);
            if (existing) existing.plan = { ...existing.plan, description };
        });
        closeModal('modal-daily-plan-other-tasks');
        refreshWorkspaceAfterChange();
        showToast('Sub tasks updated');
    });
};

/** Task cell: name link, TASK id, and the first line of its details so the row is self-explanatory. */
function dailyPlanTaskCellHtml(product, task) {
    const name = escapeHtml(task.name);
    const others = task.standalone ? dailyPlanOtherTasks(task) : [];
    const summary = task.standalone ? '' : taskSummary(task);
    const otherToggle = others.length
        ? `<button type="button" class="mt-1 inline-flex text-[11px] font-medium text-sky-300 hover:text-sky-200"
                onclick="event.stopPropagation(); openDailyPlanOtherTasks('${escapeHtml(String(task.id))}')"
                title="Show ${others.length} other tasks" aria-label="Show other tasks for ${name}">Other task</button>`
        : '';
    // A stand-alone plan is not a task in any product, so its name is plain text and there is no page to open.
    const title = task.standalone
        ? `<span class="block w-full truncate text-left text-sm font-semibold text-slate-100" title="${name}">${name}</span>`
        : `<button type="button" onclick="event.stopPropagation(); focusTaskRow(${product.id}, ${task.id})" class="block w-full truncate text-left text-sm font-semibold text-sky-300 hover:text-sky-200" title="${name}">${name}</button>`;
    const reference = task.standalone ? 'PLAN' : `TASK-${task.id}`;
    const issue = task.issueEncountered
        ? `<div class="mt-0.5 truncate text-[11px] text-slate-400" title="${escapeHtml(task.issueEncountered + (task.issueResolution ? ' → ' + task.issueResolution : ''))}"><span class="font-semibold text-amber-300">Issue:</span> ${escapeHtml(task.issueEncountered)}${task.issueResolution ? ` <span class="text-slate-500">→</span> ${escapeHtml(task.issueResolution)}` : ''}</div>`
        : '';
    return `
        <div class="min-w-[220px] max-w-[300px]">
            ${title}
            <div class="mt-0.5 flex min-w-0 items-center gap-1.5 text-[11px] text-slate-500">
                <span class="shrink-0 font-mono">${reference}</span>
                ${summary ? `<span class="shrink-0 text-slate-600">·</span><span class="truncate text-slate-400" title="${escapeHtml(summary)}">${escapeHtml(summary)}</span>` : ''}
            </div>
            ${otherToggle}
            ${issue}
        </div>`;
}

/** Edit and Delete for a row. Deleting a task only takes it out of the plan; deleting a plan removes it. */
function dailyPlanActionsHtml(key, task, name, userId) {
    if (!canPlanOwn) return '';
    // Someone else's row: keep the cell so the table stays aligned, but offer no actions.
    if (!canEditPlanRowOf(userId)) return '<td class="py-3 px-3 axis-sticky-right"></td>';
    const removeLabel = task.standalone ? 'Delete' : 'Remove from the plan';
    return `
        <td class="py-3 px-3 text-right whitespace-nowrap axis-sticky-right" onclick="event.stopPropagation()">
            <div class="flex items-center justify-end gap-1">
                <button type="button" onclick="copyDailyPlanTelegram('${key}')" class="p-1.5 rounded-lg text-sky-400 hover:text-sky-200 text-xs transition-colors" title="Copy for Telegram" aria-label="Copy ${name} for Telegram">
                    <i class="fa-solid fa-copy" aria-hidden="true"></i>
                </button>
                <button type="button" onclick="editDailyPlanRow('${key}')" class="p-1.5 rounded-lg text-amber-400 hover:text-amber-200 text-xs transition-colors" title="Edit" aria-label="Edit ${name}">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                </button>
                <button type="button" onclick="removeDailyPlanTask('${key}')" class="p-1.5 rounded-lg text-rose-400 hover:text-rose-200 text-xs transition-colors" title="${removeLabel}" aria-label="${removeLabel}: ${name}">
                    <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                </button>
            </div>
        </td>`;
}

/** Redraw the Daily Plan after a task changed somewhere else, but only while it is on screen. */
function syncDailyPlanTaskRows() {
    if (activePageId === 'daily-plan' || activePageId === 'team-plan') renderDailyPlanTable();
}

/** One row of the Plans list: no priority, progress or status, because a plan is not a task. */
/** The department a plan names for itself: a "Department:" line or the "X team on <date>" line of its message. */
function dailyPlanPlanDepartment(item) {
    const message = item?.plan?.telegramMessage || '';
    return ((message.match(/^Department:[ \t]*(.+)$/mi) || message.match(/^(.+?)[ \t]+team on[ \t]+\S.*$/mi) || [])[1] || '').trim();
}

function dailyPlanPlanRowHtml({ key, product, task, userId, item }) {
    const name = escapeHtml(task.name);
    const productName = product?.name || task.productName || '';
    const department = dailyPlanPlanDepartment(item);
    const person = userId ? employeeName(userId) : '';
    const subTasks = dailyPlanOtherTasks(task);
    const linked = task.linkedTasks || [];
    const dash = '<span class="text-slate-500">—</span>';
    const tasksHtml = linked.length
        ? `<span class="block text-sm font-semibold text-slate-200">${linked.length} task${linked.length === 1 ? '' : 's'}</span>
           <span class="block truncate text-[11px] text-slate-400" title="${escapeHtml(linked.map(t => t.name).join('\n'))}">${escapeHtml(linked.slice(0, 2).map(t => t.name).join(', '))}${linked.length > 2 ? '…' : ''}</span>`
        : dash;
    const subTasksHtml = subTasks.length
        ? `<span class="block text-sm font-semibold text-slate-200">${subTasks.length} sub task${subTasks.length === 1 ? '' : 's'}</span>
           <span class="block truncate text-[11px] text-slate-400" title="${escapeHtml(subTasks.join('\n'))}">${escapeHtml(subTasks.slice(0, 2).join(', '))}${subTasks.length > 2 ? '…' : ''}</span>`
        : dash;
    return `
        <tr ${canManageTasks ? `data-select-id="${escapeHtml(key)}"` : ''} onclick="openDailyPlanRowDetail('${escapeHtml(key)}')" class="cursor-pointer transition-colors hover:bg-white/[0.03]">
            <td class="py-3 px-3 min-w-[240px] max-w-[300px] axis-sticky-left">${dailyPlanTaskCellHtml(null, task)}</td>
            <td class="py-3 px-3 text-sm text-slate-300 w-[170px] max-w-[170px]">${productName ? `<span class="block truncate" title="${escapeHtml(productName)}">${escapeHtml(productName)}</span>` : '<span class="text-slate-500">—</span>'}</td>
            <td class="py-3 px-3 text-sm text-slate-300 w-[170px] max-w-[170px]">${department ? `<span class="block truncate" title="${escapeHtml(department)}">${escapeHtml(department)}</span>` : dash}</td>
            <td class="py-3 px-3 text-sm text-slate-300 w-[170px] max-w-[170px]">${person ? `<span class="block truncate" title="${escapeHtml(person)}">${escapeHtml(person)}</span>` : dash}</td>
            <td class="py-3 px-3 w-[200px] max-w-[200px]">${tasksHtml}</td>
            <td class="py-3 px-3 w-[220px] max-w-[220px]">${subTasksHtml}</td>
            <td class="py-3 px-3 text-sm text-slate-300 whitespace-nowrap">${task.startDate ? escapeHtml(shortDate(task.startDate)) : dash}</td>
            ${dailyPlanActionsHtml(key, task, name, userId)}
        </tr>`;
}
function renderDailyPlanTable() {
    const view = dailyPlanState.view;
    const isPlans = view === 'plans';
    const body = document.getElementById('daily-plan-plans-tbody');
    const summary = document.getElementById('daily-plan-summary');
    if (!body || !summary || !dailyPlanState.date) return;

    // `allRows` is the whole day (what gets saved); `rows` is the list on screen; `shown` is what the filters let through.
    const allRows = dailyPlanState.loading ? [] : dailyPlanRows();
    const rows = allRows.filter(row => row.standalone === isPlans);
    const noun = isPlans ? 'plan' : 'task';

    document.querySelectorAll('[data-dp-view]').forEach(el => el.classList.toggle('axis-view-off', el.dataset.dpView !== view));
    const heading = document.getElementById('daily-plan-tasks-heading');
    if (heading) heading.textContent = isPlans ? 'Daily plans' : 'Planned tasks';
    const filterBar = document.getElementById('daily-plan-filter-bar');
    if (filterBar) filterBar.classList.toggle('is-plans-view', isPlans);
    const search = document.getElementById('dp-flt-search');
    if (search) {
        search.placeholder = isPlans ? 'Search plan or person…' : 'Search task, product or person…';
        search.setAttribute('aria-label', isPlans ? 'Search plans or people' : 'Search the plan');
    }
    const clearSearch = document.getElementById('dp-flt-clear-search');
    if (clearSearch) clearSearch.setAttribute('aria-label', 'Clear search');

    renderDailyPlanFilterBar(rows);
    const shown = rows.filter(dailyPlanRowMatchesFilters);
    const columns = 7 + (canPlanOwn ? 1 : 0);
    summary.textContent = dailyPlanSummaryText(rows)
        + (shown.length !== rows.length ? ` · showing ${shown.length} of ${rows.length}` : '');

    const date = escapeHtml(shortDate(dailyPlanState.date));
    const pagerKey = `daily-${view}`;
    AxisPager.hide(`daily-${isPlans ? 'tasks' : 'plans'}`);
    const pagedRows = AxisPager.page(pagerKey, shown, {
        anchor: document.querySelector(`.overflow-x-auto[data-dp-view="${view}"]`),
        rerender: renderDailyPlanTable,
        signature: JSON.stringify([dailyPlanState.date, view, dailyPlanFilters]),
        enabled: !dailyPlanState.loading,
    });
    body.innerHTML = dailyPlanState.loading
        ? `<tr><td colspan="${columns}" class="py-6 px-3 text-center text-sm text-slate-400">Loading…</td></tr>`
        : rows.length && !shown.length
            ? `<tr><td colspan="${columns}" class="py-6 px-3 text-center text-sm text-slate-400">No ${noun}s match the filters. <button type="button" onclick="clearDailyPlanFilters()" class="font-semibold text-sky-300 hover:text-sky-200 underline underline-offset-2">Clear filters</button></td></tr>`
        : shown.length
            ? pagedRows.map(dailyPlanPlanRowHtml).join('')
            : `<tr><td colspan="${columns}" class="py-6 px-3 text-center text-sm text-slate-400">${canPlanOwn
                ? `No ${noun}s for ${date}. Use ${isPlans ? 'Add new plan' : 'Add task'} to add one.`
                : `No ${noun}s for ${date}.`}</td></tr>`;

    renderDailyPlanControls(allRows);
    renderDailyPlanTeamPage();

    if (activePageId === 'daily-plan') {
        const badge = document.getElementById('header-page-badge');
        if (badge) badge.textContent = `${rows.length} ${noun}${rows.length === 1 ? '' : 's'}`;
    }
}

/** The Team Plan page: its summary, the Telegram status and the list of saved plans. */
function renderDailyPlanTeamPage() {
    const items = dailyPlanTeamVisibleItems();
    const people = new Set(items.map(item => item.userId)).size;
    const summary = document.getElementById('team-plan-summary');
    if (summary) {
        summary.textContent = dailyPlanState.loading ? 'Loading the plan…'
            : `${items.length} saved plan${items.length === 1 ? '' : 's'} · ${people} ${people === 1 ? 'person' : 'people'} for ${shortDate(dailyPlanState.date)}`;
    }
    const status = document.getElementById('team-plan-telegram-status');
    if (status) status.innerHTML = dailyPlanTelegramStatusHtml(true);
    renderDailyPlanTeam();
    if (activePageId === 'team-plan') {
        const badge = document.getElementById('header-page-badge');
        if (badge) badge.textContent = `${items.length} plan${items.length === 1 ? '' : 's'}`;
    }
}

/** Filters for the plan table. They only change what is shown, never what is saved. */
const dailyPlanFilters = { search: '', planName: 'all' };

function dailyPlanRowMatchesFilters({ product, task, userId, item }) {
    const f = dailyPlanFilters;
    const query = f.search.trim().toLowerCase();
    return (f.planName === 'all' || task.name === f.planName)
        && (!query || [task.name, task.description, product?.name, task.productName, dailyPlanPlanDepartment(item), employeeName(userId)]
            .some(value => String(value || '').toLowerCase().includes(query)));
}

/** Fill the plan-name dropdown from the plan's own rows, keeping the current choice. */
function renderDailyPlanFilterBar(rows) {
    const planNameSelect = document.getElementById('dp-flt-plan-name');
    if (!planNameSelect) return;

    const planNames = [...new Set(rows.map(row => row.task.name).filter(Boolean))]
        .sort((a, b) => a.localeCompare(b));

    // A choice that no longer exists in the plan (e.g. its last plan was removed) goes back to "all".
    if (dailyPlanFilters.planName !== 'all' && !planNames.includes(dailyPlanFilters.planName)) dailyPlanFilters.planName = 'all';

    planNameSelect.innerHTML = '<option value="all">All plans</option>'
        + planNames.map(name => `<option value="${escapeHtml(name)}">${escapeHtml(name)}</option>`).join('');
    planNameSelect.value = dailyPlanFilters.planName;

    const active = dailyPlanFilters.planName !== 'all' || dailyPlanFilters.search !== '';
    document.getElementById('dp-flt-reset')?.classList.toggle('hidden', !active);
    document.getElementById('dp-flt-clear-search')?.classList.toggle('hidden', dailyPlanFilters.search === '');
}

window.setDailyPlanFilter = function(key, value) {
    if (!(key in dailyPlanFilters)) return;
    dailyPlanFilters[key] = value;
    renderDailyPlanTable();
};

window.clearDailyPlanFilters = function() {
    Object.assign(dailyPlanFilters, { search: '', planName: 'all' });
    const search = document.getElementById('dp-flt-search');
    if (search) search.value = '';
    renderDailyPlanTable();
};

/** The "add a task" list (open tasks not yet in the plan) and the save button. */
function renderDailyPlanControls(rows) {
    const addButton = document.getElementById('daily-plan-add-btn');
    const saveButton = document.getElementById('daily-plan-save');
    if (!addButton || !saveButton) return;

    addButton.disabled = dailyPlanState.loading;
    addButton.classList.toggle('opacity-50', addButton.disabled);

    saveButton.disabled = dailyPlanState.loading || dailyPlanState.saving || rows.length === 0;
    saveButton.classList.toggle('opacity-50', saveButton.disabled);
    saveButton.classList.toggle('cursor-not-allowed', saveButton.disabled);

    const label = document.getElementById('daily-plan-save-label');
    if (label) label.textContent = dailyPlanState.saving ? 'Saving…' : 'Save plan';
    const hint = document.getElementById('daily-plan-save-hint');
    if (hint) hint.textContent = dailyPlanState.dirty ? 'Unsaved changes' : '';
}

/**
 * Delete from the Actions column. A task is only taken out of this plan (the task itself stays);
 * a stand-alone plan has nowhere else to live, so it is deleted. Either way it is saved right away
 * (without posting to Telegram), so it stays gone after a refresh.
 */
window.removeDailyPlanTask = async function(key) {
    if (!canPlanOwn || dailyPlanState.saving) return;
    const row = dailyPlanRows().find(r => r.key === key);
    if (!row || !canEditPlanRowOf(row.userId)) return;
    const name = row.task.name || 'the task';

    const confirmed = await AxisDrawer.confirm({
        title: row.standalone ? 'Delete this plan?' : 'Remove from the plan?',
        breadcrumb: 'Daily Plan',
        message: row.standalone
            ? `"${name}" only exists in the Daily Plan, so it will be deleted.`
            : `"${name}" will be taken out of this plan. The task itself is not deleted.`,
        confirmLabel: row.standalone ? 'Delete' : 'Remove'
    });
    if (!confirmed) return;

    const date = dailyPlanState.date;
    editDailyPlanRows(items => {
        const index = items.findIndex(x => dailyPlanItemKey(x) === key);
        if (index !== -1) items.splice(index, 1);
    });

    dailyPlanState.saving = true;
    renderDailyPlanTable();
    try {
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.update', date), 'PUT', {
            save_only: true,
            items: dailyPlanPayloadItems(dailyPlanRows()),
        });
        if (dailyPlanState.date !== date) return;
        applySavedDailyPlan(body.data);
        showToast(row.standalone ? `Deleted ${name}` : `Removed ${name} from the plan`);
    } catch (err) {
        showToast(err.message || 'Could not remove it. It is still in the saved plan.');
    } finally {
        dailyPlanState.saving = false;
        renderDailyPlanTable();
    }
};

/**
 * Change the plan's rows and save them straight away, without posting to Telegram, so the change
 * is still there after a refresh. If saving fails the rows go back to how they were.
 */
async function persistDailyPlanChange(change) {
    const date = dailyPlanState.date;
    const before = { items: dailyPlanState.items, dirty: dailyPlanState.dirty };
    editDailyPlanRows(change);
    try {
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.update', date), 'PUT', {
            save_only: true,
            items: dailyPlanPayloadItems(dailyPlanRows()),
        });
        if (dailyPlanState.date === date) applySavedDailyPlan(body.data);
    } catch (err) {
        Object.assign(dailyPlanState, before);
        renderDailyPlanTable();
        throw err;
    }
}

/** The row being edited in the Add new plan drawer, or null when a new plan is being added. */
let dailyPlanEditingKey = null;

function setDailyPlanDrawerField(id, value) {
    const field = document.getElementById(id);
    if (field) field.value = value ?? '';
}

/** Put the Add new plan drawer into "add" or "edit" wording and fill it from a plan (or blank it). */
function fillDailyPlanDrawer(row) {
    const plan = row?.item?.plan || {};
    dailyPlanEditingKey = row ? row.key : null;
    AxisDrawer.configure('modal-daily-plan-add', row
        ? { title: 'Edit plan', description: 'Change this plan. It is saved when you save the Daily Plan.', submitLabel: 'Save changes' }
        : { title: 'Add new plan', description: 'Describe the work and the product it belongs to.', submitLabel: 'Add new plan' });

    // An edited plan keeps the greeting it was saved with; a new one starts with the usual recipient.
    const savedGreeting = (plan.telegramMessage || '').split('\n')[0].trim();
    setDailyPlanDrawerField('dp-new-recipient', /^dear /i.test(savedGreeting) ? savedGreeting : 'Dear Bong please check activity plan:');
    setDailyPlanDrawerField('dp-new-title', plan.title || '');
    setDailyPlanDrawerField('dp-new-tg', plan.telegramMessage || '');
    document.getElementById('dp-new-tg').dataset.manual = plan.telegramMessage ? '1' : '';
    // The description holds the other tasks, one "* task" line each. Older plans also had the name as the first line.
    const otherTasks = (plan.description || '').split('\n')
        .map(line => line.trim().replace(/^[*\-]\s*/, ''))
        .filter(Boolean)
        .filter((line, index) => !(index === 0 && line === (plan.title || '').trim()));
    const otherBody = document.getElementById('dp-new-other-body');
    if (otherBody) otherBody.innerHTML = '';
    otherTasks.forEach(addDailyPlanOtherTask);
    syncDailyPlanOtherTask();
    document.getElementById('dp-new-task-picker')?.classList.add('hidden');
    dailyPlanDrawerTasks = (plan.tasks || []).map(task => ({ ...task }));
    renderDailyPlanDrawerTasks();
    dailyPlanExtraPlans = [];
    renderDailyPlanExtraPlans();
    document.getElementById('dp-more-plans-wrap')?.classList.toggle('hidden', row !== null);
    setDailyPlanDrawerField('dp-new-product', plan.productId ?? '');
    setDailyPlanDrawerField('dp-new-date', plan.startDate || dailyPlanState.date || todayIsoDate());

    // People: every active member; an edited plan keeps its person, a new one starts on whoever adds it.
    const peopleSelect = document.getElementById('dp-new-user');
    if (peopleSelect) {
        peopleSelect.innerHTML = '<option value="">No one</option>'
            + teamMembers.filter(member => member.active !== false)
                .map(member => `<option value="${member.id}">${escapeHtml(member.name)}</option>`).join('');
        // Members can only plan for themselves.
        if (!canManageTasks) peopleSelect.innerHTML = `<option value="${AXIS_BOOT.currentUserId}">${escapeHtml(employeeName(AXIS_BOOT.currentUserId) || 'Me')}</option>`;
        const wantedUser = String(row ? (row.userId ?? '') : (AXIS_BOOT.currentUserId ?? ''));
        peopleSelect.value = wantedUser;
        if (peopleSelect.value !== wantedUser) peopleSelect.value = '';
    }

    // Departments come from the team data; a new plan starts on the signed-in member's own, an edited one on the department in its message.
    const departmentSelect = document.getElementById('dp-new-department');
    if (departmentSelect) {
        departmentSelect.innerHTML = '<option value="">No department</option>'
            + departments.filter(department => department.isActive !== false)
                .map(department => `<option value="${escapeHtml(department.name)}">${escapeHtml(department.name)}</option>`).join('');
        const savedDepartment = ((plan.telegramMessage || '').match(/^Department: (.+)$/m) || (plan.telegramMessage || '').match(/^(.+?)[ \t]+team on[ \t]+\S.*$/mi) || [])[1]?.trim();
        const wantedDepartment = row ? (savedDepartment || '') : (currentUser?.departmentName || currentUser?.department || '');
        departmentSelect.value = wantedDepartment;
        if (departmentSelect.value !== wantedDepartment) departmentSelect.value = '';
    }
    // A new plan's message starts from the fields (greeting, department, date, person) and follows them as they change.
    syncDailyPlanTelegram();
}

/** Other task: the + button needs a plan name first; the table shows only while it has rows. */
window.syncDailyPlanOtherTask = function() {
    const addButton = document.getElementById('dp-new-other-toggle');
    if (!addButton) return;
    addButton.disabled = document.getElementById('dp-new-title')?.value.trim() === '';
    const addPlan = document.getElementById('dp-add-plan-btn');
    if (addPlan) addPlan.disabled = addButton.disabled;
    renumberDailyPlanOtherTasks();
};

function renumberDailyPlanOtherTasks() {
    const rows = document.querySelectorAll('#dp-new-other-body tr');
    rows.forEach((row, index) => {
        row.querySelector('[data-other-number]').textContent = index + 1;
    });
    document.getElementById('dp-new-other-table')?.classList.toggle('hidden', rows.length === 0);
}

/** The real tasks added to the plan in the open drawer: { id, name, productName, status }. */
let dailyPlanDrawerTasks = [];

/**
 * Tasks the plan can pick from: the tasks of the person chosen under People (the signed-in user when nobody is),
 * narrowed to the chosen product when there is one. Finished tasks and ones already added are left out.
 */
function dailyPlanPickableTasks() {
    const productId = Number(document.getElementById('dp-new-product')?.value) || null;
    const personId = Number(document.getElementById('dp-new-user')?.value) || AXIS_BOOT.currentUserId || null;
    const picked = new Set(dailyPlanDrawerTasks.map(task => task.id));
    return projects.flatMap(product => (product.tasks || [])
        .filter(task => task.employeeId === personId && task.status !== 'Finished' && !picked.has(task.id) && (!productId || product.id === productId))
        .map(task => ({ task, product })));
}

/**
 * Refill the picker: the Main task list holds the main tasks the person's tasks belong to; the Task list holds the
 * tasks of the chosen main task. `keepMain` keeps the main task already chosen (when it is still on offer).
 */
window.refreshDailyPlanTaskPicker = function(keepMain = false) {
    const mainSelect = document.getElementById('dp-new-task-main');
    const select = document.getElementById('dp-new-task-pick');
    if (!select || !mainSelect) return;
    const choices = dailyPlanPickableTasks();
    const mainIds = [...new Set(choices.map(({ task }) => task.mainTaskId ?? 'none'))];
    const mainName = id => (id === 'none' ? 'No main task' : (mainTasks.find(mt => mt.id === id)?.name || 'Main task'));
    const previous = keepMain ? mainSelect.value : '';
    mainSelect.innerHTML = '<option value="">' + (mainIds.length > 1 ? 'All main tasks' : (mainIds.length ? mainName(mainIds[0]) : 'No main tasks')) + '</option>'
        + (mainIds.length > 1 ? mainIds.map(id => `<option value="${id}">${escapeHtml(mainName(id))}</option>`).join('') : '');
    mainSelect.value = mainIds.map(String).includes(previous) ? previous : '';
    const shown = choices.filter(({ task }) => !mainSelect.value || String(task.mainTaskId ?? 'none') === mainSelect.value);
    select.innerHTML = '<option value="">' + (shown.length ? 'Choose a task…' : 'No tasks for this person') + '</option>'
        + shown.map(({ task, product }) => `<option value="${task.id}">${escapeHtml(task.name)} · ${escapeHtml(product.name)}</option>`).join('');
    select.value = '';
};

/** Each task added to the plan as a block: its name, and its own sub tasks beneath it. */
function renderDailyPlanDrawerTasks() {
    const list = document.getElementById('dp-new-tasks-list');
    if (!list) return;
    list.innerHTML = dailyPlanDrawerTasks.map(task => `
        <div class="overflow-hidden rounded-xl border border-white/[0.08]" data-task-sub="${task.id}">
            <div class="flex items-start justify-between gap-3 px-3 py-2 bg-white/[0.03]">
                <div class="min-w-0">
                    <span class="block text-sm text-slate-100">${escapeHtml(task.name)}</span>
                    <span class="block text-[11px] text-slate-400">${escapeHtml([task.productName, task.status].filter(Boolean).join(' · '))}</span>
                </div>
                <button type="button" class="shrink-0 text-slate-500 hover:text-rose-300" title="Remove" aria-label="Remove ${escapeHtml(task.name)}" onclick="removeDailyPlanDrawerTask(${task.id})"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="divide-y divide-white/[0.06]">
                ${(task.subTasks || []).map((text, index) => `
                <div class="flex items-center gap-2 px-3 py-1.5">
                    <span class="w-5 shrink-0 text-xs text-slate-500">${index + 1}</span>
                    <input type="text" maxlength="500" placeholder="Sub task" aria-label="Sub task of ${escapeHtml(task.name)}" value="${escapeHtml(text)}" class="axis-input min-w-0 flex-1" style="height:36px"
                           oninput="setDailyPlanTaskSubTask(${task.id}, ${index}, this.value)">
                    <button type="button" class="shrink-0 text-slate-500 hover:text-rose-300" title="Remove" aria-label="Remove this sub task" onclick="removeDailyPlanTaskSubTask(${task.id}, ${index})"><i class="fa-solid fa-xmark"></i></button>
                </div>`).join('')}
                <button type="button" onclick="addDailyPlanTaskSubTask(${task.id})" class="flex w-full items-center gap-2 px-3 py-2 text-xs font-medium text-sky-300 hover:bg-sky-500/10">
                    <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>Add sub task
                </button>
            </div>
        </div>`).join('');
}

window.addDailyPlanTaskSubTask = function(taskId) {
    const task = dailyPlanDrawerTasks.find(t => t.id === taskId);
    if (!task) return;
    task.subTasks = [...(task.subTasks || []), ''];
    renderDailyPlanDrawerTasks();
    const inputs = document.querySelectorAll(`[data-task-sub="${taskId}"] input`);
    inputs[inputs.length - 1]?.focus();
};

window.setDailyPlanTaskSubTask = function(taskId, index, value) {
    const task = dailyPlanDrawerTasks.find(t => t.id === taskId);
    if (!task || !task.subTasks) return;
    task.subTasks[index] = value;
    syncDailyPlanTelegram();
};

window.removeDailyPlanTaskSubTask = function(taskId, index) {
    const task = dailyPlanDrawerTasks.find(t => t.id === taskId);
    if (!task) return;
    task.subTasks = (task.subTasks || []).filter((_, i) => i !== index);
    renderDailyPlanDrawerTasks();
    syncDailyPlanTelegram();
};

window.toggleDailyPlanTaskPicker = function() {
    const wrap = document.getElementById('dp-new-task-picker');
    if (!wrap) return;
    const opening = wrap.classList.contains('hidden');
    wrap.classList.toggle('hidden', !opening);
    if (opening) refreshDailyPlanTaskPicker();
};

/** A picked task is added to the plan; it also fills in the product when none is chosen. */
window.pickDailyPlanTask = function(taskId) {
    if (!taskId) return;
    const { p, t } = findTaskWithModule(Number(taskId));
    if (!t || dailyPlanDrawerTasks.some(task => task.id === t.id)) return;
    dailyPlanDrawerTasks.push({ id: t.id, name: t.name, productName: p.name, status: t.status, subTasks: [] });
    const productSelect = document.getElementById('dp-new-product');
    if (productSelect && !productSelect.value) productSelect.value = String(p.id);
    document.getElementById('dp-new-task-picker')?.classList.add('hidden');
    renderDailyPlanDrawerTasks();
    syncDailyPlanTelegram();
};

window.removeDailyPlanDrawerTask = function(taskId) {
    dailyPlanDrawerTasks = dailyPlanDrawerTasks.filter(task => task.id !== taskId);
    renderDailyPlanDrawerTasks();
    refreshDailyPlanTaskPicker();
    syncDailyPlanTelegram();
};

/** Add one empty row (or one with the given text) to the Other task table. */
window.addDailyPlanOtherTask = function(text) {
    const body = document.getElementById('dp-new-other-body');
    if (!body) return;
    const row = document.createElement('tr');
    row.innerHTML = `
        <td class="px-3 py-1.5 text-xs text-slate-500" data-other-number></td>
        <td class="px-3 py-1.5"><input type="text" maxlength="500" placeholder="Sub task" aria-label="Sub task" class="axis-input w-full" style="height:36px"></td>
        <td class="px-3 py-1.5 text-right">
            <button type="button" class="text-slate-500 hover:text-rose-300" title="Remove" aria-label="Remove this task"><i class="fa-solid fa-xmark"></i></button>
        </td>`;
    row.querySelector('input').value = typeof text === 'string' ? text : '';
    row.querySelector('input').addEventListener('input', syncDailyPlanTelegram);
    row.querySelector('button').addEventListener('click', () => {
        row.remove();
        renumberDailyPlanOtherTasks();
        syncDailyPlanTelegram();
    });
    body.appendChild(row);
    renumberDailyPlanOtherTasks();
    if (typeof text !== 'string') row.querySelector('input').focus();
};

/** The text of the chosen option in a select, or '' when nothing is chosen. */
function dailyPlanSelectedLabel(id) {
    const select = document.getElementById(id);
    return select && select.value ? select.options[select.selectedIndex].text.trim() : '';
}

/** 2026-12-09 → 09-Dec-2026, the date format of the Telegram report. */
function formatDailyPlanReportDate(iso) {
    const [year, month, day] = String(iso || '').split('-');
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    return months[Number(month) - 1] ? `${day}-${months[Number(month) - 1]}-${year}` : '';
}

/**
 * The Telegram message written from the form, laid out like the report: greeting, "Department team on date",
 * then the person, "• Product : Plan name" and the sub tasks as "- ".
 */
function buildDailyPlanTelegramMessage(onlyPlan = null) {
    const product = dailyPlanSelectedLabel('dp-new-product').replace(/\s*\([^)]*\)\s*$/, '');
    const department = dailyPlanSelectedLabel('dp-new-department');
    const person = dailyPlanSelectedLabel('dp-new-user');
    const date = formatDailyPlanReportDate(document.getElementById('dp-new-date')?.value || dailyPlanState.date);
    const recipient = document.getElementById('dp-new-recipient')?.value.trim() || '';
    const header = [recipient, [department ? department + ' team' : 'Team', date && 'on ' + date].filter(Boolean).join(' ')].filter(Boolean);
    const plans = onlyPlan ? [onlyPlan] : dailyPlanDrawerPlans();
    const lines = plans.flatMap((plan, index) => [
        (plan.title || product) && `• ${product ? product + ' : ' : ''}${plan.title}`,
        ...plan.subTasks.map(task => `  - ${task}`),
        ...(index === 0 ? dailyPlanDrawerTasks.flatMap(task => [`  - ${task.name}`, ...(task.subTasks || []).map(text => text.trim()).filter(Boolean).map(text => `    - ${text}`)]) : []),
    ]);
    const body = [person && `1. ${person}`, ...lines].filter(Boolean);
    return [header.join('\n'), body.join('\n')].filter(Boolean).join('\n\n');
}

/** Every plan in the drawer: the first (name + sub tasks) then the extra ones: [{ title, subTasks[] }]. */
function dailyPlanDrawerPlans() {
    const first = {
        title: document.getElementById('dp-new-title')?.value.trim() || '',
        subTasks: [...document.querySelectorAll('#dp-new-other-body input')].map(input => input.value.trim()).filter(Boolean),
    };
    const extra = dailyPlanExtraPlans.map(plan => ({
        title: plan.title.trim(),
        subTasks: plan.subTasks.split('\n').map(line => line.trim().replace(/^[*\-]\s*/, '')).filter(Boolean),
    })).filter(plan => plan.title);
    return [first, ...extra];
}

/** Further plans of the same person, added under the first: { title, subTasks (one per line) }. */
let dailyPlanExtraPlans = [];

function renderDailyPlanExtraPlans() {
    const box = document.getElementById('dp-more-plans');
    if (!box) return;
    box.innerHTML = dailyPlanExtraPlans.map((plan, index) => `
        <div class="rounded-xl border border-white/[0.08] p-3 space-y-2">
            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold text-slate-400 shrink-0">Plan ${index + 2}</span>
                <input type="text" maxlength="255" placeholder="Plan name" aria-label="Plan ${index + 2} name" value="${escapeHtml(plan.title)}" class="axis-input min-w-0 flex-1" style="height:36px"
                       oninput="setDailyPlanExtraPlan(${index}, 'title', this.value)">
                <button type="button" class="shrink-0 text-slate-500 hover:text-rose-300" title="Remove this plan" aria-label="Remove plan ${index + 2}" onclick="removeDailyPlanExtraPlan(${index})"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <textarea rows="3" maxlength="2000" placeholder="Sub tasks, one per line (optional)" aria-label="Sub tasks of plan ${index + 2}" class="axis-input w-full text-sm"
                      oninput="setDailyPlanExtraPlan(${index}, 'subTasks', this.value)">${escapeHtml(plan.subTasks)}</textarea>
        </div>`).join('');
}

window.addDailyPlanExtraPlan = function() {
    dailyPlanExtraPlans.push({ title: '', subTasks: '' });
    renderDailyPlanExtraPlans();
    const inputs = document.querySelectorAll('#dp-more-plans input');
    inputs[inputs.length - 1]?.focus();
};

window.setDailyPlanExtraPlan = function(index, field, value) {
    if (dailyPlanExtraPlans[index]) dailyPlanExtraPlans[index][field] = value;
    syncDailyPlanTelegram();
};

window.removeDailyPlanExtraPlan = function(index) {
    dailyPlanExtraPlans.splice(index, 1);
    renderDailyPlanExtraPlans();
    syncDailyPlanTelegram();
};

/**
 * Keep the Telegram message in step with the form until it is edited by hand.
 * Clearing the box hands control back to the form.
 */
window.syncDailyPlanTelegram = function() {
    const box = document.getElementById('dp-new-tg');
    if (!box || box.dataset.manual === '1') return;
    box.value = buildDailyPlanTelegramMessage();
};

window.markDailyPlanTelegramEdited = function(box) {
    box.dataset.manual = box.value.trim() === '' ? '' : '1';
    if (!box.dataset.manual) syncDailyPlanTelegram();
};

/** The people chosen in the Add plan drawer of the Team Plan page. */
let teamPlanPeople = [];

function renderTeamPlanPeople() {
    const list = document.getElementById('team-plan-people-list');
    if (!list) return;
    list.innerHTML = teamPlanPeople.map(id => `
        <li class="flex items-center justify-between gap-3 px-3 py-2">
            <span class="text-slate-100">${escapeHtml(employeeName(id) || 'Unknown')}</span>
            <button type="button" class="text-slate-500 hover:text-rose-300" title="Remove" aria-label="Remove ${escapeHtml(employeeName(id) || 'person')}" onclick="removeTeamPlanPerson(${id})"><i class="fa-solid fa-xmark"></i></button>
        </li>`).join('');
    list.classList.toggle('hidden', teamPlanPeople.length === 0);
}

function refreshTeamPlanPeoplePicker() {
    const select = document.getElementById('team-plan-people-pick');
    if (!select) return;
    const choices = teamMembers.filter(member => member.active !== false && !teamPlanPeople.includes(member.id));
    select.innerHTML = '<option value="">' + (choices.length ? 'Choose a person…' : 'Everyone is added') + '</option>'
        + choices.map(member => `<option value="${member.id}">${escapeHtml(member.name)}</option>`).join('');
    select.value = '';
}

window.toggleTeamPlanPeoplePicker = function() {
    const wrap = document.getElementById('team-plan-people-picker');
    if (!wrap) return;
    const opening = wrap.classList.contains('hidden');
    wrap.classList.toggle('hidden', !opening);
    if (opening) refreshTeamPlanPeoplePicker();
};

window.pickTeamPlanPerson = function(id) {
    const personId = Number(id);
    if (!personId || teamPlanPeople.includes(personId)) return;
    teamPlanPeople.push(personId);
    document.getElementById('team-plan-people-picker')?.classList.add('hidden');
    renderTeamPlanPeople();
    renderTeamPlanDrawerPlans();
};

window.removeTeamPlanPerson = function(id) {
    teamPlanPeople = teamPlanPeople.filter(personId => personId !== id);
    renderTeamPlanPeople();
    renderTeamPlanDrawerPlans();
};

/** The Add plan drawer's own date and the saved plans of that date: { date, items, loading }. */
const teamPlanDrawer = { date: null, items: [], loading: false };

/** The chosen people's saved plans on the drawer's date. Warns when there is nothing to use. */
function teamPlanChosenItems() {
    const items = teamPlanDrawer.items.filter(item => teamPlanPeople.includes(item.userId));
    if (!teamPlanPeople.length || !items.length) {
        showToast(teamPlanPeople.length ? 'None of these people have a saved plan on this date.' : 'Add at least one person.');
        return null;
    }
    return items;
}

/** The plans of every chosen person on the chosen date, person by person. */
function renderTeamPlanDrawerPlans() {
    const box = document.getElementById('team-plan-plans');
    if (!box) return;
    if (teamPlanDrawer.loading) {
        box.innerHTML = '<p class="text-slate-400">Loading…</p>';
        return;
    }
    if (!teamPlanPeople.length) {
        box.innerHTML = '<p class="text-slate-400">Add people to see the plans they saved on this date.</p>';
        return;
    }
    box.innerHTML = teamPlanPeople.map(id => {
        const plans = teamPlanDrawer.items.filter(item => item.userId === id);
        return `
            <div class="py-2">
                <p class="font-semibold text-slate-100">${escapeHtml(employeeName(id) || 'Unknown')}</p>
                ${plans.length ? `<ul class="mt-1 space-y-1">${plans.map(item => `
                    <li class="text-slate-200">${item.productName ? `<span class="text-slate-400">${escapeHtml(item.productName)} : </span>` : ''}${escapeHtml(item.plan.title)}
                        ${(item.tasks || []).map(t => `<span class="block text-xs text-sky-300">${escapeHtml(t.name)}</span>`).join('')}</li>`).join('')}</ul>`
                    : '<p class="mt-1 text-xs text-slate-500">No plan saved on this date.</p>'}
            </div>`;
    }).join('');
}

/** Load the saved plans of the drawer's date. */
window.setTeamPlanDate = async function(date) {
    const year = Number(String(date || '').slice(0, 4));
    if (!date || year < 1900) return;
    teamPlanDrawer.date = date;
    teamPlanDrawer.loading = true;
    renderTeamPlanDrawerPlans();
    try {
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.show', date), 'GET');
        if (teamPlanDrawer.date === date) teamPlanDrawer.items = body?.data?.items || [];
    } catch (err) {
        if (teamPlanDrawer.date === date) {
            teamPlanDrawer.items = [];
            showToast('Could not load the plans for this date.', 'error');
        }
    } finally {
        if (teamPlanDrawer.date === date) {
            teamPlanDrawer.loading = false;
            renderTeamPlanDrawerPlans();
        }
    }
};

/** Preview: the group message for the chosen people's plans on the drawer's date, editable and sendable in the preview drawer. */
window.previewTeamPlan = async function() {
    if (!canManageTasks) return;
    const items = teamPlanChosenItems();
    if (!items) return;
    const ids = items.map(item => item.id);
    try {
        document.getElementById('dp-preview-text').value = await fetchDailyPlanTeamText(ids, teamPlanDrawer.date);
    } catch (err) {
        showToast(err.message || 'Could not build the message.');
        return;
    }
    dailyPlanState.previewIds = ids;
    dailyPlanState.previewDate = teamPlanDrawer.date;
    AxisDrawer.open('modal-daily-plan-preview');
    requestAnimationFrame(fitDailyPlanPreview);
    setTimeout(fitDailyPlanPreview, 320);
};

/** Save: add the chosen people's saved plans to the team list of the drawer's date, then show that date on the Team Plan page. */
window.saveTeamPlan = async function() {
    if (!canManageTasks) return;
    const items = teamPlanChosenItems();
    if (!items) return;
    const date = teamPlanDrawer.date;
    try {
        await AxisAPI.request(AxisAPI.url('daily-plans.team.add', date), 'POST', { item_ids: items.map(item => item.id) });
    } catch (err) {
        showToast(err.message || 'Could not add them to the team list.');
        return;
    }
    closeModal('modal-team-plan-add');
    showToast(`Added ${items.length} plan${items.length === 1 ? '' : 's'} to the team list`);
    if (date === dailyPlanState.date) {
        loadDailyPlan(date);
    } else {
        pendingDailyPlanDate = date;
        renderDailyPlan();
    }
};

/** Send to Telegram: after a confirmation, post the chosen people's plans of the drawer's date to the group. */
window.sendTeamPlan = async function() {
    if (!canManageTasks) return;
    if (!telegramConfigured) return showToast("Telegram isn't set up yet.");
    const items = teamPlanChosenItems();
    if (!items) return;
    const date = teamPlanDrawer.date;
    const confirmed = await AxisDrawer.confirm({
        title: 'Send to the Telegram group?',
        breadcrumb: 'Team Plan',
        message: `${items.length} plan${items.length === 1 ? '' : 's'} from ${new Set(items.map(item => item.userId)).size} people for ${shortDate(date)} will be posted to the group.`,
        confirmLabel: 'Send',
    });
    if (!confirmed) return;
    try {
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.send', date), 'POST', { scope: 'report', item_ids: items.map(item => item.id) });
        if (dailyPlanState.date === date) {
            applySavedDailyPlan(body.data);
            renderDailyPlanTable();
        }
        closeModal('modal-team-plan-add');
        showToast('Sending to Telegram…');
    } catch (err) {
        showToast(err.message || 'Could not send the plan.');
    }
};

/** Add plan on the Team Plan page: its own drawer, the people part and the Preview / Save / Send buttons. */
window.openTeamPlanAdd = function() {
    if (!canPlanOwn || dailyPlanState.loading) return;
    teamPlanPeople = [];
    renderTeamPlanPeople();
    document.getElementById('team-plan-people-picker')?.classList.add('hidden');
    const dateField = document.getElementById('team-plan-date-filter');
    if (dateField) dateField.value = dailyPlanState.date || todayIsoDate();
    setTeamPlanDate(dateField?.value);
    ['team-plan-preview-btn', 'team-plan-save-btn', 'team-plan-send-btn'].forEach(id => document.getElementById(id)?.classList.toggle('hidden', !canManageTasks));
    openModal('modal-team-plan-add');
};

/**
 * A plan's department lives in its Telegram message ("<Department> team on <date>"). When the message was edited by hand
 * or saved earlier, changing the department rewrites just that line so the list and the group message follow it.
 */
window.changeDailyPlanDepartment = function() {
    const box = document.getElementById('dp-new-tg');
    if (!box) return;
    if (box.dataset.manual !== '1') {
        syncDailyPlanTelegram();
        return;
    }
    const department = dailyPlanSelectedLabel('dp-new-department');
    const label = department ? `${department} team` : 'Team';
    let found = false;
    const lines = box.value.split('\n').map(line => {
        if (/^Department:/i.test(line)) {
            found = true;
            return `Department: ${department}`;
        }
        const match = line.match(/^(?:.+?[ \t]+)?team on[ \t]+(\S.*)$/i);
        if (match) {
            found = true;
            return `${label} on ${match[1]}`;
        }
        return line;
    });
    if (found) {
        box.value = lines.join('\n');
    } else {
        box.dataset.manual = '';
        syncDailyPlanTelegram();
    }
};

/** Choosing a person fills in their department (still changeable), then refreshes what depends on the person. */
window.pickDailyPlanPerson = function() {
    const member = teamMembers.find(m => m.id === Number(document.getElementById('dp-new-user')?.value));
    const department = document.getElementById('dp-new-department');
    if (member && department) {
        const wanted = member.departmentName || member.department || '';
        department.value = wanted;
        if (department.value !== wanted) department.value = '';
        department.dispatchEvent(new Event('change', { bubbles: true }));
    }
    syncDailyPlanTelegram();
    refreshDailyPlanTaskPicker();
};

window.openDailyPlanAdd = function() {
    if (!canPlanOwn || dailyPlanState.loading) return;
    fillDailyPlanDrawer(null);
    openModal('modal-daily-plan-add');
};

/** Edit from the Actions column: the plan opens in the plan drawer. */
window.editDailyPlanRow = function(key) {
    if (!canPlanOwn || dailyPlanState.loading) return;
    const row = dailyPlanRows().find(r => r.key === key);
    if (!row || !canEditPlanRowOf(row.userId)) return;
    fillDailyPlanDrawer(row);
    openModal('modal-daily-plan-add');
};

/** Open a Daily Plan row's details (clicking the row). */
window.openDailyPlanRowDetail = function(key) {
    const row = dailyPlanRows().find(r => r.key === key);
    if (!row || dailyPlanState.loading) return;
    fillDailyPlanDetail(row);
    AxisDrawer.open('modal-daily-plan-detail');
};

/** The plan whose details are open, so Edit and Preview in the drawer know which one. */
let dailyPlanDetailKey = null;

/** Fill the read-only plan details drawer from a Daily Plan row. */
function fillDailyPlanDetail(row) {
    dailyPlanDetailKey = row.key;
    const drawer = document.getElementById('modal-daily-plan-detail');
    const set = (name, value) => { const el = drawer.querySelector(`[data-dp-detail="${name}"]`); if (el) el.textContent = value || '—'; };
    const plan = row.item.plan || {};
    const subTasks = dailyPlanOtherTasks(row.task);
    set('title', row.task.name);
    set('date', formatDailyPlanReportDate(dailyPlanState.date) ? 'Plan for ' + formatDailyPlanReportDate(dailyPlanState.date) : '');
    set('product', row.product?.name || row.task.productName);
    set('department', dailyPlanPlanDepartment(row.item));
    set('person', row.userId ? employeeName(row.userId) : '');
    set('subTaskCount', subTasks.length ? String(subTasks.length) : '');
    set('taskCount', (row.task.linkedTasks || []).length ? String(row.task.linkedTasks.length) : '');
    const taskList = drawer.querySelector('[data-dp-detail="tasks"]');
    if (taskList) {
        taskList.innerHTML = (row.task.linkedTasks || []).length
            ? row.task.linkedTasks.map(t => `<li class="flex items-start justify-between gap-3"><span class="min-w-0">${escapeHtml(t.name)}${t.productName ? `<span class="block text-[11px] text-slate-400">${escapeHtml(t.productName)}</span>` : ''}${(t.subTasks || []).map(text => `<span class="block text-xs text-slate-400">- ${escapeHtml(text)}</span>`).join('')}</span><span class="shrink-0 text-xs text-slate-400">${escapeHtml(t.status || '')}</span></li>`).join('')
            : '<li class="text-slate-500">No tasks</li>';
    }
    const list = drawer.querySelector('[data-dp-detail="subTasks"]');
    list.innerHTML = subTasks.length
        ? subTasks.map(text => `<li class="flex gap-2"><span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-slate-400" aria-hidden="true"></span><span class="min-w-0">${escapeHtml(text)}</span></li>`).join('')
        : '<li class="text-slate-500">No sub tasks</li>';
}

/** Edit button of the details drawer: close it and open the plan in the edit drawer. */
window.editDailyPlanFromDetail = function() {
    const key = dailyPlanDetailKey;
    AxisDrawer.close('modal-daily-plan-detail');
    if (key !== null) editDailyPlanRow(key);
};

/**
 * Add new plan / Save changes: a plan that lives only in the Daily Plan (no product, not a task).
 * Nothing is sent to the server here; it is saved with the rest of the plan.
 */
window.submitDailyPlanAdd = function(e) {
    if (!canPlanOwn) return;
    e?.preventDefault();
    const title = document.getElementById('dp-new-title').value.trim();

    if (!title) {
        AxisDrawer.showErrors('modal-daily-plan-add', { title: ['Enter the plan name first.'] });
        return;
    }

    const otherTasks = [...document.querySelectorAll('#dp-new-other-body input')].map(input => input.value.trim()).filter(Boolean);
    const description = otherTasks.map(task => `*${task}`).join('\n');

    const planDate = document.getElementById('dp-new-date')?.value || dailyPlanState.date || todayIsoDate();
    const editingRow = dailyPlanEditingKey ? dailyPlanRows().find(r => r.key === dailyPlanEditingKey) : null;
    const existingPlan = editingRow?.item.plan || {};
    const userId = Number(document.getElementById('dp-new-user')?.value) || null;
    const plan = {
        productId: Number(document.getElementById('dp-new-product')?.value) || null,
        title: title.slice(0, 255),
        description,
        telegramMessage: document.getElementById('dp-new-tg').value.trim() || null,
        assignedById: existingPlan.assignedById ?? null,
        // The drawer no longer asks for dates or hours: an edited plan keeps its own, a new one sits on the plan's date.
        startDate: planDate,
        deadline: planDate,
        estHours: existingPlan.estHours ?? null,
        tasks: dailyPlanDrawerTasks.map(task => ({ ...task, subTasks: (task.subTasks || []).map(text => text.trim()).filter(Boolean) })),
    };

    // More than one plan: the first keeps the drawer's tasks, each further plan is its own row with its own message.
    const morePlans = dailyPlanEditingKey ? [] : dailyPlanDrawerPlans().slice(1);
    if (morePlans.length) {
        const manual = document.getElementById('dp-new-tg').dataset.manual === '1';
        plan.telegramMessage = manual ? plan.telegramMessage : buildDailyPlanTelegramMessage(dailyPlanDrawerPlans()[0]);
    }

    AxisDrawer.submit('modal-daily-plan-add', async () => {
        const editingKey = dailyPlanEditingKey;
        await persistDailyPlanChange(items => {
            const existing = editingKey ? items.find(x => dailyPlanItemKey(x) === editingKey) : null;
            if (existing) {
                existing.plan = plan;
                existing.userId = userId;
            } else {
                items.push({ taskId: null, key: newDailyPlanKey(), userId, plan });
                morePlans.forEach(extra => items.push({
                    taskId: null,
                    key: newDailyPlanKey(),
                    userId,
                    plan: {
                        ...plan,
                        title: extra.title.slice(0, 255),
                        description: extra.subTasks.map(task => `*${task}`).join('\n'),
                        telegramMessage: buildDailyPlanTelegramMessage(extra),
                        tasks: [],
                    },
                }));
            }
        });
        dailyPlanEditingKey = null;
        closeModal('modal-daily-plan-add');
        refreshWorkspaceAfterChange();
        showToast(editingKey ? 'Plan updated' : morePlans.length ? `${morePlans.length + 1} plans added` : 'Plan added');
    });
};

window.saveDailyPlan = async function() {
    if (!canPlanOwn || dailyPlanState.saving) return;
    const date = dailyPlanState.date;
    const rows = dailyPlanRows();
    if (!rows.length) {
        showToast('Add at least one plan.');
        return;
    }

    dailyPlanState.saving = true;
    renderDailyPlanTable();
    try {
        // Saving only stores the plan. The group message is sent from the Team Plan page.
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.update', date), 'PUT', {
            scope: 'report',
            save_only: true,
            items: dailyPlanPayloadItems(rows),
        });
        if (dailyPlanState.date !== date) return;
        applySavedDailyPlan(body.data);
        showToast('Plan saved');
    } catch (err) {
        showToast(err.message || 'Could not save the plan.');
    } finally {
        dailyPlanState.saving = false;
        renderDailyPlanTable();
    }
};

/** The textarea grows with its text, so the whole message is visible without an inner scrollbar. */
window.fitDailyPlanPreview = function() {
    const box = document.getElementById('dp-preview-text');
    if (!box) return;
    box.style.height = 'auto';
    box.style.height = `${box.scrollHeight + 2}px`;
};

/** Saved plans ticked on the Team Plan page. Everything starts ticked; `teamUnticked` holds the ones switched off. */
const dailyPlanTeam = { unticked: new Set(), department: 'all' };

/** The plans on the Team Plan list: the saved plans that were added through Add plan. */
function dailyPlanTeamItems() {
    return (dailyPlanState.saved?.items || []).filter(item => item.inTeam);
}

/** The department a saved plan belongs to: the one it names itself, else its person's. */
function dailyPlanTeamDepartmentOf(item) {
    const member = teamMembers.find(m => m.id === Number(item.userId));
    return dailyPlanPlanDepartment(item) || member?.departmentName || 'Other';
}

/** The saved plans the Team Plan page shows: all of them, or only the chosen department's. */
function dailyPlanTeamVisibleItems() {
    const items = dailyPlanTeamItems();
    return dailyPlanTeam.department === 'all' ? items : items.filter(item => dailyPlanTeamDepartmentOf(item) === dailyPlanTeam.department);
}

/** Ticked plans among the ones shown, so a department filter sends only that department. */
function dailyPlanTeamPickedIds() {
    return dailyPlanTeamVisibleItems().map(item => item.id).filter(id => !dailyPlanTeam.unticked.has(id));
}

window.setDailyPlanTeamDepartment = function(value) {
    dailyPlanTeam.department = value || 'all';
    renderDailyPlanTeamPage();
};

/** Fill the department filter from the saved plans; keeps the choice while it is still on offer. */
function renderDailyPlanTeamFilter() {
    const select = document.getElementById('team-plan-department');
    if (!select) return;
    const names = [...new Set(dailyPlanTeamItems().map(dailyPlanTeamDepartmentOf))].sort((a, b) => a.localeCompare(b));
    if (dailyPlanTeam.department !== 'all' && !names.includes(dailyPlanTeam.department)) dailyPlanTeam.department = 'all';
    select.innerHTML = '<option value="all">All departments</option>' + names.map(name => `<option value="${escapeHtml(name)}">${escapeHtml(name)}</option>`).join('');
    select.value = dailyPlanTeam.department;
}

/** Team Plan page: everyone's saved plans, department then person, each with a tick box. Nothing here edits a plan. */
function renderDailyPlanTeam() {
    const list = document.getElementById('dp-team-list');
    if (!list) return;
    renderDailyPlanTeamFilter();
    const items = dailyPlanTeamVisibleItems();
    const departments = new Map();
    items.forEach(item => {
        const member = teamMembers.find(m => m.id === Number(item.userId));
        const department = dailyPlanTeamDepartmentOf(item);
        const person = item.assignee || member?.name || 'Unassigned';
        if (!departments.has(department)) departments.set(department, new Map());
        const people = departments.get(department);
        const key = `${item.userId ?? 'none'}`;
        if (!people.has(key)) people.set(key, { name: person, items: [] });
        people.get(key).items.push(item);
    });

    const canSend = canManageTasks;
    const tick = (checked, onchange, label) => canSend
        ? `<input type="checkbox" ${checked ? 'checked' : ''} onchange="${onchange}" class="h-4 w-4 shrink-0 rounded border-slate-500 bg-transparent accent-sky-400" aria-label="${escapeHtml(label)}">`
        : '';
    const dash = '<span class="text-slate-500">—</span>';
    const rows = [...departments].flatMap(([department, people]) => [...people.values()].flatMap(person => person.items.map(item => ({ department, person: person.name, item }))));

    list.innerHTML = dailyPlanState.loading
        ? '<p class="text-sm text-slate-400">Loading…</p>'
        : !rows.length
            ? `<p class="text-sm text-slate-400">Nothing on the team list for ${escapeHtml(shortDate(dailyPlanState.date))}. Use Add new plan to choose people and add their saved plans.</p>`
            : `<div class="overflow-x-auto"><table class="w-full min-w-[820px] ent-table text-left border-collapse">
                <thead><tr>
                    ${canSend ? '<th class="py-3 px-3 w-10"><span class="sr-only">Include</span></th>' : ''}
                    <th class="py-3 px-3">Person</th><th class="py-3 px-3">Department</th><th class="py-3 px-3">Plan</th><th class="py-3 px-3">Tasks</th><th class="py-3 px-3">Sub tasks</th>
                    ${canSend ? '<th class="py-3 px-3 text-right"><span class="sr-only">Remove</span></th>' : ''}
                </tr></thead>
                <tbody>${rows.map(({ department, person, item }) => {
                    const subs = dailyPlanOtherTasks({ name: item.plan.title, description: item.plan.description });
                    const tasks = item.tasks || [];
                    return `<tr data-plan-row class="align-top">
                        ${canSend ? `<td class="py-3 px-3">${tick(!dailyPlanTeam.unticked.has(item.id), `toggleDailyPlanTeamItem(${item.id}, this.checked)`, item.plan.title)}</td>` : ''}
                        <td class="py-3 px-3 text-sm font-semibold text-slate-100">${escapeHtml(person)}</td>
                        <td class="py-3 px-3 text-sm text-slate-300">${escapeHtml(department)}</td>
                        <td class="py-3 px-3 text-sm text-slate-200">${item.productName ? `<span class="block text-[11px] text-slate-400">${escapeHtml(item.productName)}</span>` : ''}${escapeHtml(item.plan.title)}</td>
                        <td class="py-3 px-3 text-sm">${tasks.length ? tasks.map(t => `<span class="block text-sky-300">${escapeHtml(t.name)}</span>${(t.subTasks || []).map(text => `<span class="block pl-3 text-xs text-slate-400">- ${escapeHtml(text)}</span>`).join('')}`).join('') : dash}</td>
                        <td class="py-3 px-3 text-sm text-slate-400">${subs.length ? subs.map(line => `<span class="block">- ${escapeHtml(line)}</span>`).join('') : dash}</td>
                        ${canSend ? `<td class="py-3 px-3 text-right"><button type="button" onclick="removeFromTeamPlan(${item.id})" class="p-1.5 rounded-lg text-rose-400 hover:text-rose-200 text-xs transition-colors" title="Take off the team list" aria-label="Take ${escapeHtml(item.plan.title)} off the team list"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></td>` : ''}
                    </tr>`;
                }).join('')}</tbody></table></div>`;

    const picked = dailyPlanTeamPickedIds().length;
    const banner = document.getElementById('dp-team-banner');
    if (banner) {
        banner.classList.toggle('hidden', !(dailyPlanState.dirty && canSend));
        banner.textContent = 'Save your plan changes first. This list shows the saved plans only.';
    }
    const footer = document.getElementById('dp-team-footer');
    if (footer) footer.classList.toggle('hidden', !canSend);
    const hint = document.getElementById('dp-team-hint');
    if (hint) {
        hint.textContent = !telegramConfigured ? "Telegram isn't set up yet, so plans can be copied but not sent."
            : `${picked} of ${items.length} plan${items.length === 1 ? '' : 's'} ticked`;
    }
    const send = document.getElementById('dp-team-send');
    if (send) {
        send.disabled = !telegramConfigured || dailyPlanState.dirty || dailyPlanState.loading || picked === 0;
        send.classList.toggle('opacity-50', send.disabled);
        send.classList.toggle('cursor-not-allowed', send.disabled);
    }
}

window.toggleDailyPlanTeamItem = function(id, checked) {
    if (checked) dailyPlanTeam.unticked.delete(id); else dailyPlanTeam.unticked.add(id);
    renderDailyPlanTeam();
};

/** Take a plan off the team list. The plan stays in the individual plan. */
window.removeFromTeamPlan = async function(id) {
    if (!canManageTasks) return;
    const date = dailyPlanState.date;
    try {
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.team.remove', [date, id]), 'DELETE');
        if (dailyPlanState.date === date) {
            applySavedDailyPlan(body.data, { statusCheck: true });
            renderDailyPlanTable();
        }
    } catch (err) {
        showToast(err.message || 'Could not take it off the list.');
    }
};

/** The server writes the group message from the saved plans that are ticked, so it matches what is posted. */
async function fetchDailyPlanTeamText(ids, date = dailyPlanState.date) {
    const query = new URLSearchParams({ scope: 'report' });
    ids.forEach(id => query.append('item_ids[]', id));
    const body = await AxisAPI.request(`${AxisAPI.url('daily-plans.text', date)}?${query}`, 'GET');
    return body.text;
}

function dailyPlanTeamReady() {
    if (dailyPlanState.dirty) {
        showToast('Save your plan changes first.');
        return null;
    }
    const ids = dailyPlanTeamPickedIds();
    if (!dailyPlanState.saved || !ids.length) {
        showToast('Tick at least one saved plan.');
        return null;
    }
    return ids;
}

window.copyDailyPlanTeam = async function() {
    const ids = dailyPlanTeamReady();
    if (!ids) return;
    try {
        const text = await fetchDailyPlanTeamText(ids);
        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(text).then(() => showToast('Copied the team plan'), () => fallbackCopy(text, 'Copied the team plan'));
        } else {
            fallbackCopy(text, 'Copied the team plan');
        }
    } catch (err) {
        showToast(err.message || 'Could not copy the plan.');
    }
};

/** Show the group message for the ticked plans. It can be edited here before it is sent. */
window.openDailyPlanTeamPreview = async function() {
    if (!canManageTasks) return;
    const ids = dailyPlanTeamReady();
    if (!ids) return;
    const box = document.getElementById('dp-preview-text');
    try {
        box.value = await fetchDailyPlanTeamText(ids);
    } catch (err) {
        showToast(err.message || 'Could not build the message.');
        return;
    }
    dailyPlanState.previewIds = ids;
    dailyPlanState.previewDate = dailyPlanState.date;
    AxisDrawer.open('modal-daily-plan-preview');
    requestAnimationFrame(fitDailyPlanPreview);
    setTimeout(fitDailyPlanPreview, 320);
};

window.copyDailyPlanPreview = function() {
    const text = document.getElementById('dp-preview-text').value;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => showToast('Copied the message'), () => fallbackCopy(text, 'Copied the message'));
    } else {
        fallbackCopy(text, 'Copied the message');
    }
};

window.sendDailyPlanFromPreview = function(e) {
    e.preventDefault();
    if (!canManageTasks) return;
    const date = dailyPlanState.previewDate || dailyPlanState.date;
    const ids = dailyPlanState.previewIds || [];
    const message = document.getElementById('dp-preview-text').value.trim();
    if (!message) {
        AxisDrawer.showErrors('modal-daily-plan-preview', { message: ['The message cannot be empty.'] });
        return;
    }
    AxisDrawer.submit('modal-daily-plan-preview', async () => {
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.send', date), 'POST', { scope: 'report', message, item_ids: ids });
        if (dailyPlanState.date === date) {
            applySavedDailyPlan(body.data);
            renderDailyPlanTable();
        }
        closeModal('modal-daily-plan-preview');
        showToast('Sending to Telegram…');
    });
};

/**
 * Copy one saved plan as plain text, ready to paste into any Telegram chat. The text comes from the
 * server so it is exactly what the group message would hold. The plan has to be saved first.
 */
window.copyDailyPlanTelegram = async function(key) {
    if (!dailyPlanState.saved) return showToast('Save the plan first.');
    const saved = dailyPlanState.saved.items.find(item => `plan-${item.id}` === key);
    if (!saved) return showToast('Save the plan first.');
    try {
        const query = new URLSearchParams({ scope: 'plans', item_id: saved.id });
        const body = await AxisAPI.request(`${AxisAPI.url('daily-plans.text', dailyPlanState.date)}?${query}`, 'GET');
        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(body.text).then(() => showToast('Copied this plan'), () => fallbackCopy(body.text, 'Copied this plan'));
        } else {
            fallbackCopy(body.text, 'Copied this plan');
        }
    } catch (err) {
        showToast(err.message || 'Could not copy the plan.');
    }
};

/** Retry a failed group send with the plans ticked on the Team Plan page. */
window.sendDailyPlanAgain = async function() {
    if (!canManageTasks || !dailyPlanState.saved) return;
    const ids = dailyPlanTeamPickedIds();
    if (!ids.length) return showToast('Tick at least one saved plan on the Team Plan page.');
    const date = dailyPlanState.date;
    try {
        const body = await AxisAPI.request(AxisAPI.url('daily-plans.send', date), 'POST', { scope: 'report', item_ids: ids });
        if (dailyPlanState.date !== date) return;
        applySavedDailyPlan(body.data);
        renderDailyPlanTable();
        showToast('Sending to Telegram…');
    } catch (err) {
        showToast(err.message || 'Could not send the plan.');
    }
};

/** The task being duplicated, so the list returns to it after the copy is created. */
let duplicateSourceTaskId = null;

/**
 * Duplicate a task: open the New task drawer filled from it, in the same product, so the copy
 * can be adjusted before it is created. The copy starts fresh: not started, 0%, no logged time or notes.
 */
window.duplicateTask = function(taskId) {
    if (!canManageTasks) return;
    const { p, t } = findTaskWithModule(taskId);
    if (!t) return;

    openModal('modal-create-task');
    duplicateSourceTaskId = t.id;
    const setValue = (id, value) => {
        const el = document.getElementById(id);
        if (el) el.value = value ?? '';
    };
    setValue('new-task-module', String(p.id));
    syncNewTaskMainTaskSelect(t.mainTaskId);
    setValue('new-task-name', `${t.name} (copy)`);
    setValue('new-task-desc', t.description || '');
    setValue('new-task-priority', t.priority || 'High');
    setValue('new-task-start', t.startDate || '');
    setValue('new-task-end', t.endDate || '');
    const schedule = document.getElementById('new-task-schedule');
    if (schedule) syncDateRangeField(schedule);
    setValue('new-task-handler', t.employeeId ? String(t.employeeId) : '');
    setValue('new-task-assigned-by', t.assignedById ? String(t.assignedById) : '');
    setValue('new-task-est', t.estHours ?? 8);
    setValue('new-task-status', 'Not yet started');
    setValue('new-task-progress', 0);
    setValue('new-task-issue-enc', '');
    setValue('new-task-issue-fix', '');
    showToast(`Copied ${t.name}. Check the details, then create the task.`);
};

/** Shared helpers for the dashboard card rows: search, visible count, sort label and scroll arrows. */
function dashboardSearchMatch(query, values) {
    return !query || values.some(value => String(value ?? '').toLowerCase().includes(query));
}

function dashboardFilterValue(id) {
    return document.getElementById(id)?.value || 'all';
}

function dashboardNoMatchText(search, noun) {
    const query = search.trim();
    return query ? `No ${noun} match "${escapeHtml(query)}".` : `No ${noun} match these filters.`;
}

function setDashboardCardMeta(countId, sortSelectId, sortLabelId, shown, total, noun) {
    const count = document.getElementById(countId);
    if (count) {
        count.textContent = shown === total
            ? `${total} ${noun}${total === 1 ? '' : 's'}`
            : `${shown} of ${total} ${noun}${total === 1 ? '' : 's'}`;
    }
    const select = document.getElementById(sortSelectId);
    const label = document.getElementById(sortLabelId);
    if (select && label) {
        label.textContent = `· Sorted by: ${select.options[select.selectedIndex]?.textContent || ''}`;
    }
}

function updateDashboardScrollButtons(containerId) {
    const container = document.getElementById(containerId);
    if (!container) return;
    const controls = container.closest('[data-dashboard-row]')?.querySelector('[data-dashboard-scroll]');
    if (!controls) return;
    const previous = controls.querySelector('[data-scroll-dir="-1"]');
    const next = controls.querySelector('[data-scroll-dir="1"]');
    const maxScroll = Math.max(0, container.scrollWidth - container.clientWidth);
    if (previous) previous.disabled = container.scrollLeft <= 1;
    if (next) next.disabled = container.scrollLeft >= maxScroll - 1;
}

function initDashboardScrollButtons() {
    const ids = ['dash-project-cards', 'dash-modules-cards', 'dash-task-cards'];
    ids.forEach(id => {
        const container = document.getElementById(id);
        if (!container || container.dataset.scrollBound === '1') return;
        container.dataset.scrollBound = '1';
        container.addEventListener('scroll', () => updateDashboardScrollButtons(id), { passive: true });
        updateDashboardScrollButtons(id);
    });
    if (!window.dashboardScrollResizeBound) {
        window.dashboardScrollResizeBound = true;
        window.addEventListener('resize', () => ids.forEach(updateDashboardScrollButtons));
    }
}

window.scrollDashboardCards = function(containerId, direction) {
    const container = document.getElementById(containerId);
    if (!container) return;
    const card = container.querySelector('.axis-list-card');
    const amount = card ? card.offsetWidth + 12 : container.clientWidth * 0.8;
    container.scrollBy({ left: direction * amount, behavior: 'smooth' });
};

let dashboardProjectOrder = 'name:asc';
let dashboardProjectSearch = '';

window.setDashboardProjectSearch = function(value) {
    dashboardProjectSearch = value;
    renderDashboardProjectCards();
};

window.setDashboardProjectStatusFilter = function() {
    renderDashboardProjectCards();
};

window.setDashboardProjectOrder = function(value) {
    dashboardProjectOrder = value;
    renderDashboardProjectCards();
};

function renderDashboardProjectCards() {
    const container = document.getElementById('dash-project-cards');
    if (!container) return;

    const query = dashboardProjectSearch.trim().toLowerCase();
    const status = dashboardFilterValue('dash-project-status-filter');
    const candidates = axisProjects.filter(ap =>
        (status === 'all' || ap.status === status)
        && dashboardSearchMatch(query, [ap.name, ap.description, ap.status]));
    setDashboardCardMeta('dash-project-count', 'dash-project-order', 'dash-project-sort-label', candidates.length, axisProjects.length, 'project');

    if (axisProjects.length === 0 || candidates.length === 0) {
        container.innerHTML = axisProjects.length === 0
            ? '<p class="py-6 text-center text-xs text-slate-400">No projects yet.</p>'
            : `<p class="py-6 text-center text-xs text-slate-400">${dashboardNoMatchText(dashboardProjectSearch, 'projects')}</p>`;
        updateDashboardScrollButtons('dash-project-cards');
        return;
    }

    const [key, dir = 'asc'] = dashboardProjectOrder.split(':');
    const direction = dir === 'desc' ? -1 : 1;
    const sortValue = {
        name: ap => ap.name.toLowerCase(),
        status: ap => AXIS_STATUS_ORDER[ap.status] ?? 9,
        progress: ap => axisProjectProgress(ap.id),
        deadline: ap => ap.deadline || '9999-12-31',
        issues: ap => axisProjectStats(ap).openIssues,
        modules: ap => axisProjectStats(ap).mods.length,
    }[key] ?? (ap => ap.name.toLowerCase());

    const sorted = candidates.slice().sort((a, b) => {
        const left = sortValue(a), right = sortValue(b);
        return (left < right ? -1 : left > right ? 1 : 0) * direction || a.name.localeCompare(b.name);
    });
    const open = "switchPage('projects')";

    container.innerHTML = sorted.map(ap => {
        const st = axisProjectStats(ap);
        const due = deadlineInfo(ap);
        const name = escapeHtml(ap.name);
        return `
            <article class="axis-list-card min-w-0" role="button" tabindex="0"
                     onclick="${open}" onkeydown="if (event.key === 'Enter' && event.target === this) ${open}"
                     aria-label="Open the Projects page">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-sm font-semibold text-white truncate" title="${name}">${name}</h3>
                        <p class="text-xs text-slate-400 mt-0.5 line-clamp-2">${escapeHtml(ap.description || 'No description')}</p>
                    </div>
                    <span class="text-[10px] text-slate-400 whitespace-nowrap shrink-0">${escapeHtml(ap.status)}</span>
                </div>
                <div class="mt-3">${progressBarHtml(Math.round(st.progress), projectProgressExplain(ap))}</div>
                <dl class="grid grid-cols-3 gap-x-4 gap-y-2 mt-3 text-xs">
                    <div><dt class="text-slate-500">Products</dt><dd class="text-slate-100 font-mono mt-0.5">${st.mods.length}</dd></div>
                    <div><dt class="text-slate-500">Tasks done</dt><dd class="text-slate-100 font-mono mt-0.5">${st.tasksDone} / ${st.tasksTotal}</dd></div>
                    <div><dt class="text-slate-500">Open issues</dt><dd class="mt-0.5 ${st.openIssues ? 'text-amber-300 font-semibold' : 'text-slate-400'}">${st.openIssues || 'None'}</dd></div>
                </dl>
                <div class="flex items-center justify-between gap-3 mt-3 pt-3 border-t border-white/[0.06]">
                    <span class="text-[11px] font-semibold text-sky-300 whitespace-nowrap shrink-0">Project list <i class="fa-solid fa-arrow-right text-[10px] ml-1" aria-hidden="true"></i></span>
                    <div class="text-right text-xs">
                        <div class="text-slate-300 whitespace-nowrap">${shortDate(ap.deadline)}</div>
                        <div class="${due.cls}">${escapeHtml(due.text)}</div>
                    </div>
                </div>
            </article>`;
    }).join('');
    updateDashboardScrollButtons('dash-project-cards');
}

/**
 * Project: one card per project (Laravel System, Mobile app, Video record…).
 * A card opens that project's products; the products themselves are not listed here.
 */
/** Project: one card per project, built like the product cards. Clicking a card opens its products. */
function renderDashboardGroups() {
    const box = document.getElementById('dash-groups');
    if (!box) return;
    if (!axisProjects.length) {
        box.innerHTML = '<p class="py-6 text-center text-xs text-slate-400 md:col-span-3">No projects yet.</p>';
        return;
    }
    box.innerHTML = dashboardProjectChoices().map(ap => {
        const st = axisProjectStats(ap);
        const tasks = st.mods.flatMap(m => m.tasks || []);
        const name = escapeHtml(ap.name);
        const open = `setDashboardProject(${ap.id})`;
        const pct = Math.min(100, Math.max(0, Math.round(st.progress)));
        const due = deadlineInfo(ap);
        const status = ap.status || 'Processing';
        const statusStyle = PROJECT_STATUS_STYLES[status] || PROJECT_STATUS_STYLES['Processing'];
        const statusKey = status === 'Finished' ? 'finished' : status === 'Not yet started' ? 'not-started' : 'processing';
        const ringTone = { finished: 'text-emerald-400', 'not-started': 'text-amber-400', processing: 'text-sky-400' }[statusKey];
        const circumference = 2 * Math.PI * 20;
        const offset = circumference * (1 - pct / 100);
        const priorityCounts = tasks.reduce((counts, task) => {
            if (['High', 'Medium', 'Low'].includes(task.priority)) counts[task.priority] += 1;
            return counts;
        }, { High: 0, Medium: 0, Low: 0 });
        const priorityChip = (label, count, tone) => `
            <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-medium ${tone}" title="${count} ${label.toLowerCase()} priority task${count === 1 ? '' : 's'}">
                <span class="w-1.5 h-1.5 rounded-full bg-current" aria-hidden="true"></span>${label}<span class="font-semibold">${count}</span>
            </span>`;
        const people = st.people.slice(0, 5);
        const extraPeople = st.people.length - people.length;
        const avatars = people.length
            ? avatarTeamTriggerHtml(st.people, `
                    ${people.map(n => `<span class="w-7 h-7 -ml-1.5 first:ml-0 rounded-full ring-2 ring-[#0D2650] ${avatarToneFor(n)} text-xs inline-flex items-center justify-center"><i class="fa-solid fa-user" aria-hidden="true"></i></span>`).join('')}
                    ${extraPeople > 0 ? `<span class="ml-1.5 text-[11px] text-slate-400">+${extraPeople}</span>` : ''}`)
            : '<span class="text-slate-400">No team yet</span>';
        const productChips = st.mods.length
            ? st.mods.slice(0, 3).map(m => `<span class="max-w-full truncate rounded-full bg-sky-500/10 px-2 py-0.5 text-[11px] font-medium text-sky-200" title="${escapeHtml(m.name)}">${escapeHtml(m.name)}</span>`).join('')
                + (st.mods.length > 3 ? `<span class="rounded-full bg-white/5 px-2 py-0.5 text-[11px] font-medium text-slate-300">+${st.mods.length - 3} more</span>` : '')
            : '<span class="text-slate-400">No products yet</span>';
        return `
            <article class="axis-list-card dash-module-card dash-module-card--${statusKey} min-w-0" role="button" tabindex="0"
                     onclick="${open}" onkeydown="if (event.key === 'Enter' && event.target === this) ${open}"
                     aria-label="Open the products of ${name}">
                <div class="flex items-start justify-between gap-3 min-w-0">
                    <div class="min-w-0">
                        <span class="text-[11px] text-slate-400">Project</span>
                        <h3 class="mt-1 text-[15px] font-semibold text-white leading-snug truncate" title="${name}">${name}</h3>
                        <span class="inline-flex mt-1.5 rounded-full border px-2 py-0.5 text-[10px] font-medium ${statusStyle}" aria-label="Status: ${escapeHtml(status)}">${escapeHtml(status)}</span>
                    </div>
                    ${isVideoProject(ap) ? '' : `<svg class="w-14 h-14 shrink-0 ${ringTone}" viewBox="0 0 48 48" role="img" aria-label="${pct}% complete" title="${escapeHtml(projectProgressExplain(ap))}">
                        <circle cx="24" cy="24" r="20" fill="none" stroke="rgba(148, 163, 184, 0.22)" stroke-width="4"></circle>
                        <circle cx="24" cy="24" r="20" fill="none" stroke="currentColor" stroke-width="4"
                                stroke-dasharray="${circumference}" stroke-dashoffset="${offset}"
                                stroke-linecap="round" transform="rotate(-90 24 24)"></circle>
                        <text x="24" y="24" text-anchor="middle" dominant-baseline="central" fill="var(--sales-text)" font-size="10" font-weight="700">${pct}%</text>
                    </svg>`}
                </div>

                <div class="grid grid-cols-2 gap-2 mt-4 text-xs">
                    <div class="dash-card-stat">
                        <div class="text-[10px] text-slate-400">Products</div>
                        <div class="mt-0.5 text-sm font-semibold text-white">${st.mods.length}</div>
                    </div>
                    <div class="dash-card-stat">
                        <div class="text-[10px] text-slate-400">Tasks done</div>
                        <div class="mt-0.5 font-semibold text-white"><span class="text-sm">${st.tasksDone}</span><span class="text-slate-400"> / ${st.tasksTotal}</span></div>
                    </div>
                    <div class="dash-card-stat">
                        <div class="text-[10px] text-slate-400">Open issues</div>
                        <div class="mt-0.5 text-sm font-semibold ${st.openIssues ? 'text-amber-300' : 'text-emerald-300'}">${st.openIssues || 'None'}</div>
                    </div>
                    <div class="dash-card-stat">
                        <div class="text-[10px] text-slate-400">Deadline</div>
                        <div class="mt-0.5 font-semibold text-white truncate">${ap.deadline ? escapeHtml(shortDate(ap.deadline)) : 'Not set'}</div>
                        <div class="text-[10px] truncate ${due.cls}">${escapeHtml(due.text)}</div>
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap gap-1.5" aria-label="Tasks by priority">
                    ${priorityChip('High', priorityCounts.High, 'bg-rose-500/15 text-rose-200')}
                    ${priorityChip('Medium', priorityCounts.Medium, 'bg-amber-500/15 text-amber-200')}
                    ${priorityChip('Low', priorityCounts.Low, 'bg-sky-500/15 text-sky-200')}
                </div>

                <dl class="mt-4 space-y-3 text-xs">
                    <div>
                        <dt class="text-[10px] text-slate-400">Team</dt>
                        <dd class="mt-1">${avatars}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] text-slate-400">Products</dt>
                        <dd class="flex flex-wrap gap-1.5 mt-1">${productChips}</dd>
                    </div>
                </dl>

                <div class="flex items-center justify-between gap-3 mt-4 pt-3 border-t border-white/[0.06]">
                    <div class="axis-row-actions" role="group" aria-label="Actions for ${name}"
                         onclick="event.stopPropagation()" onkeydown="event.stopPropagation()">
                        ${axisProjectManageButtonsHtml(ap, st.mods.length)}
                    </div>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-sky-300" aria-hidden="true">
                        <span class="leading-none">Open products</span>
                        <i class="fa-solid fa-arrow-right" style="display:inline-flex;align-items:center;justify-content:center;width:12px;height:12px;font-size:11px;line-height:1"></i>
                    </span>
                </div>
            </article>`;
    }).join('');
}

/** Projects in name order. */
function dashboardProjectChoices() {
    return axisProjects.slice().sort((left, right) => left.name.localeCompare(right.name));
}

/** A project card opens the Products page for that project, as cards. */
window.setDashboardProject = function(id) {
    setListView('modules', 'cards');
    openModulesOfProject(Number(id));
};

function renderDashboardModules() {
    renderDashboardGroups();
    renderMainTasksBoard();
}

/** Main Task page: the main tasks created so far, each with its products. */
/** The product the Main Task board is showing: the picked one, else the default, else the first. */
window.boardProductId = function() {
    return (projects.find(p => p.id === headerProductId) || projects.find(p => p.isDefault) || projects[0])?.id ?? null;
};

const MAIN_TASK_FILTER_DEFAULTS = { mainTask: 'all', search: '', status: 'all', priority: 'all', assignee: 'all', sort: 'newest' };
let mainTaskFilters = { ...MAIN_TASK_FILTER_DEFAULTS };

window.setMainTaskFilter = function(key, value) {
    mainTaskFilters[key] = value;
    renderMainTasksBoard();
};

window.resetMainTaskFilters = function() {
    mainTaskFilters = { ...MAIN_TASK_FILTER_DEFAULTS };
    const search = document.getElementById('mt-flt-search');
    if (search) search.value = '';
    renderMainTasksBoard();
};

/** Applies the Main Task filter bar and sort to the main tasks of the picked product. */
function filterMainTasks(list) {
    const f = mainTaskFilters;
    const q = f.search.trim().toLowerCase();
    const pctOf = mt => tasksCompletion(mt.productIds.flatMap(id => (projects.find(p => p.id === id)?.tasks || []).filter(t => t.mainTaskId === mt.id)));
    const rank = { High: 0, Medium: 1, Low: 2 };
    const result = list.filter(mt =>
        (f.mainTask === 'all' || String(mt.id) === f.mainTask)
        && (!q || [mt.name, mt.description, mt.assignedTo, mt.assignedBy].some(v => (v || '').toLowerCase().includes(q)))
        && (f.status === 'all' || mt.status === f.status)
        && (f.priority === 'all' || mt.priority === f.priority)
        && (f.assignee === 'all' || String(mt.assignedToId) === f.assignee));
    const sorters = {
        name: (a, b) => a.name.localeCompare(b.name),
        deadline: (a, b) => (a.deadline || '9999').localeCompare(b.deadline || '9999'),
        'progress-desc': (a, b) => pctOf(b) - pctOf(a),
        'progress-asc': (a, b) => pctOf(a) - pctOf(b),
        priority: (a, b) => (rank[a.priority] ?? 1) - (rank[b.priority] ?? 1),
        newest: (a, b) => b.id - a.id,
    };
    return result.sort(sorters[f.sort] || sorters.newest);
}

/** Keeps the "Team" options in step with the picked product's main tasks and shows the clear-search button. */
function syncMainTaskFilterBar(productMainTasks) {
    const select = document.getElementById('mt-flt-assignee');
    if (select) {
        const people = new Map();
        productMainTasks.forEach(mt => { if (mt.assignedToId) people.set(String(mt.assignedToId), mt.assignedTo); });
        if (mainTaskFilters.assignee !== 'all' && !people.has(mainTaskFilters.assignee)) mainTaskFilters.assignee = 'all';
        select.innerHTML = '<option value="all">All team</option>' + [...people].sort((a, b) => a[1].localeCompare(b[1]))
            .map(([id, name]) => `<option value="${id}">${escapeHtml(name)}</option>`).join('');
        select.value = mainTaskFilters.assignee;
    }
    const picker = document.getElementById('mt-flt-maintask');
    if (picker) {
        if (mainTaskFilters.mainTask !== 'all' && !productMainTasks.some(mt => String(mt.id) === mainTaskFilters.mainTask)) mainTaskFilters.mainTask = 'all';
        picker.innerHTML = '<option value="all">All main tasks</option>' + productMainTasks.slice().sort((a, b) => a.name.localeCompare(b.name))
            .map(mt => `<option value="${mt.id}">${escapeHtml(mt.name)}</option>`).join('');
        picker.value = mainTaskFilters.mainTask;
        picker.hidden = productMainTasks.length === 0;
    }
    // Status, priority and sort are plain selects: show what the filters hold, so Reset puts them back too.
    [['mt-flt-status', 'status'], ['mt-flt-priority', 'priority'], ['mt-flt-sort', 'sort']].forEach(([id, key]) => {
        const el = document.getElementById(id);
        if (el && el.value !== mainTaskFilters[key]) el.value = mainTaskFilters[key];
    });
    const clear = document.getElementById('mt-flt-clear-search');
    if (clear) clear.classList.toggle('hidden', !mainTaskFilters.search);
}

/** The product list under the title pill: the same compact menu as the product switcher on the task page, grouped by project. */
function renderDashProductMenu(pickedId) {
    const list = document.getElementById('dash-product-list');
    if (!list) return;
    const groups = new Map();
    projects.forEach(m => {
        const key = m.projectName || 'Other';
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(m);
    });
    const dot = { Finished: 'bg-emerald-400', 'Not yet started': 'bg-amber-400' };
    list.innerHTML = [...groups].map(([projectName, mods]) => `
        <div role="group" aria-label="${escapeHtml(projectName)}">
            <div class="axis-module-menu__group">${escapeHtml(projectName)}</div>
            ${mods.map(m => `
                <button type="button" role="option" aria-selected="${m.id === pickedId}" data-dash-product-option="${m.id}"
                    onclick="chooseDashProduct(${m.id})" class="axis-module-menu__item${m.id === pickedId ? ' is-current' : ''}">
                    <span class="w-1.5 h-1.5 rounded-full shrink-0 ${dot[m.status] || 'bg-sky-400'}" title="${escapeHtml(m.status)}" aria-hidden="true"></span>
                    <span class="truncate">${escapeHtml(m.name)}</span>
                    <span class="ml-auto font-mono text-[11px] text-slate-500 shrink-0">${escapeHtml(m.code)}</span>
                    ${m.id === pickedId ? '<i class="fa-solid fa-check text-[11px] text-sky-300 shrink-0" aria-hidden="true"></i>' : ''}
                </button>`).join('')}
        </div>`).join('');
}

window.toggleDashProductMenu = function(force) {
    const menu = document.getElementById('dash-product-menu');
    const btn = document.getElementById('dash-product-chip');
    if (!menu || !btn) return;
    const open = force ?? menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !open);
    btn.setAttribute('aria-expanded', String(open));
    if (open) (menu.querySelector('.is-current') || menu.querySelector('[data-dash-product-option]'))?.focus();
};

window.chooseDashProduct = function(id) {
    toggleDashProductMenu(false);
    document.getElementById('dash-product-chip')?.focus();
    jumpToProduct(id);
};

/** Arrow keys move through the list; Escape closes it and returns to the pill. */
window.handleDashProductKey = function(e) {
    const options = [...document.querySelectorAll('#dash-product-list [data-dash-product-option]')];
    const idx = options.indexOf(document.activeElement);
    if (e.key === 'Escape') {
        e.preventDefault();
        toggleDashProductMenu(false);
        document.getElementById('dash-product-chip')?.focus();
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        options[(idx + (e.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length]?.focus();
    }
};

document.addEventListener('click', event => {
    if (!event.target.closest('#dash-product-menu, #dash-product-chip')) toggleDashProductMenu(false);
});

/** Overall above the Main Task board: this product's main tasks, every product, and the tasks of all products. */
function renderMainTasksOverall(productMainTasks, pickedId) {
    const box = document.getElementById('main-task-overall');
    if (!box) return;
    const allTasks = projects.flatMap(p => p.tasks || []);
    const done = allTasks.filter(t => t.status === 'Finished').length;
    const pickedName = projects.find(p => p.id === pickedId)?.name;
    // The title's product dropdown: the picked product, and every other product to switch to.
    const chip = document.getElementById('dash-product-chip');
    if (chip) {
        chip.hidden = !pickedName;
        chip.textContent = pickedName || '';
        renderDashProductMenu(pickedId);
    }
    const pill = (icon, text) => `<span class="axis-meta-pill"><i class="fa-solid ${icon} text-sky-400 text-[11px]" aria-hidden="true"></i><span>${text}</span></span>`;
    box.innerHTML = [
        pill('fa-list-check', plural(productMainTasks.length, 'main task')),
        pill('fa-cube', plural(projects.length, 'product')),
        pill('fa-circle-check', `${done} / ${allTasks.length} tasks finished`),
    ].join('');
}

function renderMainTasksBoard() {
    const box = document.getElementById('main-tasks-board');
    if (!box) return;
    // The board follows the header product picker: only that product's main tasks, empty when it has none.
    const pickedId = boardProductId();
    const productMainTasks = mainTasks.filter(mt => mt.productIds.includes(pickedId));
    syncMainTaskFilterBar(productMainTasks);
    renderMainTasksOverall(productMainTasks, pickedId);
    const filteredMainTasks = filterMainTasks(productMainTasks);
    const shownMainTasks = AxisPager.page('main-tasks', filteredMainTasks, { anchor: box, rerender: renderMainTasksBoard, signature: JSON.stringify([mainTaskFilters, pickedId]) });
    const filterBar = document.getElementById('main-task-filter-bar');
    if (filterBar) filterBar.hidden = productMainTasks.length === 0;
    const subtitle = document.getElementById('dash-subtitle');
    if (subtitle) {
        const pickedName = projects.find(p => p.id === pickedId)?.name;
        subtitle.textContent = pickedName
            ? `${pickedName} · ${filteredMainTasks.length === productMainTasks.length ? plural(filteredMainTasks.length, 'main task') : `${filteredMainTasks.length} of ${plural(productMainTasks.length, 'main task')}`}. Each one has its own tasks, owner and deadline. Open a card to work on its tasks.`
            : 'Main tasks group the work of a product. Pick a product to see its main tasks.';
    }
    const looseNote = document.getElementById('mt-loose-note');
    if (looseNote) {
        const looseCount = (projects.find(p => p.id === pickedId)?.tasks || []).filter(t => !t.mainTaskId).length;
        looseNote.hidden = looseCount === 0;
        looseNote.innerHTML = looseCount
            ? `<span><strong>${plural(looseCount, 'task')}</strong> of this product ${looseCount === 1 ? 'is' : 'are'} not in any main task.</span>
               <button type="button" onclick="openLooseTasks(${pickedId})" class="btn-glass h-8 px-3 text-xs font-semibold">Review${canEditTaskList ? ' and delete' : ''}</button>`
            : '';
    }
    const orphans = mainTasks.filter(mt => !mt.productIds.some(id => projects.some(p => p.id === id)));
    const gridClass = 'grid grid-cols-1 items-stretch gap-4 sm:grid-cols-2 lg:grid-cols-3';
    const emptyStateHtml = () => {
        const product = projects.find(p => p.id === pickedId);
        const productName = product ? escapeHtml(product.name) : 'this product';
        return `<div class="ent-card px-6 py-10 flex flex-col items-center text-center gap-3">
            <span class="axis-hero-icon" aria-hidden="true"><i class="fa-solid fa-list-check"></i></span>
            <div>
                <h2 class="text-base font-bold text-white">No main task for ${productName} yet</h2>
                <p class="text-xs text-slate-400 mt-1 max-w-md">A main task groups the work for a product. ${canAddMainTasks ? 'Create one to start adding tasks, or pick another product above.' : 'Pick another product above, or ask a team leader to create one.'}</p>
            </div>
            ${canAddMainTasks ? `<button type="button" onclick="openMainTaskCreateFor(${pickedId ?? 'null'})" class="btn-primary-glass px-3.5 py-2 text-xs font-semibold inline-flex items-center gap-2"><i class="fa-solid fa-plus text-[11px]" aria-hidden="true"></i><span>Add new Main Task</span></button>` : ''}
        </div>`;
    };
    const ACCENTS = { 'Processing': '#38bdf8', 'Finished': '#34d399', 'Not yet started': '#fbbf24' };
    const PRIORITY_FLAGS = { High: 'text-rose-400', Medium: 'text-amber-300', Low: 'text-slate-400' };
    const cardHtml = mt => {
        const mods = mt.productIds.map(id => projects.find(p => p.id === id)).filter(Boolean);
        const tasks = mods.flatMap(m => (m.tasks || []).filter(t => t.mainTaskId === mt.id).map(t => ({ ...t, moduleId: m.id })));
        const doneCount = tasks.filter(t => t.status === 'Finished').length;
        const pct = Math.round(tasksCompletion(tasks));
        const accent = ACCENTS[mt.status] || ACCENTS['Processing'];
        const due = deadlineInfo({ status: mt.status, deadline: mt.deadline });
        const name = escapeHtml(mt.name);
        const allDone = tasks.length > 0 && doneCount === tasks.length;
        const progressEnabled = !isVideoMainTask(mt);
        const personValue = (personName, personId, tone = null) => personName
            ? `<span class="axis-maintask__who">${personAvatarHtml(personName, personId, 'w-6 h-6', tone)}<span class="truncate ${tone ? (tone.split(' ').find(cls => cls.startsWith('text-')) || '') : ''}">${escapeHtml(personName)}</span></span>`
            : '<span class="axis-maintask__none">Not set</span>';
        const fact = (label, valueHtml) => `<dt>${label}</dt><dd>${valueHtml}</dd>`;
        const productLead = mods.map(m => m.manager).find(Boolean) || null;
        const productTeam = [...new Set(mods.flatMap(m => (m.team || []).filter(member => member && member !== m.manager)))];
        const teamValue = productTeam.length
            ? `<button type="button" class="axis-team-trigger axis-maintask__team" data-team="${escapeHtml(JSON.stringify(productTeam))}" onclick="event.stopPropagation(); toggleTeamPopover(this)" onkeydown="event.stopPropagation()" aria-haspopup="dialog" aria-expanded="false" aria-label="Show who is on the team (${productTeam.length})"><i class="fa-solid fa-user-group axis-maintask__team-icon" aria-hidden="true"></i><span class="truncate">${plural(productTeam.length, 'member')}</span></button>`
            : '<span class="axis-maintask__none">Not set</span>';
        const factsHtml = [
            fact('Assigned by', personValue(mt.assignedBy, mt.assignedById, leaderToneFor(mt.assignedById) || avatarToneFor(mt.assignedBy))),
            fact('Assignee', personValue(mt.assignedTo, mt.assignedToId)),
            fact('Lead', personValue(productLead, null, leaderToneFor(teamMembers.find(member => member.position === 'leader' && member.name === productLead)?.id) || avatarToneFor(productLead))),
            fact('Team', teamValue),
        ].join('');
        const statusKey = mt.status === 'Finished' ? 'finished' : mt.status === 'Not yet started' ? 'not-started' : 'processing';
        const ringTone = { finished: 'text-emerald-400', 'not-started': 'text-amber-400', processing: 'text-sky-400' }[statusKey];
        const ringCircumference = 2 * Math.PI * 20;
        const ringOffset = ringCircumference * (1 - Math.min(100, Math.max(0, pct)) / 100);
        const statusStyle = PROJECT_STATUS_STYLES[mt.status] || PROJECT_STATUS_STYLES['Processing'];
        const priorityTone = PRIORITY_FLAGS[mt.priority] || PRIORITY_FLAGS.Medium;
        const dateTile = (label, value, note = '') => {
            const body = `<div class="text-[10px] text-slate-400">${label}</div>
                <div class="mt-0.5 font-semibold text-white truncate">${value}</div>${note}`;
            return canEditTaskList
                ? `<button type="button" class="dash-card-stat axis-maintask__tile-btn" onclick="event.stopPropagation(); openMainTaskSchedulePicker(${mt.id}, this)" onkeydown="event.stopPropagation()" aria-haspopup="dialog" aria-expanded="false" title="Change start date and deadline" aria-label="Change ${label.toLowerCase()} of ${name}">${body}</button>`
                : `<div class="dash-card-stat">${body}</div>`;
        };
        const priorityBody = `<div class="text-[10px] text-slate-400">Priority</div>
            <div class="mt-0.5 font-semibold ${priorityTone}">${escapeHtml(mt.priority)}</div>`;
        const priorityTile = canEditTaskList
            ? `<div class="dash-card-stat axis-maintask__tile-select" onclick="event.stopPropagation()" title="Change priority">${priorityBody}<select onkeydown="event.stopPropagation()" onchange="updateMainTaskField(${mt.id}, 'priority', this.value)" aria-label="Priority of ${name}">${['High', 'Medium', 'Low'].map(v => `<option value="${v}" ${mt.priority === v ? 'selected' : ''}>${v}</option>`).join('')}</select></div>`
            : `<div class="dash-card-stat">${priorityBody}</div>`;
        const open = `openMainTask(${mt.id})`;
        return `<article class="axis-list-card dash-module-card dash-module-card--${statusKey} flex min-w-0 flex-col" style="--mt-accent:${accent}" role="button" tabindex="0"
                 onclick="${open}" onkeydown="if (event.key === 'Enter' && event.target === this) ${open}" aria-label="Open ${name}">
            <div class="flex items-center justify-between gap-4 min-w-0">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <h3 class="min-w-0 text-[15px] font-semibold leading-snug text-white truncate" title="${name}">${name}</h3>
                        <span class="shrink-0 axis-maintask__star ${allDone ? 'is-complete' : (doneCount > 0 ? 'is-partial' : '')}" style="margin-left:0;--glow:${tasks.length ? doneCount / tasks.length : 0}" role="img" aria-label="${allDone ? 'All tasks finished' : 'Not all tasks finished yet'}" title="${allDone ? 'All tasks finished' : (doneCount > 0 ? `${doneCount} of ${tasks.length} tasks finished` : 'Glows as tasks are finished')}"><i class="fa-solid fa-star" aria-hidden="true"></i></span>
                    </div>
                    <p class="axis-card-sub mt-1.5" title="Product"><i class="fa-solid fa-cube" aria-hidden="true"></i><span class="truncate">${mods.length ? mods.map(m => escapeHtml(m.name)).join(', ') : 'No product'}</span></p>
                    <p class="axis-card-sub"><i class="fa-solid fa-user-tie" aria-hidden="true"></i><span class="truncate">Priorities by ${PRIO_BY_NAMES}</span></p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1.5">
                ${progressEnabled ? `<svg class="h-14 w-14 shrink-0 ${ringTone}" viewBox="0 0 48 48" role="img" aria-label="${pct}% complete">
                        <circle cx="24" cy="24" r="20" fill="none" stroke="rgba(148, 163, 184, 0.22)" stroke-width="4"></circle>
                        <circle cx="24" cy="24" r="20" fill="none" stroke="currentColor" stroke-width="4" stroke-dasharray="${ringCircumference}" stroke-dashoffset="${ringOffset}" stroke-linecap="round" transform="rotate(-90 24 24)"></circle>
                        <text x="24" y="24" text-anchor="middle" dominant-baseline="central" fill="var(--sales-text)" font-size="10" font-weight="700">${pct}%</text>
                    </svg>` : ''}
                    ${mt.updatedAt ? `<span class="whitespace-nowrap text-[10px] text-slate-400" title="Latest change to this main task or any task in it">last update: ${escapeHtml(formatLastUpdate(mt.updatedAt))}</span>` : ''}
                </div>
            </div>
            <div class="mt-3 border-t border-white/[0.06] py-3">${canEditTaskList
                        ? `<select onclick="event.stopPropagation()" onkeydown="event.stopPropagation()" onchange="updateMainTaskStatus(${mt.id}, this.value)" class="axis-maintask__status axis-maintask__status--select" title="Change status" aria-label="Status of ${name}">${workStatusOptions(mt.status)}</select>`
                        : `<span class="inline-flex rounded-full border px-2 py-0.5 text-[10px] font-medium ${statusStyle}">${escapeHtml(mt.status)}</span>`}</div>
            <p class="axis-maintask__desc mt-3 ${mt.description ? '' : 'axis-maintask__desc--empty'}">${mt.description ? escapeHtml(mt.description) : 'No description'}</p>
            <div class="mt-4 mb-4 grid grid-cols-2 gap-2 text-xs">
                <div class="dash-card-stat">
                    <div class="text-[10px] text-slate-400">Tasks done</div>
                    <div class="mt-0.5 font-semibold text-white"><span class="text-sm">${doneCount}</span><span class="text-slate-400"> / ${tasks.length}</span></div>
                </div>
                ${priorityTile}
                ${dateTile('Start date', mt.startDate ? escapeHtml(shortDate(mt.startDate)) : 'Not set')}
                ${dateTile('Deadline', mt.deadline ? escapeHtml(shortDate(mt.deadline)) : 'Not set', mt.deadline ? `<div class="truncate text-[10px] ${due.cls}">${escapeHtml(due.text)}</div>` : '')}
            </div>
            <dl class="axis-maintask__facts">${factsHtml}</dl>
            <div class="mt-4 flex items-center justify-between gap-3 border-t border-white/[0.06] pt-3">
                <div class="axis-row-actions" role="group" aria-label="Actions for ${name}" onclick="event.stopPropagation()" onkeydown="event.stopPropagation()">
                    <button type="button" onclick="openMainTaskDetails(${mt.id})" class="axis-row-btn" title="Main task details" aria-label="Details of ${name}"><i class="fa-solid fa-circle-info text-xs" aria-hidden="true"></i></button>
                    ${canAddMainTasks ? `<button type="button" onclick="openMainTaskEdit(${mt.id})" class="axis-row-btn" title="Edit main task" aria-label="Edit ${name}"><i class="fa-solid fa-pen-to-square text-xs" aria-hidden="true"></i></button>
                    <button type="button" onclick="deleteMainTask(${mt.id})" class="axis-row-btn axis-row-btn--danger" title="Delete main task" aria-label="Delete ${name}"><i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i></button>` : ''}
                </div>
                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-sky-300" aria-hidden="true">Open tasks <i class="fa-solid fa-arrow-right text-[10px] axis-link-arrow"></i></span>
            </div>
        </article>`;
    };
    const noMatchHtml = `<div class="ent-card px-6 py-8 flex flex-col items-center text-center gap-3">
        <h2 class="text-base font-bold text-white">No main task matches these filters</h2>
        <button type="button" onclick="resetMainTaskFilters()" class="btn-glass px-3.5 py-2 text-xs font-semibold">Reset filters</button>
    </div>`;
    const mainBoardHtml = filteredMainTasks.length
        ? `<div class="${gridClass}">${shownMainTasks.map(cardHtml).join('')}</div>`
        : (productMainTasks.length ? noMatchHtml : emptyStateHtml());
    const orphanHtml = orphans.length
        ? `<section class="mt-6 space-y-3" aria-label="Main tasks without a product">
            <div><h2 class="text-sm font-bold text-white">Without a product</h2>
            <p class="text-xs text-slate-400 mt-0.5">These main tasks are not under any product, so no product board shows them. Edit one to choose its product.</p></div>
            <div class="${gridClass}">${orphans.map(cardHtml).join('')}</div></section>`
        : '';
    box.className = '';
    box.innerHTML = mainBoardHtml + orphanHtml;
}

/** Open a main task: its task page (add task, filters, edit, timers) for the product it holds. */
window.openMainTask = function(id) {
    const mt = mainTasks.find(x => x.id === id);
    const productId = mt?.productIds.find(pid => projects.some(p => p.id === pid));
    if (!productId) {
        showToast(`${mt?.name || 'This main task'} has no product yet. Edit it and choose one first.`);
        return;
    }
    activeProjectId = productId;
    activeMainTaskId = id;
    switchPage('task-detail');
    renderTaskDetailPage();
};

/** Open the New Main Task form with a product already chosen. */
window.openMainTaskCreateFor = function(productId) {
    if (!projects.length) {
        showToast('Add a product first. A main task always belongs to a product.');
        return;
    }
    openModal('drawer-main-task-create');
    const select = document.getElementById('add-main-task-product');
    if (select && productId) select.value = String(productId);
};

let viewingMainTaskId = null;

/** Read-only details of a main task: status, progress from its own tasks, people, dates and the task list. */
/** Leaders change a main task's status straight from its card. */
/** Leaders change a main task's priority or deadline straight from its card. */
window.updateMainTaskField = async function(id, field, value) {
    const mt = mainTasks.find(x => x.id === id);
    if (!mt || !canEditTaskList) return;
    const previous = mt[field];
    const key = field;
    mt[key] = value;
    try {
        const payload = { [field]: value };
        if (field === 'deadline') payload.start_date = mt.startDate || null;
        const res = await AxisAPI.request(AxisAPI.url('main-tasks.update', id), 'PATCH', payload);
        Object.assign(mt, res.data);
        showToast(field === 'priority' ? `${mt.name} is now ${mt.priority} priority` : `Deadline of ${mt.name} updated`);
    } catch (err) {
        mt[key] = previous;
        AxisAPI.fail(err);
    }
    renderMainTasksBoard();
};

/** One calendar changes both dates of a main task: the start date and the deadline are saved together. */
window.openMainTaskSchedulePicker = function(id, anchor) {
    const mt = mainTasks.find(x => x.id === id);
    if (!mt || !canEditTaskList) return;
    AxisDatePicker.open(anchor, {
        start: mt.startDate || null,
        end: mt.deadline || null,
        onApply: ({ start, end }) => updateMainTaskSchedule(id, start, end),
    });
};

async function updateMainTaskSchedule(id, startDate, deadline) {
    const mt = mainTasks.find(x => x.id === id);
    if (!mt || !canEditTaskList) return;
    if ((mt.startDate || null) === (startDate || null) && (mt.deadline || null) === (deadline || null)) return;
    const previous = { startDate: mt.startDate, deadline: mt.deadline };
    Object.assign(mt, { startDate: startDate || null, deadline: deadline || null });
    renderMainTasksBoard();
    try {
        const res = await AxisAPI.request(AxisAPI.url('main-tasks.update', id), 'PATCH', { start_date: startDate || null, deadline: deadline || null });
        Object.assign(mt, res.data);
        showToast(`Dates of ${mt.name} updated`);
    } catch (err) {
        Object.assign(mt, previous);
        AxisAPI.fail(err);
    }
    renderMainTasksBoard();
}

window.updateMainTaskStatus = async function(id, status) {
    const mt = mainTasks.find(x => x.id === id);
    if (!mt || !canEditTaskList || mt.status === status) return;
    const previous = mt.status;
    mt.status = status;
    renderMainTasksBoard();
    try {
        const res = await AxisAPI.request(AxisAPI.url('main-tasks.update', id), 'PATCH', { status });
        mt.status = res.data.status;
        showToast(`${mt.name} is now ${mt.status}`);
    } catch (err) {
        mt.status = previous;
        AxisAPI.fail(err);
    }
    renderMainTasksBoard();
};

window.openMainTaskDetails = function(id) {
    const mt = mainTasks.find(x => x.id === id);
    if (!mt) return;
    viewingMainTaskId = id;
    const d = document.getElementById('drawer-main-task-view');
    const set = (key, value) => { const el = d.querySelector(`[data-mt-view="${key}"]`); if (el) el.textContent = value; };
    const fmt = iso => iso ? new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';
    const mods = mt.productIds.map(pid => projects.find(p => p.id === pid)).filter(Boolean);
    const tasks = mods.flatMap(m => (m.tasks || []).filter(t => t.mainTaskId === mt.id));
    const done = tasks.filter(t => t.status === 'Finished').length;
    const pct = Math.round(tasksCompletion(tasks));
    const due = deadlineInfo({ status: mt.status, deadline: mt.deadline });
    const person = (name, personId) => name
        ? `${personAvatarHtml(name, personId, 'w-7 h-7')}<span>${escapeHtml(name)}</span>`
        : '<span class="text-slate-500">Not set</span>';

    set('status', mt.status);
    const statusEl = d.querySelector('[data-mt-view="status"]');
    if (statusEl) statusEl.className = `inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold ${PROJECT_STATUS_STYLES[mt.status] || PROJECT_STATUS_STYLES['Processing']}`;
    const hideProgress = isVideoMainTask(mt);
    d.querySelectorAll('[data-mt-progress-block]').forEach(el => { el.hidden = hideProgress; });
    set('progress', `${pct}%`);
    set('tasksDone', String(done));
    set('tasksTotal', String(tasks.length));
    set('timeLeft', due.text);
    set('deadlineShort', fmt(mt.deadline));
    d.querySelector('[data-mt-view="progressBar"]').style.width = `${pct}%`;
    set('product', mods.length ? mods.map(m => m.name).join(', ') : 'No product');
    set('priority', mt.priority);
    d.querySelector('[data-mt-view="assignedTo"]').innerHTML = person(mt.assignedTo, mt.assignedToId);
    d.querySelector('[data-mt-view="assignedBy"]').innerHTML = person(mt.assignedBy, mt.assignedById);
    set('description', mt.description || '—');
    set('startDate', fmt(mt.startDate));
    set('deadline', fmt(mt.deadline));
    d.querySelector('[data-mt-view="tasks"]').innerHTML = tasks.map(t => `
        <li class="flex items-center gap-2.5 py-2">
            <span class="w-2 h-2 rounded-full shrink-0 ${t.status === 'Finished' ? 'bg-emerald-400' : t.status === 'Not yet started' ? 'bg-amber-400' : 'bg-sky-400'}" title="${escapeHtml(t.status)}" aria-hidden="true"></span>
            <span class="min-w-0 flex-1 truncate text-sm text-slate-100">${escapeHtml(t.name)}</span>
            ${t.handler ? `<span class="text-xs text-slate-400 truncate max-w-[40%]">${escapeHtml(t.handler)}</span>` : ''}
            <span class="w-9 text-right text-[11px] tabular-nums text-slate-400">${Math.round(parseFloat(t.progress) || 0)}%</span>
        </li>`).join('') || '<li class="py-2 text-sm text-slate-500">No tasks yet</li>';

    AxisDrawer.open('drawer-main-task-view', { title: mt.name, description: hideProgress ? `${mt.status}.` : `${mt.status} · ${pct}% done.` });
};

let editingMainTaskId = null;

window.openMainTaskEdit = function(id) {
    if (!canAddMainTasks) return;
    const mt = mainTasks.find(x => x.id === id);
    if (!mt) return;
    editingMainTaskId = id;
    AxisDrawer.close('drawer-main-task-view');
    document.getElementById('edit-main-task-name').value = mt.name;
    document.getElementById('edit-main-task-product').value = mt.productIds[0] ? String(mt.productIds[0]) : '';
    document.getElementById('edit-main-task-assigned-to').value = mt.assignedToId ? String(mt.assignedToId) : '';
    document.getElementById('edit-main-task-assigned-by').value = mt.assignedById ? String(mt.assignedById) : '';
    document.getElementById('edit-main-task-desc').value = mt.description || '';
    document.getElementById('edit-main-task-start').value = mt.startDate || '';
    document.getElementById('edit-main-task-deadline').value = mt.deadline || '';
    document.getElementById('edit-main-task-status').value = mt.status;
    document.getElementById('edit-main-task-priority').value = mt.priority;
    syncDateRangeField(document.getElementById('edit-main-task-schedule'));
    AxisDrawer.open('drawer-main-task-edit', { title: `Edit ${mt.name}` });
};

window.handleUpdateMainTask = function(e) {
    if (!canAddMainTasks) return;
    e.preventDefault();
    const mt = mainTasks.find(x => x.id === editingMainTaskId);
    if (!mt) return;
    const name = document.getElementById('edit-main-task-name').value.trim();
    if (!name) {
        AxisDrawer.showErrors('drawer-main-task-edit', { name: ['Give the main task a name.'] });
        return;
    }
    const chosen = document.getElementById('edit-main-task-product').value;
    const productIds = chosen ? [Number(chosen)] : [];
    if (!productIds.length) {
        AxisDrawer.showErrors('drawer-main-task-edit', { product_ids: ['Choose the product this main task belongs to.'] });
        return;
    }
    AxisDrawer.submit('drawer-main-task-edit', async () => {
        const res = await AxisAPI.request(AxisAPI.url('main-tasks.update', mt.id), 'PATCH', {
            name,
            product_ids: productIds,
            assigned_to_id: Number(document.getElementById('edit-main-task-assigned-to').value) || null,
            assigned_by_id: Number(document.getElementById('edit-main-task-assigned-by').value) || null,
            description: document.getElementById('edit-main-task-desc').value.trim() || null,
            start_date: document.getElementById('edit-main-task-start').value || null,
            deadline: document.getElementById('edit-main-task-deadline').value || null,
            status: document.getElementById('edit-main-task-status').value,
            priority: document.getElementById('edit-main-task-priority').value
        });
        Object.assign(mt, res.data);
        mainTasks.sort((a, b) => a.name.localeCompare(b.name));
        if (productIds[0]) setHeaderProductId(productIds[0]);
        populateModuleDropdowns();
        renderMainTasksBoard();
        closeModal('drawer-main-task-edit');
        showToast(`Saved ${mt.name}`);
    });
};

window.deleteMainTask = async function(id) {
    if (!canAddMainTasks) return;
    const mt = mainTasks.find(x => x.id === id);
    if (!mt) return;
    const taskCount = projects.reduce((sum, p) => sum + (p.tasks || []).filter(t => t.mainTaskId === id).length, 0);
    const confirmed = await AxisDrawer.confirm({
        title: 'Delete this main task?',
        breadcrumb: 'Main Task',
        message: taskCount
            ? `Warning: ${mt.name} holds ${plural(taskCount, 'task')}. They will be deleted too, with their notes and logged time. The product is kept. This cannot be undone.`
            : `${mt.name} has no tasks. It will be deleted. The product is kept.`,
        confirmLabel: taskCount ? `Delete main task and ${plural(taskCount, 'task')}` : 'Delete main task'
    });
    if (!confirmed) return;
    try {
        await AxisAPI.request(AxisAPI.url('main-tasks.destroy', id), 'DELETE');
        mainTasks = mainTasks.filter(x => x.id !== id);
        projects.forEach(p => { p.tasks = (p.tasks || []).filter(t => t.mainTaskId !== id); });
        refreshWorkspaceAfterChange();
        showToast(taskCount ? `Deleted ${mt.name} and ${plural(taskCount, 'task')}` : `Deleted ${mt.name}`);
    } catch (err) {
        AxisAPI.fail(err);
    }
};

/** Create a main task from the Main Task page: a name and the products that belong to it. */
window.handleAddMainTask = function(e) {
    if (!canAddMainTasks) return;
    e.preventDefault();
    const name = document.getElementById('add-main-task-name').value.trim();
    const chosenProduct = document.getElementById('add-main-task-product').value;
    const productIds = chosenProduct ? [Number(chosenProduct)] : [];
    const addErrors = {};
    if (!name) addErrors.name = ['Give the main task a name.'];
    if (!productIds.length) addErrors.product_ids = ['Choose the product this main task belongs to.'];
    if (Object.keys(addErrors).length) {
        AxisDrawer.showErrors('drawer-main-task-create', addErrors);
        return;
    }
    AxisDrawer.submit('drawer-main-task-create', async () => {
        const res = await AxisAPI.request(AxisAPI.url('main-tasks.store'), 'POST', {
            name,
            product_ids: productIds,
            assigned_to_id: Number(document.getElementById('add-main-task-assigned-to').value) || null,
            assigned_by_id: Number(document.getElementById('add-main-task-assigned-by').value) || null,
            description: document.getElementById('add-main-task-desc').value.trim() || null,
            start_date: document.getElementById('add-main-task-start').value || null,
            deadline: document.getElementById('add-main-task-deadline').value || null,
            status: document.getElementById('add-main-task-status').value,
            priority: document.getElementById('add-main-task-priority').value
        });
        mainTasks.push(res.data);
        mainTasks.sort((a, b) => a.name.localeCompare(b.name));
        if (productIds[0]) setHeaderProductId(productIds[0]); // show the new card: the board follows the picked product
        populateModuleDropdowns();
        renderMainTasksBoard();
        e.target.reset();
        closeModal('drawer-main-task-create');
        showToast(`Created main task ${res.data.name}`);
    });
};

let dashboardTaskOrder = 'deadline:asc';
let dashboardTaskSearch = '';

window.setDashboardTaskSearch = function(value) {
    dashboardTaskSearch = value;
    renderDashboardTaskCards();
};

window.setDashboardTaskModuleFilter = function() {
    renderDashboardTaskCards();
};

window.setDashboardTaskStatusFilter = function() {
    renderDashboardTaskCards();
};

window.setDashboardTaskPriorityFilter = function() {
    renderDashboardTaskCards();
};

window.setDashboardTaskOrder = function(value) {
    dashboardTaskOrder = value;
    renderDashboardTaskCards();
};

function renderDashboardTaskCards() {
    const container = document.getElementById('dash-task-cards');
    if (!container) return;

    const tasks = projects.flatMap(m => (m.tasks || []).map(t => ({ t, m })));
    const query = dashboardTaskSearch.trim().toLowerCase();
    const moduleFilter = dashboardFilterValue('dash-task-module-filter');
    const status = dashboardFilterValue('dash-task-status-filter');
    const priority = dashboardFilterValue('dash-task-priority-filter');
    const candidates = tasks.filter(({ t, m }) =>
        (moduleFilter === 'all' || m.id === parseInt(moduleFilter, 10))
        && (status === 'all' || t.status === status)
        && (priority === 'all' || t.priority === priority)
        && dashboardSearchMatch(query, [t.name, `TASK-${t.id}`, m.name, t.handler, t.status, t.priority]));
    setDashboardCardMeta('dash-task-count', 'dash-task-order', 'dash-task-sort-label', candidates.length, tasks.length, 'task');

    if (tasks.length === 0 || candidates.length === 0) {
        container.innerHTML = tasks.length === 0
            ? '<p class="py-6 text-center text-xs text-slate-400">No tasks yet.</p>'
            : `<p class="py-6 text-center text-xs text-slate-400">${dashboardNoMatchText(dashboardTaskSearch, 'tasks')}</p>`;
        updateDashboardScrollButtons('dash-task-cards');
        return;
    }

    const urgency = ({ t }) => {
        const days = t.endDate ? daysFromToday(t.endDate) : null;
        if (t.status !== 'Finished' && days !== null && days < 0) return 0;
        if (t.status !== 'Finished' && days !== null && days <= 7) return 1;
        if (t.status !== 'Finished') return 2;
        return 3;
    };
    const priorityRank = { High: 0, Medium: 1, Low: 2 };
    const statusRank = { Processing: 0, 'Not yet started': 1, Finished: 2 };
    const [key, dir = 'asc'] = dashboardTaskOrder.split(':');
    const direction = dir === 'desc' ? -1 : 1;
    const sortValue = {
        deadline: ({ t }) => `${t.status === 'Finished' ? 1 : 0}-${t.endDate || '9999-12-31'}`,
        priority: ({ t }) => priorityRank[t.priority] ?? 9,
        status: ({ t }) => statusRank[t.status] ?? 9,
        name: ({ t }) => (t.name || '').toLowerCase(),
    }[key] ?? (({ t }) => `${t.status === 'Finished' ? 1 : 0}-${t.endDate || '9999-12-31'}`);

    const sorted = candidates.slice().sort((a, b) => {
        const left = sortValue(a), right = sortValue(b);
        return (left < right ? -1 : left > right ? 1 : 0) * direction || a.t.name.localeCompare(b.t.name);
    });

    container.innerHTML = sorted.map(({ t, m }) => {
        const level = urgency({ t });
        const toneCls = level === 0 ? 'bg-rose-500/15 text-rose-300'
            : level === 1 ? 'bg-amber-500/15 text-amber-300'
            : level === 3 ? 'bg-emerald-500/15 text-emerald-300'
            : 'bg-sky-500/15 text-sky-300';
        const icon = level === 0 ? 'fa-calendar-xmark'
            : level === 1 ? 'fa-calendar-day'
            : level === 3 ? 'fa-circle-check'
            : 'fa-list-check';
        const statusCls = t.status === 'Finished' ? 'text-emerald-300'
            : t.status === 'Processing' ? 'text-sky-300'
            : 'text-amber-300';
        const issues = (t.issues || []).filter(i => i.status !== 'Resolved').length;
        const pct = formatProgressValue(t.progress);
        const due = deadlineInfo({ status: t.status, deadline: t.endDate });
        const taskName = escapeHtml(t.name);
        const moduleName = escapeHtml(m.name);
        const open = `openTaskContext(${m.id}, ${t.id})`;
        return `
            <article class="axis-list-card min-w-0" role="button" tabindex="0"
                     onclick="${open}" onkeydown="if (event.key === 'Enter' && event.target === this) ${open}"
                     aria-label="Open the task page for ${moduleName}">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-8 h-8 rounded-lg grid place-items-center shrink-0 ${toneCls}"><i class="fa-solid ${icon} text-xs" aria-hidden="true"></i></span>
                    <div class="min-w-0">
                        <h3 class="text-sm font-semibold text-white truncate" title="${taskName}">${taskName}</h3>
                        <p class="text-[11px] text-slate-400 truncate mt-0.5">TASK-${t.id} · ${moduleName} · ${escapeHtml(t.handler || 'Unassigned')}</p>
                    </div>
                </div>
                <div class="mt-3">${progressBarHtml(pct, `Task progress: ${pct}%`)}</div>
                <dl class="grid grid-cols-3 gap-x-4 gap-y-2 mt-3 text-xs">
                    <div><dt class="text-slate-500">Status</dt><dd class="${statusCls} mt-0.5 truncate">${escapeHtml(t.status || '—')}</dd></div>
                    <div><dt class="text-slate-500">Priority</dt><dd class="text-slate-100 mt-0.5 truncate">${escapeHtml(t.priority || '—')}</dd></div>
                    <div><dt class="text-slate-500">Open issues</dt><dd class="mt-0.5 ${issues ? 'text-amber-300 font-semibold' : 'text-slate-400'}">${issues || 'None'}</dd></div>
                </dl>
                <div class="mt-3 pt-3 border-t border-white/[0.06] flex items-center justify-between gap-3 text-[11px]">
                    <span class="text-slate-300">${t.endDate ? escapeHtml(shortDate(t.endDate)) : 'No deadline'}</span>
                    <span class="${due.cls}">${escapeHtml(due.text)}</span>
                </div>
            </article>`;
    }).join('');
    updateDashboardScrollButtons('dash-task-cards');
}

function renderDashboardTeam() {
    const body = document.getElementById('dash-team-body');
    if (!body) return;
    const all = projects.flatMap(m => (m.tasks || []).map(t => ({ t, m })));
    // Active employees, plus anyone inactive who still has unfinished work
    const people = teamMembers.filter(p => p.status !== 'inactive' || all.some(({ t }) => t.employeeId === p.id && t.status !== 'Finished'));
    const rows = people.map(p => {
        const mine = all.filter(({ t }) => t.employeeId === p.id);
        const open = mine.filter(({ t }) => t.status !== 'Finished');
        return {
            p,
            open: open.length,
            overdue: open.filter(({ t }) => t.endDate && daysFromToday(t.endDate) < 0).length,
            finished: mine.length - open.length,
            seconds: mine.reduce((sum, { t }) => sum + taskLiveSeconds(t), 0),
            running: mine.find(({ t }) => t.running),
            leads: projects.filter(m => m.manager === p.name).length,
        };
    }).sort((a, b) => b.open - a.open || b.overdue - a.overdue || a.p.name.localeCompare(b.p.name));

    if (rows.length === 0) {
        body.innerHTML = '<tr><td colspan="6" class="py-10 text-center text-sm text-slate-400">No employees yet.</td></tr>';
        return;
    }
    body.innerHTML = rows.map(r => `
        <tr>
            <td class="py-2.5 pl-5 pr-3">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-full ${avatarToneFor(r.p.name)} text-xs font-semibold inline-flex items-center justify-center shrink-0" aria-hidden="true">${escapeHtml(initialsOf(r.p.name))}</span>
                    <div class="min-w-0">
                        <div class="text-sm font-medium text-white truncate">${escapeHtml(r.p.name)}${r.p.status === 'inactive' ? ' <span class="text-xs text-slate-500">(inactive)</span>' : ''}</div>
                        <div class="text-xs text-slate-400 truncate">${escapeHtml(r.p.title || (r.p.position === 'leader' ? 'Leader' : 'Developer'))}${r.leads ? ` · leads ${plural(r.leads, 'product')}` : ''}</div>
                    </div>
                </div>
            </td>
            <td class="py-2.5 px-3 text-sm font-mono ${r.open ? 'text-white' : 'text-slate-500'}">${r.open}</td>
            <td class="py-2.5 px-3 text-sm font-mono ${r.overdue ? 'text-rose-300 font-semibold' : 'text-slate-500'}">${r.overdue}</td>
            <td class="py-2.5 px-3 text-sm font-mono ${r.finished ? 'text-emerald-300' : 'text-slate-500'}">${r.finished}</td>
            <td class="py-2.5 px-3 text-sm font-mono ${r.seconds ? 'text-slate-200' : 'text-slate-500'}">${formatDuration(r.seconds)}</td>
            <td class="py-2.5 pl-3 pr-5">${r.running
                ? `<button type="button" onclick="jumpToProduct(${r.running.m.id})" class="inline-flex items-center gap-1.5 text-xs font-semibold text-sky-300 hover:text-sky-200 max-w-[220px]" title="Timer running on ${escapeHtml(r.running.t.name)}"><span class="w-1.5 h-1.5 rounded-full bg-sky-400 animate-pulse shrink-0" aria-hidden="true"></span><span class="truncate">${escapeHtml(r.running.t.name)}</span></button>`
                : `<span class="text-xs text-slate-500">${r.open ? 'Timer paused' : 'No open tasks'}</span>`}</td>
        </tr>`).join('');

    function plural(n, word) { return `${n} ${word}${n === 1 ? '' : 's'}`; }
}

function syncQuickModulePercentages() {
    // Quick-module ids are rendered server-side (sidebar + dashboard grid)
    const ids = [...document.querySelectorAll('[data-qm-id]')].map(el => parseInt(el.dataset.qmId, 10));
    [...new Set(ids)].forEach(id => {
        const proj = projects.find(p => p.id === id);
        if (!proj) return;
        const pct = Math.round(computeProjectCompletion(proj));
        const pctEl = document.getElementById('qm-pct-' + id);
        const barEl = document.getElementById('qm-bar-' + id);
        if (pctEl) pctEl.textContent = pct + '%';
        if (barEl) barEl.style.width = pct + '%';
        const dashPct = document.getElementById('dash-qm-pct-' + id);
        const dashBar = document.getElementById('dash-qm-bar-' + id);
        if (dashPct) dashPct.textContent = pct + '%';
        if (dashBar) dashBar.style.width = pct + '%';
    });
}

/** Repaint every view that depends on projects, modules or tasks after a create/delete. */
function refreshWorkspaceAfterChange({ scrollModules = false, selectedProjectId = null } = {}) {
    syncAxisProjectOptions(selectedProjectId);
    populateModuleDropdowns();
    syncNewTaskModuleSelect();
    renderProjectsTable(scrollModules);
    renderAxisProjectsPage();
    renderTasksTableRows();
    renderSetupPage();
    renderDailyPlan();
    // The dashboard has its own module cards. Repaint them from the same in-memory
    // arrays so a new record appears immediately, without a reload.
    renderDashboard();
    renderContextBar();
    syncQuickModulePercentages();
    // Also repaints module details and quick-module percentages when a module is active.
    refreshDetailSummaryCards();
    updateDynamicHeader(activePageId);
}

// =====================================================================
// LIST VIEWS (Table / Cards / Board) shared by the Projects and Modules pages
// =====================================================================
const LIST_VIEW_MODES = ['table', 'cards', 'board'];
const LIST_VIEW_IDS = {
    projects: { table: 'ap-view-table', cards: 'ap-view-cards', board: 'ap-view-board', hint: 'ap-view-hint' },
    modules: { table: 'mod-view-table', cards: 'mod-view-cards', board: 'mod-view-board' },
};

/** The remembered view for a list (a per-browser convenience; falls back to the table). */
function readListView(list) {
    try {
        const saved = localStorage.getItem(`axis.view.${list}`);
        return LIST_VIEW_MODES.includes(saved) ? saved : 'table';
    } catch (e) {
        return 'table';
    }
}
const listViews = { projects: readListView('projects'), modules: readListView('modules') };

window.setListView = function(list, mode) {
    if (!LIST_VIEW_MODES.includes(mode)) return;
    listViews[list] = mode;
    try { localStorage.setItem(`axis.view.${list}`, mode); } catch (e) { /* storage unavailable: keep it for this visit */ }
    if (list === 'projects') renderAxisProjectsTable(); else renderProjectsTable();
};

/** Show the container for the list's current view and mark its switch button. */
function applyListView(list) {
    const mode = listViews[list];
    const ids = LIST_VIEW_IDS[list];
    LIST_VIEW_MODES.forEach(m => document.getElementById(ids[m])?.classList.toggle('hidden', m !== mode));
    if (ids.hint) document.getElementById(ids.hint)?.classList.toggle('sm:inline', mode === 'table');
    document.querySelectorAll(`[data-list-view^="${list}:"]`).forEach(btn => {
        const active = btn.dataset.listView === `${list}:${mode}`;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    return mode;
}

/** Keep a "Sort by" select in step with the table's sort (header clicks can pick orders the select doesn't list). */
function syncSortSelect(selectId, sort) {
    const select = document.getElementById(selectId);
    if (!select) return;
    const value = `${sort.key}:${sort.dir}`;
    select.value = [...select.options].some(o => o.value === value) ? value : '';
}

const STATUS_SELECT_BASE = 'axis-status-select border text-xs font-medium pl-2.5 pr-6 py-1 rounded-full cursor-pointer focus:outline-none';
const statusSelectClass = status => `${PROJECT_STATUS_STYLES[status] || PROJECT_STATUS_STYLES['Processing']} ${STATUS_SELECT_BASE}`;

function statusSelectHtml(onchange, status, label, id = '') {
    return `<select ${id ? `id="${id}"` : ''} onclick="event.stopPropagation()" onchange="${onchange}" aria-label="Status of ${label}"
        class="${statusSelectClass(status)}">${workStatusOptions(status)}</select>`;
}

/** Leaders edit status inline; everyone else sees the same value as a read-only badge. */
function moduleStatusControlHtml(p, moduleName, onchange) {
    if (canManageModules) {
        return statusSelectHtml(onchange, p.status, moduleName);
    }

    const status = p.status || 'Processing';
    const style = PROJECT_STATUS_STYLES[status] || PROJECT_STATUS_STYLES['Processing'];
    return `<span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium ${style}" title="Status of ${moduleName}" aria-label="Status of ${moduleName}">${escapeHtml(status)}</span>`;
}

/** Leaders edit top-level project status inline; everyone else sees a read-only badge. */
function projectStatusControlHtml(onchange, status, label) {
    if (canManageProjects) {
        return statusSelectHtml(onchange, status, label);
    }

    const safeStatus = status || 'Processing';
    const style = PROJECT_STATUS_STYLES[safeStatus] || PROJECT_STATUS_STYLES['Processing'];
    return `<span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium ${style}" title="Status of ${label}" aria-label="Status of ${label}">${escapeHtml(safeStatus)}</span>`;
}

function progressBarHtml(pct, title = `${pct}% complete`) {
    const barColor = pct >= 90 ? 'bg-emerald-400' : pct >= 60 ? 'bg-sky-400' : pct >= 40 ? 'bg-violet-400' : 'bg-amber-400';
    return `<div class="flex items-center gap-2" title="${escapeHtml(title)}">
        <div class="flex-1 h-1.5 rounded-full bg-white/[0.08] overflow-hidden"><div class="h-full rounded-full ${barColor}" style="width: ${pct}%"></div></div>
        <span class="text-xs font-mono font-semibold text-slate-200 w-9 text-right">${pct}%</span>
    </div>`;
}

/**
 * Video products, main tasks and projects used to hide their progress. Progress is tracked for them like
 * everything else again, so these checks always answer no. The callers are kept so the old behaviour can
 * be switched back on in one place.
 */
function isVideoProduct() {
    return false;
}

function isVideoMainTask() {
    return false;
}

function isVideoProject() {
    return false;
}

/** Hover text for a module's bar: where the number comes from and how to move it. */
function moduleProgressExplain(m) {
    const tasks = m.tasks || [];
    const pct = Math.round(computeProjectCompletion(m));
    if (tasks.length === 0) return `${pct}%: no tasks yet. Add tasks to track progress.`;
    const values = tasks.map(t => `${formatProgressValue(t.progress)}%`);
    const listed = values.length > 6 ? `${values.slice(0, 6).join(', ')}, …` : values.join(', ');
    return `${pct}%: average of ${tasks.length} task${tasks.length === 1 ? '' : 's'} (${listed}). Update its tasks to change it.`;
}

/** Hover text for a project's bar: the average of its products. */
function projectProgressExplain(ap) {
    const mods = modulesOfProject(ap.id);
    const pct = Math.round(axisProjectProgress(ap.id));
    if (mods.length === 0) return `${pct}%: no products yet. Add products and tasks to track progress.`;
    const values = mods.map(m => `${m.name} ${Math.round(computeProjectCompletion(m))}%`);
    const listed = values.length > 4 ? `${values.slice(0, 4).join(', ')}, …` : values.join(', ');
    return `${pct}%: average of ${mods.length} product${mods.length === 1 ? '' : 's'} (${listed}). Update their tasks to change it.`;
}

/**
 * When a project/module status disagrees with the progress worked out from its tasks,
 * say how — so the status can't quietly drift from the real work. Null when they agree.
 */
function statusMismatchText(status, pct, itemCount, itemWord) {
    if (status === 'Finished' && pct < 100) return `Marked Finished, but its ${itemWord}s are only ${pct}% done.`;
    if (status === 'Not yet started' && pct > 0) return `Marked Not yet started, but its ${itemWord}s are already ${pct}% done.`;
    if (status === 'Processing' && itemCount > 0 && pct >= 100) return `Every ${itemWord} is done. Mark it Finished?`;
    return null;
}

function statusMismatchHtml(text) {
    if (!text) return '';
    return `<span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-amber-500/15 text-amber-300 shrink-0" title="${escapeHtml(text)}" role="img" aria-label="${escapeHtml(text)}">
        <i class="fa-solid fa-triangle-exclamation text-[10px]" aria-hidden="true"></i>
    </span>`;
}

/** A row of initials that shows the names when touched: the stack is the trigger of the team popover. */
function avatarTeamTriggerHtml(names, innerHtml) {
    return `<button type="button" class="axis-team-trigger flex items-center" data-team="${escapeHtml(JSON.stringify(names))}" onclick="event.stopPropagation(); toggleTeamPopover(this)" onkeydown="event.stopPropagation()" aria-haspopup="dialog" aria-expanded="false" aria-label="Show who is on the team (${names.length})">${innerHtml}</button>`;
}

/** The team as a stack of round avatars (photo or initials) with "+N" for the rest; touching it shows the names. */
function avatarStackHtml(names, max = TEAM_PREVIEW_LIMIT) {
    if (!names.length) return '<span class="text-xs text-slate-500 whitespace-nowrap">No one yet</span>';
    const shown = names.slice(0, max);
    return avatarTeamTriggerHtml(names, `
        ${shown.map(n => `<span class="-ml-1.5 first:ml-0 inline-flex rounded-full ring-2 ring-[#0D2650]" title="${escapeHtml(n)}">${personAvatarHtml(n, null, 'w-6 h-6')}</span>`).join('')}
        ${names.length > max ? `<span class="w-6 h-6 -ml-1.5 rounded-full ring-2 ring-[#0D2650] bg-white/10 text-slate-300 text-[10px] font-semibold inline-flex items-center justify-center">+${names.length - max}</span>` : ''}`);
}

const shortDate = iso => iso ? new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';

/** A team shows this many people up front; the rest sit behind "View all". */
const TEAM_PREVIEW_LIMIT = 5;
let productTeamExpanded = false;

/** Names of a product's team: the first few, then a "View all" toggle for the rest. */
function renderProductTeamNames() {
    const el = document.getElementById('md-team-names');
    if (!el) return;
    const team = projects.find(x => x.id === activeProjectId)?.team || [];
    if (!team.length) {
        el.textContent = 'No one yet';
        return;
    }
    const shown = productTeamExpanded ? team : team.slice(0, TEAM_PREVIEW_LIMIT);
    const toggle = team.length > TEAM_PREVIEW_LIMIT
        ? ` <button type="button" onclick="toggleProductTeam()" class="font-medium text-sky-300 hover:text-sky-200">${productTeamExpanded ? 'Show fewer' : `View all ${team.length}`}</button>`
        : '';
    el.innerHTML = `${escapeHtml(shown.join(', '))}${toggle}`;
}

window.toggleProductTeam = function() {
    productTeamExpanded = !productTeamExpanded;
    renderProductTeamNames();
};

/** Three status columns; `renderCard` draws one item. */
function boardHtml(items, statusOf, renderCard, emptyText) {
    const dots = { 'Not yet started': 'bg-amber-400', 'Processing': 'bg-sky-400', 'Finished': 'bg-emerald-400' };
    return WORK_STATUSES.map(status => {
        const inColumn = items.filter(item => statusOf(item) === status);
        return `<section class="axis-board-col" aria-label="${status}">
            <header class="flex items-center justify-between px-1 pb-2">
                <span class="flex items-center gap-2 text-xs font-semibold text-slate-200"><span class="w-2 h-2 rounded-full ${dots[status]}"></span>${status}</span>
                <span class="text-xs font-mono text-slate-400">${inColumn.length}</span>
            </header>
            <div class="space-y-2.5">${inColumn.length ? inColumn.map(renderCard).join('') : `<p class="axis-board-empty">${emptyText}</p>`}</div>
        </section>`;
    }).join('');
}

// =====================================================================
// PROJECTS PAGE (`projects`): top level of Project → Module → Task
// =====================================================================
/** Modules that belong to a top-level project. */
function modulesOfProject(projectId) {
    return projects.filter(p => p.projectId === projectId);
}

/** A project's progress: the mean completion of its modules (0 when it has none). */
function axisProjectProgress(projectId) {
    const mods = modulesOfProject(projectId);
    return mods.length ? mods.reduce((sum, p) => sum + computeProjectCompletion(p), 0) / mods.length : 0;
}

/** Name of the project picked in the module list's Project filter, if any. */
function moduleProjectFilterName() {
    const value = document.getElementById('flt-project')?.value;
    if (!value || value === 'all') return '';
    return (axisProjects.find(ap => String(ap.id) === value) || {}).name || '';
}

/** Modules shown on the module list KPIs: those of the picked project, or all of them. */
function scopedModules() {
    const value = document.getElementById('flt-project')?.value;
    return !value || value === 'all' ? projects : projects.filter(p => String(p.projectId) === value);
}

/** Open the module list filtered to one project (or unfiltered when no id is given). */
window.openModulesOfProject = function(projectId) {
    const select = document.getElementById('flt-project');
    if (select) select.value = projectId && axisProjects.some(ap => ap.id === projectId) ? String(projectId) : 'all';
    switchPage('modules');
};

window.resetAxisProjectFilters = function() {
    document.getElementById('ap-flt-search').value = '';
    document.getElementById('ap-flt-status').value = 'all';
    axisProjectSort = { key: 'name', dir: 'asc' };
    document.getElementById('ap-flt-sort').value = 'name:asc';
    renderAxisProjectsTable();
};

window.renderAxisProjectsPage = function() {
    renderAxisProjectKpis();
    renderAxisProjectsTable();
};

function renderAxisProjectKpis() {
    if (!document.getElementById('axis-project-kpi-strip')) return;
    const total = axisProjects.length;
    const byStatus = status => axisProjects.filter(ap => ap.status === status).length;
    const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

    // 1. Projects — total, split by status
    const segments = [
        { label: 'Processing', count: byStatus('Processing'), opacity: 1 },
        { label: 'Finished', count: byStatus('Finished'), color: '#34D399' },
        { label: 'Not yet started', count: byStatus('Not yet started'), color: '#FBBF24' },
    ];
    setKpiValue(document.getElementById('kpi-ap-total'), total);
    setKpiText('kpi-ap-total-desc', total ? segments.filter(seg => seg.count).map(seg => `${seg.count} ${seg.label.toLowerCase()}`).join(' · ') : 'No projects yet');
    document.getElementById('kpi-ap-total-visual').innerHTML = total ? kpiBarHtml(segments, `Projects: ${segments.map(seg => `${seg.count} ${seg.label.toLowerCase()}`).join(', ')}`) : '';
    document.getElementById('kpi-ap-total-footer').innerHTML = `<span>${plural(total, 'project')}</span>`;

    // 2. Modules — how many modules sit under the projects, one bar segment per project
    const counts = axisProjects.map(ap => ({ label: ap.name, count: modulesOfProject(ap.id).length }));
    const moduleTotal = projects.length;
    setKpiValue(document.getElementById('kpi-ap-modules'), moduleTotal);
    setKpiText('kpi-ap-modules-desc', `Across ${plural(total, 'project')}`);
    const opacity = [1, 0.7, 0.45, 0.28, 0.18];
    document.getElementById('kpi-ap-modules-visual').innerHTML = moduleTotal
        ? kpiBarHtml(counts.map((c, i) => ({ ...c, opacity: opacity[Math.min(i, opacity.length - 1)] })), `Products per project: ${counts.map(c => `${c.count} in ${c.label}`).join(', ')}`)
        : '';
    const biggest = [...counts].sort((x, y) => y.count - x.count)[0];
    document.getElementById('kpi-ap-modules-footer').innerHTML = biggest && biggest.count
        ? `<span title="${escapeHtml(biggest.label)}">Most in <span class="text-slate-200">${escapeHtml(biggest.label)}</span></span><span class="text-slate-500 shrink-0">${biggest.count}</span>`
        : '<span>No products yet</span>';

    // 3. Average progress — mean of each project's module completion
    const progress = axisProjects.map(ap => ({ name: ap.name, pct: axisProjectProgress(ap.id) })).sort((x, y) => y.pct - x.pct);
    const avg = total ? progress.reduce((sum, ap) => sum + ap.pct, 0) / total : 0;
    setKpiValue(document.getElementById('kpi-ap-avg'), +avg.toFixed(1), { decimals: 1, unit: '%' });
    setKpiText('kpi-ap-avg-desc', `Average across ${plural(total, 'project')}`);
    document.getElementById('kpi-ap-avg-visual').innerHTML = total
        ? `<div class="axis-kpi-columns" role="img" aria-label="Completion per project, highest to lowest">
            ${progress.map((ap, i) => `<span class="axis-kpi-columns__bar" style="height:${Math.max(4, ap.pct)}%;transition-delay:${i * 40}ms" title="${escapeHtml(ap.name)}: ${Math.round(ap.pct)}%"></span>`).join('')}
           </div>`
        : '';
    document.getElementById('kpi-ap-avg-footer').innerHTML = total
        ? `<span>Lowest <span class="text-slate-200 font-mono">${Math.round(progress[total - 1].pct)}%</span></span><span>Highest <span class="text-slate-200 font-mono">${Math.round(progress[0].pct)}%</span></span>`
        : '<span>No projects yet</span>';

    // 4. Next deadline — the nearest deadline among unfinished projects
    const upcoming = axisProjects
        .filter(ap => ap.deadline && ap.status !== 'Finished')
        .sort((x, y) => x.deadline.localeCompare(y.deadline));
    const next = upcoming[0];
    const nextEl = document.getElementById('kpi-ap-next');
    if (next) {
        const info = deadlineInfo(next);
        nextEl.textContent = new Date(next.deadline + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
        setKpiStatus('ap-next', info.text, info.cls.includes('rose') || info.cls.includes('amber') ? 'warn' : null);
        setKpiText('kpi-ap-next-desc', next.name);
    } else {
        nextEl.textContent = '—';
        setKpiStatus('ap-next', 'None');
        setKpiText('kpi-ap-next-desc', total ? 'No open project has a deadline' : 'No projects yet');
    }
    document.getElementById('kpi-ap-next-visual').innerHTML = '';
    document.getElementById('kpi-ap-next-footer').innerHTML = `<span>${plural(upcoming.length, 'open project')} with a deadline</span>`;

    revealKpiCards('axis-project-kpi-strip');
}

/** Live roll-up of a project's modules: tasks, people, open issues and time elapsed. */
function axisProjectStats(ap) {
    const mods = modulesOfProject(ap.id);
    const tasks = mods.flatMap(p => p.tasks || []);
    const people = new Set();
    mods.forEach(p => { if (p.manager) people.add(p.manager); (p.team || []).forEach(m => people.add(m)); });
    tasks.forEach(t => { if (t.handler) people.add(t.handler); });
    const openIssues = tasks.reduce((sum, t) => sum + (t.issues || []).filter(i => i.status !== 'Resolved').length, 0);
    let elapsed = null;
    if (ap.startDate && ap.deadline) {
        const start = new Date(ap.startDate + 'T00:00:00');
        const end = new Date(ap.deadline + 'T00:00:00');
        const span = end - start;
        elapsed = span > 0 ? Math.min(100, Math.max(0, ((Date.now() - start) / span) * 100)) : 100;
    }
    return {
        mods,
        progress: axisProjectProgress(ap.id),
        tasksTotal: tasks.length,
        tasksDone: tasks.filter(t => t.status === 'Finished').length,
        people: [...people],
        openIssues,
        elapsed,
    };
}

let axisProjectSort = { key: 'name', dir: 'asc' };

/** Reflect a table's sort state on its header buttons (`aria-sort` + arrow icon). */
function syncSortHeaders(attribute, sort) {
    document.querySelectorAll(`[${attribute}]`).forEach(th => {
        const active = th.getAttribute(attribute) === sort.key;
        th.setAttribute('aria-sort', active ? (sort.dir === 'asc' ? 'ascending' : 'descending') : 'none');
        const icon = th.querySelector('i');
        if (icon) icon.className = `fa-solid ${active ? (sort.dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort'}`;
    });
}

/** Next sort state when a header is clicked: same column flips, a new column starts in its natural order. */
function nextSort(current, key, ascendingKeys) {
    return current.key === key
        ? { key, dir: current.dir === 'asc' ? 'desc' : 'asc' }
        : { key, dir: ascendingKeys.includes(key) ? 'asc' : 'desc' };
}

window.setAxisProjectSortFromSelect = function(value) {
    const [key, dir] = value.split(':');
    if (!key) return;
    axisProjectSort = { key, dir };
    renderAxisProjectsTable();
};

window.sortAxisProjects = function(key) {
    axisProjectSort = nextSort(axisProjectSort, key, ['name', 'deadline']);
    renderAxisProjectsTable();
};

const AXIS_STATUS_ORDER = { 'Not yet started': 0, 'Processing': 1, 'Finished': 2 };

window.renderAxisProjectsTable = function() {
    const tbody = document.getElementById('axis-projects-tbody');
    if (!tbody) return;
    const q = (document.getElementById('ap-flt-search')?.value || '').toLowerCase().trim();
    const statusFilter = document.getElementById('ap-flt-status')?.value || 'all';
    const fmt = iso => iso ? new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';

    const rows = axisProjects
        .filter(ap => (statusFilter === 'all' || ap.status === statusFilter)
            && (!q || [ap.name, ap.description, ...modulesOfProject(ap.id).map(m => m.name)].join(' ').toLowerCase().includes(q)))
        .map(ap => ({ ap, st: axisProjectStats(ap) }));

    const sortValue = {
        name: r => r.ap.name.toLowerCase(),
        status: r => AXIS_STATUS_ORDER[r.ap.status] ?? 9,
        progress: r => r.st.progress,
        modules: r => r.st.mods.length,
        tasks: r => r.st.tasksTotal ? r.st.tasksDone / r.st.tasksTotal : -1,
        issues: r => r.st.openIssues,
        deadline: r => r.ap.deadline || '9999-12-31',
    }[axisProjectSort.key];
    const dir = axisProjectSort.dir === 'asc' ? 1 : -1;
    rows.sort((x, y) => {
        const a = sortValue(x), b = sortValue(y);
        return (a < b ? -1 : a > b ? 1 : 0) * dir || x.ap.name.localeCompare(y.ap.name);
    });

    syncSortHeaders('data-ap-sort', axisProjectSort);
    syncSortSelect('ap-flt-sort', axisProjectSort);
    const view = applyListView('projects');

    document.getElementById('axis-projects-showing-text').textContent = `Showing ${rows.length} of ${axisProjects.length} project${axisProjects.length === 1 ? '' : 's'}`;

    const emptyText = axisProjects.length ? 'No projects match these filters' : 'No projects yet. Create one to start adding products.';
    if (!rows.length) {
        AxisPager.hide('projects');
        tbody.innerHTML = `<tr><td colspan="9" class="py-12 text-center text-slate-400">${emptyText}</td></tr>`;
        document.getElementById('ap-view-cards').innerHTML = `<p class="col-span-full py-10 text-center text-sm text-slate-400">${emptyText}</p>`;
        document.getElementById('ap-view-board').innerHTML = boardHtml([], () => null, () => '', 'None');
        return;
    }

    // The status board groups every project by column, so only the table and the cards are paged.
    const pageRows = AxisPager.page('projects', rows, {
        anchor: document.getElementById('ap-view-board'),
        rerender: window.renderAxisProjectsTable,
        signature: JSON.stringify([q, statusFilter, axisProjectSort, view]),
        enabled: view !== 'board',
    });

    if (view === 'cards') {
        document.getElementById('ap-view-cards').innerHTML = pageRows.map(r => renderAxisProjectCard(r)).join('');
        return;
    }
    if (view === 'board') {
        document.getElementById('ap-view-board').innerHTML = boardHtml(rows, r => r.ap.status, r => renderAxisProjectCard(r, true), 'No projects');
        return;
    }

    tbody.innerHTML = pageRows.map(({ ap, st }) => {
        const pct = Math.round(st.progress);
        const barColor = pct >= 90 ? 'bg-emerald-400' : pct >= 60 ? 'bg-sky-400' : pct >= 40 ? 'bg-violet-400' : 'bg-amber-400';
        const due = deadlineInfo(ap);
        const moduleNames = st.mods.map(m => m.name);
        const shownPeople = st.people.slice(0, 4);
        const name = escapeHtml(ap.name);
        const peopleHtml = st.people.length
            ? avatarTeamTriggerHtml(st.people, `
                ${shownPeople.map(n => `<span class="w-7 h-7 -ml-1.5 first:ml-0 rounded-full ring-2 ring-[#0D2650] ${avatarToneFor(n)} text-xs inline-flex items-center justify-center"><i class="fa-solid fa-user" aria-hidden="true"></i></span>`).join('')}
                ${st.people.length > shownPeople.length ? `<span class="w-7 h-7 -ml-1.5 rounded-full ring-2 ring-[#0D2650] bg-white/10 text-slate-300 text-xs font-semibold inline-flex items-center justify-center">+${st.people.length - shownPeople.length}</span>` : ''}`)
            : '<span class="text-xs text-slate-500">No one yet</span>';
        const timeline = st.elapsed === null
            ? `<div class="text-sm text-slate-100">${fmt(ap.startDate)} → ${fmt(ap.deadline)}</div>`
            : `<div class="text-sm text-slate-100 whitespace-nowrap">${fmt(ap.startDate)} <span class="text-slate-500">→</span> ${fmt(ap.deadline)}</div>
               <div class="mt-1.5 h-1 w-full rounded-full bg-white/[0.08] overflow-hidden" title="${Math.round(st.elapsed)}% of the time used">
                   <div class="h-full rounded-full bg-sky-400/70" style="width:${st.elapsed}%"></div>
               </div>`;

        return `
        <tr class="cursor-pointer transition-colors group" ${canManageProjects ? `data-select-id="${ap.id}"` : ''} onclick="openModulesOfProject(${ap.id})">
            <td class="py-3 pl-5 pr-3 axis-sticky-left">
                <div class="w-[240px]">
                    <div class="text-sm font-semibold text-white truncate group-hover:text-sky-300 transition-colors" title="${name}">${name}</div>
                    <div class="text-xs text-slate-400 truncate mt-0.5" title="${escapeHtml(ap.description || '')}">${escapeHtml(ap.description || 'No description')}</div>
                </div>
            </td>
            <td class="py-3 px-3" onclick="event.stopPropagation()">
                <div class="flex items-center gap-1.5">
                    ${projectStatusControlHtml(`updateAxisProjectStatus(${ap.id}, this.value)`, ap.status, name)}
                    ${statusMismatchHtml(statusMismatchText(ap.status, pct, st.mods.length, 'product'))}
                </div>
            </td>
            <td class="py-3 px-3">
                <div class="flex items-center gap-2 w-[120px]" title="${escapeHtml(projectProgressExplain(ap))}">
                    <div class="flex-1 h-1.5 rounded-full bg-white/[0.08] overflow-hidden">
                        <div class="h-full rounded-full ${barColor}" style="width: ${pct}%"></div>
                    </div>
                    <span class="text-xs font-mono font-semibold text-slate-200 w-9 text-right">${pct}%</span>
                </div>
            </td>
            <td class="py-3 px-3">
                <div class="text-sm text-slate-100">${st.mods.length}</div>
                <div class="text-xs text-slate-400 truncate w-[150px] mt-0.5" title="${escapeHtml(moduleNames.join(', '))}">${escapeHtml(moduleNames.join(', ') || 'None yet')}</div>
            </td>
            <td class="py-3 px-3 whitespace-nowrap">
                <span class="text-sm font-mono text-slate-100">${st.tasksDone}</span><span class="text-sm font-mono text-slate-500"> / ${st.tasksTotal}</span>
            </td>
            <td class="py-3 px-3">${peopleHtml}</td>
            <td class="py-3 px-3 whitespace-nowrap">
                ${st.openIssues
                    ? `<span class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-300"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>${st.openIssues} open</span>`
                    : '<span class="text-xs text-slate-500">None</span>'}
            </td>
            <td class="py-3 px-3">
                <div class="w-[230px]">
                    ${timeline}
                    <div class="text-xs mt-1 ${due.cls}">${escapeHtml(due.text)}</div>
                </div>
            </td>
            <td class="py-3 pl-3 pr-5 axis-sticky-right" onclick="event.stopPropagation()">
                <div class="flex items-center justify-end gap-1.5">
                    <button type="button" onclick="openModulesOfProject(${ap.id})" class="axis-row-btn axis-row-btn--label" aria-label="Open the products of ${name}">
                        <span>Products</span><i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
                    </button>
                    <div class="axis-row-actions" role="group" aria-label="Actions for ${name}">
                        ${projectAddModuleButtonHtml(ap)}
                        ${axisProjectManageButtonsHtml(ap, st.mods.length)}
                    </div>
                </div>
            </td>
        </tr>`;
    }).join('');
};

/** One project as a card (Cards view) or a compact card (Board view). */
function renderAxisProjectCard({ ap, st }, compact = false) {
    const name = escapeHtml(ap.name);
    const due = deadlineInfo(ap);
    const actions = `
        <div class="flex items-center justify-between gap-2 pt-3 mt-3 border-t border-white/[0.06]" onclick="event.stopPropagation()">
            <button type="button" onclick="openModulesOfProject(${ap.id})" class="axis-row-btn axis-row-btn--label" aria-label="Open the products of ${name}">
                <span>Products</span><i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
            </button>
            <div class="axis-row-actions" role="group" aria-label="Actions for ${name}">
                ${projectAddModuleButtonHtml(ap)}
                ${axisProjectManageButtonsHtml(ap, st.mods.length)}
            </div>
        </div>`;
    return `
    <article class="axis-list-card" role="button" tabindex="0" onclick="openModulesOfProject(${ap.id})" onkeydown="if(event.key==='Enter'&&event.target===this)openModulesOfProject(${ap.id})">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 class="text-sm font-semibold text-white truncate" title="${name}">${name}</h3>
                <p class="text-xs text-slate-400 mt-0.5 ${compact ? 'truncate' : 'line-clamp-2'}">${escapeHtml(ap.description || 'No description')}</p>
            </div>
            ${compact ? '' : `<div class="flex items-center gap-1.5 shrink-0" onclick="event.stopPropagation()">${projectStatusControlHtml(`updateAxisProjectStatus(${ap.id}, this.value)`, ap.status, name)}${statusMismatchHtml(statusMismatchText(ap.status, Math.round(st.progress), st.mods.length, 'product'))}</div>`}
        </div>
        <div class="mt-3">${progressBarHtml(Math.round(st.progress), projectProgressExplain(ap))}</div>
        <dl class="grid grid-cols-3 gap-x-4 gap-y-2 mt-3 text-xs">
            <div><dt class="text-slate-500">Products</dt><dd class="text-slate-100 font-mono mt-0.5">${st.mods.length}</dd></div>
            <div><dt class="text-slate-500">Tasks done</dt><dd class="text-slate-100 font-mono mt-0.5">${st.tasksDone} / ${st.tasksTotal}</dd></div>
            <div><dt class="text-slate-500">Open issues</dt><dd class="mt-0.5 ${st.openIssues ? 'text-amber-300 font-semibold' : 'text-slate-400'}">${st.openIssues || 'None'}</dd></div>
        </dl>
        <div class="flex items-center justify-between gap-3 mt-3">
            ${avatarStackHtml(st.people)}
            <div class="text-right text-xs">
                <div class="text-slate-300 whitespace-nowrap">${shortDate(ap.deadline)}</div>
                <div class="${due.cls}">${escapeHtml(due.text)}</div>
            </div>
        </div>
        ${compact ? `<div class="mt-3" onclick="event.stopPropagation()">${projectStatusControlHtml(`updateAxisProjectStatus(${ap.id}, this.value)`, ap.status, name)}</div>` : actions}
    </article>`;
}

/** Open the New module drawer with this project already picked. */
window.openAddModuleFor = function(projectId) {
    if (!canAddModules) return;
    openModal('modal-add-project');
    const select = document.getElementById('add-proj-project');
    if (select) select.value = String(projectId);
};

window.exportAxisProjectsCSV = function() {
    const cell = v => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const rows = [['Project', 'Description', 'Status', 'Progress %', 'Products', 'Tasks done', 'Tasks total', 'People', 'Open issues', 'Start date', 'Deadline']];
    axisProjects.forEach(ap => {
        const st = axisProjectStats(ap);
        rows.push([ap.name, ap.description, ap.status, Math.round(st.progress), st.mods.map(m => m.name).join('; '),
            st.tasksDone, st.tasksTotal, st.people.join('; '), st.openIssues, ap.startDate, ap.deadline]);
    });
    const csv = rows.map(r => r.map(cell).join(',')).join('\n');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'Axis_Projects_Export.csv';
    link.click();
    URL.revokeObjectURL(url);
    showToast('Downloaded the project list');
};

let editingAxisProjectId = null;

window.openAxisProjectEdit = function(id) {
    if (!canManageProjects) return;
    const ap = axisProjects.find(x => x.id === id);
    if (!ap) return;
    editingAxisProjectId = id;
    document.getElementById('edit-axis-project-name').value = ap.name;
    document.getElementById('edit-axis-project-start').value = ap.startDate || '';
    document.getElementById('edit-axis-project-deadline').value = ap.deadline || '';
    document.getElementById('edit-axis-project-status').value = ap.status;
    document.getElementById('edit-axis-project-desc').value = ap.description || '';
    AxisDrawer.open('drawer-axis-project-edit', { title: `Edit ${ap.name}` });
};

window.handleUpdateAxisProject = function(e) {
    if (!canManageProjects) return;
    e.preventDefault();
    const ap = axisProjects.find(x => x.id === editingAxisProjectId);
    if (!ap) return;
    AxisDrawer.submit('drawer-axis-project-edit', async () => {
        const res = await AxisAPI.request(AxisAPI.url('projects.update', ap.id), 'PATCH', {
            name: document.getElementById('edit-axis-project-name').value.trim(),
            start_date: document.getElementById('edit-axis-project-start').value || null,
            deadline: document.getElementById('edit-axis-project-deadline').value || null,
            status: document.getElementById('edit-axis-project-status').value,
            description: document.getElementById('edit-axis-project-desc').value.trim() || null
        });
        Object.assign(ap, res.data);
        projects.filter(p => p.projectId === ap.id).forEach(p => { p.projectName = ap.name; });
        syncAxisProjectOptions();
        closeModal('drawer-axis-project-edit');
        renderAxisProjectsPage();
        renderSetupPage();
        showToast(`Saved ${ap.name}`);
    });
};

window.deleteAxisProject = async function(id) {
    if (!canManageProjects) return;
    const ap = axisProjects.find(x => x.id === id);
    if (!ap) return;
    const moduleCount = modulesOfProject(id).length;
    if (moduleCount) {
        showToast(`${ap.name} still has ${moduleCount} product${moduleCount === 1 ? '' : 's'}. Move or remove them first.`);
        return;
    }
    const confirmed = await AxisDrawer.confirm({
        title: 'Delete this project?',
        breadcrumb: 'Projects',
        message: `${ap.name} has no products. This can't be undone.`,
        confirmLabel: 'Delete project'
    });
    if (!confirmed) return;
    try {
        await AxisAPI.request(AxisAPI.url('projects.destroy', id), 'DELETE');
        axisProjects = axisProjects.filter(x => x.id !== id);
        refreshWorkspaceAfterChange();
        showToast(`Deleted ${ap.name}`);
    } catch (err) {
        AxisAPI.fail(err);
    }
};

// =====================================================================
// PAGE 1: PROJECT LIST TABLE & FILTERS
// =====================================================================
function populateModuleDropdowns() {
    const hdrMod = document.getElementById('header-module-select');

    if (hdrMod) {
        // No "All products" row: the picker always shows a real product, the default one unless a task list is open.
        hdrMod.innerHTML = projects.map(p => `<option value="${p.id}">${escapeHtml(p.name)}</option>`).join('');
        const shown = activePageId === 'task-detail' && projects.some(p => p.id === activeProjectId)
            ? activeProjectId
            : (projects.find(p => p.id === headerProductId) || projects.find(p => p.isDefault) || projects[0])?.id;
        hdrMod.value = shown ? String(shown) : '';
    }
}

/** Choosing a product on the Products page shows that product's Main Task board (not its task list). */
/** Task page back link: a main task's tasks go back to the Main Task board, a product's go back to the products. */
window.leaveTaskPage = function() {
    const p = projects.find(x => x.id === activeProjectId);
    if ((activeMainTaskId || looseTaskView) && p) {
        jumpToProduct(String(p.id));
        return;
    }
    openModulesOfProject(p?.projectId);
};

window.openMainTasksOfProduct = function(productId) {
    jumpToProduct(String(productId));
};

/** Header product picker: shows the Main Task board for the chosen product. */
window.jumpToProduct = function(value) {
    const moduleId = parseInt(value, 10) || null;
    if (!moduleId) return;
    setHeaderProductId(moduleId);
    switchPage('dashboard');
    populateModuleDropdowns();
    renderMainTasksBoard();
};

window.resetProjectFilters = function() {
    // The project stays: this page belongs to it. Only the other filters are cleared.
    document.getElementById('flt-product').value = 'all';
    document.getElementById('flt-status').value = 'all';
    document.getElementById('flt-search').value = '';
    moduleSort = { key: 'custom', dir: 'asc' };
    document.getElementById('flt-sort').value = 'custom:asc';
    renderProjectsTable(true);
    showToast('Filters cleared');
};

window.clearSingleFilter = function(filterKey) {
    if (filterKey === 'project') document.getElementById('flt-project').value = 'all';
    if (filterKey === 'product') document.getElementById('flt-product').value = 'all';
    if (filterKey === 'status') document.getElementById('flt-status').value = 'all';
    if (filterKey === 'search') document.getElementById('flt-search').value = '';
    renderProjectsTable(true);
};

window.scrollToProjectResults = function() {
    const card = document.getElementById('project-list-results-card');
    if (!card) return;
    card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    card.classList.remove('filter-result-flash');
    void card.offsetWidth; // trigger reflow for highlight animation
    card.classList.add('filter-result-flash');
};

window.applyAndNavigateFilters = function() {
    renderProjectsTable(true);
};

function syncActiveFilterUI(filteredCount) {
    const projEl = document.getElementById('flt-project');
    const prodEl = document.getElementById('flt-product');
    const statEl = document.getElementById('flt-status');
    const srchEl = document.getElementById('flt-search');

    renderContextBar();
    const projVal = projEl?.value || 'all';
    const prodVal = prodEl?.value || 'all';
    const statVal = statEl?.value || 'all';
    const srchVal = (srchEl?.value || '').trim();

    // Toggle Clear Search (X) button
    const clearBtn = document.getElementById('flt-clear-search-btn');
    if (clearBtn) {
        clearBtn.classList.toggle('hidden', !srchVal);
    }

    // Build Active Filter Chips
    const chips = [];
    if (prodVal !== 'all') {
        chips.push({ key: 'product', label: `Domain: ${prodVal}` });
    }
    if (statVal !== 'all') {
        chips.push({ key: 'status', label: `Status: ${statVal}` });
    }
    if (srchVal) {
        chips.push({ key: 'search', label: `Search: "${srchVal}"` });
    }

    const chipsBar = document.getElementById('active-filter-chips-bar');
    const chipsList = document.getElementById('active-filter-chips-list');
    if (chipsBar && chipsList) {
        if (chips.length > 0) {
            chipsBar.classList.remove('hidden');
            chipsBar.classList.add('flex');
            chipsList.innerHTML = chips.map(c => `
                <button type="button" onclick="clearSingleFilter(${jsArg(c.key)})" class="axis-filter-chip" title="Remove this filter">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i><span>${escapeHtml(c.label)}</span>
                </button>
            `).join('');
        } else {
            chipsBar.classList.add('hidden');
            chipsBar.classList.remove('flex');
            chipsList.innerHTML = '';
        }
    }

    const matchBadge = document.getElementById('filter-match-badge');
    if (matchBadge) {
        matchBadge.textContent = `Showing ${filteredCount} of ${scopedModules().length} products`;

    }
}

// =====================================================================
// PROJECTS PAGE META PILLS + GLOBAL HEADER SYNC STATUS / REFRESH
// =====================================================================
function peopleOnProjects() {
    const counts = new Map();
    projects.forEach(p => {
        new Set([p.manager, ...(p.team || [])].filter(Boolean)).forEach(name => counts.set(name, (counts.get(name) || 0) + 1));
    });
    return [...counts.entries()];
}

/** Keep the Projects page metadata pills in step with the live data. */
/**
 * Projects page status banner — reflects the real open issue notes
 * (any note not marked Resolved, the same rule as the People KPI card).
 */
function renderAttentionBanner() {
    const title = document.getElementById('axis-attention-title');
    const desc = document.getElementById('axis-attention-desc');
    const icon = document.getElementById('axis-attention-icon');
    if (!title || !desc || !icon) return;

    const affected = projects
        .map(p => ({ name: p.name, open: (p.tasks || []).reduce((n, t) => n + (t.issues || []).filter(i => i.status !== 'Resolved').length, 0) }))
        .filter(p => p.open > 0)
        .sort((a, b) => b.open - a.open);
    const total = affected.reduce((n, p) => n + p.open, 0);
    const toneClasses = ['bg-amber-500/15', 'border-amber-400/30', 'text-amber-300', 'bg-emerald-500/15', 'border-emerald-400/30', 'text-emerald-300'];
    icon.classList.remove(...toneClasses);

    if (total === 0) {
        title.textContent = 'No open issues';
        desc.textContent = 'Every issue note on every product is resolved.';
        icon.classList.add('bg-emerald-500/15', 'border-emerald-400/30', 'text-emerald-300');
        return;
    }

    const names = affected.map(p => p.open > 1 ? `${p.name} (${p.open})` : p.name);
    const listed = names.length <= 3 ? names : [...names.slice(0, 3), `${names.length - 3} more`];
    const sentence = listed.length > 1 ? `${listed.slice(0, -1).join(', ')} and ${listed[listed.length - 1]}` : listed[0];
    title.textContent = `${total} open issue${total === 1 ? '' : 's'} across ${affected.length} product${affected.length === 1 ? '' : 's'}`;
    desc.textContent = `Needs attention: ${sentence}.`;
    icon.classList.add('bg-amber-500/15', 'border-amber-400/30', 'text-amber-300');
}

/** Title of the Products page: the picked project's name, kept in step with the filter and the switcher. */
function renderModulesHeading() {
    const value = document.getElementById('flt-project')?.value || 'all';
    const title = document.getElementById('mod-page-title');
    if (title) title.textContent = moduleProjectFilterName() || 'All projects';
}

/** Project switcher in the Products page title: same menu look as the task page's product switcher. */
function renderMainTaskSwitcher() {
    const list = document.getElementById('mod-switch-list');
    if (!list) return;
    const current = document.getElementById('flt-project')?.value || 'all';
    const rows = [{ id: 'all', name: 'All projects', count: projects.length }]
        .concat(axisProjects.map(ap => ({ id: String(ap.id), name: ap.name, count: modulesOfProject(ap.id).length })));
    list.innerHTML = rows.map(row => `
        <button type="button" role="option" aria-selected="${row.id === current}" data-main-task-option="${row.id}"
            onclick="chooseMainTaskFromSwitcher('${row.id}')" class="axis-module-menu__item${row.id === current ? ' is-current' : ''}">
            <span class="w-1.5 h-1.5 rounded-full shrink-0 bg-sky-400" aria-hidden="true"></span>
            <span class="truncate">${escapeHtml(row.name)}</span>
            <span class="ml-auto text-[11px] text-slate-400 shrink-0">${row.count} ${row.count === 1 ? 'product' : 'products'}</span>
            ${row.id === current ? '<i class="fa-solid fa-check text-[11px] text-sky-300 shrink-0" aria-hidden="true"></i>' : ''}
        </button>`).join('');
}

window.toggleMainTaskSwitcher = function(force) {
    const menu = document.getElementById('mod-switch-menu');
    const btn = document.getElementById('mod-switch-btn');
    if (!menu || !btn) return;
    const open = force ?? menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !open);
    btn.setAttribute('aria-expanded', String(open));
    if (!open) return;
    renderMainTaskSwitcher();
    (menu.querySelector('.is-current') || menu.querySelector('[data-main-task-option]'))?.focus();
};

window.chooseMainTaskFromSwitcher = function(value) {
    toggleMainTaskSwitcher(false);
    document.getElementById('mod-switch-btn')?.focus();
    switchModulesMainTask(value);
};

window.handleMainTaskSwitcherKey = function(e) {
    const options = [...document.querySelectorAll('#mod-switch-list [data-main-task-option]')];
    const idx = options.indexOf(document.activeElement);
    if (e.key === 'Escape') {
        e.preventDefault();
        toggleMainTaskSwitcher(false);
        document.getElementById('mod-switch-btn')?.focus();
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (options.length === 0) return;
        const next = e.key === 'ArrowDown' ? Math.min(options.length - 1, idx + 1) : Math.max(0, idx - 1);
        options[idx === -1 ? 0 : next].focus();
    } else if (e.key === 'Tab') {
        toggleMainTaskSwitcher(false);
    }
};

document.addEventListener('click', e => {
    const menu = document.getElementById('mod-switch-menu');
    if (!menu || menu.classList.contains('hidden')) return;
    if (!e.target.closest('#mod-switch-menu, #mod-switch-btn')) toggleMainTaskSwitcher(false);
});

window.switchModulesMainTask = function(value) {
    const select = document.getElementById('flt-project');
    if (select) select.value = value;
    renderProjectsTable(true);
};

function renderContextBar() {
    const active = document.getElementById('meta-active-count');
    const people = document.getElementById('meta-people-count');
    const scoped = scopedModules();
    if (active) active.textContent = `${scoped.filter(p => p.status === 'Processing').length} active`;
    if (people) {
        const names = new Set();
        scoped.forEach(p => [p.manager, ...(p.team || [])].filter(Boolean).forEach(n => names.add(n)));
        people.textContent = `${names.size} ${names.size === 1 ? 'person' : 'people'}`;
    }
    renderModulesHeading();
    const updatedAt = document.getElementById('meta-updated-at');
    if (updatedAt && updatedAt.dateTime) {
        const at = new Date(updatedAt.dateTime);
        updatedAt.textContent = `${at.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}, ${at.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', hour12: false })}`;
        updatedAt.title = at.toLocaleString();
    }
    renderAttentionBanner();
}

window.refreshWorkspaceData = function(btn) {
    const icon = btn?.querySelector('i');
    if (icon) icon.classList.add('fa-spin');
    const reload = () => window.location.reload();
    if (AxisAPI.pending > 0) {
        showToast('Finishing your last change first…');
        document.addEventListener('axis:sync', function waitForIdle(e) {
            if (e.detail.pending === 0) { document.removeEventListener('axis:sync', waitForIdle); reload(); }
        });
        return;
    }
    reload();
};

// Live save status pill in the top header
document.addEventListener('axis:sync', (e) => {
    const pill = document.getElementById('header-sync-pill');
    const label = document.getElementById('header-sync-label');
    if (!pill || !label) return;
    const icon = pill.querySelector('i');
    if (e.detail.pending > 0) {
        pill.dataset.state = 'saving';
        label.textContent = 'Saving…';
        icon.className = 'fa-solid fa-circle-notch fa-spin';
    } else if (e.detail.failed) {
        pill.dataset.state = 'error';
        label.textContent = "Couldn't save";
        icon.className = 'fa-solid fa-triangle-exclamation';
    } else {
        pill.dataset.state = 'idle';
        label.textContent = 'Up to date';
        icon.className = 'fa-regular fa-circle-check';
    }
    pill.title = label.textContent;
});

// =====================================================================
// EXECUTIVE KPI STRIP (Projects page) — <x-axis.kpi-card> tiles
// Everything here is derived from the live project data. There is no
// historical/time-series data, so the visuals show current breakdowns
// (never trends or invented comparisons).
// =====================================================================
const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Set a KPI number, counting up from its previous value when it changes. */
function setKpiValue(el, value, { decimals = 0, unit = '' } = {}) {
    if (!el) return;
    const unitHtml = unit ? `<span class="axis-kpi__value-unit">${escapeHtml(unit)}</span>` : '';
    const render = v => { el.innerHTML = `${v.toFixed(decimals)}${unitHtml}`; };
    const previous = parseFloat(el.dataset.kpiCurrent);
    el.dataset.kpiCurrent = String(value);
    el.setAttribute('aria-label', `${value.toFixed(decimals)}${unit}`);
    if (Number.isNaN(previous) ? prefersReducedMotion() : (previous === value || prefersReducedMotion())) {
        render(value);
        return;
    }
    const from = Number.isNaN(previous) ? 0 : previous;
    const start = performance.now();
    const duration = 650;
    cancelAnimationFrame(el._kpiFrame);
    const step = now => {
        const t = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - t, 3);
        render(from + (value - from) * eased);
        if (t < 1) el._kpiFrame = requestAnimationFrame(step);
    };
    el._kpiFrame = requestAnimationFrame(step);
}

function setKpiStatus(key, label, tone = null) {
    const badge = document.getElementById(`kpi-${key}-status`);
    if (!badge) return;
    badge.querySelector('[data-kpi-status-label]').textContent = label;
    if (tone) badge.dataset.tone = tone; else delete badge.dataset.tone;
}

function setKpiText(id, text) {
    const el = document.getElementById(id);
    if (el) el.textContent = text;
}

/** Segmented proportion bar + legend. Segments: [{ label, count, opacity|color }]. */
function kpiBarHtml(segments, ariaLabel, legendMax = 0) {
    const total = segments.reduce((sum, seg) => sum + seg.count, 0) || 1;
    const visible = segments.filter(seg => seg.count > 0);
    const segStyle = seg => seg.color ? `background:${seg.color};` : `opacity:${seg.opacity ?? 1};`;
    return `
        <div class="axis-kpi-bar" role="img" aria-label="${escapeHtml(ariaLabel)}">
            ${visible.map((seg, i) => `<span class="axis-kpi-bar__seg" style="flex:${seg.count / total};${segStyle(seg)}transition-delay:${i * 70}ms" title="${escapeHtml(seg.label)}: ${seg.count}"></span>`).join('')}
        </div>
        ${legendMax === 0 ? '' : `<div class="axis-kpi-legend">
            ${visible.slice(0, legendMax).map(seg => `<span class="axis-kpi-legend__item"><span class="axis-kpi-legend__dot" style="${seg.color ? `background:${seg.color}` : `background:rgb(var(--kpi-rgb));opacity:${seg.opacity ?? 1}`}"></span>${escapeHtml(seg.label)} <span class="text-slate-300 font-medium">${seg.count}</span></span>`).join('')}
            ${visible.length > legendMax ? `<span class="axis-kpi-legend__item text-slate-500" title="${escapeHtml(visible.slice(legendMax).map(seg => `${seg.label}: ${seg.count}`).join(', '))}">+${visible.length - legendMax} more</span>` : ''}
        </div>`}`;
}

/**
 * Replay the KPI strip's entrance each time the Projects page is opened:
 * cards fade/rise in with a stagger, numbers count up from 0 and the
 * micro-charts grow in again (renderProjectKpis() then animates them).
 */
function prepareKpiEntrance(stripId = 'project-kpi-strip') {
    const strip = document.getElementById(stripId);
    if (!strip || prefersReducedMotion()) return;
    const cards = [...strip.querySelectorAll('.axis-kpi')];
    cards.forEach((card, i) => {
        clearTimeout(card._entranceTimer);
        card.classList.remove('is-revealed');
        card.classList.add('is-entering');
        card.style.transitionDelay = '0ms';
        const value = card.querySelector('[data-kpi-value]');
        if (value) value.dataset.kpiCurrent = '0';
        // next frames: drop the hidden state with a small stagger
        requestAnimationFrame(() => requestAnimationFrame(() => {
            card.style.transitionDelay = `${i * 70}ms`;
            card.classList.remove('is-entering');
            card._entranceTimer = setTimeout(() => { card.style.transitionDelay = ''; }, 600 + i * 70);
        }));
    });
}

function revealKpiCards(stripId = 'project-kpi-strip') {
    const cards = document.querySelectorAll(`#${stripId} .axis-kpi`);
    if (prefersReducedMotion()) { cards.forEach(c => c.classList.add('is-revealed')); return; }
    requestAnimationFrame(() => requestAnimationFrame(() => cards.forEach(c => c.classList.add('is-revealed'))));
}

function renderProjectKpis() {
    if (!document.getElementById('project-kpi-strip')) return;
    // Scoped to the project picked in the module filter (all modules when none is picked)
    const mods = scopedModules();
    const total = mods.length;
    const byStatus = status => mods.filter(p => p.status === status).length;
    const inProgress = byStatus('Processing');

    // 1. Active products — real processing count, with the full status breakdown
    setKpiValue(document.getElementById('kpi-proj-active'), inProgress);
    setKpiText('kpi-proj-active-desc', `of ${total} product${total === 1 ? '' : 's'} processing`);
    const statusSegments = [
        { label: 'Processing', count: inProgress, opacity: 1 },
        { label: 'Finished', count: byStatus('Finished'), color: '#34D399' },
        { label: 'Not yet started', count: byStatus('Not yet started'), color: '#FBBF24' },
    ];
    document.getElementById('kpi-proj-active-visual').innerHTML = kpiBarHtml(statusSegments, `Product status: ${statusSegments.map(s => `${s.count} ${s.label.toLowerCase()}`).join(', ')}`);
    const notActive = total - inProgress;
    const breakdown = statusSegments.filter(seg => seg.count > 0 && seg.label !== 'Processing').map(seg => `${seg.count} ${seg.label.toLowerCase()}`);
    document.getElementById('kpi-proj-active-footer').innerHTML = `<span title="${escapeHtml(statusSegments.map(seg => `${seg.label}: ${seg.count}`).join(', '))}">${total === 0 ? 'No products yet' : notActive === 0 ? 'Every product is processing' : escapeHtml(breakdown.join(' · '))}</span>`;

    // 2. Products you can see — total, split by domain
    setKpiValue(document.getElementById('kpi-proj-total'), total);
    const productCounts = {};
    mods.forEach(p => { const key = (p.product || 'Other').replace(/^Axis\s+/, ''); productCounts[key] = (productCounts[key] || 0) + 1; });
    const products = Object.entries(productCounts).sort((a, b) => b[1] - a[1]);
    setKpiText('kpi-proj-total-desc', `Across ${products.length} domain${products.length === 1 ? '' : 's'}`);
    const productOpacity = [1, 0.7, 0.45, 0.28, 0.18];
    document.getElementById('kpi-proj-total-visual').innerHTML = kpiBarHtml(
        products.map(([label, count], i) => ({ label, count, opacity: productOpacity[Math.min(i, productOpacity.length - 1)] })),
        `Products by domain: ${products.map(([l, c]) => `${c} ${l}`).join(', ')}`
    );
    const [topProduct, topCount] = products[0] || ['—', 0];
    document.getElementById('kpi-proj-total-footer').innerHTML = total
        ? `<span title="${escapeHtml(topProduct)}">Mostly <span class="text-slate-200">${escapeHtml(topProduct)}</span></span><span class="text-slate-500 shrink-0">${Math.round((topCount / total) * 100)}%</span>`
        : '<span>No products yet</span>';

    // 3. Average progress — mean of product completion, with one bar per product
    const completions = mods.map(p => computeProjectCompletion(p));
    const avg = total ? completions.reduce((s, v) => s + v, 0) / total : 0;
    setKpiValue(document.getElementById('kpi-proj-avg'), +avg.toFixed(1), { decimals: 1, unit: '%' });
    setKpiText('kpi-proj-avg-desc', `Average across ${total} product${total === 1 ? '' : 's'}`);
    const sorted = mods.map((p, i) => ({ name: p.name, pct: completions[i] })).sort((a, b) => b.pct - a.pct);
    document.getElementById('kpi-proj-avg-visual').innerHTML = `
        <div class="axis-kpi-columns" role="img" aria-label="Completion per product, highest to lowest">
            ${sorted.map((p, i) => `<span class="axis-kpi-columns__bar" style="height:${Math.max(4, p.pct)}%;transition-delay:${i * 40}ms" title="${escapeHtml(p.name)}: ${Math.round(p.pct)}%"></span>`).join('')}
        </div>`;
    document.getElementById('kpi-proj-avg-footer').innerHTML = total
        ? `<span>Lowest <span class="text-slate-200 font-mono">${Math.round(sorted[sorted.length - 1].pct)}%</span></span><span>Highest <span class="text-slate-200 font-mono">${Math.round(sorted[0].pct)}%</span></span>`
        : '<span>No products yet</span>';

    // 4. People on products — unique leads + team members; status from real open issue notes
    const people = new Set();
    const leads = new Set();
    mods.forEach(p => {
        if (p.manager) { people.add(p.manager); leads.add(p.manager); }
        (p.team || []).forEach(m => people.add(m));
    });
    setKpiValue(document.getElementById('kpi-proj-squad'), people.size);
    setKpiText('kpi-proj-squad-desc', `${leads.size} lead${leads.size === 1 ? '' : 's'} · ${people.size - leads.size} teammate${people.size - leads.size === 1 ? '' : 's'}`);
    const shown = [...people].slice(0, 6);
    document.getElementById('kpi-proj-squad-visual').innerHTML = `
        <div class="axis-kpi-avatars" role="img" aria-label="${escapeHtml([...people].join(', '))}">
            ${shown.map(name => `<span class="${avatarToneFor(name)}" title="${escapeHtml(name)}">${escapeHtml(initialsOf(name))}</span>`).join('')}
            ${people.size > shown.length ? `<span class="bg-white/10 text-slate-300">+${people.size - shown.length}</span>` : ''}
        </div>`;
    const openIssues = mods.flatMap(p => (p.tasks || []).flatMap(t => (t.issues || []).filter(i => i.status !== 'Resolved')));
    const projectsWithIssues = mods.filter(p => (p.tasks || []).some(t => (t.issues || []).some(i => i.status !== 'Resolved'))).length;
    if (openIssues.length === 0) {
        setKpiStatus('proj-squad', 'Healthy');
        document.getElementById('kpi-proj-squad-footer').innerHTML = '<span title="Based on task notes">No open blockers</span>';
    } else {
        setKpiStatus('proj-squad', `${openIssues.length} open`, 'warn');
        document.getElementById('kpi-proj-squad-footer').innerHTML = `<span title="Based on task notes"><span class="text-amber-300">${openIssues.length} open issue${openIssues.length === 1 ? '' : 's'}</span> across ${projectsWithIssues} product${projectsWithIssues === 1 ? '' : 's'}</span>`;
    }

    revealKpiCards();
}

/** Whether a module passes the current Modules page filters. Shared by the list and the create flow. */
function moduleMatchesModuleFilters(p) {
    const value = id => document.getElementById(id)?.value || 'all';
    const projVal = value('flt-project');
    const prodVal = value('flt-product');
    const statVal = value('flt-status');
    const srchVal = (document.getElementById('flt-search')?.value || '').toLowerCase().trim();

    return (projVal === 'all' || Number(p.projectId) === parseInt(projVal, 10))
        && (prodVal === 'all' || p.product === prodVal)
        && (statVal === 'all' || p.status === statVal)
        && (!srchVal || [p.name, p.code, p.manager, ...(p.team || [])]
            .join(' ').toLowerCase().includes(srchVal));
}

/**
 * The overall above the product list: four figures for every product in the selected project (all projects when none is selected); the status, product and search filters do not change them. Every figure has
 * the same three lines (value, a bar, a legend) so the cells line up, and the legend says where the number comes from.
 */
function renderProductsOverall(mods) {
    const box = document.getElementById('products-overall');
    if (!box) return;
    const GREEN = '#34d399';
    const BLUE = '#38bdf8';
    const AMBER = '#fbbf24';
    const TRACK = 'rgba(148, 163, 184, 0.2)';
    const tasks = mods.flatMap(p => p.tasks || []);
    const issues = tasks.flatMap(t => t.issues || []);
    const openIssues = issues.filter(i => i.status !== 'Resolved').length;
    const productsWithOpen = mods.filter(p => (p.tasks || []).some(t => (t.issues || []).some(i => i.status !== 'Resolved'))).length;
    const countOf = (list, status) => list.filter(row => row.status === status).length;
    const productsRunning = countOf(mods, 'Processing');
    const productsDone = countOf(mods, 'Finished');
    const tasksDone = countOf(tasks, 'Finished');
    const tasksRunning = countOf(tasks, 'Processing');
    const perProduct = mods.map(p => Math.round(computeProjectCompletion(p)));
    const progress = perProduct.length ? Math.round(perProduct.reduce((sum, value) => sum + value, 0) / perProduct.length) : 0;

    const bar = parts => {
        const total = parts.reduce((sum, part) => sum + part.n, 0);
        const spans = total ? parts.filter(part => part.n > 0).map(part => '<span style="width:' + (part.n / total * 100) + '%;background:' + part.color + '"></span>').join('') : '';
        return '<div class="axis-overall__bar" aria-hidden="true">' + spans + '</div>';
    };
    const legend = parts => '<div class="axis-overall__legend">' + parts.map(part =>
        '<span>' + (part.color ? '<i style="background:' + part.color + '" aria-hidden="true"></i>' : '') + part.text + '</span>').join('') + '</div>';
    // Same card look and accent colours as the Projects page figures (axis-kpi): title with an icon tile, then the value.
    const item = (accent, icon, label, value, barParts, legendParts) => '<div class="axis-overall__item axis-kpi axis-kpi--' + accent + '">'
        + '<div class="flex items-start justify-between gap-3"><dt class="axis-kpi__title">' + label + '</dt>'
        + '<span class="axis-kpi__icon" aria-hidden="true"><i class="fa-solid ' + icon + '"></i></span></div>'
        + '<dd class="axis-overall__value axis-kpi__value">' + value + '</dd>' + bar(barParts) + legend(legendParts) + '</div>';

    const waitingProducts = mods.length - productsRunning - productsDone;
    const waitingTasks = tasks.length - tasksDone - tasksRunning;
    const productIds = mods.map(p => p.id);
    const scopedMainTasks = mainTasks.filter(mt => (mt.productIds || []).some(id => productIds.includes(id)));
    const mainDone = countOf(scopedMainTasks, 'Finished');
    const mainRunning = countOf(scopedMainTasks, 'Processing');
    const mainWaiting = scopedMainTasks.length - mainDone - mainRunning;
    box.innerHTML = [
        item('cyan', 'fa-cubes', 'Products', mods.length,
            [{ n: productsRunning, color: BLUE }, { n: productsDone, color: GREEN }, { n: waitingProducts, color: AMBER }],
            [{ color: BLUE, text: productsRunning + ' processing' }, { color: GREEN, text: productsDone + ' finished' }, { color: AMBER, text: waitingProducts + ' not started' }]),
        item('emerald', 'fa-list-check', 'Main tasks done', mainDone + '<span class="axis-overall__total"> / ' + scopedMainTasks.length + '</span>',
            [{ n: mainDone, color: GREEN }, { n: mainRunning, color: BLUE }, { n: mainWaiting, color: AMBER }],
            [{ color: GREEN, text: mainDone + ' finished' }, { color: BLUE, text: mainRunning + ' processing' }, { color: AMBER, text: mainWaiting + ' not started' }, { text: 'Tasks ' + tasksDone + ' / ' + tasks.length + ' done' }]),
        item('violet', 'fa-chart-line', 'Progress', progress + '%',
            [{ n: progress, color: 'var(--axis-overall-accent, ' + BLUE + ')' }, { n: 100 - progress, color: TRACK }],
            [{ text: 'Average of the products' }, { text: 'Lowest ' + (perProduct.length ? Math.min(...perProduct) : 0) + '%' }, { text: 'Highest ' + (perProduct.length ? Math.max(...perProduct) : 0) + '%' }]),
        item('amber', 'fa-bug', 'Open issues', openIssues,
            [{ n: openIssues, color: AMBER }, { n: issues.length - openIssues, color: GREEN }],
            issues.length === 0
                ? [{ text: 'No issues logged' }]
                : [{ color: AMBER, text: openIssues + ' open' }, { color: GREEN, text: (issues.length - openIssues) + ' resolved' }]
                    .concat(openIssues ? [{ text: productsWithOpen + ' of ' + mods.length + ' products' }] : [])),
    ].join('');
}

window.renderProjectsTable = function(shouldScroll = false) {
    const tbody = document.getElementById('projects-tbody');
    if (!tbody) return;

    renderProjectKpis();

    const projVal = document.getElementById('flt-project')?.value || 'all';
    const filtered = projects.filter(moduleMatchesModuleFilters);
    renderProductsOverall(projects.filter(p => projVal === "all" || Number(p.projectId) === parseInt(projVal, 10)));

    syncActiveFilterUI(filtered.length);
    renderContextBar();

    if (shouldScroll) {
        scrollToProjectResults();
    }

    const moduleView = applyListView('modules');
    if (filtered.length === 0) {
        const emptyText = projects.length === 0 ? 'No products yet. Create a project, then add a product to it.' : 'No products match these filters';
        document.getElementById('mod-view-cards').innerHTML = `<p class="col-span-full py-10 text-center text-sm text-slate-400">${emptyText}</p>`;
        document.getElementById('mod-view-board').innerHTML = boardHtml([], () => null, () => '', 'None');
        tbody.innerHTML = projects.length === 0
            ? `<tr><td colspan="9" class="py-12 text-center text-slate-400">No products yet. Create a project, then add a product to it.</td></tr>`
            : `<tr><td colspan="9" class="py-12 text-center text-slate-400">No products match these filters</td></tr>`;
        document.getElementById('projects-showing-text').textContent = `Showing 0 of ${projects.length} products`;
        AxisPager.hide('products');
        return;
    }

    const sortValue = {
        custom: p => Number(p.sortOrder) || 9999,
        name: p => p.name.toLowerCase(),
        status: p => AXIS_STATUS_ORDER[p.status] ?? 9,
        progress: p => computeProjectCompletion(p),
        lead: p => (p.manager || '').toLowerCase(),
        tasks: p => moduleStats(p).tasksTotal ? moduleStats(p).tasksDone / moduleStats(p).tasksTotal : -1,
        issues: p => moduleStats(p).openIssues,
        deadline: p => p.deadline || '9999-12-31',
    }[moduleSort.key];
    const dir = moduleSort.dir === 'asc' ? 1 : -1;
    const sorted = [...filtered].sort((x, y) => {
        const a = sortValue(x), b = sortValue(y);
        if (moduleSort.key === 'custom') return a - b || x.id - y.id;
        return (a < b ? -1 : a > b ? 1 : 0) * dir || x.name.localeCompare(y.name);
    });
    syncSortHeaders('data-mod-sort', moduleSort);
    syncSortSelect('flt-sort', moduleSort);
    // The status board groups every product by column, so only the table and the cards are paged.
    const pageProducts = AxisPager.page('products', sorted, {
        anchor: document.getElementById('mod-view-board'),
        rerender: () => window.renderProjectsTable(),
        signature: JSON.stringify([['flt-project', 'flt-product', 'flt-status', 'flt-search'].map(id => document.getElementById(id)?.value || ''), moduleSort, moduleView]),
        enabled: moduleView !== 'board',
    });
    if (moduleView === 'cards') {
        document.getElementById('mod-view-cards').innerHTML = pageProducts.map(p => productCardHtml(p)).join('');
    } else if (moduleView === 'board') {
        document.getElementById('mod-view-board').innerHTML = boardHtml(sorted, p => p.status, p => renderModuleCard(p, true, projVal === 'all'), 'No products');
    } else {
        tbody.innerHTML = pageProducts.map(p => renderProjectRow(p, projVal === 'all')).join('');
    }

    document.getElementById('projects-showing-text').textContent = `Showing ${filtered.length} of ${projects.length} products`;
};

const AVATAR_TONES = [
    'bg-sky-500/25 text-sky-200',
    'bg-emerald-500/25 text-emerald-200',
    'bg-violet-500/25 text-violet-200',
    'bg-amber-500/25 text-amber-200',
    'bg-rose-500/25 text-rose-200',
];

const PRODUCT_DOTS = {
    'Axis Core Suite': 'bg-emerald-400',
    'Axis Hospitality PMS': 'bg-indigo-400',
    'Axis Commercial POS': 'bg-amber-400',
    'Axis Enterprise Finance': 'bg-cyan-400',
};

const PROJECT_STATUS_STYLES = {
    'Processing': 'bg-sky-500/15 text-sky-200 border-sky-400/30',
    'Finished': 'bg-emerald-500/15 text-emerald-200 border-emerald-400/30',
    'Not yet started': 'bg-amber-500/15 text-amber-200 border-amber-400/30',
};

function initialsOf(name) {
    return String(name || '?').split(/\s+/).filter(Boolean).map(w => w[0]).join('').substring(0, 2).toUpperCase();
}

/**
 * Round avatar for a person: their profile photo when the team record has one, otherwise coloured initials.
 * `id` (user id) is preferred over `name` for the lookup.
 */
function personAvatarHtml(name, id, sizeClass = 'w-8 h-8', tone = null) {
    const member = (teamMembers || []).find(m => (id && String(m.id) === String(id)) || (!id && name && m.name === name));
    if (member?.avatarUrl) {
        return `<img src="${escapeHtml(member.avatarUrl)}" alt="" aria-hidden="true" loading="lazy" class="${sizeClass} rounded-full object-cover shrink-0 border border-sky-400/25 bg-sky-500/10">`;
    }
    return `<span class="${sizeClass} rounded-full ${tone || avatarToneFor(name)} text-xs font-semibold inline-flex items-center justify-center shrink-0" aria-hidden="true">${escapeHtml(initialsOf(name))}</span>`;
}

/** Stable colour per person so the same name always gets the same avatar tone. */
function avatarToneFor(name) {
    let hash = 0;
    for (const ch of String(name || '')) hash = (hash * 31 + ch.charCodeAt(0)) >>> 0;
    return AVATAR_TONES[hash % AVATAR_TONES.length];
}

/**
 * A fixed colour per leader, taken from their place in the leader list (not a name hash),
 * so different leaders get different colours. Returns null for anyone who is not a leader.
 */
function leaderToneFor(userId) {
    const leaderIds = teamMembers.filter(m => m.position === 'leader').map(m => m.id).sort((a, b) => a - b);
    const index = leaderIds.indexOf(Number(userId));
    return index === -1 ? null : AVATAR_TONES[index % AVATAR_TONES.length];
}

/** Chips for the leaders who assigned tasks in a product, each in that leader's colour, busiest first. */
function productAssignersHtml(tasks) {
    const counts = new Map();
    tasks.forEach(task => {
        if (task.assignedById) counts.set(task.assignedById, (counts.get(task.assignedById) || 0) + 1);
    });
    if (!counts.size) return '<span class="text-slate-400">No one yet</span>';

    return [...counts.entries()]
        .map(([id, count]) => ({ id, count, name: employeeName(id) || 'Former leader' }))
        .sort((a, b) => b.count - a.count || a.name.localeCompare(b.name))
        .map(({ id, count, name }) => `
            <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-medium ${leaderToneFor(id) || 'bg-white/10 text-slate-300'}"
                  title="${escapeHtml(name)} assigned ${count} task${count === 1 ? '' : 's'}">
                ${escapeHtml(name)}<span class="opacity-70">${count}</span>
            </span>`)
        .join('');
}

/** Days until the deadline, computed live (stored labels go stale). */
function deadlineInfo(p) {
    if (p.status === 'Finished') {
        return p.maintEnd && p.maintEnd !== '-'
            ? { text: `Until ${p.maintEnd}`, title: `Support until ${p.maintEnd}`, cls: 'text-teal-300/80' }
            : { text: 'Done', cls: 'text-slate-500' };
    }
    if (!p.deadline) return { text: 'No deadline', cls: 'text-slate-500' };
    const today = new Date(); today.setHours(0, 0, 0, 0);
    const due = new Date(p.deadline + 'T00:00:00');
    const days = Math.round((due - today) / 86400000);
    if (days < 0) return { text: `${-days} day${days === -1 ? '' : 's'} late`, cls: 'text-rose-300' };
    if (days === 0) return { text: 'Due today', cls: 'text-amber-300' };
    return { text: `${days} day${days === 1 ? '' : 's'} left`, cls: days <= 14 ? 'text-amber-300' : 'text-emerald-300' };
}

let moduleSort = { key: 'custom', dir: 'asc' };
let moduleDragId = null;

window.setModuleSortFromSelect = function(value) {
    const [key, dir] = value.split(':');
    if (!key) return;
    moduleSort = { key, dir };
    renderProjectsTable();
};

window.sortModules = function(key) {
    moduleSort = nextSort(moduleSort, key, ['name', 'lead', 'deadline']);
    renderProjectsTable();
};

/** Drag handle shown on module rows/cards for users who can reorder the list. */
function moduleDragHandle(name, compact = false) {
    if (!canReorderModules) return '';
    return `<button type="button" data-module-drag-handle onclick="event.stopPropagation()" onkeydown="handleModuleDragKeydown(event)"
        class="axis-module-drag ${compact ? '-mt-0.5' : ''}" title="Drag to reorder · Arrow Up/Down when focused"
        aria-label="Drag ${name} to reorder; press Arrow Up or Arrow Down to move it" aria-keyshortcuts="ArrowUp ArrowDown">
        <i class="fa-solid fa-grip-vertical text-[11px]" aria-hidden="true"></i>
    </button>`;
}

function moduleItemsContainer(zone) {
    return zone.id === 'mod-view-table' ? document.getElementById('projects-tbody') : zone;
}

/** Keyboard equivalent of dragging: move the focused module one place in its view. */
window.handleModuleDragKeydown = function(event) {
    if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;

    const handle = event.target.closest?.('[data-module-drag-handle]');
    const item = handle?.closest('[data-module-id]');
    const zone = item?.closest('[id^="mod-view-"]');
    if (!handle || !item || !zone) return;

    const scope = zone.id === 'mod-view-board' ? item.closest('.axis-board-col') : zone;
    const container = scope ? moduleItemsContainer(scope) : null;
    if (!container) return;

    const items = [...container.querySelectorAll('[data-module-id]')];
    const index = items.indexOf(item);
    const neighbour = items[index + (event.key === 'ArrowUp' ? -1 : 1)];
    if (!neighbour) return;

    event.preventDefault();
    event.stopPropagation();
    const movedId = item.dataset.moduleId;
    const focusMovedHandle = () => zone.querySelector(`[data-module-id="${movedId}"] [data-module-drag-handle]`)?.focus({ preventScroll: true });
    saveModuleOrder(container, Number(movedId), {
        element: neighbour,
        after: event.key === 'ArrowDown',
    }, focusMovedHandle);
    focusMovedHandle();
};

function moduleDragScope(event, zone) {
    if (zone.id === 'mod-view-board') {
        return event.target.closest?.('.axis-board-col') || null;
    }

    return zone;
}

/** Find the row/card the pointer is nearest, even when it is over empty space. */
function moduleDropPosition(event, zone) {
    const scope = moduleDragScope(event, zone);
    if (!scope) return null;

    const items = [...scope.querySelectorAll('[data-module-id]')];
    if (!items.length) return null;

    const direct = event.target.closest?.('[data-module-id]');
    const element = direct && scope.contains(direct)
        ? direct
        : items.reduce((nearest, item) => {
            const rect = item.getBoundingClientRect();
            const distance = Math.hypot(
                Math.max(rect.left - event.clientX, 0, event.clientX - rect.right),
                Math.max(rect.top - event.clientY, 0, event.clientY - rect.bottom)
            );
            return !nearest || distance < nearest.distance ? { item, distance } : nearest;
        }, null)?.item;

    if (!element) return null;

    const rect = element.getBoundingClientRect();
    const pointerBelow = event.clientY > rect.top + rect.height / 2;
    const pointerRight = event.clientX > rect.left + rect.width / 2;
    const isCard = zone.id !== 'mod-view-table';
    const after = pointerBelow || (isCard && event.clientY >= rect.top && event.clientY <= rect.bottom && pointerRight);

    return { element, after };
}

function moduleDropAllowed(zone, point) {
    if (!point) return false;
    if (zone.id !== 'mod-view-board') return true;

    const dragged = zone.querySelector(`[data-module-id="${moduleDragId}"]`);
    const draggedColumn = dragged?.closest('.axis-board-col');
    const targetColumn = point.element.closest('.axis-board-col');

    return !draggedColumn || !targetColumn || draggedColumn === targetColumn;
}

function clearModuleDropMarkers() {
    document.querySelectorAll('[data-module-id].is-drop-before, [data-module-id].is-drop-after')
        .forEach(el => el.classList.remove('is-drop-before', 'is-drop-after'));
}

function scrollModuleDropEdges(event) {
    const edge = 56;
    if (event.clientY < edge) {
        window.scrollBy(0, -14);
    } else if (event.clientY > window.innerHeight - edge) {
        window.scrollBy(0, 14);
    }
}

window.handleModuleDragStart = function(event) {
    const item = event.target.closest?.('[data-module-id]');
    if (!item || !item.draggable) return;

    const handle = event.target.closest?.('[data-module-drag-handle]');
    const interactive = event.target.closest?.('button:not([data-module-drag-handle]), select, input, textarea, a');
    if (!handle && interactive) {
        event.preventDefault();
        return;
    }

    const draggedId = Number(item.dataset.moduleId);
    moduleDragId = draggedId;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', String(draggedId));
    // Defer the fade until after the browser has snapshotted the drag image.
    setTimeout(() => {
        if (moduleDragId === draggedId) item.classList.add('is-dragging');
    }, 0);
};

window.handleModuleDragOver = function(event) {
    if (moduleDragId === null) return;

    const zone = event.currentTarget;
    const point = moduleDropPosition(event, zone);
    if (!moduleDropAllowed(zone, point)) {
        clearModuleDropMarkers();
        event.dataTransfer.dropEffect = 'none';
        return;
    }

    event.preventDefault();
    const isSelf = Number(point.element.dataset.moduleId) === moduleDragId;
    event.dataTransfer.dropEffect = isSelf ? 'none' : 'move';
    clearModuleDropMarkers();
    scrollModuleDropEdges(event);

    if (!isSelf) {
        point.element.classList.add(point.after ? 'is-drop-after' : 'is-drop-before');
    }
};

window.handleModuleDrop = function(event) {
    if (moduleDragId === null) return;

    const zone = event.currentTarget;
    const point = moduleDropPosition(event, zone);
    if (!moduleDropAllowed(zone, point)) {
        clearModuleDropMarkers();
        event.dataTransfer.dropEffect = 'none';
        return;
    }

    event.preventDefault();
    const movedId = moduleDragId;
    const itemContainer = moduleItemsContainer(zone);
    handleModuleDragEnd();

    if (Number(point.element.dataset.moduleId) === movedId || !itemContainer) return;
    saveModuleOrder(itemContainer, movedId, point);
};

window.handleModuleDragEnd = function() {
    moduleDragId = null;
    document.querySelectorAll('[data-module-id].is-dragging')
        .forEach(el => el.classList.remove('is-dragging'));
    clearModuleDropMarkers();
};

/** Reorder only the modules the member can see, keeping hidden modules in their relative positions. */
function saveModuleOrder(container, movedId, point, onFailedReorder = null) {
    const targetId = Number(point.element.dataset.moduleId);
    const isVisible = id => Boolean(container.querySelector(`[data-module-id="${id}"]`));
    if (!isVisible(movedId) || !isVisible(targetId) || targetId === movedId) return;

    const remainingIds = projects.map(p => p.id).filter(id => id !== movedId);
    const targetIndex = remainingIds.indexOf(targetId);
    if (targetIndex === -1) return;

    remainingIds.splice(point.after ? targetIndex + 1 : targetIndex, 0, movedId);

    const byId = new Map(projects.map(p => [p.id, p]));
    projects = remainingIds.map(id => byId.get(id)).filter(Boolean);
    projects.forEach((p, index) => { p.sortOrder = index + 1; });
    moduleSort = { key: 'custom', dir: 'asc' };
    renderProjectsTable();

    if (!canManageModules) {
        try {
            localStorage.setItem(localModuleOrderKey, JSON.stringify(projects.map(p => p.id)));
        } catch (_) {
            // Private browsing can disable storage; the in-memory order still applies for this visit.
        }
        showToast('Product order changed for this browser');
        return;
    }

    const previousProjects = projects.map(p => ({ ...p }));
    const previousSort = { ...moduleSort };

    AxisAPI.request(AxisAPI.url('modules.reorder'), 'POST', { ordered_ids: projects.map(p => p.id) })
        .then(() => showToast('Product order saved'))
        .catch(err => AxisAPI.fail(err, () => {
            projects = previousProjects;
            moduleSort = previousSort;
            renderProjectsTable();
            onFailedReorder?.();
        }));
}

function initModuleDragAndDrop() {
    if (!canReorderModules) return;
    ['mod-view-table', 'mod-view-cards', 'mod-view-board'].forEach(id => {
        const zone = document.getElementById(id);
        if (!zone) return;
        zone.addEventListener('dragstart', handleModuleDragStart);
        zone.addEventListener('dragover', handleModuleDragOver);
        zone.addEventListener('drop', handleModuleDrop);
        zone.addEventListener('dragend', handleModuleDragEnd);
        zone.addEventListener('dragleave', event => {
            if (!zone.contains(event.relatedTarget)) clearModuleDropMarkers();
        });
    });
}

/** Task roll-up for one module: finished / total tasks and unresolved issue notes. */
function moduleStats(p) {
    const tasks = p.tasks || [];
    return {
        tasksTotal: tasks.length,
        tasksDone: tasks.filter(t => t.status === 'Finished').length,
        openIssues: tasks.reduce((sum, t) => sum + (t.issues || []).filter(i => i.status !== 'Resolved').length, 0),
    };
}

function moduleAddTaskButtonHtml(p) {
    if (!canCreateTask) return '';
    const name = escapeHtml(p.name);
    return `<button type="button" onclick="openAddTaskFor(${p.id})" class="axis-row-btn" title="Add a task" aria-label="Add a task to ${name}"><i class="fa-solid fa-circle-plus text-xs" aria-hidden="true"></i></button>`;
}

function projectAddModuleButtonHtml(ap) {
    if (!canAddModules) return '';
    const name = escapeHtml(ap.name);
    return `<button type="button" onclick="openAddModuleFor(${ap.id})" class="axis-row-btn" title="Add a product" aria-label="Add a product to ${name}"><i class="fa-solid fa-circle-plus text-xs" aria-hidden="true"></i></button>`;
}

function axisProjectManageButtonsHtml(ap, moduleCount = 0) {
    if (!canManageProjects) return '';
    const name = escapeHtml(ap.name);
    return `<button type="button" onclick="openAxisProjectEdit(${ap.id})" class="axis-row-btn" title="Edit project" aria-label="Edit ${name}">
                <i class="fa-solid fa-pen-to-square text-xs" aria-hidden="true"></i>
            </button>
            <button type="button" onclick="deleteAxisProject(${ap.id})" class="axis-row-btn axis-row-btn--danger" title="${moduleCount ? 'Remove its products before deleting' : 'Delete project'}" aria-label="Delete ${name}">
                <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
            </button>`;
}

function moduleManageButtonsHtml(p) {
    const name = escapeHtml(p.name);
    const detailsButton = `<button type="button" onclick="openProjectDetails(${p.id})" class="axis-row-btn" title="Product details" aria-label="Details of ${name}"><i class="fa-solid fa-circle-info text-xs" aria-hidden="true"></i></button>`;

    return `${detailsButton}${moduleEditDeleteButtonsHtml(p)}`;
}

function moduleEditDeleteButtonsHtml(p) {
    if (!canManageModules) return '';

    const name = escapeHtml(p.name);
    const hasTasks = (p.tasks || []).length > 0;
    return `<button type="button" onclick="openProjectEdit(${p.id})" class="axis-row-btn" title="Edit product" aria-label="Edit ${name}"><i class="fa-solid fa-pen-to-square text-xs" aria-hidden="true"></i></button>
        <button type="button" onclick="deleteModule(${p.id})" class="axis-row-btn axis-row-btn--danger" title="${hasTasks ? 'Remove its tasks before deleting' : 'Delete product'}" aria-label="Delete ${name}"><i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i></button>`;
}

/**
 * The product card shown on the Products page's Cards view (the card Project used to list):
 * progress ring, stats, priority chips, lead, who assigned the tasks, and the action buttons.
 */
/** Fixed names shown as "Priorities by" on the product and main task cards. */
const PRIO_BY_NAMES = 'Madam, CTO, Team';

function productCardHtml(m) {
    const openIssueCount = prod => (prod.tasks || []).reduce(
        (sum, t) => sum + (t.issues || []).filter(i => i.status !== 'Resolved').length, 0);
    const tasks = m.tasks || [];
    const productMainTasks = mainTasks.filter(mt => (mt.productIds || []).includes(m.id));
    const productMainTasksDone = productMainTasks.filter(mt => mt.status === 'Finished').length;
    const done = tasks.filter(t => t.status === 'Finished').length;
    const pct = Math.round(computeProjectCompletion(m));
    const due = deadlineInfo(m);
    const issues = openIssueCount(m);
    const name = escapeHtml(m.name);
    const status = m.status || 'Processing';
    const statusStyle = PROJECT_STATUS_STYLES[status] || PROJECT_STATUS_STYLES['Processing'];
    // Latest change to the product itself, its tasks or any of its main tasks (ISO strings sort in time order)
    const lastUpdate = [m.updatedAt, ...productMainTasks.map(mt => mt.updatedAt)].filter(Boolean).sort().pop() || null;
    const priorityCounts = tasks.reduce((counts, task) => {
        if (['High', 'Medium', 'Low'].includes(task.priority)) {
            counts[task.priority] += 1;
        }
        return counts;
    }, { High: 0, Medium: 0, Low: 0 });
    const progressValue = Math.min(100, Math.max(0, pct));
    const progressCircumference = 2 * Math.PI * 20;
    const progressOffset = progressCircumference * (1 - progressValue / 100);
    const open = `openMainTasksOfProduct(${m.id})`;
    const teamNames = (m.team || []).filter(member => member && member !== m.manager);
    const leadLeader = teamMembers.find(member => member.position === 'leader' && member.name === m.manager);
    const leadTone = leaderToneFor(leadLeader?.id) || avatarToneFor(m.manager);
    const leadTextTone = leadTone.split(' ').find(cls => cls.startsWith('text-')) || 'text-slate-100';
    const statusKey = status === 'Finished' ? 'finished' : status === 'Not yet started' ? 'not-started' : 'processing';
    const ringTone = { finished: 'text-emerald-400', 'not-started': 'text-amber-400', processing: 'text-sky-400' }[statusKey];
    const priorityChip = (label, count, tone) => `
        <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-medium ${tone}" title="${count} ${label.toLowerCase()} priority task${count === 1 ? '' : 's'}">
            <span class="w-1.5 h-1.5 rounded-full bg-current" aria-hidden="true"></span>${label}<span class="font-semibold">${count}</span>
        </span>`;
    return `
        <article class="axis-list-card dash-module-card dash-module-card--${statusKey} min-w-0" role="button" tabindex="0"
                 onclick="${open}" onkeydown="if (event.key === 'Enter' && event.target === this) ${open}"
                 aria-label="Open the main tasks of ${name}">
            <div class="flex items-start justify-between gap-3 min-w-0">
                <div class="min-w-0">
                    <h3 class="text-[15px] font-semibold text-white leading-snug truncate" title="${name}">${name}</h3>
                    ${m.projectName || m.code ? `<p class="axis-card-sub mt-1" title="Project"><i class="fa-solid fa-folder-tree" aria-hidden="true"></i><span class="truncate">${escapeHtml(m.projectName || '')}</span>${m.code ? `<span class="dash-card-code shrink-0">${escapeHtml(m.code)}</span>` : ''}</p>` : ''}
                    <p class="axis-card-sub"><i class="fa-solid fa-user-tie" aria-hidden="true"></i><span class="truncate">Priorities by ${PRIO_BY_NAMES}</span></p>
                    <span class="inline-flex mt-3 rounded-full border px-2 py-0.5 text-[10px] font-medium ${statusStyle}" aria-label="Status: ${escapeHtml(status)}">${escapeHtml(status)}</span>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1.5">
                ${isVideoProduct(m) ? '' : `<svg class="w-14 h-14 shrink-0 ${ringTone}" viewBox="0 0 48 48" role="img" aria-label="${pct}% complete" title="${escapeHtml(moduleProgressExplain(m))}">
                    <circle cx="24" cy="24" r="20" fill="none" stroke="rgba(148, 163, 184, 0.22)" stroke-width="4"></circle>
                    <circle cx="24" cy="24" r="20" fill="none" stroke="currentColor" stroke-width="4"
                            stroke-dasharray="${progressCircumference}" stroke-dashoffset="${progressOffset}"
                            stroke-linecap="round" transform="rotate(-90 24 24)"></circle>
                    <text x="24" y="24" text-anchor="middle" dominant-baseline="central" fill="var(--sales-text)" font-size="10" font-weight="700">${pct}%</text>
                </svg>`}
                    ${lastUpdate ? `<span class="whitespace-nowrap text-[10px] text-slate-400" title="Latest change to this product, its main tasks or any task in it">last update: ${escapeHtml(formatLastUpdate(lastUpdate))}</span>` : ''}
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2 mt-4 text-xs">
                <div class="dash-card-stat">
                    <div class="text-[10px] text-slate-400">Tasks done</div>
                    <div class="mt-0.5 font-semibold text-white"><span class="text-sm">${done}</span><span class="text-slate-400"> / ${tasks.length}</span></div>
                    <div class="mt-1 truncate text-[10px] text-slate-400" title="Main tasks finished of the main tasks in this product">Main tasks <span class="font-semibold text-slate-200">${productMainTasksDone} / ${productMainTasks.length}</span></div>
                </div>
                <div class="dash-card-stat">
                    <div class="text-[10px] text-slate-400">Open issues</div>
                    <div class="mt-0.5 text-sm font-semibold ${issues ? 'text-amber-300' : 'text-emerald-300'}">${issues || 'None'}</div>
                </div>
                <div class="dash-card-stat">
                    <div class="text-[10px] text-slate-400">Start date</div>
                    <div class="mt-0.5 font-semibold text-white truncate" title="${m.startDate ? escapeHtml(shortDate(m.startDate)) : 'No start date set'}">${m.startDate ? escapeHtml(shortDate(m.startDate)) : 'Not set'}</div>
                </div>
                <div class="dash-card-stat">
                    <div class="text-[10px] text-slate-400">Deadline</div>
                    <div class="mt-0.5 font-semibold text-white truncate" title="${m.deadline ? escapeHtml(shortDate(m.deadline)) : 'No deadline set'}">${m.deadline ? escapeHtml(shortDate(m.deadline)) : 'Not set'}</div>
                    <div class="text-[10px] truncate ${due.cls}">${escapeHtml(due.text)}</div>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap gap-1.5" aria-label="Tasks by priority">
                ${priorityChip('High', priorityCounts.High, 'bg-rose-500/15 text-rose-200')}
                ${priorityChip('Medium', priorityCounts.Medium, 'bg-amber-500/15 text-amber-200')}
                ${priorityChip('Low', priorityCounts.Low, 'bg-sky-500/15 text-sky-200')}
            </div>

            <dl class="mt-4 grid grid-cols-[6rem_minmax(0,1fr)] items-center gap-x-3 gap-y-3 border-t border-white/[0.06] pt-4 text-sm">
                <dt class="text-slate-400">Lead</dt>
                <dd class="flex min-w-0 items-center gap-2">
                    <span class="w-6 h-6 rounded-full ${leadTone} text-[10px] font-semibold inline-flex items-center justify-center shrink-0" aria-hidden="true">${escapeHtml(initialsOf(m.manager))}</span>
                    <span class="${leadTextTone} font-medium truncate" title="${escapeHtml(m.manager || '')}">${escapeHtml(m.manager || 'Not set')}</span>
                </dd>
                <dt class="self-start pt-0.5 text-slate-400">Team</dt>
                <dd class="min-w-0">${teamNames.length
                    ? `<button type="button" class="axis-team-trigger flex min-w-0 max-w-full flex-wrap gap-1.5 text-left" data-team="${escapeHtml(JSON.stringify(teamNames))}" onclick="event.stopPropagation(); toggleTeamPopover(this)" onkeydown="event.stopPropagation()" aria-haspopup="dialog" aria-expanded="false" aria-label="Show who is on the team (${teamNames.length})">`
                        + teamNames.slice(0, 3).map(member => `<span class="max-w-full truncate rounded-full bg-white/[0.06] px-2 py-0.5 text-[11px] font-medium text-slate-200">${escapeHtml(member)}</span>`).join('')
                        + (teamNames.length > 3 ? `<span class="rounded-full bg-white/5 px-2 py-0.5 text-[11px] font-medium text-slate-300">+${teamNames.length - 3} more</span>` : '')
                        + '</button>'
                    : '<span class="text-slate-500">Not set</span>'}</dd>
                <dt class="self-start pt-0.5 text-slate-400">Assigned by</dt>
                <dd class="flex min-w-0 flex-wrap gap-1.5">${productAssignersHtml(tasks)}</dd>
            </dl>

            <div class="flex items-center justify-between gap-3 mt-4 pt-3 border-t border-white/[0.06]">
                <div class="axis-row-actions" role="group" aria-label="Actions for ${name}"
                     onclick="event.stopPropagation()" onkeydown="event.stopPropagation()">
                    ${moduleManageButtonsHtml(m)}
                </div>
                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-sky-300" aria-hidden="true">
                    Open tasks <i class="fa-solid fa-arrow-right text-[10px] axis-link-arrow"></i>
                </span>
            </div>
        </article>`;
}

/** One module as a card (Cards view) or a compact card (Board view). */
function renderModuleCard(p, compact = false, showProject = false) {
    const name = escapeHtml(p.name);
    const st = moduleStats(p);
    const due = deadlineInfo(p);
    const people = [p.manager, ...(p.team || [])].filter((n, i, all) => n && all.indexOf(n) === i);
    const actions = `
        <div class="flex items-center justify-between gap-2 pt-3 mt-3 border-t border-white/[0.06]" onclick="event.stopPropagation()">
            <button type="button" onclick="jumpToProduct(${p.id})" class="axis-row-btn axis-row-btn--label" aria-label="Open the main tasks of ${name}">
                <span>Main tasks</span><i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
            </button>
            <div class="axis-row-actions" role="group" aria-label="Actions for ${name}">
                ${moduleAddTaskButtonHtml(p)}
                ${moduleManageButtonsHtml(p)}
            </div>
        </div>`;
    return `
    <article class="axis-list-card" data-module-id="${p.id}" draggable="${canReorderModules ? 'true' : 'false'}" onclick="openMainTasksOfProduct(${p.id})">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                ${moduleDragHandle(name, compact)}
                <span class="w-8 h-8 rounded-lg ${p.badgeClass} font-bold text-xs flex items-center justify-center shrink-0">${escapeHtml(p.projBadge)}</span>
                <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-white truncate" title="${name}">${name}</h3>
                    <p class="text-xs text-slate-400 truncate mt-0.5">${showProject && p.projectName ? `${escapeHtml(p.projectName)} · ` : ''}<span class="font-mono">${escapeHtml(p.code)}</span> · ${escapeHtml((p.product || '').replace(/^Axis\s+/, '') || 'No domain')}</p>
                </div>
            </div>
            ${compact ? '' : `<div class="flex items-center gap-1.5 shrink-0" onclick="event.stopPropagation()">${moduleStatusControlHtml(p, name, `updateProjectStatus(${p.id}, this.value); renderProjectsTable();`)}${isVideoProduct(p) ? '' : statusMismatchHtml(statusMismatchText(p.status, Math.round(computeProjectCompletion(p)), (p.tasks || []).length, 'task'))}</div>`}
        </div>
        ${isVideoProduct(p) ? '' : `<div class="mt-3">${progressBarHtml(Math.round(computeProjectCompletion(p)), moduleProgressExplain(p))}</div>`}
        <dl class="grid grid-cols-3 gap-x-4 gap-y-2 mt-3 text-xs">
            <div class="min-w-0"><dt class="text-slate-500">Lead</dt><dd class="text-slate-100 truncate mt-0.5" title="${escapeHtml(p.manager)}">${escapeHtml(p.manager)}</dd></div>
            <div><dt class="text-slate-500">Tasks done</dt><dd class="text-slate-100 font-mono mt-0.5">${st.tasksDone} / ${st.tasksTotal}</dd></div>
            <div><dt class="text-slate-500">Open issues</dt><dd class="mt-0.5 ${st.openIssues ? 'text-amber-300 font-semibold' : 'text-slate-400'}">${st.openIssues || 'None'}</dd></div>
        </dl>
        <div class="flex items-center justify-between gap-3 mt-3">
            ${avatarStackHtml(people)}
            <div class="text-right text-xs">
                <div class="text-slate-300 whitespace-nowrap">${shortDate(p.deadline)}</div>
                <div class="${due.cls}">${escapeHtml(due.text)}</div>
            </div>
        </div>
        ${compact ? `<div class="mt-3" onclick="event.stopPropagation()">${moduleStatusControlHtml(p, name, `updateProjectStatus(${p.id}, this.value); renderProjectsTable();`)}</div>` : actions}
    </article>`;
}

/** Open a module's task list with the New task drawer ready. */
window.openAddTaskFor = function(moduleId) {
    if (!canCreateTask) return;
    openProjectTaskList(moduleId);
    openModal('modal-create-task');
};

window.deleteModule = async function(moduleId) {
    if (!canManageModules) return;
    const p = projects.find(x => x.id === moduleId);
    if (!p) return;
    const taskCount = (p.tasks || []).length;
    const mainTaskCount = mainTasks.filter(mt => mt.productIds.includes(moduleId)).length;
    const mainTaskNote = mainTaskCount ? ` Its ${plural(mainTaskCount, 'main task')} will stay, but without a product.` : '';
    const confirmed = await AxisDrawer.confirm({
        title: taskCount ? `Delete this product and its ${plural(taskCount, 'task')}?` : 'Delete this product?',
        breadcrumb: 'Products',
        message: taskCount
            ? `Warning: ${p.name} still has ${plural(taskCount, 'task')}. They will be deleted too, with their notes, logged time and Daily Plan entries.${mainTaskNote} This can't be undone.`
            : `${p.name} has no tasks.${mainTaskNote} This can't be undone.`,
        confirmLabel: taskCount ? `Delete product and ${plural(taskCount, 'task')}` : 'Delete product'
    });
    if (!confirmed) return;
    try {
        await AxisAPI.request(AxisAPI.url('modules.destroy', moduleId), 'DELETE', { delete_tasks: taskCount > 0 });
        projects = projects.filter(x => x.id !== moduleId);
        mainTasks.forEach(mt => { mt.productIds = mt.productIds.filter(id => id !== moduleId); });
        if (headerProductId === moduleId) setHeaderProductId(null);
        if (activeProjectId === moduleId) activeProjectId = projects[0]?.id ?? null;
        refreshWorkspaceAfterChange();
        showToast(`Deleted ${p.name}`);
    } catch (err) {
        AxisAPI.fail(err);
    }
};

function renderProjectRow(p, showProject = false) {
    const pct = Math.round(computeProjectCompletion(p));
    const barColor = pct >= 90 ? 'bg-emerald-400' : pct >= 60 ? 'bg-sky-400' : pct >= 40 ? 'bg-violet-400' : 'bg-amber-400';
    const due = deadlineInfo(p);
    const st = moduleStats(p);
    const team = p.team || [];
    const shown = team.slice(0, 3);
    const extra = team.length - shown.length;
    const name = escapeHtml(p.name);
    const fmt = iso => iso ? new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';

    let elapsed = null;
    if (p.startDate && p.deadline) {
        const start = new Date(p.startDate + 'T00:00:00');
        const span = new Date(p.deadline + 'T00:00:00') - start;
        elapsed = span > 0 ? Math.min(100, Math.max(0, ((Date.now() - start) / span) * 100)) : 100;
    }

    const teamHtml = shown.map(m => `
        <span class="w-7 h-7 -ml-1.5 first:ml-0 rounded-full ring-2 ring-[#0D2650] ${avatarToneFor(m)} text-xs font-semibold inline-flex items-center justify-center">${escapeHtml(initialsOf(m))}</span>
    `).join('') + (extra > 0
        ? `<span class="w-7 h-7 -ml-1.5 rounded-full ring-2 ring-[#0D2650] bg-white/10 text-slate-300 text-xs font-semibold inline-flex items-center justify-center">+${extra}</span>`
        : '');

    return `
        <tr class="cursor-pointer transition-colors group" ${canManageModules ? `data-select-id="${p.id}"` : ''} data-module-id="${p.id}" draggable="${canReorderModules ? 'true' : 'false'}" onclick="openMainTasksOfProduct(${p.id})">
            <td class="py-3 pl-5 pr-3 axis-sticky-left">
                <div class="flex items-center gap-3 w-[274px]">
                    ${moduleDragHandle(name)}
                    <span class="w-9 h-9 rounded-xl ${p.badgeClass} font-bold text-sm flex items-center justify-center shrink-0">${escapeHtml(p.projBadge)}</span>
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-white truncate group-hover:text-sky-300 transition-colors" title="${name}">${name}</div>
                        <div class="flex items-center gap-1.5 text-xs text-slate-400 mt-0.5 whitespace-nowrap">
                            ${showProject && p.projectName ? `<span class="truncate max-w-[80px] text-slate-300" title="Project: ${escapeHtml(p.projectName)}">${escapeHtml(p.projectName)}</span><span class="text-slate-600">·</span>` : ''}
                            <span class="font-mono text-slate-300">${escapeHtml(p.code)}</span>
                            <span class="text-slate-600">·</span>
                            <span class="w-1.5 h-1.5 rounded-full ${PRODUCT_DOTS[p.product] || 'bg-slate-400'} shrink-0"></span>
                            <span class="truncate" title="${escapeHtml(p.product)}">${escapeHtml((p.product || '').replace(/^Axis\s+/, ''))}</span>
                        </div>
                    </div>
                </div>
            </td>
            <td class="py-3 px-3" onclick="event.stopPropagation()">
                <div class="flex items-center gap-1.5">
                    ${moduleStatusControlHtml(p, name, `updateProjectStatus(${p.id}, this.value); renderProjectsTable();`)}
                    ${(isVideoProduct(p) ? '' : statusMismatchHtml(statusMismatchText(p.status, pct, (p.tasks || []).length, 'task')))}
                </div>
            </td>
            <td class="py-3 px-3">
                ${isVideoProduct(p) ? '<span class="text-slate-500 text-xs">—</span>' : `<div class="flex items-center gap-2 w-[120px]" title="${escapeHtml(moduleProgressExplain(p))}">
                    <div class="flex-1 h-1.5 rounded-full bg-white/[0.08] overflow-hidden">
                        <div class="h-full rounded-full ${barColor}" style="width: ${pct}%"></div>
                    </div>
                    <span class="text-xs font-mono font-semibold text-slate-200 w-9 text-right">${pct}%</span>
                </div>`}
            </td>
            <td class="py-3 px-3">
                <div class="flex items-center gap-2 whitespace-nowrap">
                    <span class="w-7 h-7 rounded-full ${avatarToneFor(p.manager)} text-xs font-semibold inline-flex items-center justify-center shrink-0">${escapeHtml(initialsOf(p.manager))}</span>
                    <span class="text-sm text-slate-100 truncate max-w-[130px]" title="${escapeHtml(p.manager)}">${escapeHtml(p.manager)}</span>
                </div>
            </td>
            <td class="py-3 px-3">
                ${team.length ? avatarTeamTriggerHtml(team, teamHtml) : '<span class="text-slate-500 text-xs whitespace-nowrap">No one yet</span>'}
            </td>
            <td class="py-3 px-3 whitespace-nowrap">
                <span class="text-sm font-mono text-slate-100">${st.tasksDone}</span><span class="text-sm font-mono text-slate-500"> / ${st.tasksTotal}</span>
            </td>
            <td class="py-3 px-3 whitespace-nowrap">
                ${st.openIssues
                    ? `<span class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-300"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>${st.openIssues} open</span>`
                    : '<span class="text-xs text-slate-500">None</span>'}
            </td>
            <td class="py-3 px-3">
                <div class="w-[230px]">
                    <div class="text-sm text-slate-100 whitespace-nowrap">${fmt(p.startDate)} <span class="text-slate-500">→</span> ${fmt(p.deadline)}</div>
                    ${elapsed === null ? '' : `<div class="mt-1.5 h-1 w-full rounded-full bg-white/[0.08] overflow-hidden" title="${Math.round(elapsed)}% of the time used"><div class="h-full rounded-full bg-sky-400/70" style="width:${elapsed}%"></div></div>`}
                    <div class="text-xs mt-1 truncate ${due.cls}" title="${escapeHtml(due.title || due.text)}">${escapeHtml(due.text)}</div>
                </div>
            </td>
            <td class="py-3 pl-3 pr-5 axis-sticky-right" onclick="event.stopPropagation()">
                <div class="flex items-center justify-end gap-1.5">
                    <button type="button" onclick="jumpToProduct(${p.id})" class="axis-row-btn axis-row-btn--label" aria-label="Open the main tasks of ${name}">
                        <span>Main tasks</span><i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i>
                    </button>
                    <div class="axis-row-actions" role="group" aria-label="Actions for ${name}">
                        ${moduleAddTaskButtonHtml(p)}
                        ${moduleManageButtonsHtml(p)}
                    </div>
                </div>
            </td>
        </tr>
    `;
}

window.updateProjectStatus = function(projId, newStatus) {
    if (!canManageModules) return;
    const p = projects.find(x => x.id === projId);
    if (p) {
        const prevStatus = p.status;
        p.status = newStatus;
        showToast(`${p.code} is now ${newStatus}`);

        AxisAPI.idOf(p)
            .then(id => AxisAPI.request(AxisAPI.url('modules.update', id), 'PATCH', { status: newStatus }))
            .catch(err => AxisAPI.fail(err, () => {
                p.status = prevStatus;
                renderProjectsTable();
                if (activePageId === 'module-details') renderModuleDetailsPage();
            }));
    }
};

window.handleAddProject = function(e) {
    if (!canAddModules) return;
    e.preventDefault();
    const projectSelect = document.getElementById('add-proj-project');
    const name = document.getElementById('add-proj-name').value.trim();
    const deadline = document.getElementById('add-proj-deadline').value;
    const projectId = projectSelect.value;
    const description = document.getElementById('add-proj-desc').value.trim();
    const startDate = document.getElementById('add-proj-start').value;

    const customer = document.getElementById('add-proj-customer').value.trim();
    const manager = document.getElementById('add-proj-manager').value;
    const status = document.getElementById('add-proj-status').value;
    const team = [...document.querySelectorAll('#add-proj-team input:checked')].map(cb => cb.value);
    if (!customer) {
        AxisDrawer.showErrors('modal-add-project', { customer_name: ['Who is this product for?'] });
        return;
    }

    AxisDrawer.submit('modal-add-project', async () => {
        const res = await AxisAPI.request(AxisAPI.url('modules.store'), 'POST', {
            project_id: projectId ? Number(projectId) : null,
            name: name,
            customer_name: customer,
            manager_name: manager,
            status: status,
            team_members: team,
            description: description || null,
            start_date: startDate || null,
            deadline: deadline,
            is_default: document.getElementById('add-proj-default')?.checked === true
        });
        const created = res.data;
        if (created.isDefault) projects.forEach(p => { p.isDefault = false; });
        projects.unshift(created);
        projects.forEach((p, index) => { p.sortOrder = index + 1; });

        // A just-created module must be visible on both the Modules page and the dashboard.
        // Clear any stale filters that would otherwise hide the new record.
        if (!moduleMatchesModuleFilters(created)) {
            ['flt-project', 'flt-product', 'flt-status'].forEach(id => {
                const select = document.getElementById(id);
                if (select) select.value = 'all';
            });
            const search = document.getElementById('flt-search');
            if (search) search.value = '';
        }

        refreshWorkspaceAfterChange({ scrollModules: true });
        e.target.reset();
        closeModal('modal-add-project');
        showToast(`Created ${res.data.name}`);
    });
};

/** Create a top-level project (e.g. "EOT Axis") that modules belong to. */
window.handleCreateAxisProject = function(e) {
    if (!canManageProjects) return;
    e.preventDefault();
    AxisDrawer.submit('drawer-project-create', async () => {
        const res = await AxisAPI.request(AxisAPI.url('projects.store'), 'POST', {
            name: document.getElementById('new-axis-project-name').value.trim(),
            start_date: document.getElementById('new-axis-project-start').value || null,
            deadline: document.getElementById('new-axis-project-deadline').value || null,
            status: document.getElementById('new-axis-project-status').value,
            description: document.getElementById('new-axis-project-desc').value.trim() || null
        });
        axisProjects.push(res.data);
        axisProjects.sort((a, b) => a.name.localeCompare(b.name));
        refreshWorkspaceAfterChange({ selectedProjectId: res.data.id });
        e.target.reset();
        closeModal('drawer-project-create');
        showToast(`Created project ${res.data.name}`);
    });
};

/** Change a top-level project's status (Not yet started / Processing / Finished). */
window.updateAxisProjectStatus = function(id, status) {
    if (!canManageProjects) {
        renderAxisProjectsPage();
        return;
    }
    const project = axisProjects.find(ap => ap.id === id);
    if (!project) return;
    const previous = project.status;
    project.status = status;
    renderAxisProjectsPage();
    AxisAPI.request(AxisAPI.url('projects.update', id), 'PATCH', { status })
        .then(res => { Object.assign(project, res.data); renderAxisProjectsPage(); showToast(`${project.name} is now ${status.toLowerCase()}`); })
        .catch(err => AxisAPI.fail(err, () => { project.status = previous; renderAxisProjectsPage(); }));
};

/** Keep the project pickers (New module drawer, module list filter) in step with the projects list. */
function syncAxisProjectOptions(selectId = null) {
    const options = axisProjects.map(ap => `<option value="${ap.id}">${escapeHtml(ap.name)}</option>`).join('');
    const select = document.getElementById('add-proj-project');
    if (select) {
        const current = selectId ?? select.value;
        select.innerHTML = options;
        if (current && axisProjects.some(ap => String(ap.id) === String(current))) select.value = String(current);
    }
    const filter = document.getElementById('flt-project');
    if (filter) {
        const current = filter.value;
        filter.innerHTML = '<option value="all">All projects</option>' + options;
        filter.value = axisProjects.some(ap => String(ap.id) === current) ? current : 'all';
    }
}

// =====================================================================
// PAGE 2: PROJECT TASK LIST DETAIL (`task-detail`)
// =====================================================================
window.setTaskDetailViewMode = function(mode) {
    taskDetailViewMode = mode === 'cards' ? 'cards' : 'table';

    const tblWrap = document.getElementById('td-table-view-wrap');
    const crdWrap = document.getElementById('td-cards-view-wrap');
    const btnTbl = document.getElementById('td-view-table-btn');
    const btnCrd = document.getElementById('td-view-cards-btn');

    if (btnTbl) btnTbl.classList.toggle('is-active', taskDetailViewMode === 'table');
    if (btnCrd) btnCrd.classList.toggle('is-active', taskDetailViewMode === 'cards');

    if (taskDetailViewMode === 'cards') {
        if (tblWrap) tblWrap.classList.add('hidden');
        if (crdWrap) crdWrap.classList.remove('hidden');

    } else {
        if (tblWrap) tblWrap.classList.remove('hidden');
        if (crdWrap) crdWrap.classList.add('hidden');

    }
    renderTasksTableRows();
};

window.resetTaskDetailFilters = function() {
    taskIssueFilter = 'all';
    const hSel = document.getElementById('td-flt-handler');
    const sSel = document.getElementById('td-flt-status');
    const pSel = document.getElementById('td-flt-priority');
    const sortSel = document.getElementById('td-flt-sort');
    const srch = document.getElementById('task-inline-search');

    const mSel = document.getElementById('td-flt-maintask');
    if (mSel) mSel.value = 'all';
    if (hSel) hSel.value = 'all';
    if (sSel) sSel.value = 'all';
    if (pSel) pSel.value = 'all';
    if (sortSel) sortSel.value = 'default';
    if (srch) srch.value = '';

    setTaskIssueFilter('all');
    showToast('Filters cleared');
};

window.clearSingleTaskFilter = function(key) {
    if (key === 'issue') taskIssueFilter = 'all';
    if (key === 'maintask') document.getElementById('td-flt-maintask').value = 'all';
    if (key === 'handler') document.getElementById('td-flt-handler').value = 'all';
    if (key === 'status') document.getElementById('td-flt-status').value = 'all';
    if (key === 'priority') document.getElementById('td-flt-priority').value = 'all';
    if (key === 'sort') document.getElementById('td-flt-sort').value = 'default';
    if (key === 'search') document.getElementById('task-inline-search').value = '';
    setTaskIssueFilter(taskIssueFilter);
};

/**
 * POST an optimistically-added task and swap in the server copy (real id, issues).
 */
function persistNewTask(p, draft, initialIssue = null) {
    const tempId = draft.id;
    draft._pending = AxisAPI.idOf(p)
        .then(projectId => AxisAPI.request(AxisAPI.url('tasks.store', projectId), 'POST', {
            name: draft.name,
            description: draft.description,
            priority: draft.priority,
            start_date: draft.startDate || null,
            deadline: draft.endDate || null,
            emp_id: draft.employeeId,
            assigned_by_id: draft.assignedById ?? null,
            status: draft.status,
            progress: draft.progress,
            est_hours: draft.estHours,
            initial_issue: initialIssue
        }))
        .then(res => {
            mergeServerTask(draft, res.data, true);
            syncMainTaskStatusFromTask(res.data);
            delete draft._pending;
            if (activeDrawerTaskId === tempId) activeDrawerTaskId = draft.id;
            if (activeProjectId === p.id && activePageId === 'task-detail') {
                renderTasksTableRows();
                refreshDetailSummaryCards();
            }
        })
        .catch(err => {
            draft._failed = true;
            delete draft._pending;
            if (activeDrawerTaskId === tempId) activeDrawerTaskId = null;
            p.tasks = p.tasks.filter(x => x !== draft);
            renderTasksTableRows();
            refreshDetailSummaryCards();
            AxisAPI.fail(err);
        });
    return draft._pending;
}

window.exportActiveTasksCSV = function() {
    const p = projects.find(x => x.id === activeProjectId) || projects[0];
    if (!p) return;
    const rows = [
        ['Task ID', 'Task Name', 'Description', 'Handler', 'Assigned By', 'Priority', 'Status', 'Progress %', 'Start Date', 'End Date', 'Est Hours', 'Actual Time', 'Dev Notes Count', 'Issue Notes', 'Main Task', 'Product']
    ];
    // On a main task's task page, export only that main task's tasks.
    pageTasks(p).forEach(t => {
        rows.push([
            'TASK-' + t.id,
            t.name,
            t.description || '',
            t.handler,
            t.assignedBy || '',
            t.priority,
            t.status,
            t.progress + '%',
            t.startDate,
            t.endDate,
            t.estHours,
            formatHMS(taskLiveSeconds(t)),
            (t.issues || []).length,
            (t.issues || []).map(i => i.encountered).filter(Boolean).join(' | '),
            mainTasks.find(m => m.id === t.mainTaskId)?.name || '',
            p.name
        ]);
    });
    const scopedName = activeMainTaskId ? mainTasks.find(m => m.id === activeMainTaskId)?.name : null;
    downloadTaskCsv(rows, `${p.code}_${(scopedName || p.name).replace(/\s+/g, '_')}_Tasks.csv`, true);
    showToast(`Downloaded ${p.code} tasks`);
};

const TASK_IMPORT_HEADERS = [
    'name',
    'description',
    'assignee_email',
    'assigned_by_email',
    'priority',
    'status',
    'progress',
    'start_date',
    'deadline',
    'est_hours',
    'actual_time',
    'issue_note'
];

const TASK_IMPORT_FIELDS = [
    { key: 'name', label: 'Task name', type: 'text', width: 'min-w-40' },
    { key: 'description', label: 'Description', type: 'text', width: 'min-w-48' },
    { key: 'assignee_email', label: 'Assignee', type: 'text', width: 'min-w-44' },
    { key: 'assigned_by_email', label: 'Assigned by', type: 'text', width: 'min-w-44' },
    { key: 'priority', label: 'Priority', type: 'select', width: 'min-w-28', options: ['High', 'Medium', 'Low'] },
    { key: 'status', label: 'Status', type: 'select', width: 'min-w-36', options: ['Not yet started', 'Processing', 'Finished'] },
    { key: 'progress', label: 'Progress', type: 'text', width: 'min-w-24', placeholder: '0-100' },
    { key: 'start_date', label: 'Start date', type: 'date', width: 'min-w-36' },
    { key: 'deadline', label: 'Deadline', type: 'date', width: 'min-w-36' },
    { key: 'est_hours', label: 'Hours', type: 'text', width: 'min-w-24', placeholder: 'Hours' },
    { key: 'actual_time', label: 'Actual Time', type: 'text', width: 'min-w-28', placeholder: 'HH:MM:SS' },
    { key: 'issue_note', label: 'Issue note', type: 'text', width: 'min-w-56', placeholder: 'Bug, blocker or note' }
];

let taskImportRows = [];
let taskImportIsManual = false;

function downloadTaskCsv(rows, filename, includeBom = false) {
    const escapeCell = value => {
        const text = String(value ?? '');
        const safeText = /^[\t\r\n ]*[=+\-@]/.test(text) ? `'${text}` : text;
        return `"${safeText.replace(/"/g, '""')}"`;
    };
    const csv = `${includeBom ? '\uFEFF' : ''}${rows.map(row => row.map(escapeCell).join(',')).join('\r\n')}`;
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
}

window.openTaskImportDrawer = function() {
    const fileInput = document.getElementById('task-import-file');
    const errors = document.getElementById('task-import-errors');
    const errorList = document.getElementById('task-import-error-list');
    if (fileInput) fileInput.value = '';
    if (errors) errors.classList.add('hidden');
    if (errorList) errorList.replaceChildren();
    taskImportRows = [];
    taskImportIsManual = false;
    fillMainTaskSelect(document.getElementById('task-import-main-task'), activeProjectId, activeMainTaskId);
    document.getElementById('task-import-table-panel')?.classList.add('hidden');
    document.getElementById('task-import-manual-toggle')?.classList.remove('hidden');
    updateTaskImportControls();
    openModal('drawer-task-import');
};

function emptyTaskImportRow() {
    return Object.fromEntries(TASK_IMPORT_HEADERS.map(header => [header, '']));
}

function updateTaskImportControls() {
    const count = document.getElementById('task-import-row-count');
    const addRowButton = document.getElementById('task-import-add-row');
    const submitButton = document.querySelector('#drawer-task-import [data-drawer-submit]');

    if (count) {
        count.textContent = `${taskImportRows.length} of 5,000 rows · only the task name is required`;
    }

    if (addRowButton) addRowButton.disabled = taskImportRows.length >= 5000;
    if (submitButton) submitButton.disabled = taskImportRows.length === 0;
}

function renderTaskImportTable() {
    const panel = document.getElementById('task-import-table-panel');
    const body = document.getElementById('task-import-table-body');
    if (!panel || !body) throw new Error('Could not display the task import preview.');

    panel.classList.toggle('hidden', taskImportRows.length === 0 && !taskImportIsManual);
    const tableRows = taskImportRows.map((row, rowIndex) => {
        const tableRow = document.createElement('tr');

        TASK_IMPORT_FIELDS.forEach(field => {
            const cell = document.createElement('td');
            cell.className = 'px-2 py-2 align-top';

            let input;
            if (field.type === 'select') {
                input = document.createElement('select');
                input.className = `axis-input ${field.width} text-xs`;
                const options = [{ value: '', label: 'Use default' }, ...field.options.map(value => ({ value, label: value }))];
                const currentValue = String(row[field.key] ?? '');
                if (currentValue && !options.some(option => option.value === currentValue)) {
                    options.push({ value: currentValue, label: `Check: ${currentValue}` });
                }
                options.forEach(option => {
                    const element = document.createElement('option');
                    element.value = option.value;
                    element.textContent = option.label;
                    input.appendChild(element);
                });
            } else {
                input = document.createElement('input');
                const value = String(row[field.key] ?? '');
                input.type = field.type === 'date' && (!value || /^\d{4}-\d{2}-\d{2}$/.test(value)) ? 'date' : 'text';
                input.className = `axis-input ${field.width} text-xs`;
                if (field.placeholder) input.placeholder = field.placeholder;
                if (field.key === 'progress' || field.key === 'est_hours') input.inputMode = 'decimal';
            }

            input.value = String(row[field.key] ?? '');
            input.setAttribute('aria-label', `${field.label}, row ${rowIndex + 1}`);
            input.addEventListener(field.type === 'select' ? 'change' : 'input', () => {
                taskImportRows[rowIndex][field.key] = input.value;
                updateTaskImportControls();
            });
            cell.appendChild(input);
            tableRow.appendChild(cell);
        });

        const actionCell = document.createElement('td');
        actionCell.className = 'px-2 py-2 align-top';
        const removeButton = document.createElement('button');
        removeButton.type = 'button';
        removeButton.className = 'btn-glass px-2 py-2 text-xs';
        removeButton.setAttribute('aria-label', `Remove task row ${rowIndex + 1}`);
        removeButton.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
        removeButton.addEventListener('click', () => {
            taskImportRows.splice(rowIndex, 1);
            renderTaskImportTable();
        });
        actionCell.appendChild(removeButton);
        tableRow.appendChild(actionCell);

        return tableRow;
    });

    body.replaceChildren(...tableRows);
    updateTaskImportControls();
}

window.startManualTaskImport = function() {
    if (taskImportRows.length > 0) {
        showToast('Use Add row to continue editing the current task list.', 'info');
        return;
    }

    taskImportIsManual = true;
    taskImportRows = [emptyTaskImportRow()];
    document.getElementById('task-import-manual-toggle')?.classList.add('hidden');
    renderTaskImportTable();
};

window.addTaskImportRow = function() {
    if (taskImportRows.length >= 5000) return;
    taskImportRows.push(emptyTaskImportRow());
    taskImportIsManual = true;
    renderTaskImportTable();
};

window.previewTaskImport = async function(event) {
    event.preventDefault();

    const project = projects.find(module => module.id === activeProjectId);
    const fileInput = document.getElementById('task-import-file');
    const previewButton = document.getElementById('task-import-preview-button');
    const spinner = previewButton?.querySelector('[data-task-import-preview-spinner]');
    const label = previewButton?.querySelector('[data-task-import-preview-label]');
    const file = fileInput?.files?.[0];

    if (!project) throw new Error('Open a product task list before importing tasks.');
    if (!file) {
        showTaskImportErrors({ file: ['Choose a task list file to preview.'] });
        return;
    }
    if (taskImportRows.length > 0 && !window.confirm('Replace the current task rows with this file preview?')) {
        return;
    }

    document.getElementById('task-import-errors')?.classList.add('hidden');
    previewButton.disabled = true;
    spinner?.classList.remove('hidden');
    if (label) label.textContent = 'Reading file…';

    try {
        const moduleId = await AxisAPI.idOf(project);
        const formData = new FormData();
        formData.append('file', file);
        const response = await AxisAPI.request(AxisAPI.url('tasks.import.preview', moduleId), 'POST', formData);

        if (!Array.isArray(response.data)) {
            throw new Error('The server returned an invalid task preview.');
        }

        taskImportRows = response.data;
        taskImportIsManual = false;
        document.getElementById('task-import-manual-toggle')?.classList.remove('hidden');
        renderTaskImportTable();
        showToast(`Loaded ${taskImportRows.length} rows for review.`, 'info');
    } catch (error) {
        if (error?.status === 422 && error.body?.errors) {
            showTaskImportErrors(error.body.errors);
            return;
        }

        AxisAPI.fail(error);
    } finally {
        previewButton.disabled = false;
        spinner?.classList.add('hidden');
        if (label) label.textContent = 'Preview file';
    }
};

window.downloadTaskImportTemplate = function() {
    const csv = `\uFEFF${TASK_IMPORT_HEADERS.join(',')}\r\n`;
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'axis-task-import-template.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 0);
};

function showTaskImportErrors(errors) {
    const panel = document.getElementById('task-import-errors');
    const list = document.getElementById('task-import-error-list');
    if (!panel || !list) throw new Error('Could not display task import details.');

    const messages = Object.values(errors)
        .flatMap(value => Array.isArray(value) ? value : [value])
        .filter(value => typeof value === 'string' && value.trim() !== '');
    list.replaceChildren(...messages.map(message => {
        const item = document.createElement('li');
        item.textContent = message;
        return item;
    }));
    panel.classList.toggle('hidden', messages.length === 0);
}

window.importProjectTasks = function(event) {
    event.preventDefault();

    return AxisDrawer.submit('drawer-task-import', async () => {
        const project = projects.find(module => module.id === activeProjectId);
        const fileInput = document.getElementById('task-import-file');
        const errorList = document.getElementById('task-import-error-list');

        if (!project) throw new Error('Open a product task list before importing tasks.');
        if (taskImportRows.length === 0) throw new Error('Preview a file or add at least one task row before importing.');

        document.getElementById('task-import-errors')?.classList.add('hidden');
        errorList?.replaceChildren();

        const mainTaskId = Number(document.getElementById('task-import-main-task')?.value) || null;
        if (!mainTaskId) {
            showTaskImportErrors({ main_task_id: ['Choose the main task these tasks belong to. Create one for the product first if there is none.'] });
            return;
        }

        const moduleId = await AxisAPI.idOf(project);

        let response;
        try {
            response = await AxisAPI.request(AxisAPI.url('tasks.import', moduleId), 'POST', {
                rows: taskImportRows.map(row => ({ ...row })),
                main_task_id: mainTaskId
            });
        } catch (error) {
            if (error?.status === 422 && error.body?.errors) {
                showTaskImportErrors(error.body.errors);
                return;
            }

            throw error;
        }

        if (!Array.isArray(response.data) || typeof response.imported !== 'number') {
            throw new Error('The server returned an invalid import result.');
        }

        response.data.forEach(serverTask => {
            const task = {};
            mergeServerTask(task, serverTask, true);
            project.tasks.push(task);
        });
        [...new Set(response.data.map(serverTask => serverTask.mainTaskId).filter(Boolean))].forEach(syncMainTaskStatusLocally);

        renderTasksTableRows();
        refreshDetailSummaryCards();
        if (fileInput) fileInput.value = '';
        taskImportRows = [];
        taskImportIsManual = false;
        closeModal('drawer-task-import');
        const notes = Array.isArray(response.warnings) ? response.warnings : [];
        showToast(notes.length ? `Imported ${response.imported} tasks. ${notes.slice(0, 3).join(' ')}${notes.length > 3 ? ` (+${notes.length - 3} more notes)` : ''}` : `Imported ${response.imported} tasks.`);
    });
};

/**
 * Module switcher on the task page: the title opens a list of modules grouped by project.
 * Choosing one navigates (the whole page changes), so it lives in the header, not the filter bar.
 */
const MODULE_SWITCHER_SEARCH_FROM = 8;

/** Inside a main task the title switches between that product's main tasks; otherwise between products. */
function renderTaskPageMainTaskSwitcher(list, query) {
    const q = query.trim().toLowerCase();
    const product = projects.find(p => p.id === activeProjectId);
    const matches = mainTasks.filter(mt => mt.productIds.includes(activeProjectId) && (!q || mt.name.toLowerCase().includes(q)));
    if (matches.length === 0) {
        list.innerHTML = '<div class="axis-module-menu__empty">No main task matches that.</div>';
        return;
    }
    const dot = { Finished: 'bg-emerald-400', 'Not yet started': 'bg-amber-400' };
    list.innerHTML = `<div role="group" aria-label="${escapeHtml(product?.name || 'Main tasks')}">
        <div class="axis-module-menu__group">${escapeHtml(product?.name || 'Main tasks')}</div>
        ${matches.map(mt => `
            <button type="button" role="option" aria-selected="${mt.id === activeMainTaskId}" data-module-option="${mt.id}"
                onclick="chooseTaskPageMainTask(${mt.id})" class="axis-module-menu__item${mt.id === activeMainTaskId ? ' is-current' : ''}">
                <span class="w-1.5 h-1.5 rounded-full shrink-0 ${dot[mt.status] || 'bg-sky-400'}" title="${escapeHtml(mt.status)}" aria-hidden="true"></span>
                <span class="truncate">${escapeHtml(mt.name)}</span>
                ${mt.id === activeMainTaskId ? '<i class="fa-solid fa-check text-[11px] text-sky-300 shrink-0" aria-hidden="true"></i>' : ''}
            </button>`).join('')}
    </div>`;
}

window.chooseTaskPageMainTask = function(mainTaskId) {
    toggleModuleSwitcher(false);
    document.getElementById('td-switch-btn')?.focus();
    if (mainTaskId !== activeMainTaskId) openMainTask(mainTaskId);
};

window.renderModuleSwitcher = function(query = '') {
    const list = document.getElementById('td-switch-list');
    if (!list) return;
    if (activeMainTaskId) return renderTaskPageMainTaskSwitcher(list, query);
    const q = query.trim().toLowerCase();
    const matches = projects.filter(m => !q || `${m.name} ${m.code} ${m.projectName || ''}`.toLowerCase().includes(q));
    if (matches.length === 0) {
        list.innerHTML = '<div class="axis-module-menu__empty">No product matches that.</div>';
        return;
    }
    const groups = new Map();
    matches.forEach(m => {
        const key = m.projectName || 'Other';
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(m);
    });
    const dot = { Finished: 'bg-emerald-400', 'Not yet started': 'bg-amber-400' };
    list.innerHTML = [...groups].map(([projectName, mods]) => `
        <div role="group" aria-label="${escapeHtml(projectName)}">
            <div class="axis-module-menu__group">${escapeHtml(projectName)}</div>
            ${mods.map(m => `
                <button type="button" role="option" aria-selected="${m.id === activeProjectId}" data-module-option="${m.id}"
                    onclick="chooseModuleFromSwitcher(${m.id})" class="axis-module-menu__item${m.id === activeProjectId ? ' is-current' : ''}">
                    <span class="w-1.5 h-1.5 rounded-full shrink-0 ${dot[m.status] || 'bg-sky-400'}" title="${escapeHtml(m.status)}" aria-hidden="true"></span>
                    <span class="truncate">${escapeHtml(m.name)}</span>
                    <span class="ml-auto font-mono text-[11px] text-slate-500 shrink-0">${escapeHtml(m.code)}</span>
                    ${m.id === activeProjectId ? '<i class="fa-solid fa-check text-[11px] text-sky-300 shrink-0" aria-hidden="true"></i>' : ''}
                </button>`).join('')}
        </div>`).join('');
};

window.toggleModuleSwitcher = function(force) {
    const menu = document.getElementById('td-switch-menu');
    const btn = document.getElementById('td-switch-btn');
    if (!menu || !btn) return;
    const open = force ?? menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !open);
    btn.setAttribute('aria-expanded', String(open));
    if (!open) return;
    const search = document.getElementById('td-switch-search');
    const searchable = (activeMainTaskId ? mainTasks.filter(mt => mt.productIds.includes(activeProjectId)).length : projects.length) >= MODULE_SWITCHER_SEARCH_FROM;
    search.placeholder = activeMainTaskId ? 'Find a main task…' : 'Find a product…';
    search.setAttribute('aria-label', search.placeholder);
    search.classList.toggle('hidden', !searchable);
    search.value = '';
    renderModuleSwitcher();
    (searchable ? search : (menu.querySelector('.is-current') || menu.querySelector('[data-module-option]')))?.focus();
};

window.chooseModuleFromSwitcher = function(moduleId) {
    toggleModuleSwitcher(false);
    document.getElementById('td-switch-btn')?.focus();
    if (moduleId !== activeProjectId || activeMainTaskId) jumpToProduct(moduleId);
};

/** Arrow keys move through the list, Escape closes and returns focus to the title. */
window.handleModuleSwitcherKey = function(e) {
    const options = [...document.querySelectorAll('#td-switch-list [data-module-option]')];
    const idx = options.indexOf(document.activeElement);
    if (e.key === 'Escape') {
        e.preventDefault();
        toggleModuleSwitcher(false);
        document.getElementById('td-switch-btn')?.focus();
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (options.length === 0) return;
        const next = e.key === 'ArrowDown' ? Math.min(options.length - 1, idx + 1) : Math.max(0, idx - 1);
        options[idx === -1 ? 0 : next].focus();
    } else if (e.key === 'Tab') {
        toggleModuleSwitcher(false);
    }
};

document.addEventListener('click', e => {
    const menu = document.getElementById('td-switch-menu');
    if (!menu || menu.classList.contains('hidden')) return;
    if (!e.target.closest('#td-switch-menu, #td-switch-btn')) toggleModuleSwitcher(false);
});

/**
 * Toggle an account menu and keep its ARIA state and chevron in sync.
 */
function setAxisAccountMenu(buttonId, menuId, force) {
    const button = document.getElementById(buttonId);
    const menu = document.getElementById(menuId);
    if (!button || !menu) return;

    const open = typeof force === 'boolean' ? force : menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !open);
    button.setAttribute('aria-expanded', String(open));

    const chevron = button.querySelector('.fa-chevron-down, .fa-chevron-up');
    if (chevron) {
        chevron.classList.toggle('fa-chevron-down', !open);
        chevron.classList.toggle('fa-chevron-up', open);
    }
}

const axisAccountMenus = [
    { button: 'header-profile-btn', menu: 'header-profile-menu' },
    { button: 'header-theme-toggle', menu: 'header-theme-menu' },
    { button: 'header-notification-btn', menu: 'header-notification-menu' },
];

window.toggleProfileMenu = function(force) {
    setAxisAccountMenu('header-profile-btn', 'header-profile-menu', force);
    if (force !== false) setAxisAccountMenu('header-theme-toggle', 'header-theme-menu', false);
};

window.toggleNotificationMenu = function(force) {
    setAxisAccountMenu('header-notification-btn', 'header-notification-menu', force);
    if (force !== false) {
        setAxisAccountMenu('header-profile-btn', 'header-profile-menu', false);
        setAxisAccountMenu('header-theme-toggle', 'header-theme-menu', false);
        refreshNotifications();
    }
};

let axisNotifications = [];

function renderNotifications(unread) {
    const badge = document.getElementById('header-notification-badge');
    const list = document.getElementById('notification-list');
    if (badge) {
        badge.textContent = unread > 99 ? '99+' : String(unread);
        badge.classList.toggle('hidden', unread < 1);
    }
    const button = document.getElementById('header-notification-btn');
    if (button) button.setAttribute('aria-label', unread > 0 ? `Notifications, ${unread} unread` : 'Notifications');
    document.getElementById('notification-read-all')?.classList.toggle('hidden', unread < 1);
    if (!list) return;
    if (axisNotifications.length === 0) {
        list.innerHTML = '<li class="px-4 py-6 text-center text-sm text-slate-400">Nothing yet.</li>';
        return;
    }
    list.innerHTML = axisNotifications.map(item => `<li>
        <button type="button" data-notification-id="${escapeHtml(item.id)}" class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-white/10">
            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full ${item.read ? 'bg-transparent' : 'bg-sky-400'}" aria-hidden="true"></span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm ${item.read ? 'text-slate-300' : 'font-semibold text-white'}">${escapeHtml(item.title)}</span>
                <span class="mt-0.5 block text-xs text-slate-400 break-words">${escapeHtml(item.body)}</span>
                <span class="mt-1 block text-[11px] text-slate-500">${escapeHtml(formatNotificationAge(item.created_at))}</span>
            </span>
        </button></li>`).join('');
}

function formatNotificationAge(iso) {
    const minutes = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
    if (!Number.isFinite(minutes)) return '';
    if (minutes < 1) return 'Just now';
    if (minutes < 60) return `${minutes} min ago`;
    if (minutes < 1440) return `${Math.round(minutes / 60)} h ago`;
    return `${Math.round(minutes / 1440)} d ago`;
}

async function refreshNotifications() {
    try {
        const body = await AxisAPI.request(AxisAPI.url('notifications.index'), 'GET');
        axisNotifications = body?.data || [];
        renderNotifications(body?.unread || 0);
    } catch (_) {
        // Keep the last list when the request fails.
    }
}

window.markAllNotificationsRead = async function() {
    try {
        await AxisAPI.request(AxisAPI.url('notifications.read-all'), 'POST');
        axisNotifications.forEach(item => { item.read = true; });
        renderNotifications(0);
    } catch (_) {
        showToast?.('Could not mark notifications as read.', 'error');
    }
};

async function openNotification(id) {
    const item = axisNotifications.find(entry => entry.id === id);
    if (!item) return;
    toggleNotificationMenu(false);
    if (!item.read) {
        item.read = true;
        renderNotifications(axisNotifications.filter(entry => !entry.read).length);
        AxisAPI.request(AxisAPI.url('notifications.read', id), 'POST').catch(() => {});
    }
    if (item.page === 'task' && item.module_id) jumpToProduct(String(item.module_id));
    else if (item.page === 'reports' || item.page === 'daily-plan' || item.page === 'meeting-notes') switchPage(item.page);
}

document.addEventListener('click', e => {
    const row = e.target.closest('[data-notification-id]');
    if (row) openNotification(row.dataset.notificationId);
});

let telegramLinkTimer = null;

function renderTelegramLink(linked) {
    const status = document.getElementById('telegram-link-status');
    if (!status) return;
    status.textContent = linked ? 'Connected. Alerts will arrive in Telegram.' : 'Not connected.';
    document.getElementById('telegram-link-connect')?.classList.toggle('hidden', linked);
    document.getElementById('telegram-link-disconnect')?.classList.toggle('hidden', !linked);
    const help = document.getElementById('telegram-link-help');
    if (linked && help) help.classList.add('hidden');
    if (linked && telegramLinkTimer) {
        clearInterval(telegramLinkTimer);
        telegramLinkTimer = null;
    }
}

async function loadTelegramLink() {
    if (!document.getElementById('telegram-link-status')) return;
    try {
        renderTelegramLink(Boolean((await AxisAPI.request(AxisAPI.url('telegram-link.status'), 'GET'))?.linked));
    } catch (_) {
        document.getElementById('telegram-link-status').textContent = 'Could not check Telegram.';
    }
}

window.connectTelegram = async function() {
    const help = document.getElementById('telegram-link-help');
    try {
        const body = await AxisAPI.request(AxisAPI.url('telegram-link.code'), 'POST');
        help.classList.remove('hidden');
        help.innerHTML = body.url
            ? `Open <a class="text-sky-300 underline" href="${escapeHtml(body.url)}" target="_blank" rel="noopener">the bot in Telegram</a> and press Start. This code works for 15 minutes.`
            : `Send <strong>/start ${escapeHtml(body.code)}</strong> to the AXIS bot in a private chat. This code works for 15 minutes.`;
        if (telegramLinkTimer) clearInterval(telegramLinkTimer);
        let checks = 0;
        telegramLinkTimer = setInterval(async () => {
            checks += 1;
            try {
                const result = await AxisAPI.request(AxisAPI.url('telegram-link.check'), 'POST');
                if (result?.linked) renderTelegramLink(true);
            } catch (_) { /* try again on the next tick */ }
            if (checks >= 60 && telegramLinkTimer) {
                clearInterval(telegramLinkTimer);
                telegramLinkTimer = null;
            }
        }, 5000);
    } catch (_) {
        help.classList.remove('hidden');
        help.textContent = 'Could not start linking. Try again.';
    }
};

window.disconnectTelegram = async function() {
    try {
        await AxisAPI.request(AxisAPI.url('telegram-link.unlink'), 'DELETE');
        renderTelegramLink(false);
    } catch (_) {
        document.getElementById('telegram-link-status').textContent = 'Could not disconnect. Try again.';
    }
};

window.toggleThemeMenu = function(force) {
    setAxisAccountMenu('header-theme-toggle', 'header-theme-menu', force);
    if (force !== false) setAxisAccountMenu('header-profile-btn', 'header-profile-menu', false);
};

/** Show the full selected file name; the browser's native file text is clipped in the narrow profile column. */
window.updateProfilePhotoLabel = function(input) {
    const label = document.getElementById('profile-photo-name');

    if (label === null) {
        return;
    }

    const fileName = input.files && input.files.length > 0 ? input.files[0].name : 'No file chosen';
    label.textContent = fileName;
    label.title = fileName;
};

document.addEventListener('click', e => {
    if (e.target.closest('[data-profile-menu-item]')) {
        axisAccountMenus.forEach(({ button, menu }) => setAxisAccountMenu(button, menu, false));
        return;
    }

    axisAccountMenus.forEach(({ button, menu }) => {
        const menuEl = document.getElementById(menu);
        if (!menuEl || menuEl.classList.contains('hidden')) return;
        if (!e.target.closest(`#${menu}, #${button}`)) {
            setAxisAccountMenu(button, menu, false);
        }
    });
});

document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;

    axisAccountMenus.forEach(({ button, menu }) => {
        const menuEl = document.getElementById(menu);
        if (!menuEl || menuEl.classList.contains('hidden')) return;

        setAxisAccountMenu(button, menu, false);
        document.getElementById(button)?.focus();
    });
});

/** Reports filed for a module, matched by the module name stored on each report. */
function reportsForModule(module) {
    const name = (module.name || '').trim().toLowerCase();
    return ctoReports.filter(report => (report.module || '').trim().toLowerCase() === name);
}

function moduleReportsHtml(reports) {
    if (reports.length === 0) {
        return '<p class="py-4 text-center text-xs text-slate-500">No reports filed for this product yet.</p>';
    }

    return `<div class="space-y-2">${reports.map(report => {
        const isWeekly = report.type === 'Weekly';
        const period = (report.date_from && report.date_to)
            ? `${formatShortDate(report.date_from)} – ${formatShortDate(report.date_to)}`
            : (report.date ? formatShortDate(report.date) : 'Today');
        const blocker = report.blocker && report.blocker.toLowerCase() !== 'none';

        return `
            <button type="button" onclick="openReportDetail(${report.id})"
                    class="w-full text-left p-3 rounded-lg border border-white/[0.06] bg-white/[0.02] hover:bg-white/[0.04] transition-colors flex flex-wrap items-center gap-x-3 gap-y-2">
                <span class="px-2 py-0.5 rounded text-xs font-semibold shrink-0 ${isWeekly ? 'bg-indigo-500/15 text-indigo-300 border border-indigo-400/25' : 'bg-sky-500/15 text-sky-300 border border-sky-400/25'}">${escapeHtml(report.type)}</span>
                <div class="min-w-0 flex-1">
                    <div class="text-xs font-semibold text-white truncate">${escapeHtml(period)} · ${escapeHtml(report.handler || 'Unknown')}</div>
                    <div class="text-[11px] text-slate-400 line-clamp-2 mt-0.5">${escapeHtml(report.summary || 'No summary text')}</div>
                </div>
                ${blocker ? `<span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-rose-500/15 text-rose-300 border border-rose-400/25 truncate max-w-[160px]" title="${escapeHtml(report.blocker)}">${escapeHtml(report.blocker)}</span>` : ''}
                <span class="text-xs font-mono text-emerald-300 shrink-0">${escapeHtml(String(report.hours ?? 0))}h</span>
            </button>
        `;
    }).join('')}</div>`;
}

window.renderModuleDetailsPage = function() {
    const p = projects.find(x => x.id === activeProjectId) || projects[0];
    if (!p) return;
    activeProjectId = p.id;

    const setText = (id, value) => {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    };
    const setHtml = (id, value) => {
        const el = document.getElementById(id);
        if (el) el.innerHTML = value;
    };
    const name = escapeHtml(p.name);
    const product = (p.product || '').replace(/^Axis\s+/, '') || 'No domain';
    const pct = Math.round(computeProjectCompletion(p));
    const st = moduleStats(p);
    const due = deadlineInfo(p);

    const identity = document.getElementById('md-identity-badge');
    if (identity) {
        identity.textContent = p.projBadge || '—';
        identity.className = `w-10 h-10 rounded-xl ${p.badgeClass} font-bold text-sm flex items-center justify-center shrink-0`;
    }

    setText('md-title', p.name || '—');
    setText('md-code-badge', p.code || '—');
    setText('md-sort-order', `Order ${p.sortOrder ?? '—'}`);
    setText('md-description', p.description || 'No description yet.');
    setText('md-project-name', p.projectName || 'Unassigned project');
    setText('md-product', product);

    const productEl = document.getElementById('md-product');
    if (productEl) productEl.title = p.product || '';
    const productDot = document.getElementById('md-product-dot');
    if (productDot) productDot.className = `w-1.5 h-1.5 rounded-full ${PRODUCT_DOTS[p.product] || 'bg-slate-400'} shrink-0`;

    setHtml('md-status-field', moduleStatusControlHtml(
        p,
        name,
        `updateProjectStatus(${p.id}, this.value); renderModuleDetailsPage();`
    ) + (isVideoProduct(p) ? '' : statusMismatchHtml(statusMismatchText(p.status, pct, (p.tasks || []).length, 'task'))));

    setHtml('md-progress', isVideoProduct(p) ? '<span class="text-xs text-slate-500">Not tracked for video products.</span>' : progressBarHtml(pct, moduleProgressExplain(p)));
    setText('md-timeline', `${shortDate(p.startDate)} → ${shortDate(p.deadline)}`);
    setText('md-tasks', `${st.tasksDone} / ${st.tasksTotal}`);

    const issues = document.getElementById('md-issues');
    if (issues) {
        issues.innerHTML = st.openIssues
            ? `<span class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-300"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>${st.openIssues} open</span>`
            : '<span class="text-slate-500">None</span>';
    }

    const dueEl = document.getElementById('md-due');
    if (dueEl) {
        dueEl.textContent = `Due: ${due.text}`;
        dueEl.className = `text-xs mt-1 ${due.cls}`;
        dueEl.title = due.title || due.text;
    }

    let elapsed = null;
    if (p.startDate && p.deadline) {
        const start = new Date(`${p.startDate}T00:00:00`);
        const span = new Date(`${p.deadline}T00:00:00`) - start;
        elapsed = span > 0 ? Math.min(100, Math.max(0, ((Date.now() - start) / span) * 100)) : 100;
    }
    setHtml('md-time-used', elapsed === null
        ? '<span class="text-xs text-slate-500">No timeline set</span>'
        : `<div class="h-1 w-full rounded-full bg-white/[0.08] overflow-hidden" title="${Math.round(elapsed)}% of the time used"><div class="h-full rounded-full bg-sky-400/70" style="width:${elapsed}%"></div></div>`);

    const leadName = p.manager || 'Unassigned';
    setHtml('md-lead', `
        <span class="w-7 h-7 rounded-full ${avatarToneFor(p.manager)} text-xs font-semibold inline-flex items-center justify-center shrink-0">${escapeHtml(initialsOf(p.manager))}</span>
        <span class="truncate" title="${escapeHtml(leadName)}">${escapeHtml(leadName)}</span>`);

    setHtml('md-team', avatarStackHtml(p.team || []));
    productTeamExpanded = false;
    renderProductTeamNames();
    setText('md-customer', [p.customer, (p.customerSub || '').replace(/^\((.*)\)$/, '$1')].filter(Boolean).join(' · ') || '—');
    setText('md-support-ends', p.maintEnd && p.maintEnd !== '-' ? p.maintEnd : '—');

    const moduleReports = reportsForModule(p);
    setText('md-reports-count', `${moduleReports.length} report${moduleReports.length === 1 ? '' : 's'}`);
    setHtml('md-reports', moduleReportsHtml(moduleReports));
};

window.renderTaskDetailPage = function() {
    const p = projects.find(x => x.id === activeProjectId) || projects[0];
    if (!p) return;
    activeProjectId = p.id;

    // There is no whole-product task list: without a main task (or the "no main task" list) go to the product's Main Tasks.
    if (!activeMainTaskId && !looseTaskView) {
        // Wait for the page switch that called this to finish, then move on to the Main Tasks.
        setTimeout(() => {
            if (activePageId === 'task-detail' && !activeMainTaskId && !looseTaskView) jumpToProduct(p.id);
        }, 0);
        return;
    }

    const titleEl = document.getElementById('td-title');
    const scopedMainTask = activeMainTaskId ? mainTasks.find(m => m.id === activeMainTaskId) : null;
    const backLabel = document.getElementById('td-back-label');
    if (backLabel) backLabel.textContent = 'Main Tasks';
    const scopedTasks = pageTasks(p);
    if (titleEl) titleEl.textContent = scopedMainTask ? scopedMainTask.name : 'Tasks without a main task';
    const switchBtn = document.getElementById('td-switch-btn');
    if (switchBtn) switchBtn.title = scopedMainTask ? 'Switch main task' : 'Switch product';
    const statusBadge = document.getElementById('td-status-badge');
    if (statusBadge) {
        statusBadge.textContent = p.status;
        statusBadge.className = `px-2.5 py-0.5 rounded-full border text-xs font-semibold ${PROJECT_STATUS_STYLES[p.status] || PROJECT_STATUS_STYLES['Processing']}`;
    }
    const codeEl = document.getElementById('td-code-badge');
    if (codeEl) codeEl.textContent = p.code;
    const compEl = document.getElementById('td-company');
    if (compEl) compEl.textContent = [p.customer, (p.customerSub || '').replace(/^\((.*)\)$/, '$1')].filter(Boolean).join(', ') || '—';
    const domPill = document.getElementById('td-domain-pill');
    if (domPill) domPill.textContent = p.product || '—';
    const mgrPill = document.getElementById('td-mgr-pill');
    if (mgrPill) mgrPill.textContent = p.manager || '—';
    const dlPill = document.getElementById('td-dl-pill');
    if (dlPill) dlPill.textContent = p.deadline ? shortDate(p.deadline) : 'Not set';
    const dlLeft = document.getElementById('td-dl-left');
    if (dlLeft) {
        const due = deadlineInfo(p);
        dlLeft.textContent = p.deadline ? `· ${due.text}` : '';
        dlLeft.className = `text-xs ${due.cls}`;
    }

    const subline = document.getElementById('td-subline');
    if (subline) {
        const taskCount = scopedTasks.length;
        const doneCount = scopedTasks.filter(t => t.status === 'Finished').length;
        subline.textContent = [scopedMainTask ? `Main Task of ${p.name}` : p.name, plural(taskCount, 'task'), `${doneCount} done`].filter(Boolean).join(' · ');
    }
    const progressTile = document.getElementById('td-progress-tile');
    if (progressTile) {
        const pct = Math.round(scopedMainTask ? tasksCompletion(scopedTasks) : computeProjectCompletion(p));
        progressTile.classList.toggle('hidden', isVideoProduct(p));
        const progressText = document.getElementById('td-progress-text');
        if (progressText) progressText.textContent = `${pct}%`;
        const progressBar = document.getElementById('td-progress-bar');
        if (progressBar) progressBar.style.width = `${pct}%`;
        // Tasks in this list / tasks finished, e.g. 100/20
        const progressCount = document.getElementById('td-progress-count');
        if (progressCount) {
            const doneTotal = scopedTasks.filter(t => t.status === 'Finished').length;
            progressCount.textContent = `${scopedTasks.length}/${doneTotal}`;
            progressCount.title = `${plural(scopedTasks.length, 'task')}, ${doneTotal} done`;
            progressCount.setAttribute('aria-label', progressCount.title);
        }
    }

    syncTaskMainTaskFilter(p);

    // Populate Handler Filter Dropdown & Quick-Add Handler Select
    const hSelect = document.getElementById('td-flt-handler');
    if (hSelect) {
        const prevH = hSelect.value || 'all';
        const modHandlers = Array.from(new Set([...(p.team || []), ...scopedTasks.map(t => t.handler), ...HANDLERS]));
        hSelect.innerHTML = '<option value="all">Everyone</option>' +
            modHandlers.map(h => `<option value="${escapeHtml(h)}">${escapeHtml(h)}</option>`).join('');
        if (modHandlers.includes(prevH)) hSelect.value = prevH;
    }

    renderTasksTableRows();
    refreshDetailSummaryCards();
};

// =====================================================================
// PROJECT DRAWERS — View / Edit / Assign (built on the universal drawer)
// =====================================================================
let viewingProjectId = null;

window.openProjectDetails = function(projectId) {
    const p = projects.find(x => x.id === projectId);
    if (!p) return;
    viewingProjectId = p.id;
    const d = document.getElementById('drawer-project-view');
    const set = (key, value) => { const el = d.querySelector(`[data-project-view="${key}"]`); if (el) el.textContent = value; };
    const fmt = iso => iso ? new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';
    const pct = Math.round(computeProjectCompletion(p));
    const done = (p.tasks || []).filter(t => t.status === 'Finished').length;

    set('customer', [p.customer, (p.customerSub || '').replace(/^\((.*)\)$/, '$1')].filter(Boolean).join(' · '));
    set('product', p.product || '—');
    set('status', p.status);
    const statusEl = d.querySelector('[data-project-view="status"]');
    if (statusEl) statusEl.className = `inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold ${PROJECT_STATUS_STYLES[p.status] || PROJECT_STATUS_STYLES['Processing']}`;
    set('manager', p.manager || '—');
    set('managerAvatar', p.manager ? initialsOf(p.manager) : '—');
    set('startDate', fmt(p.startDate));
    set('description', p.description || '—');
    set('deadline', fmt(p.deadline));
    set('deadlineShort', fmt(p.deadline));
    set('maintEnd', p.maintEnd && p.maintEnd !== '-' ? p.maintEnd : '—');
    set('timeLeft', deadlineInfo(p).text);
    set('tasksDone', String(done));
    set('tasksTotal', String((p.tasks || []).length));
    set('progress', pct + '%');
    d.querySelector('[data-project-view="progressBar"]').style.width = pct + '%';
    // Video products are not tracked task by task, so they show no progress.
    d.querySelectorAll('[data-project-view-block]').forEach(el => el.classList.toggle('hidden', isVideoProduct(p)));
    d.querySelector('[data-project-view="team"]').innerHTML = (p.team || []).map(m => `
        <span class="inline-flex items-center gap-2 pl-1 pr-3 py-1 rounded-full bg-white/[0.04] border border-white/10 text-sm text-slate-200">
            <span class="w-6 h-6 rounded-full ${avatarToneFor(m)} text-xs font-semibold inline-flex items-center justify-center">${escapeHtml(initialsOf(m))}</span>${escapeHtml(m)}
        </span>`).join('') || '<span class="text-sm text-slate-500">No one yet</span>';

    AxisDrawer.open('drawer-project-view', { title: p.name, breadcrumb: p.code, description: `Led by ${p.manager}. ${pct}% done.` });
};

window.openProjectEdit = function(projectId) {
    if (!canManageModules) return;
    const p = projects.find(x => x.id === projectId);
    if (!p) return;
    viewingProjectId = p.id;
    const managerSel = document.getElementById('edit-proj-manager');
    if (p.manager && ![...managerSel.options].some(o => o.value === p.manager)) {
        managerSel.add(new Option(p.manager, p.manager));
    }
    managerSel.value = p.manager || '';
    document.getElementById('edit-proj-project').value = String(p.projectId);
    document.getElementById('edit-proj-name').value = p.name || '';
    document.getElementById('edit-proj-customer').value = p.customer || '';
    document.getElementById('edit-proj-status').value = p.status;
    document.getElementById('edit-proj-start').value = p.startDate || '';
    document.getElementById('edit-proj-desc').value = p.description || '';
    document.getElementById('edit-proj-default').checked = p.isDefault === true;
    document.getElementById('edit-proj-deadline').value = p.deadline || '';
    syncDateRangeField(document.getElementById('edit-proj-schedule'));
    // Team: everyone who can be assigned, plus anyone already on the team who is no longer in that list
    const team = p.team || [];
    const people = [...new Set([...HANDLERS, ...team])];
    document.getElementById('edit-proj-team').innerHTML = people.map(name => `
        <label class="axis-team-chip">
            <input type="checkbox" value="${escapeHtml(name)}" ${team.includes(name) ? 'checked' : ''}>
            <span>${escapeHtml(name)}</span>
        </label>`).join('');

    AxisDrawer.close('drawer-project-view');
    AxisDrawer.open('drawer-project-edit', { title: `Edit ${p.name}`, breadcrumb: p.code });
};

/** The Team table shows how many people are ticked. Kept up to date as boxes change and as the list is filled. */
function syncTeamPickerCount(picker) {
    const total = picker.querySelectorAll('input[type="checkbox"]').length;
    const selected = picker.querySelectorAll('input[type="checkbox"]:checked').length;
    picker.dataset.countLabel = total ? `${selected} of ${total} selected` : 'No one to choose from';
}
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.axis-team-picker').forEach(picker => {
        syncTeamPickerCount(picker);
        picker.addEventListener('change', () => syncTeamPickerCount(picker));
        picker.closest('form')?.addEventListener('reset', () => setTimeout(() => syncTeamPickerCount(picker), 0));
        new MutationObserver(() => syncTeamPickerCount(picker)).observe(picker, { childList: true });
    });
});

window.handleUpdateProject = function(e) {
    e.preventDefault();
    const p = projects.find(x => x.id === viewingProjectId);
    if (!p) return;

    const name = document.getElementById('edit-proj-name').value.trim();
    const customer = document.getElementById('edit-proj-customer').value.trim();
    const deadline = document.getElementById('edit-proj-deadline').value;
    const errors = {};
    if (!name) errors.name = ['Give the product a name.'];
    if (!customer) errors.customer_name = ['Who is this product for?'];
    if (!deadline) errors.deadline = ['Pick a deadline.'];
    if (Object.keys(errors).length) {
        AxisDrawer.showErrors('drawer-project-edit', errors);
        return;
    }

    AxisDrawer.submit('drawer-project-edit', async () => {
        const id = await AxisAPI.idOf(p);
        const res = await AxisAPI.request(AxisAPI.url('modules.update', id), 'PATCH', {
            project_id: parseInt(document.getElementById('edit-proj-project').value, 10),
            name,
            customer_name: customer,
            manager_name: document.getElementById('edit-proj-manager').value,
            status: document.getElementById('edit-proj-status').value,
            start_date: document.getElementById('edit-proj-start').value || null,
            description: document.getElementById('edit-proj-desc').value.trim() || null,
            deadline: document.getElementById('edit-proj-deadline').value || null,
            is_default: document.getElementById('edit-proj-default').checked,
            team_members: [...document.querySelectorAll('#edit-proj-team input:checked')].map(cb => cb.value)
        });
        const updated = res.data;
        if (updated.isDefault) projects.forEach(item => { item.isDefault = false; });
        Object.assign(p, {
            isDefault: updated.isDefault,
            projectId: updated.projectId,
            projectName: updated.projectName,
            name: updated.name,
            projBadge: updated.projBadge,
            customer: updated.customer,
            customerSub: updated.customerSub,
            custBadge: updated.custBadge,
            manager: updated.manager,
            team: updated.team,
            status: updated.status,
            startDate: updated.startDate,
            description: updated.description,
            deadline: updated.deadline,
            overdue: updated.overdue
        });
        closeModal('drawer-project-edit');
        populateModuleDropdowns();
        renderProjectsTable();
        renderAxisProjectsTable();
        renderDashboard();
        renderSetupPage();
        if (activePageId === 'task-detail' && activeProjectId === p.id) renderTaskDetailPage();
        if (activePageId === 'module-details' && activeProjectId === p.id) {
            renderModuleDetailsPage();
            updateDynamicHeader(activePageId);
        }
        showToast(`Saved ${p.name}`);
    });
};

function refreshDetailSummaryCards() {
    const p = projects.find(x => x.id === activeProjectId);
    if (!p) return;
    if (activePageId === 'module-details') renderModuleDetailsPage();
    syncQuickModulePercentages();
    if (!document.getElementById('task-kpi-strip')) return;

    const tasks = pageTasks(p);
    const count = tasks.length;
    const byStatus = status => tasks.filter(t => t.status === status).length;
    const done = byStatus('Finished');
    const pct = activeMainTaskId ? tasksCompletion(tasks) : computeProjectCompletion(p);
    const estTotal = tasks.reduce((sum, t) => sum + (parseFloat(t.estHours) || 0), 0);
    const actSecTotal = tasks.reduce((sum, t) => sum + taskLiveSeconds(t), 0);
    const anyRunning = tasks.some(t => t.running);
    const issues = tasks.flatMap(t => t.issues || []);
    const openIssues = issues.filter(i => i.status === 'Open').length;
    const investigating = issues.filter(i => i.status === 'Investigating').length;
    const fixed = issues.length - openIssues - investigating;
    const strip = document.getElementById('task-kpi-strip');
    const cache = strip._kpiCache || (strip._kpiCache = {});
    /** Rebuild a card's visual/footer only when its inputs change (the timer refreshes every second). */
    const paint = (key, signature, build) => {
        if (cache[key] === signature) return;
        cache[key] = signature;
        build();
    };
    const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

    // 1. Overall progress — mean task progress, one column per task
    setKpiValue(document.getElementById('kpi-td-progress'), +pct.toFixed(1), { decimals: 1, unit: '%' });
    setKpiStatus('td-progress', p.status);
    setKpiText('kpi-td-progress-desc', `Average across ${plural(count, 'task')}`);
    const progressSig = tasks.map(t => `${t.id}:${formatProgressValue(t.progress)}`).join('|');
    paint('progress', progressSig, () => {
        const sorted = [...tasks].sort((a, b) => b.progress - a.progress);
        document.getElementById('kpi-td-progress-visual').innerHTML = count
            ? `<div class="axis-kpi-columns" role="img" aria-label="Progress per task, highest to lowest">
                ${sorted.map((t, i) => `<span class="axis-kpi-columns__bar" style="height:${Math.max(4, t.progress)}%;transition-delay:${i * 40}ms" title="${escapeHtml(t.name)}: ${formatProgressValue(t.progress)}%"></span>`).join('')}
               </div>`
            : '';
        document.getElementById('kpi-td-progress-footer').innerHTML = count
            ? `<span>Lowest <span class="text-slate-200 font-mono">${formatProgressValue(sorted[count - 1].progress)}%</span></span><span>Highest <span class="text-slate-200 font-mono">${formatProgressValue(sorted[0].progress)}%</span></span>`
            : '<span>No tasks yet</span>';
    });

    // 2. Tasks done — completed count with the status breakdown
    setKpiValue(document.getElementById('kpi-td-done'), done, { unit: ` / ${count}` });
    setKpiStatus('td-done', `${count ? Math.round((done / count) * 100) : 0}% done`);
    const segments = [
        { label: 'Finished', count: done, opacity: 1 },
        { label: 'Processing', count: byStatus('Processing'), color: '#38BDF8' },
        { label: 'Not yet started', count: byStatus('Not yet started'), color: '#FBBF24' },
    ];
    const remaining = segments.slice(1).filter(seg => seg.count > 0).map(seg => `${seg.count} ${seg.label.toLowerCase()}`);
    setKpiText('kpi-td-done-desc', remaining.length ? remaining.join(' · ') : (count ? 'Everything is done' : 'No tasks yet'));
    paint('done', segments.map(seg => seg.count).join('|'), () => {
        document.getElementById('kpi-td-done-visual').innerHTML = count ? kpiBarHtml(segments, `Tasks: ${segments.map(seg => `${seg.count} ${seg.label.toLowerCase()}`).join(', ')}`) : '';
        document.getElementById('kpi-td-done-footer').innerHTML = `<span>${plural(count, 'task')} in this project</span>`;
    });

    // 3. Time logged — live clock against the estimate
    const timeEl = document.getElementById('kpi-td-time');
    timeEl.textContent = formatHMS(actSecTotal);
    timeEl.setAttribute('aria-label', `${formatHMS(actSecTotal)} logged`);
    const statusDot = document.querySelector('#kpi-td-time-status .axis-kpi__badge-dot');
    if (statusDot) statusDot.classList.toggle('axis-kpi__badge-dot--live', anyRunning);
    setKpiStatus('td-time', anyRunning ? 'Live' : 'Paused');
    const loggedHours = actSecTotal / 3600;
    const usedPct = estTotal > 0 ? (loggedHours / estTotal) * 100 : 0;
    setKpiText('kpi-td-time-desc', `Estimate ${+estTotal.toFixed(1)}h · ${+loggedHours.toFixed(1)}h logged`);
    paint('time', `${Math.round(usedPct)}|${estTotal}`, () => {
        const over = usedPct > 100;
        document.getElementById('kpi-td-time-visual').innerHTML = estTotal > 0
            ? `<div class="axis-kpi-bar" role="img" aria-label="${Math.round(usedPct)}% of the estimate used">
                <span class="axis-kpi-bar__seg" style="flex:${Math.min(100, usedPct)};${over ? 'background:#FBBF24;' : ''}"></span>
                ${usedPct < 100 ? `<span class="axis-kpi-bar__seg" style="flex:${100 - usedPct};opacity:0.18"></span>` : ''}
               </div>`
            : '';
        document.getElementById('kpi-td-time-footer').innerHTML = estTotal > 0
            ? (over
                ? `<span class="text-amber-300">${Math.round(usedPct - 100)}% over the estimate</span>`
                : `<span><span class="text-slate-200 font-mono">${Math.round(usedPct)}%</span> of the estimate used</span>`)
            : '<span>No estimate set</span>';
    });

    // 4. Issues & fixes — notes by status, with a shortcut to the drawer
    setKpiValue(document.getElementById('kpi-td-issues'), issues.length, { unit: issues.length === 1 ? ' note' : ' notes' });
    setKpiStatus('td-issues', openIssues + investigating > 0 ? `${openIssues + investigating} open` : 'All fixed', openIssues + investigating > 0 ? 'warn' : null);
    setKpiText('kpi-td-issues-desc', issues.length ? `${openIssues} open · ${investigating} investigating · ${fixed} fixed` : 'No notes logged yet');
    paint('issues', `${openIssues}|${investigating}|${fixed}`, () => {
        const issueSegments = [
            { label: 'Open', count: openIssues, color: '#FBBF24' },
            { label: 'Investigating', count: investigating, color: '#38BDF8' },
            { label: 'Fixed', count: fixed, color: '#34D399' },
        ];
        document.getElementById('kpi-td-issues-visual').innerHTML = issues.length ? kpiBarHtml(issueSegments, `Notes: ${openIssues} open, ${investigating} investigating, ${fixed} fixed`) : '';
        const withNotes = tasks.filter(t => (t.issues || []).length > 0).length;
        document.getElementById('kpi-td-issues-footer').innerHTML = `<span>On ${plural(withNotes, 'task')}</span>
            <button type="button" onclick="openDevIssueDrawer()" class="text-amber-300 hover:text-amber-200 font-medium shrink-0 inline-flex items-center gap-1">View notes <i class="fa-solid fa-arrow-right text-[10px]" aria-hidden="true"></i></button>`;
    });

    revealKpiCards('task-kpi-strip');
}

window.setTaskIssueFilter = function(filterMode) {
    taskIssueFilter = filterMode || 'all';

    const issueSelect = document.getElementById('td-flt-issue');
    if (issueSelect) issueSelect.value = taskIssueFilter;

    renderTasksTableRows(true);
};

/** The note just saved gets a short highlight so it is easy to spot in the list. */
let lastAddedIssue = null;
let lastAddedIssueTimer = null;

/** The product the page behind the note drawer was showing; picking another product in the drawer must not move the page. */
let issueDrawerOriginProjectId = null;
document.addEventListener('axis-drawer:closed', event => {
    if (event.target?.id !== 'dev-issue-drawer' || issueDrawerOriginProjectId === null) return;
    const origin = issueDrawerOriginProjectId;
    issueDrawerOriginProjectId = null;
    if (activeProjectId !== origin && projects.some(product => product.id === origin)) {
        activeProjectId = origin;
        refreshWorkspaceAfterChange();
    }
});

window.openDevIssueDrawer = function(taskId, projectId = null) {
    if (projectId !== null && projectId !== undefined) {
        const target = projects.find(x => String(x.id) === String(projectId));
        if (target) activeProjectId = target.id;
    }

    const p = projects.find(x => x.id === activeProjectId) || projects[0];
    if (!p || !p.tasks || p.tasks.length === 0) return;

    if (taskId) {
        activeDrawerTaskId = taskId;
    } else if (!p.tasks.some(t => t.id === activeDrawerTaskId)) {
        activeDrawerTaskId = p.tasks[0].id;
    }

    drawerFilterMode = 'all';
    issueDrawerOriginProjectId = activeProjectId;
    showIssuePicker(p);
    renderDevIssueDrawerContent();
    const openTask = p.tasks.find(t => t.id === activeDrawerTaskId);
    setIssueComposerOpen(!(openTask && openTask.issues && openTask.issues.length), { focus: false });
    AxisDrawer.open('dev-issue-drawer');
    renderTasksTableRows();
};

/** Add issue from the Issues list: the note form opens with a product and task to choose, so nobody has to open a task first. */
window.openAddIssue = function() {
    if (!canAddOwnTask) return;
    const withTasks = projects.filter(product => (product.tasks || []).length);
    if (!withTasks.length) {
        showToast('Add a task first. An issue is written against a task.');
        return;
    }
    const current = withTasks.find(product => product.id === activeProjectId) || withTasks[0];
    activeProjectId = current.id;
    drawerFilterMode = 'all';
    showIssuePicker(current);
    renderDevIssueDrawerContent();
    setIssueComposerOpen(true, { focus: false });
    AxisDrawer.open('dev-issue-drawer');
};

/**
 * Fill and show the Product / Main task / Task choices of the note form, starting on the product given and the
 * task now open (activeDrawerTaskId), so the bug icon on a task lands on that task and it can still be switched.
 */
function showIssuePicker(current) {
    const productSelect = document.getElementById('did-pick-product');
    const picker = document.getElementById('did-picker');
    if (!productSelect || !picker) return;
    const withTasks = projects.filter(product => (product.tasks || []).length);
    productSelect.innerHTML = withTasks.map(product => `<option value="${product.id}">${escapeHtml(product.name)}</option>`).join('');
    productSelect.value = String(current.id);
    fillIssueMainTaskPicker();
    picker.hidden = false;
}

/**
 * The Main task choice of the Add issue form: the product's main tasks that have tasks, then "No main task"
 * when some tasks belong to none. It narrows the Task list, so a product with many tasks is easy to search.
 */
function fillIssueMainTaskPicker() {
    const product = projects.find(x => x.id === activeProjectId);
    const select = document.getElementById('did-pick-main-task');
    if (!product || !select) return;
    const groups = mainTasks
        .filter(mt => (product.tasks || []).some(task => task.mainTaskId === mt.id))
        .map(mt => ({ value: String(mt.id), name: mt.name }));
    if ((product.tasks || []).some(task => !task.mainTaskId)) groups.push({ value: 'none', name: 'No main task' });
    select.innerHTML = groups.map(group => `<option value="${group.value}">${escapeHtml(group.name)}</option>`).join('');
    // Start on the main task of the task that is open, when it is in this product
    const openTask = (product.tasks || []).find(task => task.id === activeDrawerTaskId);
    const openGroup = openTask ? String(openTask.mainTaskId ?? 'none') : null;
    select.value = groups.some(group => group.value === openGroup) ? openGroup : (groups[0]?.value ?? '');
    fillIssueTaskPicker();
}

/** The tasks of the chosen product and main task. */
function issuePickerTasks(product) {
    const chosen = document.getElementById('did-pick-main-task')?.value;
    if (!chosen) return product.tasks || [];
    return (product.tasks || []).filter(task => (chosen === 'none' ? !task.mainTaskId : String(task.mainTaskId) === chosen));
}

function fillIssueTaskPicker() {
    const product = projects.find(x => x.id === activeProjectId);
    const taskSelect = document.getElementById('did-pick-task');
    if (!product || !taskSelect) return;
    const tasks = issuePickerTasks(product);
    taskSelect.innerHTML = tasks.map(task => `<option value="${task.id}">${escapeHtml(task.name)}</option>`).join('');
    if (tasks.length) activeDrawerTaskId = tasks.some(task => task.id === activeDrawerTaskId) ? activeDrawerTaskId : tasks[0].id;
    taskSelect.value = String(activeDrawerTaskId);
}

window.pickIssueProduct = function(productId) {
    const product = projects.find(x => String(x.id) === String(productId));
    if (!product || !product.tasks.length) return;
    activeProjectId = product.id;
    activeDrawerTaskId = product.tasks[0].id;
    fillIssueMainTaskPicker();
    renderDevIssueDrawerContent();
};

window.pickIssueMainTask = function() {
    fillIssueTaskPicker();
    renderDevIssueDrawerContent();
};

window.pickIssueTask = function(taskId) {
    activeDrawerTaskId = Number(taskId);
    renderDevIssueDrawerContent();
};

window.closeDevIssueDrawer = function() {
    // The drawer's on-close hook re-renders the task rows
    AxisDrawer.close('dev-issue-drawer');
};

window.toggleTaskIssueDrawer = function(taskId) {
    openDevIssueDrawer(taskId);
};

window.stepDevIssueTask = function(direction) {
    const p = projects.find(x => x.id === activeProjectId) || projects[0];
    if (!p || !p.tasks || p.tasks.length === 0) return;
    const idx = p.tasks.findIndex(t => t.id === activeDrawerTaskId);
    const nextIdx = (idx + direction + p.tasks.length) % p.tasks.length;
    activeDrawerTaskId = p.tasks[nextIdx].id;
    renderDevIssueDrawerContent();
    renderTasksTableRows();
};

/**
 * Show or hide the "Add a note" form. The footer follows it: Close only while it is hidden,
 * Cancel + Save note while it is open, so Save never looks like it saves the notes above.
 */
window.setIssueComposerOpen = function(open, { focus = true } = {}) {
    const composer = document.getElementById('did-composer');
    const opener = document.getElementById('did-compose-open');
    if (!composer || !opener) return;
    composer.classList.toggle('hidden', !open);
    opener.classList.toggle('hidden', open);
    document.getElementById('did-footer-close')?.classList.toggle('hidden', open);
    document.getElementById('did-footer-cancel')?.classList.toggle('hidden', !open);
    document.getElementById('did-footer-save')?.classList.toggle('hidden', !open);

    const firstField = document.getElementById('did-input-enc');
    // AxisDrawer focuses [data-drawer-autofocus] when the drawer opens
    firstField?.toggleAttribute('data-drawer-autofocus', open);
    opener.toggleAttribute('data-drawer-autofocus', !open);
    if (!open) AxisDrawer.clearErrors?.('dev-issue-drawer');
    if (focus) (open ? firstField : opener)?.focus({ preventScroll: !open });
};

window.setDrawerIssueFilter = function(mode) {
    drawerFilterMode = mode || 'all';
    renderDevIssueDrawerContent();
};

window.renderDevIssueDrawerContent = function() {
    const p = projects.find(x => x.id === activeProjectId) || projects[0];
    if (!p) return;
    const tIdx = p.tasks.findIndex(x => x.id === activeDrawerTaskId);
    const t = tIdx >= 0 ? p.tasks[tIdx] : p.tasks[0];
    if (!t) return;
    activeDrawerTaskId = t.id;
    if (!Array.isArray(t.issues)) t.issues = [];

    const statusBadge = document.getElementById('did-task-status');
    const titleEl = document.getElementById('did-task-title');
    const authorEl = document.getElementById('did-author-pill');

    if (statusBadge) statusBadge.textContent = `${t.status} (${formatProgressValue(t.progress)}%)`;
    if (titleEl) titleEl.textContent = `Task ${tIdx + 1}: ${t.name} · ${t.handler}`;
    AxisDrawer.configure('dev-issue-drawer', {
        title: `Task ${tIdx + 1}: ${t.name}`,
        breadcrumb: `${p.code} · ${p.name}`,
        description: `Assigned to ${t.handler}. Bugs hit while building it, and how they were fixed.`,
    });
    if (authorEl) authorEl.textContent = `Posting as ${currentUser.name}`;

    const total = t.issues.length;
    const openCnt = t.issues.filter(i => i.status !== 'Resolved').length;
    const resCnt = t.issues.filter(i => i.status === 'Resolved').length;

    document.getElementById('did-kpi-total').textContent = String(total);
    document.getElementById('did-kpi-open').textContent = String(openCnt);
    document.getElementById('did-kpi-resolved').textContent = String(resCnt);

    const tabAll = document.getElementById('did-tab-all');
    const tabOpen = document.getElementById('did-tab-open');
    const tabRes = document.getElementById('did-tab-resolved');
    [[tabAll, 'all'], [tabOpen, 'open'], [tabRes, 'resolved']].forEach(([tab, mode]) => {
        if (!tab) return;
        tab.className = `axis-note-tab${drawerFilterMode === mode ? ' is-active' : ''}`;
        tab.setAttribute('aria-pressed', drawerFilterMode === mode ? 'true' : 'false');
    });
    // Previous / next task only make sense when the module has more than one task
    document.querySelectorAll('#dev-issue-drawer [onclick^="stepDevIssueTask"]').forEach(btn => { btn.disabled = p.tasks.length < 2; });

    const filtered = t.issues.filter(iss => {
        if (drawerFilterMode === 'open') return iss.status !== 'Resolved';
        if (drawerFilterMode === 'resolved') return iss.status === 'Resolved';
        return true;
    });

    const listEl = document.getElementById('did-notes-list');
    if (!listEl) return;

    if (filtered.length === 0) {
        const emptyText = total === 0
            ? `Hit a bug or found a fix? Add the first note for <strong class="text-white">${escapeHtml(t.name)}</strong>.`
            : drawerFilterMode === 'open' ? 'Nothing open — every note on this task is fixed.' : 'No fixed notes yet.';
        listEl.innerHTML = `
            <div class="axis-note-empty">
                <span class="axis-note-empty__icon" aria-hidden="true"><i class="fa-solid fa-clipboard-check"></i></span>
                <div class="text-sm font-semibold text-white mt-3">${total === 0 ? 'No notes yet' : 'Nothing to show'}</div>
                <p class="text-xs text-slate-400 mt-1 max-w-xs mx-auto">${emptyText}</p>
            </div>`;
        return;
    }

    const SEVERITY_CLS = { Critical: 'is-critical', High: 'is-high', Medium: 'is-medium', Low: 'is-low' };
    const STATUS_META = {
        Open: { cls: 'is-open', label: 'Open', icon: 'fa-circle-exclamation' },
        Investigating: { cls: 'is-investigating', label: 'Investigating', icon: 'fa-magnifying-glass' },
        Resolved: { cls: 'is-resolved', label: 'Fixed', icon: 'fa-circle-check' },
    };
    listEl.innerHTML = filtered.map(iss => {
        const status = STATUS_META[iss.status] || STATUS_META.Open;
        const sev = iss.severity || 'High';
        const nextLabel = { Open: 'Investigating', Investigating: 'Fixed', Resolved: 'Open' }[iss.status] || 'Investigating';
        return `
            <article class="axis-note ${status.cls}${iss === lastAddedIssue ? ' is-new' : ''}">
                <header class="flex items-start justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                        <span class="axis-note__chip">${escapeHtml(iss.type)}</span>
                        <span class="axis-note__sev ${SEVERITY_CLS[sev] || 'is-high'}">${escapeHtml(sev)}</span>
                        <span class="text-xs text-slate-400 whitespace-nowrap">${escapeHtml(iss.author)} · ${escapeHtml(iss.timestamp || 'Just now')}</span>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" onclick="cycleIssueStatus(${t.id}, ${iss.id})" class="axis-note__status ${status.cls}"
                            title="Change to ${nextLabel}" aria-label="Status: ${status.label}. Change to ${nextLabel}.">
                            <i class="fa-solid ${status.icon} text-[10px]" aria-hidden="true"></i>${status.label}
                        </button>
                        <button type="button" onclick="deleteTaskIssueNote(${t.id}, ${iss.id})" class="axis-row-btn axis-row-btn--danger" title="Delete note" aria-label="Delete this note">
                            <i class="fa-regular fa-trash-can text-xs" aria-hidden="true"></i>
                        </button>
                    </div>
                </header>
                <div class="mt-3">
                    <div class="axis-note__label">What went wrong</div>
                    <p class="text-sm text-slate-100 leading-relaxed mt-1 whitespace-pre-line">${escapeHtml(iss.encountered)}</p>
                </div>
                <div class="mt-3">
                    <label class="axis-note__label" for="issue-fix-${iss.id}">How it was fixed</label>
                    <input type="text" id="issue-fix-${iss.id}" value="${escapeHtml(iss.resolution || '')}"
                        placeholder="${iss.status === 'Resolved' ? 'No fix described yet. Add one' : 'Not fixed yet. Describe the fix here'}"
                        oninput="updateIssueResolutionText(${t.id}, ${iss.id}, this.value)"
                        class="axis-input w-full h-9 px-3 mt-1 text-sm">
                </div>
            </article>`;
    }).join('');
};

/** New note: the status follows the fix field (Resolved when a fix is written) until you pick one yourself. */
window.syncNewIssueStatusFromFix = function(value) {
    const select = document.getElementById('did-input-status');
    if (!select || select.dataset.touched === 'true') return;
    select.value = value.trim() ? 'Resolved' : 'Open';
};

window.submitDrawerIssueNote = function(e) {
    e.preventDefault();
    // The whole drawer is one form: ignore Enter pressed inside an existing note's inline editor
    if (!e.submitter && !document.activeElement?.closest('[data-note-composer]')) return;
    const p = projects.find(x => x.id === activeProjectId) || projects[0];
    if (!p) return;
    const t = p.tasks.find(x => x.id === activeDrawerTaskId) || p.tasks[0];
    if (!t) return;
    if (!Array.isArray(t.issues)) t.issues = [];

    const typeVal = document.getElementById('did-input-type').value;
    const sevVal = document.getElementById('did-input-severity').value;
    const statusVal = document.getElementById('did-input-status').value;
    const encEl = document.getElementById('did-input-enc');
    const fixEl = document.getElementById('did-input-fix');

    const encountered = encEl.value.trim();
    const resolutionInput = fixEl.value.trim();
    const resolution = resolutionInput;
    if (!encountered) {
        AxisDrawer.showErrors('dev-issue-drawer', { encountered: ['Tell us what went wrong.'] });
        return;
    }

    const now = new Date();
    const draft = {
        id: -Date.now(),
        type: typeVal,
        severity: sevVal,
        status: statusVal,
        encountered: encountered,
        resolution: resolution,
        author: currentUser.name,
        timestamp: now.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' }) + ' ' +
            now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: false })
    };
    t.issues.unshift(draft);
    lastAddedIssue = draft;
    clearTimeout(lastAddedIssueTimer);
    lastAddedIssueTimer = setTimeout(() => { lastAddedIssue = null; }, 2000);
    drawerFilterMode = 'all';

    draft._pending = AxisAPI.idOf(t)
        .then(taskId => AxisAPI.request(AxisAPI.url('issues.store', taskId), 'POST', {
            category: typeVal,
            severity: sevVal,
            status: statusVal,
            encountered: encountered,
            resolution: resolutionInput || null
        }))
        .then(res => {
            Object.assign(draft, res.data);
            delete draft._pending;
            renderDevIssueDrawerContent();
            renderTasksTableRows();
            refreshWorkspaceAfterChange();
            showToast(`Issue note added · ${t.name}`);
        })
        .catch(err => {
            draft._failed = true;
            delete draft._pending;
            t.issues = t.issues.filter(i => i !== draft);
            renderDevIssueDrawerContent();
            renderTasksTableRows();
            refreshWorkspaceAfterChange();
            AxisAPI.fail(err);
        });

    encEl.value = '';
    fixEl.value = '';
    const statusSelect = document.getElementById('did-input-status');
    statusSelect.value = 'Open';
    delete statusSelect.dataset.touched;
    setIssueComposerOpen(false);
    const notesList = document.getElementById('did-notes-list');
    if (notesList) notesList.closest('[data-drawer-body]').scrollTo({ top: 0, behavior: 'smooth' });

    renderDevIssueDrawerContent();
    renderTasksTableRows();
    renderDashboard();
    showToast(`Note added to "${t.name}"`);
};

window.cycleIssueStatus = function(taskId, issueId) {
    const p = projects.find(x => x.id === activeProjectId);
    if (!p) return;
    const t = p.tasks.find(x => x.id === taskId);
    if (!t || !t.issues) return;
    const iss = t.issues.find(i => i.id === issueId);
    if (!iss) return;

    const order = ['Open', 'Investigating', 'Resolved'];
    const prevStatus = iss.status;
    const nextIdx = (order.indexOf(iss.status) + 1) % order.length;
    iss.status = order[nextIdx];

    if (iss.status === 'Resolved') {
        showToast('Marked as fixed');
    } else if (iss.status === 'Open') {
        showToast('Reopened');
    } else {
        showToast('Looking into it');
    }

    renderDevIssueDrawerContent();
    renderTasksTableRows();

    AxisAPI.idOf(iss)
        .then(id => AxisAPI.request(AxisAPI.url('issues.cycle', id), 'POST'))
        .then(res => {
            if (res.data.status !== iss.status) {
                iss.status = res.data.status;
                renderDevIssueDrawerContent();
                renderTasksTableRows();
            }
        })
        .catch(err => AxisAPI.fail(err, () => {
            iss.status = prevStatus;
            renderDevIssueDrawerContent();
            renderTasksTableRows();
        }));
};

window.updateIssueResolutionText = function(taskId, issueId, newText) {
    const p = projects.find(x => x.id === activeProjectId);
    if (!p) return;
    const t = p.tasks.find(x => x.id === taskId);
    if (!t || !t.issues) return;
    const iss = t.issues.find(i => i.id === issueId);
    if (iss) {
        iss.resolution = newText;
        AxisAPI.debounce(`issue:${issueId}:resolution`, () => {
            AxisAPI.idOf(iss)
                .then(id => AxisAPI.request(AxisAPI.url('issues.update', id), 'PATCH', { resolution: iss.resolution }))
                .then(() => showToast(`Fix saved · ${t.name}`))
                .catch(err => AxisAPI.fail(err));
        }, 600);
    }
};

window.deleteTaskIssueNote = async function(taskId, issueId) {
    const p = projects.find(x => x.id === activeProjectId);
    if (!p) return;
    const t = p.tasks.find(x => x.id === taskId);
    if (!t || !t.issues) return;
    const note = t.issues.find(i => i.id === issueId);
    if (!note) return;
    const confirmed = await AxisDrawer.confirm({
        title: 'Delete this note?',
        breadcrumb: t.name,
        message: note.encountered,
        confirmLabel: 'Delete note'
    });
    if (!confirmed) return;
    const idx = t.issues.findIndex(i => i.id === issueId);
    if (idx === -1) return;
    const removed = t.issues[idx];
    t.issues = t.issues.filter(i => i.id !== issueId);
    renderDevIssueDrawerContent();
    renderTasksTableRows();
    showToast('Note deleted');

    AxisAPI.idOf(removed)
        .then(id => AxisAPI.request(AxisAPI.url('issues.destroy', id), 'DELETE'))
        .catch(err => AxisAPI.fail(err, () => {
            t.issues.splice(idx, 0, removed);
            renderDevIssueDrawerContent();
            renderTasksTableRows();
        }));
};

function syncTaskFilterChipsUI(filteredCount, totalCount) {
    const mSelect = document.getElementById('td-flt-maintask');
    const mVal = mSelect && !mSelect.hidden ? mSelect.value : 'all';
    const hVal = document.getElementById('td-flt-handler')?.value || 'all';
    const sVal = document.getElementById('td-flt-status')?.value || 'all';
    const pVal = document.getElementById('td-flt-priority')?.value || 'all';
    const sortVal = document.getElementById('td-flt-sort')?.value || 'default';
    const qVal = (document.getElementById('task-inline-search')?.value || '').trim();

    const clrBtn = document.getElementById('td-clear-search-btn');
    if (clrBtn) clrBtn.classList.toggle('hidden', !qVal);

    const chips = [];
    if (taskIssueFilter !== 'all') {
        chips.push({ key: 'issue', label: `Show: ${{ running: 'Timer running', open: 'Open issues', resolved: 'Fixed' }[taskIssueFilter] || taskIssueFilter}` });
    }
    if (mVal !== 'all') {
        chips.push({ key: 'maintask', label: `Main task: ${mSelect.selectedOptions[0]?.textContent.replace(/ \(\d+\)$/, '') || mVal}` });
    }
    if (hVal !== 'all') {
        chips.push({ key: 'handler', label: `Assignee: ${hVal}` });
    }
    if (sVal !== 'all') {
        chips.push({ key: 'status', label: `Status: ${sVal}` });
    }
    if (pVal !== 'all') {
        chips.push({ key: 'priority', label: `Priority: ${pVal}` });
    }
    if (sortVal !== 'default') {
        const sortLabel = document.getElementById('td-flt-sort')?.selectedOptions[0]?.textContent || sortVal;
        chips.push({ key: 'sort', label: `Sorted: ${sortLabel}` });
    }
    if (qVal) {
        chips.push({ key: 'search', label: `Search: "${qVal}"` });
    }

    const bar = document.getElementById('td-active-chips-bar');
    const list = document.getElementById('td-active-chips-list');
    if (bar && list) {
        if (chips.length > 0) {
            bar.classList.remove('hidden');
            bar.classList.add('flex');
            list.innerHTML = chips.map(c => `
                <button type="button" onclick="clearSingleTaskFilter(${jsArg(c.key)})" class="axis-filter-chip" title="Remove this filter">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i><span>${escapeHtml(c.label)}</span>
                </button>
            `).join('');
        } else {
            bar.classList.add('hidden');
            bar.classList.remove('flex');
            list.innerHTML = '';
        }
    }

    const showPill = document.getElementById('td-showing-count-pill');
    if (showPill) {
        showPill.textContent = `Showing ${filteredCount} of ${totalCount} tasks`;
    }
}

function renderTasksTableRows(flashCard = false) {
    const p = projects.find(x => x.id === activeProjectId);
    const tbody = document.getElementById('tasks-tbody');
    const cardsWrap = document.getElementById('td-cards-view-wrap');
    if (!tbody || !p) return;

    const pTasks = pageTasks(p);
    pTasks.forEach(t => {
        if (!Array.isArray(t.issues)) t.issues = [];
    });

    // Update Quick Filter Pill Counters
    const allCount = pTasks.length;
    const runCount = pTasks.filter(t => t.running).length;
    const openCount = pTasks.filter(t => t.issues.some(i => i.status !== 'Resolved')).length;
    const resCount = pTasks.filter(t => t.issues.length > 0 && t.issues.every(i => i.status === 'Resolved')).length;

    const elAll = document.getElementById('cnt-tasks-all');
    const elRun = document.getElementById('cnt-tasks-running');
    const elOpen = document.getElementById('cnt-tasks-open');
    const elRes = document.getElementById('cnt-tasks-resolved');
    if (elAll) elAll.textContent = `All tasks (${allCount})`;
    if (elRun) elRun.textContent = `Timer running (${runCount})`;
    if (elOpen) elOpen.textContent = `Open issues (${openCount})`;
    if (elRes) elRes.textContent = `Fixed (${resCount})`;

    const mVal = document.getElementById('td-flt-maintask')?.value || 'all';
    const hVal = document.getElementById('td-flt-handler')?.value || 'all';
    const sVal = document.getElementById('td-flt-status')?.value || 'all';
    const pVal = document.getElementById('td-flt-priority')?.value || 'all';
    const sortVal = document.getElementById('td-flt-sort')?.value || 'default';
    const inlineQuery = (document.getElementById('task-inline-search')?.value || '').toLowerCase().trim();

    let filteredTasks = pTasks.filter(t => {
        const matchIssue =
            taskIssueFilter === 'running' ? Boolean(t.running) :
            taskIssueFilter === 'open' ? t.issues.some(i => i.status !== 'Resolved') :
            taskIssueFilter === 'resolved' ? (t.issues.length > 0 && t.issues.every(i => i.status === 'Resolved')) :
            true;
        const matchM = mVal === 'all' || (mVal === 'none' ? !t.mainTaskId : String(t.mainTaskId) === mVal);
        const matchH = hVal === 'all' || t.handler === hVal;
        const matchS = sVal === 'all' || t.status === sVal;
        const matchP = pVal === 'all' || t.priority === pVal;
        const matchSearch = !inlineQuery ||
            t.name.toLowerCase().includes(inlineQuery) ||
            t.description.toLowerCase().includes(inlineQuery) ||
            t.handler.toLowerCase().includes(inlineQuery);
        return matchIssue && matchM && matchH && matchS && matchP && matchSearch;
    });

    // Apply Sort Order
    const prioRank = { High: 3, Medium: 2, Low: 1 };
    if (sortVal === 'progress-desc') filteredTasks.sort((a, b) => (parseFloat(b.progress) || 0) - (parseFloat(a.progress) || 0));
    if (sortVal === 'progress-asc') filteredTasks.sort((a, b) => (parseFloat(a.progress) || 0) - (parseFloat(b.progress) || 0));
    if (sortVal === 'hours-desc') filteredTasks.sort((a, b) => (parseInt(b.actSeconds, 10) || 0) - (parseInt(a.actSeconds, 10) || 0));
    if (sortVal === 'priority') filteredTasks.sort((a, b) => (prioRank[b.priority] || 0) - (prioRank[a.priority] || 0));
    if (sortVal.startsWith('deadline-')) {
        // Tasks without a deadline always go last, whichever direction
        const dir = sortVal === 'deadline-asc' ? 1 : -1;
        filteredTasks.sort((a, b) => (!a.endDate) - (!b.endDate) || (a.endDate && b.endDate ? dir * a.endDate.localeCompare(b.endDate) : 0));
    }
    syncSortHeaders('data-task-sort', sortVal.startsWith('deadline-') ? { key: 'deadline', dir: sortVal.slice(9) } : { key: null });

    syncTaskFilterChipsUI(filteredTasks.length, pTasks.length);

    if (flashCard) {
        const resCard = document.getElementById('td-results-card');
        if (resCard) {
            resCard.classList.remove('filter-result-flash');
            void resCard.offsetWidth;
            resCard.classList.add('filter-result-flash');
        }
    }

    if (filteredTasks.length === 0) {
        AxisPager.hide('tasks');
        // A module with no tasks at all needs "add one" for leaders, not "clear your filters"
        const emptyHtml = pTasks.length === 0 ? `
            <div class="py-12 text-center space-y-2">
                <div class="text-sm font-semibold text-white">No tasks yet</div>
                <p class="text-xs text-slate-400">${canCreateTask ? `Add the first task for ${escapeHtml(p.name)}.` : 'No tasks have been added yet.'}</p>
                ${canCreateTask ? '<button type="button" onclick="openModal(\'modal-create-task\')" class="btn-primary-glass px-3.5 py-1.5 text-xs font-semibold mt-1">New task</button>' : ''}
            </div>
        ` : `
            <div class="py-12 text-center space-y-2">
                <div class="text-sm font-semibold text-white">No tasks match these filters</div>
                <p class="text-xs text-slate-400">Try clearing a filter.</p>
                <button type="button" onclick="resetTaskDetailFilters()" class="btn-glass px-3.5 py-1.5 text-xs font-semibold mt-1">Reset filters</button>
            </div>
        `;
        tbody.innerHTML = `<tr><td colspan="${canEditTaskList ? 10 : 9}">${emptyHtml}</td></tr>`;
        if (cardsWrap) cardsWrap.innerHTML = `<div class="col-span-2">${emptyHtml}</div>`;
        return;
    }

    const pagedTasks = AxisPager.page('tasks', filteredTasks, {
        anchor: cardsWrap || tbody.closest('table')?.parentElement,
        rerender: renderTasksTableRows,
        signature: JSON.stringify([activeProjectId, activeMainTaskId, taskIssueFilter, mVal, hVal, sVal, pVal, sortVal, inlineQuery]),
    });

    // Render Bento Card Grid View if active
    if (cardsWrap) {
        cardsWrap.innerHTML = pagedTasks.map((t, idx) => {
            const hms = formatHMS(taskLiveSeconds(t));
            const prog = Math.min(100, Math.max(0, parseFloat(t.progress) || 0));
            const timerDisabled = taskTimerStartDisabled(t);
            const issues = t.issues || [];
            const openIss = issues.filter(i => i.status !== 'Resolved').length;
            return `
                <div class="p-4 rounded-2xl bg-white/[0.03] border ${t.running ? 'border-emerald-400/50 shadow-lg shadow-emerald-500/10' : 'border-sky-400/20'} space-y-3 flex flex-col justify-between">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="font-mono text-xs font-bold text-cyan-300 bg-cyan-500/15 border border-cyan-400/30 px-2 py-0.5 rounded">TASK-${t.id}</span>
                                <h3 class="text-sm font-bold text-white mt-1">${escapeHtml(t.name)}</h3>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold ${t.status === 'Finished' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/35' : 'bg-sky-500/20 text-sky-300 border-sky-400/35'}">${escapeHtml(t.status)}</span>
                        </div>
                        <p class="text-xs text-slate-300 whitespace-pre-line bg-white/[0.04] p-2.5 rounded-xl border border-sky-400/15">${escapeHtml(t.description)}</p>
                    </div>
                    <div class="space-y-2.5 pt-2 border-t border-sky-400/15">
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-100 font-semibold"><i class="fa-solid fa-user-astronaut text-indigo-400 mr-1"></i>${escapeHtml(t.handler)}</span>
                            <span class="font-mono font-bold text-emerald-300"><span id="task-card-act-${t.id}">${hms}</span> / ${t.estHours}h</span>
                        </div>
                        <div class="w-full h-2 bg-white/[0.05] rounded-full overflow-hidden p-0.5 border border-sky-400/20">
                            <div class="h-full liquid-progress-bar rounded-full" style="width:${prog}%"></div>
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <button type="button" onclick="openDevIssueDrawer(${t.id})" class="px-2.5 py-1 rounded-lg text-xs font-semibold ${openIss > 0 ? 'bg-amber-500/20 text-amber-200 border border-amber-400/40' : 'bg-sky-500/15 text-sky-200 border-sky-400/30'}">
                                <i class="fa-solid fa-bug mr-1"></i>${issues.length} notes (${openIss} open)
                            </button>
                            ${canEditTaskList ? `
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="toggleTaskStopwatch(${t.id})" ${timerDisabled ? 'disabled aria-disabled="true"' : ''} title="${timerDisabled ? 'Finished tasks cannot be timed' : (t.running ? 'Pause timer' : 'Start timer')}"
                                    class="btn-glass px-2.5 py-1 text-xs font-semibold ${timerDisabled ? 'text-slate-400 opacity-40 cursor-not-allowed' : (t.running ? 'text-amber-300' : 'text-sky-300')}" aria-label="${t.running ? 'Pause timer' : 'Start timer'}">
                                    <i class="fa-solid ${t.running ? 'fa-pause' : 'fa-play'} mr-1" aria-hidden="true"></i>${t.running ? 'Pause' : 'Start'}
                                </button>
                                ${taskActionsHtml(t)}
                            </div>` : ''}
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    }

    // Render Compact 8-Column High-Density Table View (Zero Awkward Horizontal Squeezing)
    tbody.innerHTML = pagedTasks.map(t => renderTaskRow(t)).join('');
}


const TASK_PRIORITY_STYLES = {
    High: 'axis-priority axis-priority--high',
    Medium: 'axis-priority axis-priority--medium',
    Low: 'axis-priority axis-priority--low',
};

const TASK_STATUS_STYLES = {
    'Finished': 'bg-emerald-500/15 text-emerald-200 border-emerald-400/30',
    'Processing': 'bg-sky-500/15 text-sky-200 border-sky-400/30',
    'Not yet started': 'bg-amber-500/15 text-amber-200 border-amber-400/30',
};

/** One-line summary of a task's "* main / - sub" detail lines. */
function taskSummary(t) {
    return (t.description || '').split('\n')
        .map(l => l.trim().replace(/^[\*\-]\s*/, ''))
        .filter(Boolean)
        .join(' · ');
}

/** Swap the summary line for a textarea so the task details can be edited in place. */
window.editTaskDescription = function(taskId) {
    const preview = document.getElementById('task-desc-preview-' + taskId);
    const editor = document.getElementById('task-desc-editor-' + taskId);
    if (!preview || !editor) return;
    preview.classList.add('hidden');
    editor.classList.remove('hidden');
    editor.focus();
    editor.setSelectionRange(editor.value.length, editor.value.length);
};

const GHOST_FIELD = 'bg-transparent border border-transparent hover:border-white/10 focus:border-sky-400/50 focus:bg-white/[0.06] rounded-md outline-none transition-colors';

/** Save a task's start and due dates together (one request), rolling back on failure. */
window.updateTaskSchedule = function(taskId, startDate, endDate) {
    const { t } = findTaskWithModule(taskId);
    if (!t) return;
    const snapshot = { startDate: t.startDate, endDate: t.endDate };
    if (snapshot.startDate === startDate && snapshot.endDate === endDate) return;
    t.startDate = startDate;
    t.endDate = endDate;
    renderTasksTableRows();
    renderDailyPlanTable();
    persistTask(t, { start_date: startDate || null, deadline: endDate || null }, () => {
        Object.assign(t, snapshot);
        renderTasksTableRows();
        renderDailyPlanTable();
    });
};

/** Form date-range field (<x-axis.date-range-field>): show its two hidden values on the button. */
function syncDateRangeField(btn) {
    const start = document.getElementById(btn.dataset.startInput)?.value || null;
    const end = document.getElementById(btn.dataset.endInput)?.value || null;
    const startEl = btn.querySelector('[data-range-start]');
    const endEl = btn.querySelector('[data-range-end]');
    const spanEl = btn.querySelector('[data-range-span]');
    if (startEl) startEl.textContent = start ? shortDate(start) : 'Not set';
    if (endEl) endEl.textContent = end ? shortDate(end) : 'Not set';
    if (spanEl) {
        const days = start && end ? Math.round((new Date(end + 'T00:00:00') - new Date(start + 'T00:00:00')) / 86400000) : null;
        spanEl.textContent = days === null ? '' : `${days} day${days === 1 ? '' : 's'}`;
    }
}

/** Show the report drawer's period on its range button after the hidden From / To inputs were set by code. */
function refreshReportDateRange() {
    const field = document.getElementById('rep-modal-schedule');
    if (field) syncDateRangeField(field);
}

window.openDateRangeField = function(btn) {
    const startInput = document.getElementById(btn.dataset.startInput);
    const endInput = document.getElementById(btn.dataset.endInput);
    AxisDatePicker.open(btn, {
        start: startInput?.value || null,
        end: endInput?.value || null,
        onApply: ({ start, end }) => {
            if (startInput) startInput.value = start || '';
            if (endInput) endInput.value = end || '';
            syncDateRangeField(btn);
        },
    });
};

document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-date-range]').forEach(syncDateRangeField));

window.openTaskSchedulePicker = function(taskId, anchor) {
    const { t } = findTaskWithModule(taskId);
    if (!t) return;
    AxisDatePicker.open(anchor, {
        start: t.startDate || null,
        end: t.endDate || null,
        onApply: ({ start, end }) => updateTaskSchedule(taskId, start, end),
    });
};

/**
 * Date-range picker popover (start → due). Pick the start, then the due date; "Done" applies,
 * Cancel / Escape / clicking outside discards. Weeks start on Monday. No external library.
 */
const AxisDatePicker = (() => {
    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const WEEKDAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
    let el = null;
    let state = null;

    const pad = n => String(n).padStart(2, '0');
    const toIso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const fromIso = iso => { const [y, m, d] = String(iso).split('-').map(Number); return new Date(y, m - 1, d); };
    const todayIso = () => toIso(new Date());
    const addDays = (iso, days) => { const d = fromIso(iso); d.setDate(d.getDate() + days); return toIso(d); };
    const addMonths = (iso, months) => { const d = fromIso(iso); d.setMonth(d.getMonth() + months); return toIso(d); };
    const endOfMonth = iso => { const d = fromIso(iso); return toIso(new Date(d.getFullYear(), d.getMonth() + 1, 0)); };

    function ensure() {
        if (el) return el;
        el = document.createElement('div');
        el.id = 'axis-date-picker';
        el.className = 'axis-date-picker hidden';
        el.dataset.ownKeys = 'true'; // drawers leave this popover's Escape / Tab alone
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-label', 'Choose the start date and deadline');
        el.addEventListener('click', onClick);
        el.addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); close(); } });
        document.body.appendChild(el);
        document.addEventListener('pointerdown', e => {
            if (state && !el.contains(e.target) && !state.anchor.contains(e.target)) close();
        });
        window.addEventListener('resize', () => state && position());
        // Any scrolling container (page or a drawer body) moves the anchor: close instead of floating away
        window.addEventListener('scroll', e => { if (state && !el.contains(e.target)) close(false); }, { capture: true, passive: true });
        return el;
    }

    /**
     * Opens the calendar. With `single: true` it picks one date (`value`) instead of a start and a deadline:
     * choosing a day applies it straight away.
     */
    function open(anchor, { start, end, onApply, single = false, value = null }) {
        ensure();
        if (single) { start = value || null; end = null; }
        el.setAttribute('aria-label', single ? 'Choose a date' : 'Choose the start date and deadline');
        const focusIso = start || end || todayIso();
        const f = fromIso(focusIso);
        state = { anchor, start, end, onApply, single, field: start ? 'end' : 'start', view: new Date(f.getFullYear(), f.getMonth(), 1) };
        anchor.setAttribute('aria-expanded', 'true');
        el.classList.remove('hidden');
        render();
        position();
        // Focus the day being edited if it's in view, else the start, today, or the first day of the month
        const focusable = [state.field === 'end' ? end : start, start, todayIso()]
            .filter(Boolean)
            .map(iso => el.querySelector(`[data-date="${iso}"]:not(.is-outside)`))
            .find(Boolean) || el.querySelector('.axis-dp-day:not(.is-outside)');
        focusable?.focus();
    }

    function close(restoreFocus = true) {
        if (!state) return;
        const anchor = state.anchor;
        anchor.setAttribute('aria-expanded', 'false');
        el.classList.add('hidden');
        state = null;
        if (restoreFocus && document.body.contains(anchor)) anchor.focus({ preventScroll: true });
    }

    function position() {
        const r = state.anchor.getBoundingClientRect();
        const w = el.offsetWidth, h = el.offsetHeight, gap = 6;
        let left = Math.min(Math.max(8, r.left), window.innerWidth - w - 8);
        let top = r.bottom + gap;
        if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - gap);
        el.style.left = `${left}px`;
        el.style.top = `${top}px`;
    }

    function render() {
        const { start, field, view, single } = state;
        const end = single ? start : state.end;
        const year = view.getFullYear(), month = view.getMonth();
        const first = new Date(year, month, 1);
        const offset = (first.getDay() + 6) % 7; // Monday first
        const gridStart = new Date(year, month, 1 - offset);
        const today = todayIso();
        const days = [];
        for (let i = 0; i < 42; i++) {
            const d = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
            const iso = toIso(d);
            const cls = ['axis-dp-day'];
            if (d.getMonth() !== month) cls.push('is-outside');
            if (iso === today) cls.push('is-today');
            if (start && end && iso > start && iso < end) cls.push('is-between');
            if (iso === start) cls.push('is-start');
            if (iso === end) cls.push('is-end');
            const label = d.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
            days.push(`<button type="button" class="${cls.join(' ')}" data-date="${iso}" aria-label="${label}"${iso === start || iso === end ? ' aria-pressed="true"' : ''}>${d.getDate()}</button>`);
        }
        const fieldBtn = (key, title, value) => `
            <button type="button" class="axis-dp-field${field === key ? ' is-active' : ''}" data-field="${key}" aria-pressed="${field === key}">
                <span class="axis-dp-field__label">${title}</span>
                <span class="axis-dp-field__value">${value ? shortDate(value) : 'Not set'}</span>
            </button>`;
        const base = start || today;
        el.innerHTML = `
            ${single ? '' : `<div class="flex items-center gap-2">
                ${fieldBtn('start', 'Start', start)}
                <span class="text-slate-500 text-xs" aria-hidden="true">→</span>
                ${fieldBtn('end', 'Deadline', end)}
            </div>`}
            <div class="flex items-center justify-between ${single ? '' : 'mt-3 '}mb-2">
                <button type="button" class="axis-dp-nav" data-nav="-1" aria-label="Previous month"><i class="fa-solid fa-chevron-left text-[11px]" aria-hidden="true"></i></button>
                <span class="text-sm font-semibold text-white" aria-live="polite">${MONTHS[month]} ${year}</span>
                <button type="button" class="axis-dp-nav" data-nav="1" aria-label="Next month"><i class="fa-solid fa-chevron-right text-[11px]" aria-hidden="true"></i></button>
            </div>
            <div class="axis-dp-grid" role="grid">
                ${WEEKDAYS.map(w => `<span class="axis-dp-weekday">${w}</span>`).join('')}
                ${days.join('')}
            </div>
            ${single ? '' : `<div class="mt-3">
                <div class="text-[11px] font-medium text-slate-500 mb-1.5">Deadline in</div>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" class="axis-dp-preset" data-preset="${addDays(base, 7)}">1 week</button>
                    <button type="button" class="axis-dp-preset" data-preset="${addDays(base, 14)}">2 weeks</button>
                    <button type="button" class="axis-dp-preset" data-preset="${addMonths(base, 1)}">1 month</button>
                    <button type="button" class="axis-dp-preset" data-preset="${endOfMonth(base)}">End of month</button>
                </div>
            </div>`}
            <div class="flex items-center justify-between gap-2 mt-3 pt-3 border-t border-white/[0.08]">
                <button type="button" class="text-xs font-semibold text-slate-400 hover:text-white" data-action="today">Today</button>
                ${single ? '' : `<div class="flex items-center gap-2">
                    <button type="button" class="btn-glass h-9 px-3.5 text-xs font-semibold" data-action="cancel">Cancel</button>
                    <button type="button" class="btn-primary-glass h-9 px-4 text-xs font-semibold" data-action="apply">Done</button>
                </div>`}
            </div>`;
    }

    function pick(iso) {
        if (state.field === 'start') {
            state.start = iso;
            if (state.end && state.end < iso) state.end = null;
            state.field = 'end';
        } else if (state.start && iso < state.start) {
            state.start = iso; // a due date can't be before the start: treat it as the new start
        } else {
            state.end = iso;
        }
    }

    function onClick(e) {
        const target = e.target.closest('button');
        if (!target || !state) return;
        if (target.dataset.date && state.single) {
            const { onApply } = state;
            close();
            onApply({ start: target.dataset.date });
        } else if (target.dataset.date) {
            pick(target.dataset.date);
            render();
            el.querySelector(`[data-date="${target.dataset.date}"]`)?.focus();
        } else if (target.dataset.field) {
            state.field = target.dataset.field;
            render();
        } else if (target.dataset.nav) {
            state.view = new Date(state.view.getFullYear(), state.view.getMonth() + Number(target.dataset.nav), 1);
            render();
        } else if (target.dataset.preset) {
            if (!state.start) state.start = todayIso();
            state.end = target.dataset.preset;
            const d = fromIso(state.end);
            state.view = new Date(d.getFullYear(), d.getMonth(), 1);
            render();
        } else if (target.dataset.action === 'today' && state.single) {
            const { onApply } = state;
            close();
            onApply({ start: todayIso() });
        } else if (target.dataset.action === 'today') {
            const d = new Date();
            state.view = new Date(d.getFullYear(), d.getMonth(), 1);
            pick(todayIso());
            render();
        } else if (target.dataset.action === 'cancel') {
            close();
        } else if (target.dataset.action === 'apply') {
            const { start, end, onApply } = state;
            close();
            onApply({ start, end });
        }
    }

    // The Daily Plan date field: open this calendar instead of the browser's own grey one. Typing a date still works.
    document.addEventListener('click', event => {
        const input = event.target instanceof Element ? event.target.closest('.axis-date-pick input[type="date"]') : null;
        if (!input) return;
        event.preventDefault();
        open(input.closest('.axis-date-pick'), {
            single: true,
            value: input.value || todayIso(),
            onApply: ({ start }) => {
                input.value = start;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            },
        });
    });

    return { open, close };
})();

/** Small grey caption above an inline-editable field in the task table. */
const taskCaption = text => `<span class="block text-[11px] font-medium text-slate-500 mb-0.5">${text}</span>`;

/** Deadline header: first click sorts soonest first, the next flips it. */
window.sortTasksByDeadline = function() {
    const sel = document.getElementById('td-flt-sort');
    if (!sel) return;
    sel.value = sel.value === 'deadline-asc' ? 'deadline-desc' : 'deadline-asc';
    renderTasksTableRows(true);
};

/** Work has begun once the timer runs or has logged time (mirrors ProjectTask::hasStartedWork). */
function taskHasStartedWork(t) {
    return Boolean(t.running) || taskLiveSeconds(t) > 0;
}

/** A finished task cannot be started; a stale running timer may still be paused. */
function taskTimerStartDisabled(t) {
    return !t.running && (t.status === 'Finished' || (parseFloat(t.progress) || 0) >= 100);
}

/** Action buttons for a task, shared by the table and card views so both offer the same actions. */
function taskActionsHtml(t) {
    if (!canWorkOnTask(t)) return '';

    const name = escapeHtml(t.name);
    // Members only work on their own tasks: edit, issue notes and delete. Duplicate and reset stay with planners.
    if (!canEditTaskList) {
        return `
        <div class="axis-row-actions" role="group" aria-label="Actions for ${name}">
            <button type="button" onclick="openTaskEdit(${t.id})" class="axis-row-btn" title="Edit task" aria-label="Edit ${name}">
                <i class="fa-solid fa-pen-to-square text-xs" aria-hidden="true"></i>
            </button>
            <button type="button" onclick="openDevIssueDrawer(${t.id})" class="axis-row-btn" title="Issue notes" aria-label="Issue notes for ${name}">
                <i class="fa-regular fa-note-sticky text-xs" aria-hidden="true"></i>
            </button>
            <button type="button" onclick="deleteTaskRow(${t.id})" class="axis-row-btn axis-row-btn--danger" title="Delete task" aria-label="Delete ${name}">
                <i class="fa-regular fa-trash-can text-xs" aria-hidden="true"></i>
            </button>
        </div>`;
    }
    return `
        <div class="axis-row-actions" role="group" aria-label="Actions for ${name}">
            <button type="button" onclick="openTaskEdit(${t.id})" class="axis-row-btn" title="Edit task" aria-label="Edit ${name}">
                <i class="fa-solid fa-pen-to-square text-xs" aria-hidden="true"></i>
            </button>
            <button type="button" onclick="duplicateTask(${t.id})" class="axis-row-btn" title="Duplicate task" aria-label="Duplicate ${name}">
                <i class="fa-regular fa-copy text-xs" aria-hidden="true"></i>
            </button>
            <button type="button" onclick="openDevIssueDrawer(${t.id})" class="axis-row-btn" title="Issue notes" aria-label="Issue notes for ${name}">
                <i class="fa-regular fa-note-sticky text-xs" aria-hidden="true"></i>
            </button>
            <button type="button" onclick="resetTaskStopwatch(${t.id})" class="axis-row-btn" title="Reset logged time" aria-label="Reset the logged time of ${name}">
                <i class="fa-solid fa-rotate-left text-xs" aria-hidden="true"></i>
            </button>
            <button type="button" onclick="deleteTaskRow(${t.id})" class="axis-row-btn axis-row-btn--danger" title="Delete task" aria-label="Delete ${name}">
                <i class="fa-regular fa-trash-can text-xs" aria-hidden="true"></i>
            </button>
        </div>`;
}

function readOnlyTaskStatusHtml(status, label) {
    const cls = TASK_STATUS_STYLES[status] || TASK_STATUS_STYLES['Processing'];
    return `<span class="px-2.5 py-1 rounded-full border text-xs font-semibold ${cls}" aria-label="Status of ${escapeHtml(label)}">${escapeHtml(status)}</span>`;
}

function readOnlyTaskProgressHtml(prog, barColor) {
    const value = formatProgressValue(prog);
    return `
        <div class="flex items-center gap-2 w-[150px]" title="${value}% complete">
            <div class="axis-progress-track pointer-events-none">
                <div class="axis-progress-track__rail">
                    <div class="h-full ${barColor} rounded-full" style="width: ${prog}%"></div>
                </div>
                <span class="axis-progress-track__thumb" style="--p: ${prog}" aria-hidden="true"></span>
            </div>
            <span class="text-xs font-mono font-semibold text-slate-200">${value}%</span>
        </div>`;
}

function readOnlyTaskAssigneeHtml(t) {
    return `
        <div class="flex items-center gap-3 w-[220px]">
            ${personAvatarHtml(t.handler, t.employeeId)}
            <div class="min-w-0 flex-1 text-sm font-medium text-slate-100 truncate">${escapeHtml(t.handler || 'Unassigned')}</div>
        </div>`;
}

function readOnlyTaskAssignedByHtml(t) {
    return `<div class="w-[180px] truncate text-sm ${t.assignedBy ? 'text-slate-200' : 'text-slate-400 italic'}">${escapeHtml(t.assignedBy || 'Not recorded')}</div>`;
}

function readOnlyTaskPriorityHtml(t, priority) {
    return `<span class="inline-flex items-center gap-1.5 text-sm font-medium ${priority}"><span class="w-1.5 h-1.5 rounded-full bg-current" aria-hidden="true"></span>${escapeHtml(t.priority)}</span>`;
}

function readOnlyTaskNameHtml(name) {
    return `<div class="w-full px-1.5 py-0.5 -ml-1.5 text-sm font-semibold text-white truncate" title="${escapeHtml(name)}" aria-label="Task name">${escapeHtml(name)}</div>`;
}

function renderTaskRow(t) {
    const hms = formatHMS(taskLiveSeconds(t));
    const prog = Math.min(100, Math.max(0, parseFloat(t.progress) || 0));
    const barColor = prog >= 100 ? 'bg-emerald-400' : 'bg-cyan-400';
    const priority = TASK_PRIORITY_STYLES[t.priority] || TASK_PRIORITY_STYLES.High;
    const summary = taskSummary(t);
    const name = escapeHtml(t.name);
    const due = deadlineInfo({ status: t.status, deadline: t.endDate });
    const estSeconds = (parseFloat(t.estHours) || 0) * 3600;
    const timeUsed = estSeconds ? Math.min(100, (taskLiveSeconds(t) / estSeconds) * 100) : 0;
    const timerDisabled = taskTimerStartDisabled(t);
    const chevron = '<i class="fa-solid fa-chevron-down text-[9px] text-slate-500 opacity-0 group-hover:opacity-100 transition-opacity absolute right-1.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true"></i>';

    const handlerOptions = (t.employeeId ? '' : '<option value="" selected>Unassigned</option>') + employees([t.employeeId]).map(m =>
        `<option value="${m.id}" ${t.employeeId === m.id ? 'selected' : ''}>${escapeHtml(m.name)}</option>`
    ).join('');
    const assignerOptions = `<option value="" ${t.assignedById ? '' : 'selected'}>Not recorded</option>` + leaders([t.assignedById]).map(m =>
        `<option value="${m.id}" ${t.assignedById === m.id ? 'selected' : ''}>${escapeHtml(m.name)}</option>`
    ).join('');

    const issues = t.issues || [];
    const openIssues = issues.filter(i => i.status !== 'Resolved').length;
    const notesHtml = issues.length === 0
        ? '<span class="text-xs text-slate-500">None</span>'
        : openIssues > 0
            ? `<button type="button" onclick="openDevIssueDrawer(${t.id})" title="${escapeHtml((issues.find(i => i.status !== 'Resolved') || {}).encountered || '')}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-300 hover:text-amber-200 whitespace-nowrap"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>${openIssues} open</button>`
            : `<button type="button" onclick="openDevIssueDrawer(${t.id})" class="inline-flex items-center gap-1.5 text-xs font-semibold text-sky-300 hover:text-sky-200 whitespace-nowrap"><i class="fa-solid fa-check text-[10px]" aria-hidden="true"></i>${issues.length} fixed</button>`;

    return `
        <tr data-task-row="${t.id}" ${canEditTaskList ? `data-select-id="${t.id}"` : ''} class="${t.running ? 'timer-running-row' : ''} transition-colors group">
            <td class="py-3 pl-5 pr-3 axis-sticky-left">
                <div class="w-[290px]">
                    ${canEditTaskList ? `
                    <input type="text" value="${name}" title="${name}" aria-label="Task name"
                        oninput="updateTaskField(${t.id}, 'name', this.value)"
                        class="${GHOST_FIELD} w-full px-1.5 py-0.5 -ml-1.5 text-sm font-semibold text-white truncate">` : readOnlyTaskNameHtml(t.name)}
                    <button type="button" id="task-desc-preview-${t.id}" onclick="editTaskDescription(${t.id})"
                        class="w-full flex items-center gap-1.5 text-left text-xs text-slate-400 hover:text-slate-200 mt-0.5 min-w-0" title="${escapeHtml(summary || 'Add details')}">
                        <span class="font-mono text-slate-500 shrink-0">TASK-${t.id}</span>
                        <span class="text-slate-600 shrink-0">·</span>
                        <span class="truncate">${summary ? escapeHtml(summary) : '<span class="italic text-slate-500">Add details…</span>'}</span>
                    </button>
                    <textarea id="task-desc-editor-${t.id}" rows="3" aria-label="Task details"
                        oninput="updateTaskField(${t.id}, 'description', this.value)"
                        onblur="renderTasksTableRows()"
                        placeholder="* Main item&#10;- Sub-item"
                        class="hidden w-full mt-1 px-2 py-1.5 text-xs text-slate-200 leading-snug bg-white/[0.06] border border-sky-400/40 rounded-md outline-none resize-y">${escapeHtml(t.description)}</textarea>
                </div>
            </td>
            <td class="py-3 px-3">
                ${canWorkOnTask(t)
                    ? statusSelectHtml(`updateTaskStatus(${t.id}, this.value)`, t.status, name, `task-status-${t.id}`)
                    : readOnlyTaskStatusHtml(t.status, name)}
            </td>
            <td class="py-3 px-3">
                ${canWorkOnTask(t) ? `
                <div class="flex items-center gap-2 w-[150px]">
                    <div class="axis-progress-track" id="task-track-${t.id}" role="slider" tabindex="0"
                        aria-label="Progress of ${name}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${formatProgressValue(prog)}" aria-valuetext="${formatProgressValue(prog)}%"
                        title="${prog <= 0 && t.status === 'Processing' ? 'Started (time is logged) but nothing marked done yet. ' : ''}Drag or click to set progress"
                        onpointerdown="startTaskProgressDrag(event, ${t.id}, this)"
                        onkeydown="handleTaskProgressSliderKey(event, ${t.id})">
                        <div class="axis-progress-track__rail">
                            <div id="task-bar-${t.id}" class="h-full ${barColor} rounded-full transition-all duration-300" style="width: ${prog}%"></div>
                        </div>
                        <span id="task-thumb-${t.id}" class="axis-progress-track__thumb" style="--p: ${prog}" aria-hidden="true"></span>
                    </div>
                    <span class="flex items-center shrink-0">
                        <input type="number" min="0" max="100" step="0.01" inputmode="decimal" value="${formatProgressValue(prog)}" data-committed="${formatProgressValue(prog)}"
                            id="task-pct-input-${t.id}" aria-label="Progress percent. Press Enter to save, Escape to cancel, arrow keys to change by 5."
                            title="Type a number with up to two decimals, then press Enter (Esc cancels, ↑/↓ change by 5)"
                            oninput="previewTaskProgress(${t.id}, this.value)"
                            onchange="commitTaskProgressInput(${t.id}, this)"
                            onkeydown="handleTaskProgressKey(event, ${t.id}, this)"
                            class="${GHOST_FIELD} [field-sizing:content] min-w-[1.5rem] px-0.5 py-0 text-right text-xs font-mono font-semibold text-slate-200 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                        <span class="text-xs text-slate-400">%</span>
                    </span>
                </div>` : readOnlyTaskProgressHtml(prog, barColor)}
            </td>
            <td class="py-3 px-3">
                ${canEditTaskList ? `
                <div class="flex items-center gap-3 w-[220px]">
                    ${personAvatarHtml(t.handler, t.employeeId)}
                    <select onchange="updateTaskAssignment(${t.id}, 'emp_id', this.value)" title="Assignee: ${escapeHtml(t.handler || 'Unassigned')}. Click to change." aria-label="Assignee"
                        class="axis-assignee-select axis-person-field min-w-0 flex-1 ${t.employeeId ? '' : 'is-empty'}">${handlerOptions}</select>
                </div>` : readOnlyTaskAssigneeHtml(t)}
            </td>
            <td class="py-3 px-3">
                ${canEditTaskList ? `
                <div class="w-[180px]">
                    <select onchange="updateTaskAssignment(${t.id}, 'assigned_by_id', this.value)" title="Assigned by: ${escapeHtml(t.assignedBy || 'not recorded')}. Click to change." aria-label="Assigned by"
                        class="axis-assignee-select axis-person-field ${t.assignedById ? '' : 'is-empty'}">${assignerOptions}</select>
                </div>` : readOnlyTaskAssignedByHtml(t)}
            </td>
            <td class="py-3 px-3">
                ${canEditTaskList ? `
                <div class="relative inline-flex items-center">
                    <span class="w-1.5 h-1.5 rounded-full bg-current absolute left-2 pointer-events-none" aria-hidden="true"></span>
                    <select onchange="updateTaskField(${t.id}, 'priority', this.value); renderTasksTableRows();" aria-label="Priority"
                        class="${GHOST_FIELD} axis-priority-select appearance-none pl-5 pr-5 py-1 text-sm font-medium ${priority} cursor-pointer">
                        <option value="High" ${t.priority === 'High' ? 'selected' : ''}>High</option>
                        <option value="Medium" ${t.priority === 'Medium' ? 'selected' : ''}>Medium</option>
                        <option value="Low" ${t.priority === 'Low' ? 'selected' : ''}>Low</option>
                    </select>
                    ${chevron}
                </div>` : readOnlyTaskPriorityHtml(t, priority)}
            </td>
            <td class="py-3 px-3">
                <div class="flex items-center gap-2.5 w-[200px]">
                    ${canWorkOnTask(t) ? `
                    <button type="button" onclick="toggleTaskStopwatch(${t.id})" aria-label="${t.running ? 'Pause timer' : 'Start timer'}" title="${timerDisabled ? 'Finished tasks cannot be timed' : (t.running ? 'Pause timer' : 'Start timer')}" ${timerDisabled ? 'disabled aria-disabled="true"' : ''}
                        class="w-8 h-8 rounded-full shrink-0 inline-flex items-center justify-center transition-colors ${timerDisabled ? 'bg-white/5 text-slate-500 cursor-not-allowed opacity-50' : (t.running ? 'bg-amber-500/20 text-amber-300 hover:bg-amber-500/30' : 'bg-sky-500/15 text-sky-300 hover:bg-sky-500/25')}">
                        <i class="fa-solid ${t.running ? 'fa-pause' : 'fa-play'} text-[10px]" aria-hidden="true"></i>
                    </button>` : ''}
                    <div class="min-w-0 flex-1">
                        <div id="task-main-act-${t.id}" class="font-mono text-sm font-semibold ${t.running ? 'text-emerald-300' : 'text-slate-100'}">${hms}</div>
                        <div class="flex items-center text-xs text-slate-400">
                            <span>of</span>
                            <input type="number" min="0" step="0.5" value="${t.estHours}" aria-label="Estimated work hours"
                                title="Estimated work hours: actual working time, compared with the timer"
                                oninput="updateTaskEst(${t.id}, this.value)"
                                class="${GHOST_FIELD} [field-sizing:content] min-w-[1.25rem] mx-0.5 px-0.5 py-0 text-xs font-mono text-slate-300 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                            <span>h estimate</span>
                        </div>
                        <div class="mt-1 h-1 rounded-full bg-white/[0.08] overflow-hidden" title="${Math.round(timeUsed)}% of the estimated work hours used">
                            <div class="h-full rounded-full ${timeUsed >= 100 ? 'bg-rose-400/80' : 'bg-sky-400/70'}" style="width:${timeUsed}%"></div>
                        </div>
                    </div>
                </div>
            </td>
            <td class="py-3 px-3">
                <button type="button" class="axis-deadline-cell" ${canEditTaskList ? '' : 'disabled'} onclick="openTaskSchedulePicker(${t.id}, this)" aria-haspopup="dialog"
                    title="When the work should be finished.${t.startDate ? ` Starts ${escapeHtml(shortDate(t.startDate))}.` : ''} Click to change the dates."
                    aria-label="Deadline ${t.endDate ? escapeHtml(shortDate(t.endDate)) : 'not set'}${t.endDate ? `, ${escapeHtml(due.text)}` : ''}. Click to change the dates.">
                    <span class="block text-sm ${t.endDate ? 'text-slate-100' : 'text-slate-500'} whitespace-nowrap">${t.endDate ? escapeHtml(shortDate(t.endDate)) : 'Set deadline'}</span>
                    ${t.endDate ? `<span class="block text-xs ${due.cls} whitespace-nowrap">${escapeHtml(due.text)}</span>` : ''}
                </button>
            </td>
            <td class="py-3 pl-3 ${canCreateTask ? 'pr-8' : 'pr-5'}">${notesHtml}</td>
            ${canCreateTask ? `
            <td class="py-3 pl-3 pr-5 axis-sticky-right">
                <div class="flex items-center justify-end">
                    ${taskActionsHtml(t)}
                </div>
            </td>` : ''}
        </tr>
    `;
}

const TASK_API_FIELDS = { name: 'name', description: 'description', priority: 'priority', startDate: 'start_date', endDate: 'deadline' };

/**
 * Change who a task is assigned to (`emp_id`) or which leader assigned it (`assigned_by_id`).
 * The server validates that the assigner is a leader; names come back with the response.
 */
window.updateTaskAssignment = function(taskId, apiField, value) {
    if (!canEditTaskList) return;
    const { t } = findTaskWithModule(taskId);
    if (!t) return;
    const snapshot = { employeeId: t.employeeId, handler: t.handler, assignedById: t.assignedById, assignedBy: t.assignedBy };
    const id = value ? Number(value) : null;
    if (apiField === 'emp_id') { t.employeeId = id; t.handler = employeeName(id); }
    else { t.assignedById = id; t.assignedBy = id ? employeeName(id) : null; }
    renderTasksTableRows();
    renderDashboard();
    renderDailyPlanTable();
    persistTask(t, { [apiField]: id }, () => { Object.assign(t, snapshot); renderTasksTableRows(); renderDashboard(); renderDailyPlanTable(); })
        .then(serverTask => {
            if (!serverTask) return;
            Object.assign(t, {
                employeeId: serverTask.employeeId, handler: serverTask.handler,
                assignedById: serverTask.assignedById, assignedBy: serverTask.assignedBy,
            });
            renderTasksTableRows();
            renderDashboard();
            renderDailyPlanTable();
        });
};

/**
 * PATCH a subset of task attributes and merge the authoritative copy back.
 *
 * @returns {Promise<object|null>} the server task, or null on failure
 */
function persistTask(t, payload, rollback) {
    return AxisAPI.idOf(t)
        .then(id => AxisAPI.request(AxisAPI.url('tasks.update', id), 'PATCH', payload))
        .then(res => {
            showToast(taskChangeMessage(res.data, payload));
            renderDailyPlanTable();
            syncMainTaskStatusFromTask(res.data);
            return res.data;
        })
        .catch(err => { AxisAPI.fail(err, rollback); return null; });
}

/** The server keeps a main task's status in step with its tasks: take the new status so the board shows it at once. */
function syncMainTaskStatusFromTask(serverTask) {
    const mainTask = serverTask?.mainTaskId ? mainTasks.find(m => m.id === serverTask.mainTaskId) : null;
    if (mainTask) {
        mainTask.updatedAt = new Date().toISOString();
        renderMainTasksBoard();
    }
    if (!mainTask || !serverTask.mainTaskStatus || mainTask.status === serverTask.mainTaskStatus) return;
    mainTask.status = serverTask.mainTaskStatus;
    renderMainTasksBoard();
    showToast(`${mainTask.name} is now ${mainTask.status}`);
}

/** Same rule the server applies: Finished when every task is Finished, Not yet started when none has started, otherwise Processing. */
function syncMainTaskStatusLocally(mainTaskId) {
    const mainTask = mainTaskId ? mainTasks.find(m => m.id === mainTaskId) : null;
    if (!mainTask) return;
    mainTask.updatedAt = new Date().toISOString();
    renderMainTasksBoard();
    const tasks = projects.flatMap(p => (p.tasks || []).filter(t => t.mainTaskId === mainTask.id));
    if (!tasks.length) return;
    const status = tasks.every(t => t.status === 'Finished') ? 'Finished'
        : tasks.every(t => t.status === 'Not yet started') ? 'Not yet started'
        : 'Processing';
    if (mainTask.status === status) return;
    mainTask.status = status;
    renderMainTasksBoard();
}

/** "Status set to Finished · Fix TL 04 filter": what an inline edit changed, from the saved task. */
function taskChangeMessage(task, payload) {
    const fields = Object.keys(payload);
    const change = fields.includes('start_date') || fields.includes('deadline') ? 'Dates updated'
        : fields.includes('emp_id') ? `Assigned to ${task.handler || 'nobody'}`
        : fields.includes('assigned_by_id') ? `Assigned by ${task.assignedBy || 'not recorded'}`
        : fields.includes('status') ? `Status set to ${task.status}`
        : fields.includes('progress') ? `Progress set to ${formatProgressValue(task.progress)}%`
        : fields.includes('priority') ? `Priority set to ${task.priority}`
        : fields.includes('est_hours') ? `Estimate set to ${task.estHours}h`
        : fields.includes('name') ? 'Task renamed'
        : fields.includes('description') ? 'Details saved'
        : 'Task saved';
    return `${change} · ${task.name}`;
}

window.updateTaskField = function(taskId, field, value) {
    if ((field === 'name' || field === 'priority') && !canEditTaskList) return;
    const { t } = findTaskWithModule(taskId);
    if (!t) return;
    t[field] = value;
    if (field === 'priority') renderDailyPlanTable();

    const apiField = TASK_API_FIELDS[field];
    if (!apiField) return;
    const isText = field === 'name' || field === 'description';
    AxisAPI.debounce(`task:${taskId}:${field}`, () => {
        persistTask(t, { [apiField]: t[field] === '' && !isText ? null : t[field] });
    }, isText ? 600 : 0);
};

window.updateTaskStatus = function(taskId, newStatus) {
    if (!canWorkOnTask(taskId)) return;
    const { t } = findTaskWithModule(taskId);
    if (!t) return;
    const snapshot = {
        status: t.status,
        progress: t.progress,
        running: t.running,
        actSeconds: t.actSeconds,
        timerClientStart: t._timerClientStart || null,
    };
    const timerSeq = (t._timerSeq = (t._timerSeq || 0) + 1);
    t.status = newStatus;
    // Same rules as the server (ProjectTask::applyStatus): Finished = 100%, Not yet started = 0%, Processing < 100%
    if (newStatus === 'Finished') {
        t.progress = 100;
        setTaskTimerState(t, taskLiveSeconds(t), false);
    } else {
        if (newStatus === 'Not yet started') {
            t.progress = 0;
            setTaskTimerState(t, taskLiveSeconds(t), false);
        } else if (t.progress >= 100) {
            t.progress = 99;
        }
    }
    renderTasksTableRows();
    renderDailyPlanTable();
    refreshDetailSummaryCards();

    persistTask(t, { status: newStatus }, () => {
        if (timerSeq !== t._timerSeq) return;
        Object.assign(t, snapshot);
        t._timerClientStart = snapshot.timerClientStart;
        renderTasksTableRows();
        renderDailyPlanTable();
        refreshDetailSummaryCards();
    }).then(serverTask => {
        if (!serverTask || timerSeq !== t._timerSeq) return;
        mergeServerTask(t, serverTask);
        renderTasksTableRows();
        renderDailyPlanTable();
        refreshDetailSummaryCards();
    });
};

/** Update a task row's Status dropdown in place (the progress input keeps focus while you type). */
function syncTaskStatusField(t) {
    const select = document.getElementById(`task-status-${t.id}`);
    if (select) {
        select.value = t.status;
        select.className = statusSelectClass(t.status);
    }
}

/** A typed progress value from 0 to 100 with up to two decimals, or null when unusable. */
function parseProgressInput(raw) {
    return normalizeProgress(String(raw ?? '').trim());
}

function paintTaskProgressBar(taskId, pct) {
    const bar = document.getElementById('task-bar-' + taskId);
    if (bar) {
        bar.style.width = pct + '%';
        bar.className = 'h-full rounded-full transition-all duration-300 ' + (pct >= 100 ? 'bg-emerald-400' : 'bg-cyan-400');
    }
    const thumb = document.getElementById('task-thumb-' + taskId);
    if (thumb) thumb.style.setProperty('--p', pct);
    const track = document.getElementById('task-track-' + taskId);
    if (track) {
        track.setAttribute('aria-valuenow', String(pct));
        track.setAttribute('aria-valuetext', pct + '%');
    }
}

/** Set the progress number then apply it once (same path as typing + Enter). */
function setTaskProgressFromSlider(taskId, pct) {
    if (!canWorkOnTask(taskId)) return;
    const input = document.getElementById('task-pct-input-' + taskId);
    if (!input) return;
    input.value = Math.min(100, Math.max(0, pct));
    commitTaskProgressInput(taskId, input);
}

/**
 * Drag (or click) the progress bar. While dragging only the bar and number follow the pointer;
 * releasing applies the value once. Values snap to 5% steps, like the arrow keys.
 */
window.startTaskProgressDrag = function(e, taskId, track) {
    if (!canWorkOnTask(taskId) || e.button !== 0) return;
    e.preventDefault();
    track.focus({ preventScroll: true });
    const input = document.getElementById('task-pct-input-' + taskId);
    if (!input) return;
    const startValue = input.value;
    const pctAt = clientX => {
        const rect = track.getBoundingClientRect();
        const ratio = rect.width ? (clientX - rect.left) / rect.width : 0;
        return Math.round(Math.min(100, Math.max(0, ratio * 100)) / 5) * 5;
    };
    const follow = ev => {
        const pct = pctAt(ev.clientX);
        input.value = pct;
        paintTaskProgressBar(taskId, pct);
    };
    const finish = ev => {
        track.removeEventListener('pointermove', follow);
        track.removeEventListener('pointerup', finish);
        track.removeEventListener('pointercancel', finish);
        track.classList.remove('is-dragging');
        if (ev.type === 'pointercancel') {
            input.value = startValue;
            paintTaskProgressBar(taskId, Number(input.dataset.committed) || 0);
            return;
        }
        commitTaskProgressInput(taskId, input);
    };
    try { track.setPointerCapture(e.pointerId); } catch (err) { /* keep listening on the track */ }
    track.classList.add('is-dragging');
    follow(e);
    track.addEventListener('pointermove', follow);
    track.addEventListener('pointerup', finish);
    track.addEventListener('pointercancel', finish);
};

/** Keyboard on the focused bar: ←/→ or ↑/↓ change by 5%, Home = 0%, End = 100%. */
window.handleTaskProgressSliderKey = function(e, taskId) {
    if (!canWorkOnTask(taskId)) return;
    const input = document.getElementById('task-pct-input-' + taskId);
    if (!input) return;
    const current = Number(input.dataset.committed) || 0;
    const next = {
        ArrowRight: current + 5, ArrowUp: current + 5,
        ArrowLeft: current - 5, ArrowDown: current - 5,
        Home: 0, End: 100,
    }[e.key];
    if (next === undefined) return;
    e.preventDefault();
    setTaskProgressFromSlider(taskId, next);
};

/** While typing: only the bar previews the value — status and saving wait for the commit. */
window.previewTaskProgress = function(taskId, raw) {
    if (!canWorkOnTask(taskId)) return;
    const pct = parseProgressInput(raw);
    if (pct !== null) paintTaskProgressBar(taskId, pct);
};

/** Enter / Tab / click away: apply the value once (invalid or blank input reverts). */
window.commitTaskProgressInput = function(taskId, input) {
    if (!canWorkOnTask(taskId)) return;
    const committed = Number(input.dataset.committed) || 0;
    const pct = parseProgressInput(input.value);
    if (pct === null) {
        input.value = committed;
        paintTaskProgressBar(taskId, committed);
        showToast('Progress must be a number from 0 to 100');
        return;
    }
    input.value = formatProgressValue(pct);
    // Same number and a status that already matches it: nothing to do. (A status that doesn't match,
    // e.g. 0% still "Processing" from before, is corrected by re-applying the rules.)
    const t = (projects.find(x => x.id === activeProjectId)?.tasks || []).find(x => x.id === taskId);
    const expectedStatus = pct === 100 ? 'Finished' : (pct === 0 && !t?.running ? 'Not yet started' : 'Processing');
    if (pct === committed && t?.status === expectedStatus) {
        paintTaskProgressBar(taskId, pct);
        return;
    }
    input.dataset.committed = formatProgressValue(pct);
    updateTaskProgress(taskId, pct);
};

window.handleTaskProgressKey = function(e, taskId, input) {
    if (!canWorkOnTask(taskId)) return;
    if (e.key === 'Enter') {
        e.preventDefault();
        input.blur(); // fires "change" → commit
    } else if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        const committed = Number(input.dataset.committed) || 0;
        input.value = committed;
        paintTaskProgressBar(taskId, committed);
        input.blur();
    } else if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
        e.preventDefault();
        const base = parseProgressInput(input.value) ?? (Number(input.dataset.committed) || 0);
        input.value = formatProgressValue(base + (e.key === 'ArrowUp' ? 5 : -5));
        commitTaskProgressInput(taskId, input);
    }
};

window.updateTaskProgress = function(taskId, val) {
    if (!canWorkOnTask(taskId)) return;
    const { t } = findTaskWithModule(taskId);
    if (!t) return;
    const prev = t.progress;
    const pct = normalizeProgress(val) ?? 0;
    t.progress = pct;
    // Same rules as the server (ProjectTask::applyProgress):
    // 100% = Finished; 0% = Not yet started (unless its timer is running); anything between = Processing
    if (pct === 100) {
        t.status = 'Finished';
        setTaskTimerState(t, taskLiveSeconds(t), false);
    } else {
        t.status = pct === 0 && !taskHasStartedWork(t) ? 'Not yet started' : 'Processing';
    }
    syncTaskStatusField(t);

    paintTaskProgressBar(taskId, pct);
    const input = document.getElementById('task-pct-input-' + taskId);
    if (input && document.activeElement !== input) {
        input.value = formatProgressValue(pct);
        input.dataset.committed = formatProgressValue(pct);
    }
    refreshDetailSummaryCards();
    syncDailyPlanTaskRows();

    // Persist once edits settle (quick arrow-key steps combine into one save); a reply to an
    // older save is ignored so it can never overwrite a newer value
    const saveSeq = (t._progressSaveSeq = (t._progressSaveSeq || 0) + 1);
    AxisAPI.debounce(`task:${taskId}:progress`, () => {
        const timerSeq = (t._timerSeq = (t._timerSeq || 0) + 1);
        persistTask(t, { progress: t.progress }).then(serverTask => {
            if (!serverTask || saveSeq !== t._progressSaveSeq || timerSeq !== t._timerSeq) return;
            const statusChanged = serverTask.status !== t.status || serverTask.running !== t.running;
            mergeServerTask(t, serverTask);
            if (statusChanged) {
                renderTasksTableRows();
            }
            renderDailyPlanTable();
            refreshDetailSummaryCards();
        });
    }, 400);
};

window.updateTaskEst = function(taskId, val) {
    const { t } = findTaskWithModule(taskId);
    if (t) {
        t.estHours = Math.max(0, parseFloat(val) || 0);
        refreshDetailSummaryCards();
        AxisAPI.debounce(`task:${taskId}:est`, () => {
            persistTask(t, { est_hours: t.estHours });
        }, 500);
    }
};

window.toggleTaskStopwatch = function(taskId) {
    if (!canWorkOnTask(taskId)) return;
    const p = projects.find(x => x.id === activeProjectId);
    if (!p) return;
    const t = p.tasks.find(x => x.id === taskId);
    if (!t) return;
    if (taskTimerStartDisabled(t)) return;
    const snapshot = {
        running: t.running,
        status: t.status,
        actSeconds: t.actSeconds,
        timerClientStart: t._timerClientStart || null,
    };
    const timerSeq = (t._timerSeq = (t._timerSeq || 0) + 1);
    if (t.running) {
        setTaskTimerState(t, taskLiveSeconds(t), false);
    } else {
        setTaskTimerState(t, t.actSeconds, true);
    }
    if (t.running && t.status === 'Not yet started') t.status = 'Processing';
    renderTasksTableRows();

    // Server-accurate chronometer: the server banks elapsed seconds from `timer_started_at`
    AxisAPI.idOf(t)
        .then(id => AxisAPI.request(AxisAPI.url('tasks.timer.toggle', id), 'POST'))
        .then(res => {
            if (timerSeq !== t._timerSeq) return;
            mergeServerTask(t, res.data);
            syncMainTaskStatusFromTask(res.data);
            renderTasksTableRows();
            refreshDetailSummaryCards();
            showToast(t.running ? `Timer started · ${t.name}` : `Timer paused at ${formatHMS(taskLiveSeconds(t))} · ${t.name}`);
        })
        .catch(err => {
            if (timerSeq !== t._timerSeq) return;
            AxisAPI.fail(err, () => {
                Object.assign(t, snapshot);
                t._timerClientStart = snapshot.timerClientStart;
                renderTasksTableRows();
            });
        });
};

window.resetTaskStopwatch = function(taskId) {
    if (!canWorkOnTask(taskId)) return;
    const p = projects.find(x => x.id === activeProjectId);
    if (!p) return;
    const t = p.tasks.find(x => x.id === taskId);
    if (!t) return;
    const snapshot = {
        running: t.running,
        status: t.status,
        actSeconds: t.actSeconds,
        timerClientStart: t._timerClientStart || null,
    };
    const timerSeq = (t._timerSeq = (t._timerSeq || 0) + 1);
    setTaskTimerState(t, 0, false);
    // Same rule as the server: no time and nothing done means not started
    if (t.status === 'Processing' && (parseFloat(t.progress) || 0) <= 0) t.status = 'Not yet started';
    renderTasksTableRows();
    refreshDetailSummaryCards();

    AxisAPI.idOf(t)
        .then(id => AxisAPI.request(AxisAPI.url('tasks.timer.reset', id), 'POST'))
        .then(res => {
            if (timerSeq !== t._timerSeq) return;
            mergeServerTask(t, res.data);
            renderTasksTableRows();
            refreshDetailSummaryCards();
            showToast(`Logged time reset · ${t.name}`);
        })
        .catch(err => {
            if (timerSeq !== t._timerSeq) return;
            AxisAPI.fail(err, () => {
                Object.assign(t, snapshot);
                t._timerClientStart = snapshot.timerClientStart;
                renderTasksTableRows();
                refreshDetailSummaryCards();
            });
        });
};

window.deleteTaskRow = async function(taskId) {
    if (!canEditTaskList) return;
    const { p } = findTaskWithModule(taskId);
    if (!p) return;
    const idx = p.tasks.findIndex(x => x.id === taskId);
    if (idx === -1) return;
    const removed = p.tasks[idx];
    const notes = (removed.issues || []).length;
    const confirmed = await AxisDrawer.confirm({
        title: 'Delete this task?',
        breadcrumb: `${p.code} · Tasks`,
        message: notes
            ? `"${removed.name}" and its ${notes} note${notes === 1 ? '' : 's'} will be removed, along with ${formatHMS(taskLiveSeconds(removed))} of logged time.`
            : `"${removed.name}" will be removed, along with ${formatHMS(taskLiveSeconds(removed))} of logged time.`,
        confirmLabel: 'Delete task'
    });
    if (!confirmed) return;
    if (!p.tasks.includes(removed)) return;

    p.tasks = p.tasks.filter(x => x.id !== taskId);
    refreshWorkspaceAfterChange();
    showToast('Task deleted');

    AxisAPI.idOf(removed)
        .then(id => AxisAPI.request(AxisAPI.url('tasks.destroy', id), 'DELETE'))
        .then(() => syncMainTaskStatusLocally(removed.mainTaskId))
        .catch(err => AxisAPI.fail(err, () => {
            p.tasks.splice(idx, 0, removed);
            refreshWorkspaceAfterChange();
        }));
};

/** Set by "Review" on the Main Task page so the task page opens already showing the tasks outside every main task. */
let pendingTaskMainFilter = null;

/** The task page's Main task filter: only offered on the whole-product list, with a "No main task" choice. */
function syncTaskMainTaskFilter(product) {
    const select = document.getElementById('td-flt-maintask');
    if (!select) return;
    const options = mainTasks.filter(mt => mt.productIds.includes(product.id));
    const looseCount = (product.tasks || []).filter(t => !t.mainTaskId).length;
    const previous = pendingTaskMainFilter ?? select.value;
    pendingTaskMainFilter = null;
    select.innerHTML = '<option value="all">All main tasks</option>'
        + (looseCount ? `<option value="none">No main task (${looseCount})</option>` : '')
        + options.map(mt => `<option value="${mt.id}">${escapeHtml(mt.name)}</option>`).join('');
    select.value = [...select.options].some(o => o.value === previous) ? previous : 'all';
    select.hidden = Boolean(activeMainTaskId) || (!options.length && !looseCount);
    if (select.hidden) select.value = 'all';
}

/** Fill a "Main task" select with the main tasks of one product. A task can't be added until one exists. */
function fillMainTaskSelect(select, productId, preferredId = null) {
    if (!select) return;
    const options = mainTasks.filter(mt => mt.productIds.includes(productId));
    select.innerHTML = options.length
        ? options.map(mt => `<option value="${mt.id}">${escapeHtml(mt.name)}</option>`).join('')
        : '<option value="" disabled selected>No main task yet. Create one for this product first.</option>';
    if (options.some(mt => mt.id === Number(preferredId))) select.value = String(preferredId);
}

/** New task drawer: the main task choices follow the chosen product; inside a main task's list it starts on that one. */
window.syncNewTaskMainTaskSelect = function(preferredId = null) {
    const select = document.getElementById('new-task-main-task');
    const productId = Number(document.getElementById('new-task-module')?.value) || activeProjectId;
    const scoped = activePageId === 'task-detail' && productId === activeProjectId ? activeMainTaskId : null;
    fillMainTaskSelect(select, productId, preferredId ?? (Number(select?.value) || scoped));
};

/** New task drawer: list every module (new ones included) and preselect the one being viewed. */
function syncNewTaskModuleSelect() {
    const select = document.getElementById('new-task-module');
    if (!select) return;
    select.innerHTML = [...projects].sort((a, b) => a.code.localeCompare(b.code)).map(m =>
        `<option value="${m.id}">${escapeHtml(m.code)} — ${escapeHtml(m.name)}${m.projectName ? ` (${escapeHtml(m.projectName)})` : ''}</option>`
    ).join('');
    if (projects.some(m => m.id === activeProjectId)) select.value = String(activeProjectId);
    syncNewTaskMainTaskSelect();
}

// =====================================================================
// EDIT TASK DRAWER — every field of one task in one place
// =====================================================================
let editingTaskId = null;

window.openTaskEdit = function(taskId) {
    if (!canWorkOnTask(taskId)) return;
    const { p, t } = findTaskWithModule(taskId);
    if (!t) return;
    editingTaskId = t.id;

    document.getElementById('edit-task-name').value = t.name || '';
    document.getElementById('edit-task-desc').value = t.description || '';
    document.getElementById('edit-task-handler').innerHTML =
        (t.employeeId ? '' : '<option value="" selected disabled>Choose someone</option>') +
        employees([t.employeeId]).map(m => `<option value="${m.id}" ${m.id === t.employeeId ? 'selected' : ''}>${escapeHtml(m.name)}</option>`).join('');
    document.getElementById('edit-task-assigned-by').innerHTML =
        `<option value="" ${t.assignedById ? '' : 'selected'}>Not recorded</option>` +
        leaders([t.assignedById]).map(m => `<option value="${m.id}" ${m.id === t.assignedById ? 'selected' : ''}>${escapeHtml(m.name)}</option>`).join('');
    document.getElementById('edit-task-priority').value = t.priority || 'High';
    document.getElementById('edit-task-status').value = t.status;
    document.getElementById('edit-task-progress').value = formatProgressValue(t.progress);
    document.getElementById('edit-task-start').value = t.startDate || '';
    document.getElementById('edit-task-end').value = t.endDate || '';
    syncDateRangeField(document.getElementById('edit-task-schedule'));
    // Members work on their task but cannot re-plan it: assignee, assigner and dates stay with planners.
    const planningLocked = !canEditTaskList;
    ['edit-task-handler', 'edit-task-assigned-by'].forEach(id => { document.getElementById(id).disabled = planningLocked; });
    const scheduleField = document.getElementById('edit-task-schedule');
    scheduleField.classList.toggle('pointer-events-none', planningLocked);
    scheduleField.classList.toggle('opacity-60', planningLocked);
    document.getElementById('edit-task-est').value = t.estHours ?? '';
    const actualInput = document.getElementById('edit-task-actual');
    actualInput.value = formatHMS(taskLiveSeconds(t));
    actualInput.dataset.initial = actualInput.value;

    AxisDrawer.open('drawer-task-edit', { title: `Edit ${t.name}`, breadcrumb: `${p.code} · TASK-${t.id}` });
};

/** Same rules as the table: Finished → 100%, Not yet started → 0%, Processing never shows 100%. */
window.syncTaskEditProgressFromStatus = function(status) {
    const input = document.getElementById('edit-task-progress');
    const value = parseFloat(input.value) || 0;
    if (status === 'Finished') input.value = 100;
    else if (status === 'Not yet started') input.value = 0;
    else if (value >= 100) input.value = 99;
};

window.syncTaskEditStatusFromProgress = function(raw) {
    if (raw === '') return;
    const value = Math.min(100, Math.max(0, parseFloat(raw) || 0));
    const t = findTaskById(editingTaskId);
    document.getElementById('edit-task-status').value =
        value >= 100 ? 'Finished' : (value <= 0 && !(t && taskHasStartedWork(t))) ? 'Not yet started' : 'Processing';
};

window.handleUpdateTask = function(e) {
    if (!canWorkOnTask(editingTaskId)) return;
    e.preventDefault();
    const t = findTaskById(editingTaskId);
    if (!t) return;

    const name = document.getElementById('edit-task-name').value.trim();
    if (!name) {
        AxisDrawer.showErrors('drawer-task-edit', { name: ['Give the task a name.'] });
        return;
    }
    const progressRaw = document.getElementById('edit-task-progress').value;
    const estRaw = document.getElementById('edit-task-est').value;
    // Only a time the person actually changed is sent, so a running timer's live value is not overwritten with a stale one.
    const actualInput = document.getElementById('edit-task-actual');
    let actualSeconds = null;
    if (actualInput.value.trim() !== (actualInput.dataset.initial || '')) {
        actualSeconds = parseTimeInput(actualInput.value);
        if (actualSeconds === null) {
            AxisDrawer.showErrors('drawer-task-edit', { act_seconds: ['Enter the time as HH:MM:SS, for example 01:30:00.'] });
            return;
        }
    }

    AxisDrawer.submit('drawer-task-edit', async () => {
        const timerSeq = (t._timerSeq = (t._timerSeq || 0) + 1);
        const id = await AxisAPI.idOf(t);
        const res = await AxisAPI.request(AxisAPI.url('tasks.update', id), 'PATCH', {
            name,
            description: document.getElementById('edit-task-desc').value.trim() || null,
            emp_id: Number(document.getElementById('edit-task-handler').value) || null,
            assigned_by_id: Number(document.getElementById('edit-task-assigned-by').value) || null,
            priority: document.getElementById('edit-task-priority').value,
            // Progress first, then status: the server applies them in that order, so the chosen status wins
            ...(progressRaw === '' ? {} : { progress: normalizeProgress(progressRaw) ?? 0 }),
            status: document.getElementById('edit-task-status').value,
            start_date: document.getElementById('edit-task-start').value || null,
            deadline: document.getElementById('edit-task-end').value || null,
            ...(estRaw === '' ? {} : { est_hours: Math.max(0, parseFloat(estRaw) || 0) }),
            ...(actualSeconds === null ? {} : { act_seconds: actualSeconds }),
        });
        const updated = res.data;
        if (!Array.isArray(updated.issues)) updated.issues = t.issues || [];
        const timerSeqMatches = timerSeq === t._timerSeq || actualSeconds !== null;
        const currentTimer = timerSeqMatches ? null : {
            actSeconds: t.actSeconds,
            running: t.running,
            timerClientStart: t._timerClientStart || null,
        };
        Object.assign(t, updated);
        syncMainTaskStatusFromTask(updated);
        if (timerSeqMatches) {
            setTaskTimerState(t, updated.actSeconds, updated.running);
        } else {
            setTaskTimerState(t, currentTimer.actSeconds, currentTimer.running);
            t._timerClientStart = currentTimer.timerClientStart;
        }
        closeModal('drawer-task-edit');
        renderTasksTableRows();
        renderDailyPlanTable();
        renderDashboard();
        refreshDetailSummaryCards();
        showToast(`Saved ${t.name}`);
    });
};

window.handleCreateTask = function(e) {
    if (!canCreateTask) return;
    e.preventDefault();
    const moduleId = Number(document.getElementById('new-task-module')?.value) || activeProjectId;
    const p = projects.find(x => x.id === moduleId);
    if (!p) {
        AxisDrawer.showErrors('modal-create-task', { module: ['Choose the product this task belongs to.'] });
        return;
    }

    const mainTaskId = Number(document.getElementById('new-task-main-task')?.value) || null;
    if (!mainTaskId) {
        AxisDrawer.showErrors('modal-create-task', { main_task_id: ['Choose the main task this task belongs to. Create one for the product first if there is none.'] });
        return;
    }

    const prog = normalizeProgress(document.getElementById('new-task-progress').value) ?? 0;
    const initEnc = (document.getElementById('new-task-issue-enc')?.value || '').trim();
    const initFix = (document.getElementById('new-task-issue-fix')?.value || '').trim();

    AxisDrawer.submit('modal-create-task', async () => {
        const projectId = await AxisAPI.idOf(p);
        const res = await AxisAPI.request(AxisAPI.url('tasks.store', projectId), 'POST', {
            name: document.getElementById('new-task-name').value.trim(),
            description: document.getElementById('new-task-desc').value.trim(),
            priority: document.getElementById('new-task-priority').value,
            start_date: document.getElementById('new-task-start').value || null,
            deadline: document.getElementById('new-task-end').value || null,
            emp_id: Number(document.getElementById('new-task-handler').value) || null,
            assigned_by_id: Number(document.getElementById('new-task-assigned-by')?.value) || null,
            main_task_id: mainTaskId,
            status: prog === 100 ? 'Finished' : document.getElementById('new-task-status').value,
            progress: prog,
            est_hours: parseFloat(document.getElementById('new-task-est').value) || 8,
            initial_issue: initEnc ? { encountered: initEnc, resolution: initFix || null } : null
        });
        const task = res.data;
        if (!Array.isArray(task.issues)) task.issues = [];
        p.tasks.push(task);
        syncMainTaskStatusFromTask(task);
        if (initEnc) activeDrawerTaskId = task.id;

        ['new-task-name', 'new-task-desc', 'new-task-issue-enc', 'new-task-issue-fix'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        closeModal('modal-create-task');
        if (activePageId !== 'daily-plan' && (p.id !== activeProjectId || activePageId !== 'task-detail')) {
            openTaskContext(p.id, task.id); // show the task where it was added
        }
        refreshWorkspaceAfterChange();
        showToast(`Task created in ${p.name}`);

        // After duplicating, keep the place: bring the original task back into view.
        const sourceTaskId = duplicateSourceTaskId;
        duplicateSourceTaskId = null;
        if (sourceTaskId && p.tasks.some(x => x.id === sourceTaskId)) {
            requestAnimationFrame(() => {
                const row = document.querySelector(`#tasks-tbody [data-task-row="${sourceTaskId}"]`);
                if (!row) return;
                row.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'center' });
                row.classList.remove('axis-row-flash');
                void row.offsetWidth;
                row.classList.add('axis-row-flash');
            });
        }
    });
};

function startGlobalStopwatchLoop() {
    if (tickerId) clearInterval(tickerId);
    // Only repaint from the wall clock; server payloads remain the source of truth for banked seconds.
    let lastTickAt = Date.now();
    let carryMs = 0;
    tickerId = setInterval(() => {
        let anyRunning = false;
        const nowMs = Date.now();
        carryMs += nowMs - lastTickAt;
        lastTickAt = nowMs;
        const step = Math.floor(carryMs / 1000);
        carryMs -= step * 1000;
        if (step <= 0) return;
        projects.forEach(p => {
            p.tasks.forEach(t => {
                if (t.running) {
                    anyRunning = true;
                    if (p.id === activeProjectId) {
                        const hms = formatHMS(taskLiveSeconds(t));
                        const mainCell = document.getElementById('task-main-act-' + t.id);
                        if (mainCell) mainCell.textContent = hms;
                        const cardCell = document.getElementById('task-card-act-' + t.id);
                        if (cardCell) cardCell.textContent = hms;
                    }
                }
            });
        });
        if (anyRunning) {
            refreshDetailSummaryCards();
        }
    }, 1000);
}

// =====================================================================
// PAGE 5: DAILY & WEEKLY CTO REPORTS (STRUCTURED & TELEGRAM READY)
// =====================================================================
let activeReportDetailId = null;
let reportBuilderSections = [];

window.openReportType = function(type) {
    document.getElementById('rep-type-filter').value = type;
    switchPage('reports');
};

/** The type filter changed: redraw the list and put the type in the URL so a refresh keeps it. */
window.changeReportTypeFilter = function() {
    renderReportsPage();
    const type = document.getElementById('rep-type-filter')?.value;
    showToast(['Daily', 'Weekly'].includes(type) ? `Showing ${type.toLowerCase()} reports` : 'Showing daily and weekly reports', 'info');
    syncPageUrl('reports', 'replace');
};

window.renderReportsPage = function() {
    const totalReports = ctoReports.length;
    const weeklyCount = ctoReports.filter(r => r.type === 'Weekly').length;
    const dailyCount = ctoReports.filter(r => r.type === 'Daily').length;
    const totalHours = ctoReports.reduce((sum, r) => sum + (parseFloat(r.hours) || 0), 0);
    const uniqueModules = new Set(ctoReports.map(r => r.module)).size;

    const kpiGrid = document.getElementById('reports-kpi-grid');
    if (kpiGrid) {
        kpiGrid.innerHTML = `
            <div class="axis-report-kpi axis-report-kpi--slate p-4 rounded-xl border border-white/[0.08] bg-white/[0.02]">
                <div class="text-xs font-semibold text-slate-400">Total filed</div>
                <div class="text-lg font-bold text-white mt-1">${totalReports} reports</div>
                <div class="text-[11px] text-slate-500 mt-0.5">${weeklyCount} weekly · ${dailyCount} daily</div>
            </div>
            <div class="axis-report-kpi axis-report-kpi--emerald p-4 rounded-xl border border-white/[0.08] bg-white/[0.02]">
                <div class="text-xs font-semibold text-slate-400">Total hours logged</div>
                <div class="text-lg font-bold text-emerald-400 mt-1 font-mono">${+totalHours.toFixed(1)}h</div>
                <div class="text-[11px] text-emerald-400 mt-0.5">Verified standups</div>
            </div>
            <div class="axis-report-kpi axis-report-kpi--sky p-4 rounded-xl border border-white/[0.08] bg-white/[0.02]">
                <div class="text-xs font-semibold text-slate-400">Products covered</div>
                <div class="text-lg font-bold text-sky-400 mt-1">${uniqueModules} products</div>
                <div class="text-[11px] text-sky-400 mt-0.5">Tested across team</div>
            </div>
            <div class="axis-report-kpi axis-report-kpi--indigo p-4 rounded-xl border border-white/[0.08] bg-white/[0.02]">
                <div class="text-xs font-semibold text-slate-400">Telegram format</div>
                <div class="text-lg font-bold text-indigo-300 mt-1">100% Ready</div>
                <div class="text-[11px] text-indigo-300 mt-0.5">1-click copy &amp; paste</div>
            </div>
        `;
    }

    const tFilter = document.getElementById('rep-type-filter')?.value || 'all';
    document.getElementById('nav-daily-report')?.classList.toggle('nav-active', tFilter === 'Daily');
    document.getElementById('nav-weekly-report')?.classList.toggle('nav-active', tFilter === 'Weekly');
    const hFilter = document.getElementById('rep-handler-filter')?.value || 'all';
    const sFilter = (document.getElementById('rep-search-filter')?.value || '').toLowerCase().trim();

    const filtered = ctoReports.filter(r => {
        const matchesType = (tFilter === 'all' || r.type === tFilter);
        const matchesHandler = (hFilter === 'all' || r.handler === hFilter);
        const matchesSearch = reportMatchesSearch(r, sFilter);
        return matchesType && matchesHandler && matchesSearch;
    });

    const tbody = document.getElementById('reports-tbody');
    if (tbody) {
        if (!filtered.length) {
            AxisPager.hide('reports');
            tbody.innerHTML = `
                <tr>
                    <td colspan="7" class="py-12 text-center text-slate-500 text-xs">
                        <i class="fa-solid fa-file-circle-question text-2xl text-slate-500 block mb-2"></i>
                        No reports match your filters. Click <strong>New report</strong> to submit one.
                    </td>
                </tr>
            `;
        } else {
            const pagedReports = AxisPager.page('reports', filtered, {
                anchor: tbody.closest('table')?.parentElement,
                rerender: renderReportsPage,
                signature: JSON.stringify([tFilter, hFilter, sFilter]),
            });
            tbody.innerHTML = pagedReports.map(r => {
                const isWeekly = r.type === 'Weekly';
                const periodLabel = (r.date_from && r.date_to)
                    ? `${formatShortDate(r.date_from)} – ${formatShortDate(r.date_to)}`
                    : (r.date || 'Today');

                // Compute scope summary if content_json exists
                let scopeHtml = '';
                const sections = r.content_json?.sections || [];
                if (sections.length > 0) {
                    const totalItems = sections.reduce((sum, s) => sum + (s.items?.length || 0), 0);
                    const sampleCodes = sections.flatMap(s => (s.items || []).map(i => i.code)).filter(Boolean).slice(0, 3);
                    scopeHtml = `
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-xs font-semibold text-white">${sections.length} Role${sections.length > 1 ? 's' : ''} · ${totalItems} Test Case${totalItems > 1 ? 's' : ''}</span>
                            ${sampleCodes.map(c => `<span class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-sky-500/15 text-sky-300 border border-sky-400/20">${escapeHtml(c)}</span>`).join('')}
                        </div>
                        <div class="text-[11px] text-slate-400 truncate max-w-md mt-0.5">${escapeHtml(sections[0]?.title || '')}</div>
                    `;
                } else {
                    scopeHtml = `<div class="text-xs text-slate-300 line-clamp-2">${escapeHtml(r.summary || 'No summary text')}</div>`;
                }

                const blockerHtml = (!r.blocker || r.blocker.toLowerCase() === 'none')
                    ? `<span class="text-xs text-slate-500">None</span>`
                    : `<span class="px-2 py-0.5 rounded text-xs font-semibold bg-rose-500/15 text-rose-300 border border-rose-400/25 truncate max-w-[140px] inline-block" title="${escapeHtml(r.blocker)}">${escapeHtml(r.blocker)}</span>`;

                return `
                    <tr class="hover:bg-white/[0.02] cursor-pointer transition-colors group" ${r.canEdit ? `data-select-id="${r.id}"` : ''} onclick="openReportDetail(${r.id})">
                        <td class="py-3 px-3">
                            <span class="px-2 py-0.5 rounded text-xs font-semibold ${isWeekly ? 'bg-indigo-500/15 text-indigo-300 border border-indigo-400/25' : 'bg-sky-500/15 text-sky-300 border border-sky-400/25'}">${escapeHtml(r.type)}</span>
                            <div class="text-[11px] font-mono text-slate-400 mt-1">${escapeHtml(periodLabel)}</div>
                        </td>
                        <td class="py-3 px-3 font-medium text-white">
                            <div class="flex items-center gap-2">
                                <span class="w-6 h-6 rounded-full bg-slate-800 border border-white/10 text-[10px] font-bold text-sky-300 flex items-center justify-center">
                                    ${escapeHtml((r.handler || 'U').substring(0, 2).toUpperCase())}
                                </span>
                                <span>${escapeHtml(r.handler || 'Unknown')}</span>
                            </div>
                        </td>
                        <td class="py-3 px-3">
                            <span class="inline-block max-w-full px-2 py-0.5 rounded text-xs font-medium leading-snug break-words bg-sky-500/10 text-sky-300 border border-sky-400/20" title="${escapeHtml(r.module || 'Axis')}">${escapeHtml(r.module || 'Axis')}</span>
                        </td>
                        <td class="py-3 px-3">${scopeHtml}</td>
                        <td class="py-3 px-3">${blockerHtml}</td>
                        <td class="py-3 px-3 text-center font-mono font-semibold text-emerald-300">${r.hours || 0}h</td>
                        <td class="py-3 px-3 text-right">
                            <div class="flex items-center justify-end gap-1 opacity-100 transition-opacity" onclick="event.stopPropagation()">
                                <button type="button" onclick="copyReportTelegramById(${r.id}, event)" class="p-1.5 rounded-lg text-sky-400 hover:text-white hover:bg-sky-500/20 text-xs transition-colors" title="Copy for Telegram">
                                    <i class="fa-solid fa-copy"></i>
                                </button>
                                ${telegramConfigured && r.canEdit ? `
                                <button type="button" onclick="sendReportToTelegram(${r.id}, event)" class="p-1.5 rounded-lg text-sky-400 hover:text-white hover:bg-sky-500/20 text-xs transition-colors" title="Send to Telegram" aria-label="Send report to Telegram">
                                    <i class="fa-solid fa-paper-plane"></i>
                                </button>` : ''}
                                ${r.canEdit ? `
                                <button type="button" onclick="editReportById(${r.id}, event)" class="p-1.5 rounded-lg text-amber-400 hover:text-white hover:bg-amber-500/20 text-xs transition-colors" title="Edit report">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                </button>
                                <button type="button" onclick="deleteReportById(${r.id}, event)" class="p-1.5 rounded-lg text-rose-400 hover:text-white hover:bg-rose-500/20 text-xs transition-colors" title="Delete report">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>` : ''}
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }
    }

    renderReportsIssueFeed();
};

/**
 * Small list of everyone on a team, opened by clicking or tapping a card's Team (the full list is in its data-team).
 * One list at a time; it closes on an outside tap, Escape, scrolling or resizing.
 */
const AxisTeamPopover = (() => {
    let pop = null;
    let trigger = null;

    function close() {
        if (!pop) return;
        pop.remove();
        pop = null;
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
        trigger = null;
    }

    function open(button) {
        close();
        let names = [];
        try { names = JSON.parse(button.dataset.team || '[]'); } catch (error) { names = []; }
        if (!names.length) return;
        trigger = button;
        pop = document.createElement('div');
        pop.className = 'axis-team-pop';
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-label', 'Team members');
        pop.innerHTML = `<div class="axis-team-pop__title">Team · ${names.length}</div>
            <ul>${names.map(name => `<li>${personAvatarHtml(name, null, 'w-6 h-6')}<span class="truncate">${escapeHtml(name)}</span></li>`).join('')}</ul>`;
        document.body.appendChild(pop);
        button.setAttribute('aria-expanded', 'true');

        const rect = button.getBoundingClientRect();
        const margin = 10;
        const below = window.innerHeight - rect.bottom - margin;
        const openUp = below < Math.min(pop.offsetHeight, 200) && rect.top > below;
        pop.style.maxHeight = Math.max(120, openUp ? rect.top - margin - 6 : below - 6) + 'px';
        const top = openUp ? rect.top - 6 - pop.offsetHeight : rect.bottom + 6;
        pop.style.top = Math.max(margin, top) + 'px';
        pop.style.left = Math.max(margin, Math.min(rect.left, window.innerWidth - pop.offsetWidth - margin)) + 'px';
    }

    document.addEventListener('pointerdown', event => {
        if (pop && !pop.contains(event.target) && !(trigger && trigger.contains(event.target))) close();
    }, true);
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && pop) close(); });
    window.addEventListener('resize', close);
    window.addEventListener('scroll', event => { if (pop && !pop.contains(event.target)) close(); }, true);

    return { toggle: button => (trigger === button ? close() : open(button)) };
})();

window.toggleTeamPopover = button => AxisTeamPopover.toggle(button);

/** Open or close the "Latest issues & fixes" list under the reports. Closed until asked for. */
window.toggleReportsIssues = function() {
    const body = document.getElementById('reports-issues-body');
    const toggle = document.getElementById('reports-issues-toggle');
    if (!body || !toggle) return;
    const open = body.hidden;
    body.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
    const chevron = document.getElementById('reports-issues-chevron');
    if (chevron) chevron.style.transform = open ? 'rotate(180deg)' : '';
};

/** Which issues the Reports list shows: all, or one status. */
let reportsIssueFilter = 'all';
const REPORTS_ISSUE_FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'Open', label: 'Open' },
    { value: 'Investigating', label: 'Investigating' },
    { value: 'Resolved', label: 'Fixed' },
];

window.setReportsIssueFilter = function(value) {
    reportsIssueFilter = value;
    renderReportsIssueFeed();
};

/** "Latest issues & fixes" on the Reports page: one compact row per issue, open ones first. */
function renderReportsIssueFeed() {
    const feedBox = document.getElementById('reports-dev-issues-feed');
    if (!feedBox) return;
    const allIssues = [];
    projects.forEach(p => {
        (p.tasks || []).forEach(t => {
            (t.issues || []).forEach(iss => {
                allIssues.push({ moduleName: p.name, projectId: p.id, taskId: t.id, taskName: t.name, ...iss });
            });
        });
    });
    const isFixed = item => item.status === 'Resolved';
    // Array.sort is stable, so the original (newest-first) order is kept inside each group.
    allIssues.sort((x, y) => Number(isFixed(x)) - Number(isFixed(y)));

    const openCount = allIssues.filter(item => !isFixed(item)).length;
    const summaryEl = document.getElementById('reports-dev-issues-summary');
    if (summaryEl) summaryEl.textContent = allIssues.length ? `${openCount} open · ${allIssues.length - openCount} fixed` : '';

    const filterBar = document.getElementById('reports-issue-filters');
    if (filterBar) {
        filterBar.hidden = !allIssues.length;
        filterBar.innerHTML = REPORTS_ISSUE_FILTERS.map(({ value, label }) => {
            const count = value === 'all' ? allIssues.length : allIssues.filter(item => item.status === value).length;
            const active = reportsIssueFilter === value;
            return `<button type="button" onclick="setReportsIssueFilter('${value}')" class="axis-issue-filter${active ? ' is-active' : ''}" aria-pressed="${active}">${label} <span class="axis-issue-filter__count">${count}</span></button>`;
        }).join('');
    }

    if (!allIssues.length) {
        AxisPager.hide('report-issues');
        feedBox.innerHTML = '<p class="py-6 text-center text-xs text-slate-400">No issues have been logged yet.</p>';
        return;
    }

    const visibleIssues = reportsIssueFilter === 'all' ? allIssues : allIssues.filter(item => item.status === reportsIssueFilter);
    if (!visibleIssues.length) {
        AxisPager.hide('report-issues');
        const noun = REPORTS_ISSUE_FILTERS.find(f => f.value === reportsIssueFilter)?.label.toLowerCase();
        feedBox.innerHTML = `<p class="py-6 text-center text-xs text-slate-400">No ${noun} issues.</p>`;
        return;
    }

    const shown = AxisPager.page('report-issues', visibleIssues, { anchor: feedBox, rerender: renderReportsIssueFeed, signature: reportsIssueFilter });
    const rows = shown.map(item => {
        const fixed = isFixed(item);
        const investigating = item.status === 'Investigating';
        return `
        <div role="button" tabindex="0" data-select-id="${escapeHtml(String(item.id))}"
            onclick="openDevIssueDrawer(${item.taskId}, ${item.projectId})"
            onkeydown="if (event.key === 'Enter' && event.target === this) openDevIssueDrawer(${item.taskId}, ${item.projectId})"
            class="grid w-full cursor-pointer grid-cols-1 gap-x-4 gap-y-1 px-2 py-3 text-left transition-colors hover:bg-white/[0.04] md:grid-cols-[minmax(0,15rem)_minmax(0,1fr)_auto] md:items-start">
            <span class="min-w-0">
                <span class="block truncate text-xs font-semibold text-white">${escapeHtml(item.taskName)}</span>
                <span class="block truncate text-xs text-slate-400">${escapeHtml(item.moduleName)}</span>
            </span>
            <span class="min-w-0 space-y-0.5 text-xs">
                <span class="flex items-center gap-2" title="Issue"><i class="fa-solid fa-circle-exclamation w-3 shrink-0 text-[10px] text-amber-300/80" aria-hidden="true"></i><span class="sr-only">Issue: </span><span class="truncate text-slate-200" title="${escapeHtml(item.encountered)}">${escapeHtml(item.encountered)}</span></span>
                <span class="flex items-center gap-2" title="Fix"><i class="fa-solid fa-wrench w-3 shrink-0 text-[10px] ${item.resolution ? 'text-emerald-300/80' : 'text-slate-600'}" aria-hidden="true"></i><span class="sr-only">Fix: </span><span class="truncate ${item.resolution ? 'text-slate-300' : 'text-slate-500'}" title="${escapeHtml(item.resolution || '')}">${escapeHtml(item.resolution || 'Not fixed yet')}</span></span>
            </span>
            <span class="flex items-center gap-2 text-xs md:flex-col md:items-end md:gap-0.5">
                <span class="inline-flex items-center gap-1.5 font-medium ${fixed ? 'text-emerald-300' : (investigating ? 'text-sky-300' : 'text-amber-300')}"><span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>${fixed ? 'Fixed' : (investigating ? 'Investigating' : 'Open')}</span>
                <span class="whitespace-nowrap text-slate-500">${escapeHtml(item.author)} · ${escapeHtml(item.timestamp)}</span>
            </span>
        </div>`;
    }).join('');

    feedBox.innerHTML = rows;
}

/** "11 Dec 2026 5:00PM", in the viewer's own time zone. */
function formatLastUpdate(iso) {
    const at = new Date(iso);
    if (Number.isNaN(at.getTime())) return '';
    const date = at.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    const time = at.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true }).replace(' ', '');
    return `${date} ${time}`;
}

/** Every piece of text a report holds (including its sections, test cases and dates), lower-cased, for the search box. */
function reportSearchText(report) {
    const parts = [report.type, report.recipient, report.handler, report.module, report.summary, report.blocker, report.hours, report.hours != null ? report.hours + ' hours' : ''];
    [report.date, report.date_from, report.date_to].filter(Boolean).forEach(iso => {
        const d = new Date(iso + 'T00:00:00');
        parts.push(iso, formatShortDate(iso));
        if (!Number.isNaN(d.getTime())) {
            parts.push(d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }), d.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }), d.toLocaleDateString('en-GB', { weekday: 'long' }));
        }
    });
    const collect = value => {
        if (value == null) return;
        if (Array.isArray(value)) value.forEach(collect);
        else if (typeof value === 'object') Object.values(value).forEach(collect);
        else parts.push(value);
    };
    collect(report.content_json);
    return parts.filter(part => part != null && part !== '').join(' ').toLowerCase();
}

/** Every word typed must appear somewhere in the report, in any order. */
function reportMatchesSearch(report, query) {
    if (!query) return true;
    const text = reportSearchText(report);
    return query.split(/\s+/).every(word => text.includes(word));
}

function formatShortDate(dateStr) {
    if (!dateStr) return '';
    const parts = dateStr.split('-');
    if (parts.length === 3) {
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const m = parseInt(parts[1], 10) - 1;
        return `${parseInt(parts[2], 10)} ${months[m] || parts[1]}`;
    }
    return dateStr;
}

// =====================================================================
// SMART TELEGRAM REPORT PARSER & BUILDER
// =====================================================================
/**
 * A report is either daily or weekly, never both: the drawer offers only the chosen type.
 * @param {"Daily"|"Weekly"} reportType
 */
function lockReportDrawerType(reportType) {
    const typeEl = document.getElementById('rep-modal-type');
    if (!typeEl) return;
    const label = reportType === 'Daily' ? 'Daily report' : 'Weekly report';
    typeEl.innerHTML = `<option value="${reportType}">${label}</option>`;
    typeEl.value = reportType;
    typeEl.disabled = false; // one option only, but styled like any other field (no greyed-out look)
}

/** @param {"Daily"|"Weekly"} reportType Which kind of report the drawer starts as. */
window.openCreateReportDrawer = function(reportType = 'Weekly') {
    const isDaily = reportType === 'Daily';
    const idInput = document.getElementById('rep-modal-id');
    if (idInput) idInput.value = '';

    AxisDrawer.configure('modal-report', {
        title: isDaily ? 'New daily report' : 'New weekly report',
        breadcrumb: 'Reports',
        description: 'Share structured progress, test cases, pages tested and blockers.',
        submitLabel: 'Save report'
    });

    // The report type follows the page's Daily / Weekly menu and is the only option offered.
    lockReportDrawerType(isDaily ? 'Daily' : 'Weekly');

    const recEl = document.getElementById('rep-modal-recipient');
    if (recEl) recEl.value = 'Dear Bong and team';

    const pasteEl = document.getElementById('rep-telegram-paste-text');
    if (pasteEl) {
        pasteEl.placeholder = pasteEl.placeholder.replace(
            /Here is my (daily|weekly) report \([^)]*\)/,
            isDaily ? 'Here is my daily report (13 Nov 2026)' : 'Here is my weekly report (10 Nov – 13 Nov 2026)'
        );
    }

    const handlerEl = document.getElementById('rep-modal-handler');
    if (handlerEl) {
        const acting = AXIS_BOOT.currentUser?.name;
        if (acting) {
            handlerEl.value = acting;
        } else if (HANDLERS.length) {
            handlerEl.value = HANDLERS[0];
        }
    }

    const modEl = document.getElementById('rep-modal-module');
    if (modEl && projects.length) modEl.value = projects[0].name;

    const hoursEl = document.getElementById('rep-modal-hours');
    if (hoursEl) hoursEl.value = '30';

    const blockerEl = document.getElementById('rep-modal-blocker');
    if (blockerEl) blockerEl.value = 'None';

    // Set default dates: Monday through Friday of current week
    const now = new Date();
    const day = now.getDay();
    const diffToMon = now.getDate() - day + (day === 0 ? -6 : 1);
    const mon = new Date(now.setDate(diffToMon));
    const fri = new Date(mon);
    fri.setDate(mon.getDate() + 4);

    const fromInput = document.getElementById('rep-modal-date-from');
    if (fromInput) fromInput.value = isDaily ? todayIsoDate() : mon.toISOString().split('T')[0];
    const toInput = document.getElementById('rep-modal-date-to');
    if (toInput) toInput.value = isDaily ? todayIsoDate() : fri.toISOString().split('T')[0];
    refreshReportDateRange();

    reportBuilderSections = [];
    renderReportBuilderSections();

    const pasteText = document.getElementById('rep-telegram-paste-text');
    if (pasteText) pasteText.value = '';

    const summaryText = document.getElementById('rep-modal-summary');
    if (summaryText) summaryText.value = '';

    const statusEl = document.getElementById('rep-parse-status');
    if (statusEl) statusEl.textContent = 'Ready to parse';

    setReportDrawerMode('paste');
    document.getElementById('rep-save-send')?.classList.toggle('hidden', !telegramConfigured);
    AxisDrawer.open('modal-report');
};

window.setReportDrawerMode = function(mode) {
    const pasteTab = document.getElementById('rep-mode-paste-tab');
    const builderTab = document.getElementById('rep-mode-builder-tab');
    const pastePanel = document.getElementById('rep-panel-paste');

    if (mode === 'paste') {
        if (pasteTab) {
            pasteTab.className = 'flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold bg-sky-500/20 text-sky-300 border border-sky-400/30 transition-all flex items-center justify-center gap-1.5';
        }
        if (builderTab) {
            builderTab.className = 'flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold text-slate-400 hover:text-white transition-all flex items-center justify-center gap-1.5';
        }
        if (pastePanel) pastePanel.classList.remove('hidden');
    } else {
        if (builderTab) {
            builderTab.className = 'flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold bg-sky-500/20 text-sky-300 border border-sky-400/30 transition-all flex items-center justify-center gap-1.5';
        }
        if (pasteTab) {
            pasteTab.className = 'flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold text-slate-400 hover:text-white transition-all flex items-center justify-center gap-1.5';
        }
        if (pastePanel) pastePanel.classList.add('hidden');
    }
};

window.handleReportTypeChange = function() {
    syncReportFromBuilder();
};

window.loadSampleTelegramReport = function() {
    const isDaily = document.getElementById('rep-modal-type')?.value === 'Daily';
    const sampleHeader = isDaily ? 'Here is my daily report (13 Nov 2026):' : 'Here is my weekly report (10 Nov – 13 Nov 2026):';
    const sample = `Dear Bong and team,\n${sampleHeader}\n\nI Axis system - Axis Sales\n1. Tested and Fixed on Team Lead Role:\n+ TL 04 — Watch the team on the Team Sales Dashboard and Salesperson Performance  : (100% | 0%)\n- P58 · Team Sales Dashboard\n- P59 · Salesperson Performance\n+ TL 05 — Read the branch pipeline and the forecast : (100% | 0%)\n- P62 · Branch Pipeline View : (100% | 0%)\n- P73 · Forecast : (100% | 0%)\n+ TL 06 — Read the hospitality and source dashboards : (100% | 0%)\n- P41 · Hospitality Sales Dashboard : (100% | 0%)\n- P42 · Inquiry / Booking Source Dashboard : (100% | 0%)\n+ TL 07 — View team targets read-only : (100% | 0%)\n- P60 · Targets : (100% | 0%)\n- P61 · Target Detail : (100% | 0%)\n+ TL 08 — Handle team client responses and read the commercial activity log : (100% | 0%)\n- P27 · Proposal Response Inbox : (100% | 0%)\n- P40 · Commercial Activity Log : (100% | 0%)\n+ TL 09 — Assignment rules and the reference states  : (100% | 0%)\n- P17 · Owner / Assignment Basic (Assignment Rules) : (100% | 0%)\n- P18 · Access & Upgrade States : (100% | 0%)\n2.Tested and fixed on Sales Manager role  \n+ SM 05 — Review a contract the Salesperson submitted  : (100% | 0%)\n- P33 · Contract / Agreement List : (100% | 0%)\n- P34 · Contract / Agreement Builder : (100% | 0%)\n- P23 · Internal Review / Approval Lite : (100% | 0%)\n+ SM 06 — Check contract document and renewal alerts  : (100% | 0%)\n- P35 · Contract PDF / Send / Sign Status : (100% | 0%)\n- P36 · Contract Renewal / Expiry Alerts\n+ SM 07 — Read corporate rate agreements : (100% | 0%)\n- P51 · Rate Agreement List : (100% | 0%)\n- P52 · Rate Agreement Detail : (100% | 0%)\n+ SM 08 — Create and approve a team sales target : (100% | 0%)\n- P60 · Targets : (100% | 0%)\n- P61 · Target Detail : (100% | 0%)\n+ SM 09 — File a forecast and read the KPI dashboard : (100% | 0%)\n - P73 · Forecast : (100% | 0%)\n - P67 · KPI Dashboard Advanced : (100% | 0%)\n+ SM 10 — Open reports from the hub and export summaries : (100% | 0%)\n - P68 · Reports Hub : (100% | 0%)\n - P69 · Lead Source Report : (100% | 0%)\n - P70 · Pipeline Report : (100% | 0%)\n\n🕔 Total time used: 30 hours\n\nThank you.`;

    const el = document.getElementById('rep-telegram-paste-text');
    if (el) el.value = sample;
    parseTelegramText();
};

/**
 * Parses Telegram report text into the structured builder sections.
 * Shared by paste parsing and manual edits to the formatted summary so both
 * entry points produce the same roles, test cases and percentages.
 */
function parseReportSectionsFromText(text) {
    const lines = text.split('\n').map(l => l.trim());
    reportBuilderSections = [];
    let currentSection = null;
    let currentItem = null;

    lines.forEach((line, lineIndex) => {
        if (!line) return;

        // Check for Section Header: e.g. "1. Tested and Fixed on Team Lead Role:" or "2.Tested and fixed on Sales Manager role"
        const sectionMatch = line.match(/^(\d+[\.\)]\s*.+)/);
        if (sectionMatch) {
            currentSection = {
                title: sectionMatch[1].replace(/:$/, '').trim(),
                items: []
            };
            reportBuilderSections.push(currentSection);
            currentItem = null;
            return;
        }

        // Check for Test Item: starts with "+" e.g. "+ TL 04 — Watch the team on the Team Sales Dashboard... : (100% | 0%)"
        if (line.startsWith('+')) {
            if (!currentSection) {
                currentSection = { title: 'General Tasks & Verification', items: [] };
                reportBuilderSections.push(currentSection);
            }

            const cleanLine = line.substring(1).trim();
            // Match pattern: "CODE — TITLE : (DONE% | ISSUE%)"
            const itemMatch = cleanLine.match(/^([A-Z0-9\s-]+?)\s*[—\-–]\s*(.+?)(?:\s*:\s*\((.+?)\))?$/);

            let code = '';
            let title = cleanLine;
            let donePct = 100;
            let issuePct = 0;

            if (itemMatch) {
                code = itemMatch[1].trim();
                title = itemMatch[2].trim();
                if (itemMatch[3]) {
                    const pMatch = itemMatch[3].match(/(\d+)%\s*\|\s*(\d+)%/);
                    if (pMatch) {
                        donePct = parseInt(pMatch[1], 10);
                        issuePct = parseInt(pMatch[2], 10);
                    }
                }
            }

            currentItem = {
                code: code,
                title: title,
                done_percent: donePct,
                issue_percent: issuePct,
                sub_items: [],
                sourceLine: lineIndex
            };
            currentSection.items.push(currentItem);
            return;
        }

        // Check for Sub-item / Page: starts with "-" e.g. "- P58 · Team Sales Dashboard" or "- P62 · Branch Pipeline View : (100% | 0%)"
        if (line.startsWith('-') && currentItem) {
            const cleanSub = line.substring(1).trim();
            const subMatch = cleanSub.match(/^([A-Z0-9]+)\s*[·\-\–]\s*(.+?)(?:\s*:\s*\((.+?)\))?$/);
            if (subMatch) {
                currentItem.sub_items.push({
                    code: subMatch[1].trim(),
                    title: subMatch[2].trim()
                });
            } else {
                currentItem.sub_items.push({
                    code: '',
                    title: cleanSub
                });
            }
        }
    });

    return reportBuilderSections.reduce((sum, s) => sum + (s.items || []).length, 0);
}

function reportDetailValue(text, labels) {
    const match = text.match(new RegExp(`^[\\t ]*(?:${labels})[\\t ]*[:：][\\t ]*(.+?)[\\t ]*$`, 'im'));

    return match ? match[1].trim() : '';
}

function reportDateInputValue(value, year) {
    const trimmedValue = value.trim();
    if (!trimmedValue) return '';

    const dateText = /\b\d{4}\b/.test(trimmedValue) ? trimmedValue : `${trimmedValue} ${year}`;
    const isoDate = dateText.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);

    if (isoDate) {
        return `${isoDate[1]}-${isoDate[2].padStart(2, '0')}-${isoDate[3].padStart(2, '0')}`;
    }

    const date = new Date(dateText);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

window.parseTelegramText = function() {
    const text = document.getElementById('rep-telegram-paste-text')?.value || '';
    if (!text.trim()) {
        showToast('Paste telegram message text first');
        return;
    }

    // 1. Recipient
    const recipient = reportDetailValue(text, 'recipient|to')
        || text.match(/(Dear\s+[^,\n]+),?/i)?.[1]?.trim();
    if (recipient) {
        const recEl = document.getElementById('rep-modal-recipient');
        if (recEl) recEl.value = recipient;
    }

    // 2. The report type is fixed by the button that opened the drawer; pasted text never changes it.

    // 3. Explicit date fields, date ranges, and single-day report dates.
    const year = (text.match(/\b(20\d{2})\b/) || [null, new Date().getFullYear().toString()])[1];
    const dateRangeMatch = text.match(/(\d{1,2}\s+[A-Za-z]+(?:\s+\d{4})?)\s*(?:[–\-—]|\bto\b)\s*(\d{1,2}\s+[A-Za-z]+(?:\s+\d{4})?)/i);
    const fromValue = reportDetailValue(text, 'date\\s*from|start\\s*date')
        || (dateRangeMatch ? dateRangeMatch[1] : '');
    const toValue = reportDetailValue(text, 'date\\s*to|end\\s*date')
        || (dateRangeMatch ? dateRangeMatch[2] : '');
    const singleDate = reportDetailValue(text, 'report\\s*date|date')
        || (!dateRangeMatch ? text.match(/\((\d{1,2}\s+[A-Za-z]+(?:\s+\d{4})?)\)/)?.[1] : '');
    const dateFrom = reportDateInputValue(fromValue || (singleDate ? singleDate : ''), year);
    const dateTo = reportDateInputValue(toValue || (singleDate ? singleDate : ''), year);

    if (dateFrom) {
        const fromInput = document.getElementById('rep-modal-date-from');
        if (fromInput) fromInput.value = dateFrom;
    }
    if (dateTo) {
        const toInput = document.getElementById('rep-modal-date-to');
        if (toInput) toInput.value = dateTo;
    }
    refreshReportDateRange();

    // 4. Project / Module
    const moduleCandidate = reportDetailValue(text, 'project(?:\\s*\\/\\s*system)?|system|module')
        || text.match(/^[\\t ]*I?[\\t ]*Axis[\\t ]+system[\\t ]*[-–—:][\\t ]*(.+?)[\\t ]*$/im)?.[1]?.trim();
    const modEl = document.getElementById('rep-modal-module');
    if (moduleCandidate && modEl) {
        const normalizeProjectName = value => value.toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
        const candidateName = normalizeProjectName(moduleCandidate);
        const options = Array.from(modEl.options);
        const matchedOption = options.find(option => normalizeProjectName(option.value) === candidateName)
            || options
                .filter(option => {
                    const optionName = normalizeProjectName(option.value);
                    return optionName && (candidateName.includes(optionName) || optionName.includes(candidateName));
                })
                .sort((left, right) => normalizeProjectName(right.value).length - normalizeProjectName(left.value).length)[0];

        if (matchedOption) {
            modEl.value = matchedOption.value;
        }
    }

    // 5. Total Hours
    const hoursMatch = text.match(/(?:Total\s+time\s+used|Total\s+hours?|Hours\s+logged)\s*:\s*(\d+(?:[.,]\d+)?)\s*(?:hours?|hrs?|h)?/i);
    if (hoursMatch) {
        const hEl = document.getElementById('rep-modal-hours');
        if (hEl) hEl.value = hoursMatch[1].replace(',', '.');
    }

    // 6. Reporter
    const devSelect = document.getElementById('rep-modal-handler');
    const handlerCandidate = reportDetailValue(text, 'developer\\s*\\/\\s*reporter|reporter|developer|handler');
    if (handlerCandidate && devSelect) {
        const matchedHandler = Array.from(devSelect.options)
            .find(option => option.value.toLowerCase() === handlerCandidate.toLowerCase());
        if (matchedHandler) devSelect.value = matchedHandler.value;
    }

    // Fall back to finding a known handler mentioned in the message.
    if (devSelect && typeof HANDLERS !== 'undefined') {
        if (!handlerCandidate) {
            for (const h of HANDLERS) {
                if (h && text.toLowerCase().includes(h.toLowerCase())) {
                    devSelect.value = h;
                    break;
                }
            }
        }
    }

    // 7. Blockers / Notes
    const blockerValue = reportDetailValue(text, 'blockers?(?:\\s*(?:\\/|&|and)\\s*notes?)?|issues?|roadblocks?');
    if (blockerValue) {
        const blockerEl = document.getElementById('rep-modal-blocker');
        if (blockerEl) {
            blockerEl.value = /^(?:none|no blockers?|no issues?|n\/?a|nil|-)$/i.test(blockerValue)
                ? 'None'
                : blockerValue;
        }
    }

    // 8. Parse Hierarchical Sections & Items
    const totalItems = parseReportSectionsFromText(text);
    renderReportBuilderSections();

    // Sync formatted Telegram summary
    const summaryEl = document.getElementById('rep-modal-summary');
    if (summaryEl) summaryEl.value = text;

    const statusEl = document.getElementById('rep-parse-status');
    if (statusEl) {
        statusEl.innerHTML = `<span class="text-emerald-400 font-semibold"><i class="fa-solid fa-check-circle mr-1"></i>Parsed ${reportBuilderSections.length} roles, ${totalItems} test items</span>`;
    }

    showToast(`Parsed ${reportBuilderSections.length} roles and ${totalItems} test cases!`);
};

window.renderReportBuilderSections = function() {
    const container = document.getElementById('rep-sections-list');
    if (!container) return;

    if (!reportBuilderSections.length) {
        container.innerHTML = `
            <div class="p-4 rounded-xl border border-dashed border-white/10 text-center text-xs text-slate-500">
                No sections added yet. Paste a Telegram message above or click <strong>Add section / role</strong>.
            </div>
        `;
        return;
    }

    container.innerHTML = reportBuilderSections.map((s, sIdx) => `
        <div class="p-3.5 rounded-xl bg-slate-950/70 border border-white/[0.08] space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 flex-1">
                    <span class="w-5 h-5 rounded-md bg-sky-500/20 text-sky-300 font-bold text-xs flex items-center justify-center">${sIdx + 1}</span>
                    <input type="text" value="${escapeHtml(s.title)}" oninput="reportBuilderSections[${sIdx}].title = this.value; syncReportFromBuilder();" placeholder="Role or section title (e.g. Tested on Team Lead Role)" class="axis-input text-xs font-semibold py-1">
                </div>
                <button type="button" onclick="removeReportSection(${sIdx})" class="text-rose-400 hover:text-rose-300 p-1 text-xs" title="Remove section">
                    <i class="fa-solid fa-trash-can"></i>
                </button>
            </div>

            <div class="space-y-2 pl-2 border-l-2 border-sky-500/30">
                ${(s.items || []).map((item, iIdx) => `
                    <div class="p-2.5 rounded-lg bg-white/[0.02] border border-white/[0.05] space-y-2">
                        <div class="flex items-center gap-2">
                            <input type="text" value="${escapeHtml(item.code || '')}" oninput="reportBuilderSections[${sIdx}].items[${iIdx}].code = this.value; syncReportFromBuilder();" placeholder="TL 04" class="axis-input text-xs font-mono w-20 py-1 text-center">
                            <input type="text" value="${escapeHtml(item.title || '')}" oninput="reportBuilderSections[${sIdx}].items[${iIdx}].title = this.value; syncReportFromBuilder();" placeholder="Task description..." class="axis-input text-xs flex-1 py-1">
                            <span class="inline-flex items-center gap-0.5 text-[11px] font-mono text-emerald-300 px-1.5 py-0.5 rounded bg-emerald-500/10 border border-emerald-400/20 whitespace-nowrap">
                                (
                                <input type="number" min="0" max="100" inputmode="numeric" aria-label="Done percentage"
                                    value="${Number(item.done_percent ?? 100)}"
                                    oninput="updateReportItemPercent(${sIdx}, ${iIdx}, 'done_percent', this.value)"
                                    class="axis-report-percent w-8 bg-transparent text-center outline-none text-emerald-300 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                %&nbsp;|&nbsp;
                                <input type="number" min="0" max="100" inputmode="numeric" aria-label="Issue percentage"
                                    value="${Number(item.issue_percent ?? 0)}"
                                    oninput="updateReportItemPercent(${sIdx}, ${iIdx}, 'issue_percent', this.value)"
                                    class="axis-report-percent w-8 bg-transparent text-center outline-none text-emerald-300 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                %)
                            </span>
                            <button type="button" onclick="removeReportItem(${sIdx}, ${iIdx})" class="text-slate-500 hover:text-rose-400 p-1 text-xs">
                                <i class="fa-solid fa-times"></i>
                            </button>
                        </div>

                        ${(item.sub_items || []).length > 0 ? `
                            <div class="flex flex-wrap items-center gap-1.5 pl-4">
                                ${(item.sub_items || []).map((sub, subIdx) => `
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-sky-500/10 border border-sky-400/20 text-[10px] text-slate-300">
                                        <strong class="text-sky-300 font-mono">${escapeHtml(sub.code || '')}</strong>
                                        <span>${escapeHtml(sub.title || '')}</span>
                                        <button type="button" onclick="removeReportSubItem(${sIdx}, ${iIdx}, ${subIdx})" class="hover:text-rose-400 ml-0.5">×</button>
                                    </span>
                                `).join('')}
                            </div>
                        ` : ''}

                        <div class="flex items-center gap-2 pl-4">
                            <button type="button" onclick="promptAddSubItem(${sIdx}, ${iIdx}, this)" class="text-[10px] text-sky-400 hover:text-sky-300 font-medium flex items-center gap-1">
                                <i class="fa-solid fa-plus text-[9px]"></i>
                                <span>Add page / reference</span>
                            </button>
                        </div>
                    </div>
                `).join('')}

                <button type="button" onclick="addReportItem(${sIdx})" class="text-xs text-sky-400 hover:text-sky-300 font-medium flex items-center gap-1 pt-1">
                    <i class="fa-solid fa-plus text-[10px]"></i>
                    <span>Add test case / item</span>
                </button>
            </div>
        </div>
    `).join('');
};

window.addReportSection = function() {
    reportBuilderSections.push({
        title: `${reportBuilderSections.length + 1}. Tested and Fixed on Role:`,
        items: []
    });
    renderReportBuilderSections();
    syncReportFromBuilder();
};

window.removeReportSection = function(sIdx) {
    reportBuilderSections.splice(sIdx, 1);
    renderReportBuilderSections();
    syncReportFromBuilder();
};

window.addReportItem = function(sIdx) {
    if (!reportBuilderSections[sIdx]) return;
    reportBuilderSections[sIdx].items.push({
        code: `TC 0${reportBuilderSections[sIdx].items.length + 1}`,
        title: 'New test case description',
        done_percent: 100,
        issue_percent: 0,
        sub_items: []
    });
    renderReportBuilderSections();
    syncReportFromBuilder();
};

window.removeReportItem = function(sIdx, iIdx) {
    if (!reportBuilderSections[sIdx] || !reportBuilderSections[sIdx].items) return;
    reportBuilderSections[sIdx].items.splice(iIdx, 1);
    renderReportBuilderSections();
    syncReportFromBuilder();
};

/**
 * A small prompt box that opens next to the control that asked (not at the top of the screen like the browser's
 * prompt()): a title, one labelled text box per field, Cancel and OK. Enter or OK sends the texts in field order,
 * Escape / Cancel / a click outside closes it.
 *
 * @param {Element} anchor the control the box sits next to
 * @param {{title: string, fields: {label: string, placeholder?: string, value?: string, narrow?: boolean}[], onSubmit: function(string[]): void}} options
 */
const AxisPromptPopover = (() => {
    let pop = null;

    function close() {
        pop?.remove();
        pop = null;
    }

    function open(anchor, { title, fields, onSubmit }) {
        close();
        pop = document.createElement('form');
        pop.className = 'axis-team-pop axis-prompt-pop';
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-label', title);
        pop.innerHTML = `<div class="axis-prompt-pop__title">${escapeHtml(title)}</div>
            <div class="axis-prompt-pop__fields">${fields.map(field => `
                <label class="axis-prompt-pop__field${field.narrow ? ' axis-prompt-pop__field--narrow' : ''}">
                    <span class="axis-prompt-pop__label">${escapeHtml(field.label)}</span>
                    <input type="text" class="axis-input text-sm" autocomplete="off" placeholder="${escapeHtml(field.placeholder || '')}" value="${escapeHtml(field.value || '')}">
                </label>`).join('')}
            </div>
            <div class="axis-prompt-pop__actions">
                <button type="button" data-prompt-cancel class="btn-glass px-3 py-1.5 text-xs font-semibold">Cancel</button>
                <button type="submit" class="btn-primary-glass px-3.5 py-1.5 text-xs font-semibold">OK</button>
            </div>`;
        pop.addEventListener('submit', event => {
            event.preventDefault();
            const values = Array.from(pop.querySelectorAll('input')).map(input => input.value.trim());
            if (values.every(value => !value)) {
                pop.querySelector('input')?.focus();
                return;
            }
            close();
            onSubmit(values);
        });
        pop.querySelector('[data-prompt-cancel]').addEventListener('click', close);
        pop.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.stopPropagation();
                close();
            }
        });
        document.body.appendChild(pop);

        const rect = anchor.getBoundingClientRect();
        const margin = 10;
        const below = window.innerHeight - rect.bottom - margin;
        const openUp = below < pop.offsetHeight && rect.top > below;
        const top = openUp ? rect.top - 6 - pop.offsetHeight : rect.bottom + 6;
        pop.style.top = Math.max(margin, top) + 'px';
        pop.style.left = Math.max(margin, Math.min(rect.left, window.innerWidth - pop.offsetWidth - margin)) + 'px';
        pop.querySelector('input')?.focus();
    }

    document.addEventListener('pointerdown', event => {
        if (pop && !pop.contains(event.target)) close();
    }, true);
    window.addEventListener('resize', close);
    window.addEventListener('scroll', event => { if (pop && !pop.contains(event.target)) close(); }, true);

    return { open, close };
})();

/** "Add page / reference" in the report builder: the page code and the page name are separate boxes, next to the button. */
window.promptAddSubItem = function(sIdx, iIdx, anchor) {
    AxisPromptPopover.open(anchor, {
        title: 'Add page / reference',
        fields: [
            { label: 'Code', placeholder: 'P58', narrow: true },
            { label: 'Page name', placeholder: 'Team Sales Dashboard' },
        ],
        onSubmit: ([code, title]) => {
            const item = reportBuilderSections[sIdx]?.items[iIdx];
            if (!item) return;
            (item.sub_items = item.sub_items || []).push({ code, title });
            renderReportBuilderSections();
            syncReportFromBuilder();
        },
    });
};

window.removeReportSubItem = function(sIdx, iIdx, subIdx) {
    if (!reportBuilderSections[sIdx]?.items[iIdx]?.sub_items) return;
    reportBuilderSections[sIdx].items[iIdx].sub_items.splice(subIdx, 1);
    renderReportBuilderSections();
    syncReportFromBuilder();
};

window.syncReportFromBuilder = function() {
    const summaryEl = document.getElementById('rep-modal-summary');
    if (!summaryEl) return;

    const recipient = document.getElementById('rep-modal-recipient')?.value || 'Dear Bong and team';
    const type = document.getElementById('rep-modal-type')?.value || 'Weekly';
    const dFrom = document.getElementById('rep-modal-date-from')?.value;
    const dTo = document.getElementById('rep-modal-date-to')?.value;
    const moduleName = document.getElementById('rep-modal-module')?.value || 'Axis Sales';
    const hours = document.getElementById('rep-modal-hours')?.value || '30';

    let periodStr = '';
    if (dFrom && dTo) {
        periodStr = ` (${formatShortDate(dFrom)} – ${formatShortDate(dTo)} ${new Date().getFullYear()})`;
    } else {
        periodStr = ` (${new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })})`;
    }

    let out = `${recipient},\nHere is my ${type.toLowerCase()} report${periodStr}:\n\n`;
    out += `I Axis system - ${moduleName}\n`;

    reportBuilderSections.forEach(s => {
        out += `${s.title}\n`;
        (s.items || []).forEach(it => {
            const codePart = it.code ? `${it.code} — ` : '';
            out += `+ ${codePart}${it.title} : (${it.done_percent ?? 100}% | ${it.issue_percent ?? 0}%)\n`;
            (it.sub_items || []).forEach(sub => {
                const subCode = sub.code ? `${sub.code} · ` : '';
                out += `- ${subCode}${sub.title}\n`;
            });
        });
    });

    out += `\n🕔 Total time used: ${hours} hours\n\nThank you.`;
    summaryEl.value = out;
};

/**
 * Writes the structured percentages back into the pasted Telegram text.
 * Parsed items remember their source line; otherwise the first unused item
 * line with a matching code (or just the first unused item line) is used.
 * Only the percentage is rewritten so the original wording is preserved.
 */
window.syncReportRawTelegram = function() {
    const rawEl = document.getElementById('rep-telegram-paste-text');
    if (!rawEl || !rawEl.value.trim()) return;

    const lines = rawEl.value.split('\n');
    const itemLineIndexes = [];
    lines.forEach((line, index) => {
        if (line.trim().startsWith('+')) itemLineIndexes.push(index);
    });

    const usedIndexes = new Set();

    reportBuilderSections.forEach(section => {
        (section.items || []).forEach(item => {
            let lineIndex = -1;
            const code = (item.code || '').trim().toUpperCase();

            for (const index of itemLineIndexes) {
                if (usedIndexes.has(index)) continue;
                if (code && lines[index].toUpperCase().includes(code)) {
                    lineIndex = index;
                    break;
                }
            }

            if (lineIndex < 0) {
                const parsedLine = item.sourceLine;
                if (Number.isInteger(parsedLine) &&
                    parsedLine >= 0 && parsedLine < lines.length &&
                    lines[parsedLine].trim().startsWith('+') &&
                    !usedIndexes.has(parsedLine)) {
                    lineIndex = parsedLine;
                }
            }

            if (lineIndex < 0) {
                for (const index of itemLineIndexes) {
                    if (!usedIndexes.has(index)) {
                        lineIndex = index;
                        break;
                    }
                }
            }

            if (lineIndex < 0) return;
            usedIndexes.add(lineIndex);

            const percent = `(${item.done_percent}% | ${item.issue_percent}%)`;
            const percentPattern = /\(?\d+%\s*\|\s*\d+%\)?/;
            lines[lineIndex] = percentPattern.test(lines[lineIndex])
                ? lines[lineIndex].replace(percentPattern, percent)
                : `${lines[lineIndex].replace(/\s+$/, '')} : ${percent}`;
        });
    });

    rawEl.value = lines.join('\n');
};

/**
 * Keeps both Telegram outputs aligned with the structured builder so either
 * one can be copied or saved after a percentage edit.
 */
window.syncReportTelegramFields = function() {
    syncReportFromBuilder();

    const summaryEl = document.getElementById('rep-modal-summary');
    const rawEl = document.getElementById('rep-telegram-paste-text');
    if (rawEl && !rawEl.value.trim() && summaryEl) {
        rawEl.value = summaryEl.value;
        return;
    }

    syncReportRawTelegram();
};

/**
 * Updates a test case percentage for any role and reflects it in both the
 * raw Telegram message and the formatted Telegram summary.
 */
window.updateReportItemPercent = function(sIdx, iIdx, key, value) {
    const item = reportBuilderSections[sIdx]?.items?.[iIdx];
    if (!item) return;

    const numeric = Number(value);
    item[key] = Number.isFinite(numeric) ? Math.min(100, Math.max(0, numeric)) : 0;

    syncReportTelegramFields();
};

let summarySyncTimer = null;

/**
 * Keeps the structured builder and the raw Telegram message in step when the
 * formatted summary is edited by hand. Programmatic writes to the textarea do
 * not fire `input`, so this never loops back into the builder sync.
 */
window.syncBuilderFromFormattedSummary = function() {
    const summaryEl = document.getElementById('rep-modal-summary');
    if (!summaryEl) return;

    const text = summaryEl.value;
    const totalItems = parseReportSectionsFromText(text);
    renderReportBuilderSections();

    const rawEl = document.getElementById('rep-telegram-paste-text');
    if (rawEl && rawEl.value !== text) rawEl.value = text;

    const statusEl = document.getElementById('rep-parse-status');
    if (statusEl) {
        statusEl.innerHTML = `<span class="text-emerald-400 font-semibold"><i class="fa-solid fa-link mr-1"></i>Linked ${reportBuilderSections.length} roles, ${totalItems} test items from summary</span>`;
    }
};

window.handleFormattedSummaryChange = function() {
    clearTimeout(summarySyncTimer);
    summarySyncTimer = setTimeout(() => {
        summarySyncTimer = null;
        syncBuilderFromFormattedSummary();
    }, 200);
};

// =====================================================================
// REPORT PERSISTENCE & ACTIONS
// =====================================================================
/** Save the report, then post it to Telegram straight away. */
window.saveReportAndSendToTelegram = function(e) {
    handleSaveReport(e, true);
};

window.handleSaveReport = function(e, sendToTelegram = false) {
    e.preventDefault();
    AxisDrawer.submit('modal-report', async () => {
        if (summarySyncTimer !== null) {
            clearTimeout(summarySyncTimer);
            summarySyncTimer = null;
            syncBuilderFromFormattedSummary();
        }

        const id = document.getElementById('rep-modal-id')?.value;
        const existingReport = id ? ctoReports.find(r => r.id == id) : null;
        if (existingReport && existingReport.canEdit !== true) {
            showToast('You can only change your own reports.');
            return;
        }

        const payload = {
            report_type: document.getElementById('rep-modal-type').value,
            handler_name: document.getElementById('rep-modal-handler')?.value || undefined,
            recipient: document.getElementById('rep-modal-recipient').value.trim() || 'Dear Bong and team',
            module_name: document.getElementById('rep-modal-module').value,
            date_from: document.getElementById('rep-modal-date-from').value || null,
            date_to: document.getElementById('rep-modal-date-to').value || null,
            summary: document.getElementById('rep-modal-summary').value.trim(),
            content_json: reportBuilderSections.length > 0 ? { sections: reportBuilderSections } : null,
            blocker: document.getElementById('rep-modal-blocker').value.trim() || 'None',
            hours_logged: parseFloat(document.getElementById('rep-modal-hours').value) || 8
        };

        let savedId = id;
        if (id) {
            // Update existing
            const res = await AxisAPI.request(AxisAPI.url('reports.update', id), 'PATCH', payload);
            const idx = ctoReports.findIndex(r => r.id == id);
            if (idx !== -1) ctoReports[idx] = res.data;
            showToast('Report updated successfully');
        } else {
            // Create new
            const res = await AxisAPI.request(AxisAPI.url('reports.store'), 'POST', payload);
            ctoReports.unshift(res.data);
            savedId = res.data.id;
            showToast('Weekly report submitted!');
        }

        if (sendToTelegram) {
            try {
                await AxisAPI.request(AxisAPI.url('reports.telegram', savedId), 'POST');
                showToast('Report saved and sent to Telegram');
            } catch (err) {
                showToast(`Report saved, but not sent: ${err.message || 'Telegram failed.'}`);
            }
        }

        closeModal('modal-report');
        renderReportsPage();
        if (activePageId === 'module-details') renderModuleDetailsPage();
        updateDynamicHeader(activePageId);
    });
};

window.openReportDetail = function(id) {
    const report = ctoReports.find(r => r.id == id);
    if (!report) return;

    activeReportDetailId = id;

    const canEdit = report.canEdit === true;
    ['repview-edit-header', 'repview-delete-header', 'repview-edit-footer', 'repview-delete-footer'].forEach(buttonId => {
        const button = document.getElementById(buttonId);
        if (button) button.style.display = canEdit ? '' : 'none';
    });

    const sendButton = document.getElementById('repview-send-telegram');
    if (sendButton) sendButton.style.display = telegramConfigured && canEdit ? '' : 'none';

    const typeBadge = document.getElementById('repview-type-badge');
    if (typeBadge) {
        typeBadge.textContent = report.type;
        typeBadge.className = report.type === 'Weekly'
            ? 'px-2.5 py-1 rounded-md text-xs font-semibold bg-indigo-500/20 text-indigo-300 border border-indigo-400/30'
            : 'px-2.5 py-1 rounded-md text-xs font-semibold bg-sky-500/20 text-sky-300 border border-sky-400/30';
    }

    const modBadge = document.getElementById('repview-module-badge');
    if (modBadge) modBadge.textContent = report.module;

    const periodText = document.getElementById('repview-period-text');
    if (periodText) {
        periodText.textContent = (report.date_from && report.date_to)
            ? `${formatShortDate(report.date_from)} – ${formatShortDate(report.date_to)}`
            : (report.date || 'Today');
    }

    const hoursText = document.getElementById('repview-hours-text');
    if (hoursText) hoursText.textContent = `${report.hours}h`;

    const handlerText = document.getElementById('repview-handler-text');
    if (handlerText) handlerText.textContent = report.handler || 'Unknown';

    const blockersText = document.getElementById('repview-blockers-text');
    if (blockersText) blockersText.textContent = report.blocker || 'None';

    const rawTextEl = document.getElementById('repview-raw-text');
    if (rawTextEl) rawTextEl.textContent = report.summary || '';

    // Render structured sections
    const container = document.getElementById('repview-sections-container');
    if (container) {
        const sections = report.content_json?.sections || [];
        if (sections.length > 0) {
            container.innerHTML = sections.map((s, sIdx) => `
                <div class="p-4 rounded-xl bg-slate-950/70 border border-white/[0.08] space-y-3">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-lg bg-sky-500/20 text-sky-300 font-bold text-xs flex items-center justify-center">${sIdx + 1}</span>
                        <h3 class="text-xs font-bold text-white tracking-wide">${escapeHtml(s.title)}</h3>
                    </div>
                    <div class="space-y-2">
                        ${(s.items || []).map(it => `
                            <div class="p-3 rounded-lg bg-white/[0.02] border border-white/[0.05] space-y-2">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="flex items-start gap-2">
                                        ${it.code ? `<span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-sky-500/20 text-sky-300 border border-sky-400/30 whitespace-nowrap">${escapeHtml(it.code)}</span>` : ''}
                                        <div class="text-xs text-slate-200 font-medium leading-relaxed">${escapeHtml(it.title)}</div>
                                    </div>
                                    <span class="axis-report-percent px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-400/30 whitespace-nowrap">
                                        ${it.done_percent ?? 100}% | ${it.issue_percent ?? 0}%
                                    </span>
                                </div>
                                ${(it.sub_items || []).length > 0 ? `
                                    <div class="flex flex-wrap gap-1.5 pl-6 pt-1">
                                        ${(it.sub_items || []).map(sub => `
                                            <span class="axis-report-subitem inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-900 border border-white/[0.08] text-[11px] text-slate-300">
                                                <strong class="text-sky-300 font-mono">${escapeHtml(sub.code || '')}</strong>
                                                <span>${escapeHtml(sub.title || '')}</span>
                                            </span>
                                        `).join('')}
                                    </div>
                                ` : ''}
                            </div>
                        `).join('')}
                    </div>
                </div>
            `).join('');
        } else {
            container.innerHTML = `
                <div class="p-4 rounded-xl bg-slate-950/70 border border-white/[0.08] space-y-2">
                    <div class="text-xs font-semibold text-slate-400">Report Summary</div>
                    <div class="text-xs text-slate-200 whitespace-pre-wrap leading-relaxed">${escapeHtml(report.summary)}</div>
                </div>
            `;
        }
    }

    AxisDrawer.open('modal-report-view');
};

window.toggleRawTelegramPreview = function() {
    const rawEl = document.getElementById('repview-raw-text');
    const hintEl = document.getElementById('repview-raw-hint');
    const chevronEl = document.getElementById('repview-raw-chevron');
    if (!rawEl) return;
    const isHidden = rawEl.classList.contains('hidden');
    rawEl.classList.toggle('hidden', !isHidden);
    if (hintEl) hintEl.textContent = isHidden ? 'Hide text' : 'Show text';
    if (chevronEl) chevronEl.className = isHidden ? 'fa-solid fa-chevron-up text-[10px]' : 'fa-solid fa-chevron-down text-[10px]';
};

/** Post a report to the team's Telegram group. Asks first, because a message in the group cannot be taken back from here. */
let sendingReportToTelegram = false;
window.sendReportToTelegram = async function(id, e) {
    if (e) e.stopPropagation();
    const report = ctoReports.find(r => r.id == id);
    if (!report || sendingReportToTelegram) return;
    const confirmed = await AxisDrawer.confirm({
        title: 'Send to Telegram?',
        mode: 'assign',
        icon: 'fa-paper-plane',
        breadcrumb: 'Reports',
        message: `The ${report.type.toLowerCase()} report by ${report.handler || 'Unknown'} will be posted in the Telegram group.`,
        confirmLabel: 'Send',
    });
    if (!confirmed) return;
    sendingReportToTelegram = true;
    try {
        await AxisAPI.request(AxisAPI.url('reports.telegram', id), 'POST');
        showToast('Report sent to Telegram');
    } catch (err) {
        showToast(err.message || 'Could not send the report.');
    } finally {
        sendingReportToTelegram = false;
    }
};

window.sendActiveReportToTelegram = function() {
    if (activeReportDetailId) sendReportToTelegram(activeReportDetailId);
};

window.copyActiveReportTelegram = function() {
    if (!activeReportDetailId) return;
    copyReportTelegramById(activeReportDetailId);
};

window.copyReportTelegramById = function(id, e) {
    if (e) e.stopPropagation();
    const report = ctoReports.find(r => r.id == id);
    if (!report) return;

    const text = report.summary || '';
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => {
            showToast('Copied Telegram report to clipboard!');
        }).catch(() => fallbackCopy(text));
    } else {
        fallbackCopy(text);
    }
};

function fallbackCopy(text, message = 'Copied Telegram report to clipboard!') {
    const ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    try {
        document.execCommand('copy');
        showToast(message);
    } catch (e) {
        showToast('Failed to copy');
    }
    document.body.removeChild(ta);
}

window.copyReportDrawerTelegram = function() {
    const summary = document.getElementById('rep-modal-summary')?.value || '';
    if (!summary.trim()) {
        showToast('No report text to copy');
        return;
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(summary).then(() => {
            showToast('Copied Telegram report to clipboard!');
        }).catch(() => fallbackCopy(summary));
    } else {
        fallbackCopy(summary);
    }
};

window.editActiveReport = function() {
    if (!activeReportDetailId) return;
    closeModal('modal-report-view');
    editReportById(activeReportDetailId);
};

window.editReportById = function(id, e) {
    if (e) e.stopPropagation();
    const report = ctoReports.find(r => r.id == id);
    if (!report || report.canEdit !== true) return;

    const idInput = document.getElementById('rep-modal-id');
    if (idInput) idInput.value = report.id;

    AxisDrawer.configure('modal-report', {
        title: 'Edit report',
        breadcrumb: 'Reports',
        description: 'Update structured test cases, hours or notes.',
        submitLabel: 'Save changes'
    });

    lockReportDrawerType(report.type === 'Daily' ? 'Daily' : 'Weekly');

    const handlerEl = document.getElementById('rep-modal-handler');
    if (handlerEl && report.handler) handlerEl.value = report.handler;

    const recEl = document.getElementById('rep-modal-recipient');
    if (recEl) recEl.value = report.recipient || 'Dear Bong and team';

    const modEl = document.getElementById('rep-modal-module');
    if (modEl) modEl.value = report.module;

    const hoursEl = document.getElementById('rep-modal-hours');
    if (hoursEl) hoursEl.value = report.hours;

    const blockerEl = document.getElementById('rep-modal-blocker');
    if (blockerEl) blockerEl.value = report.blocker || 'None';

    const fromInput = document.getElementById('rep-modal-date-from');
    if (fromInput) fromInput.value = report.date_from || '';

    const toInput = document.getElementById('rep-modal-date-to');
    if (toInput) toInput.value = report.date_to || '';
    refreshReportDateRange();

    const summaryText = document.getElementById('rep-modal-summary');
    if (summaryText) summaryText.value = report.summary || '';

    const pasteText = document.getElementById('rep-telegram-paste-text');
    if (pasteText) pasteText.value = report.summary || '';

    reportBuilderSections = report.content_json?.sections || [];
    renderReportBuilderSections();

    setReportDrawerMode('builder');
    document.getElementById('rep-save-send')?.classList.toggle('hidden', !telegramConfigured);
    AxisDrawer.open('modal-report');
};

window.deleteActiveReport = function() {
    if (!activeReportDetailId) return;
    deleteReportById(activeReportDetailId);
};

window.deleteReportById = async function(id, e) {
    if (e) e.stopPropagation();
    const report = ctoReports.find(r => r.id == id);
    if (!report || report.canEdit !== true) return;

    const confirmed = await AxisDrawer.confirm({
        title: 'Delete this report?',
        breadcrumb: 'Reports',
        message: `${report.type} report for ${report.module} by ${report.handler}`,
        confirmLabel: 'Delete report'
    });
    if (!confirmed) return;

    try {
        await AxisAPI.request(AxisAPI.url('reports.destroy', id), 'DELETE');
        ctoReports = ctoReports.filter(r => r.id != id);
        if (activeReportDetailId == id) {
            closeModal('modal-report-view');
        }
        renderReportsPage();
        if (activePageId === 'module-details') renderModuleDetailsPage();
        updateDynamicHeader(activePageId);
        showToast('Report deleted');
    } catch (err) {
        AxisAPI.fail(err);
    }
};

// =====================================================================
// PAGE 6: TEAM & LOGIN MANAGEMENT
// =====================================================================
function directoryOptions(items, selectedId, includeNone = false) {
    const none = includeNone
        ? `<option value=""${selectedId == null ? ' selected' : ''}>No department</option>`
        : '';
    const selected = Number(selectedId);

    return none + items.map(item => {
        const isSelected = Number(item.id) === selected;
        const disabled = item.isActive === false && !isSelected ? ' disabled' : '';

        return `<option value="${item.id}"${isSelected ? ' selected' : ''}${disabled}>${escapeHtml(item.name)}</option>`;
    }).join('');
}

function renderTeamDirectory() {
    const departmentsBody = document.getElementById('departments-tbody');
    if (departmentsBody) {
        departmentsBody.innerHTML = departments.length
            ? departments.map(department => `
                <tr>
                    <td class="py-3 px-3">
                        <div class="text-sm font-semibold text-white">${escapeHtml(department.name)}${department.isActive === false ? '<span class="ml-2 text-xs font-normal text-slate-500">Inactive</span>' : ''}</div>
                        ${department.description ? `<div class="text-xs text-slate-500">${escapeHtml(department.description)}</div>` : ''}
                    </td>
                    <td class="py-3 px-3 text-center text-xs text-slate-300">${department.memberCount ?? 0}</td>
                    ${canManageTeam ? `
                    <td class="py-3 px-3 text-right whitespace-nowrap">
                        <div class="flex items-center justify-end gap-1">
                        <button type="button" onclick="openDepartmentEdit(${department.id})" class="p-1.5 rounded-lg text-amber-400 hover:text-amber-200 text-xs transition-colors" title="Edit department" aria-label="Edit ${escapeHtml(department.name)}">
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                        </button>
                        <button type="button" onclick="deleteDepartment(${department.id})" class="p-1.5 rounded-lg text-rose-400 hover:text-rose-200 text-xs transition-colors" title="Remove department" aria-label="Remove ${escapeHtml(department.name)}">
                            <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                        </button>
                    </div>
                    </td>` : ''}
                </tr>
            `).join('')
            : workspaceRow(canManageTeam ? 3 : 2, 'No departments have been added yet.');
    }

    const positionsBody = document.getElementById('positions-tbody');
    if (positionsBody) {
        positionsBody.innerHTML = positions.length
            ? positions.map(position => `
                <tr>
                    <td class="py-3 px-3">
                        <div class="text-sm font-semibold text-white">${escapeHtml(position.name)}${position.isActive === false ? '<span class="ml-2 text-xs font-normal text-slate-500">Inactive</span>' : ''}</div>
                        ${position.description ? `<div class="text-xs text-slate-500">${escapeHtml(position.description)}</div>` : ''}
                    </td>
                    <td class="py-3 px-3 text-center text-xs text-slate-300">${position.memberCount ?? 0}</td>
                    ${canManageTeam ? `
                    <td class="py-3 px-3 text-right whitespace-nowrap">
                        <div class="flex items-center justify-end gap-1">
                        <button type="button" onclick="openPositionEdit(${position.id})" class="p-1.5 rounded-lg text-amber-400 hover:text-amber-200 text-xs transition-colors" title="Edit position" aria-label="Edit ${escapeHtml(position.name)}">
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                        </button>
                        <button type="button" onclick="deletePosition(${position.id})" class="p-1.5 rounded-lg text-rose-400 hover:text-rose-200 text-xs transition-colors" title="Remove position" aria-label="Remove ${escapeHtml(position.name)}">
                            <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                        </button>
                    </div>
                    </td>` : ''}
                </tr>
            `).join('')
            : workspaceRow(canManageTeam ? 3 : 2, 'No positions have been added yet.');
    }

    const createDepartmentSelect = document.getElementById('tm-dept-input');
    if (createDepartmentSelect) createDepartmentSelect.innerHTML = directoryOptions(departments, null, true);

    const editDepartmentSelect = document.getElementById('tm-edit-dept');
    if (editDepartmentSelect) editDepartmentSelect.innerHTML = directoryOptions(departments, null, true);

    const createPositionSelect = document.getElementById('tm-position-input');
    if (createPositionSelect) createPositionSelect.innerHTML = directoryOptions(positions, null);

    const editPositionSelect = document.getElementById('tm-edit-position');
    if (editPositionSelect) editPositionSelect.innerHTML = directoryOptions(positions, null);
}

window.renderTeamTable = function() {
    renderTeamDirectory();

    const tbody = document.getElementById('team-tbody');
    if (!tbody) return;

    const visibleMembers = teamTableExpanded ? teamMembers : teamMembers.slice(0, TEAM_PREVIEW_LIMIT);
    tbody.innerHTML = visibleMembers.map((m, i) => `
        <tr ${canManageTeam && currentUser?.id !== m.id ? `data-select-id="${m.id}"` : ''}>
            <td class="py-3.5 px-3 text-center font-mono text-slate-400">${i + 1}</td>
            <td class="py-3.5 px-3">
                <div class="font-medium text-white whitespace-nowrap">
                    ${escapeHtml(m.name)}
                    ${currentUser?.id === m.id ? '<span class="ml-1.5 text-xs font-normal text-sky-300">(You)</span>' : ''}
                </div>
                ${m.title ? `<div class="text-xs text-slate-500 mt-0.5">${escapeHtml(m.title)}</div>` : ''}
                <div class="mt-1">${presenceMarkup(m)}</div>
            </td>
            <td class="py-3.5 px-3 text-slate-300">${m.departmentName || m.department ? escapeHtml(m.departmentName || m.department) : '<span class="text-slate-500">—</span>'}</td>
            <td class="py-3.5 px-3">
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border ${m.position === 'leader' ? 'bg-sky-500/15 text-sky-200 border-sky-400/30' : 'bg-white/5 text-slate-300 border-white/10'}">${escapeHtml(m.positionName || (m.position === 'leader' ? 'Leader' : 'Developer'))}</span>
            </td>
            <td class="py-3.5 px-3 text-xs text-slate-400">
                <div class="max-w-[220px] truncate" title="${escapeHtml(m.description || '')}">${m.description ? escapeHtml(m.description) : '<span class="text-slate-500">—</span>'}</div>
            </td>
            <td class="py-3.5 px-3 font-mono text-slate-400">
                ${m.email ? emailDisplayHtml(m) : '<span class="text-slate-500">—</span>'}
                ${canManageTeam ? `
                <div class="mt-0.5 font-sans text-[11px] ${!m.hasAccount ? 'text-slate-500' : m.active ? 'text-emerald-300' : 'text-amber-300'}">
                    ${!m.hasAccount ? 'No login' : m.active ? 'Can sign in' : 'Login locked'}
                </div>` : ''}
            </td>
            <td class="py-3.5 px-3 text-center">
                <div class="flex justify-center">
                    ${canManageTeam ? `
                    <button type="button" onclick="toggleEmployeeStatus(${m.id})" title="${m.status === 'inactive' ? 'Mark as active' : 'Mark as inactive'}"
                        class="px-2.5 py-0.5 rounded-full text-xs font-semibold border ${m.status === 'inactive' ? 'bg-white/5 text-slate-400 border-white/10' : 'bg-emerald-500/15 text-emerald-300 border-emerald-400/30'}">
                        ${m.status === 'inactive' ? 'Inactive' : 'Active'}
                    </button>` : `
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border ${m.status === 'inactive' ? 'bg-white/5 text-slate-400 border-white/10' : 'bg-emerald-500/15 text-emerald-300 border-emerald-400/30'}">
                        ${m.status === 'inactive' ? 'Inactive' : 'Active'}
                    </span>`}
                </div>
                ${m.pendingInvite ? '<div class="mt-1.5 flex justify-center"><span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-amber-500/15 text-amber-300 border-amber-400/30" title="Has not set a password yet">Pending Invite</span></div>' : ''}
            </td>
            <td class="py-3.5 px-3 text-center whitespace-nowrap">
                <div class="flex items-center justify-center gap-1">
                <button type="button" onclick="openTeamMemberDetails(${m.id})" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-200 text-xs transition-colors"
                    title="View details" aria-label="View details for ${escapeHtml(m.name)}">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i>
                </button>
                ${canManageTeam && m.pendingInvite ? `
                <button type="button" onclick="resendTeamInvitation(${m.id})" class="p-1.5 rounded-lg text-sky-300 hover:text-sky-100 text-xs transition-colors"
                    title="Resend invite" aria-label="Resend invite to ${escapeHtml(m.name)}">
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                </button>` : ''}
                ${canManageTeam ? `
                <button type="button" onclick="openTeamMemberEdit(${m.id})" class="p-1.5 rounded-lg text-amber-400 hover:text-amber-200 text-xs transition-colors"
                    title="Edit member" aria-label="Edit ${escapeHtml(m.name)}">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                </button>
                ${currentUser?.id !== m.id ? `
                <button type="button" onclick="deleteTeamMember(${m.id})" class="p-1.5 rounded-lg text-rose-400 hover:text-rose-200 text-xs transition-colors"
                    title="Remove member" aria-label="Remove ${escapeHtml(m.name)}">
                    <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                </button>` : ''}` : ''}
                </div>
            </td>
        </tr>
    `).join('') + (teamMembers.length > TEAM_PREVIEW_LIMIT ? `
        <tr onclick="toggleTeamTable()" class="cursor-pointer transition-colors hover:bg-white/[0.03]">
            <td colspan="8" class="py-3 px-3 text-center">
                <button type="button" class="text-xs font-medium text-sky-300 hover:text-sky-200">${teamTableExpanded ? 'Show fewer' : `View all ${teamMembers.length} members`}</button>
            </td>
        </tr>` : '');

};

let teamTableExpanded = false;

window.toggleTeamTable = function() {
    toggleListRows('team-tbody', teamTableExpanded, value => { teamTableExpanded = value; }, renderTeamTable);
};

let viewingTeamMemberId = null;

/** Open a person's photo at full size from the details drawer. */
window.openTeamMemberPhoto = function(url, name) {
    const image = document.getElementById('team-photo-large');
    if (!image) return;
    image.src = url;
    image.alt = `${name}'s profile photo`;
    openModal('modal-team-photo');
};

window.openTeamMemberDetails = function(id) {
    const m = teamMembers.find(x => x.id === id);
    if (!m) return;
    viewingTeamMemberId = id;
    const d = document.getElementById('drawer-team-member-view');
    const set = (key, value) => { const el = d.querySelector(`[data-member-view="${key}"]`); if (el) el.textContent = value; };
    const tasks = projects.flatMap(p => p.tasks || []).filter(t => t.employeeId === id);

    // A job title is sometimes an email address typed in by mistake: show it masked like any other email.
    const jobTitle = m.title && m.title.includes('@') ? (isOwnAccount(m) ? m.title : maskEmail(m.title)) : m.title;

    set('name', m.name);
    const avatar = d.querySelector('[data-member-view="initials"]');
    if (avatar) {
        avatar.textContent = '';
        if (m.avatarUrl) {
            const photo = document.createElement('img');
            photo.src = m.avatarUrl;
            photo.alt = '';
            avatar.appendChild(photo);
            avatar.classList.add('is-clickable');
            avatar.setAttribute('role', 'button');
            avatar.setAttribute('tabindex', '0');
            avatar.setAttribute('aria-label', `View ${m.name}'s profile photo`);
            avatar.removeAttribute('aria-hidden');
            avatar.title = 'Click to view the photo';
            avatar.onclick = () => openTeamMemberPhoto(m.avatarUrl, m.name);
            avatar.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openTeamMemberPhoto(m.avatarUrl, m.name); } };
        } else {
            avatar.textContent = m.initials || initialsOf(m.name);
            avatar.classList.remove('is-clickable');
            ['role', 'tabindex', 'aria-label', 'title'].forEach(attribute => avatar.removeAttribute(attribute));
            avatar.setAttribute('aria-hidden', 'true');
            avatar.onclick = null;
            avatar.onkeydown = null;
        }
    }
    set('title', jobTitle || '—');
    set('department', m.departmentName || m.department || '—');
    set('position', m.positionName || (m.position === 'leader' ? 'Leader' : 'Developer'));
    set('status', m.status === 'inactive' ? 'Inactive' : 'Active');
    d.querySelector('[data-member-view="status"]')?.setAttribute('data-state', m.status === 'inactive' ? 'inactive' : 'active');
    set('presence', m.presence?.label || 'Offline');
    d.querySelector('.axis-person__presence')?.setAttribute('data-state', m.presence?.state || 'offline');
    set('description', m.description || '—');
    set('email', m.email ? (isOwnAccount(m) ? m.email : maskEmail(m.email)) : '—');
    set('access', !m.hasAccount ? 'No login' : m.active ? 'Can sign in' : 'Login locked');
    set('open', String(tasks.filter(t => t.status !== 'Finished').length));
    set('finished', String(tasks.filter(t => t.status === 'Finished').length));

    AxisDrawer.open('drawer-team-member-view', { title: m.name, description: [m.positionName || (m.position === 'leader' ? 'Leader' : 'Developer'), m.departmentName || m.department].filter(Boolean).join(' · ') });
};

window.openTeamMemberEditFromView = function() {
    const id = viewingTeamMemberId;
    AxisDrawer.close('drawer-team-member-view');
    if (id !== null) openTeamMemberEdit(id);
};

let editingTeamMemberId = null;

window.openTeamMemberEdit = function(id) {
    const m = teamMembers.find(x => x.id === id);
    if (!m) return;
    editingTeamMemberId = id;
    document.getElementById('tm-edit-dept').value = m.departmentId ?? '';
    document.getElementById('tm-edit-position').value = m.positionId ?? '';
    document.getElementById('tm-edit-status').value = m.status || 'active';
    document.getElementById('tm-edit-desc').value = m.description || '';
    AxisDrawer.open('drawer-team-member-edit', { title: `Edit ${m.name}` });
};

window.handleUpdateTeamMember = function(e) {
    e.preventDefault();
    const m = teamMembers.find(x => x.id === editingTeamMemberId);
    if (!m) return;
    AxisDrawer.submit('drawer-team-member-edit', async () => {
        const id = await AxisAPI.idOf(m);
        const res = await AxisAPI.request(AxisAPI.url('team.update', id), 'PATCH', {
            department_id: Number(document.getElementById('tm-edit-dept').value) || null,
            position_id: Number(document.getElementById('tm-edit-position').value) || null,
            status: document.getElementById('tm-edit-status').value,
            description: document.getElementById('tm-edit-desc').value.trim() || null
        });
        Object.assign(m, res.data);
        closeModal('drawer-team-member-edit');
        renderTeamTable();
        showToast(`Saved ${m.name}`);
    });
};

/** Switch an employee between active and inactive (inactive people can't be given new tasks). */
window.toggleEmployeeStatus = function(id) {
    const m = teamMembers.find(x => x.id === id);
    if (!m) return;
    const previous = m.status;
    m.status = previous === 'inactive' ? 'active' : 'inactive';
    renderTeamTable();
    showToast(`${m.name} is now ${m.status}`);

    AxisAPI.idOf(m)
        .then(realId => AxisAPI.request(AxisAPI.url('team.update', realId), 'PATCH', { status: m.status }))
        .then(res => { m.status = res.data.status; renderTeamTable(); })
        .catch(err => AxisAPI.fail(err, () => { m.status = previous; renderTeamTable(); }));
};

window.toggleMemberLoginStatus = function(id) {
    const m = teamMembers.find(x => x.id === id);
    if (m) {
        m.active = !m.active;
        renderTeamTable();
        showToast(`${m.name} ${m.active ? 'can sign in again' : 'can no longer sign in'}`);

        AxisAPI.idOf(m)
            .then(realId => AxisAPI.request(AxisAPI.url('team.toggle-login', realId), 'PATCH'))
            .then(res => { m.active = res.data.active; renderTeamTable(); })
            .catch(err => AxisAPI.fail(err, () => { m.active = !m.active; renderTeamTable(); }));
    }
};

window.handleSaveTeamMember = function(e) {
    e.preventDefault();
    AxisDrawer.submit('modal-team-member', async () => {
        const res = await AxisAPI.request(AxisAPI.url('team.store'), 'POST', {
            name: document.getElementById('tm-name-input').value.trim(),
            job_title: document.getElementById('tm-pos-input').value.trim(),
            department_id: Number(document.getElementById('tm-dept-input').value) || null,
            position_id: Number(document.getElementById('tm-position-input').value) || null,
            status: document.getElementById('tm-status-input').value,
            description: document.getElementById('tm-desc-input').value.trim() || null,
            email: document.getElementById('tm-email-input').value.trim()
        });
        teamMembers.push(res.data);
        if (!HANDLERS.includes(res.data.name)) HANDLERS.push(res.data.name);
        ['tm-name-input', 'tm-pos-input', 'tm-dept-input', 'tm-desc-input', 'tm-email-input'].forEach(id => { document.getElementById(id).value = ''; });
        closeModal('modal-team-member');
        renderTeamTable();
        renderDashboard();
        updateDynamicHeader(activePageId);
        showToast(res.meta?.inviteSent === false
            ? `Added ${res.data.name}, but the invitation email could not be sent. Use Resend invite.`
            : `Invitation email sent to ${res.data.email}`);
    });
};

/** Send the invitation email again to a member who has not set a password yet. */
window.resendTeamInvitation = async function(id) {
    const m = teamMembers.find(x => x.id === id);
    if (!m) return;
    try {
        const res = await AxisAPI.request(AxisAPI.url('team.invitation', m.id), 'POST');
        showToast(res.data.message);
    } catch (err) {
        console.error('[AxisAPI]', err);
        const tooSoon = err.status === 429 || /too many/i.test(err.message || '');
        showToast(tooSoon ? 'An invitation was just sent. Please wait a minute before resending.' : `Couldn't resend the invitation: ${err.message || 'network error'}`, 'error');
    }
};

// ---------------------------------------------------------------------
// Department and position directory CRUD
// ---------------------------------------------------------------------
let editingDepartmentId = null;
let editingPositionId = null;

window.handleCreateDepartment = async function(e) {
    e.preventDefault();
    const form = e.target;

    try {
        const res = await AxisAPI.request(AxisAPI.url('departments.store'), 'POST', {
            name: document.getElementById('new-department-name').value.trim(),
            description: document.getElementById('new-department-description').value.trim() || null
        });
        departments.push(res.data);
        departments.sort((a, b) => a.name.localeCompare(b.name));
        form.reset();
        closeModal('modal-department-create');
        renderTeamTable();
        showToast(`Added ${res.data.name}`);
    } catch (error) {
        AxisAPI.fail(error);
    }
};

window.openDepartmentEdit = function(id) {
    const department = departments.find(item => item.id === id);
    if (!department) return;

    editingDepartmentId = id;
    document.getElementById('dept-edit-name').value = department.name || '';
    document.getElementById('dept-edit-description').value = department.description || '';
    document.getElementById('dept-edit-active').checked = department.isActive !== false;
    AxisDrawer.open('drawer-department-edit', { title: `Edit ${department.name}` });
};

window.handleUpdateDepartment = function(e) {
    e.preventDefault();
    const index = departments.findIndex(item => item.id === editingDepartmentId);
    if (index === -1) return;

    AxisDrawer.submit('drawer-department-edit', async () => {
        const res = await AxisAPI.request(AxisAPI.url('departments.update', editingDepartmentId), 'PATCH', {
            name: document.getElementById('dept-edit-name').value.trim(),
            description: document.getElementById('dept-edit-description').value.trim() || null,
            is_active: document.getElementById('dept-edit-active').checked
        });
        departments[index] = res.data;
        departments.sort((a, b) => a.name.localeCompare(b.name));
        closeModal('drawer-department-edit');
        renderTeamTable();
        showToast(`Saved ${res.data.name}`);
    });
};

window.deleteDepartment = async function(id) {
    const department = departments.find(item => item.id === id);
    if (!department) return;

    if (department.memberCount > 0) {
        showToast('Move or unlink this department\'s team members before deleting it.');
        return;
    }

    if (!window.confirm(`Delete ${department.name}?`)) return;

    try {
        await AxisAPI.request(AxisAPI.url('departments.destroy', id), 'DELETE');
        departments = departments.filter(item => item.id !== id);
        renderTeamTable();
        showToast(`Deleted ${department.name}`);
    } catch (error) {
        AxisAPI.fail(error, 'Could not delete the department.');
    }
};

window.handleCreatePosition = async function(e) {
    e.preventDefault();
    const form = e.target;

    try {
        const res = await AxisAPI.request(AxisAPI.url('positions.store'), 'POST', {
            name: document.getElementById('new-position-name').value.trim(),
            description: document.getElementById('new-position-description').value.trim() || null,
            is_leader: document.getElementById('new-position-leader').checked
        });
        positions.push(res.data);
        form.reset();
        closeModal('modal-position-create');
        renderTeamTable();
        showToast(`Added ${res.data.name}`);
    } catch (error) {
        AxisAPI.fail(error);
    }
};

window.openPositionEdit = function(id) {
    const position = positions.find(item => item.id === id);
    if (!position) return;

    editingPositionId = id;
    document.getElementById('position-edit-name').value = position.name || '';
    document.getElementById('position-edit-description').value = position.description || '';
    document.getElementById('position-edit-leader').checked = position.isLeader === true;
    document.getElementById('position-edit-active').checked = position.isActive !== false;
    AxisDrawer.open('drawer-position-edit', { title: `Edit ${position.name}` });
};

window.handleUpdatePosition = function(e) {
    e.preventDefault();
    const index = positions.findIndex(item => item.id === editingPositionId);
    if (index === -1) return;

    AxisDrawer.submit('drawer-position-edit', async () => {
        const res = await AxisAPI.request(AxisAPI.url('positions.update', editingPositionId), 'PATCH', {
            name: document.getElementById('position-edit-name').value.trim(),
            description: document.getElementById('position-edit-description').value.trim() || null,
            is_leader: document.getElementById('position-edit-leader').checked,
            is_active: document.getElementById('position-edit-active').checked
        });
        positions[index] = res.data;
        closeModal('drawer-position-edit');
        renderTeamTable();
        showToast(`Saved ${res.data.name}`);
    });
};

window.deletePosition = async function(id) {
    const position = positions.find(item => item.id === id);
    if (!position) return;

    if (position.memberCount > 0) {
        showToast('Move or unlink this position\'s team members before deleting it.');
        return;
    }

    if (!window.confirm(`Delete ${position.name}?`)) return;

    try {
        await AxisAPI.request(AxisAPI.url('positions.destroy', id), 'DELETE');
        positions = positions.filter(item => item.id !== id);
        renderTeamTable();
        showToast(`Deleted ${position.name}`);
    } catch (error) {
        AxisAPI.fail(error, 'Could not delete the position.');
    }
};

// ---------------------------------------------------------------------
// Remove a member and keep directory counts in sync
// ---------------------------------------------------------------------
function adjustDirectoryCount(items, id, delta) {
    const item = items.find(entry => entry.id === id);
    if (item) item.memberCount = Math.max(0, (item.memberCount ?? 0) + delta);
}

window.deleteTeamMember = async function(id) {
    const member = teamMembers.find(item => item.id === id);
    if (!member) return;

    if (!window.confirm(`Remove ${member.name} from the team?`)) return;

    try {
        const res = await AxisAPI.request(AxisAPI.url('team.destroy', id), 'DELETE');
        adjustDirectoryCount(departments, res.data.departmentId, -1);
        adjustDirectoryCount(positions, res.data.positionId, -1);
        teamMembers = teamMembers.filter(item => item.id !== id);
        const handlerIndex = HANDLERS.indexOf(member.name);
        if (handlerIndex !== -1) HANDLERS.splice(handlerIndex, 1);
        renderTeamTable();
        showToast(res.data.message);
    } catch (error) {
        AxisAPI.fail(error);
    }
};

// ---------------------------------------------------------------------
// Secure password setup / reset — the password is never returned or shown
// ---------------------------------------------------------------------
let passwordMemberId = null;

window.openTeamMemberPasswordReset = function(id, needsEmail = false) {
    const member = teamMembers.find(item => item.id === id);
    if (!member) return;

    passwordMemberId = id;
    document.getElementById('tm-login-email-field').classList.toggle('hidden', !needsEmail);
    document.getElementById('tm-login-email').value = member.email || '';
    document.getElementById('tm-login-password').value = '';
    document.getElementById('tm-login-password-confirmation').value = '';
    AxisDrawer.open('drawer-team-member-password', {
        title: needsEmail ? `Set up ${member.name}'s login` : `Reset ${member.name}'s password`
    });
};

window.handleResetTeamMemberPassword = function(e) {
    e.preventDefault();
    const member = teamMembers.find(item => item.id === passwordMemberId);
    if (!member) return;

    AxisDrawer.submit('drawer-team-member-password', async () => {
        const payload = {
            password: document.getElementById('tm-login-password').value,
            password_confirmation: document.getElementById('tm-login-password-confirmation').value
        };
        const emailField = document.getElementById('tm-login-email-field');

        if (!emailField.classList.contains('hidden')) {
            payload.email = document.getElementById('tm-login-email').value.trim();
        }

        const res = await AxisAPI.request(AxisAPI.url('team.password', member.id), 'PATCH', payload);
        member.email = res.data.username;
        member.username = res.data.username;
        member.hasAccount = true;
        member.active = res.data.active;
        closeModal('drawer-team-member-password');
        renderTeamTable();
        showToast(res.data.message);
    });
};

// =====================================================================
// MODALS
// =====================================================================
window.openModal = function(id) {
    const el = document.getElementById(id);
    if (!el) return;
    if (id === 'drawer-main-task-create') {
        const range = document.getElementById('add-main-task-schedule');
        if (range) syncDateRangeField(range);
    }
    if (id === 'modal-add-project') {
        // The lead starts as the signed-in member (when they can lead), and the date label follows the reset inputs.
        const lead = document.getElementById('add-proj-manager');
        if (lead && [...lead.options].some(o => o.value === currentUser.name)) lead.value = currentUser.name;
        const range = document.getElementById('add-proj-schedule');
        if (range) syncDateRangeField(range);
    }
    if (id === 'modal-create-task') {
        syncNewTaskModuleSelect();
        // Members can only create tasks for themselves.
        const newHandler = document.getElementById('new-task-handler');
        if (newHandler) {
            if (!canEditTaskList && AXIS_BOOT.currentUserId) newHandler.value = String(AXIS_BOOT.currentUserId);
            newHandler.disabled = !canEditTaskList;
        }
        duplicateSourceTaskId = null; // a plain "New task" is not a duplicate; duplicateTask sets it after opening
    }
    // Universal drawers manage their own transitions, focus, scroll lock and validation reset
    if (el.hasAttribute('data-axis-drawer')) {
        AxisDrawer.open(el);
        return;
    }
    el.classList.remove('hidden');
    el.classList.add('flex');
    // Centered modals scroll internally. Always start a fresh add/edit form at the top.
    el.querySelectorAll('.axis-modal, .axis-modal__body, [data-modal-body]').forEach(scroller => {
        scroller.scrollTop = 0;
        scroller.scrollLeft = 0;
    });
    el.querySelector('[data-autofocus]')?.focus();
};

window.closeModal = function(id) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.hasAttribute('data-axis-drawer')) {
        AxisDrawer.close(el);
        return;
    }
    if (el.classList.contains('hidden')) return;
    el.classList.add('hidden');
    el.classList.remove('flex');
};

/** Wording that means something went wrong, so older calls that pass only a message still get the error look. */
const TOAST_ERROR_PATTERN = /^(could not|couldn't|can't|cannot|unable|failed|not sent|save the plan first|enter |choose |you (do not|don't|can only)|telegram|no report text|something went wrong)|\b(failed|not saved|never saved|not set up|permission)\b/i;

/**
 * Show a short message at the bottom right. `type` is 'success' (default look), 'info' or 'error';
 * when it is left out, failure wording is recognised and shown as an error. Errors stay a little longer.
 */
window.showToast = function(msg, type) {
    const box = document.getElementById('toast-container');
    if (!box || !msg) return;
    const kind = type || (TOAST_ERROR_PATTERN.test(String(msg)) ? 'error' : 'success');
    // The same message already on screen is not stacked again (e.g. two quick edits).
    if ([...box.children].some(child => child.dataset.toastMessage === msg && child.style.opacity !== '0')) return;
    // Keep the stack short: the oldest goes first.
    while (box.children.length >= 4) box.firstElementChild.remove();

    const look = {
        success: ['text-sky-200 border-sky-400/35', 'bg-emerald-400'],
        info: ['text-sky-200 border-sky-400/35', 'bg-sky-400'],
        error: ['text-rose-200 border-rose-400/45', 'bg-rose-400'],
    }[kind] || ['text-sky-200 border-sky-400/35', 'bg-emerald-400'];

    const el = document.createElement('div');
    el.dataset.toastMessage = msg;
    el.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    el.className = `ent-card px-3.5 py-2 text-xs font-medium ${look[0]} border shadow-xl flex items-center gap-2 pointer-events-auto`;
    el.innerHTML = `<span class="w-2 h-2 shrink-0 rounded-full ${look[1]}"></span><span>${escapeHtml(msg)}</span>`;
    box.appendChild(el);
    setTimeout(() => {
        el.style.opacity = '0';
        el.style.transition = 'opacity 0.25s ease';
        setTimeout(() => el.remove(), 260);
    }, kind === 'error' ? 5000 : 2600);
};

window.exportProjectsCSV = function() {
    const rows = [
        ['Code', 'Product Name', 'Product Domain', 'Manager', 'Deadline', 'Status', 'Completion %']
    ];
    projects.forEach(p => {
        rows.push([
            p.code,
            `"${p.name}"`,
            `"${p.product}"`,
            `"${p.manager}"`,
            p.deadline,
            p.status,
            computeProjectCompletion(p) + '%'
        ]);
    });
    const csv = rows.map(r => r.join(',')).join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'Axis_Suite_Projects_Export.csv';
    a.click();
    URL.revokeObjectURL(url);
    showToast('Downloaded the project list');
};

// =====================================================================
// SALES WORKSPACE ACCESS PAGES — roles, queues, sharing and P18
// =====================================================================
let recordShareRecords = null;
let recordShareUsers = null;

function workspaceRow(colspan, message, loading = false) {
    return `<tr><td colspan="${colspan}" class="px-3 py-8 text-center text-xs ${loading ? 'text-slate-400' : 'text-slate-500'}">${escapeHtml(message)}</td></tr>`;
}

function workspacePermissionLabel(key) {
    return AXIS_BOOT.permissionLabels?.[key] || key;
}

function workspaceReadableState(state) {
    return AXIS_BOOT.upgradeStateLabels?.[state] || state;
}

function workspaceSelectedValues(select) {
    return Array.from(select?.selectedOptions || []).map(option => Number(option.value)).filter(Number.isInteger);
}

function handleWorkspaceActionError(error, fallback) {
    const message = error?.status === 403
        ? 'You do not have permission to make that change.'
        : (error?.message || fallback);
    showToast(message);
}

window.toggleWorkspaceForm = function(formId) {
    const form = document.getElementById(formId);
    if (form) form.classList.toggle('hidden');
};

function renderRolesPage() {
    const rolesBody = document.getElementById('roles-tbody');
    if (rolesBody) {
        rolesBody.innerHTML = workspaceRoles.length
            ? workspaceRoles.map(role => {
                const permissions = (role.permissions || []).map(permission =>
                    `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] border border-sky-400/20 bg-sky-400/10 text-sky-200">${escapeHtml(workspacePermissionLabel(permission))}</span>`
                ).join('');

                return `<tr>
                    <td class="py-3 px-3 align-top">
                        <div class="text-sm font-semibold text-white">${escapeHtml(role.label)}</div>
                        <div class="text-xs text-slate-500">${escapeHtml(role.description || '')}</div>
                    </td>
                    <td class="py-3 px-3">${permissions || '<span class="text-xs text-slate-500">No permissions</span>'}</td>
                </tr>`;
            }).join('')
            : workspaceRow(2, 'No workspace roles have been configured.');
    }

    const teamsBody = document.getElementById('teams-tbody');
    if (teamsBody) {
        teamsBody.innerHTML = workspaceTeams.length
            ? workspaceTeams.map(team => {
                const members = (team.members || []).map(member => escapeHtml(member.name)).join(', ') || '—';
                const actions = canManageAdministration()
                    ? `<button type="button" onclick="deleteWorkspaceTeam(${team.id})" class="text-xs font-semibold text-rose-300 hover:text-rose-200">Remove</button>`
                    : '—';

                return `<tr>
                    <td class="py-3 px-3 align-top">
                        <div class="text-sm font-semibold text-white">${escapeHtml(team.name)}</div>
                        <div class="text-xs text-slate-500">${escapeHtml(team.description || '')}</div>
                    </td>
                    <td class="py-3 px-3 text-xs text-slate-300">${members}</td>
                    <td class="py-3 px-3 text-right">${actions}</td>
                </tr>`;
            }).join('')
            : workspaceRow(3, 'No teams have been created yet.');
    }

    const userRolesBody = document.getElementById('user-roles-tbody');
    if (userRolesBody) {
        userRolesBody.innerHTML = teamMembers.length
            ? teamMembers.map(member => {
                const roleOptions = workspaceRoles.map(role => {
                    const selected = (member.roles || []).includes(role.slug) ? ' selected' : '';
                    return `<option value="${escapeHtml(role.slug)}"${selected}>${escapeHtml(role.label)}</option>`;
                }).join('');
                const names = (member.teams || []).map(team => escapeHtml(team)).join(', ') || '—';

                return `<tr>
                    <td class="py-3 px-3">
                        <div class="text-sm font-semibold text-white">${escapeHtml(member.name)}</div>
                        <div class="text-xs text-slate-500">${emailDisplayHtml(member)}</div>
                    </td>
                    <td class="py-3 px-3 text-xs text-slate-300">${names}</td>
                    <td class="py-3 px-3">
                        <select multiple size="2" aria-label="Workspace roles for ${escapeHtml(member.name)}"
                                onchange="saveWorkspaceUserRoles(${member.id}, this)" ${canManageAdministration() ? '' : 'disabled'}
                                class="axis-input w-full px-2 py-1.5 text-xs">${roleOptions || '<option value="">No roles</option>'}</select>
                    </td>
                </tr>`;
            }).join('')
            : workspaceRow(3, 'No team members have been added yet.');
    }

    const teamSelect = document.getElementById('team-members-team');
    if (teamSelect) {
        teamSelect.innerHTML = workspaceTeams.map(team => `<option value="${team.id}">${escapeHtml(team.name)}</option>`).join('')
            || '<option value="">No teams</option>';
        teamSelect.onchange = syncWorkspaceTeamMemberSelection;
    }

    const memberSelect = document.getElementById('team-members-list');
    if (memberSelect) {
        memberSelect.innerHTML = teamMembers.map(member => `<option value="${member.id}">${escapeHtml(member.name)}</option>`).join('');
        syncWorkspaceTeamMemberSelection();
    }

    document.querySelectorAll('#page-roles [data-admin-only]').forEach(element => {
        element.classList.toggle('hidden', !canManageAdministration());
    });
}

function syncWorkspaceTeamMemberSelection() {
    const teamSelect = document.getElementById('team-members-team');
    const memberSelect = document.getElementById('team-members-list');
    if (!teamSelect || !memberSelect) return;

    const team = workspaceTeams.find(item => item.id === Number(teamSelect.value));
    const memberIds = new Set((team?.members || []).map(member => member.id));
    Array.from(memberSelect.options).forEach(option => {
        option.selected = memberIds.has(Number(option.value));
    });
}

function renderWorkQueuesPage() {
    const queueBody = document.getElementById('work-queues-tbody');
    if (queueBody) {
        queueBody.innerHTML = workQueues.length
            ? workQueues.map(queue => {
                const members = (queue.members || []).map(member => `${member.name} (${member.access})`).join(', ') || '—';
                const access = queue.access === 'editor' ? 'Editor' : queue.access === 'viewer' ? 'Viewer' : '—';
                const actions = canManageQueues()
                    ? `<button type="button" onclick="deleteWorkspaceQueue(${queue.id})" class="text-xs font-semibold text-rose-300 hover:text-rose-200">Remove</button>`
                    : '—';

                return `<tr>
                    <td class="py-3 px-3 align-top">
                        <div class="text-sm font-semibold text-white">${escapeHtml(queue.name)}</div>
                        <div class="text-xs text-slate-500">${escapeHtml(queue.description || '')}</div>
                    </td>
                    <td class="py-3 px-3 text-xs text-slate-300">${escapeHtml(queue.teamName || '—')}</td>
                    <td class="py-3 px-3 text-xs text-slate-300">${escapeHtml(queue.assignmentRule || '—')}</td>
                    <td class="py-3 px-3 text-xs text-slate-300">${escapeHtml(members)}</td>
                    <td class="py-3 px-3 text-center text-xs text-slate-200">${escapeHtml(access)}</td>
                    <td class="py-3 px-3 text-center text-xs ${queue.isActive ? 'text-emerald-300' : 'text-slate-500'}">${queue.isActive ? 'Active' : 'Paused'}</td>
                    <td class="py-3 px-3 text-right">${actions}</td>
                </tr>`;
            }).join('')
            : workspaceRow(7, 'No work queues are available to you.');
    }

    const createTeamSelect = document.getElementById('queue-team-select');
    if (createTeamSelect) {
        createTeamSelect.innerHTML = '<option value="">No team</option>' + workspaceTeams.map(team =>
            `<option value="${team.id}">${escapeHtml(team.name)}</option>`
        ).join('');
    }

    const shareQueueSelect = document.getElementById('queue-share-queue');
    if (shareQueueSelect) {
        shareQueueSelect.innerHTML = workQueues.map(queue => `<option value="${queue.id}">${escapeHtml(queue.name)}</option>`).join('')
            || '<option value="">No queues</option>';
    }

    const shareMemberSelect = document.getElementById('queue-share-members');
    if (shareMemberSelect) {
        shareMemberSelect.innerHTML = teamMembers.map(member => `<option value="${member.id}">${escapeHtml(member.name)}</option>`).join('');
    }

    document.querySelectorAll('#page-work-queues [data-queue-admin-only]').forEach(element => {
        element.classList.toggle('hidden', !canManageQueues());
    });
}

async function loadWorkspaceRecordOptions() {
    const recordSelect = document.getElementById('share-record-id');
    if (!recordSelect || !canManageRecords()) return;

    if (recordShareRecords === null || recordShareUsers === null) {
        recordSelect.innerHTML = '<option value="">Loading records…</option>';
        try {
            const response = await AxisAPI.request(AxisAPI.url('record-shares.index'), 'GET');
            recordShareRecords = response.records || {};
            recordShareUsers = response.users || [];
        } catch (error) {
            recordSelect.innerHTML = '<option value="">Could not load records</option>';
            handleWorkspaceActionError(error, 'Could not load record options.');
            return;
        }
    }

    const userSelect = document.getElementById('share-user-id');
    if (userSelect) {
        userSelect.innerHTML = (recordShareUsers || []).map(user =>
            `<option value="${user.id}">${escapeHtml(user.name)}</option>`
        ).join('') || '<option value="">No people</option>';
    }
    populateWorkspaceRecordOptions();
}

window.populateWorkspaceRecordOptions = function() {
    const recordSelect = document.getElementById('share-record-id');
    const typeSelect = document.getElementById('share-record-type');
    if (!recordSelect || !typeSelect) return;

    const records = (recordShareRecords || {})[typeSelect.value] || [];
    recordSelect.innerHTML = records.map(record => `<option value="${record.id}">${escapeHtml(record.title)}</option>`).join('')
        || '<option value="">No records available</option>';
};

function renderRecordSharesPage() {
    const shareBody = document.getElementById('record-shares-tbody');
    if (shareBody) {
        shareBody.innerHTML = recordShares.length
            ? recordShares.map(share => {
                const actions = canManageRecords()
                    ? `<button type="button" onclick="deleteWorkspaceRecordShare(${share.id})" class="text-xs font-semibold text-rose-300 hover:text-rose-200">Remove</button>`
                    : '—';

                const typeLabel = share.type === 'Module' ? 'Product' : share.type;

                return `<tr>
                    <td class="py-3 px-3 text-sm font-semibold text-white">${escapeHtml(share.title || `${typeLabel} #${share.shareableId}`)}</td>
                    <td class="py-3 px-3 text-xs text-slate-300">${escapeHtml(typeLabel)}</td>
                    <td class="py-3 px-3 text-xs text-slate-300">${escapeHtml(share.userName || '')}</td>
                    <td class="py-3 px-3 text-center text-xs text-slate-200">${share.ability === 'update' ? 'Update' : 'View'}</td>
                    <td class="py-3 px-3 text-right">${actions}</td>
                </tr>`;
            }).join('')
            : workspaceRow(5, 'No records have been shared with you.');
    }

    document.querySelectorAll('#page-sharing [data-record-admin-only]').forEach(element => {
        element.classList.toggle('hidden', !canManageRecords());
    });

    loadWorkspaceRecordOptions();
}

function renderFeatureUpgradesPage() {
    const upgradeBody = document.getElementById('feature-upgrades-tbody');
    if (!upgradeBody) return;

    upgradeBody.innerHTML = featureUpgrades.length
        ? featureUpgrades.map(feature => {
            const state = feature.state || 'locked';
            const stateClass = state === 'upgraded' ? 'text-emerald-300' : state === 'available' ? 'text-amber-300' : 'text-slate-400';
            const stateCell = canManageP18()
                ? `<select onchange="updateWorkspaceFeatureUpgrade(${feature.id}, this.value)" aria-label="State of ${escapeHtml(feature.label)}"
                         class="axis-input h-8 px-2 text-xs"><option value="locked"${state === 'locked' ? ' selected' : ''}>${escapeHtml(workspaceReadableState('locked'))}</option><option value="available"${state === 'available' ? ' selected' : ''}>${escapeHtml(workspaceReadableState('available'))}</option><option value="upgraded"${state === 'upgraded' ? ' selected' : ''}>${escapeHtml(workspaceReadableState('upgraded'))}</option></select>`
                : `<span class="text-xs font-semibold ${stateClass}">${escapeHtml(feature.stateLabel || workspaceReadableState(state))}</span>`;

            return `<tr>
                <td class="py-3 px-3 text-sm font-semibold text-white">${escapeHtml(feature.label)}</td>
                <td class="py-3 px-3 text-xs text-slate-400">${escapeHtml(feature.description || '')}</td>
                <td class="py-3 px-3 text-center">${stateCell}</td>
            </tr>`;
        }).join('')
        : workspaceRow(3, 'No P18 features have been configured.');
}

window.reloadWorkspaceSection = async function(section) {
    const config = {
        roles: { body: 'roles-tbody', columns: 2, route: 'roles.index', empty: 'No workspace roles have been configured.' },
        queues: { body: 'work-queues-tbody', columns: 7, route: 'work-queues.index', empty: 'No work queues are available to you.' },
        sharing: { body: 'record-shares-tbody', columns: 5, route: 'record-shares.index', empty: 'No records have been shared with you.' },
        p18: { body: 'feature-upgrades-tbody', columns: 3, route: 'feature-upgrades.index', empty: 'No P18 features have been configured.' },
    }[section];
    if (!config) return;

    const body = document.getElementById(config.body);
    if (body) body.innerHTML = workspaceRow(config.columns, 'Loading…', true);

    try {
        const response = await AxisAPI.request(AxisAPI.url(config.route), 'GET');
        if (section === 'roles') {
            workspaceRoles = response.data || [];
            renderRolesPage();
        } else if (section === 'queues') {
            workQueues = response.data || [];
            renderWorkQueuesPage();
        } else if (section === 'sharing') {
            recordShares = response.data || [];
            recordShareRecords = response.records || {};
            recordShareUsers = response.users || [];
            renderRecordSharesPage();
        } else {
            featureUpgrades = response.data || [];
            renderFeatureUpgradesPage();
        }
    } catch (error) {
        if (body) {
            const message = error?.status === 403 ? 'You do not have permission to open this section.' : 'Could not load this section.';
            body.innerHTML = workspaceRow(config.columns, message);
        }
        handleWorkspaceActionError(error, 'Could not refresh this section.');
    }
};

window.createWorkspaceTeam = async function(event) {
    event.preventDefault();
    const form = event.currentTarget;
    try {
        const response = await AxisAPI.request(AxisAPI.url('teams.store'), 'POST', Object.fromEntries(new FormData(form).entries()));
        workspaceTeams.push(response.data);
        form.reset();
        toggleWorkspaceForm('form-team-create');
        renderRolesPage();
        showToast('Team created.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not create the team.');
    }
};

window.saveWorkspaceTeamMembers = async function(event) {
    event.preventDefault();
    const teamId = Number(document.getElementById('team-members-team')?.value);
    const memberSelect = document.getElementById('team-members-list');
    if (!teamId || !memberSelect) return;

    try {
        const response = await AxisAPI.request(AxisAPI.url('teams.members', teamId), 'PATCH', {
            members: workspaceSelectedValues(memberSelect),
        });
        const index = workspaceTeams.findIndex(team => team.id === teamId);
        if (index !== -1) workspaceTeams[index] = response.data;
        toggleWorkspaceForm('form-team-members');
        renderRolesPage();
        showToast('Team members updated.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not update the team members.');
    }
};

window.deleteWorkspaceTeam = async function(teamId) {
    if (!window.confirm('Remove this team? Queue assignments will be cleared.')) return;

    try {
        await AxisAPI.request(AxisAPI.url('teams.destroy', teamId), 'DELETE');
        workspaceTeams = workspaceTeams.filter(team => team.id !== teamId);
        renderRolesPage();
        showToast('Team removed.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not remove the team.');
    }
};

window.saveWorkspaceUserRoles = async function(userId, select) {
    try {
        const response = await AxisAPI.request(AxisAPI.url('user-roles.update', userId), 'PATCH', {
            roles: Array.from(select.selectedOptions).map(option => option.value),
        });
        const index = teamMembers.findIndex(member => member.id === userId);
        if (index !== -1) teamMembers[index] = { ...teamMembers[index], roles: response.data.roles || [], teams: response.data.teams || [] };
        renderRolesPage();
        showToast('User roles updated.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not update the user roles.');
    }
};

window.createWorkspaceQueue = async function(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const payload = Object.fromEntries(new FormData(form).entries());
    payload.team_id = payload.team_id || null;
    payload.is_active = true;

    try {
        const response = await AxisAPI.request(AxisAPI.url('work-queues.store'), 'POST', payload);
        workQueues.push(response.data);
        form.reset();
        toggleWorkspaceForm('form-work-queue-create');
        renderWorkQueuesPage();
        showToast('Work queue created.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not create the work queue.');
    }
};

window.saveWorkspaceQueueMembers = async function(event) {
    event.preventDefault();
    const queueId = Number(document.getElementById('queue-share-queue')?.value);
    const memberSelect = document.getElementById('queue-share-members');
    const accessSelect = document.getElementById('queue-share-access');
    if (!queueId || !memberSelect || !accessSelect) return;

    try {
        const response = await AxisAPI.request(AxisAPI.url('work-queues.members', queueId), 'PATCH', {
            members: workspaceSelectedValues(memberSelect),
            access: accessSelect.value,
        });
        const index = workQueues.findIndex(queue => queue.id === queueId);
        if (index !== -1) workQueues[index] = response.data;
        toggleWorkspaceForm('form-queue-share');
        renderWorkQueuesPage();
        showToast('Queue access updated.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not update the queue access.');
    }
};

window.deleteWorkspaceQueue = async function(queueId) {
    if (!window.confirm('Remove this work queue?')) return;

    try {
        await AxisAPI.request(AxisAPI.url('work-queues.destroy', queueId), 'DELETE');
        workQueues = workQueues.filter(queue => queue.id !== queueId);
        renderWorkQueuesPage();
        showToast('Work queue removed.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not remove the work queue.');
    }
};

window.createWorkspaceRecordShare = async function(event) {
    event.preventDefault();
    const payload = {
        shareable_type: document.getElementById('share-record-type')?.value,
        shareable_id: Number(document.getElementById('share-record-id')?.value),
        user_id: Number(document.getElementById('share-user-id')?.value),
        ability: document.getElementById('share-ability')?.value,
    };
    if (!payload.shareable_id || !payload.user_id) {
        showToast('Choose a record and a person first.');
        return;
    }

    try {
        const response = await AxisAPI.request(AxisAPI.url('record-shares.store'), 'POST', payload);
        recordShares.push(response.data);
        toggleWorkspaceForm('form-record-share');
        renderRecordSharesPage();
        showToast('Record shared.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not share the record.');
    }
};

window.deleteWorkspaceRecordShare = async function(shareId) {
    if (!window.confirm('Remove this record share?')) return;

    try {
        await AxisAPI.request(AxisAPI.url('record-shares.destroy', shareId), 'DELETE');
        recordShares = recordShares.filter(share => share.id !== shareId);
        renderRecordSharesPage();
        showToast('Record share removed.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not remove the record share.');
    }
};

window.updateWorkspaceFeatureUpgrade = async function(featureId, state) {
    try {
        const response = await AxisAPI.request(AxisAPI.url('feature-upgrades.update', featureId), 'PATCH', { state });
        const index = featureUpgrades.findIndex(feature => feature.id === featureId);
        if (index !== -1) featureUpgrades[index] = response.data;
        renderFeatureUpgradesPage();
        showToast('Upgrade state updated.');
    } catch (error) {
        handleWorkspaceActionError(error, 'Could not update the upgrade state.');
    }
};

// =====================================================================
// INITIALIZE ON LOAD
// =====================================================================
window.addEventListener('DOMContentLoaded', () => {
    // /admin/cto-reports?type=daily or ?type=weekly opens that list, so a refresh does not mix them up
    const reportTypeSelect = document.getElementById('rep-type-filter');
    const requestedReportType = new URLSearchParams(window.location.search).get('type');
    const reportType = { daily: 'Daily', weekly: 'Weekly' }[(requestedReportType || '').toLowerCase()];
    if (reportTypeSelect && reportType) reportTypeSelect.value = reportType;

    populateModuleDropdowns();
    initWorkspaceScrollControls();
    initDashboardScrollButtons();
    renderProjectsTable();
    initModuleDragAndDrop();
    renderTaskDetailPage();
    renderReportsPage();
    renderTeamTable();
    refreshPresence();
    setInterval(refreshPresence, 30000);
    refreshNotifications();
    loadTelegramLink();
    setInterval(refreshNotifications, 30000);
    initTheme();
    syncQuickModulePercentages();
    startGlobalStopwatchLoop();

    // Close the Slide-Over Issue Drawer on Escape key
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeDevIssueDrawer();
        }
    });

    // A module list opened from a project (`/admin/modules?project=ID`) starts filtered to it
    const projectFilterSelect = document.getElementById('flt-project');
    if (projectFilterSelect && AXIS_BOOT.moduleProjectFilter && axisProjects.some(ap => ap.id === AXIS_BOOT.moduleProjectFilter)) {
        projectFilterSelect.value = String(AXIS_BOOT.moduleProjectFilter);
    }

    // Open the page matching the Laravel route that served this request
    switchPage(AXIS_BOOT.initialPage || 'projects', 'replace');
});

// =====================================================================
// PRESS-AND-HOLD SELECTION — one bulk-delete setup per list (see AxisRowSelect)
// =====================================================================
function plural(count, word) {
    return `${count} ${word}${count === 1 ? '' : 's'}`;
}

function initRowSelections() {
    AxisRowSelect.attach({
        tbodyId: 'reports-tbody',
        noun: 'report',
        breadcrumb: 'Reports',
        confirm: ids => ({
            title: `Delete ${plural(ids.length, 'report')}?`,
            message: 'The selected reports will be removed. This cannot be undone.',
            confirmLabel: `Delete ${ids.length}`,
        }),
        deleteMany: async ids => {
            const results = await Promise.allSettled(ids.map(id => AxisAPI.request(AxisAPI.url('reports.destroy', id), 'DELETE')));
            const done = ids.filter((id, index) => results[index].status === 'fulfilled');
            ctoReports = ctoReports.filter(r => !done.includes(String(r.id)));
            renderReportsPage();
            if (activePageId === 'module-details') renderModuleDetailsPage();
            updateDynamicHeader(activePageId);
            return done;
        },
    });

    AxisRowSelect.attach({
        tbodyId: 'reports-dev-issues-feed',
        noun: 'issue',
        breadcrumb: 'Reports',
        confirm: ids => ({
            title: `Delete ${plural(ids.length, 'issue')}?`,
            message: 'The selected issues and their fixes will be removed. This cannot be undone.',
            confirmLabel: `Delete ${ids.length}`,
        }),
        deleteMany: async ids => {
            const found = ids.map(id => {
                for (const p of projects) {
                    for (const t of (p.tasks || [])) {
                        const issue = (t.issues || []).find(i => String(i.id) === id);
                        if (issue) return { id, t, issue };
                    }
                }
                return null;
            }).filter(Boolean);
            const results = await Promise.allSettled(found.map(async ({ issue }) => {
                await AxisAPI.request(AxisAPI.url('issues.destroy', await AxisAPI.idOf(issue)), 'DELETE');
            }));
            const done = found.filter((_, index) => results[index].status === 'fulfilled');
            done.forEach(({ t, issue }) => { t.issues = t.issues.filter(x => x !== issue); });
            renderReportsIssueFeed();
            renderTasksTableRows();
            return done.map(item => item.id);
        },
    });

    AxisRowSelect.attach({
        tbodyId: 'tasks-tbody',
        noun: 'task',
        breadcrumb: 'Tasks',
        confirm: ids => ({
            title: `Delete ${plural(ids.length, 'task')}?`,
            message: 'The selected tasks will be removed, along with their notes and logged time. This cannot be undone.',
            confirmLabel: `Delete ${ids.length}`,
        }),
        deleteMany: async ids => {
            const found = ids.map(id => {
                for (const p of projects) {
                    const t = (p.tasks || []).find(task => String(task.id) === id);
                    if (t) return { id, p, t };
                }
                return null;
            }).filter(Boolean);
            const results = await Promise.allSettled(found.map(async ({ t }) => {
                await AxisAPI.request(AxisAPI.url('tasks.destroy', await AxisAPI.idOf(t)), 'DELETE');
            }));
            const done = found.filter((_, index) => results[index].status === 'fulfilled');
            done.forEach(({ p, t }) => { p.tasks = p.tasks.filter(x => x !== t); });
            [...new Set(done.map(({ t }) => t.mainTaskId).filter(Boolean))].forEach(syncMainTaskStatusLocally);
            refreshWorkspaceAfterChange();
            return done.map(item => item.id);
        },
    });

    AxisRowSelect.attach({
        tbodyId: 'projects-tbody',
        noun: 'product',
        breadcrumb: 'Products',
        confirm: ids => {
            const taskCount = ids.reduce((sum, id) => sum + (projects.find(p => String(p.id) === id)?.tasks || []).length, 0);
            return {
                title: `Delete ${plural(ids.length, 'product')}${taskCount ? ` and ${plural(taskCount, 'task')}` : ''}?`,
                message: taskCount
                    ? `Warning: the selected products hold ${plural(taskCount, 'task')}. They will be deleted too, with their notes, logged time and Daily Plan entries. This cannot be undone.`
                    : 'The selected products have no tasks. This cannot be undone.',
                confirmLabel: `Delete ${ids.length}`,
            };
        },
        deleteMany: async ids => {
            const results = await Promise.allSettled(ids.map(id => AxisAPI.request(AxisAPI.url('modules.destroy', id), 'DELETE', { delete_tasks: true })));
            const done = ids.filter((_, index) => results[index].status === 'fulfilled');
            projects = projects.filter(p => !done.includes(String(p.id)));
            if (!projects.some(p => p.id === activeProjectId)) activeProjectId = projects[0]?.id ?? null;
            refreshWorkspaceAfterChange();
            return done;
        },
    });

    AxisRowSelect.attach({
        tbodyId: 'axis-projects-tbody',
        noun: 'project',
        breadcrumb: 'Projects',
        confirm: ids => ({
            title: `Delete ${plural(ids.length, 'project')}?`,
            message: 'Projects that still have products are skipped. The rest are removed and this cannot be undone.',
            confirmLabel: `Delete ${ids.length}`,
        }),
        deleteMany: async ids => {
            const empty = ids.filter(id => !modulesOfProject(Number(id)).length);
            const results = await Promise.allSettled(empty.map(id => AxisAPI.request(AxisAPI.url('projects.destroy', id), 'DELETE')));
            const done = empty.filter((_, index) => results[index].status === 'fulfilled');
            axisProjects = axisProjects.filter(x => !done.includes(String(x.id)));
            refreshWorkspaceAfterChange();
            return done;
        },
    });

    AxisRowSelect.attach({
        tbodyId: 'team-tbody',
        noun: 'team member',
        nounPlural: 'team members',
        breadcrumb: 'Team',
        confirm: ids => ({
            title: `Remove ${plural(ids.length, 'team member')}?`,
            message: 'The selected people will be removed from the team.',
            confirmLabel: `Remove ${ids.length}`,
        }),
        deleteMany: async ids => {
            const results = await Promise.allSettled(ids.map(id => AxisAPI.request(AxisAPI.url('team.destroy', id), 'DELETE')));
            const done = [];
            results.forEach((result, index) => {
                if (result.status !== 'fulfilled') return;
                const id = ids[index];
                const member = teamMembers.find(item => String(item.id) === id);
                const data = result.value?.data || {};
                adjustDirectoryCount(departments, data.departmentId, -1);
                adjustDirectoryCount(positions, data.positionId, -1);
                teamMembers = teamMembers.filter(item => String(item.id) !== id);
                const handlerIndex = member ? HANDLERS.indexOf(member.name) : -1;
                if (handlerIndex !== -1) HANDLERS.splice(handlerIndex, 1);
                done.push(id);
            });
            renderTeamTable();
            return done;
        },
    });

    // Daily Plan: the plans list deletes stand-alone plans.
    [['daily-plan-plans-tbody', 'plan', 'Delete selected']].forEach(([tbodyId, noun, actionLabel]) => {
        const standalone = noun === 'plan';
        AxisRowSelect.attach({
            tbodyId,
            noun,
            actionLabel,
            breadcrumb: 'Daily Plan',
            confirm: ids => ({
                title: standalone ? `Delete ${plural(ids.length, 'plan')}?` : `Remove ${plural(ids.length, 'task')} from the plan?`,
                message: standalone
                    ? 'These plans only exist in the Daily Plan, so they will be deleted.'
                    : 'The tasks are only taken out of this plan. The tasks themselves are not deleted.',
                confirmLabel: standalone ? `Delete ${ids.length}` : `Remove ${ids.length}`,
            }),
            deleteMany: async keys => {
                if (dailyPlanState.saving) return [];
                const date = dailyPlanState.date;
                editDailyPlanRows(items => {
                    for (const key of keys) {
                        const index = items.findIndex(x => dailyPlanItemKey(x) === key);
                        if (index !== -1) items.splice(index, 1);
                    }
                });
                dailyPlanState.saving = true;
                renderDailyPlanTable();
                try {
                    const body = await AxisAPI.request(AxisAPI.url('daily-plans.update', date), 'PUT', {
                        save_only: true,
                        items: dailyPlanPayloadItems(dailyPlanRows()),
                    });
                    if (dailyPlanState.date === date) applySavedDailyPlan(body.data);
                    return keys;
                } catch (err) {
                    showToast(err.message || 'Could not remove them. They are still in the saved plan.');
                    return [];
                } finally {
                    dailyPlanState.saving = false;
                    renderDailyPlanTable();
                }
            },
        });
    });
}

initRowSelections();
