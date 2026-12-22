<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') redirect('/admin/dashboard.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT id FROM bookings WHERE id = ? AND user_id = ? AND status = \'pending\' FOR UPDATE');
        $lock->execute([$bookingId, $user['id']]);
        if (!$lock->fetchColumn()) {
            throw new RuntimeException('Booking tidak dapat dibatalkan karena statusnya sudah berubah.');
        }
        $update = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'pending'");
        $update->execute([$bookingId, $user['id']]);
        release_promotion($pdo, 'booking_id', (int) $bookingId);
        refund_membership_credit($pdo, (int) $bookingId);
        refund_membership_addon($pdo, (int) $bookingId);
        refund_booking_reward($pdo, (int) $bookingId, (int) $user['id']);
        $pdo->commit();
        flash('Booking berhasil dibatalkan. Promo, kredit, atau reward yang digunakan dikembalikan.');
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($exception->getMessage(), 'error');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    redirect('/customer/bookings.php');
}
$stmt = db()->prepare('SELECT b.*, s.name AS service_name, s.price FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.user_id = ? ORDER BY b.booking_date DESC, b.booking_time DESC');
$stmt->execute([$user['id']]);
$bookings = $stmt->fetchAll();
page_header('Riwayat booking');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head"><div><span class="eyebrow">Jadwal dan status</span><h1>Riwayat booking.</h1></div><a class="button" href="<?= e(app_url('/customer/booking.php')) ?>">Booking baru</a></div>
    <?php customer_nav('bookings'); ?>
    <?php if ($bookings): ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Layanan</th><th>Jadwal</th><th>Harga</th><th>Pembayaran / status</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($bookings as $booking): ?>
                    <tr>
                        <?php $displayPaymentStatus = $booking['payment_status'] === 'pending' && $booking['payment_method'] === 'bank_transfer' && $booking['payment_proof'] ? 'submitted' : $booking['payment_status']; ?>
                        <td><strong><?= e($booking['service_name']) ?></strong><?php if ($booking['notes']): ?><div class="detail"><?= e($booking['notes']) ?></div><?php endif; ?><?php if ((int) $booking['reward_redeemed']): ?><div class="detail">Reward haircut gratis</div><?php elseif ($booking['membership_benefit'] === 'addon'): ?><div class="detail">Add-on gratis Platinum</div><?php elseif ($booking['membership_benefit'] === 'credit' || $booking['membership_id']): ?><div class="detail">Kredit membership</div><?php endif; ?></td>
                        <td><?= e(date('d M Y', strtotime($booking['booking_date']))) ?><br><?= e(substr($booking['booking_time'], 0, 5)) ?></td>
                        <td><?= rupiah($booking['price_paid']) ?><?php if ((int) $booking['discount_amount'] > 0): ?><div class="detail">Diskon <?= rupiah($booking['discount_amount']) ?></div><?php endif; ?></td>
                        <td>
                            <span class="<?= e(status_class($booking['status'])) ?>"><?= e(status_label($booking['status'])) ?></span>
                            <div class="detail"><?= e(payment_method_label($booking['payment_method'])) ?> · <?= e(payment_status_label($displayPaymentStatus)) ?></div>
                            <?php if ($booking['payment_method'] === 'bank_transfer' && $booking['payment_proof']): ?><div class="detail"><a href="<?= e(app_url('/customer/booking-payment-proof.php?booking_id=' . (int) $booking['id'])) ?>" target="_blank" rel="noopener noreferrer">Lihat bukti transfer</a></div><?php endif; ?>
                            <?php if ($booking['payment_status'] === 'pending' && $booking['payment_method'] === 'cod'): ?><div class="detail">Menunggu konfirmasi booking admin. Pembayaran COD dilakukan di tempat setelah layanan selesai.</div><?php elseif ($displayPaymentStatus === 'submitted'): ?><div class="detail">Bukti transfer sudah dikirim dan sedang menunggu konfirmasi admin.</div><?php elseif ($booking['payment_status'] === 'pending' && $booking['payment_method'] === 'bank_transfer'): ?><div class="detail">Menunggu pembayaran transfer.</div><?php endif; ?>
                        </td>
                        <td><?php if ($booking['status'] === 'pending'): ?><form method="post" onsubmit="return confirm('Batalkan booking ini?')"><?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>"><button class="button-small button-danger" type="submit">Batalkan</button></form><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: ?>
        <div class="empty">Belum ada booking. <a href="<?= e(app_url('/customer/booking.php')) ?>">Pilih jadwal pertamamu →</a></div>
    <?php endif; ?>
</section>
<?php page_footer(); ?>