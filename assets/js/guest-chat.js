(() => {
    const widget = document.querySelector('[data-guest-chat]');
    if (!widget) return;

    const apiUrl = widget.dataset.apiUrl;
    const houseId = widget.dataset.houseId;
    const roomId = widget.dataset.roomId || '0';
    const csrfToken = widget.dataset.csrfToken;
    const launcher = widget.querySelector('.guest-chat-launcher');
    const panel = widget.querySelector('.guest-chat-panel');
    const closeButton = widget.querySelector('.guest-chat-close');
    const statusText = widget.querySelector('[data-chat-status]');
    const notice = widget.querySelector('[data-chat-notice]');
    const startForm = widget.querySelector('[data-chat-start]');
    const thread = widget.querySelector('[data-chat-thread]');
    const replyForm = widget.querySelector('[data-chat-reply]');
    const messages = widget.querySelector('[data-chat-messages]');
    let conversationId = null;
    let lastMessageId = 0;
    let pollTimer = null;
    let loadingMessages = false;

    async function request(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            ...options
        });
        const contentType = response.headers.get('content-type') || '';
        let payload;
        if (contentType.includes('application/json')) {
            payload = await response.json();
        } else {
            await response.text();
            payload = {
                error: response.status === 403
                    ? 'Chat access was blocked by the server. Refresh the page and try again.'
                    : response.status === 404
                        ? 'The chat API was not found. Please re-upload api/chat.php.'
                        : 'The chat request could not be completed.'
            };
        }
        if (!response.ok) throw new Error(payload.error || 'The chat request could not be completed.');
        return payload;
    }

    function showNotice(message, isError = false) {
        notice.textContent = message;
        notice.classList.toggle('is-error', isError);
        notice.hidden = !message;
    }

    function setOpen(open) {
        panel.hidden = !open;
        launcher.setAttribute('aria-expanded', String(open));
        widget.querySelectorAll('[data-guest-chat-open]').forEach(button => {
            button.setAttribute('aria-expanded', String(open));
            button.setAttribute('aria-controls', panel.id);
        });
        if (open) {
            window.setTimeout(() => {
                const target = conversationId ? replyForm.querySelector('textarea') : startForm.querySelector('input');
                target?.focus();
            }, 50);
        }
    }

    function renderMessage(message) {
        const item = document.createElement('article');
        item.className = `guest-chat-message ${message.sender_type === 'guest' ? 'is-guest' : 'is-owner'}`;
        const sender = document.createElement('strong');
        sender.textContent = message.sender_name;
        const body = document.createElement('p');
        body.textContent = message.message;
        const time = document.createElement('time');
        time.textContent = message.created_at;
        item.append(sender, body, time);
        messages.append(item);
        messages.scrollTop = messages.scrollHeight;
    }

    async function loadMessages() {
        if (!conversationId || loadingMessages) return;
        loadingMessages = true;
        const requestedConversationId = conversationId;
        try {
            const payload = await request(`${apiUrl}?action=messages&conversation_id=${encodeURIComponent(requestedConversationId)}&after=${lastMessageId}`);
            if (conversationId !== requestedConversationId) return;
            payload.messages.forEach(message => {
                renderMessage(message);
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
                showNotice('This conversation has been closed by the owner.');
            }
        } finally {
            loadingMessages = false;
        }
    }

    async function poll() {
        try {
            const status = await request(`${apiUrl}?action=status&house_id=${encodeURIComponent(houseId)}`);
            statusText.textContent = !status.available
                ? 'Guest chat is not available for this listing yet. Please use the inquiry form.'
                : status.online
                    ? 'Active now · replies may arrive live'
                    : 'Away · leave a message and we’ll email you when there’s a reply';
            widget.classList.toggle('is-owner-online', Boolean(status.online));
            startForm.querySelector('button[type="submit"]').disabled = !status.available;
        } catch {
            statusText.textContent = 'You can leave a message and return by email.';
        }
        try {
            await loadMessages();
        } catch (error) {
            showNotice(error.message, true);
        }
    }

    async function findCurrentConversation() {
        const payload = await request(`${apiUrl}?action=current&house_id=${encodeURIComponent(houseId)}&room_id=${encodeURIComponent(roomId)}`);
        if (!payload.conversation_id) return;
        conversationId = payload.conversation_id;
        startForm.hidden = true;
        thread.hidden = false;
        await loadMessages();
    }

    launcher.addEventListener('click', () => {
        setOpen(panel.hidden);
        if (!panel.hidden) poll();
    });
    document.querySelectorAll('[data-guest-chat-open]').forEach(button => {
        button.addEventListener('click', () => {
            setOpen(true);
            poll();
        });
    });
    closeButton.addEventListener('click', () => setOpen(false));

    startForm.addEventListener('submit', async event => {
        event.preventDefault();
        const submit = startForm.querySelector('button[type="submit"]');
        const values = new FormData(startForm);
        submit.disabled = true;
        showNotice('');
        try {
            const payload = await request(apiUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': csrfToken },
                body: new URLSearchParams({
                    action: 'start',
                    house_id: houseId,
                    room_id: roomId,
                    name: values.get('name'),
                    email: values.get('email'),
                    message: values.get('message')
                })
            });
            conversationId = payload.conversation_id;
            startForm.hidden = true;
            thread.hidden = false;
            await loadMessages();
            const emailNotices = [];
            emailNotices.push(payload.visitor_email_sent
                ? 'Your secure return link was emailed to you.'
                : 'The return-link email could not be sent; keep this browser session open.');
            if (!payload.owner_email_sent) emailNotices.push('The owner notification email could not be delivered.');
            showNotice(emailNotices.join(' '));
            poll();
        } catch (error) {
            showNotice(error.message, true);
        } finally {
            submit.disabled = false;
        }
    });

    replyForm.addEventListener('submit', async event => {
        event.preventDefault();
        const textarea = replyForm.querySelector('textarea');
        const button = replyForm.querySelector('button');
        const message = textarea.value.trim();
        if (!message) return;
        button.disabled = true;
        try {
            const payload = await request(apiUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': csrfToken },
                body: new URLSearchParams({ action: 'guest_send', conversation_id: conversationId, message })
            });
            textarea.value = '';
            await loadMessages();
            if (!payload.notification_sent) {
                showNotice('Message sent, but the owner notification email could not be delivered.');
            }
        } catch (error) {
            showNotice(error.message, true);
        } finally {
            button.disabled = false;
        }
    });

    async function initialize() {
        try {
            await findCurrentConversation();
        } catch (error) {
            showNotice(error.message, true);
        }
        if (window.location.hash === '#guest-chat') setOpen(true);
        await poll();
        pollTimer = window.setInterval(poll, 4000);
    }

    initialize();
    window.addEventListener('pagehide', () => {
        if (pollTimer) window.clearInterval(pollTimer);
    }, { once: true });
})();
