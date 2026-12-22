<?php
// Reset password: POST {token, password} — token ek dafa, 1 ghante ke andar.
require __DIR__ . '/common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tp_json(['ok' => false, 'error' => 'Method allowed nahi hai.'], 405);
}

$d = tp_body();
$token = trim((string)($d['token'] ?? ''));
$password = (string)($d['password'] ?? '');

if (strlen($password) < 8) {
    tp_json(['ok' => false, 'error' => 'Password kam se kam 8 characters ka rakhein.'], 400);
}
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    tp_json(['ok' => false, 'error' => 'Reset link theek nahi hai. Forgot password se naya link mangwayein.'], 400);
}

try {
    $db = tp_db();
    tp_admin_tables($db);
    $st = $db->prepare("SELECT id FROM password_resets WHERE token_hash = ? AND expires_at > NOW()");
    $st->execute([hash('sha256', $token)]);
    if (!$st->fetch()) {
        tp_json(['ok' => false, 'error' => 'Reset link khatam ho gaya hai. Forgot password se naya link mangwayein.'], 400);
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $up = $db->prepare("INSERT INTO admin_settings (setting_key, setting_value) VALUES ('admin_password_hash', ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $up->execute([$hash]);
    $db->exec("DELETE FROM password_resets");
} catch (Throwable $e) {
    tp_json(['ok' => false, 'error' => 'Password set nahi ho saka. Dobara koshish karein.'], 500);
}

tp_json(['ok' => true, 'message' => 'Password set ho gaya hai. Ab naye password se login karein.']);
