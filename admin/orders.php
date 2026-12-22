<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    $target = $_POST['status'] ?? '';
    $error = '';

    if (!$id) {
        $error = 'Pesanan tidak ditemukan.';
        flash($error, 'error');
    } else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT status, payment_method, payment_status FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $order = $stmt->fetch();
            if (!$order) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }

            if ($action === 'mark_paid') {
                if ($order['status'] === 'cancelled' || $order['payment_status'] !== 'pending') {
                    throw new RuntimeException('Status pembayaran pesanan ini tidak dapat diubah.');
                }
                $update = $pdo->prepare("UPDATE orders SET payment_status = 'paid' WHERE id = ?");
                $update->execute([$id]);
                $message = 'Pembayaran pesanan dikonfirmasi.';
            } elseif ($action === 'update_status') {
                $allowed = [
                    'pending' => ['processing', 'cancelled'],
                    'processing' => ['shipped', 'cancelled'],
                    'shipped' => ['completed'],
                    'paid' => ['shipped'],
                ];
                if (!is_string($target) || !in_array($target, $allowed[$order['status']] ?? [], true)) {
                    throw new RuntimeException('Perubahan status pesanan tidak valid.');
                }
                if ($target === 'processing' && $order['payment_method'] !== 'cod' && $order['payment_status'] !== 'paid') {
                    throw new RuntimeException('Konfirmasi pembayaran terlebih dahulu sebelum memproses pesanan.');
                }
                if ($target === 'completed' && $order['payment_status'] !== 'paid') {
                    throw new RuntimeException('Konfirmasi pembayaran sebelum menyelesaikan pesanan.');
                }
                if ($target === 'cancelled' && $order['payment_status'] === 'paid') {
                    throw new RuntimeException('Pesanan yang sudah dibayar tidak dapat dibatalkan dari panel ini.');
                }

                if ($target === 'cancelled') {
                    $lines = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ?');
                    $lines->execute([$id]);
                    $restore = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
                    foreach ($lines->fetchAll() as $line) {
                        $restore->execute([$line['quantity'], $line['product_id']]);
                    }
                    release_promotion($pdo, 'order_id', (int) $id);
                }
                $update = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
                $update->execute([$target, $id]);
                $message = 'Status pesanan diperbarui.';
            } else {
                throw new RuntimeException('Aksi pesanan tidak valid.');
            }
            $pdo->commit();
            flash($message);
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        if ($error !== '') {
            flash($error, 'error');
        }
    }
    redirect('/admin/orders.php');
}

