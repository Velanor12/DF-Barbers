<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
if (!$orderId) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

$query = db()->prepare('SELECT user_id, payment_proof FROM orders WHERE id = ?');
$query->execute([$orderId]);
$order = $query->fetch();
if (!$order || ($user['role'] !== 'admin' && (int) $order['user_id'] !== (int) $user['id'])
    || !is_string($order['payment_proof'])
    || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $order['payment_proof'])) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

$proofPath = dirname(__DIR__) . '/storage/payment-proofs/' . $order['payment_proof'];
$image = is_file($proofPath) ? @getimagesize($proofPath) : false;
$contentTypes = [
    IMAGETYPE_JPEG => 'image/jpeg',
    IMAGETYPE_PNG => 'image/png',
    IMAGETYPE_WEBP => 'image/webp',
];
$contentType = $image ? ($contentTypes[$image[2]] ?? null) : null;
if (!$contentType) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

header('Content-Type: ' . $contentType);
header('Content-Length: ' . (string) filesize($proofPath));
header('Content-Disposition: inline; filename="bukti-transfer-' . (int) $orderId . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($proofPath);
