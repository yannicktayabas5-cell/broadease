<?php
require_once __DIR__ . '/config.php';

function initialize_sqlite_db(PDO $pdo): void
{
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        password TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT "owner" CHECK(role IN ("admin","owner")),
        totp_secret TEXT,
        totp_enabled INTEGER NOT NULL DEFAULT 0,
        password_reset_required INTEGER NOT NULL DEFAULT 0,
        session_version INTEGER NOT NULL DEFAULT 0,
        email_verified_at TEXT,
        email_verification_token_hash TEXT,
        email_verification_expires_at INTEGER,
        last_seen_at INTEGER,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS boarding_houses (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        description TEXT,
        address TEXT NOT NULL,
        latitude REAL NOT NULL,
        longitude REAL NOT NULL,
        category_id INTEGER,
        cover_image TEXT,
        house_rules TEXT,
        contact_number TEXT,
        facebook_url TEXT,
        social_url TEXT,
        social_label TEXT,
        owner_user_id INTEGER NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL,
        FOREIGN KEY(owner_user_id) REFERENCES users(id) ON DELETE SET NULL
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS rooms (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        boarding_house_id INTEGER NOT NULL,
        room_number TEXT NOT NULL,
        room_type TEXT NOT NULL CHECK(room_type IN ("bedspace","shared","solo","studio")),
        monthly_rate REAL NOT NULL,
        capacity INTEGER NOT NULL DEFAULT 1,
        has_own_cr INTEGER DEFAULT 0,
        has_wifi INTEGER DEFAULT 0,
        water_electricity_included INTEGER DEFAULT 0,
        allows_cooking INTEGER DEFAULT 0,
        has_aircon INTEGER DEFAULT 0,
        inclusions TEXT,
        status TEXT NOT NULL DEFAULT "vacant" CHECK(status IN ("vacant","occupied")),
        FOREIGN KEY(boarding_house_id) REFERENCES boarding_houses(id) ON DELETE CASCADE
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS room_images (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        room_id INTEGER NOT NULL,
        file_name TEXT NOT NULL,
        is_cover INTEGER DEFAULT 0,
        FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS inquiries (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        room_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        contact TEXT NOT NULL,
        message TEXT,
        status TEXT NOT NULL DEFAULT "new" CHECK(status IN ("new","answered")),
        date_sent TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE CASCADE
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS chat_conversations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        house_id INTEGER NOT NULL,
        room_id INTEGER,
        owner_user_id INTEGER NOT NULL,
        visitor_name TEXT NOT NULL,
        visitor_email TEXT NOT NULL,
        guest_token_hash TEXT NOT NULL,
        guest_token_expires_at INTEGER NOT NULL,
        status TEXT NOT NULL DEFAULT "open" CHECK(status IN ("open","closed")),
        owner_unread_count INTEGER NOT NULL DEFAULT 1,
        guest_unread_count INTEGER NOT NULL DEFAULT 0,
        last_guest_message_at INTEGER NOT NULL,
        last_owner_message_at INTEGER NOT NULL DEFAULT 0,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(house_id) REFERENCES boarding_houses(id) ON DELETE CASCADE,
        FOREIGN KEY(room_id) REFERENCES rooms(id) ON DELETE SET NULL,
        FOREIGN KEY(owner_user_id) REFERENCES users(id) ON DELETE CASCADE
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS chat_messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        conversation_id INTEGER NOT NULL,
        sender_type TEXT NOT NULL CHECK(sender_type IN ("guest","owner")),
        sender_user_id INTEGER,
        message TEXT NOT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE,
        FOREIGN KEY(sender_user_id) REFERENCES users(id) ON DELETE SET NULL
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS chat_guest_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        conversation_id INTEGER NOT NULL,
        token_hash TEXT NOT NULL UNIQUE,
        expires_at INTEGER NOT NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_chat_owner_status
        ON chat_conversations(owner_user_id, status, updated_at)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_chat_messages_conversation
        ON chat_messages(conversation_id, id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_chat_guest_links_conversation
        ON chat_guest_links(conversation_id, expires_at)');

    $pdo->exec('CREATE TABLE IF NOT EXISTS app_settings (
        setting_key TEXT PRIMARY KEY,
        setting_value TEXT NOT NULL
    )');

    $userSchema = $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();
    if (is_string($userSchema) && strpos($userSchema, '"owner"') === false) {
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec('CREATE TABLE users_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT "tenant" CHECK(role IN ("admin","owner","tenant")),
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');
        $pdo->exec('INSERT INTO users_new (id, name, email, password, role, created_at)
            SELECT id, name, email, password, role, created_at FROM users');
        $pdo->exec('DROP TABLE users');
        $pdo->exec('ALTER TABLE users_new RENAME TO users');
        $pdo->exec('PRAGMA foreign_keys = ON');
    }

    $userColumns = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    foreach ([
        'totp_secret' => 'TEXT NULL',
        'totp_enabled' => 'INTEGER NOT NULL DEFAULT 0',
        'password_reset_required' => 'INTEGER NOT NULL DEFAULT 0',
        'session_version' => 'INTEGER NOT NULL DEFAULT 0',
        'email_verified_at' => 'TEXT NULL',
        'email_verification_token_hash' => 'TEXT NULL',
        'email_verification_expires_at' => 'INTEGER NULL',
        'last_seen_at' => 'INTEGER NULL',
    ] as $column => $definition) {
        if (!in_array($column, $userColumns, true)) {
            $pdo->exec('ALTER TABLE users ADD COLUMN ' . $column . ' ' . $definition);
        }
    }
    $pdo->exec('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP
        WHERE email_verified_at IS NULL AND email_verification_token_hash IS NULL');

    $pdo->exec('CREATE TABLE IF NOT EXISTS login_attempts (
        identifier_hash TEXT PRIMARY KEY,
        attempts INTEGER NOT NULL,
        window_started_at INTEGER NOT NULL,
        locked_until INTEGER,
        updated_at INTEGER NOT NULL
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS mfa_recovery_codes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        code_hash TEXT NOT NULL,
        used_at INTEGER,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS password_reset_tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL UNIQUE,
        token_hash TEXT NOT NULL UNIQUE,
        expires_at INTEGER NOT NULL,
        created_at INTEGER NOT NULL,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    )');

    $houseColumns = array_column($pdo->query('PRAGMA table_info(boarding_houses)')->fetchAll(), 'name');
    foreach ([
        'facebook_url' => 'TEXT',
        'social_url' => 'TEXT',
        'social_label' => 'TEXT',
        'owner_user_id' => 'INTEGER NULL REFERENCES users(id) ON DELETE SET NULL',
    ] as $column => $definition) {
        if (!in_array($column, $houseColumns, true)) {
            $pdo->exec('ALTER TABLE boarding_houses ADD COLUMN ' . $column . ' ' . $definition);
        }
    }
}

function seed_sqlite_db(PDO $pdo): void
{
    if ((int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn() > 0) {
        return;
    }

    $pdo->exec('INSERT INTO categories (name) VALUES ("Female only"), ("Male only"), ("Co-ed"), ("Students only"), ("Working professionals"), ("Family or couple friendly")');
    $pdo->exec('INSERT INTO boarding_houses (id, name, description, address, latitude, longitude, category_id, cover_image, house_rules, contact_number) VALUES
        (1, "Sunrise Dormitory", "Clean and budget-friendly boarding house near NEMSU Cantilan with shared amenities and a friendly environment.", "Main Street, Cantilan, Surigao del Sur", 9.330778, 125.966723, 3, NULL, "No smoking inside rooms. Quiet hours after 10 PM.", "09171234567"),
        (2, "Haven Suites", "A comfortable place for students and professionals with WiFi, safe rooms, and flexible room options.", "Near Cantilan Public Market, Surigao del Sur", 9.336486, 125.980176, 4, NULL, "Keep shared spaces clean. Visitors are allowed only during the day.", "09182345678"),
        (3, "Green Valley Boarding House", "Family-friendly and quiet setting with larger rooms and a convenient location close to the campus.", "Lanuza Road, Cantilan, Surigao del Sur", 9.333805, 125.975818, 6, NULL, "Please respect the quiet policy and shared spaces.", "09193456789")');
    $pdo->exec('INSERT INTO rooms (id, boarding_house_id, room_number, room_type, monthly_rate, capacity, has_own_cr, has_wifi, water_electricity_included, allows_cooking, has_aircon, inclusions, status) VALUES
        (1, 1, "A1", "bedspace", 1500.00, 2, 0, 1, 1, 0, 0, "Bed, cabinet, fan, WiFi", "vacant"),
        (2, 1, "A2", "shared", 2200.00, 2, 1, 1, 1, 1, 0, "Bed, desk, shared CR, kitchen access", "vacant"),
        (3, 1, "B1", "solo", 3000.00, 1, 1, 1, 1, 0, 1, "Private room, desk, aircon", "occupied"),
        (4, 2, "101", "bedspace", 1800.00, 3, 0, 1, 1, 0, 0, "Bed, desk, WiFi, laundry access", "vacant"),
        (5, 2, "102", "solo", 3500.00, 1, 1, 1, 1, 0, 1, "Private room, aircon, WiFi", "vacant"),
        (6, 3, "Unit 2", "studio", 4200.00, 1, 1, 1, 1, 1, 1, "Full studio, kitchen, WiFi", "vacant")');
    $pdo->exec('INSERT INTO inquiries (id, room_id, name, contact, message, status) VALUES (1, 1, "John Doe", "09190011223", "Is the room still available for next month?", "new")');
}

function initialize_mysql_db(PDO $pdo): void
{
    $userColumns = $pdo->query('SHOW COLUMNS FROM users')->fetchAll();
    $roleColumn = array_values(array_filter($userColumns, static function (array $column): bool {
        return $column['Field'] === 'role';
    }))[0] ?? null;
    if ($roleColumn && strpos((string) $roleColumn['Type'], "'owner'") === false) {
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','owner','tenant') NOT NULL DEFAULT 'tenant'");
    }
    $columns = $pdo->query('SHOW COLUMNS FROM boarding_houses')->fetchAll();
    $columnNames = array_column($columns, 'Field');
    foreach ([
        'facebook_url' => 'ALTER TABLE boarding_houses ADD facebook_url VARCHAR(255) NULL',
        'social_url' => 'ALTER TABLE boarding_houses ADD social_url VARCHAR(255) NULL',
        'social_label' => 'ALTER TABLE boarding_houses ADD social_label VARCHAR(60) NULL',
        'owner_user_id' => 'ALTER TABLE boarding_houses ADD owner_user_id INT NULL',
    ] as $column => $statement) {
        if (!in_array($column, $columnNames, true)) {
            $pdo->exec($statement);
        }
    }
    $constraints = $pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'boarding_houses'
        AND COLUMN_NAME = 'owner_user_id' AND REFERENCED_TABLE_NAME = 'users'")->fetchAll();
    if (!$constraints) {
        $pdo->exec('ALTER TABLE boarding_houses ADD CONSTRAINT fk_boarding_houses_owner
            FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $userColumns = array_column($pdo->query('SHOW COLUMNS FROM users')->fetchAll(), 'Field');
    foreach ([
        'totp_secret' => 'ALTER TABLE users ADD totp_secret TEXT NULL',
        'totp_enabled' => 'ALTER TABLE users ADD totp_enabled TINYINT(1) NOT NULL DEFAULT 0',
        'password_reset_required' => 'ALTER TABLE users ADD password_reset_required TINYINT(1) NOT NULL DEFAULT 0',
        'session_version' => 'ALTER TABLE users ADD session_version INT NOT NULL DEFAULT 0',
        'email_verified_at' => 'ALTER TABLE users ADD email_verified_at DATETIME NULL',
        'email_verification_token_hash' => 'ALTER TABLE users ADD email_verification_token_hash CHAR(64) NULL',
        'email_verification_expires_at' => 'ALTER TABLE users ADD email_verification_expires_at BIGINT NULL',
        'last_seen_at' => 'ALTER TABLE users ADD last_seen_at BIGINT NULL',
    ] as $column => $statement) {
        if (!in_array($column, $userColumns, true)) {
            $pdo->exec($statement);
        }
    }
    $pdo->exec('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP
        WHERE email_verified_at IS NULL AND email_verification_token_hash IS NULL');
    $pdo->exec('CREATE TABLE IF NOT EXISTS login_attempts (
        identifier_hash CHAR(64) PRIMARY KEY,
        attempts INT NOT NULL,
        window_started_at BIGINT NOT NULL,
        locked_until BIGINT NULL,
        updated_at BIGINT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS mfa_recovery_codes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        code_hash VARCHAR(255) NOT NULL,
        used_at BIGINT NULL,
        INDEX idx_mfa_recovery_user (user_id),
        CONSTRAINT fk_mfa_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS password_reset_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL UNIQUE,
        token_hash CHAR(64) NOT NULL UNIQUE,
        expires_at BIGINT NOT NULL,
        created_at BIGINT NOT NULL,
        CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_conversations (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        house_id INT NOT NULL,
        room_id INT NULL,
        owner_user_id INT NOT NULL,
        visitor_name VARCHAR(100) NOT NULL,
        visitor_email VARCHAR(120) NOT NULL,
        guest_token_hash CHAR(64) NOT NULL,
        guest_token_expires_at BIGINT NOT NULL,
        status ENUM('open','closed') NOT NULL DEFAULT 'open',
        owner_unread_count INT NOT NULL DEFAULT 1,
        guest_unread_count INT NOT NULL DEFAULT 0,
        last_guest_message_at BIGINT NOT NULL,
        last_owner_message_at BIGINT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_chat_owner_status (owner_user_id, status, updated_at),
        CONSTRAINT fk_chat_house FOREIGN KEY (house_id) REFERENCES boarding_houses(id) ON DELETE CASCADE,
        CONSTRAINT fk_chat_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL,
        CONSTRAINT fk_chat_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_messages (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        conversation_id BIGINT NOT NULL,
        sender_type ENUM('guest','owner') NOT NULL,
        sender_user_id INT NULL,
        message TEXT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_chat_messages_conversation (conversation_id, id),
        CONSTRAINT fk_chat_message_conversation FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE,
        CONSTRAINT fk_chat_message_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec('CREATE TABLE IF NOT EXISTS chat_guest_links (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        conversation_id BIGINT NOT NULL,
        token_hash CHAR(64) NOT NULL UNIQUE,
        expires_at BIGINT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_chat_guest_links_conversation (conversation_id, expires_at),
        CONSTRAINT fk_chat_guest_link_conversation FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $driver = defined('DB_DRIVER') ? DB_DRIVER : 'mysql';

    if ($driver === 'sqlite') {
        $sqlitePath = __DIR__ . '/../boardease.sqlite';
        $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        initialize_sqlite_db($pdo);
        seed_sqlite_db($pdo);
        return $pdo;
    }

    if ($driver !== 'mysql') {
        throw new RuntimeException('Unsupported database driver configured.');
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    initialize_mysql_db($pdo);
    return $pdo;
}
