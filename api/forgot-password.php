<?php
// Forgot password: POST {email} — reset link sirf config wali recovery email par jata hai.
// Jawab hamesha ek jaisa hai, taake kisi ko pata na chale konsi email sahi hai.
require __DIR__ . '/common.php';

tp_session();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tp_json(['ok' => false, 'error' => 'Method allowed nahi hai.'], 405);
}

$generic = ['ok' => true, 'message' => 'If this email is correct, a password reset link has been sent. Please check your inbox.'];

$tries = (int)($_SESSION['tp_forgot_tries'] ?? 0);
if ($tries >= 5) {
    tp_json($generic);
}
$_SESSION['tp_forgot_tries'] = $tries + 1;

$d = tp_body();
$email = strtolower(trim((string)($d['email'] ?? '')));
$cfg = tp_config();
$recovery = tp_recovery_email($cfg);

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !hash_equals($recovery, $email)) {
    usleep(400000);
    tp_json($generic);
}

try {
    $db = tp_db();
    tp_admin_tables($db);
    // Ek ghante mein 5 se zyada link na jayein.
    $count = (int)$db->query("SELECT COUNT(*) FROM password_resets WHERE created_at > (NOW() - INTERVAL 1 HOUR)")->fetchColumn();
    if ($count >= 5) {
        tp_json($generic);
    }
    $token = bin2hex(random_bytes(32));
    $db->exec("DELETE FROM password_resets WHERE expires_at < NOW()");
    $st = $db->prepare("INSERT INTO password_resets (token_hash, expires_at) VALUES (?, NOW() + INTERVAL 1 HOUR)");
    $st->execute([hash('sha256', $token)]);

    $link = 'https://trendypak.com/admin/?reset=' . $token;
    $from = trim((string)($cfg['from_email'] ?? 'orders@trendypak.com'));
    $body = "Assalam-o-Alaikum,\n\n"
        . "TrendyPak admin panel ka password reset karne ke liye neeche wale link par click karein:\n\n"
        . $link . "\n\n"
        . "Ye link sirf 1 ghante ke liye hai aur sirf ek dafa chalega.\n"
        . "Agar aap ne ye request nahi ki to is email ko ignore kar dein, password nahi badlega.\n\n"
        . "TrendyPak.com";
    $headers = 'From: TrendyPak <' . $from . ">\r\n"
        . "MIME-Version: 1.0\r\n"
        . 'Content-Type: text/plain; charset=UTF-8';
    @mail($recovery, 'TrendyPak Admin - Password Reset', $body, $headers);
} catch (Throwable $e) {
    // Generic jawab hi jayega.
}

tp_json($generic);
