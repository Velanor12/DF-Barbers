<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') {
    redirect('/admin/dashboard.php');
}
$pdo = db();
$services = $pdo->query('SELECT id, name, price, duration FROM services WHERE is_active = 1 AND price > 0 ORDER BY name')->fetchAll();
$program = $pdo->query('SELECT * FROM loyalty_programs WHERE id = 1')->fetch();
$eligibleServiceId = (int) ($program['eligible_service_id'] ?? 0);
$activeMember = active_membership($pdo, (int) $user['id']);
$addonServiceId = $activeMember && (int) $activeMember['package_sort_order'] === 3 ? (int) ($activeMember['monthly_addon_service_id'] ?? 0) : 0;
if ($addonServiceId && !array_filter($services, static fn($service) => (int) $service['id'] === $addonServiceId)) {
    $addonServiceId = 0;
}
$requestedAddon = ($_GET['addon'] ?? '') === '1';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$selectedService = filter_input(INPUT_POST, 'service_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'service', FILTER_VALIDATE_INT)
    ?: ($requestedAddon && $addonServiceId ? $addonServiceId : ($eligibleServiceId ?: (int) ($services[0]['id'] ?? 0)));
$selected = null;
foreach ($services as $service) {
    if ((int) $service['id'] === (int) $selectedService) {
        $selected = $service;
        break;
    }
}
$promoCode = $_POST['promo_code'] ?? '';
$promoCode = is_string($promoCode) ? trim($promoCode) : '';
$serviceQuotes = [];
foreach ($services as $service) {
    $servicePrice = (int) $service['price'];
    $quote = promotion_for_checkout($pdo, $promoCode, (int) $user['id'], [
        ['type' => 'service', 'id' => (int) $service['id'], 'amount' => $servicePrice],
    ], $servicePrice);
    $serviceDiscount = min((int) $quote['discount'], $servicePrice - 1);
    $serviceQuotes[(int) $service['id']] = [
        'price' => $servicePrice,
        'discount' => $serviceDiscount,
        'total' => max(1, $servicePrice - $serviceDiscount),
        'error' => $quote['error'],
    ];
}
$selectedQuote = $selected ? ($serviceQuotes[(int) $selected['id']] ?? null) : null;
$quotePromo = ['promotion' => null, 'discount' => $selectedQuote['discount'] ?? 0, 'error' => $selectedQuote['error'] ?? ''];
$discount = (int) $quotePromo['discount'];
$error = $selected && (int) $selected['price'] < 1
    ? 'Harga layanan tidak valid. Hubungi admin.'
    : $quotePromo['error'];
$paymentMethods = ['bank_transfer', 'cod'];
$postedPayment = $_POST['payment_method'] ?? 'bank_transfer';
$paymentSelectionValid = is_string($postedPayment) && in_array($postedPayment, $paymentMethods, true);
$selectedPayment = $paymentSelectionValid ? $postedPayment : 'bank_transfer';
$hasScheduleConflict = static function (PDO $pdo, string $date, string $time, int $duration): bool {
    $start = new DateTimeImmutable($date . ' ' . $time);
    $end = $start->modify('+' . $duration . ' minutes');
    $windowStart = $start->modify('-1 day')->format('Y-m-d');
    $windowEnd = $end->modify('+1 day')->format('Y-m-d');
    $query = $pdo->prepare("
        SELECT b.booking_date, b.booking_time, s.duration
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        WHERE b.status IN ('pending', 'confirmed')
          AND b.booking_date BETWEEN ? AND ?
    ");
    $query->execute([$windowStart, $windowEnd]);
    foreach ($query->fetchAll() as $booking) {
        $bookingStart = new DateTimeImmutable($booking['booking_date'] . ' ' . $booking['booking_time']);
        $bookingEnd = $bookingStart->modify('+' . (int) $booking['duration'] . ' minutes');
        if ($bookingStart < $end && $bookingEnd > $start) {
            return true;
        }
    }
    return false;
};
$savePaymentProof = static function (): string {
    $file = $_FILES['payment_proof'] ?? null;
    if (!is_array($file) || !is_int($file['error'] ?? null)) {
        throw new RuntimeException('Unggahan bukti transfer tidak valid. Pilih file kembali.');
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Unggah bukti transfer sebelum mengirim booking transfer.');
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
    $date = $_POST['booking_date'] ?? '';
    $time = $_POST['booking_time'] ?? '';
    $notesInput = $_POST['notes'] ?? '';
    $notes = is_string($notesInput) ? trim($notesInput) : '';
    $validDate = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    $dateErrors = DateTimeImmutable::getLastErrors();
    $validTimes = [];
    for ($hour = 9; $hour <= 21; $hour++) {
        foreach (['00', '30'] as $minute) {
            $validTimes[] = sprintf('%02d:%s', $hour, $minute);
        }
    }
    if (!$selected || !$validDate || $validDate->format('Y-m-d') !== $date || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count']))
        || $date < date('Y-m-d') || !is_string($time) || !in_array($time, $validTimes, true) || mb_strlen($notes) > 500
        || !$paymentSelectionValid) {
        $error = 'Periksa kembali layanan, tanggal, jam booking, dan catatan.';
    } elseif ($date === date('Y-m-d') && $time <= date('H:i')) {
        $error = 'Jam booking harus lebih dari waktu sekarang.';
    } elseif ((int) $selected['price'] < 1) {
        $error = 'Harga layanan tidak valid. Hubungi admin.';
    } elseif ($quotePromo['error'] !== '') {
        $error = $quotePromo['error'];
    } elseif ($hasScheduleConflict($pdo, $date, $time, (int) $selected['duration'])) {
        $error = 'Jadwal tersebut bertumpang tindih dengan booking lain. Silakan pilih jam lain.';
    } else {
        $scheduleLockAcquired = false;
        $savedPaymentProof = null;
        try {
            if ($selectedPayment === 'bank_transfer') {
                $savedPaymentProof = $savePaymentProof();
            }
            $scheduleLock = $pdo->query("SELECT GET_LOCK('df_barber_booking_schedule', 10)");
            if ((int) $scheduleLock->fetchColumn() !== 1) {
                throw new RuntimeException('Jadwal sedang diproses. Silakan coba beberapa saat lagi.');
            }
            $scheduleLockAcquired = true;
            $pdo->beginTransaction();
            $accountLock = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $accountLock->execute([$user['id']]);
            $serviceLock = $pdo->prepare('SELECT id, name, price, duration FROM services WHERE id = ? AND is_active = 1 FOR UPDATE');
            $serviceLock->execute([$selected['id']]);
            $currentService = $serviceLock->fetch();
            if (!$currentService) {
                throw new RuntimeException('Layanan sudah tidak tersedia.');
            }
            if ((int) $currentService['price'] !== (int) $selected['price']) {
                throw new RuntimeException('Harga layanan berubah. Muat ulang halaman booking.');
            }
            if ($hasScheduleConflict($pdo, $date, $time, (int) $currentService['duration'])) {
                throw new RuntimeException('Jadwal tersebut baru saja dipesan pelanggan lain. Silakan pilih jam lain.');
            }

            $currentPromo = promotion_for_checkout($pdo, $promoCode, (int) $user['id'], [
                ['type' => 'service', 'id' => (int) $currentService['id'], 'amount' => (int) $currentService['price']],
            ], (int) $currentService['price'], true);
            if ($currentPromo['error'] !== '') {
                throw new RuntimeException($currentPromo['error']);
            }
            $currentDiscount = min((int) $currentPromo['discount'], (int) $currentService['price'] - 1);
            $currentPromotion = $currentDiscount > 0 ? $currentPromo['promotion'] : null;
            $insert = $pdo->prepare("INSERT INTO bookings (user_id, service_id, booking_date, booking_time, notes, status, payment_status, payment_method, payment_proof, price_paid, discount_amount, promotion_code, membership_id, reward_redeemed, membership_benefit) VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $insert->execute([
                $user['id'], $currentService['id'], $date, $time, mb_substr($notes, 0, 500),
                $selectedPayment === 'bank_transfer' ? 'submitted' : 'pending',
                $selectedPayment, $savedPaymentProof,
                max(1, (int) $currentService['price'] - $currentDiscount), $currentDiscount,
                $currentPromotion ? ($promoCode !== '' ? strtoupper($promoCode) : null) : null, null, 0, '',
            ]);
            $bookingId = (int) $pdo->lastInsertId();
            if ($currentPromotion) {
                reserve_promotion($pdo, $currentPromotion, (int) $user['id'], $currentDiscount, 'booking_id', $bookingId);
            }
            $pdo->commit();
            $releaseLock = $pdo->query("SELECT RELEASE_LOCK('df_barber_booking_schedule')");
            $releaseLock->fetchColumn();
            $scheduleLockAcquired = false;
            $savedPaymentProof = null;
            flash($selectedPayment === 'cod'
                ? 'Booking berhasil dikirim. Pembayaran COD dilakukan di tempat setelah layanan selesai.'
                : 'Booking dan bukti transfer berhasil dikirim. Pembayaran menunggu konfirmasi admin.');
            redirect('/customer/bookings.php');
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
        } finally {
            if ($scheduleLockAcquired) {
                $releaseLock = $pdo->query("SELECT RELEASE_LOCK('df_barber_booking_schedule')");
                $releaseLock->fetchColumn();
            }
        }
    }
}

$effectivePrice = $selected && (int) $selected['price'] > 0
    ? max(1, (int) $selected['price'] - $discount)
    : null;
page_header('Booking layanan');
?>
<section class="container dashboard-wrap"><div class="dashboard-head"><div><span class="eyebrow">Pesan kursimu</span><h1>Booking layanan.</h1><p class="muted">Pilih layanan dan waktu, lalu tunggu konfirmasi dari tim kami.</p></div></div><?php customer_nav('booking'); ?><div class="panel" style="max-width:760px"><h2>Detail booking</h2><?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?><form class="form-stack" method="post" enctype="multipart/form-data"><?= csrf_field() ?><div class="field"><label for="service_id">Layanan</label><select id="service_id" name="service_id" required><option value="">Pilih layanan</option><?php foreach ($services as $service): ?><option value="<?= (int) $service['id'] ?>" <?= (int) $selectedService === (int) $service['id'] ? 'selected' : '' ?>><?= e($service['name']) ?> · <?= rupiah($service['price']) ?> · <?= (int) $service['duration'] ?> menit</option><?php endforeach; ?></select></div>
<div class="field"><label for="payment_method">Metode pembayaran</label><select id="payment_method" name="payment_method" required><option value="bank_transfer" <?= $selectedPayment === 'bank_transfer' ? 'selected' : '' ?>>Transfer bank</option><option value="cod" <?= $selectedPayment === 'cod' ? 'selected' : '' ?>>COD di tempat setelah layanan</option></select></div>
<div class="field" id="payment-proof-field"><label for="payment_proof">Bukti transfer <span aria-hidden="true">*</span></label><input id="payment_proof" name="payment_proof" type="file" accept="image/jpeg,image/png,image/webp"><small>Wajib untuk transfer. Format JPEG, PNG, atau WebP, maksimal 5 MB.</small></div>
<p class="detail">Harga booking selalu lebih dari Rp0. Reward dan kredit membership tidak menghapus biaya layanan.</p>
<div class="two-col"><div class="field"><label for="booking_date">Tanggal</label><input id="booking_date" name="booking_date" type="date" min="<?= date('Y-m-d') ?>" required value="<?= e($_POST['booking_date'] ?? '') ?>"></div><div class="field"><label for="booking_time">Jam</label><select id="booking_time" name="booking_time" required><option value="">Pilih jam</option><?php for ($hour = 9; $hour <= 21; $hour++): foreach (['00', '30'] as $minute): $timeValue = sprintf('%02d:%s', $hour, $minute); ?><option value="<?= $timeValue ?>" <?= ($_POST['booking_time'] ?? '') === $timeValue ? 'selected' : '' ?>><?= $timeValue ?></option><?php endforeach; endfor; ?></select></div></div><div class="field"><label for="promo_code">Kode promo layanan (opsional)</label><input id="promo_code" name="promo_code" maxlength="50" value="<?= e($promoCode) ?>"><small>Promo layanan dicatat pada booking dan dikunci sampai booking selesai atau dibatalkan.</small></div><div class="field"><label for="notes">Catatan (opsional)</label><textarea id="notes" name="notes" maxlength="500" placeholder="Gaya yang diinginkan atau catatan untuk barber"><?= e($_POST['notes'] ?? '') ?></textarea></div><div class="summary-line"><span>Harga layanan</span><strong id="service-price"><?= $selected ? rupiah((int) $selected['price']) : 'Pilih layanan' ?></strong></div><div class="summary-line" id="promo-discount-line" <?= $discount > 0 ? '' : 'hidden style="display:none"' ?>><span>Diskon promo</span><strong id="promo-discount">−<?= rupiah($discount) ?></strong></div><div class="summary-line summary-total"><span>Total booking</span><strong id="booking-total"><?= $effectivePrice === null ? 'Pilih layanan' : rupiah($effectivePrice) ?></strong></div><button id="booking-submit" class="booking-cta" type="submit" <?= $effectivePrice === null ? 'disabled' : '' ?>>Kirim booking · <?= $effectivePrice === null ? 'Pilih layanan' : rupiah($effectivePrice) ?></button></form></div></section>
<script>
const serviceQuotes = <?= json_encode($serviceQuotes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const serviceSelect = document.getElementById('service_id');
const servicePriceElement = document.getElementById('service-price');
const promoDiscountLine = document.getElementById('promo-discount-line');
const promoDiscountElement = document.getElementById('promo-discount');
const bookingTotalElement = document.getElementById('booking-total');
const bookingSubmit = document.getElementById('booking-submit');
const rupiahFormat = amount => 'Rp' + new Intl.NumberFormat('id-ID').format(amount);
const updateServicePrice = () => {
    const quote = serviceQuotes[serviceSelect.value];
    if (!quote) {
        servicePriceElement.textContent = 'Pilih layanan';
        promoDiscountLine.hidden = true;
        promoDiscountLine.style.display = 'none';
        bookingTotalElement.textContent = 'Pilih layanan';
        bookingSubmit.textContent = 'Kirim booking · Pilih layanan';
        bookingSubmit.disabled = true;
        return;
    }
    servicePriceElement.textContent = rupiahFormat(quote.price);
    promoDiscountLine.hidden = quote.discount < 1;
    promoDiscountLine.style.display = quote.discount > 0 ? '' : 'none';
    promoDiscountElement.textContent = '−' + rupiahFormat(quote.discount);
    bookingTotalElement.textContent = rupiahFormat(quote.total);
    bookingSubmit.textContent = 'Kirim booking · ' + rupiahFormat(quote.total);
    bookingSubmit.disabled = false;
};
serviceSelect.addEventListener('change', updateServicePrice);

const paymentMethodSelect = document.getElementById('payment_method');
const paymentProof = document.getElementById('payment_proof');
const paymentProofField = document.getElementById('payment-proof-field');
const updatePaymentProof = () => {
    const transferSelected = paymentMethodSelect.value === 'bank_transfer';
    paymentProof.required = transferSelected;
    paymentProofField.hidden = !transferSelected;
    paymentProofField.style.display = transferSelected ? '' : 'none';
};
paymentMethodSelect.addEventListener('change', updatePaymentProof);
updatePaymentProof();
</script>
<?php page_footer(); ?>
