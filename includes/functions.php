<?php
require_once __DIR__ . '/../config/db.php';

const IMAGE_UPLOAD_MAX_BYTES = 10 * 1024 * 1024;
const IMAGE_UPLOAD_MAX_MB = 10;

function set_flash(string $type, string $message): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function e(string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function smtp_mail_is_configured(): bool
{
    $baseUrl = defined('BASE_URL') ? parse_url(BASE_URL) : false;
    return defined('MAIL_SMTP_HOST')
        && is_string(MAIL_SMTP_HOST)
        && preg_match('/^[a-z0-9.-]+$/i', MAIL_SMTP_HOST) === 1
        && defined('MAIL_SMTP_PORT')
        && is_numeric(MAIL_SMTP_PORT)
        && (int) MAIL_SMTP_PORT > 0
        && (int) MAIL_SMTP_PORT <= 65535
        && defined('MAIL_SMTP_USERNAME')
        && filter_var(MAIL_SMTP_USERNAME, FILTER_VALIDATE_EMAIL) !== false
        && defined('MAIL_SMTP_PASSWORD')
        && is_string(MAIL_SMTP_PASSWORD)
        && trim(MAIL_SMTP_PASSWORD) !== ''
        && defined('MAIL_FROM_EMAIL')
        && filter_var(MAIL_FROM_EMAIL, FILTER_VALIDATE_EMAIL) !== false
        && is_array($baseUrl)
        && in_array(strtolower((string) ($baseUrl['scheme'] ?? '')), ['http', 'https'], true)
        && !empty($baseUrl['host']);
}

function owner_verification_mail_is_configured(): bool
{
    return smtp_mail_is_configured();
}

function smtp_read_response($socket): int
{
    for ($lineCount = 0; $lineCount < 100; $lineCount++) {
        $line = fgets($socket, 515);
        if ($line === false || !preg_match('/^([0-9]{3})([ -])/', $line, $matches)) {
            throw new RuntimeException('The SMTP server returned an invalid response.');
        }

        if ($matches[2] === ' ') {
            return (int) $matches[1];
        }
    }

    throw new RuntimeException('The SMTP server response was too long.');
}

function smtp_expect_response($socket, array $expectedCodes): void
{
    $responseCode = smtp_read_response($socket);
    if (!in_array($responseCode, $expectedCodes, true)) {
        throw new RuntimeException('The SMTP server rejected a mail-delivery step (code ' . $responseCode . ').');
    }
}

function smtp_send_command($socket, string $command, array $expectedCodes): void
{
    $command .= "\r\n";
    $length = strlen($command);
    $written = 0;
    while ($written < $length) {
        $result = fwrite($socket, substr($command, $written));
        if ($result === false || $result === 0) {
            throw new RuntimeException('Could not write to the SMTP server.');
        }
        $written += $result;
    }

    smtp_expect_response($socket, $expectedCodes);
}

function smtp_send_message(string $recipient, string $subject, string $message, string $fromName): bool
{
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => MAIL_SMTP_HOST,
            'SNI_enabled' => true,
        ],
    ]);
    $socket = @stream_socket_client(
        'tcp://' . MAIL_SMTP_HOST . ':' . (int) MAIL_SMTP_PORT,
        $errorCode,
        $errorMessage,
        20,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if (!is_resource($socket)) {
        throw new RuntimeException('Could not connect to the SMTP server (code ' . (int) $errorCode . ').');
    }

    try {
        stream_set_timeout($socket, 20);
        smtp_expect_response($socket, [220]);
        $host = (string) (parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost');
        smtp_send_command($socket, 'EHLO ' . $host, [250]);
        smtp_send_command($socket, 'STARTTLS', [220]);

        if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
            throw new RuntimeException('Could not establish a secure SMTP connection.');
        }

        smtp_send_command($socket, 'EHLO ' . $host, [250]);
        smtp_send_command($socket, 'AUTH LOGIN', [334]);
        smtp_send_command($socket, base64_encode(MAIL_SMTP_USERNAME), [334]);
        smtp_send_command($socket, base64_encode(MAIL_SMTP_PASSWORD), [235]);
        smtp_send_command($socket, 'MAIL FROM:<' . MAIL_FROM_EMAIL . '>', [250]);
        smtp_send_command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
        smtp_send_command($socket, 'DATA', [354]);

        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $body = str_replace(["\r\n", "\r"], "\n", $message);
        $body = preg_replace('/(?m)^\./', '..', $body);
        $data = implode("\r\n", [
            'From: ' . $encodedFromName . ' <' . MAIL_FROM_EMAIL . '>',
            'To: <' . $recipient . '>',
            'Subject: ' . $subject,
            'Date: ' . date(DATE_RFC2822),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            '',
            str_replace("\n", "\r\n", $body),
            '.',
            '',
        ]);
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $result = fwrite($socket, substr($data, $written));
            if ($result === false || $result === 0) {
                throw new RuntimeException('Could not send the verification message.');
            }
            $written += $result;
        }
        smtp_expect_response($socket, [250]);
        return true;
    } finally {
        fclose($socket);
    }
}

