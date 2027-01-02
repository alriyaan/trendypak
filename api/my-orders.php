<?php
// Customer ke saray orders mobile number se. POST {phone}.
// My Orders page yahan se data leta hai. Sirf usi number ke orders
// wapas jatay hain, naam/address nahi bheja jata.
require __DIR__ . '/common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tp_json(['ok' => false, 'error' => 'Only POST is allowed.'], 405);
}

$d = tp_body();
$phone = preg_replace('/[\s\-]/', '', (string)($d['phone'] ?? ''));
if (str_starts_with($phone, '+92')) {
    $phone = '0' . substr($phone, 3);
} elseif (str_starts_with($phone, '92') && strlen($phone) === 12) {
    $phone = '0' . substr($phone, 2);
}
if (!preg_match('/^03\d{9}$/', $phone)) {
    tp_json(['ok' => false, 'error' => 'Please write a correct mobile number, e.g. 03xx xxxxxxx.'], 422);
}

// Ghalat tries slow kar dein taake koi numbers guess na kar sakay.
usleep(250000);

$db = tp_db();
tp_order_tables($db);

$cols = $db->query(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'"
)->fetchAll(PDO::FETCH_COLUMN);
$extra = '';
foreach (['courier', 'tracking_no', 'tracking_url'] as $c) {
    $extra .= in_array($c, $cols, true) ? ", $c" : ", '' AS $c";
}

$st = $db->prepare(
    "SELECT id, city, subtotal, delivery, total, status, created_at $extra
     FROM orders WHERE phone = ? ORDER BY id DESC LIMIT 50"
);
$st->execute([$phone]);
$orders = $st->fetchAll();

$ids = array_map(fn($o) => (int)$o['id'], $orders);
$byOrder = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare(
        "SELECT order_id, product_name, qty, price
         FROM order_items WHERE order_id IN ($in) ORDER BY id"
    );
    $st->execute($ids);
    foreach ($st->fetchAll() as $it) {
        $byOrder[(int)$it['order_id']][] = [
            'name' => $it['product_name'],
            'qty' => (int)$it['qty'],
            'price' => (int)$it['price'],
        ];
    }
}

$out = [];
foreach ($orders as $o) {
    $out[] = [
        'order_no' => 'TP-' . str_pad((string)$o['id'], 6, '0', STR_PAD_LEFT),
        'status' => $o['status'],
        'city' => $o['city'],
        'subtotal' => (int)$o['subtotal'],
        'delivery' => (int)$o['delivery'],
        'total' => (int)$o['total'],
        'created_at' => $o['created_at'],
        'courier' => $o['courier'] ?? '',
        'tracking_no' => $o['tracking_no'] ?? '',
        'tracking_url' => $o['tracking_url'] ?? '',
        'items' => $byOrder[(int)$o['id']] ?? [],
    ];
}

tp_json(['ok' => true, 'orders' => $out]);
