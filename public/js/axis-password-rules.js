/**
 * Live password checklist. Any <input data-password-rules> gets a short list underneath that ticks off
 * each requirement as the user types. The server enforces the same rules (Password::defaults() in
 * AppServiceProvider); this only tells people what is missing before they submit.
 */
(function () {
    const RULES = [
        { label: 'At least 8 characters', test: value => value.length >= 8 },
        { label: 'An uppercase and a lowercase letter', test: value => /[a-z]/.test(value) && /[A-Z]/.test(value) },
        { label: 'A number', test: value => /\d/.test(value) },
        { label: 'A symbol (for example ! @ # $)', test: value => /[^A-Za-z0-9]/.test(value) },
    ];

    function attach(input) {
        if (input.dataset.passwordRulesReady) return;
        input.dataset.passwordRulesReady = '1';

        const list = document.createElement('ul');
        list.className = input.dataset.passwordRulesLayout === 'stacked'
            ? 'mt-2 flex flex-col gap-y-1 text-[11px] leading-snug'
            : 'mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[11px] leading-snug';
        list.setAttribute('aria-live', 'polite');
        list.id = `${input.id || 'password'}-rules`;
        input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), list.id].filter(Boolean).join(' '));

        const items = RULES.map(rule => {
            const item = document.createElement('li');
            list.appendChild(item);
            return { rule, item };
        });

        const update = () => {
            items.forEach(({ rule, item }) => {
                const met = rule.test(input.value);
                item.textContent = `${met ? '✓' : '○'} ${rule.label}`;
                item.className = met ? 'text-emerald-400' : 'text-slate-400';
            });
        };

        const anchor = input.parentElement && input.parentElement.classList.contains('relative') ? input.parentElement : input;
        anchor.insertAdjacentElement('afterend', list);
        input.addEventListener('input', update);
        update();
    }

    function init() {
        document.querySelectorAll('input[data-password-rules]').forEach(attach);
    }

    document.addEventListener('DOMContentLoaded', init);
})();
