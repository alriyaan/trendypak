<?php
// Admin order status/tracking update. Login session zaroori hai.
// POST {id, status, courier, tracking_no, tracking_url, markaz_order_no}
// Yahi status customer ko Track Your Order page par show hota hai.
require __DIR__ . '/common.php';

tp_require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tp_json(['ok' => false, 'error' => 'Only POST is allowed.'], 405);
}

$d = tp_body();
$id = (int)($d['id'] ?? 0);
$status = trim((string)($d['status'] ?? ''));
$allowed = ['new', 'confirmed', 'processing', 'shipped', 'in_transit', 'delivered', 'cancelled', 'returned'];
// Sirf read/unread badalna ho to status zaroori nahi.
if (array_key_exists('admin_read', $d) && $status === '') {
    if ($id <= 0) tp_json(['ok' => false, 'error' => 'Invalid order.'], 422);
    $db = tp_db(); tp_order_tables($db);
    $read = !empty($d['admin_read']) ? 1 : 0;
    $st = $db->prepare('UPDATE orders SET admin_read = ? WHERE id = ?');
    $st->execute([$read, $id]);
    tp_json(['ok' => true, 'id' => $id, 'admin_read' => $read]);
}
if ($id <= 0 || !in_array($status, $allowed, true)) {
    tp_json(['ok' => false, 'error' => 'Invalid order or status.'], 422);
}

$courier = mb_substr(trim((string)($d['courier'] ?? '')), 0, 80);
$trackingNo = mb_substr(trim((string)($d['tracking_no'] ?? '')), 0, 120);
$trackingUrl = mb_substr(trim((string)($d['tracking_url'] ?? '')), 0, 500);
$markazNo = mb_substr(trim((string)($d['markaz_order_no'] ?? '')), 0, 120);
if ($trackingUrl !== '' && !preg_match('#^https?://#i', $trackingUrl)) {
    tp_json(['ok' => false, 'error' => 'Tracking link https:// se shuru hona chahiye.'], 422);
}

$db = tp_db();
tp_order_tables($db);

// Puranay database mein tracking columns na hon to pehli dafa bana dein.
$cols = $db->query(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'"
)->fetchAll(PDO::FETCH_COLUMN);
$defs = [
    'courier' => "VARCHAR(80) NOT NULL DEFAULT ''",
    'tracking_no' => "VARCHAR(120) NOT NULL DEFAULT ''",
    'tracking_url' => "VARCHAR(500) NOT NULL DEFAULT ''",
    'markaz_order_no' => "VARCHAR(120) NOT NULL DEFAULT ''",
    'updated_at' => 'TIMESTAMP NULL DEFAULT NULL',
];
foreach ($defs as $col => $def) {
    if (!in_array($col, $cols, true)) {
        $db->exec("ALTER TABLE orders ADD COLUMN $col $def");
    }
}

$st = $db->prepare(
    'UPDATE orders SET status = ?, courier = ?, tracking_no = ?,
            tracking_url = ?, markaz_order_no = ?, updated_at = NOW()
     WHERE id = ?'
);
$st->execute([$status, $courier, $trackingNo, $trackingUrl, $markazNo, $id]);

if ($st->rowCount() === 0) {
    // Row maujood ho lekin values wahi hon to bhi rowCount 0 aa sakta hai.
    $chk = $db->prepare('SELECT COUNT(*) FROM orders WHERE id = ?');
    $chk->execute([$id]);
    if ((int)$chk->fetchColumn() === 0) {
        tp_json(['ok' => false, 'error' => 'Order not found.'], 404);
    }
}

tp_json(['ok' => true, 'id' => $id, 'status' => $status]);
