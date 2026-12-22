<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_input(INPUT_POST, 'customer_id', FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare("UPDATE users SET is_active = CASE is_active WHEN 1 THEN 0 ELSE 1 END WHERE id = ? AND role = 'customer'");
    $stmt->execute([$id]);
    flash($stmt->rowCount() ? 'Status akun pelanggan diperbarui.' : 'Pelanggan tidak ditemukan.', $stmt->rowCount() ? 'success' : 'error');
    redirect('/admin/customers.php');
}
$customers = $pdo->query("SELECT u.*, (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS booking_count, (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS order_count FROM users u WHERE u.role = 'customer' ORDER BY u.created_at DESC")->fetchAll();
page_header('Kelola pelanggan');
?>
<section class="container dashboard-wrap"><div class="dashboard-head"><div><span class="eyebrow">Daftar member</span><h1>Kelola pelanggan.</h1></div><span class="detail"><?= count($customers) ?> akun terdaftar</span></div><?php if ($customers): ?><div class="table-wrap"><table><thead><tr><th>Nama pelanggan</th><th>Kontak</th><th>Terdaftar</th><th>Aktivitas</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach ($customers as $customer): ?><tr><td><strong><?= e($customer['name']) ?></strong></td><td><?= e($customer['email']) ?><br><?= e($customer['phone']) ?></td><td><?= e(date('d M Y', strtotime($customer['created_at']))) ?></td><td><?= (int) $customer['booking_count'] ?> booking<br><?= (int) $customer['order_count'] ?> pesanan</td><td><span class="<?= (int) $customer['is_active'] ? 'status status-paid' : 'status status-inactive' ?>"><?= (int) $customer['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td><td><form method="post" onsubmit="return confirm('Ubah status akun pelanggan ini?')"><?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int) $customer['id'] ?>"><button class="button-small <?= (int) $customer['is_active'] ? 'button-danger' : 'button-dark' ?>" type="submit"><?= (int) $customer['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">Belum ada pelanggan terdaftar.</div><?php endif; ?></section>
<?php page_footer(); ?>