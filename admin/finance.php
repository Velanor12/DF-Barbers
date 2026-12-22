<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();

$categories = [
    'operasional' => 'Operasional',
    'gaji' => 'Gaji',
    'peralatan' => 'Peralatan',
    'sewa' => 'Sewa',
    'lainnya' => 'Lainnya',
];
$monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $descriptionInput = $_POST['description'] ?? '';
    $notesInput = $_POST['notes'] ?? '';
    $description = is_string($descriptionInput) ? trim($descriptionInput) : '';
    $category = $_POST['category'] ?? '';
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_INT);
    $expenseDate = $_POST['expense_date'] ?? '';
    $notes = is_string($notesInput) ? trim($notesInput) : '';
    $date = is_string($expenseDate) ? DateTimeImmutable::createFromFormat('!Y-m-d', $expenseDate) : false;
    $dateErrors = DateTimeImmutable::getLastErrors();

    if (
        mb_strlen($description) < 2 || mb_strlen($description) > 150
        || !is_string($category) || !isset($categories[$category])
        || $amount === false || $amount === null || $amount < 1
        || !$date || $date->format('Y-m-d') !== $expenseDate
        || ($dateErrors && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || !is_string($notesInput) || mb_strlen($notes) > 500
    ) {
        flash('Periksa kembali deskripsi, kategori, jumlah, tanggal, dan catatan pengeluaran.', 'error');
    } else {
        $insert = $pdo->prepare('INSERT INTO finance_expenses (description, category, amount, expense_date, notes) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$description, $category, $amount, $expenseDate, $notes]);
        flash('Pengeluaran berhasil dicatat. Ringkasan dan analitik ikut diperbarui.');
    }
    redirect('/admin/finance.php');
}

$summary = financial_summary($pdo);
$actualServiceIncome = $summary['service_income'] - $summary['demo_service_income'];
$actualProductIncome = $summary['product_income'] - $summary['demo_product_income'];
$actualMembershipIncome = $summary['membership_income'];
$recentExpenses = $pdo->query('SELECT * FROM finance_expenses ORDER BY expense_date DESC, id DESC LIMIT 20')->fetchAll();

$today = new DateTimeImmutable('today');
$periodStart = $today->modify('-27 days');
$weekly = [];
for ($week = 0; $week < 4; $week++) {
    $start = $periodStart->modify('+' . ($week * 7) . ' days');
    $end = $start->modify('+6 days');
    if ($end > $today) {
        $end = $today;
    }
    $startDate = $start->format('Y-m-d');
    $endDate = $end->format('Y-m-d');
    $productStart = $start->format('Y-m-d 00:00:00');
    $productEnd = $end->modify('+1 day')->format('Y-m-d 00:00:00');

    $serviceQuery = $pdo->prepare("SELECT COALESCE(SUM(b.price_paid), 0) FROM bookings b WHERE b.status = 'completed' AND b.payment_status = 'paid' AND b.booking_date BETWEEN ? AND ?");
    $serviceQuery->execute([$startDate, $endDate]);
    $productQuery = $pdo->prepare("SELECT COALESCE(SUM(GREATEST(o.subtotal - o.discount_amount, 0)), 0) FROM orders o WHERE o.payment_status = 'paid' AND o.status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ?");
    $productQuery->execute([$productStart, $productEnd]);
    $membershipQuery = $pdo->prepare("SELECT COALESCE(SUM(price_paid), 0) FROM customer_memberships WHERE payment_status = 'paid' AND created_at >= ? AND created_at < ?");
    $membershipQuery->execute([$productStart, $productEnd]);
    $expenseQuery = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM finance_expenses WHERE expense_date BETWEEN ? AND ?');
    $expenseQuery->execute([$startDate, $endDate]);

    $weekly[] = [
        'label' => $start->format('d') . ' ' . $monthNames[(int) $start->format('n')] . '–' . $end->format('d') . ' ' . $monthNames[(int) $end->format('n')],
        'services' => (int) $serviceQuery->fetchColumn(),
        'products' => (int) $productQuery->fetchColumn(),
        'memberships' => (int) $membershipQuery->fetchColumn(),
        'expenses' => (int) $expenseQuery->fetchColumn(),
    ];
}
$maxWeeklyAmount = 1;
foreach ($weekly as $week) {
    $maxWeeklyAmount = max($maxWeeklyAmount, $week['services'], $week['products'], $week['memberships'], $week['expenses']);
}

$expenseCategoryTotals = [];
$categoryQuery = $pdo->query('SELECT category, SUM(amount) AS amount FROM finance_expenses GROUP BY category');
foreach ($categoryQuery->fetchAll() as $row) {
    $expenseCategoryTotals[$row['category']] = (int) $row['amount'];
}

page_header('Laporan keuangan');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head">
        <div>
            <span class="eyebrow">Laporan per tanggal <?= e(date('d') . ' ' . $monthNames[(int) date('n')] . ' ' . date('Y')) ?></span>
            <h1>Laporan keuangan.</h1>
            <p class="muted">Ringkasan kumulatif.</p>
        </div>
        <span class="analytics-period">Kumulatif</span>
    </div>

    <div class="finance-stats">
        <article class="analytics-stat">
            <span>Total pemasukan</span>
            <strong class="finance-income"><?= rupiah($summary['income']) ?></strong>
            <small>Jasa + produk · </small>
        </article>
        <article class="analytics-stat">
            <span>Total pengeluaran</span>
            <strong class="finance-expense"><?= rupiah($summary['expenses']) ?></strong>
            <small>Operasional demo + pengeluaran tercatat</small>
        </article>
        <article class="analytics-stat">
            <span>Estimasi laba operasional</span>
            <strong><?= rupiah($summary['profit']) ?></strong>
            <small>Pemasukan dikurangi pengeluaran</small>
        </article>
    </div>

    <section class="analytics-section" aria-labelledby="weekly-report-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Transaksi aktual</span>
                <h2 class="section-title" id="weekly-report-title">Ringkasan 4 minggu terakhir</h2>
            </div>
        </div>
        <div class="finance-chart-legend" aria-label="Legenda grafik">
            <span><i class="finance-legend-service"></i>Jasa</span>
            <span><i class="finance-legend-product"></i>Produk</span>
            <span><i class="finance-legend-membership"></i>Membership</span>
            <span><i class="finance-legend-expense"></i>Pengeluaran</span>
        </div>
        <div class="finance-chart">
            <?php foreach ($weekly as $week): ?>
                <div class="finance-chart-week">
                    <div class="finance-chart-bars">
                        <?php foreach (['services' => 'Jasa', 'products' => 'Produk', 'memberships' => 'Membership', 'expenses' => 'Pengeluaran'] as $key => $label): ?>
                            <div class="finance-chart-bar-item">
                                <span class="finance-chart-bar finance-chart-bar-<?= e($key) ?>"
                                    style="height: <?= $week[$key] > 0 ? max(3, (int) round($week[$key] / $maxWeeklyAmount * 100)) : 0 ?>%"
                                    title="<?= e($label) ?>: <?= e(rupiah($week[$key])) ?>"
                                    aria-label="<?= e($label) ?> <?= e(rupiah($week[$key])) ?>"></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <span class="finance-chart-label"><?= e($week['label']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="muted finance-chart-note">Grafik menampilkan transaksi aktual; nilai demo hanya digunakan sebagai baseline pada total kumulatif.</p>
    </section>

    <div class="finance-columns">
        <section class="analytics-section" aria-labelledby="income-breakdown-title">
            <div class="section-heading">
                <div>
                    <span class="eyebrow">Sumber pemasukan</span>
                    <h2 class="section-title" id="income-breakdown-title">Rincian pemasukan</h2>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Sumber</th><th>Jumlah</th></tr></thead>
                    <tbody>
                        <tr><td>Jasa barbershop (demo)</td><td><?= rupiah($summary['demo_service_income']) ?></td></tr>
                        <tr><td>Jasa barbershop (aktual)</td><td><?= rupiah($actualServiceIncome) ?></td></tr>
                        <tr><td>Penjualan produk (demo)</td><td><?= rupiah($summary['demo_product_income']) ?></td></tr>
                        <tr><td>Penjualan produk (aktual)</td><td><?= rupiah($actualProductIncome) ?></td></tr>
                        <tr><td>Membership berbayar</td><td><?= rupiah($actualMembershipIncome) ?></td></tr>
                        <tr><th>Total pemasukan</th><th><?= rupiah($summary['income']) ?></th></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="analytics-section" aria-labelledby="expense-breakdown-title">
            <div class="section-heading">
                <div>
                    <span class="eyebrow">Pengeluaran</span>
                    <h2 class="section-title" id="expense-breakdown-title">Rincian pengeluaran</h2>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Kategori</th><th>Jumlah</th></tr></thead>
                    <tbody>
                        <tr><td>Operasional (demo)</td><td><?= rupiah($summary['demo_expenses']) ?></td></tr>
                        <?php foreach ($categories as $key => $label): ?>
                            <?php if (!empty($expenseCategoryTotals[$key])): ?>
                                <tr><td><?= e($label) ?> (aktual)</td><td><?= rupiah($expenseCategoryTotals[$key]) ?></td></tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <tr><th>Total pengeluaran</th><th><?= rupiah($summary['expenses']) ?></th></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section class="analytics-section" aria-labelledby="add-expense-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Catat transaksi</span>
                <h2 class="section-title" id="add-expense-title">Tambah pengeluaran</h2>
            </div>
        </div>
        <form class="panel finance-expense-form" method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label for="description">Deskripsi</label>
                <input id="description" name="description" maxlength="150" required placeholder="Contoh: Pembelian perlengkapan">
            </div>
            <div class="field">
                <label for="category">Kategori</label>
                <select id="category" name="category" required>
                    <?php foreach ($categories as $key => $label): ?>
                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="amount">Jumlah (Rp)</label>
                <input id="amount" name="amount" type="number" min="1" step="1" required>
            </div>
            <div class="field">
                <label for="expense_date">Tanggal</label>
                <input id="expense_date" name="expense_date" type="date" value="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="field finance-expense-notes">
                <label for="notes">Catatan (opsional)</label>
                <input id="notes" name="notes" maxlength="500">
            </div>
            <button type="submit">Simpan pengeluaran</button>
        </form>
    </section>

    <section class="analytics-section" aria-labelledby="recent-expenses-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Riwayat</span>
                <h2 class="section-title" id="recent-expenses-title">Pengeluaran terbaru</h2>
            </div>
        </div>
        <?php if ($recentExpenses): ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal</th><th>Deskripsi</th><th>Kategori</th><th>Catatan</th><th>Jumlah</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentExpenses as $expense): ?>
                            <tr>
                                <?php $expenseTimestamp = strtotime($expense['expense_date']); ?>
                                <td><?= e(date('d', $expenseTimestamp) . ' ' . $monthNames[(int) date('n', $expenseTimestamp)] . ' ' . date('Y', $expenseTimestamp)) ?></td>
                                <td><?= e($expense['description']) ?></td>
                                <td><?= e($categories[$expense['category']] ?? $expense['category']) ?></td>
                                <td><?= e($expense['notes'] ?: '—') ?></td>
                                <td><?= rupiah($expense['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty">Belum ada pengeluaran aktual yang dicatat.</div>
        <?php endif; ?>
    </section>
</section>
<?php page_footer(); ?>
