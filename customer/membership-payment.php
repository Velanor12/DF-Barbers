<?php
require __DIR__ . '/../app/bootstrap.php';

$user = require_login();
if ($user['role'] !== 'customer') {
    redirect('/admin/promo-member.php');
}

$pdo = db();
$taxRate = MEMBERSHIP_PPN_RATE;
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$packageId = filter_input($isPost ? INPUT_POST : INPUT_GET, 'package_id', FILTER_VALIDATE_INT);
$packageQuery = $pdo->prepare('SELECT * FROM membership_packages WHERE id = ? AND is_active = 1');
$packageQuery->execute([$packageId]);
$package = $packageQuery->fetch();
if (!$package) {
    flash('Paket membership tidak tersedia.', 'error');
    redirect('/customer/promo-member.php#membership');
}

$pendingQuery = $pdo->prepare("SELECT * FROM customer_memberships WHERE user_id = ? AND status = 'pending' AND payment_status = 'pending' ORDER BY created_at DESC, id DESC LIMIT 1");
$pendingQuery->execute([$user['id']]);
$pendingMembership = $pendingQuery->fetch() ?: null;
$activeMembership = active_membership($pdo, (int) $user['id']);
if (!$isPost && $pendingMembership && $pendingMembership['payment_proof']) {
    flash('Pembayaran membership sebelumnya masih menunggu verifikasi.', 'error');
    redirect('/customer/promo-member.php#membership');
}
if (!$isPost && $pendingMembership && (int) $pendingMembership['package_id'] !== (int) $package['id']) {
    redirect('/customer/membership-payment.php?package_id=' . (int) $pendingMembership['package_id']);
}
if (!$isPost && $activeMembership) {
    flash('Membership aktif masih berlaku hingga ' . date('d-m-Y', strtotime($activeMembership['ends_at'])) . '.', 'error');
    redirect('/customer/promo-member.php#membership');
}

$accountQuery = $pdo->prepare('SELECT name, phone, birth_date FROM users WHERE id = ?');
$accountQuery->execute([$user['id']]);
$account = $accountQuery->fetch();
$error = '';
$savedPaymentProof = null;
$savePaymentProof = static function (): string {
    $file = $_FILES['payment_proof'] ?? null;
    if (!is_array($file) || !is_int($file['error'] ?? null)) {
        throw new RuntimeException('Unggahan bukti transfer tidak valid. Pilih file kembali.');
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Unggah bukti transfer sebelum mengirim pembayaran.');
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Ukuran bukti transfer maksimal 5 MB.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Bukti transfer gagal diunggah. Silakan coba kembali.');
    }
    $temporaryFile = $file['tmp_name'] ?? '';
    $size = is_string($temporaryFile) ? filesize($temporaryFile) : false;
    if ($size === false || $size < 1 || $size > 5 * 1024 * 1024) {
        throw new RuntimeException('Ukuran bukti transfer maksimal 5 MB.');
    }
    $image = @getimagesize($temporaryFile);
    $formats = [
        IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
        IMAGETYPE_PNG => ['png', 'image/png'],
        IMAGETYPE_WEBP => ['webp', 'image/webp'],
    ];
    $format = $image ? ($formats[$image[2]] ?? null) : null;
    if (!$format || ($image['mime'] ?? '') !== $format[1]) {
        throw new RuntimeException('Bukti transfer harus berupa gambar JPEG, PNG, atau WebP.');
    }
    $directory = dirname(__DIR__) . '/storage/payment-proofs';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan bukti transfer tidak dapat dibuat.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $format[0];
    if (!move_uploaded_file($temporaryFile, $directory . '/' . $filename)) {
        throw new RuntimeException('Bukti transfer tidak dapat disimpan. Periksa izin folder storage.');
    }
    return $filename;
};

