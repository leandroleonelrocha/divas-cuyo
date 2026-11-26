document.querySelectorAll('input[name="private_phone"]').forEach((input) => {
    const keepDigits = () => {
        const value = input.value;
        const cleaned = value.replace(/[^0-9]/g, '');
        if (value === cleaned) return;

        const cursor = input.selectionStart;
        input.value = cleaned;
        if (cursor !== null) {
            const position = value.slice(0, cursor).replace(/[^0-9]/g, '').length;
            input.setSelectionRange(position, position);
        }
    };

    input.addEventListener('input', keepDigits);
    input.addEventListener('paste', (event) => {
        if (!event.clipboardData) return;
        event.preventDefault();
        const digits = event.clipboardData.getData('text').replace(/[^0-9]/g, '');
        const start = input.selectionStart ?? input.value.length;
        const end = input.selectionEnd ?? start;
        const available = input.maxLength - (input.value.length - (end - start));
        input.setRangeText(digits.slice(0, Math.max(0, available)), start, end, 'end');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
});
