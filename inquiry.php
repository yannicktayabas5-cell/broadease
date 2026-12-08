<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $houseId = (int) ($_POST['house_id'] ?? 0);
    $returnPath = $houseId > 0 ? 'house.php?id=' . $houseId : 'listing.php';

    if (!isset($_POST['csrf_token']) || !verify_csrf($_POST['csrf_token'])) {
        set_flash('danger', 'Invalid request.');
        redirect($returnPath);
    }

    $roomId = (int) ($_POST['room_id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $contact = trim((string) ($_POST['contact'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));

    if ($roomId <= 0 || $name === '' || $contact === '' || $message === '') {
        set_flash('danger', 'Please fill in all inquiry details.');
        redirect($returnPath);
    }

    $roomStmt = db()->prepare('SELECT COUNT(*) FROM rooms WHERE id = :room_id' . ($houseId > 0 ? ' AND boarding_house_id = :house_id' : ''));
    $roomParams = [':room_id' => $roomId];
    if ($houseId > 0) {
        $roomParams[':house_id'] = $houseId;
    }
    $roomStmt->execute($roomParams);
    if ((int) $roomStmt->fetchColumn() !== 1) {
        set_flash('danger', 'Choose a room from this boarding house before sending your inquiry.');
        redirect($returnPath);
    }

    $stmt = db()->prepare('INSERT INTO inquiries (room_id, name, contact, message, status) VALUES (:room_id, :name, :contact, :message, "new")');
    $stmt->execute([
        ':room_id' => $roomId,
        ':name' => $name,
        ':contact' => $contact,
        ':message' => $message,
    ]);

    set_flash('success', 'Your inquiry has been sent successfully.');
    redirect($returnPath);
}

redirect('listing.php');