function send_owner_verification_email(string $email, string $token): bool
{
    if (!smtp_mail_is_configured()) {
        throw new RuntimeException('Configure Gmail SMTP credentials, MAIL_FROM_EMAIL, and an absolute BASE_URL before sending verification emails.');
    }

    $fromName = defined('MAIL_FROM_NAME') ? trim(MAIL_FROM_NAME) : APP_NAME;
    $fromName = preg_replace('/[\r\n]+/', '', $fromName);
    $verificationUrl = rtrim(BASE_URL, '/') . '/verify-email.php?token=' . rawurlencode($token);
    $subject = 'Verify your BoardEase owner account';
    $message = "Hello,\n\n"
        . "Verify your email address to activate your BoardEase owner account. This link expires in 24 hours and can only be used once:\n\n"
        . $verificationUrl . "\n\n"
        . "If you did not create this account, you can ignore this message.\n";

    try {
        return smtp_send_message($email, $subject, $message, $fromName);
    } catch (RuntimeException $exception) {
        error_log('BoardEase verification email delivery failed: ' . $exception->getMessage());
        return false;
    }
}

function send_owner_password_reset_email(string $email, string $token): bool
{
    if (!smtp_mail_is_configured()) {
        throw new RuntimeException('Configure Gmail SMTP credentials, MAIL_FROM_EMAIL, and an absolute BASE_URL before sending password reset emails.');
    }

    $fromName = defined('MAIL_FROM_NAME') ? trim(MAIL_FROM_NAME) : APP_NAME;
    $fromName = preg_replace('/[\r\n]+/', '', $fromName);
    $resetUrl = rtrim(BASE_URL, '/') . '/reset-password.php?token=' . rawurlencode($token);
    $subject = 'Reset your BoardEase password';
    $message = "Hello,\n\n"
        . "A request was made to reset the password for your BoardEase owner account. Use this link within 1 hour; it can only be used once:\n\n"
        . $resetUrl . "\n\n"
        . "If you did not request this, you can ignore this message. Your password will not change unless the link is used.\n";

    try {
        return smtp_send_message($email, $subject, $message, $fromName);
    } catch (RuntimeException $exception) {
        error_log('BoardEase password reset email delivery failed: ' . $exception->getMessage());
        return false;
    }
}

function send_guest_chat_email(string $email, string $subject, string $message): bool
{
    if (!smtp_mail_is_configured()) {
        error_log('BoardEase guest chat email was not sent because SMTP is not configured.');
        return false;
    }

    $fromName = defined('MAIL_FROM_NAME') ? trim(MAIL_FROM_NAME) : APP_NAME;
    $fromName = preg_replace('/[\r\n]+/', '', $fromName);
    try {
        return smtp_send_message($email, $subject, $message, $fromName);
    } catch (RuntimeException $exception) {
        error_log('BoardEase guest chat email delivery failed: ' . $exception->getMessage());
        return false;
    }
}

