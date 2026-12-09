<?php
require_once __DIR__ . '/config/config.php';

$rawBody = file_get_contents('php://input');
$notif = json_decode($rawBody, true);

if (!$notif || empty($notif['order_id'])) {
    http_response_code(200);
    echo json_encode(['status' => 'ok', 'note' => 'empty payload']);
    exit;
}

$orderId           = $notif['order_id'];
$statusCode        = $notif['status_code'] ?? '';
$grossAmount       = $notif['gross_amount'] ?? '';
$signatureKey      = $notif['signature_key'] ?? '';
$transactionStatus = $notif['transaction_status'] ?? '';
$fraudStatus       = $notif['fraud_status'] ?? '';

if (defined('MIDTRANS_SERVER_KEY') && MIDTRANS_SERVER_KEY !== '') {
    $expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmount . MIDTRANS_SERVER_KEY);
    if (!hash_equals($expectedSignature, $signatureKey)) {
        http_response_code(200);
        echo json_encode(['status' => 'ignored', 'reason' => 'signature mismatch']);
        exit;
    }
}

$stmt = $pdo->prepare("SELECT * FROM pesanan WHERE order_id_midtrans = ? OR no_pesanan = ? LIMIT 1");
$stmt->execute([$orderId, $orderId]);
$pesanan = $stmt->fetch();

if (!$pesanan && preg_match('/^(ORD-[0-9]+-[A-Z0-9]+)/i', $orderId, $m)) {
    $stmt = $pdo->prepare("SELECT * FROM pesanan WHERE no_pesanan = ? LIMIT 1");
    $stmt->execute([$m[1]]);
    $pesanan = $stmt->fetch();
}

if (!$pesanan) {
    http_response_code(200);
    echo json_encode(['status' => 'ok', 'note' => 'test or unknown order']);
    exit;
}

$isLunas = ($transactionStatus === 'settlement')
    || ($transactionStatus === 'capture' && ($fraudStatus === 'accept' || $fraudStatus === ''));

if ($isLunas) {
    $upd = $pdo->prepare("
        UPDATE pesanan
        SET status_pembayaran = 'lunas',
            status_pesanan = CASE
                WHEN status_pesanan IN ('menunggu_pembayaran', 'pending', '') OR status_pesanan IS NULL
                THEN 'diproses'
                ELSE status_pesanan
            END
        WHERE id = ?
    ");
    $upd->execute([$pesanan['id']]);
} elseif (in_array($transactionStatus, ['expire', 'cancel', 'deny'], true)) {
    $upd = $pdo->prepare("UPDATE pesanan SET status_pembayaran = 'gagal' WHERE id = ? AND status_pembayaran = 'pending'");
    $upd->execute([$pesanan['id']]);
}

http_response_code(200);
echo json_encode(['status' => 'ok']);