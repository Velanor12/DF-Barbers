<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();

$demo = [
    'completed_bookings' => 165,
    'products_sold' => 42,
    'customers' => 120,
    'low_stock' => 3,
    'services' => [
        'Classic Haircut' => 74,
        'Haircut & Wash' => 55,
        'Beard Trim' => 36,
    ],
    'products' => [
        'Pomade Classic' => 18,
        'Hair Tonic' => 13,
        'Beard Oil' => 11,
    ],
];

$actualCompletedBookings = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'completed'")->fetchColumn();
$actualProductSales = $pdo->query("
    SELECT product_id, SUM(quantity) AS quantity
    FROM order_items
    WHERE order_id IN (
        SELECT id FROM orders WHERE payment_status = 'paid' AND status <> 'cancelled'
    )
    GROUP BY product_id
")->fetchAll();
$actualCustomers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$actualLowStock = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock <= 5")->fetchColumn();
$services = $pdo->query("
    SELECT s.name, COUNT(b.id) AS completed_bookings
    FROM services s
    LEFT JOIN bookings b ON b.service_id = s.id AND b.status = 'completed'
    GROUP BY s.id, s.name
")->fetchAll();
$products = $pdo->query("
    SELECT id, name, stock
    FROM products
    ORDER BY name
")->fetchAll();

$salesByProduct = [];
foreach ($actualProductSales as $sale) {
    $salesByProduct[(int) $sale['product_id']] = (int) $sale['quantity'];
}

$serviceRows = [];
foreach ($demo['services'] as $name => $count) {
    $serviceRows[$name] = ['name' => $name, 'count' => $count];
}
foreach ($services as $service) {
    $name = $service['name'];
    $serviceRows[$name] = [
        'name' => $name,
        'count' => ($serviceRows[$name]['count'] ?? 0) + (int) $service['completed_bookings'],
    ];
}
usort($serviceRows, static fn (array $left, array $right): int => $right['count'] <=> $left['count']);
$serviceRows = array_slice($serviceRows, 0, 5);
$maxServiceBookings = max(array_column($serviceRows, 'count') ?: [1]);

$productRows = [];
foreach ($demo['products'] as $name => $count) {
    $productRows[$name] = ['name' => $name, 'stock' => null, 'sold' => $count];
}
foreach ($products as $product) {
    $name = $product['name'];
    $productRows[$name] = [
        'name' => $name,
        'stock' => (int) $product['stock'],
        'sold' => ($productRows[$name]['sold'] ?? 0) + ($salesByProduct[(int) $product['id']] ?? 0),
    ];
}
usort($productRows, static fn (array $left, array $right): int => $right['sold'] <=> $left['sold']);
$productRows = array_slice($productRows, 0, 5);

$stats = [
    'completed_bookings' => $demo['completed_bookings'] + $actualCompletedBookings,
    'products_sold' => $demo['products_sold'] + array_sum($salesByProduct),
    'customers' => $demo['customers'] + $actualCustomers,
    'low_stock' => $demo['low_stock'] + $actualLowStock,
    'income' => financial_summary($pdo)['income'],
];

page_header('Analitik bisnis');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head">
        <div>
            <span class="eyebrow">Ringkasan performa DF Barbershop</span>
            <h1>Analitik bisnis.</h1>
            <p class="muted">Statistik kumulatif dan pemasukan mengikuti data transaksi aktual.</p>
        </div>
        <span class="analytics-period">Kumulatif</span>
    </div>

    <div class="analytics-stats">
        <article class="analytics-stat">
            <span>Booking selesai</span>
            <strong><?= number_format($stats['completed_bookings'], 0, ',', '.') ?></strong>
        </article>
        <article class="analytics-stat">
            <span>Produk terjual</span>
            <strong><?= number_format($stats['products_sold'], 0, ',', '.') ?></strong>
        </article>
        <article class="analytics-stat">
            <span>Pelanggan terdaftar</span>
            <strong><?= number_format($stats['customers'], 0, ',', '.') ?></strong>
        </article>
        <article class="analytics-stat">
            <span>Produk stok menipis</span>
            <strong><?= number_format($stats['low_stock'], 0, ',', '.') ?></strong>
        </article>
        <article class="analytics-stat">
            <span>Total pemasukan</span>
            <strong><?= rupiah($stats['income']) ?></strong>
            <small>Jasa + produk</small>
        </article>
    </div>
    <p><a class="nav-account" href="<?= e(app_url('/admin/finance.php')) ?>">Lihat rincian laporan keuangan →</a></p>

    <section class="analytics-section" aria-labelledby="popular-services-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Layanan</span>
                <h2 class="section-title" id="popular-services-title">Jasa paling diminati</h2>
            </div>
        </div>
        <?php foreach ($serviceRows as $service): ?>
            <div class="analytics-bar-row">
                <div class="analytics-bar-label">
                    <strong><?= e($service['name']) ?></strong>
                    <span><?= number_format($service['count'], 0, ',', '.') ?> booking</span>
                </div>
                <div class="analytics-bar-track" role="img" aria-label="<?= e($service['name']) ?>: <?= (int) $service['count'] ?> booking">
                    <span style="width: <?= $maxServiceBookings > 0 ? (int) round($service['count'] / $maxServiceBookings * 100) : 0 ?>%"></span>
                </div>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="analytics-section" aria-labelledby="popular-products-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Penjualan</span>
                <h2 class="section-title" id="popular-products-title">Produk paling laku</h2>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Produk</th><th>Terjual</th><th>Stok</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($productRows as $product): ?>
                        <tr>
                            <td><?= e($product['name']) ?></td>
                            <td><?= number_format($product['sold'], 0, ',', '.') ?></td>
                            <td><?= $product['stock'] === null ? '—' : number_format($product['stock'], 0, ',', '.') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>
<?php page_footer(); ?>
