<?php
// Customer order save karta hai. Site ka checkout form yahan POST karta hai.
// Order WhatsApp par bhi jata hai, ye backend copy admin panel ke liye hai.
require __DIR__ . '/common.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tp_json(['ok' => false, 'error' => 'Only POST is allowed.'], 405);
}

$d = tp_body();

// Spam bot ke liye chhupa hua field — insaan isay kabhi nahi bharta.
if (!empty($d['website'])) {
    tp_json(['ok' => true, 'order_no' => 'TP-000000']);
}

$name  = trim((string)($d['name'] ?? ''));
$phone = preg_replace('/[\s\-]/', '', (string)($d['phone'] ?? ''));
$city  = trim((string)($d['city'] ?? ''));
$area  = trim((string)($d['area'] ?? ''));
$addr  = trim((string)($d['address'] ?? ''));
$note  = trim((string)($d['note'] ?? ''));
$items = $d['items'] ?? [];

if (mb_strlen($name) < 3 || !preg_match('/^03\d{9}$/', $phone)
    || mb_strlen($city) < 2 || mb_strlen($addr) < 10
    || !is_array($items) || count($items) === 0 || count($items) > 50) {
    tp_json(['ok' => false, 'error' => 'Order details are incomplete.'], 422);
}

$clean = [];
$subtotal = 0;
foreach ($items as $it) {
    $qty   = max(1, min(99, (int)($it['qty'] ?? 1)));
    $price = max(0, (int)($it['price'] ?? 0));
    $pname = trim((string)($it['name'] ?? ''));
    if ($pname === '' || $price === 0) {
        tp_json(['ok' => false, 'error' => 'Item details are incorrect.'], 422);
    }
    $clean[] = [
        'product_id'   => (int)($it['id'] ?? 0),
        'product_name' => mb_substr($pname, 0, 255),
        'category'     => mb_substr(trim((string)($it['cat'] ?? '')), 0, 50),
        'qty'          => $qty,
        'price'        => $price,
    ];
    $subtotal += $price * $qty;
}

// Delivery rule site wala hi: Rs 199, Rs 2,999 ya zyada par FREE.
$delivery = $subtotal >= 2999 ? 0 : 199;
$total = $subtotal + $delivery;

$db = tp_db();
tp_order_tables($db);
$db->beginTransaction();
try {
    $st = $db->prepare(
        'INSERT INTO orders (customer_name, phone, city, area, address, note, subtotal, delivery, total)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        mb_substr($name, 0, 120), $phone, mb_substr($city, 0, 80),
        mb_substr($area, 0, 120), mb_substr($addr, 0, 500),
        mb_substr($note, 0, 255), $subtotal, $delivery, $total,
    ]);
    $orderId = (int)$db->lastInsertId();

    $st = $db->prepare(
        'INSERT INTO order_items (order_id, product_id, product_name, category, qty, price)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($clean as $it) {
        $st->execute([$orderId, $it['product_id'], $it['product_name'], $it['category'], $it['qty'], $it['price']]);
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    tp_json(['ok' => false, 'error' => 'Could not save the order.'], 500);
}

// Order notification email — panel bell ke saath dono email par:
// orders@trendypak.com aur main Gmail alriyaan@gmail.com (taake miss na ho,
// Gmail par phone notification aa jata hai).
// Email fail ho jaye to bhi order save rehta hai, customer ko error nahi milta.
$emailSent = false;
try {
    $cfg = tp_config();
    // notify_email config mein ek ya comma se alag kai email ho sakti hain;
    // dono pakki email hamesha shamil rakho, chahe server config purani ho.
    $recipients = ['orders@trendypak.com', 'alriyaan@gmail.com'];
    foreach (explode(',', (string)($cfg['notify_email'] ?? '')) as $candidate) {
        $candidate = strtolower(trim($candidate));
        if (filter_var($candidate, FILTER_VALIDATE_EMAIL) && $candidate !== 'alriyaan74@gmail.com') {
            $recipients[] = $candidate;
        }
    }
    $to = implode(', ', array_values(array_unique($recipients)));
    $from = trim((string)($cfg['from_email'] ?? 'orders@trendypak.com'));
    if ($to !== '') {
        $orderNo = 'TP-' . str_pad((string)$orderId, 6, '0', STR_PAD_LEFT);
        $lines = ["A new order has arrived on TrendyPak.com.", "", "Order: $orderNo", ""];
        foreach ($clean as $it) {
            $lines[] = '- ' . $it['product_name'] . ' x' . $it['qty']
                . ' = Rs ' . number_format($it['price'] * $it['qty']);
        }
        $lines[] = '';
        $lines[] = 'Subtotal: Rs ' . number_format($subtotal);
        $lines[] = 'Delivery: ' . ($delivery ? 'Rs ' . number_format($delivery) : 'FREE');
        $lines[] = 'Total (Cash on Delivery): Rs ' . number_format($total);
        $lines[] = '';
        $lines[] = 'Customer: ' . $name;
        $lines[] = 'Mobile: ' . $phone;
        $lines[] = 'City: ' . $city . ($area !== '' ? " ($area)" : '');
        $lines[] = 'Address: ' . $addr;
        if ($note !== '') {
            $lines[] = 'Note: ' . $note;
        }
        $lines[] = '';
        $lines[] = 'Open the admin panel, place the order on Markaz, and update the status.';
        $headers = 'From: TrendyPak Orders <' . $from . ">\r\n"
            . "MIME-Version: 1.0\r\n"
            . 'Content-Type: text/plain; charset=UTF-8';
        $emailSent = @mail($to, 'Naya Order ' . $orderNo . ' - Rs ' . number_format($total) . ' (COD)', implode("\n", $lines), $headers);
    }
} catch (Throwable $e) {
    $emailSent = false;
}

tp_json([
    'ok' => true,
    'email_sent' => $emailSent,
    'order_id' => $orderId,
    'order_no' => 'TP-' . str_pad((string)$orderId, 6, '0', STR_PAD_LEFT),
    'total' => $total,
]);
