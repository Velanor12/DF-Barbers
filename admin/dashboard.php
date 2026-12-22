<?php
require __DIR__ . '/../app/bootstrap.php';
$admin = require_admin();
$pdo = db();
$stats = [
    'bookings' => (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetchColumn(),
    'orders' => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn(),
    'customers' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer' AND is_active = 1")->fetchColumn(),
    'revenue' => financial_summary($pdo)['income'],
];
$recent = $pdo->query('SELECT b.*, u.name AS customer_name, s.name AS service_name FROM bookings b JOIN users u ON u.id = b.user_id JOIN services s ON s.id = b.service_id ORDER BY b.created_at DESC LIMIT 6')->fetchAll();
page_header('Dashboard admin');
?>
<section class="container dashboard-wrap"><div class="dashboard-head"><div><span class="eyebrow">Panel operasional</span><h1>Selamat bekerja, <?= e($admin['name']) ?>.</h1><p class="muted">Ringkasan terbaru DF Barbershop.</p></div></div><div class="stat-grid"><div class="stat"><span>Booking menunggu</span><strong><?= $stats['bookings'] ?></strong></div><div class="stat"><span>Pesanan menunggu</span><strong><?= $stats['orders'] ?></strong></div><div class="stat"><span>Pelanggan aktif</span><strong><?= $stats['customers'] ?></strong></div><div class="stat"><span>Total pemasukan</span><strong style="font-size:22px"><?= rupiah($stats['revenue']) ?></strong><small>Jasa + produk · kumulatif</small></div></div><div class="section-heading"><div><span class="eyebrow">Perlu perhatian</span><h2 class="section-title" style="font-size:30px">Booking terbaru.</h2></div><div class="actions"><a class="nav-account" href="<?= e(app_url('/admin/bookings.php')) ?>">Kelola booking →</a><a class="nav-account" href="<?= e(app_url('/admin/finance.php')) ?>">Laporan keuangan →</a></div></div><?php if ($recent): ?><div class="table-wrap"><table><thead><tr><th>Pelanggan</th><th>Layanan</th><th>Jadwal</th><th>Status</th></tr></thead><tbody><?php foreach ($recent as $booking): ?><tr><td><?= e($booking['customer_name']) ?></td><td><?= e($booking['service_name']) ?></td><td><?= e(date('d M Y', strtotime($booking['booking_date']))) ?> · <?= e(substr($booking['booking_time'], 0, 5)) ?></td><td><span class="<?= e(status_class($booking['status'])) ?>"><?= e(status_label($booking['status'])) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">Belum ada booking yang masuk.</div><?php endif; ?></section>
<?php page_footer(); ?>