$orders = $pdo->query('SELECT o.*, u.name AS customer_name, u.email, p.name AS promotion_name FROM orders o JOIN users u ON u.id = o.user_id LEFT JOIN promotions p ON p.id = o.promotion_id ORDER BY o.created_at DESC')->fetchAll();
$linesQuery = $pdo->prepare('SELECT * FROM order_lines WHERE order_id = ? ORDER BY id');
$legacyLinesQuery = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
page_header('Kelola pesanan');
?>
<section class="container dashboard-wrap"><div class="dashboard-head"><div><span class="eyebrow">Pembayaran dan pengiriman</span><h1>Kelola pesanan.</h1></div></div><?php if ($orders): ?><div class="grid" style="grid-template-columns:1fr 1fr"><?php foreach ($orders as $order): ?><article class="panel"><div class="section-heading"><div><span class="eyebrow">Pesanan #<?= (int) $order['id'] ?></span><div class="detail"><?= e(date('d M Y, H:i', strtotime($order['created_at']))) ?></div></div><span class="<?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></div><p class="detail"><strong><?= e($order['customer_name']) ?></strong> · <?= e($order['email']) ?><br>Penerima: <?= e($order['recipient_name']) ?><br>Telepon: <?= e($order['phone']) ?><br>Alamat: <?= e($order['address']) ?><?php if ($order['notes']): ?><br>Catatan: <?= e($order['notes']) ?><?php endif; ?></p><div class="detail"><strong>Pembayaran:</strong> <?= e(payment_method_label($order['payment_method'])) ?> · <?= e(payment_status_label($order['payment_status'])) ?><br><strong>Pengiriman:</strong> <?= $order['shipping_method'] === 'none' ? 'Tidak ada' : e(shipping_method_label($order['shipping_method'])) ?> · <?= rupiah($order['shipping_cost']) ?></div><?php if (!empty($order['payment_proof'])): ?><p class="detail"><a href="<?= e(app_url('/customer/payment-proof.php?order_id=' . (int) $order['id'])) ?>" target="_blank" rel="noopener noreferrer">Lihat bukti transfer</a></p><?php endif; ?><?php $linesQuery->execute([$order['id']]); $lines = $linesQuery->fetchAll(); if ($lines): foreach ($lines as $line): ?><div class="summary-line"><span><?= in_array($line['item_type'], ['bundle_product', 'bundle_service'], true) ? '↳ ' : '' ?><?= e($line['item_name']) ?> × <?= (int) $line['quantity'] ?></span><strong><?= (int) $line['unit_price'] > 0 ? rupiah((int) $line['unit_price'] * (int) $line['quantity']) : 'Termasuk paket' ?></strong></div><?php endforeach; else: $legacyLinesQuery->execute([$order['id']]); foreach ($legacyLinesQuery->fetchAll() as $line): ?><div class="summary-line"><span><?= e($line['product_name']) ?> × <?= (int) $line['quantity'] ?></span><strong><?= rupiah((int) $line['price'] * (int) $line['quantity']) ?></strong></div><?php endforeach; endif; ?><div class="summary-line"><span>Subtotal</span><strong><?= rupiah($order['subtotal']) ?></strong></div><?php if ((int) $order['discount_amount'] > 0): ?><div class="summary-line"><span>Diskon<?= $order['discount_source'] === 'promotion' ? ' · ' . e($order['promotion_name'] ?: $order['promotion_code'] ?: 'Promo') : ' · member' ?></span><strong>−<?= rupiah($order['discount_amount']) ?></strong></div><?php endif; ?><div class="summary-line"><span>Biaya pengiriman</span><strong><?= rupiah($order['shipping_cost']) ?></strong></div><div class="summary-line summary-total"><span>Total dibayar</span><strong><?= rupiah($order['total']) ?></strong></div><?php if ($order['payment_status'] === 'pending' && $order['status'] !== 'cancelled'): ?><form class="inline-form" method="post" style="margin-top:13px"><?= csrf_field() ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="mark_paid"><button class="button-small" type="submit"><?= $order['payment_method'] === 'cod' ? 'Tandai pembayaran COD diterima' : 'Konfirmasi pembayaran' ?></button></form><?php endif; ?><?php
$options = [];
if ($order['status'] === 'pending') {
    if ($order['payment_method'] === 'cod' || $order['payment_status'] === 'paid') {
        $options['processing'] = 'Mulai proses pesanan';
    }
    if ($order['payment_status'] !== 'paid') {
        $options['cancelled'] = 'Batalkan pesanan';
    }
} elseif ($order['status'] === 'processing') {
    $options['shipped'] = 'Tandai dikirim';
    if ($order['payment_status'] !== 'paid') {
        $options['cancelled'] = 'Batalkan pesanan';
    }
} elseif ($order['status'] === 'paid') {
    $options['shipped'] = 'Tandai dikirim';
} elseif ($order['status'] === 'shipped' && $order['payment_status'] === 'paid') {
    $options['completed'] = 'Tandai selesai';
}
if ($options):
?><form class="inline-form" method="post" style="margin-top:13px"><?= csrf_field() ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="update_status"><select class="table-select" name="status"><?php foreach ($options as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select><button class="button-small" type="submit">Simpan status</button></form><?php endif; ?></article><?php endforeach; ?></div><?php else: ?><div class="empty">Belum ada pesanan produk.</div><?php endif; ?></section>
<?php page_footer(); ?>