function redirect(string $path): void
{
    header('Location: ' . rtrim(BASE_URL, '/') . '/' . ltrim($path, '/'));
    exit;
}

function site_setting(string $key, string $fallback = ''): string
{
    static $settings = null;
    if ($settings === null) {
        $settings = [];
        foreach (db()->query('SELECT setting_key, setting_value FROM app_settings')->fetchAll() as $row) {
            $settings[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
    }

    return $settings[$key] ?? $fallback;
}

function campus_name(): string
{
    return site_setting('campus_name', CAMPUS_NAME);
}

function campus_latitude(): float
{
    $value = site_setting('campus_latitude', (string) CAMPUS_LAT);
    return is_numeric($value) ? (float) $value : (float) CAMPUS_LAT;
}

function campus_longitude(): float
{
    $value = site_setting('campus_longitude', (string) CAMPUS_LNG);
    return is_numeric($value) ? (float) $value : (float) CAMPUS_LNG;
}

function site_hero_image_url(): ?string
{
    $fileName = basename(site_setting('hero_image'));
    if ($fileName === '' || !preg_match('/^[a-f0-9]{16}\.(jpg|png|webp)$/', $fileName)) {
        return null;
    }

    $path = __DIR__ . '/../uploads/site/' . $fileName;
    return is_file($path) ? rtrim(BASE_URL, '/') . '/uploads/site/' . rawurlencode($fileName) : null;
}

function safe_external_url(?string $url): ?string
{
    $url = trim((string) $url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
        || empty($parts['host'])) {
        return null;
    }
    return $url;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? null) === 'admin';
}

function is_owner(): bool
{
    return (current_user()['role'] ?? null) === 'owner';
}

function require_owner(): void
{
    require_login();
    if (!is_owner()) {
        set_flash('danger', 'Only boarding house owners can manage properties.');
        redirect(is_admin() ? 'admin/dashboard.php' : 'login.php');
    }
}

function can_manage_house(int $houseId): bool
{
    $user = current_user();
    if (!$user || ($user['role'] ?? null) !== 'owner' || $houseId <= 0) {
        return false;
    }

    $stmt = db()->prepare('SELECT COUNT(*) FROM boarding_houses WHERE id = :id AND owner_user_id = :owner_id');
    $stmt->execute([':id' => $houseId, ':owner_id' => (int) $user['id']]);
    return (int) $stmt->fetchColumn() === 1;
}

function require_house_access(int $houseId, string $returnPath = 'admin/houses/index.php'): void
{
    require_owner();
    if (!can_manage_house($houseId)) {
        set_flash('danger', 'You do not have access to that boarding house.');
        redirect($returnPath);
    }
}

function require_room_access(int $roomId, string $returnPath = 'admin/rooms/index.php'): void
{
    require_owner();
    $stmt = db()->prepare('SELECT boarding_house_id FROM rooms WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $roomId]);
    $houseId = $stmt->fetchColumn();
    if ($houseId === false || !can_manage_house((int) $houseId)) {
        set_flash('danger', 'You do not have access to that room.');
        redirect($returnPath);
    }
}

function house_scope_sql(string $houseAlias = 'bh'): string
{
    return $houseAlias . '.owner_user_id = ' . (int) (current_user()['id'] ?? 0);
}

function format_money(float $amount): string
{
    return '₱' . number_format($amount, 2, '.', ',');
}

function format_date(string $date): string
{
    if (!$date || $date === '0000-00-00') {
        return '-';
    }

    $timestamp = strtotime($date);
    return $timestamp ? date('M j, Y', $timestamp) : '-';
}

function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthRadius = 6371;
    $lat1Rad = deg2rad($lat1);
    $lng1Rad = deg2rad($lng1);
    $lat2Rad = deg2rad($lat2);
    $lng2Rad = deg2rad($lng2);

    $dLat = $lat2Rad - $lat1Rad;
    $dLng = $lng2Rad - $lng1Rad;

    $a = sin($dLat / 2) * sin($dLat / 2)
        + cos($lat1Rad) * cos($lat2Rad)
        * sin($dLng / 2) * sin($dLng / 2);

    $c = 2 * asin(sqrt($a));
    return $earthRadius * $c;
}

function get_categories(): array
{
    $stmt = db()->query('SELECT * FROM categories ORDER BY name ASC');
    return $stmt->fetchAll();
}

function get_category_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM categories WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_room_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT r.*, bh.name AS house_name, bh.address, bh.latitude, bh.longitude, c.name AS category_name
        FROM rooms r
        JOIN boarding_houses bh ON bh.id = r.boarding_house_id
        LEFT JOIN categories c ON c.id = bh.category_id
        WHERE r.id = :id
        LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $row['distance_km'] = haversine_km(campus_latitude(), campus_longitude(), (float) ($row['latitude'] ?? 0), (float) ($row['longitude'] ?? 0));
    return $row;
}

