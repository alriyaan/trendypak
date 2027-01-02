<?php
// Customer order tracking. POST {order_no, phone}.
// Markaz ki koi public tracking API nahi hai, is liye status hamaray
// apnay backend orders se aata hai. Admin panel se courier/tracking
// number bhar dein to wo bhi yahan show hota hai.
require __DIR__ . '/common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tp_json(['ok' => false, 'error' => 'Only POST is allowed.'], 405);
}

$d = tp_body();
$rawNo = strtoupper(trim((string)($d['order_no'] ?? '')));
$phone = preg_replace('/[\s\-]/', '', (string)($d['phone'] ?? ''));
// +92 wala number 03 walay format mein badal dein.
if (str_starts_with($phone, '+92')) {
    $phone = '0' . substr($phone, 3);
} elseif (str_starts_with($phone, '92') && strlen($phone) === 12) {
    $phone = '0' . substr($phone, 2);
}

$id = 0;
if (preg_match('/^(?:TP-?)?0*(\d{1,10})$/', $rawNo, $m)) {
    $id = (int)$m[1];
}
if ($id <= 0 || !preg_match('/^03\d{9}$/', $phone)) {
    tp_json(['ok' => false, 'error' => 'Order number aur mobile number dobara check karein.'], 422);
}

// Ghalat tries slow kar dein taake koi order numbers guess na kar sakay.
usleep(250000);

$db = tp_db();
tp_order_tables($db);

// Tracking columns puranay database mein na hon to bhi kaam chalay.
$cols = $db->query(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'"
)->fetchAll(PDO::FETCH_COLUMN);
$extra = '';
foreach (['courier', 'tracking_no', 'tracking_url'] as $c) {
    $extra .= in_array($c, $cols, true) ? ", $c" : ", '' AS $c";
}

$st = $db->prepare(
    "SELECT id, city, total, status, created_at $extra
     FROM orders WHERE id = ? AND phone = ? LIMIT 1"
);
$st->execute([$id, $phone]);
$o = $st->fetch();

if (!$o) {
    tp_json(['ok' => false, 'error' => 'No order found for this order number and mobile number. Please check both and try again.'], 404);
}

$st = $db->prepare(
    'SELECT product_name, qty, price FROM order_items WHERE order_id = ? ORDER BY id'
);
$st->execute([$id]);
$items = [];
foreach ($st->fetchAll() as $it) {
    $items[] = [
        'name' => $it['product_name'],
        'qty' => (int)$it['qty'],
        'price' => (int)$it['price'],
    ];
}

tp_json([
    'ok' => true,
    'order_no' => 'TP-' . str_pad((string)$o['id'], 6, '0', STR_PAD_LEFT),
    'status' => $o['status'],
    'city' => $o['city'],
    'total' => (int)$o['total'],
    'created_at' => $o['created_at'],
    'courier' => $o['courier'] ?? '',
    'tracking_no' => $o['tracking_no'] ?? '',
    'tracking_url' => $o['tracking_url'] ?? '',
    'items' => $items,
]);
