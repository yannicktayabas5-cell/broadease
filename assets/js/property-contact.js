(() => {
    document.querySelectorAll('[data-copy-number]').forEach(button => {
        button.addEventListener('click', async () => {
            const number = button.dataset.copyNumber || '';
            const label = button.querySelector('span');
            const status = button.closest('.property-contact-card')?.querySelector('[data-copy-status]');
            if (!number || !label) return;

            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(number);
                } else {
                    const input = document.createElement('textarea');
                    input.value = number;
                    input.setAttribute('readonly', '');
                    input.style.position = 'fixed';
                    input.style.opacity = '0';
                    document.body.append(input);
                    input.select();
                    const copied = document.execCommand('copy');
                    input.remove();
                    if (!copied) throw new Error('Copy command was unavailable.');
                }
                label.textContent = 'Copied';
                if (status) status.textContent = 'Phone number copied.';
                window.setTimeout(() => {
                    label.textContent = 'Copy';
                    if (status) status.textContent = '';
                }, 1800);
            } catch {
                if (status) status.textContent = 'Could not copy. Please select and copy the number.';
            }
        });
    });
})();
