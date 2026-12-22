<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
    $target = $_POST['status'] ?? '';
    $action = $_POST['action'] ?? 'update_status';
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT status, payment_status, payment_method, user_id FROM bookings WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $booking = $stmt->fetch();
        if (!$booking) {
            throw new RuntimeException('Booking tidak ditemukan.');
        }
        if ($action === 'mark_paid') {
            $canConfirmPayment = $booking['payment_status'] === 'pending'
                || ($booking['payment_method'] === 'bank_transfer' && $booking['payment_status'] === 'submitted');
            if ($booking['status'] === 'cancelled' || $booking['status'] === 'rejected' || !$canConfirmPayment) {
                throw new RuntimeException('Pembayaran booking ini tidak dapat diubah.');
            }
            if ($booking['payment_method'] === 'cod' && $booking['status'] !== 'completed') {
                throw new RuntimeException('Pembayaran COD baru dapat dikonfirmasi setelah layanan selesai.');
            }
            $pdo->prepare("UPDATE bookings SET payment_status = 'paid' WHERE id = ?")->execute([$id]);
            award_booking_stamp($pdo, (int) $id);
            $message = 'Pembayaran booking dikonfirmasi.';
        } elseif ($action === 'update_status') {
            $transitions = ['pending' => ['confirmed', 'rejected'], 'confirmed' => ['completed']];
            if (!in_array($target, $transitions[$booking['status']] ?? [], true)) {
                throw new RuntimeException('Perubahan status booking tidak valid.');
            }
            $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?')->execute([$target, $id]);
            if ($target === 'rejected') {
                release_promotion($pdo, 'booking_id', (int) $id);
                refund_membership_credit($pdo, (int) $id);
                refund_membership_addon($pdo, (int) $id);
                refund_booking_reward($pdo, (int) $id, (int) $booking['user_id']);
            } elseif ($target === 'completed') {
                award_booking_stamp($pdo, (int) $id);
            }
            $message = 'Status booking diperbarui.';
        } else {
            throw new RuntimeException('Aksi booking tidak valid.');
        }
        $pdo->commit();
        flash($message);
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
    redirect('/admin/bookings.php');
}
$filter = $_GET['status'] ?? '';
$where = in_array($filter, ['pending', 'confirmed', 'rejected', 'completed', 'cancelled'], true) ? 'WHERE b.status = ?' : '';
$stmt = $pdo->prepare("SELECT b.*, u.name AS customer_name, u.phone, u.email, s.name AS service_name, s.price,
    EXISTS (
        SELECT 1 FROM customer_memberships cm
        JOIN membership_packages mp ON mp.id = cm.package_id
        WHERE cm.user_id = b.user_id AND cm.status = 'active' AND cm.payment_status = 'paid'
            AND cm.starts_at <= NOW() AND cm.ends_at > NOW() AND mp.priority_booking = 1
    ) AS priority_member
    FROM bookings b JOIN users u ON u.id = b.user_id JOIN services s ON s.id = b.service_id "
    . $where
    . " ORDER BY CASE b.status WHEN 'pending' THEN 0 WHEN 'confirmed' THEN 1 ELSE 2 END, priority_member DESC, b.booking_date DESC, b.booking_time");
$stmt->execute($where ? [$filter] : []);
$bookings = $stmt->fetchAll();
page_header('Kelola booking');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head">
        <div><span class="eyebrow">Jadwal pelanggan</span><h1>Kelola booking.</h1></div>
        <form method="get"><select class="table-select" name="status" onchange="this.form.submit()">
            <option value="">Semua status</option>
            <?php foreach (['pending', 'confirmed', 'rejected', 'completed', 'cancelled'] as $status): ?>
                <option value="<?= $status ?>" <?= $filter === $status ? 'selected' : '' ?>><?= e(status_label($status)) ?></option>
            <?php endforeach; ?>
        </select></form>
    </div>
    <?php if ($bookings): ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Pelanggan</th><th>Layanan</th><th>Jadwal</th><th>Catatan</th><th>Status / aksi</th></tr></thead>
            <tbody>
                <?php foreach ($bookings as $booking): ?>
                    <tr>
                        <?php $displayPaymentStatus = $booking['payment_status'] === 'pending' && $booking['payment_method'] === 'bank_transfer' && $booking['payment_proof'] ? 'submitted' : $booking['payment_status']; ?>
                        <td>
                            <strong><?= e($booking['customer_name']) ?></strong>
                            <?php if ($booking['priority_member']): ?><span class="status status-paid">Prioritas member</span><?php endif; ?>
                            <div class="detail"><?= e($booking['phone']) ?><br><?= e($booking['email']) ?></div>
                        </td>
                        <td><?= e($booking['service_name']) ?><div class="detail"><?= rupiah($booking['price_paid']) ?><?php if ((int) $booking['discount_amount'] > 0): ?><br>Diskon <?= rupiah($booking['discount_amount']) ?><?php endif; ?></div></td>
                        <td><?= e(date('d M Y', strtotime($booking['booking_date']))) ?><br><?= e(substr($booking['booking_time'], 0, 5)) ?></td>
                        <td><?= e($booking['notes'] ?: '—') ?><?php if ((int) $booking['reward_redeemed']): ?><div class="detail">Reward gratis</div><?php elseif ($booking['membership_benefit'] === 'addon'): ?><div class="detail">Add-on gratis Platinum</div><?php elseif ($booking['membership_benefit'] === 'credit' || $booking['membership_id']): ?><div class="detail">Kredit membership</div><?php endif; ?></td>
                        <td>
                            <span class="<?= e(status_class($booking['status'])) ?>"><?= e(status_label($booking['status'])) ?></span>
                            <div class="detail">Pembayaran: <?= e(payment_method_label($booking['payment_method'])) ?> · <?= e(payment_status_label($displayPaymentStatus)) ?></div>
                            <?php if ($booking['payment_method'] === 'bank_transfer' && $booking['payment_proof']): ?>
                                <div class="detail"><a href="<?= e(app_url('/customer/booking-payment-proof.php?booking_id=' . (int) $booking['id'])) ?>" target="_blank" rel="noopener noreferrer">Lihat bukti transfer</a></div>
                            <?php endif; ?>
                            <?php if (in_array($booking['payment_status'], ['pending', 'submitted'], true) && !in_array($booking['status'], ['cancelled', 'rejected'], true)): ?>
                                <?php if ($booking['payment_method'] === 'cod' && $booking['status'] !== 'completed'): ?>
                                    <div class="detail">COD dibayar setelah layanan selesai.</div>
                                <?php else: ?>
                                    <form class="inline-form" method="post" style="margin-top:7px"><?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>"><input type="hidden" name="action" value="mark_paid"><button class="button-small" type="submit"><?= $booking['payment_method'] === 'cod' ? 'Konfirmasi pembayaran COD' : 'Konfirmasi transfer' ?></button></form>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php $options = ['pending' => ['confirmed' => 'Konfirmasi', 'rejected' => 'Tolak'], 'confirmed' => ['completed' => 'Tandai selesai']]; if (!empty($options[$booking['status']])): ?>
                                <form class="inline-form" method="post" style="margin-top:7px"><?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>"><input type="hidden" name="action" value="update_status"><select class="table-select" name="status"><?php foreach ($options[$booking['status']] as $value => $label): ?><option value="<?= $value ?>"><?= e($label) ?></option><?php endforeach; ?></select><button class="button-small" type="submit">Simpan</button></form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: ?>
        <div class="empty">Tidak ada booking untuk filter ini.</div>
    <?php endif; ?>
</section>
<?php page_footer(); ?>