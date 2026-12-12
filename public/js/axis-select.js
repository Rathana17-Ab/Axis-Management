/*
| AXIS — styled dropdown menus
| The browser's own <select> list is a plain rectangle that ignores the theme. This keeps every
| <select> exactly where it is (so layouts, values, events and show/hide logic are untouched) and
| only swaps the open list for a rounded, themed menu (.axis-select-menu, see axis-sales-theme.css).
|
| Choosing an item sets the real select and fires `input` + `change`, so inline onchange handlers
| and listeners keep working. Opt a select out with data-native-select. Multi-selects and list
| boxes (multiple / size > 1) always stay native.
*/
(function () {
    'use strict';

    const CHECK = '<svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 10.5l3.5 3.5 7.5-8"/></svg>';

    let menu = null;
    let owner = null;
    let rows = [];
    let activeIndex = -1;
    let typed = '';
    let typedTimer = null;
    let watchTimer = null;
    let searchInput = null;
    let emptyNote = null;

    function isEligible(el) {
        return el instanceof HTMLSelectElement
            && !el.multiple
            && !(el.size > 1)
            && !el.disabled
            && !el.hasAttribute('data-native-select');
    }

    function isOpen() {
        return menu !== null;
    }

    let hostCard = null;

    function close(refocus) {
        clearInterval(watchTimer);
        if (!menu) return;
        const select = owner;
        menu.remove();
        menu = null;
        owner = null;
        rows = [];
        searchInput = null;
        emptyNote = null;
        activeIndex = -1;
        hostCard?.classList.remove('is-select-open');
        hostCard = null;
        if (select) {
            select.classList.remove('is-open');
            select.removeAttribute('aria-expanded');
            if (refocus && select.isConnected) select.focus({ preventScroll: true });
        }
    }

    function setActive(index, scroll) {
        if (!rows.length) return;
        activeIndex = Math.max(0, Math.min(rows.length - 1, index));
        rows.forEach((row, i) => row.el.classList.toggle('is-active', i === activeIndex));
        if (scroll) rows[activeIndex].el.scrollIntoView({ block: 'nearest' });
    }

    function step(from, direction) {
        let i = from;
        do {
            i += direction;
            if (i < 0 || i >= rows.length) return from;
        } while (rows[i].disabled || rows[i].hidden);
        return i;
    }

    function choose(index) {
        const row = rows[index];
        if (!row || row.disabled || !owner) return;
        const select = owner;
        const changed = select.selectedIndex !== row.optionIndex;
        close(true);
        if (!changed) return;
        select.selectedIndex = row.optionIndex;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function position(select) {
        const rect = select.getBoundingClientRect();
        const gap = 6;
        const margin = 10;
        menu.style.minWidth = Math.round(rect.width) + 'px';
        menu.style.maxWidth = Math.min(420, window.innerWidth - margin * 2) + 'px';
        menu.style.maxHeight = '';

        const wanted = Math.min(menu.scrollHeight, 288);
        const below = window.innerHeight - rect.bottom - gap - margin;
        const above = rect.top - gap - margin;
        const openUp = below < Math.min(wanted, 180) && above > below;
        const room = Math.max(120, openUp ? above : below);
        menu.style.maxHeight = Math.min(288, room) + 'px';

        const height = Math.min(menu.scrollHeight, Math.min(288, room));
        const top = openUp ? rect.top - gap - height : rect.bottom + gap;
        const left = Math.max(margin, Math.min(rect.left, window.innerWidth - menu.offsetWidth - margin));
        menu.style.top = Math.max(margin, top) + 'px';
        menu.style.left = left + 'px';
        menu.classList.toggle('is-up', openUp);
    }

    function open(select) {
        close(false);
        owner = select;
        menu = document.createElement('div');
        menu.className = 'axis-select-menu';
        menu.setAttribute('role', 'listbox');
        if (select.getAttribute('aria-label')) menu.setAttribute('aria-label', select.getAttribute('aria-label'));

        searchInput = null;
        emptyNote = null;
        if (select.hasAttribute('data-searchable')) {
            searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'axis-select-menu__search';
            searchInput.placeholder = 'Search…';
            searchInput.setAttribute('aria-label', 'Search the list');
            searchInput.autocomplete = 'off';
            searchInput.addEventListener('input', filterRows);
            menu.appendChild(searchInput);
        }

        rows = [];
        Array.from(select.options).forEach((option, optionIndex) => {
            if (option.hidden) return;
            const selected = optionIndex === select.selectedIndex;
            const disabled = option.disabled || (option.parentElement instanceof HTMLOptGroupElement && option.parentElement.disabled);
            const el = document.createElement('div');
            el.className = 'axis-select-menu__item' + (selected ? ' is-selected' : '') + (disabled ? ' is-disabled' : '');
            el.setAttribute('role', 'option');
            el.setAttribute('aria-selected', selected ? 'true' : 'false');
            if (disabled) el.setAttribute('aria-disabled', 'true');
            const check = document.createElement('span');
            check.className = 'axis-select-menu__check';
            check.innerHTML = selected ? CHECK : '';
            const label = document.createElement('span');
            label.className = 'axis-select-menu__label';
            label.textContent = option.textContent.trim() || ' ';
            el.append(check, label);
            menu.appendChild(el);
            rows.push({ el, optionIndex, disabled, hidden: false, text: label.textContent.toLowerCase() });
        });

        if (searchInput) {
            emptyNote = document.createElement('div');
            emptyNote.className = 'axis-select-menu__empty';
            emptyNote.textContent = 'Nothing matches';
            emptyNote.hidden = true;
            menu.appendChild(emptyNote);
        }

        if (!rows.length) {
            menu = null;
            owner = null;
            return;
        }

        document.body.appendChild(menu);
        // The page re-renders rows and cards on timers and after saves. If it replaces or hides the field
        // this list belongs to, close the list instead of leaving it floating over a field that is gone.
        clearInterval(watchTimer);
        watchTimer = setInterval(() => {
            if (!owner || !owner.isConnected || owner.getClientRects().length === 0) close(false);
        }, 250);
        select.classList.add('is-open');
        // The list lives on <body>, so the pointer leaves the card while it is over the list: keep the card looking active.
        hostCard = select.closest('.axis-maintask, .dash-module-card, .axis-list-card');
        hostCard?.classList.add('is-select-open');
        select.setAttribute('aria-expanded', 'true');
        position(select);

        const selectedRow = rows.findIndex(row => row.optionIndex === select.selectedIndex);
        setActive(selectedRow >= 0 ? selectedRow : step(-1, 1), true);
        searchInput?.focus({ preventScroll: true });
    }

    /** Searchable lists: keep the items that contain every typed word, and highlight the first. */
    function filterRows() {
        const words = searchInput.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        rows.forEach(row => {
            row.hidden = !words.every(word => row.text.includes(word));
            row.el.hidden = row.hidden;
        });
        const first = rows.findIndex(row => !row.hidden && !row.disabled);
        if (emptyNote) emptyNote.hidden = first !== -1;
        if (first !== -1) setActive(first, true);
        position(owner);
    }

    // Capture phase so the browser's own list never opens.
    document.addEventListener('mousedown', event => {
        const target = event.target;
        if (menu && target instanceof Node && menu.contains(target)) {
            if (target !== searchInput) event.preventDefault();
            return;
        }
        if (isEligible(target) && event.button === 0) {
            event.preventDefault();
            const wasOpen = isOpen() && owner === target;
            target.focus({ preventScroll: true });
            if (wasOpen) close(false); else open(target);
            return;
        }
        if (isOpen()) close(false);
    }, true);

    // A tap with a finger or pen opens the browser's own list from the touch itself, which a mousedown
    // handler cannot cancel. Cancelling the tap at touchend (when it was not a scroll) stops it, and the
    // themed menu opens instead.
    let touchMoved = false;
    document.addEventListener('touchstart', () => { touchMoved = false; }, { capture: true, passive: true });
    document.addEventListener('touchmove', () => { touchMoved = true; }, { capture: true, passive: true });
    document.addEventListener('touchend', event => {
        const target = event.target;
        if (touchMoved || !event.cancelable) return;
        if (menu && target instanceof Node && menu.contains(target)) return;
        if (!isEligible(target)) return;
        event.preventDefault();
        const wasOpen = isOpen() && owner === target;
        target.focus({ preventScroll: true });
        if (wasOpen) close(false); else open(target);
    }, { capture: true, passive: false });

    document.addEventListener('click', event => {
        if (!menu || !(event.target instanceof Node) || !menu.contains(event.target)) return;
        const item = event.target.closest('.axis-select-menu__item');
        if (!item) return;
        choose(rows.findIndex(row => row.el === item));
    });

    document.addEventListener('mousemove', event => {
        if (!menu || !(event.target instanceof Element)) return;
        const item = event.target.closest('.axis-select-menu__item');
        if (!item) return;
        const index = rows.findIndex(row => row.el === item);
        if (index !== -1 && index !== activeIndex && !rows[index].disabled) setActive(index, false);
    });

    /** Type to jump to the next item that starts with what was typed. */
    function typeAhead(key) {
        clearTimeout(typedTimer);
        typed += key.toLowerCase();
        typedTimer = setTimeout(() => { typed = ''; }, 600);
        const start = typed.length === 1 ? activeIndex + 1 : activeIndex;
        const order = rows.map((_, i) => (start + i) % rows.length);
        const hit = order.find(i => !rows[i].disabled && rows[i].text.startsWith(typed));
        if (hit !== undefined) setActive(hit, true);
    }

    window.addEventListener('keydown', event => {
        if (menu) {
            const key = event.key;
            if (key === 'Escape') {
                event.preventDefault();
                event.stopImmediatePropagation();
                close(true);
            } else if (key === 'ArrowDown') {
                event.preventDefault();
                setActive(step(activeIndex, 1), true);
            } else if (key === 'ArrowUp') {
                event.preventDefault();
                setActive(step(activeIndex, -1), true);
            } else if (key === 'Home' && !searchInput) {
                event.preventDefault();
                setActive(step(-1, 1), true);
            } else if (key === 'End' && !searchInput) {
                event.preventDefault();
                setActive(step(rows.length, -1), true);
            } else if (key === 'Enter' || (key === ' ' && !searchInput)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                choose(activeIndex);
            } else if (key === 'Tab') {
                close(false);
            } else if (key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey && !searchInput) {
                typeAhead(key);
            }
            return;
        }

        const target = event.target;
        if (!isEligible(target)) return;
        // F4 and Alt+Up also open the browser's own list, so they are taken over too.
        if (event.key === 'Enter' || event.key === ' ' || event.key === 'F4' || ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && event.altKey)) {
            event.preventDefault();
            open(target);
        } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
            // Typing on a closed field would let the browser change it (and on some browsers show its own list): use the themed list instead.
            event.preventDefault();
            open(target);
            if (menu) typeAhead(event.key);
        }
    }, true);

    // Clicking a field's label makes the browser activate the select itself, which shows its own list: open the themed one instead.
    document.addEventListener('click', event => {
        if (!(event.target instanceof Element)) return;
        const label = event.target.closest('label');
        const control = label?.control;
        if (isEligible(control)) {
            event.preventDefault();
            control.focus({ preventScroll: true });
            return;
        }
        if (isEligible(event.target) && event.detail === 0) event.preventDefault();
    }, true);

    // The list is anchored to the field, so it closes rather than drifting when the page moves.
    window.addEventListener('resize', () => close(false));
    window.addEventListener('scroll', event => {
        if (menu && !(event.target instanceof Node && menu.contains(event.target))) close(false);
    }, true);
    window.addEventListener('blur', () => close(false));

    window.AxisSelect = { close };
})();
