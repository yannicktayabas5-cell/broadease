<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/functions.php';

$stmt = db()->prepare('SELECT bh.id AS house_id, bh.name, bh.latitude, bh.longitude, bh.address, bh.cover_image, bh.category_id, c.name AS category_name, MIN(r.monthly_rate) AS lowest_rate, MIN(r.id) AS room_id
    FROM boarding_houses bh
    LEFT JOIN categories c ON c.id = bh.category_id
    LEFT JOIN rooms r ON r.boarding_house_id = bh.id AND r.status = "vacant"
    GROUP BY bh.id, bh.name, bh.latitude, bh.longitude, bh.address, bh.cover_image, bh.category_id, c.name
    ORDER BY bh.name ASC');
$stmt->execute();
$houses = $stmt->fetchAll();

$result = [];
foreach ($houses as $house) {
    $distance = haversine_km(campus_latitude(), campus_longitude(), (float) $house['latitude'], (float) $house['longitude']);
    $roomId = (int) ($house['room_id'] ?? 0);
    $coverFile = basename((string) ($house['cover_image'] ?? ''));
    $coverPath = __DIR__ . '/../uploads/houses/' . $coverFile;
    if ($coverFile !== '' && is_file($coverPath)) {
        $coverImage = rtrim(BASE_URL, '/') . '/uploads/houses/' . rawurlencode($coverFile);
    } else {
        $roomCover = $roomId > 0 ? get_cover_image_for_room($roomId) : null;
        $coverImage = $roomCover
            ? rtrim(BASE_URL, '/') . '/uploads/rooms/' . rawurlencode($roomCover)
            : rtrim(BASE_URL, '/') . '/assets/img/placeholder-room.svg';
    }
    $result[] = [
        'id' => (int) $house['house_id'],
        'name' => $house['name'],
        'address' => $house['address'],
        'latitude' => (float) $house['latitude'],
        'longitude' => (float) $house['longitude'],
        'category_name' => $house['category_name'] ?? 'General',
        'lowest_rate' => (float) ($house['lowest_rate'] ?? 0),
        'distance_km' => $distance,
        'distance_label' => format_distance($distance),
        'cover_image' => $coverImage,
        'room_id' => $roomId,
    ];
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
