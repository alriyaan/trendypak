<?php
// TrendyPak backend — shared helpers. Browser se direct kholne ke liye nahi hai.

date_default_timezone_set('Asia/Karachi');

function tp_config(): array
{
    // config.php deploy se bachane ke liye public_html se bahar wali jagah bhi dekho:
    // domains/trendypak.com/trendypak-config.php
    $file = '';
    foreach ([__DIR__ . '/config.php', dirname(__DIR__, 2) . '/trendypak-config.php', dirname(__DIR__) . '/../trendypak-config.php'] as $candidate) {
        if (is_file($candidate)) { $file = $candidate; break; }
    }
    if ($file === '') {
        tp_json(['ok' => false, 'error' => 'Backend config missing. config.sample.php ko config.php bana kar details bhar dein.'], 500);
    }
    $cfg = require $file;
    if (!is_array($cfg) || empty($cfg['db_name']) || empty($cfg['db_user'])) {
        tp_json(['ok' => false, 'error' => 'Backend config is incomplete. Please add the database details.'], 500);
    }
    return $cfg;
}

function tp_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $cfg = tp_config();
    $dsn = 'mysql:host=' . ($cfg['db_host'] ?? 'localhost')
        . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET time_zone = '+05:00'");
    } catch (PDOException $e) {
        tp_json(['ok' => false, 'error' => 'Could not connect to the database. Please check the config details.'], 500);
    }
    return $pdo;
}

function tp_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function tp_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    return is_array($data) ? $data : [];
}

function tp_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function tp_require_admin(): void
{
    tp_session();
    if (empty($_SESSION['tp_admin'])) {
        tp_json(['ok' => false, 'error' => 'Login required.'], 401);
    }
}

function tp_admin_tables(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS admin_settings (
        setting_key VARCHAR(60) PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_reset_hash (token_hash),
        INDEX idx_reset_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function tp_order_tables(PDO $db): void
{
    // Orders tables server par na bani hon to order chup chaap fail ho jata tha
    // aur admin panel zero dikhata tha. Ab har order/panel load par khud ban jati hain.
    $db->exec("CREATE TABLE IF NOT EXISTS orders (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        customer_name VARCHAR(120) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        city VARCHAR(80) NOT NULL,
        area VARCHAR(120) NOT NULL DEFAULT '',
        address VARCHAR(500) NOT NULL,
        note VARCHAR(255) NOT NULL DEFAULT '',
        subtotal INT NOT NULL DEFAULT 0,
        delivery INT NOT NULL DEFAULT 0,
        total INT NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'new',
        courier VARCHAR(80) NOT NULL DEFAULT '',
        tracking_no VARCHAR(120) NOT NULL DEFAULT '',
        tracking_url VARCHAR(500) NOT NULL DEFAULT '',
        markaz_order_no VARCHAR(120) NOT NULL DEFAULT '',
        admin_read TINYINT(1) NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_orders_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $cols = $db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('admin_read', $cols, true)) {
        $db->exec("ALTER TABLE orders ADD COLUMN admin_read TINYINT(1) NOT NULL DEFAULT 0");
    }
    $db->exec("CREATE TABLE IF NOT EXISTS order_items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        order_id INT UNSIGNED NOT NULL,
        product_id INT NOT NULL DEFAULT 0,
        product_name VARCHAR(255) NOT NULL,
        category VARCHAR(50) NOT NULL DEFAULT '',
        qty INT NOT NULL DEFAULT 1,
        price INT NOT NULL DEFAULT 0,
        INDEX idx_items_order (order_id),
        INDEX idx_items_product (product_id),
        CONSTRAINT fk_items_order FOREIGN KEY (order_id)
            REFERENCES orders (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function tp_recovery_email(array $cfg): string
{
    $email = trim((string)($cfg['recovery_email'] ?? ''));
    if ($email === '') $email = trim((string)($cfg['notify_email'] ?? ''));
    if ($email === '') $email = 'orders@trendypak.com';
    return strtolower($email);
}
