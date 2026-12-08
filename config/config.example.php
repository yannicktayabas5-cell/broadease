<?php

define('APP_NAME', 'BoardEase');
define('BASE_URL', getenv('BOARDEASE_BASE_URL') ?: 'https://your-domain.example/BoardEase');
define('DB_DRIVER', getenv('BOARDEASE_DB_DRIVER') ?: 'mysql');
define('DB_HOST', 'your-database-host');
define('DB_NAME', 'your-database-name');
define('DB_USER', 'your-database-username');
define('DB_PASS', '');
// Generate 32 random bytes, encode as 64 hexadecimal characters, and keep this key private.
define('MFA_ENCRYPTION_KEY', 'replace-with-64-hex-characters');
define('MAIL_SMTP_HOST', 'smtp.gmail.com');
define('MAIL_SMTP_PORT', 587);
define('MAIL_SMTP_USERNAME', 'your-gmail-address@gmail.com');
define('MAIL_SMTP_PASSWORD', 'your-google-app-password');
define('MAIL_FROM_EMAIL', 'your-gmail-address@gmail.com');
define('MAIL_FROM_NAME', 'BoardEase');

define('CAMPUS_NAME', 'NEMSU Cantilan Campus');
define('CAMPUS_LAT', 9.3370070);
define('CAMPUS_LNG', 125.9682163);
