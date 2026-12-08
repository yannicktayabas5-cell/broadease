<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_owner();

$ownerId = (int) current_user()['id'];
$stmt = db()->prepare('SELECT cc.id, cc.visitor_name, cc.visitor_email, cc.status,
        cc.owner_unread_count, cc.updated_at, bh.name AS house_name, r.room_number,
        (SELECT cm.message FROM chat_messages cm WHERE cm.conversation_id = cc.id ORDER BY cm.id DESC LIMIT 1) AS last_message
    FROM chat_conversations cc
    JOIN boarding_houses bh ON bh.id = cc.house_id AND bh.owner_user_id = cc.owner_user_id
    LEFT JOIN rooms r ON r.id = cc.room_id
    WHERE cc.owner_user_id = :owner_id
    ORDER BY (cc.status = "open") DESC, cc.updated_at DESC, cc.id DESC');
$stmt->execute([':owner_id' => $ownerId]);
$conversations = $stmt->fetchAll();
$selectedId = filter_var($_GET['conversation_id'] ?? null, FILTER_VALIDATE_INT);
$selectedId = $selectedId ? (int) $selectedId : 0;
if ($selectedId && !array_filter($conversations, static function (array $conversation) use ($selectedId): bool {
    return (int) $conversation['id'] === $selectedId;
})) {
    $selectedId = 0;
}
if (!$selectedId && $conversations) {
    $selectedId = (int) $conversations[0]['id'];
}

$pageTitle = 'Messages';
require_once __DIR__ . '/../includes/header.php';
?>

<main class="page-section owner-messages-page">
    <div class="container">
        <header class="admin-page-heading">
            <div>
                <span class="section-kicker">Visitor conversations</span>
                <h1>Messages</h1>
                <p>Reply to guest questions here. Visitors can continue without creating an account and receive a secure email link to return.</p>
            </div>
        </header>

        <section class="owner-chat-workspace" data-owner-chat
            data-api-url="<?= e(rtrim(BASE_URL, '/') . '/api/chat.php') ?>"
            data-csrf-token="<?= e(csrf_token()) ?>"
            data-selected-id="<?= $selectedId ?>">
            <aside class="owner-chat-list" aria-label="Conversations">
                <header class="owner-chat-list-heading">
                    <h2>Inbox</h2>
                    <span><?= count($conversations) ?></span>
                </header>
                <div class="owner-chat-list-items" data-chat-list>
                    <?php if (!$conversations): ?>
                        <p class="owner-chat-empty-list">New guest conversations will show up here.</p>
                    <?php else: ?>
                        <?php foreach ($conversations as $conversation): ?>
                            <button class="owner-chat-list-item<?= (int) $conversation['id'] === $selectedId ? ' is-selected' : '' ?>"
                                type="button"
                                data-conversation-id="<?= (int) $conversation['id'] ?>"
                                data-name="<?= e($conversation['visitor_name']) ?>"
                                data-email="<?= e($conversation['visitor_email']) ?>"
                                data-house="<?= e($conversation['house_name']) ?>"
                                data-room="<?= e((string) ($conversation['room_number'] ?? '')) ?>"
                                aria-current="<?= (int) $conversation['id'] === $selectedId ? 'true' : 'false' ?>">
                                <span class="owner-chat-avatar" aria-hidden="true"><?= e(strtoupper(substr((string) $conversation['visitor_name'], 0, 1))) ?></span>
                                <span class="owner-chat-list-copy">
                                    <span class="owner-chat-list-topline">
                                        <strong><?= e($conversation['visitor_name']) ?></strong>
                                        <?php if ((int) $conversation['owner_unread_count'] > 0): ?>
                                            <span class="owner-chat-unread" aria-label="<?= (int) $conversation['owner_unread_count'] ?> unread messages"><?= (int) $conversation['owner_unread_count'] ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <small><?= e($conversation['house_name']) ?><?= $conversation['room_number'] !== null ? ' · Room ' . e((string) $conversation['room_number']) : '' ?></small>
                                    <span class="owner-chat-preview"><?= e((string) ($conversation['last_message'] ?? 'No messages yet')) ?></span>
                                </span>
                            </button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </aside>

            <div class="owner-chat-conversation">
                <?php if ($selectedId): ?>
                    <?php
                    $selected = null;
                    foreach ($conversations as $conversation) {
                        if ((int) $conversation['id'] === $selectedId) {
                            $selected = $conversation;
                            break;
                        }
                    }
                    ?>
                    <header class="owner-chat-conversation-header" data-chat-conversation-header>
                        <span class="owner-chat-avatar" aria-hidden="true" data-chat-avatar><?= e(strtoupper(substr((string) $selected['visitor_name'], 0, 1))) ?></span>
                        <div>
                            <h2 data-chat-visitor><?= e($selected['visitor_name']) ?></h2>
                            <p><a data-chat-email href="mailto:<?= e($selected['visitor_email']) ?>"><?= e($selected['visitor_email']) ?></a></p>
                            <small data-chat-property><?= e($selected['house_name']) ?><?= $selected['room_number'] !== null ? ' · Room ' . e((string) $selected['room_number']) : '' ?></small>
                        </div>
                        <span class="owner-chat-presence" data-owner-presence><i aria-hidden="true"></i>Active while this inbox is open</span>
                    </header>
                    <div class="owner-chat-notice" data-chat-notice role="status" aria-live="polite" hidden></div>
                    <div class="owner-chat-messages" data-chat-messages role="log" aria-live="polite" aria-relevant="additions"></div>
                    <form class="owner-chat-reply-form" data-chat-reply>
                        <label class="visually-hidden" for="owner-chat-reply">Reply to the visitor</label>
                        <textarea class="form-control" id="owner-chat-reply" name="message" rows="2" maxlength="2000" placeholder="Write a reply…" required></textarea>
                        <button class="btn btn-primary" type="submit"><i class="bi bi-send-fill me-1" aria-hidden="true"></i>Send</button>
                    </form>
                <?php else: ?>
                    <div class="owner-chat-no-selection">
                        <i class="bi bi-chat-square-text" aria-hidden="true"></i>
                        <h2>Select a conversation</h2>
                        <p>Choose a visitor from your inbox to read and reply.</p>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</main>
<script src="<?= e(rtrim(BASE_URL, '/') . '/assets/js/owner-chat.js') ?>" defer></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
