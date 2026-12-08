/*
| AXIS — list pagination
| One shared pager for every long list. A list calls AxisPager.page(key, items, options) with the
| rows it has already filtered and sorted; it gets back only the rows of the current page and the
| pager bar is drawn right after `options.anchor`. Filters and sorting stay in the list's own code.
|
| options.anchor     element the bar is placed after (required)
| options.rerender   function that redraws the list (called when the page or page size changes)
| options.signature  string describing the current filters/sort; when it changes the list goes back to page 1
| options.enabled    false hides the bar and returns every row (for views that cannot be paged)
*/
(function () {
    'use strict';

    const SIZES = [12, 24, 48];
    const SIZE_STORAGE_KEY = 'axis.pager.size';
    const states = new Map();

    function storedSize() {
        try {
            const value = Number(localStorage.getItem(SIZE_STORAGE_KEY));
            return SIZES.includes(value) ? value : SIZES[0];
        } catch (error) {
            return SIZES[0];
        }
    }

    function stateFor(key) {
        if (!states.has(key)) states.set(key, { page: 1, signature: null, rerender: null, anchor: null });
        return states.get(key);
    }

    function barFor(key, anchor) {
        let bar = document.querySelector(`.axis-pager[data-pager-key="${key}"]`);
        if (!bar) {
            bar = document.createElement('nav');
            bar.className = 'axis-pager';
            bar.dataset.pagerKey = key;
            bar.setAttribute('aria-label', 'Pagination');
        }
        if (anchor && bar.previousElementSibling !== anchor) anchor.after(bar);
        return bar;
    }

    /** Page numbers to show: first, last, the current page and its neighbours, with gaps as null. */
    function pageNumbers(current, last) {
        const wanted = new Set([1, last, current - 1, current, current + 1]);
        const numbers = [...wanted].filter(n => n >= 1 && n <= last).sort((a, b) => a - b);
        const result = [];
        numbers.forEach((n, i) => {
            if (i > 0 && n - numbers[i - 1] > 1) result.push(null);
            result.push(n);
        });
        return result;
    }

    function drawBar(key, bar, total, size, page) {
        const last = Math.max(1, Math.ceil(total / size));
        const from = total === 0 ? 0 : (page - 1) * size + 1;
        const to = Math.min(total, page * size);
        const button = (label, target, extra = '') =>
            `<button type="button" class="axis-pager__btn ${extra}" onclick="AxisPager.go('${key}', ${target})"${extra.includes('is-current') ? ' aria-current="page"' : ''}${extra.includes('is-disabled') ? ' disabled' : ''}>${label}</button>`;
        const numbers = pageNumbers(page, last).map(n => n === null
            ? '<span class="axis-pager__gap" aria-hidden="true">…</span>'
            : button(n, n, n === page ? 'is-current' : '')).join('');

        bar.innerHTML = `
            <span class="axis-pager__range">Showing ${from}–${to} of ${total}</span>
            <div class="axis-pager__controls">
                <label class="axis-pager__size">
                    <span>Per page</span>
                    <select class="ent-input axis-select-control" aria-label="Rows per page" onchange="AxisPager.setSize('${key}', Number(this.value))">
                        ${SIZES.map(s => `<option value="${s}"${s === size ? ' selected' : ''}>${s}</option>`).join('')}
                    </select>
                </label>
                <div class="axis-pager__pages">
                    ${button('<i class="fa-solid fa-chevron-left" aria-hidden="true"></i><span class="sr-only">Previous page</span>', page - 1, page <= 1 ? 'is-disabled' : '')}
                    ${numbers}
                    ${button('<i class="fa-solid fa-chevron-right" aria-hidden="true"></i><span class="sr-only">Next page</span>', page + 1, page >= last ? 'is-disabled' : '')}
                </div>
            </div>`;
    }

    window.AxisPager = {
        sizes: SIZES,

        page(key, items, options = {}) {
            const state = stateFor(key);
            const { anchor, rerender = null, signature = '', enabled = true } = options;
            state.rerender = rerender;
            state.anchor = anchor || state.anchor;

            const existing = document.querySelector(`.axis-pager[data-pager-key="${key}"]`);
            if (!enabled || !anchor) {
                if (existing) existing.hidden = true;
                return items;
            }

            if (state.signature !== signature) {
                state.signature = signature;
                state.page = 1;
            }

            const size = storedSize();
            const total = items.length;
            const last = Math.max(1, Math.ceil(total / size));
            state.page = Math.min(Math.max(1, state.page), last);

            const bar = barFor(key, anchor);
            // Nothing to page through: keep the list clean.
            bar.hidden = total <= SIZES[0];
            if (total <= SIZES[0]) return items;

            drawBar(key, bar, total, size, state.page);
            return items.slice((state.page - 1) * size, state.page * size);
        },

        go(key, page) {
            const state = stateFor(key);
            state.page = Math.max(1, Number(page) || 1);
            if (typeof state.rerender === 'function') state.rerender();
        },

        setSize(key, size) {
            if (!SIZES.includes(size)) return;
            try { localStorage.setItem(SIZE_STORAGE_KEY, String(size)); } catch (error) { /* page size just won't be remembered */ }
            states.forEach(state => { state.page = 1; });
            const state = stateFor(key);
            if (typeof state.rerender === 'function') state.rerender();
        },

        hide(key) {
            const bar = document.querySelector(`.axis-pager[data-pager-key="${key}"]`);
            if (bar) bar.hidden = true;
        },
    };
})();
