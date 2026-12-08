<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

$conversationId = filter_var($_GET['conversation_id'] ?? null, FILTER_VALIDATE_INT);
$token = (string) ($_GET['token'] ?? '');
if (!$conversationId || $conversationId < 1 || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$stmt = db()->prepare('SELECT id, house_id, guest_token_hash, guest_token_expires_at
    FROM chat_conversations WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $conversationId]);
$conversation = $stmt->fetch();
$tokenHash = hash('sha256', $token);
$valid = $conversation
    && (int) $conversation['guest_token_expires_at'] >= time()
    && hash_equals((string) $conversation['guest_token_hash'], $tokenHash);
if (!$valid && $conversation) {
    $linkStmt = db()->prepare('SELECT COUNT(*) FROM chat_guest_links
        WHERE conversation_id = :conversation_id AND token_hash = :token_hash AND expires_at >= :now');
    $linkStmt->execute([
        ':conversation_id' => $conversationId,
        ':token_hash' => $tokenHash,
        ':now' => time(),
    ]);
    $valid = (int) $linkStmt->fetchColumn() === 1;
}
if (!$valid || !$conversation) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$_SESSION['guest_chat_access'][$conversationId] = $tokenHash;
$profileUrl = 'house.php?id=' . (int) $conversation['house_id'];
header('Location: ' . rtrim(BASE_URL, '/') . '/' . $profileUrl . '#guest-chat', true, 303);
exit;
