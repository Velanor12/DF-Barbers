<?php
require __DIR__ . '/../app/bootstrap.php';

$pdo = db();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $user = require_login();
    if ($user['role'] === 'admin') {
        redirect('/admin/promo-member.php');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'add_bundle') {
        $bundleId = filter_input(INPUT_POST, 'bundle_id', FILTER_VALIDATE_INT);
        $check = $pdo->prepare("SELECT id, minimum_member_rank FROM bundles WHERE id = ? AND is_active = 1 AND starts_at <= NOW() AND ends_at >= NOW()");
        $check->execute([$bundleId]);
        $bundle = $check->fetch();
        $member = active_membership($pdo, (int) $user['id']);
        $rank = (int) ($member['package_sort_order'] ?? 0);
        if (!$bundle) {
            flash('Paket bundling sudah tidak tersedia.', 'error');
        } elseif ((int) $bundle['minimum_member_rank'] > $rank) {
            flash('Paket bundling memerlukan membership ' . ['','Silver','Gold','Platinum'][(int) $bundle['minimum_member_rank']] . ' atau lebih tinggi.', 'error');
        } else {
            $_SESSION['bundle_cart'] ??= [];
            $_SESSION['bundle_cart'][$bundleId] = min(99, (int) ($_SESSION['bundle_cart'][$bundleId] ?? 0) + 1);
            flash('Paket ditambahkan ke keranjang.');
        }
        redirect('/customer/cart.php');
    }
    if ($action === 'buy_membership') {
        $packageId = filter_input(INPUT_POST, 'package_id', FILTER_VALIDATE_INT);
        if (!$packageId) {
            flash('Pilih paket membership yang tersedia.', 'error');
            redirect('/customer/promo-member.php#membership');
        }
        redirect('/customer/membership-payment.php?package_id=' . $packageId);
    }
    if ($action === 'claim_birthday_voucher') {
        try {
            $code = claim_birthday_voucher($pdo, (int) $user['id']);
            flash('Voucher ulang tahun berhasil diklaim: ' . $code);
        } catch (RuntimeException $exception) {
            flash($exception->getMessage(), 'error');
        }
        redirect('/customer/promo-member.php#member-benefits');
    }
    flash('Aksi tidak dikenal.', 'error');
    redirect('/customer/promo-member.php');
}

