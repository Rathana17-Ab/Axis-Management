(() => {
    const invisibleCharacters = /[\u200B-\u200F\uFEFF]/g;
    const sixDigitCode = /(?:^|\D)(\d{6})(?:\D|$)/;
    const selectionInputTypes = new Set(['text', 'search', 'url', 'tel']);
    const wholeValueInputTypes = new Set(['email', 'number']);
    const numberValue = /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/;

    function normalizeClipboardText(value, target) {
        const normalized = value
            .replace(invisibleCharacters, '')
            .replace(/\u00A0/g, ' ');

        if (target.autocomplete === 'one-time-code') {
            const codeMatch = normalized.match(sixDigitCode);
            const digits = codeMatch ? codeMatch[1] : normalized.replace(/\D/g, '');

            return digits.slice(0, target.maxLength > 0 ? target.maxLength : 6);
        }

        if (target instanceof HTMLTextAreaElement) {
            return normalized.replace(/\r\n?/g, '\n');
        }

        return normalized.replace(/[\t\r\n]+/g, ' ').trim();
    }

    document.addEventListener('paste', (event) => {
        const target = event.target;

        if (!(target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement)
            || target.disabled
            || target.readOnly
            || target.type === 'password'
            || (target instanceof HTMLInputElement
                && !selectionInputTypes.has(target.type)
                && !wholeValueInputTypes.has(target.type))) {
            return;
        }

        const clipboardText = event.clipboardData?.getData('text/plain');

        if (typeof clipboardText !== 'string') {
            return;
        }

        const normalizedText = normalizeClipboardText(clipboardText, target);

        if (normalizedText === clipboardText) {
            return;
        }

        if (target instanceof HTMLInputElement && wholeValueInputTypes.has(target.type)) {
            if (target.type === 'number' && !numberValue.test(normalizedText)) {
                return;
            }

            event.preventDefault();
            target.value = normalizedText;
            target.dispatchEvent(new Event('input', { bubbles: true }));

            return;
        }

        const selectionStart = target.selectionStart;
        const selectionEnd = target.selectionEnd;
        const availableLength = target.maxLength > 0
            ? Math.max(0, target.maxLength - (target.value.length - (selectionEnd - selectionStart)))
            : normalizedText.length;

        event.preventDefault();
        target.setRangeText(normalizedText.slice(0, availableLength), selectionStart, selectionEnd, 'end');
        target.dispatchEvent(new Event('input', { bubbles: true }));
    }, true);
})();