if ($isPost) {
    verify_csrf();
    $nameInput = $_POST['name'] ?? '';
    $phoneInput = $_POST['phone'] ?? '';
    $birthDateInput = $_POST['birth_date'] ?? '';
    $name = is_string($nameInput) ? trim($nameInput) : '';
    $phone = is_string($phoneInput) ? trim($phoneInput) : '';
    $birthDate = is_string($birthDateInput) ? trim($birthDateInput) : '';
    $parsedBirthDate = $birthDate !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate) : false;
    $birthDateErrors = DateTimeImmutable::getLastErrors();
    $birthDateValid = $parsedBirthDate
        && $parsedBirthDate->format('Y-m-d') === $birthDate
        && (!$birthDateErrors || (!$birthDateErrors['warning_count'] && !$birthDateErrors['error_count']))
        && $birthDate <= date('Y-m-d');

    if (mb_strlen($name) < 2 || mb_strlen($phone) < 8 || !$birthDateValid) {
        $error = 'Isi nama, nomor telepon, dan tanggal lahir yang valid.';
    } else {
        try {
            $savedPaymentProof = $savePaymentProof();
            $pdo->beginTransaction();
            $lockUser = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lockUser->execute([$user['id']]);
            $lockedPackageQuery = $pdo->prepare('SELECT * FROM membership_packages WHERE id = ? AND is_active = 1 FOR UPDATE');
            $lockedPackageQuery->execute([$packageId]);
            $lockedPackage = $lockedPackageQuery->fetch();
            if (!$lockedPackage) {
                throw new RuntimeException('Paket membership tidak tersedia. Muat ulang halaman.');
            }
            if ((int) $lockedPackage['price'] !== (int) $package['price']) {
                throw new RuntimeException('Harga paket berubah. Muat ulang halaman pembayaran.');
            }
            $pending = $pdo->prepare("SELECT * FROM customer_memberships WHERE user_id = ? AND status = 'pending' AND payment_status = 'pending' ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE");
            $pending->execute([$user['id']]);
            $pendingMembership = $pending->fetch() ?: null;
            if ($pendingMembership && $pendingMembership['payment_proof']) {
                throw new RuntimeException('Pembayaran membership sebelumnya masih menunggu verifikasi.');
            }
            if ($pendingMembership && (int) $pendingMembership['package_id'] !== (int) $lockedPackage['id']) {
                throw new RuntimeException('Paket untuk permintaan membership sebelumnya tidak sesuai.');
            }
            $active = active_membership($pdo, (int) $user['id'], true);
            if ($active) {
                throw new RuntimeException('Membership aktif masih berlaku hingga ' . date('d-m-Y', strtotime($active['ends_at'])) . '.');
            }

            $basePrice = (int) $lockedPackage['price'];
            $taxAmount = (int) round($basePrice * $taxRate / 100, 0, PHP_ROUND_HALF_UP);
            $total = $basePrice + $taxAmount;
            if ($pendingMembership) {
                $updatePayment = $pdo->prepare("UPDATE customer_memberships SET base_price = ?, tax_amount = ?, price_paid = ?, payment_method = 'bank_transfer', payment_proof = ? WHERE id = ? AND payment_proof IS NULL");
                $updatePayment->execute([$basePrice, $taxAmount, $total, $savedPaymentProof, $pendingMembership['id']]);
                if ($updatePayment->rowCount() !== 1) {
                    throw new RuntimeException('Permintaan membership berubah. Muat ulang halaman lalu coba kembali.');
                }
            } else {
                $insert = $pdo->prepare("INSERT INTO customer_memberships (user_id, package_id, package_name, base_price, tax_amount, price_paid, credits_total, credits_remaining, product_discount, status, payment_status, payment_method, payment_proof) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', 'bank_transfer', ?)");
                $insert->execute([
                    $user['id'], $lockedPackage['id'], $lockedPackage['name'], $basePrice, $taxAmount, $total,
                    $lockedPackage['haircut_credits'], $lockedPackage['haircut_credits'],
                    $lockedPackage['product_discount'], $savedPaymentProof,
                ]);
            }
            $updateUser = $pdo->prepare('UPDATE users SET name = ?, phone = ?, birth_date = ? WHERE id = ?');
            $updateUser->execute([$name, $phone, $birthDate, $user['id']]);
            $pdo->commit();

            $_SESSION['user']['name'] = $name;
            $_SESSION['user']['phone'] = $phone;
            $savedPaymentProof = null;
            flash('Pembayaran membership terkirim. Status menunggu verifikasi admin.');
            redirect('/customer/promo-member.php#membership');
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($savedPaymentProof !== null) {
                $proofPath = dirname(__DIR__) . '/storage/payment-proofs/' . $savedPaymentProof;
                if (is_file($proofPath)) {
                    unlink($proofPath);
                }
            }
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($savedPaymentProof !== null) {
                $proofPath = dirname(__DIR__) . '/storage/payment-proofs/' . $savedPaymentProof;
                if (is_file($proofPath)) {
                    unlink($proofPath);
                }
            }
            throw $exception;
        }
    }
}

