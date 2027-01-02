<?php
// Admin ke liye asal orders. Login session zaroori hai.
// Jawab mein: orders list, total orders, har product ke orders, har category ke orders.
require __DIR__ . '/common.php';

tp_require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    tp_json(['ok' => false, 'error' => 'Only GET is allowed.'], 405);
}

$db = tp_db();
tp_order_tables($db);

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
            subtotal, delivery, total, status, admin_read, created_at' . $extra . '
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
    $o['admin_read'] = (int)($o['admin_read'] ?? 0);
    $o['items'] = $byOrder[$o['id']] ?? [];
}
unset($o);

$st = $db->prepare('SELECT COUNT(*) FROM orders WHERE 1=1' . $where);
$st->execute($params);
$totalOrders = (int)$st->fetchColumn();

// Upar walay do-line summary box ke asal numbers (date filter ke hisaab se).
// Sale/COD/Net Profit mein cancelled aur returned orders shamil nahi.
// COD = jo rakam abhi delivery par leni hai (delivered ke ilawa).
$st = $db->prepare(
    "SELECT COUNT(*) AS total_orders,
            COALESCE(SUM(status = 'new'), 0) AS new_orders,
            COALESCE(SUM(status = 'processing'), 0) AS processing,
            COALESCE(SUM(status = 'delivered'), 0) AS delivered,
            COALESCE(SUM(status NOT IN ('cancelled', 'returned')), 0) AS live_orders,
            COALESCE(SUM(CASE WHEN status NOT IN ('cancelled', 'returned')
                              THEN total ELSE 0 END), 0) AS sale,
            COALESCE(SUM(CASE WHEN status NOT IN ('delivered', 'cancelled', 'returned')
                              THEN total ELSE 0 END), 0) AS cod
     FROM orders WHERE 1=1" . $where
);
$st->execute($params);
$summary = $st->fetch() ?: [];
foreach ($summary as $k => $v) {
    $summary[$k] = (int)$v;
}

// Net Profit ke liye har product ki kul qty aur kul sale rakam.
// Cost price panel ke paas hai, wahan se net profit banta hai.
$st = $db->prepare(
    "SELECT i.product_id, SUM(i.qty) AS qty, SUM(i.qty * i.price) AS amount
     FROM orders o
     JOIN order_items i ON i.order_id = o.id
     WHERE o.status NOT IN ('cancelled', 'returned')" . $where . '
     GROUP BY i.product_id'
);
$st->execute($params);
$summary['profit_items'] = array_map(fn($r) => [
    'product_id' => (int)$r['product_id'],
    'qty' => (int)$r['qty'],
    'amount' => (int)$r['amount'],
], $st->fetchAll());

// Bell / "New Order" ke liye: date filter se alag, taaza orders ki id + category.
$recent = $db->query(
    'SELECT o.id, o.status, o.admin_read, i.category, i.product_id FROM orders o
     JOIN order_items i ON i.order_id = o.id
     ORDER BY o.id DESC LIMIT 500'
)->fetchAll();
foreach ($recent as &$r) {
    $r['id'] = (int)$r['id'];
    $r['product_id'] = (int)$r['product_id'];
    $r['admin_read'] = (int)($r['admin_read'] ?? 0);
}
unset($r);

tp_json([
    'ok' => true,
    'total_orders' => $totalOrders,
    'summary' => $summary,
    'by_product' => $byProduct,
    'by_category' => $byCategory,
    'orders' => $orders,
    'recent' => $recent,
]);
