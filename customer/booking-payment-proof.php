<?php
require __DIR__ . '/../app/bootstrap.php';

$user = require_login();
$bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
if (!$bookingId) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

$query = db()->prepare('SELECT user_id, payment_proof FROM bookings WHERE id = ?');
$query->execute([$bookingId]);
$booking = $query->fetch();
if (!$booking || ($user['role'] !== 'admin' && (int) $booking['user_id'] !== (int) $user['id'])
    || !is_string($booking['payment_proof'])
    || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $booking['payment_proof'])) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

$proofPath = dirname(__DIR__) . '/storage/payment-proofs/' . $booking['payment_proof'];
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
header('Content-Disposition: inline; filename="bukti-booking-' . (int) $bookingId . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($proofPath);
