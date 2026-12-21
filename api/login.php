<?php
// Admin login. POST {password} = login, GET = login hai ya nahi, DELETE = logout.
// Password api/config.php ke admin_password se match hota hai.
require __DIR__ . '/common.php';

tp_session();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    tp_json(['ok' => true, 'logged_in' => !empty($_SESSION['tp_admin'])]);
}

if ($method === 'DELETE') {
    $_SESSION = [];
    session_destroy();
    tp_json(['ok' => true, 'logged_in' => false]);
}

if ($method !== 'POST') {
    tp_json(['ok' => false, 'error' => 'Method allowed nahi hai.'], 405);
}

$cfg = tp_config();
$expected = (string)($cfg['admin_password'] ?? '');
if ($expected === '') {
    tp_json(['ok' => false, 'error' => 'api/config.php mein admin_password set nahi hai. Pehle wo likh dein.'], 500);
}

// Ghalat password par thodi dair — taake koi baar baar try na kar sakay.
$tries = (int)($_SESSION['tp_tries'] ?? 0);
if ($tries >= 10) {
    tp_json(['ok' => false, 'error' => 'Bohat zyada ghalat tries. Kuch dair baad dobara koshish karein.'], 429);
}

$d = tp_body();
$given = (string)($d['password'] ?? '');
if (!hash_equals($expected, $given)) {
    $_SESSION['tp_tries'] = $tries + 1;
    usleep(400000);
    tp_json(['ok' => false, 'error' => 'Password ghalat hai.'], 401);
}

session_regenerate_id(true);
$_SESSION['tp_admin'] = true;
$_SESSION['tp_tries'] = 0;
tp_json(['ok' => true, 'logged_in' => true]);
