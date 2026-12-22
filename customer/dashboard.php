<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') redirect('/admin/dashboard.php');
$stmt = db()->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ? AND status = 'pending'");
$stmt->execute([$user['id']]);
$pendingBookings = (int) $stmt->fetchColumn();
$stmt = db()->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ? AND status IN ('pending', 'paid', 'shipped')");
$stmt->execute([$user['id']]);
$activeOrders = (int) $stmt->fetchColumn();
$stmt = db()->prepare('SELECT b.*, s.name AS service_name FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.user_id = ? ORDER BY b.created_at DESC LIMIT 5');
$stmt->execute([$user['id']]);
$bookings = $stmt->fetchAll();
$pdo = db();
$activeMembership = active_membership($pdo, (int) $user['id']);
if ($activeMembership) {
    $membershipId = (int) $activeMembership['id'];
} else {
    $latestMembershipQuery = $pdo->prepare('SELECT id FROM customer_memberships WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1');
    $latestMembershipQuery->execute([$user['id']]);
    $membershipId = (int) ($latestMembershipQuery->fetchColumn() ?: 0);
}
$membership = null;
if ($membershipId > 0) {
    $membershipQuery = $pdo->prepare('SELECT cm.*, mp.priority_booking, mp.birthday_voucher_amount, mp.monthly_addon_service_id,
        addon.name AS addon_service_name, (cm.starts_at > NOW()) AS starts_in_future, (cm.ends_at <= NOW()) AS has_expired
        FROM customer_memberships cm
        JOIN membership_packages mp ON mp.id = cm.package_id
        LEFT JOIN services addon ON addon.id = mp.monthly_addon_service_id AND addon.is_active = 1
        WHERE cm.id = ? AND cm.user_id = ?');
    $membershipQuery->execute([$membershipId, $user['id']]);
    $membership = $membershipQuery->fetch() ?: null;
}
$membershipIsActive = $activeMembership !== null && $membership !== null;
$membershipStatus = '';
$membershipStatusClass = 'inactive';
if ($membershipIsActive) {
    $membershipStatus = 'Aktif';
    $membershipStatusClass = 'active';
} elseif ($membership) {
    if ($membership['status'] === 'active' && $membership['payment_status'] === 'paid' && (int) $membership['has_expired']) {
        $membershipStatus = 'Kedaluwarsa';
        $membershipStatusClass = 'expired';
    } elseif ($membership['status'] === 'active' && $membership['payment_status'] === 'paid' && (int) $membership['starts_in_future']) {
        $membershipStatus = 'Belum dimulai';
        $membershipStatusClass = 'pending';
    } elseif ($membership['status'] === 'rejected' || $membership['payment_status'] === 'rejected') {
        $membershipStatus = 'Ditolak';
        $membershipStatusClass = 'rejected';
    } elseif ($membership['payment_status'] !== 'paid') {
        $membershipStatus = payment_status_label($membership['payment_status']);
        $membershipStatusClass = 'pending';
    } elseif ($membership['status'] === 'pending') {
        $membershipStatus = 'Menunggu aktivasi';
        $membershipStatusClass = 'pending';
    } elseif ($membership['status'] === 'active') {
        $membershipStatus = 'Tidak aktif';
    } else {
        $membershipStatus = status_label($membership['status']);
        $membershipStatusClass = preg_replace('/[^a-z]/', '', $membership['status']);
    }
}
$membershipTier = $membership ? trim((string) $membership['package_name']) : '';
$membershipTierClass = in_array(strtolower($membershipTier), ['silver', 'gold', 'platinum'], true)
    ? strtolower($membershipTier)
    : 'default';
$membershipIconUrl = $membershipTierClass !== 'default'
    ? app_url('/assets/membership-' . $membershipTierClass . '.png')
    : '';
$membershipGreeting = match ($membershipTierClass) {
    'gold' => 'Senang menyambutmu kembali, ' . $user['name'] . '. Nikmati sentuhan istimewa Gold Member.',
    'platinum' => 'Selamat datang kembali, ' . $user['name'] . '. Benefit eksklusif Platinum siap untukmu.',
    'silver' => 'Hai, ' . $user['name'] . '! Benefit Silver aktif menantimu.',
    default => 'Khusus untukmu, nikmati benefit membership yang sedang aktif.',
};
$membershipCreditsTotal = $membership ? (int) $membership['credits_total'] : 0;
$membershipCreditsRemaining = $membership ? min($membershipCreditsTotal, max(0, (int) $membership['credits_remaining'])) : 0;
$membershipCreditsUsed = $membershipCreditsTotal - $membershipCreditsRemaining;
$membershipProgress = $membershipCreditsTotal > 0
    ? (int) round($membershipCreditsUsed / $membershipCreditsTotal * 100)
    : 0;
$membershipBenefits = [];
if ($membershipIsActive) {
    if ($membershipCreditsTotal > 0) {
        $membershipBenefits[] = $membershipCreditsTotal . ' kredit haircut reguler';
    }
    if ((int) $membership['product_discount'] > 0) {
        $membershipBenefits[] = 'Diskon produk ' . (int) $membership['product_discount'] . '%';
    }
    if ((int) $membership['priority_booking']) {
        $membershipBenefits[] = 'Prioritas booking';
    }
    if ((int) $membership['birthday_voucher_amount'] > 0) {
        $membershipBenefits[] = 'Voucher ulang tahun ' . rupiah((int) $membership['birthday_voucher_amount']);
    }
    if ($membership['addon_service_name']) {
        $membershipBenefits[] = '1 layanan ' . $membership['addon_service_name'] . ' per bulan';
    }
}
page_header('Dashboard pelanggan');
?>
<section class="container dashboard-wrap"><div class="dashboard-head"><div><span class="eyebrow">Akun pelanggan</span><h1>Halo, <?= e($user['name']) ?>.</h1><p class="muted">Senang melihatmu kembali di DF Barbershop.</p></div><a class="button" href="<?= e(app_url('/customer/booking.php')) ?>">Buat booking</a></div><?php customer_nav('dashboard'); ?>
<?php if ($membership): ?>
<article class="membership-summary membership-summary--<?= e($membershipTierClass) ?><?= $membershipIsActive ? ' is-active' : '' ?>">
    <div class="membership-summary__heading">
        <div class="membership-summary__identity">
            <?php if ($membershipIconUrl): ?><span class="membership-summary__icon"><img src="<?= e($membershipIconUrl) ?>" alt="" aria-hidden="true"></span><?php endif; ?>
            <div><span class="membership-summary__eyebrow"><?= $membershipTierClass === 'platinum' ? 'Keanggotaan eksklusif' : ($membershipIsActive ? 'Membership pelanggan' : 'Riwayat membership') ?></span><h2><?= e($membershipTier) ?> Member</h2><span class="membership-summary__name"><?= e($user['name']) ?></span></div>
        </div>
        <span class="membership-summary__status membership-summary__status--<?= e($membershipStatusClass) ?>"><?= e($membershipStatus) ?></span>
    </div>
    <p class="membership-summary__greeting"><?= $membershipIsActive ? e($membershipGreeting) : 'Status dan periode membership terakhirmu.' ?></p>
    <div class="membership-summary__dates">
        <div><span>Member sejak</span><strong><?= $membership['starts_at'] ? e(date('d M Y', strtotime($membership['starts_at']))) : 'Belum dimulai' ?></strong></div>
        <div><span>Berlaku sampai</span><strong><?= $membership['ends_at'] ? e(date('d M Y', strtotime($membership['ends_at']))) : 'Belum ditentukan' ?></strong></div>
    </div>
    <?php if ($membershipIsActive): ?>
    <div class="membership-summary__credits">
        <div class="membership-summary__credit-label"><span>Sisa kredit haircut</span><strong><?= $membershipCreditsRemaining ?> <small>/ <?= $membershipCreditsTotal ?></small></strong></div>
        <div class="membership-summary__progress" role="progressbar" aria-label="Penggunaan kredit haircut" aria-valuemin="0" aria-valuemax="<?= $membershipCreditsTotal ?>" aria-valuenow="<?= $membershipCreditsUsed ?>"><span style="width:<?= $membershipProgress ?>%"></span></div>
    </div>
    <?php if ($membershipBenefits): ?><div class="membership-summary__benefits"><h3>Benefit aktif</h3><ul><?php foreach ($membershipBenefits as $benefit): ?><li><?= e($benefit) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <?php elseif ($membershipStatusClass === 'pending'): ?>
    <p class="membership-summary__notice">Benefit membership belum aktif. Benefit tersedia setelah pembayaran diverifikasi.</p>
    <?php endif; ?>
</article>
<?php else: ?>
<aside class="membership-invitation"><div><strong>Kenali membership DF Barbershop</strong><p>Nikmati kredit haircut dan benefit sesuai paket yang tersedia.</p></div><a href="<?= e(app_url('/customer/promo-member.php#membership')) ?>">Lihat membership</a></aside>
<?php endif; ?>
<div class="stat-grid"><div class="stat"><span>Booking menunggu</span><strong><?= $pendingBookings ?></strong></div><div class="stat"><span>Pesanan berjalan</span><strong><?= $activeOrders ?></strong></div><div class="stat"><span>Item di keranjang</span><strong><?= (int) array_sum($_SESSION['cart'] ?? []) ?></strong></div><div class="stat"><span>Member sejak</span><strong><?= $membershipIsActive && $membership['starts_at'] ? e(date('d M Y', strtotime($membership['starts_at']))) : '—' ?></strong></div></div><div class="section-heading"><div><span class="eyebrow">Aktivitas terbaru</span><h2 class="section-title" style="font-size:30px">Booking kamu.</h2></div><a class="nav-account" href="<?= e(app_url('/customer/bookings.php')) ?>">Lihat semua →</a></div>
<?php if ($bookings): ?><div class="table-wrap"><table><thead><tr><th>Layanan</th><th>Jadwal</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($bookings as $booking): ?><tr><td><?= e($booking['service_name']) ?></td><td><?= e(date('d M Y', strtotime($booking['booking_date']))) ?>, <?= e(substr($booking['booking_time'], 0, 5)) ?></td><td><span class="<?= e(status_class($booking['status'])) ?>"><?= e(status_label($booking['status'])) ?></span></td><td><a href="<?= e(app_url('/customer/bookings.php')) ?>">Detail</a></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">Belum ada booking. Mulai dengan memilih layanan favoritmu.</div><?php endif; ?></section>
<?php page_footer(); ?>