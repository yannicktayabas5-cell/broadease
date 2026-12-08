(() => {
    const badge = document.querySelector('[data-owner-unread-badge]');
    if (!badge) return;

    const apiUrl = badge.dataset.apiUrl;

    async function refreshUnreadCount() {
        const response = await fetch(`${apiUrl}?action=unread_count`, {
            credentials: 'same-origin',
            cache: 'no-store'
        });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.error || 'Could not refresh unread messages.');

        const count = Number(payload.unread_count);
        if (!Number.isSafeInteger(count) || count < 0) {
            throw new Error('The unread message count was invalid.');
        }

        badge.textContent = count > 99 ? '99+' : String(count);
        badge.setAttribute('aria-label', `${count} unread messages`);
        badge.hidden = count === 0;
    }

    refreshUnreadCount().catch(error => console.error(error));
    window.setInterval(() => refreshUnreadCount().catch(error => console.error(error)), 5000);
})();
