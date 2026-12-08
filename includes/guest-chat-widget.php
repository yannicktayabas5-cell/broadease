<?php
require_once __DIR__ . '/csrf.php';
$chatHouseId = (int) ($chatHouseId ?? 0);
$chatRoomId = isset($chatRoomId) ? (int) $chatRoomId : 0;
$chatHouseName = (string) ($chatHouseName ?? 'the boarding house');
?>
<?php if ($chatHouseId > 0 && !empty($hasGuestChat)): ?>
    <div class="guest-chat-widget"
        data-guest-chat
        data-house-id="<?= $chatHouseId ?>"
        data-room-id="<?= $chatRoomId ?>"
        data-house-name="<?= e($chatHouseName) ?>"
        data-api-url="<?= e(rtrim(BASE_URL, '/') . '/api/chat.php') ?>"
        data-csrf-token="<?= e(csrf_token()) ?>">
        <button class="guest-chat-launcher" type="button" aria-expanded="false" aria-controls="guest-chat-panel">
            <i class="bi bi-chat-dots-fill" aria-hidden="true"></i>
            <span>Chat with owner</span>
            <span class="guest-chat-presence-dot" aria-hidden="true"></span>
        </button>
        <section class="guest-chat-panel" id="guest-chat-panel" aria-label="Guest chat with the owner" hidden>
            <header class="guest-chat-header">
                <div>
                    <h2>Chat with the owner</h2>
                    <p data-chat-status>Checking owner availability…</p>
                </div>
                <button class="guest-chat-close" type="button" aria-label="Close chat">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>
            <div class="guest-chat-notice" data-chat-notice role="status" aria-live="polite" hidden></div>
            <form class="guest-chat-start-form" data-chat-start>
                <p class="guest-chat-intro">Ask about this <?= $chatRoomId > 0 ? 'room' : 'boarding house' ?>. Add your email so we can send you a secure link to return to the conversation.</p>
                <label for="guest-chat-name">Your name</label>
                <input class="form-control" id="guest-chat-name" name="name" maxlength="100" autocomplete="name" required>
                <label for="guest-chat-email">Email address</label>
                <input class="form-control" id="guest-chat-email" name="email" type="email" maxlength="120" autocomplete="email" required>
                <label for="guest-chat-first-message">Message</label>
                <textarea class="form-control" id="guest-chat-first-message" name="message" rows="3" maxlength="2000" required></textarea>
                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-send me-2" aria-hidden="true"></i>Start chat</button>
            </form>
            <div class="guest-chat-thread" data-chat-thread hidden>
                <div class="guest-chat-messages" data-chat-messages role="log" aria-live="polite" aria-relevant="additions"></div>
                <form class="guest-chat-reply-form" data-chat-reply>
                    <label class="visually-hidden" for="guest-chat-reply">Your message</label>
                    <textarea class="form-control" id="guest-chat-reply" name="message" rows="2" maxlength="2000" placeholder="Write a message…" required></textarea>
                    <button class="btn btn-primary" type="submit" aria-label="Send message"><i class="bi bi-send-fill" aria-hidden="true"></i></button>
                </form>
            </div>
        </section>
    </div>
    <script src="<?= e(rtrim(BASE_URL, '/') . '/assets/js/guest-chat.js') ?>?v=<?= filemtime(__DIR__ . '/../assets/js/guest-chat.js') ?>" defer></script>
<?php endif; ?>
