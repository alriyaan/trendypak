<?php
// Admin ke liye asal orders. Login session zaroori hai.
// Jawab mein: orders list, total orders, har product ke orders, har category ke orders.
require __DIR__ . '/common.php';

tp_require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    tp_json(['ok' => false, 'error' => 'Sirf GET allowed hai.'], 405);
}

$db = tp_db();

// Date filter: ?from=YYYY-MM-DD&to=YYYY-MM-DD (dono shamil). Khali = saray orders.
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
$where = '';
$params = [];
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where .= ' AND created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where .= ' AND created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $to . ' 00:00:00';
}

// Tracking columns puranay database mein na hon to bhi panel chalay.
$cols = $db->query(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'"
)->fetchAll(PDO::FETCH_COLUMN);
$extra = '';
foreach (['courier', 'tracking_no', 'tracking_url', 'markaz_order_no'] as $c) {
    $extra .= in_array($c, $cols, true) ? ", $c" : ", '' AS $c";
}
$st = $db->prepare(
    'SELECT id, customer_name, phone, city, area, address, note,
            subtotal, delivery, total, status, created_at' . $extra . '
     FROM orders WHERE 1=1' . $where . ' ORDER BY id DESC LIMIT 500'
);
$st->execute($params);
$orders = $st->fetchAll();

$ids = array_map(fn($o) => (int)$o['id'], $orders);
$items = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare(
        "SELECT order_id, product_id, product_name, category, qty, price
         FROM order_items WHERE order_id IN ($in) ORDER BY id"
    );
    $st->execute($ids);
    $items = $st->fetchAll();
}

$byOrder = [];
$byProduct = [];   // product_id => kul qty
$byCategory = [];  // category => kul qty
foreach ($items as $it) {
    $it['qty'] = (int)$it['qty'];
    $it['price'] = (int)$it['price'];
    $it['product_id'] = (int)$it['product_id'];
    $byOrder[(int)$it['order_id']][] = $it;
    $byProduct[$it['product_id']] = ($byProduct[$it['product_id']] ?? 0) + $it['qty'];
    if ($it['category'] !== '') {
        $byCategory[$it['category']] = ($byCategory[$it['category']] ?? 0) + $it['qty'];
    }
}

foreach ($orders as &$o) {
    $o['id'] = (int)$o['id'];
    $o['order_no'] = 'TP-' . str_pad((string)$o['id'], 6, '0', STR_PAD_LEFT);
    $o['subtotal'] = (int)$o['subtotal'];
    $o['delivery'] = (int)$o['delivery'];
    $o['total'] = (int)$o['total'];
    $o['items'] = $byOrder[$o['id']] ?? [];
}
unset($o);

$st = $db->prepare('SELECT COUNT(*) FROM orders WHERE 1=1' . $where);
$st->execute($params);
$totalOrders = (int)$st->fetchColumn();

// Bell / "New Order" ke liye: date filter se alag, taaza orders ki id + category.
$recent = $db->query(
    'SELECT o.id, i.category FROM orders o
     JOIN order_items i ON i.order_id = o.id
     ORDER BY o.id DESC LIMIT 500'
)->fetchAll();
foreach ($recent as &$r) {
    $r['id'] = (int)$r['id'];
}
unset($r);

tp_json([
    'ok' => true,
    'total_orders' => $totalOrders,
    'by_product' => $byProduct,
    'by_category' => $byCategory,
    'orders' => $orders,
    'recent' => $recent,
]);
