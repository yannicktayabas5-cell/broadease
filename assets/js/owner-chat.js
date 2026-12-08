(() => {
    const workspace = document.querySelector('[data-owner-chat]');
    if (!workspace) return;

    const apiUrl = workspace.dataset.apiUrl;
    const csrfToken = workspace.dataset.csrfToken;
    const list = workspace.querySelector('[data-chat-list]');
    const messageList = workspace.querySelector('[data-chat-messages]');
    const replyForm = workspace.querySelector('[data-chat-reply]');
    const notice = workspace.querySelector('[data-chat-notice]');
    const header = workspace.querySelector('[data-chat-conversation-header]');
    let conversationId = workspace.dataset.selectedId || '';
    let lastMessageId = 0;
    let polling = null;
    let loadingMessages = false;

    async function request(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            ...options
        });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.error || 'The chat request could not be completed.');
        return payload;
    }

    function showNotice(message, isError = false) {
        if (!notice) return;
        notice.textContent = message;
        notice.classList.toggle('is-error', isError);
        notice.hidden = !message;
    }

    function appendMessage(message) {
        const item = document.createElement('article');
        item.className = `owner-chat-message ${message.sender_type === 'owner' ? 'is-owner' : 'is-guest'}`;
        const meta = document.createElement('div');
        meta.className = 'owner-chat-message-meta';
        const sender = document.createElement('strong');
        sender.textContent = message.sender_name;
        const time = document.createElement('time');
        time.textContent = message.created_at;
        meta.append(sender, time);
        const body = document.createElement('p');
        body.textContent = message.message;
        item.append(meta, body);
        messageList.append(item);
        messageList.scrollTop = messageList.scrollHeight;
    }

    async function loadMessages() {
        if (!conversationId || !messageList || loadingMessages) return;
        loadingMessages = true;
        const requestedConversationId = conversationId;
        try {
            const payload = await request(`${apiUrl}?action=messages&conversation_id=${encodeURIComponent(requestedConversationId)}&after=${lastMessageId}`);
            if (conversationId !== requestedConversationId) return;
            payload.messages.forEach(message => {
                appendMessage(message);
                lastMessageId = Math.max(lastMessageId, message.id);
            });
            if (payload.messages.length) {
                await request(apiUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': csrfToken },
                    body: new URLSearchParams({ action: 'mark_read', conversation_id: requestedConversationId })
                });
            }
            if (payload.status === 'closed') {
                replyForm.hidden = true;
                showNotice('This conversation is closed.');
            }
        } finally {
            loadingMessages = false;
        }
    }

    async function heartbeat() {
        await request(apiUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': csrfToken },
            body: new URLSearchParams({ action: 'owner_heartbeat' })
        });
    }

    function updateSelected(button) {
        list.querySelectorAll('.owner-chat-list-item').forEach(item => {
            const selected = item === button;
            item.classList.toggle('is-selected', selected);
            item.setAttribute('aria-current', String(selected));
        });
        header.querySelector('[data-chat-avatar]').textContent = button.dataset.name.slice(0, 1).toUpperCase();
        header.querySelector('[data-chat-visitor]').textContent = button.dataset.name;
        const email = header.querySelector('[data-chat-email]');
        email.textContent = button.dataset.email;
        email.href = `mailto:${button.dataset.email}`;
        header.querySelector('[data-chat-property]').textContent = button.dataset.room
            ? `${button.dataset.house} · Room ${button.dataset.room}`
            : button.dataset.house;
        const unread = button.querySelector('.owner-chat-unread');
        unread?.remove();
    }

    async function selectConversation(button) {
        conversationId = button.dataset.conversationId;
        lastMessageId = 0;
        messageList.replaceChildren();
        replyForm.hidden = false;
        showNotice('');
        updateSelected(button);
        if (polling) window.clearInterval(polling);
        await loadMessages();
        polling = window.setInterval(() => loadMessages().catch(error => showNotice(error.message, true)), 4000);
    }

    list?.addEventListener('click', event => {
        const button = event.target.closest('[data-conversation-id]');
        if (!button || button.dataset.conversationId === conversationId) return;
        selectConversation(button).catch(error => showNotice(error.message, true));
    });

    replyForm?.addEventListener('submit', async event => {
        event.preventDefault();
        const textarea = replyForm.querySelector('textarea');
        const button = replyForm.querySelector('button');
        const message = textarea.value.trim();
        if (!message || !conversationId) return;
        button.disabled = true;
        try {
            const payload = await request(apiUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': csrfToken },
                body: new URLSearchParams({ action: 'owner_send', conversation_id: conversationId, message })
            });
            textarea.value = '';
            await loadMessages();
            showNotice(payload.notification_sent
                ? 'Reply sent. The visitor was emailed a secure link.'
                : 'Reply saved, but the visitor notification email could not be sent.');
        } catch (error) {
            showNotice(error.message, true);
        } finally {
            button.disabled = false;
        }
    });

    if (conversationId && messageList) {
        const selectedButton = Array.from(list?.querySelectorAll('[data-conversation-id]') || [])
            .find(button => button.dataset.conversationId === conversationId);
        selectedButton?.querySelector('.owner-chat-unread')?.remove();
        loadMessages().catch(error => showNotice(error.message, true));
        polling = window.setInterval(() => loadMessages().catch(error => showNotice(error.message, true)), 4000);
    }
    heartbeat().catch(error => showNotice(error.message, true));
    window.setInterval(() => heartbeat().catch(error => showNotice(error.message, true)), 30000);
    window.addEventListener('pagehide', () => {
        if (polling) window.clearInterval(polling);
    }, { once: true });
})();