function get_amenities(array $room): array
{
    $amenities = [];
    if (!empty($room['has_own_cr'])) $amenities[] = 'Own CR';
    if (!empty($room['has_wifi'])) $amenities[] = 'WiFi';
    if (!empty($room['water_electricity_included'])) $amenities[] = 'Water & Electricity';
    if (!empty($room['allows_cooking'])) $amenities[] = 'Cooking';
    if (!empty($room['has_aircon'])) $amenities[] = 'Aircon';
    return $amenities;
}

function get_room_images(int $roomId): array
{
    $stmt = db()->prepare('SELECT * FROM room_images WHERE room_id = :room_id ORDER BY is_cover DESC, id ASC');
    $stmt->execute([':room_id' => $roomId]);
    $images = [];
    $uploadDir = __DIR__ . '/../uploads/rooms/';

    foreach ($stmt->fetchAll() as $image) {
        $fileName = basename((string) $image['file_name']);
        if ($fileName !== '' && is_file($uploadDir . $fileName)) {
            $image['file_name'] = $fileName;
            $images[] = $image;
        }
    }

    return $images;
}

function get_cover_image_for_room(int $roomId): ?string
{
    $images = get_room_images($roomId);
    foreach ($images as $image) {
        if ((int) $image['is_cover'] === 1) {
            return $image['file_name'];
        }
    }
    return $images[0]['file_name'] ?? null;
}

function room_status_badge(string $status): string
{
    $map = [
        'vacant' => 'success',
        'occupied' => 'secondary',
    ];
    return $map[$status] ?? 'secondary';
}