$membershipAccess = $user && $user['role'] === 'customer' ? active_membership($pdo, (int) $user['id']) : null;
$memberRank = (int) ($membershipAccess['package_sort_order'] ?? 0);
$promotions = $pdo->query("SELECT p.*,
    (SELECT COUNT(*) FROM promotion_items pi WHERE pi.promotion_id = p.id) AS item_count
    FROM promotions p WHERE p.user_id IS NULL AND p.is_active = 1 AND p.starts_at <= NOW() AND p.ends_at >= NOW()
    ORDER BY p.ends_at, p.id")->fetchAll();
$bundles = $pdo->query("SELECT b.* FROM bundles b WHERE b.is_active = 1 AND b.starts_at <= NOW() AND b.ends_at >= NOW() ORDER BY b.id DESC")->fetchAll();
$bundleItems = $pdo->prepare("SELECT bi.item_type, bi.item_id, bi.quantity,
        COALESCE(p.name, s.name) AS item_name, COALESCE(p.price, s.price) AS item_price
    FROM bundle_items bi LEFT JOIN products p ON bi.item_type = 'product' AND p.id = bi.item_id
    LEFT JOIN services s ON bi.item_type = 'service' AND s.id = bi.item_id
    WHERE bi.bundle_id = ?");
$program = $pdo->query('SELECT * FROM loyalty_programs WHERE id = 1')->fetch();
$goal = max(1, (int) ($program['stamp_goal'] ?? 6));
$balance = $user && $user['role'] === 'customer' ? loyalty_balance($pdo, (int) $user['id']) : 0;
$stampHistory = [];
$memberships = [];
$membership = null;
$creditHistory = [];
$addonHistory = [];
$birthdayVoucher = null;
$birthdayVoucherRedeemed = false;
$customerBirthDate = null;
$addonServiceName = null;
$addonAvailable = false;
$approvedMembershipNotice = null;
$membership = $membershipAccess;
if ($user && $user['role'] === 'customer') {
    $birthQuery = $pdo->prepare('SELECT birth_date FROM users WHERE id = ?');
    $birthQuery->execute([$user['id']]);
    $customerBirthDate = $birthQuery->fetchColumn() ?: null;
    $voucherQuery = $pdo->prepare("SELECT p.code, p.discount_value, p.ends_at, p.is_active
        FROM birthday_vouchers bv JOIN promotions p ON p.id = bv.promotion_id
        WHERE bv.user_id = ? AND bv.voucher_year = ? LIMIT 1");
    $voucherQuery->execute([$user['id'], date('Y')]);
    $birthdayVoucher = $voucherQuery->fetch() ?: null;
    if ($birthdayVoucher) {
        $redeemedQuery = $pdo->prepare('SELECT COUNT(*) FROM promotion_redemptions pr JOIN promotions p ON p.id = pr.promotion_id WHERE p.code = ?');
        $redeemedQuery->execute([$birthdayVoucher['code']]);
        $birthdayVoucherRedeemed = (int) $redeemedQuery->fetchColumn() > 0;
    }
    if ($membership && (int) $membership['package_sort_order'] === 3 && (int) ($membership['monthly_addon_service_id'] ?? 0) > 0) {
        $addonServiceQuery = $pdo->prepare('SELECT name FROM services WHERE id = ? AND is_active = 1');
        $addonServiceQuery->execute([$membership['monthly_addon_service_id']]);
        $addonServiceName = $addonServiceQuery->fetchColumn() ?: null;
        $addonUsageQuery = $pdo->prepare("SELECT id FROM membership_addon_usage WHERE membership_id = ? AND usage_period = ? AND status = 'used' LIMIT 1");
        $addonUsageQuery->execute([$membership['id'], date('Y-m')]);
        $addonAvailable = !$addonUsageQuery->fetchColumn();
    }
    $history = $pdo->prepare('SELECT * FROM loyalty_stamps WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 30');
    $history->execute([$user['id']]);
    $stampHistory = $history->fetchAll();
    $memberQuery = $pdo->prepare('SELECT cm.*, mp.benefits FROM customer_memberships cm JOIN membership_packages mp ON mp.id = cm.package_id WHERE cm.user_id = ? ORDER BY cm.created_at DESC, cm.id DESC');
    $memberQuery->execute([$user['id']]);
    $memberships = $memberQuery->fetchAll();
    $noticeQuery = $pdo->prepare("SELECT id, package_name FROM customer_memberships WHERE user_id = ? AND status = 'active' AND payment_status = 'paid' AND payment_proof IS NOT NULL AND approval_notified_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 1");
    $noticeQuery->execute([$user['id']]);
    $notice = $noticeQuery->fetch();
    if ($notice) {
        $markNotice = $pdo->prepare('UPDATE customer_memberships SET approval_notified_at = NOW() WHERE id = ? AND approval_notified_at IS NULL');
        $markNotice->execute([$notice['id']]);
        if ($markNotice->rowCount() === 1) {
            $approvedMembershipNotice = $notice['package_name'];
        }
    }
    $usage = $pdo->prepare("SELECT mcu.status, mcu.created_at, b.booking_date, b.booking_time, s.name AS service_name, cm.package_name FROM membership_credit_usage mcu JOIN customer_memberships cm ON cm.id = mcu.membership_id JOIN bookings b ON b.id = mcu.booking_id JOIN services s ON s.id = b.service_id WHERE cm.user_id = ? ORDER BY mcu.created_at DESC");
    $usage->execute([$user['id']]);
    $creditHistory = $usage->fetchAll();
    $addonUsage = $pdo->prepare("SELECT mau.status, mau.usage_period, mau.created_at, b.booking_date, b.booking_time, s.name AS service_name, cm.package_name
        FROM membership_addon_usage mau JOIN customer_memberships cm ON cm.id = mau.membership_id
        JOIN bookings b ON b.id = mau.booking_id JOIN services s ON s.id = b.service_id
        WHERE cm.user_id = ? ORDER BY mau.created_at DESC LIMIT 30");
    $addonUsage->execute([$user['id']]);
    $addonHistory = $addonUsage->fetchAll();
}
$packages = $pdo->query('SELECT * FROM membership_packages WHERE is_active = 1 ORDER BY sort_order, price')->fetchAll();
$pendingMembership = null;
foreach ($memberships as $membershipRecord) {
    if ($membershipRecord['status'] === 'pending' && $membershipRecord['payment_status'] === 'pending') {
        $pendingMembership = $membershipRecord;
        break;
    }
}

page_header('Promo & Member');
?>
<section class="container dashboard-wrap promo-member-page">
    <div class="dashboard-head"><div><span class="eyebrow">Benefit untuk gaya terbaikmu</span><h1>Promo &amp; Member.</h1><p class="muted">Temukan penawaran, kumpulkan stamp, dan nikmati benefit membership DF Barbershop.</p></div></div>
    <?php if ($user && $user['role'] === 'customer'): ?><?php customer_nav('promo-member'); ?><?php endif; ?>

    <section id="promo" class="section-anchor">
        <div class="section-heading"><div><span class="eyebrow">Penawaran aktif</span><h2 class="section-title">Promo diskon.</h2></div></div>
        <?php if ($promotions): ?><div class="grid promo-member-grid"><?php foreach ($promotions as $promo): ?><article class="panel offer-card"><span class="status status-paid"><?= $promo['discount_type'] === 'percent' ? (int) $promo['discount_value'] . '% OFF' : rupiah($promo['discount_value']) . ' OFF' ?></span><h3><?= e($promo['name']) ?></h3><p><?= e($promo['description']) ?></p><?php if ($promo['code']): ?><p class="promo-code"><span>Kode promo</span><strong><?= e($promo['code']) ?></strong></p><?php endif; ?><p class="detail">Minimum <?= rupiah($promo['min_transaction']) ?> · berlaku sampai <?= e(date('d M Y', strtotime($promo['ends_at']))) ?><?php if ($promo['quota'] !== null): ?> · sisa kuota <?= max(0, (int) $promo['quota'] - (int) $promo['used_count']) ?><?php endif; ?><?php if ($promo['members_only']): ?> · khusus member<?php endif; ?></p></article><?php endforeach; ?></div><?php else: ?><div class="empty">Belum ada promo yang aktif saat ini.</div><?php endif; ?>
    </section>

    <section id="bundling" class="section-anchor">
        <div class="section-heading"><div><span class="eyebrow">Pilih lebih hemat</span><h2 class="section-title">Paket bundling.</h2></div></div>
        <?php if ($bundles): ?><div class="grid promo-member-grid"><?php foreach ($bundles as $bundle): ?><article class="panel offer-card"><?php if ($bundle['image_url']): ?><img class="bundle-image" src="<?= e(catalog_image_url($bundle['image_url'])) ?>" alt="<?= e($bundle['name']) ?>"><?php endif; ?><h3><?= e($bundle['name']) ?></h3><p><?= e($bundle['description']) ?></p><?php $bundleItems->execute([$bundle['id']]); ?><ul class="bundle-list"><?php foreach ($bundleItems->fetchAll() as $item): ?><li><?= e($item['item_name'] ?? 'Item tidak tersedia') ?> × <?= (int) $item['quantity'] ?></li><?php endforeach; ?></ul><div class="summary-line"><span>Harga normal</span><del><?= rupiah($bundle['regular_price']) ?></del></div><div class="summary-line summary-total"><span>Harga bundling</span><strong><?= rupiah($bundle['bundle_price']) ?></strong></div><p class="detail">Berlaku sampai <?= e(date('d M Y', strtotime($bundle['ends_at']))) ?><?php if ((int) $bundle['minimum_member_rank'] > 0): ?> · Member <?= e(['','Silver','Gold','Platinum'][(int) $bundle['minimum_member_rank']]) ?>+<?php endif; ?></p><?php if ((int) $bundle['minimum_member_rank'] <= $memberRank && $user && $user['role'] === 'customer'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_bundle"><input type="hidden" name="bundle_id" value="<?= (int) $bundle['id'] ?>"><button type="submit">Tambah ke keranjang</button></form><?php elseif ((int) $bundle['minimum_member_rank'] > 0): ?><a class="button button-outline" href="<?= e(app_url(($user ? '/customer/promo-member.php#membership' : '/auth/login.php'))) ?>"><?= $user ? 'Lihat membership' : 'Masuk untuk mengakses' ?></a><?php elseif ($user): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_bundle"><input type="hidden" name="bundle_id" value="<?= (int) $bundle['id'] ?>"><button type="submit">Tambah ke keranjang</button></form><?php else: ?><a class="button" href="<?= e(app_url('/auth/login.php')) ?>">Masuk untuk membeli</a><?php endif; ?></article><?php endforeach; ?></div><?php else: ?><div class="empty">Paket bundling belum tersedia.</div><?php endif; ?>
    </section>

    <section id="stamp" class="section-anchor">
        <div class="section-heading"><div><span class="eyebrow">Grooming Stamp Card</span><h2 class="section-title">Stamp loyalty.</h2><p class="muted">Kumpulkan <?= $goal ?> stamp dari haircut reguler yang selesai dan sudah dibayar untuk memperoleh 1 reward haircut reguler gratis.</p></div></div>
        <?php if ($user && $user['role'] === 'customer'): ?>
            <article class="panel stamp-card">
                <div class="stamp-grid"><?php for ($index = 1; $index <= $goal; $index++): ?><div class="stamp-cell<?= $index <= ($balance % $goal) ? ' is-earned' : '' ?>"><span><?= $index <= ($balance % $goal) ? '✓' : '•' ?></span><small>Stamp <?= $index ?></small></div><?php endfor; ?></div>
                <div class="section-heading"><div><span class="eyebrow">Progress kamu</span><h3><?= $balance % $goal ?>/<?= $goal ?> stamp</h3></div><strong><?= intdiv($balance, $goal) ?> reward tersedia</strong></div>
                <div class="stamp-progress"><span style="width:<?= (int) round(($balance % $goal) / $goal * 100) ?>%"></span></div>
                <?php if (intdiv($balance, $goal) > 0): ?><p class="detail">Reward stamp tidak dapat digunakan untuk menghapus biaya booking; setiap booking dikenakan harga layanan.</p><?php else: ?><p class="detail">Stamp ditambahkan otomatis setelah haircut reguler selesai dan pembayaran dikonfirmasi admin.</p><?php endif; ?>
                <h3>Riwayat stamp &amp; reward</h3><?php if ($stampHistory): ?><div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Aktivitas</th><th>Perubahan</th></tr></thead><tbody><?php foreach ($stampHistory as $stamp): ?><tr><td><?= e(date('d M Y, H:i', strtotime($stamp['created_at']))) ?></td><td><?= e($stamp['description']) ?></td><td><?= (int) $stamp['amount'] > 0 ? '+' : '' ?><?= (int) $stamp['amount'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="detail">Belum ada aktivitas stamp.</p><?php endif; ?>
            </article>
        <?php else: ?><div class="empty">Masuk atau daftar untuk melihat progres stamp loyalty. <a href="<?= e(app_url('/auth/login.php')) ?>">Masuk →</a></div><?php endif; ?>
    </section>

    <section id="membership" class="section-anchor">
        <div class="section-heading"><div><span class="eyebrow">Benefit selama periode aktif</span><h2 class="section-title">Membership berbayar.</h2><p class="muted">Kredit berlaku untuk layanan haircut reguler yang ditetapkan DF Barbershop. Membership aktif setelah transfer diverifikasi admin.</p></div></div>
        <?php if ($membership): ?><article class="panel membership-current"><span class="status status-paid">Aktif</span><h3><?= e($membership['package_name']) ?> Member</h3><p>Masa aktif: <?= e(date('d M Y', strtotime($membership['starts_at']))) ?> – <?= e(date('d M Y', strtotime($membership['ends_at']))) ?></p><p><strong><?= (int) $membership['credits_remaining'] ?> / <?= (int) $membership['credits_total'] ?></strong> kredit haircut reguler tersisa · diskon produk <?= (int) $membership['product_discount'] ?>%</p><a class="button button-outline" href="<?= e(app_url('/customer/booking.php')) ?>">Buat booking berbayar</a></article><?php endif; ?>
        <?php if ($pendingMembership && $pendingMembership['payment_proof']): ?><div class="flash">Pembayaran <?= e($pendingMembership['package_name']) ?> Member berstatus menunggu verifikasi admin.</div><?php elseif ($pendingMembership): ?><div class="flash">Permintaan <?= e($pendingMembership['package_name']) ?> Member perlu dilanjutkan dengan pembayaran dan bukti transfer. <a href="<?= e(app_url('/customer/membership-payment.php?package_id=' . (int) $pendingMembership['package_id'])) ?>">Lanjutkan pembayaran</a></div><?php endif; ?>
        <div class="grid promo-member-grid membership-grid"><?php foreach ($packages as $package): ?><article class="panel membership-card<?= strtolower($package['name']) === 'gold' ? ' membership-featured' : '' ?>"><span class="eyebrow"><?= e($package['name']) ?> Member</span><h3><?= rupiah($package['price']) ?><small> / bulan + PPN <?= MEMBERSHIP_PPN_RATE ?>%</small></h3><p><?= e($package['description']) ?></p><ul><?php foreach (preg_split('/\r\n|\r|\n/', $package['benefits']) as $benefit): ?><li><?= e($benefit) ?></li><?php endforeach; ?></ul><?php if ($user && $user['role'] === 'customer'): ?><?php if ($membership || $pendingMembership): ?><span class="button button-outline membership-unavailable"><?= $membership ? 'Membership aktif' : 'Menunggu verifikasi' ?></span><?php else: ?><a class="button" href="<?= e(app_url('/customer/membership-payment.php?package_id=' . (int) $package['id'])) ?>">Pilih paket · lanjut bayar</a><?php endif; ?><?php else: ?><a class="button" href="<?= e(app_url('/auth/login.php')) ?>">Masuk untuk berlangganan</a><?php endif; ?></article><?php endforeach; ?></div>
        <?php if ($user && $memberships): ?><h3>Riwayat transaksi membership</h3><div class="table-wrap"><table><thead><tr><th>Paket</th><th>Pembayaran</th><th>Status</th><th>Kredit</th><th>Periode</th></tr></thead><tbody><?php foreach ($memberships as $record): $displayStatus = $record['status'] === 'active' && $record['ends_at'] <= date('Y-m-d H:i:s') ? 'expired' : $record['status']; ?><tr><td><?= e($record['package_name']) ?> · <?= rupiah($record['price_paid']) ?></td><td><?= e(payment_status_label($record['payment_status'])) ?> · transfer bank</td><td><?= e(status_label($displayStatus)) ?></td><td><?= (int) $record['credits_remaining'] ?>/<?= (int) $record['credits_total'] ?></td><td><?= $record['starts_at'] ? e(date('d M Y', strtotime($record['starts_at'])) . ' – ' . date('d M Y', strtotime($record['ends_at']))) : 'Menunggu verifikasi' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        <?php if ($user && $creditHistory): ?><h3>Riwayat penggunaan kredit</h3><div class="table-wrap"><table><thead><tr><th>Paket</th><th>Tanggal</th><th>Layanan</th><th>Status</th></tr></thead><tbody><?php foreach ($creditHistory as $credit): ?><tr><td><?= e($credit['package_name']) ?></td><td><?= e(date('d M Y', strtotime($credit['booking_date']))) ?> · <?= e(substr($credit['booking_time'], 0, 5)) ?></td><td><?= e($credit['service_name']) ?></td><td><?= e($credit['status'] === 'used' ? 'Terpakai' : 'Dikembalikan') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        <?php if ($user && $addonHistory): ?><h3>Riwayat add-on Platinum</h3><div class="table-wrap"><table><thead><tr><th>Paket</th><th>Periode</th><th>Layanan</th><th>Status</th></tr></thead><tbody><?php foreach ($addonHistory as $addon): ?><tr><td><?= e($addon['package_name']) ?></td><td><?= e($addon['usage_period']) ?></td><td><?= e($addon['service_name']) ?></td><td><?= e($addon['status'] === 'used' ? 'Terpakai' : 'Dikembalikan') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    <?php if ($user && $user['role'] === 'customer' && ($membership || $birthdayVoucher)): ?>
    <section id="member-benefits" class="section-anchor">
        <div class="section-heading"><div><span class="eyebrow">Benefit tambahan member</span><h2 class="section-title">Voucher &amp; add-on.</h2></div></div>
        <?php if (($membership && (int) $membership['package_sort_order'] === 2) || $birthdayVoucher): ?>
        <article class="panel offer-card"><h3>Voucher ulang tahun Gold</h3>
            <?php if (!$customerBirthDate): ?><p>Tambahkan tanggal lahir di profil untuk mengaktifkan voucher ulang tahun.</p><a class="button button-outline" href="<?= e(app_url('/customer/profile.php')) ?>">Lengkapi profil</a>
            <?php elseif (date('m', strtotime((string) $customerBirthDate)) !== date('m')): ?><p class="detail">Voucher tersedia pada bulan ulang tahunmu, selama keanggotaan Gold aktif.</p>
            <?php elseif (!$membership || (int) $membership['package_sort_order'] !== 2 || (int) $membership['birthday_voucher_amount'] < 1): ?><p class="detail">Voucher ulang tahun memerlukan membership Gold aktif.</p>
            <?php elseif ($birthdayVoucher && $birthdayVoucherRedeemed): ?><p>Voucher <?= rupiah($birthdayVoucher['discount_value']) ?> sudah digunakan tahun ini.</p>
            <?php elseif ($birthdayVoucher && $birthdayVoucher['ends_at'] < date('Y-m-d H:i:s')): ?><p>Voucher tahun ini sudah kedaluwarsa.</p>
            <?php elseif ($birthdayVoucher): ?><p>Gunakan kode <strong class="promo-code"><?= e($birthdayVoucher['code']) ?></strong> pada checkout sebelum <?= e(date('d M Y', strtotime($birthdayVoucher['ends_at']))) ?>.</p><a class="button button-outline" href="<?= e(app_url('/customer/products.php')) ?>">Belanja produk</a> <a class="button button-outline" href="<?= e(app_url('/customer/booking.php')) ?>">Booking layanan</a>
            <?php else: ?><p>Voucher bulan ini: <?= rupiah($membership['birthday_voucher_amount']) ?>. Berlaku satu kali sampai akhir bulan.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="claim_birthday_voucher"><button type="submit">Klaim voucher ulang tahun</button></form><?php endif; ?>
        </article>
        <?php endif; ?>
        <?php if ($membership && (int) $membership['package_sort_order'] === 3 && $addonServiceName): ?>
        <article class="panel offer-card"><h3>Add-on Platinum</h3><p><?= e($addonServiceName) ?> · layanan tetap dikenakan harga booking yang berlaku.</p><a class="button button-outline" href="<?= e(app_url('/customer/booking.php?service=' . (int) $membership['monthly_addon_service_id'])) ?>">Pilih layanan</a></article>
        <?php elseif ($membership && (int) $membership['package_sort_order'] === 3): ?><article class="panel offer-card"><h3>Add-on Platinum</h3><p class="detail">Layanan add-on belum diatur admin. Hubungi tim DF Barbershop.</p></article><?php endif; ?>
    </section>
    <?php endif; ?>
</section>
<?php if ($approvedMembershipNotice !== null): ?><script>alert(<?= json_encode('Pembayaran berhasil diverifikasi. Selamat, membership ' . $approvedMembershipNotice . ' sudah aktif!', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);</script><?php endif; ?>
<?php page_footer(); ?>
