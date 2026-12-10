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

    /**
     * An eye button inside every password field to show or hide what is typed. Pages that already draw their own
     * (the sign-in, invitation and reset pages use data-password-toggle) are left alone.
     */
    function addToggle(input) {
        if (input.dataset.passwordToggleReady) return;
        input.dataset.passwordToggleReady = '1';
        if (input.parentElement && input.parentElement.querySelector('[data-password-toggle]')) return;

        const wrap = document.createElement('div');
        wrap.className = 'relative';
        input.insertAdjacentElement('beforebegin', wrap);
        wrap.appendChild(input);
        input.style.paddingRight = '2.5rem';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'absolute inset-y-0 right-0 flex w-10 items-center justify-center text-slate-400 transition-colors hover:text-sky-300 focus-visible:text-sky-300 focus-visible:outline-none';
        button.setAttribute('aria-label', 'Show password');
        button.setAttribute('aria-pressed', 'false');
        button.title = 'Show password';
        button.innerHTML = '<i class="fa-solid fa-eye text-xs" aria-hidden="true"></i>';
        button.addEventListener('click', () => {
            const wasVisible = input.type === 'text';
            input.type = wasVisible ? 'password' : 'text';
            button.setAttribute('aria-pressed', wasVisible ? 'false' : 'true');
            button.setAttribute('aria-label', wasVisible ? 'Show password' : 'Hide password');
            button.title = button.getAttribute('aria-label');
            button.querySelector('i').className = wasVisible ? 'fa-solid fa-eye text-xs' : 'fa-solid fa-eye-slash text-xs';
            input.focus();
        });
        wrap.appendChild(button);
    }

    function init() {
        document.querySelectorAll('input[type="password"]').forEach(addToggle);
        document.querySelectorAll('input[data-password-rules]').forEach(attach);
    }

    document.addEventListener('DOMContentLoaded', init);
})();