function handle_image_upload(array $file, string $targetDir): string
{
    if (isset($file['error']) && is_int($file['error'])
        && in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new RuntimeException('The image exceeds the hosting server upload limit. The host may allow less than 10 MB per image.');
    }

    if (!isset($file['error']) || !is_int($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed.');
    }

    if (!isset($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('Invalid file upload.');
    }

    if (!isset($file['size']) || !is_numeric($file['size']) || (int) $file['size'] <= 0
        || (int) $file['size'] > IMAGE_UPLOAD_MAX_BYTES) {
        throw new RuntimeException('Image must be ' . IMAGE_UPLOAD_MAX_MB . ' MB or smaller.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => ['extension' => 'jpg', 'type' => IMAGETYPE_JPEG],
        'image/png' => ['extension' => 'png', 'type' => IMAGETYPE_PNG],
        'image/webp' => ['extension' => 'webp', 'type' => IMAGETYPE_WEBP],
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG, PNG, and WebP are allowed.');
    }

    $imageInfo = getimagesize($file['tmp_name']);
    if ($imageInfo === false || $imageInfo[2] !== $allowed[$mime]['type']) {
        throw new RuntimeException('The uploaded file is not a valid image.');
    }

    if ($imageInfo[0] * $imageInfo[1] > 25000000) {
        throw new RuntimeException('Image dimensions must not exceed 25 megapixels.');
    }

    $extension = $allowed[$mime]['extension'];
    $newName = bin2hex(random_bytes(8)) . '.' . $extension;
    $targetPath = rtrim($targetDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $newName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        throw new RuntimeException('Could not save the uploaded image.');
    }

    return $newName;
}

function delete_file_if_exists(string $path): void
{
    if ($path && file_exists($path)) {
        unlink($path);
    }
}

function ensure_upload_dirs(): void
{
    $projectRoot = dirname(__DIR__);
    foreach (['uploads/houses', 'uploads/rooms', 'uploads/site'] as $dir) {
        $path = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir);
        if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
            throw new RuntimeException('Could not create the image upload directory.');
        }
    }
}

function format_distance(float $distanceKm): string
{
    if ($distanceKm < 1) {
        return round($distanceKm * 1000) . ' m from ' . campus_name();
    }
    return number_format($distanceKm, 1) . ' km from ' . campus_name();
}

function get_public_rooms(array $filters = []): array
{
    $sql = 'SELECT r.*, bh.name AS house_name, bh.address, bh.latitude AS house_lat, bh.longitude AS house_lng, c.name AS category_name
        FROM rooms r
        JOIN boarding_houses bh ON bh.id = r.boarding_house_id
        LEFT JOIN categories c ON c.id = bh.category_id
        WHERE r.status = "vacant"';

    $params = [];

    if (!empty($filters['category_id'])) {
        $sql .= ' AND bh.category_id = :category_id';
        $params[':category_id'] = (int)$filters['category_id'];
    }
    if (!empty($filters['room_type'])) {
        $sql .= ' AND r.room_type = :room_type';
        $params[':room_type'] = $filters['room_type'];
    }
    if (!empty($filters['min_price'])) {
        $sql .= ' AND r.monthly_rate >= :min_price';
        $params[':min_price'] = (float)$filters['min_price'];
    }
    if (!empty($filters['max_price'])) {
        $sql .= ' AND r.monthly_rate <= :max_price';
        $params[':max_price'] = (float)$filters['max_price'];
    }

    $sql .= ' ORDER BY r.monthly_rate ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rooms = $stmt->fetchAll();

    $selectedAmenities = [];
    if (!empty($filters['amenities'])) {
        $selectedAmenities = array_map('strval', (array) $filters['amenities']);
    }

    if (!empty($selectedAmenities)) {
        $rooms = array_values(array_filter($rooms, function (array $room) use ($selectedAmenities): bool {
            foreach ($selectedAmenities as $amenity) {
                if ((int) ($room[$amenity] ?? 0) !== 1) {
                    return false;
                }
            }
            return true;
        }));
    }

    foreach ($rooms as &$room) {
        $room['distance_km'] = haversine_km(campus_latitude(), campus_longitude(), (float) ($room['house_lat'] ?? $room['latitude'] ?? 0), (float) ($room['house_lng'] ?? $room['longitude'] ?? 0));
    }
    unset($room);

    return $rooms;
}

function build_room_filter_options(): array
{
    return [
        'room_types' => [
            'bedspace' => 'Bedspace',
            'shared' => 'Shared',
            'solo' => 'Solo',
            'studio' => 'Studio',
        ],
        'amenities' => [
            'has_own_cr' => 'Own CR',
            'has_wifi' => 'WiFi',
            'water_electricity_included' => 'Water & Electricity',
            'allows_cooking' => 'Cooking',
            'has_aircon' => 'Aircon',
        ],
    ];
}