$basePrice = (int) $package['price'];
$taxAmount = (int) round($basePrice * $taxRate / 100, 0, PHP_ROUND_HALF_UP);
page_header('Pembayaran Membership');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head"><div><span class="eyebrow">Pembayaran membership</span><h1>Konfirmasi paket.</h1></div></div>
    <?php customer_nav('promo-member'); ?>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <div class="two-col">
        <section class="panel">
            <h2>Data pelanggan</h2>
            <form class="form-stack" method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="package_id" value="<?= (int) $package['id'] ?>">
                <div class="field"><label for="name">Nama lengkap</label><input id="name" name="name" required value="<?= e(is_string($_POST['name'] ?? null) ? $_POST['name'] : $account['name']) ?>"></div>
                <div class="field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" type="tel" required value="<?= e(is_string($_POST['phone'] ?? null) ? $_POST['phone'] : $account['phone']) ?>"></div>
                <div class="field"><label for="birth_date">Tanggal lahir</label><input id="birth_date" name="birth_date" type="date" max="<?= date('Y-m-d') ?>" required value="<?= e(is_string($_POST['birth_date'] ?? null) ? $_POST['birth_date'] : ($account['birth_date'] ?? '')) ?>"><small>Tanggal lahir digunakan untuk benefit voucher ulang tahun sesuai paket member.</small></div>
                <div class="field"><label for="payment_method">Metode pembayaran</label><input id="payment_method" value="Transfer bank" readonly><small>Pembayaran hanya tersedia melalui transfer bank.</small></div>
                <div class="field"><label for="payment_proof">Bukti transfer <span aria-hidden="true">*</span></label><input id="payment_proof" name="payment_proof" type="file" accept="image/jpeg,image/png,image/webp" required><small>Format JPEG, PNG, atau WebP, maksimal 5 MB.</small></div>
                <button type="submit">Kirim bukti pembayaran · <?= rupiah($basePrice + $taxAmount) ?></button>
            </form>
        </section>
        <aside class="panel">
            <span class="eyebrow"><?= e($package['name']) ?> Member</span>
            <h2><?= e($package['name']) ?> · benefit paket</h2>
            <p><?= e($package['description']) ?></p>
            <ul class="bundle-list"><?php foreach (preg_split('/\r\n|\r|\n/', $package['benefits']) as $benefit): ?><li><?= e($benefit) ?></li><?php endforeach; ?></ul>
            <div class="summary-line"><span>Harga paket</span><strong><?= rupiah($basePrice) ?></strong></div>
            <div class="summary-line"><span>PPN (<?= $taxRate ?>%)</span><strong><?= rupiah($taxAmount) ?></strong></div>
            <div class="summary-line summary-total"><span>Total pembayaran</span><strong><?= rupiah($basePrice + $taxAmount) ?></strong></div>
            <p class="detail">Membership berstatus menunggu dan baru aktif setelah admin memverifikasi bukti transfer.</p>
            <a class="button button-outline" href="<?= e(app_url('/customer/promo-member.php#membership')) ?>">Kembali pilih paket</a>
        </aside>
    </div>
</section>
<?php page_footer(); ?>
