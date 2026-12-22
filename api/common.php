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
        tp_json(['ok' => false, 'error' => 'Backend config adhoora hai. api/config.php mein database details bhar dein.'], 500);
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
        tp_json(['ok' => false, 'error' => 'Database se connect nahi ho saka. config.php ki details check karein.'], 500);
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
        tp_json(['ok' => false, 'error' => 'Login zaroori hai.'], 401);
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

function tp_recovery_email(array $cfg): string
{
    $email = trim((string)($cfg['recovery_email'] ?? ''));
    if ($email === '') $email = trim((string)($cfg['notify_email'] ?? ''));
    if ($email === '') $email = 'orders@trendypak.com';
    return strtolower($email);
}
