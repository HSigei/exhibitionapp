<?php
// db.php
$DB_HOST = trim((string)(getenv('DB_HOST') ?: getenv('MYSQLHOST') ?: '127.0.0.1'));
$DB_USER = trim((string)(getenv('DB_USER') ?: getenv('MYSQLUSER') ?: 'root'));
$DB_PASS = (string)(getenv('DB_PASS') ?: getenv('MYSQLPASSWORD') ?: '12345678');
$DB_PORT = (string)(getenv('DB_PORT') ?: getenv('MYSQLPORT') ?: '3306');
$DB_NAME = trim((string)(getenv('DB_NAME') ?: getenv('MYSQLDATABASE') ?: 'eventdb'));
$DB_CHARSET = getenv('DB_CHARSET') ?: 'utf8mb4';

if ($DB_HOST === 'localhost') {
    // Force TCP on hosted platforms where Unix socket is unavailable.
    $DB_HOST = '127.0.0.1';
}

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME, (int)$DB_PORT);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset($DB_CHARSET);

ensureSchema($conn);

function ensureSchema(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(100) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin','user') DEFAULT 'user',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS attendees (
        id INT AUTO_INCREMENT PRIMARY KEY,
        first_name VARCHAR(100),
        last_name VARCHAR(100),
        email VARCHAR(150) NULL,
        phone VARCHAR(50) NULL,
        company VARCHAR(150),
        position VARCHAR(150),
        type ENUM('delegate','speaker','exhibitor','usher','staff'),
        registered_by INT,
        registration_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        qr_code VARCHAR(255),
        checkin_time TIMESTAMP NULL,
        checked_in_at TIMESTAMP NULL,
        FOREIGN KEY (registered_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS uploads (
        id INT AUTO_INCREMENT PRIMARY KEY,
        file_name VARCHAR(255),
        uploaded_by INT,
        upload_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    ensureColumnExists($conn, 'attendees', 'email', "ALTER TABLE attendees ADD COLUMN email VARCHAR(150) NULL AFTER last_name");
    ensureColumnExists($conn, 'attendees', 'phone', "ALTER TABLE attendees ADD COLUMN phone VARCHAR(50) NULL AFTER email");
    ensureColumnExists($conn, 'attendees', 'registration_time', "ALTER TABLE attendees ADD COLUMN registration_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
    ensureColumnExists($conn, 'attendees', 'checkin_time', "ALTER TABLE attendees ADD COLUMN checkin_time TIMESTAMP NULL");
    ensureColumnExists($conn, 'attendees', 'checked_in_at', "ALTER TABLE attendees ADD COLUMN checked_in_at TIMESTAMP NULL");

    $defaultAdminUser = getenv('DEFAULT_ADMIN_USERNAME') ?: 'admin';
    $defaultAdminPass = getenv('DEFAULT_ADMIN_PASSWORD') ?: 'admin123';

    $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->bind_param('s', $defaultAdminUser);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $hash = password_hash($defaultAdminPass, PASSWORD_DEFAULT);
        $insert = $conn->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'admin')");
        $insert->bind_param('ss', $defaultAdminUser, $hash);
        $insert->execute();
        $insert->close();
    }

    $stmt->close();
}

function ensureColumnExists(mysqli $conn, string $table, string $column, string $alterSql): void
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $check = $conn->query("SHOW COLUMNS FROM `$safeTable` LIKE '$safeColumn'");

    if ($check && $check->num_rows === 0) {
        $conn->query($alterSql);
    }
}
?>
