<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function chat_api_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function chat_api_require_csrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
    if (!verify_csrf($token)) {
        chat_api_response(['error' => 'Your session expired. Refresh the page and try again.'], 403);
    }
}

function chat_owner_id(): ?int
{
    $user = current_user();
    if (!$user || ($user['role'] ?? null) !== 'owner') {
        return null;
    }

    $stmt = db()->prepare('SELECT role, session_version, email_verified_at, password_reset_required
        FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $user['id']]);
    $account = $stmt->fetch();
    if (!$account || $account['role'] !== 'owner'
        || (int) $account['session_version'] !== (int) ($user['session_version'] ?? 0)
        || empty($account['email_verified_at'])
        || (int) $account['password_reset_required'] === 1) {
        return null;
    }
    return (int) $user['id'];
}

function chat_conversation(int $conversationId): ?array
{
    $stmt = db()->prepare('SELECT cc.*, bh.name AS house_name, u.name AS owner_name
        FROM chat_conversations cc
        JOIN boarding_houses bh ON bh.id = cc.house_id AND bh.owner_user_id = cc.owner_user_id
        JOIN users u ON u.id = cc.owner_user_id
        WHERE cc.id = :id LIMIT 1');
    $stmt->execute([':id' => $conversationId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function chat_authorize_conversation(array $conversation): bool
{
    $ownerId = chat_owner_id();
    if ($ownerId !== null) {
        return $ownerId === (int) $conversation['owner_user_id'];
    }

    $conversationId = (int) $conversation['id'];
    $sessionTokenHash = $_SESSION['guest_chat_access'][$conversationId] ?? '';
    if (!is_string($sessionTokenHash)) {
        return false;
    }
    if (hash_equals((string) $conversation['guest_token_hash'], $sessionTokenHash)
        && (int) $conversation['guest_token_expires_at'] >= time()) {
        return true;
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM chat_guest_links
        WHERE conversation_id = :conversation_id AND token_hash = :token_hash AND expires_at >= :now');
    $stmt->execute([
        ':conversation_id' => $conversationId,
        ':token_hash' => $sessionTokenHash,
        ':now' => time(),
    ]);
    return (int) $stmt->fetchColumn() === 1;
}

function chat_send_email(string $recipient, string $subject, string $body): bool
{
    return send_guest_chat_email($recipient, $subject, $body);
}

function chat_store_message(int $conversationId, string $senderType, ?int $senderUserId, string $message): int
{
    $stmt = db()->prepare('INSERT INTO chat_messages (conversation_id, sender_type, sender_user_id, message)
        VALUES (:conversation_id, :sender_type, :sender_user_id, :message)');
    $stmt->execute([
        ':conversation_id' => $conversationId,
        ':sender_type' => $senderType,
        ':sender_user_id' => $senderUserId,
        ':message' => $message,
    ]);
    return (int) db()->lastInsertId();
}

function chat_message_payload(array $message): array
{
    return [
        'id' => (int) $message['id'],
        'sender_type' => (string) $message['sender_type'],
        'sender_name' => $message['sender_type'] === 'owner'
            ? (string) ($message['owner_name'] ?? 'Owner')
            : (string) ($message['visitor_name'] ?? 'Visitor'),
        'message' => (string) $message['message'],
        'created_at' => (string) $message['created_at'],
    ];
}

function chat_text_length(string $value): int
{
    $length = preg_match_all('/./us', $value);
    return $length === false ? PHP_INT_MAX : $length;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''));
$pdo = db();

if ($method === 'GET' && $action === 'status') {
    $houseId = filter_var($_GET['house_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$houseId || $houseId < 1) {
        chat_api_response(['error' => 'Choose a valid boarding house.'], 422);
    }
    $stmt = $pdo->prepare('SELECT u.last_seen_at
        FROM boarding_houses bh
        JOIN users u ON u.id = bh.owner_user_id AND u.role = "owner" AND u.email_verified_at IS NOT NULL
        WHERE bh.id = :house_id LIMIT 1');
    $stmt->execute([':house_id' => $houseId]);
    $lastSeen = $stmt->fetchColumn();
    $lastSeenAt = is_numeric($lastSeen) ? (int) $lastSeen : false;
    chat_api_response([
        'available' => $lastSeen !== false,
        'online' => $lastSeenAt !== false && $lastSeenAt >= time() - 180,
    ]);
}

if ($method === 'GET' && $action === 'unread_count') {
    $ownerId = chat_owner_id();
    if ($ownerId === null) {
        chat_api_response(['error' => 'Owner access is required.'], 403);
    }
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(cc.owner_unread_count), 0)
        FROM chat_conversations cc
        JOIN boarding_houses bh ON bh.id = cc.house_id AND bh.owner_user_id = cc.owner_user_id
        WHERE cc.owner_user_id = :owner_id');
    $stmt->execute([':owner_id' => $ownerId]);
    chat_api_response(['unread_count' => (int) $stmt->fetchColumn()]);
}

if ($method === 'GET' && $action === 'current') {
    $houseId = filter_var($_GET['house_id'] ?? null, FILTER_VALIDATE_INT);
    $roomId = filter_var($_GET['room_id'] ?? null, FILTER_VALIDATE_INT);
    $access = $_SESSION['guest_chat_access'] ?? [];
    if ($houseId && is_array($access)) {
        foreach (array_slice(array_reverse(array_keys($access)), 0, 20) as $conversationId) {
            $conversation = chat_conversation((int) $conversationId);
            if ($conversation
                && (int) $conversation['house_id'] === $houseId
                && (!$roomId || $roomId === 0 || $conversation['room_id'] === null
                    || (int) $conversation['room_id'] === (int) $roomId)
                && chat_authorize_conversation($conversation)) {
                chat_api_response(['conversation_id' => (int) $conversation['id']]);
            }
        }
    }
    chat_api_response(['conversation_id' => null]);
}

if ($method === 'GET' && $action === 'messages') {
    $conversationId = filter_var($_GET['conversation_id'] ?? null, FILTER_VALIDATE_INT);
    $afterId = max(0, (int) ($_GET['after'] ?? 0));
    if (!$conversationId || $conversationId < 1) {
        chat_api_response(['error' => 'Conversation not found.'], 404);
    }
    $conversation = chat_conversation((int) $conversationId);
    if (!$conversation || !chat_authorize_conversation($conversation)) {
        chat_api_response(['error' => 'Conversation not found or access has expired.'], 404);
    }

    $ownerId = chat_owner_id();
    $stmt = $pdo->prepare('SELECT cm.id, cm.sender_type, cm.message, cm.created_at,
            cc.visitor_name, owner.name AS owner_name
        FROM chat_messages cm
        JOIN chat_conversations cc ON cc.id = cm.conversation_id
        LEFT JOIN users owner ON owner.id = cm.sender_user_id
        WHERE cm.conversation_id = :conversation_id AND cm.id > :after_id
        ORDER BY cm.id ASC LIMIT 100');
    $stmt->execute([':conversation_id' => (int) $conversationId, ':after_id' => $afterId]);
    $messages = array_map(
        static function (array $row): array {
            return chat_message_payload($row);
        },
        $stmt->fetchAll()
    );

    chat_api_response(['messages' => $messages, 'status' => (string) $conversation['status']]);
}

if ($method !== 'POST') {
    chat_api_response(['error' => 'Unsupported request.'], 405);
}

chat_api_require_csrf();

if ($action === 'mark_read') {
    $conversationId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$conversationId || $conversationId < 1) {
        chat_api_response(['error' => 'Conversation not found.'], 404);
    }
    $conversation = chat_conversation((int) $conversationId);
    if (!$conversation || !chat_authorize_conversation($conversation)) {
        chat_api_response(['error' => 'Conversation not found or access has expired.'], 404);
    }
    $ownerId = chat_owner_id();
    if ($ownerId !== null) {
        $markRead = $pdo->prepare('UPDATE chat_conversations SET owner_unread_count = 0
            WHERE id = :id AND owner_user_id = :owner_id
                AND EXISTS (SELECT 1 FROM boarding_houses bh WHERE bh.id = chat_conversations.house_id
                    AND bh.owner_user_id = chat_conversations.owner_user_id)');
        $markRead->execute([':id' => (int) $conversationId, ':owner_id' => $ownerId]);
    } else {
        $markRead = $pdo->prepare('UPDATE chat_conversations SET guest_unread_count = 0
            WHERE id = :id AND EXISTS (SELECT 1 FROM boarding_houses bh
                WHERE bh.id = chat_conversations.house_id AND bh.owner_user_id = chat_conversations.owner_user_id)');
        $markRead->execute([':id' => (int) $conversationId]);
    }
    chat_api_response(['marked_read' => true]);
}

if ($action === 'start') {
    $houseId = filter_var($_POST['house_id'] ?? null, FILTER_VALIDATE_INT);
    $roomRaw = trim((string) ($_POST['room_id'] ?? '0'));
    $roomId = $roomRaw === '' ? 0 : filter_var($roomRaw, FILTER_VALIDATE_INT);
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    if (!$houseId || $houseId < 1 || $roomId === false || $roomId < 0
        || chat_text_length($name) < 2 || chat_text_length($name) > 100
        || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120
        || chat_text_length($message) < 1 || chat_text_length($message) > 2000) {
        chat_api_response(['error' => 'Enter your name, a valid email address, and a message of up to 2,000 characters.'], 422);
    }
    $lastStart = (int) ($_SESSION['guest_chat_last_start'] ?? 0);
    if ($lastStart > time() - 10) {
        chat_api_response(['error' => 'Please wait a few seconds before starting another chat.'], 429);
    }

    $houseStmt = $pdo->prepare('SELECT bh.id, bh.name, bh.owner_user_id, u.email AS owner_email, u.name AS owner_name
        FROM boarding_houses bh
        JOIN users u ON u.id = bh.owner_user_id AND u.role = "owner" AND u.email_verified_at IS NOT NULL
        WHERE bh.id = :house_id LIMIT 1');
    $houseStmt->execute([':house_id' => $houseId]);
    $house = $houseStmt->fetch();
    if (!$house) {
        chat_api_response(['error' => 'This house is not connected to an owner account yet.'], 409);
    }
    if ($roomId && $roomId > 0) {
        $roomStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE id = :room_id AND boarding_house_id = :house_id');
        $roomStmt->execute([':room_id' => $roomId, ':house_id' => $houseId]);
        if ((int) $roomStmt->fetchColumn() !== 1) {
            chat_api_response(['error' => 'That room does not belong to this boarding house.'], 422);
        }
    } else {
        $roomId = null;
    }

    $token = bin2hex(random_bytes(32));
    $now = time();
    $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare('INSERT INTO chat_conversations
            (house_id, room_id, owner_user_id, visitor_name, visitor_email, guest_token_hash,
             guest_token_expires_at, last_guest_message_at)
            VALUES (:house_id, :room_id, :owner_user_id, :visitor_name, :visitor_email, :guest_token_hash,
                :guest_token_expires_at, :last_guest_message_at)');
        $insert->execute([
            ':house_id' => $houseId,
            ':room_id' => $roomId,
            ':owner_user_id' => (int) $house['owner_user_id'],
            ':visitor_name' => $name,
            ':visitor_email' => $email,
            ':guest_token_hash' => hash('sha256', $token),
            ':guest_token_expires_at' => $now + 90 * 86400,
            ':last_guest_message_at' => $now,
        ]);
        $conversationId = (int) $pdo->lastInsertId();
        chat_store_message($conversationId, 'guest', null, $message);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $_SESSION['guest_chat_access'][$conversationId] = hash('sha256', $token);
    $_SESSION['guest_chat_last_start'] = $now;
    if (count($_SESSION['guest_chat_access']) > 20) {
        $_SESSION['guest_chat_access'] = array_slice($_SESSION['guest_chat_access'], -20, null, true);
    }
    session_write_close();

    $returnUrl = rtrim(BASE_URL, '/') . '/guest-chat.php?conversation_id=' . $conversationId . '&token=' . rawurlencode($token);
    $visitorEmailSent = chat_send_email(
        $email,
        'Your secure BoardEase guest chat link',
        "Hello {$name},\n\n"
            . "Your message to {$house['name']} has been received. Use this secure link to return to the conversation and read the owner's replies:\n\n"
            . $returnUrl . "\n\n"
            . "This private link expires in 90 days. Do not share it with anyone else.\n"
    );
    $ownerEmailSent = chat_send_email(
        (string) $house['owner_email'],
        'New visitor message on BoardEase',
        "Hello {$house['owner_name']},\n\n"
            . "{$name} sent a message about {$house['name']}:\n\n"
            . $message . "\n\n"
            . "Reply from your BoardEase Messages inbox: " . rtrim(BASE_URL, '/') . "/admin/messages.php?conversation_id={$conversationId}\n"
    );
    chat_api_response([
        'conversation_id' => $conversationId,
        'visitor_email_sent' => $visitorEmailSent,
        'owner_email_sent' => $ownerEmailSent,
    ], 201);
}

if ($action === 'guest_send' || $action === 'owner_send') {
    $conversationId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT);
    $message = trim((string) ($_POST['message'] ?? ''));
    if (!$conversationId || $conversationId < 1 || chat_text_length($message) < 1 || chat_text_length($message) > 2000) {
        chat_api_response(['error' => 'Enter a message of up to 2,000 characters.'], 422);
    }
    $conversation = chat_conversation((int) $conversationId);
    $ownerId = chat_owner_id();
    if (!$conversation || !chat_authorize_conversation($conversation)) {
        chat_api_response(['error' => 'Conversation not found or access has expired.'], 404);
    }
    if ($conversation['status'] !== 'open') {
        chat_api_response(['error' => 'This conversation has been closed.'], 409);
    }

    $isOwnerMessage = $action === 'owner_send';
    if ($isOwnerMessage !== ($ownerId !== null)) {
        chat_api_response(['error' => 'You are not allowed to send messages in this conversation.'], 403);
    }
    $now = time();
    if (!$isOwnerMessage && $now - (int) $conversation['last_guest_message_at'] < 2) {
        chat_api_response(['error' => 'Please wait a moment before sending another message.'], 429);
    }
    if ($isOwnerMessage && $ownerId !== (int) $conversation['owner_user_id']) {
        chat_api_response(['error' => 'You do not have access to this conversation.'], 403);
    }

    $guestToken = $isOwnerMessage ? bin2hex(random_bytes(32)) : null;
    $guestTokenHash = $guestToken !== null ? hash('sha256', $guestToken) : null;
    $tokenExpiry = $now + 90 * 86400;
    $pdo->beginTransaction();
    try {
        chat_store_message((int) $conversationId, $isOwnerMessage ? 'owner' : 'guest', $isOwnerMessage ? $ownerId : null, $message);
        if ($isOwnerMessage) {
            $update = $pdo->prepare('UPDATE chat_conversations SET guest_unread_count = guest_unread_count + 1,
                last_owner_message_at = :now, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND owner_user_id = :owner_id
                    AND EXISTS (SELECT 1 FROM boarding_houses bh WHERE bh.id = chat_conversations.house_id
                        AND bh.owner_user_id = chat_conversations.owner_user_id)');
            $update->execute([':now' => $now, ':id' => (int) $conversationId, ':owner_id' => $ownerId]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                chat_api_response(['error' => 'This conversation is no longer assigned to your account.'], 409);
            }
            $linkInsert = $pdo->prepare('INSERT INTO chat_guest_links (conversation_id, token_hash, expires_at)
                VALUES (:conversation_id, :token_hash, :expires_at)');
            $linkInsert->execute([
                ':conversation_id' => (int) $conversationId,
                ':token_hash' => $guestTokenHash,
                ':expires_at' => $tokenExpiry,
            ]);
        } else {
            $update = $pdo->prepare('UPDATE chat_conversations SET owner_unread_count = owner_unread_count + 1,
                last_guest_message_at = :now, guest_token_expires_at = :expires_at, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND EXISTS (SELECT 1 FROM boarding_houses bh
                    WHERE bh.id = chat_conversations.house_id AND bh.owner_user_id = chat_conversations.owner_user_id)');
            $update->execute([
                ':now' => $now,
                ':expires_at' => $now + 90 * 86400,
                ':id' => (int) $conversationId,
            ]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                chat_api_response(['error' => 'This conversation is no longer available.'], 409);
            }
            $sessionTokenHash = $_SESSION['guest_chat_access'][(int) $conversationId] ?? '';
            if (is_string($sessionTokenHash)) {
                $renewLink = $pdo->prepare('UPDATE chat_guest_links SET expires_at = :expires_at
                    WHERE conversation_id = :conversation_id AND token_hash = :token_hash');
                $renewLink->execute([
                    ':expires_at' => $now + 90 * 86400,
                    ':conversation_id' => (int) $conversationId,
                    ':token_hash' => $sessionTokenHash,
                ]);
            }
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    session_write_close();
    if ($isOwnerMessage) {
        $url = rtrim(BASE_URL, '/') . '/guest-chat.php?conversation_id=' . (int) $conversationId
            . '&token=' . rawurlencode((string) $guestToken);
        $guestEmailSent = chat_send_email(
            (string) $conversation['visitor_email'],
            'The owner replied to your BoardEase chat',
            "Hello {$conversation['visitor_name']},\n\n"
                . "The owner of {$conversation['house_name']} replied to your conversation. Open your secure chat link to read the reply:\n\n"
                . $url . "\n"
        );
        chat_api_response(['sent' => true, 'notification_sent' => $guestEmailSent]);
    }

    $ownerStmt = $pdo->prepare('SELECT email, name FROM users WHERE id = :id LIMIT 1');
    $ownerStmt->execute([':id' => (int) $conversation['owner_user_id']]);
    $owner = $ownerStmt->fetch();
    $ownerEmailSent = $owner ? chat_send_email(
        (string) $owner['email'],
        'New visitor message on BoardEase',
        "Hello {$owner['name']},\n\n"
            . "{$conversation['visitor_name']} sent a new message about {$conversation['house_name']}:\n\n"
            . $message . "\n\n"
            . "Reply from your BoardEase Messages inbox: " . rtrim(BASE_URL, '/') . "/admin/messages.php?conversation_id={$conversationId}\n"
    ) : false;
    chat_api_response(['sent' => true, 'notification_sent' => $ownerEmailSent]);
}

if ($action === 'owner_heartbeat') {
    $ownerId = chat_owner_id();
    if ($ownerId === null) {
        chat_api_response(['error' => 'Only verified owners can update chat presence.'], 403);
    }
    $stmt = $pdo->prepare('UPDATE users SET last_seen_at = :now WHERE id = :id AND role = "owner"');
    $stmt->execute([':now' => time(), ':id' => $ownerId]);
    chat_api_response(['updated' => true]);
}

chat_api_response(['error' => 'Unknown chat action.'], 404);
