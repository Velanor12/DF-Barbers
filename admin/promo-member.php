<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();
$error = '';
$editPromo = null;
$editBundle = null;
$editPackage = null;
foreach (['promo' => 'editPromo', 'bundle' => 'editBundle', 'package' => 'editPackage'] as $queryKey => $target) {
    $editId = filter_input(INPUT_GET, $queryKey, FILTER_VALIDATE_INT);
    if ($editId) {
        $table = ['promo' => 'promotions', 'bundle' => 'bundles', 'package' => 'membership_packages'][$queryKey];
        $query = $pdo->prepare($table === 'promotions' ? 'SELECT * FROM promotions WHERE id = ? AND user_id IS NULL' : "SELECT * FROM {$table} WHERE id = ?");
        $query->execute([$editId]);
        $$target = $query->fetch() ?: null;
    }
}

$dateValue = static function (mixed $value): ?string {
    if (!is_string($value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    $issues = DateTimeImmutable::getLastErrors();
    return $date && (!$issues || (!$issues['warning_count'] && !$issues['error_count'])) && $date->format('Y-m-d\TH:i') === $value
        ? $date->format('Y-m-d H:i:s')
        : null;
};
$postText = static function (string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_promo') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $name = $postText('name');
            $description = $postText('description');
            $type = $_POST['discount_type'] ?? '';
            $value = filter_input(INPUT_POST, 'discount_value', FILTER_VALIDATE_INT);
            $targetType = $_POST['target_type'] ?? 'all';
            $targetId = filter_input(INPUT_POST, 'target_id', FILTER_VALIDATE_INT);
            $minimum = filter_input(INPUT_POST, 'min_transaction', FILTER_VALIDATE_INT);
            $quotaRaw = $postText('quota');
            $quota = $quotaRaw === '' ? null : filter_var($quotaRaw, FILTER_VALIDATE_INT);
            $code = strtoupper($postText('code'));
            $startsAt = $dateValue($_POST['starts_at'] ?? null);
            $endsAt = $dateValue($_POST['ends_at'] ?? null);
            $memberOnly = isset($_POST['members_only']) ? 1 : 0;
            if (mb_strlen($name) < 2 || mb_strlen($name) > 150 || mb_strlen($description) > 2000
                || !in_array($type, ['percent', 'fixed'], true) || $value === false || $value < 1 || ($type === 'percent' && $value > 100)
                || !in_array($targetType, ['all', 'product', 'service'], true) || $minimum === false || $minimum === null || $minimum < 0
                || ($quota !== null && ($quota === false || $quota < 1)) || mb_strlen($code) > 50
                || !$startsAt || !$endsAt || $startsAt >= $endsAt) {
                throw new RuntimeException('Periksa nama, diskon, target, kuota, dan periode promo.');
            }
            if ($targetType !== 'all') {
                $table = $targetType === 'product' ? 'products' : 'services';
                $check = $pdo->prepare("SELECT id FROM {$table} WHERE id = ? AND is_active = 1");
                $check->execute([$targetId]);
                if (!$check->fetchColumn()) {
                    throw new RuntimeException('Target promo harus berupa produk atau layanan aktif.');
                }
            }
            $pdo->beginTransaction();
            if ($id) {
                $exists = $pdo->prepare('SELECT id FROM promotions WHERE id = ? AND user_id IS NULL FOR UPDATE');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    throw new RuntimeException('Promo yang akan diedit tidak ditemukan.');
                }
                $save = $pdo->prepare('UPDATE promotions SET name = ?, description = ?, discount_type = ?, discount_value = ?, code = ?, min_transaction = ?, quota = ?, starts_at = ?, ends_at = ?, members_only = ? WHERE id = ?');
                $save->execute([$name, $description, $type, $value, $code !== '' ? $code : null, $minimum, $quota, $startsAt, $endsAt, $memberOnly, $id]);
                $pdo->prepare('DELETE FROM promotion_items WHERE promotion_id = ?')->execute([$id]);
            } else {
                $save = $pdo->prepare('INSERT INTO promotions (name, description, discount_type, discount_value, code, min_transaction, quota, starts_at, ends_at, members_only) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $save->execute([$name, $description, $type, $value, $code !== '' ? $code : null, $minimum, $quota, $startsAt, $endsAt, $memberOnly]);
                $id = (int) $pdo->lastInsertId();
            }
            if ($targetType !== 'all') {
                $pdo->prepare('INSERT INTO promotion_items (promotion_id, item_type, item_id) VALUES (?, ?, ?)')->execute([$id, $targetType, $targetId]);
            }
            $pdo->commit();
            flash('Promo diskon berhasil disimpan.');
            redirect('/admin/promo-member.php#promos');
        }

        if ($action === 'save_bundle') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $name = $postText('name');
            $description = $postText('description');
            $bundlePrice = filter_input(INPUT_POST, 'bundle_price', FILTER_VALIDATE_INT);
            $minimumMemberRank = filter_input(INPUT_POST, 'minimum_member_rank', FILTER_VALIDATE_INT);
            $startsAt = $dateValue($_POST['starts_at'] ?? null);
            $endsAt = $dateValue($_POST['ends_at'] ?? null);
            $itemInputs = $_POST['items'] ?? null;
            $quantityInputs = $_POST['quantities'] ?? null;
            if (mb_strlen($name) < 2 || mb_strlen($name) > 150
                || $bundlePrice === false || $bundlePrice === null || $bundlePrice < 1
                || $minimumMemberRank === false || $minimumMemberRank === null || $minimumMemberRank < 0 || $minimumMemberRank > 3
                || !$startsAt || !$endsAt || $startsAt >= $endsAt
                || !is_array($itemInputs) || !is_array($quantityInputs) || count($itemInputs) < 1
                || count($itemInputs) !== count($quantityInputs)) {
                throw new RuntimeException('Periksa nama, harga, periode, dan rincian item paket.');
            }
            $parsedItems = [];
            $calculatedRegularPrice = 0;
            foreach ($itemInputs as $index => $rawItem) {
                $rawQuantity = $quantityInputs[$index] ?? null;
                if (!is_string($rawItem) || !preg_match('/^(product|service):([1-9][0-9]*)$/', $rawItem, $matches)
                    || (!is_string($rawQuantity) && !is_int($rawQuantity))
                    || !preg_match('/^[1-9][0-9]*$/', (string) $rawQuantity)) {
                    throw new RuntimeException('Pilih produk atau layanan dan masukkan jumlah item yang valid.');
                }
                $type = $matches[1];
                $itemId = (int) $matches[2];
                $quantity = (int) $rawQuantity;
                if ($quantity > 99) {
                    throw new RuntimeException('Jumlah setiap item paket maksimal 99.');
                }
                $table = $type === 'product' ? 'products' : 'services';
                $check = $pdo->prepare("SELECT price FROM {$table} WHERE id = ? AND is_active = 1");
                $check->execute([$itemId]);
                $itemPrice = $check->fetchColumn();
                if ($itemPrice === false) {
                    throw new RuntimeException('Semua item paket harus merujuk produk atau layanan aktif.');
                }
                $calculatedRegularPrice += (int) $itemPrice * $quantity;
                $parsedItems[] = [$type, $itemId, $quantity];
            }
            if ($calculatedRegularPrice < 1 || $bundlePrice > $calculatedRegularPrice) {
                throw new RuntimeException('Harga bundling harus lebih kecil atau sama dengan total harga normal item yang dipilih.');
            }
            $regularPrice = $calculatedRegularPrice;
            $pdo->beginTransaction();
            $image = '';
            $oldBundle = null;
            if ($id) {
                $existing = $pdo->prepare('SELECT image_url FROM bundles WHERE id = ? FOR UPDATE');
                $existing->execute([$id]);
                $oldBundle = $existing->fetch();
                if (!$oldBundle) {
                    throw new RuntimeException('Paket bundling tidak ditemukan.');
                }
                $image = $oldBundle['image_url'];
            }
            $uploaded = save_catalog_image('image');
            if ($uploaded !== null) {
                $image = $uploaded;
            }
            if ($id) {
                $save = $pdo->prepare('UPDATE bundles SET name = ?, description = ?, image_url = ?, regular_price = ?, bundle_price = ?, minimum_member_rank = ?, starts_at = ?, ends_at = ? WHERE id = ?');
                $save->execute([$name, $description, $image, $regularPrice, $bundlePrice, $minimumMemberRank, $startsAt, $endsAt, $id]);
                $pdo->prepare('DELETE FROM bundle_items WHERE bundle_id = ?')->execute([$id]);
            } else {
                $save = $pdo->prepare('INSERT INTO bundles (name, description, image_url, regular_price, bundle_price, minimum_member_rank, starts_at, ends_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $save->execute([$name, $description, $image, $regularPrice, $bundlePrice, $minimumMemberRank, $startsAt, $endsAt]);
                $id = (int) $pdo->lastInsertId();
            }
            $insertItem = $pdo->prepare('INSERT INTO bundle_items (bundle_id, item_type, item_id, quantity) VALUES (?, ?, ?, ?)');
            foreach ($parsedItems as [$type, $itemId, $quantity]) {
                $insertItem->execute([$id, $type, $itemId, $quantity]);
            }
            $pdo->commit();
            if ($uploaded !== null && !empty($oldBundle['image_url'])) {
                delete_catalog_image($oldBundle['image_url']);
            }
            flash('Paket bundling berhasil disimpan.');
            redirect('/admin/promo-member.php#bundles');
        }

        if ($action === 'save_package') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $name = $postText('name');
            $description = $postText('description');
            $benefits = $postText('benefits');
            $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_INT);
            $credits = filter_input(INPUT_POST, 'credits', FILTER_VALIDATE_INT);
            $discount = filter_input(INPUT_POST, 'product_discount', FILTER_VALIDATE_INT);
            $priorityBooking = isset($_POST['priority_booking']) ? 1 : 0;
            $sortOrder = $editPackage ? (int) $editPackage['sort_order'] : (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM membership_packages')->fetchColumn();
            if (mb_strlen($name) < 2 || mb_strlen($name) > 50 || $price === false || $price === null || $price < 1
                || $credits === false || $credits === null || $credits < 1 || $credits > 30 || $discount === false || $discount === null || $discount > 100
                || mb_strlen($description) > 500 || $benefits === '') {
                throw new RuntimeException('Periksa nama, harga, benefit, jumlah kredit, dan diskon membership.');
            }
            if ($id) {
                $exists = $pdo->prepare('SELECT id FROM membership_packages WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    throw new RuntimeException('Paket membership yang akan diedit tidak ditemukan.');
                }
                $save = $pdo->prepare('UPDATE membership_packages SET name = ?, description = ?, price = ?, haircut_credits = ?, product_discount = ?, priority_booking = ?, benefits = ? WHERE id = ?');
                $save->execute([$name, $description, $price, $credits, $discount, $priorityBooking, $benefits, $id]);
            } else {
                $save = $pdo->prepare('INSERT INTO membership_packages (name, description, price, haircut_credits, product_discount, priority_booking, benefits, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $save->execute([$name, $description, $price, $credits, $discount, $priorityBooking, $benefits, $sortOrder]);
            }
            flash('Paket membership berhasil disimpan.');
            redirect('/admin/promo-member.php#membership');
        }

        if ($action === 'save_package_benefits') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $voucherAmount = filter_input(INPUT_POST, 'birthday_voucher_amount', FILTER_VALIDATE_INT);
            $addonRaw = $postText('monthly_addon_service_id');
            $addonServiceId = $addonRaw === '' ? null : filter_var($addonRaw, FILTER_VALIDATE_INT);
            $packageQuery = $pdo->prepare('SELECT sort_order FROM membership_packages WHERE id = ?');
            $packageQuery->execute([$id]);
            $packageRank = $packageQuery->fetchColumn();
            if (!$id || $packageRank === false || $voucherAmount === false || $voucherAmount === null || $voucherAmount < 0
                || ($addonRaw !== '' && ($addonServiceId === false || $addonServiceId === null || $addonServiceId < 1))) {
                throw new RuntimeException('Periksa paket, nilai voucher, dan layanan add-on.');
            }
            if ($addonServiceId !== null) {
                $serviceCheck = $pdo->prepare('SELECT id FROM services WHERE id = ? AND is_active = 1');
                $serviceCheck->execute([$addonServiceId]);
                $regularServiceId = $pdo->query('SELECT eligible_service_id FROM loyalty_programs WHERE id = 1')->fetchColumn();
                if (!$serviceCheck->fetchColumn() || (int) $packageRank !== 3 || (int) $regularServiceId === (int) $addonServiceId) {
                    throw new RuntimeException('Layanan add-on harus aktif, khusus paket Platinum, dan bukan layanan haircut reguler.');
                }
            }
            $update = $pdo->prepare('UPDATE membership_packages SET birthday_voucher_amount = ?, monthly_addon_service_id = ? WHERE id = ?');
            $update->execute([$voucherAmount, $addonServiceId, $id]);
            flash('Benefit voucher ulang tahun dan layanan add-on berhasil diperbarui.');
            redirect('/admin/promo-member.php#membership');
        }

        if ($action === 'delete_package') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $used = $pdo->prepare('SELECT COUNT(*) FROM customer_memberships WHERE package_id = ?');
            $used->execute([$id]);
            if (!$id || (int) $used->fetchColumn() > 0) {
                throw new RuntimeException('Paket yang sudah pernah dibeli tidak dapat dihapus. Nonaktifkan agar riwayat tetap utuh.');
            }
            $pdo->prepare('DELETE FROM membership_packages WHERE id = ?')->execute([$id]);
            flash('Paket membership berhasil dihapus.');
            redirect('/admin/promo-member.php#membership');
        }

        if ($action === 'toggle') {
            $kind = $_POST['kind'] ?? '';
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $tables = ['promo' => 'promotions', 'bundle' => 'bundles', 'package' => 'membership_packages'];
            if (!$id || !is_string($kind) || !isset($tables[$kind])) {
                throw new RuntimeException('Data yang akan diubah tidak valid.');
            }
            $toggleSql = $kind === 'promo'
                ? 'UPDATE promotions SET is_active = 1 - is_active WHERE id = ? AND user_id IS NULL'
                : "UPDATE {$tables[$kind]} SET is_active = 1 - is_active WHERE id = ?";
            $pdo->prepare($toggleSql)->execute([$id]);
            flash('Status berhasil diperbarui.');
            redirect('/admin/promo-member.php#' . ($kind === 'promo' ? 'promos' : ($kind === 'bundle' ? 'bundles' : 'membership')));
        }

        if ($action === 'delete_promo' || $action === 'delete_bundle') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $table = $action === 'delete_promo' ? 'promotions' : 'bundles';
            if (!$id) {
                throw new RuntimeException('Data yang akan dihapus tidak valid.');
            }
            if ($action === 'delete_promo') {
                $used = $pdo->prepare('SELECT COUNT(*) FROM promotion_redemptions WHERE promotion_id = ?');
                $used->execute([$id]);
                if ((int) $used->fetchColumn() > 0) {
                    throw new RuntimeException('Promo memiliki riwayat transaksi; nonaktifkan saja agar riwayat tetap utuh.');
                }
                $exists = $pdo->prepare('SELECT id FROM promotions WHERE id = ? AND user_id IS NULL');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    throw new RuntimeException('Promo tidak ditemukan atau merupakan voucher pelanggan.');
                }
            }
            $deleteSql = $action === 'delete_promo'
                ? 'DELETE FROM promotions WHERE id = ? AND user_id IS NULL'
                : 'DELETE FROM bundles WHERE id = ?';
            $pdo->prepare($deleteSql)->execute([$id]);
            flash('Data berhasil dihapus.');
            redirect('/admin/promo-member.php#' . ($action === 'delete_promo' ? 'promos' : 'bundles'));
        }

        if ($action === 'save_program') {
            $goal = filter_input(INPUT_POST, 'stamp_goal', FILTER_VALIDATE_INT);
            $serviceId = filter_input(INPUT_POST, 'eligible_service_id', FILTER_VALIDATE_INT);
            $check = $pdo->prepare('SELECT id FROM services WHERE id = ? AND is_active = 1');
            $check->execute([$serviceId]);
            if ($goal === false || $goal < 1 || $goal > 20 || !$check->fetchColumn()) {
                throw new RuntimeException('Pilih layanan haircut reguler aktif dan target stamp antara 1–20.');
            }
            $update = $pdo->prepare('UPDATE loyalty_programs SET stamp_goal = ?, eligible_service_id = ?, is_active = ? WHERE id = 1');
            $update->execute([$goal, $serviceId, isset($_POST['program_active']) ? 1 : 0]);
            flash('Program stamp loyalty berhasil diperbarui.');
            redirect('/admin/promo-member.php#loyalty');
        }

        if ($action === 'membership_payment') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $decision = $_POST['decision'] ?? '';
            $pdo->beginTransaction();
            $query = $pdo->prepare("SELECT * FROM customer_memberships WHERE id = ? AND status = 'pending' AND payment_status = 'pending' FOR UPDATE");
            $query->execute([$id]);
            $pending = $query->fetch();
            if (!$pending || !in_array($decision, ['approve', 'reject'], true)) {
                throw new RuntimeException('Permintaan membership sudah berubah atau tidak ditemukan.');
            }
            if ($decision === 'approve') {
                if (!is_string($pending['payment_proof']) || !preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/', $pending['payment_proof'])) {
                    throw new RuntimeException('Bukti transfer belum tersedia. Pembayaran tidak dapat diverifikasi.');
                }
                $active = active_membership($pdo, (int) $pending['user_id'], true);
                if ($active) {
                    throw new RuntimeException('Pelanggan masih memiliki membership aktif.');
                }
                $pdo->prepare("UPDATE customer_memberships SET status = 'active', payment_status = 'paid', starts_at = NOW(), ends_at = DATE_ADD(NOW(), INTERVAL 1 MONTH) WHERE id = ?")->execute([$id]);
            } else {
                $pdo->prepare("UPDATE customer_memberships SET status = 'rejected', payment_status = 'rejected' WHERE id = ?")->execute([$id]);
            }
            $pdo->commit();
            flash($decision === 'approve' ? 'Pembayaran diverifikasi. Membership aktif satu bulan.' : 'Permintaan membership ditolak.');
            redirect('/admin/promo-member.php#membership-payments');
        }
        throw new RuntimeException('Aksi tidak dikenal.');
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = str_contains($exception->getMessage(), 'Duplicate entry')
            ? 'Kode promo atau nama paket sudah digunakan.'
            : 'Data tidak dapat disimpan karena masih terhubung dengan riwayat transaksi.';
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
}

$promos = $pdo->query('SELECT * FROM promotions WHERE user_id IS NULL ORDER BY created_at DESC')->fetchAll();
$bundles = $pdo->query('SELECT * FROM bundles ORDER BY created_at DESC')->fetchAll();
$packages = $pdo->query('SELECT * FROM membership_packages ORDER BY sort_order, id')->fetchAll();
$products = $pdo->query('SELECT id, name, price FROM products WHERE is_active = 1 ORDER BY name')->fetchAll();
$services = $pdo->query('SELECT id, name, price FROM services WHERE is_active = 1 ORDER BY name')->fetchAll();
$program = $pdo->query('SELECT * FROM loyalty_programs WHERE id = 1')->fetch();
$bundleItemQuery = $pdo->prepare('SELECT item_type, item_id, quantity FROM bundle_items WHERE bundle_id = ? ORDER BY id');
$bundleFormItems = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_bundle') {
    $postedItems = $_POST['items'] ?? [];
    $postedQuantities = $_POST['quantities'] ?? [];
    if (is_array($postedItems) && is_array($postedQuantities)) {
        foreach ($postedItems as $index => $item) {
            $bundleFormItems[] = [
                'item' => is_string($item) ? $item : '',
                'quantity' => is_scalar($postedQuantities[$index] ?? null) ? (string) $postedQuantities[$index] : '1',
            ];
        }
    }
} elseif ($editBundle) {
    $bundleItemQuery->execute([$editBundle['id']]);
    foreach ($bundleItemQuery->fetchAll() as $item) {
        $bundleFormItems[] = [
            'item' => $item['item_type'] . ':' . $item['item_id'],
            'quantity' => (string) $item['quantity'],
        ];
    }
}
if (!$bundleFormItems) {
    $bundleFormItems[] = ['item' => '', 'quantity' => '1'];
}
$members = $pdo->query("SELECT cm.*, u.name AS customer_name, u.email, u.phone, u.birth_date FROM customer_memberships cm JOIN users u ON u.id = cm.user_id WHERE cm.status = 'pending' ORDER BY cm.created_at")->fetchAll();
$allMemberships = $pdo->query('SELECT cm.*, u.name AS customer_name, u.email, u.phone, u.birth_date FROM customer_memberships cm JOIN users u ON u.id = cm.user_id ORDER BY cm.created_at DESC LIMIT 100')->fetchAll();
$birthdayVouchers = $pdo->query("SELECT bv.voucher_year, bv.created_at, u.name AS customer_name, p.code, p.discount_value, p.ends_at,
    EXISTS (SELECT 1 FROM promotion_redemptions pr WHERE pr.promotion_id = p.id) AS redeemed
    FROM birthday_vouchers bv JOIN users u ON u.id = bv.user_id JOIN promotions p ON p.id = bv.promotion_id
    ORDER BY bv.created_at DESC LIMIT 50")->fetchAll();
$stampLeaders = $pdo->query("SELECT u.id, u.name, u.email, COALESCE(SUM(ls.amount), 0) AS stamp_balance FROM users u LEFT JOIN loyalty_stamps ls ON ls.user_id = u.id WHERE u.role = 'customer' GROUP BY u.id, u.name, u.email HAVING stamp_balance > 0 ORDER BY stamp_balance DESC LIMIT 30")->fetchAll();
$recentStamps = $pdo->query('SELECT ls.*, u.name AS customer_name FROM loyalty_stamps ls JOIN users u ON u.id = ls.user_id ORDER BY ls.created_at DESC, ls.id DESC LIMIT 30')->fetchAll();
page_header('Kelola Promo & Member');
?>
<section class="container dashboard-wrap promo-admin-page">
    <div class="dashboard-head"><div><span class="eyebrow">Kampanye dan retensi pelanggan</span><h1>Promo &amp; Member.</h1><p class="muted">Kelola diskon, bundling, stamp, membership, serta verifikasi pembayaran member.</p></div></div>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

    <section id="promos" class="admin-promo-section">
        <div class="two-col">
            <div class="panel"><h2><?= $editPromo ? 'Edit promo diskon' : 'Buat promo diskon' ?></h2><form class="form-stack" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save_promo"><input type="hidden" name="id" value="<?= (int) ($editPromo['id'] ?? 0) ?: '' ?>">
                <div class="field"><label>Nama promo</label><input name="name" maxlength="150" required value="<?= e($_POST['name'] ?? $editPromo['name'] ?? '') ?>"></div><div class="field"><label>Deskripsi</label><textarea name="description" maxlength="2000"><?= e($_POST['description'] ?? $editPromo['description'] ?? '') ?></textarea></div>
                <div class="two-col"><div class="field"><label>Jenis diskon</label><select name="discount_type"><option value="percent">Persentase (%)</option><option value="fixed" <?= ($editPromo['discount_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Nominal (Rp)</option></select></div><div class="field"><label>Nilai diskon</label><input name="discount_value" type="number" min="1" max="100000000" required value="<?= e($_POST['discount_value'] ?? $editPromo['discount_value'] ?? '') ?>"></div></div>
                <?php $promoRule = null; if ($editPromo) { $ruleQuery = $pdo->prepare('SELECT item_type, item_id FROM promotion_items WHERE promotion_id = ? LIMIT 1'); $ruleQuery->execute([$editPromo['id']]); $promoRule = $ruleQuery->fetch(); } ?>
                <div class="two-col"><div class="field"><label>Berlaku untuk</label><select name="target_type"><option value="all">Semua item</option><option value="product" <?= ($promoRule['item_type'] ?? '') === 'product' ? 'selected' : '' ?>>Produk</option><option value="service" <?= ($promoRule['item_type'] ?? '') === 'service' ? 'selected' : '' ?>>Layanan</option></select></div><div class="field"><label>ID target (kosong untuk semua)</label><input name="target_id" type="number" min="1" value="<?= e($_POST['target_id'] ?? $promoRule['item_id'] ?? '') ?>"></div></div>
                <div class="two-col"><div class="field"><label>Kode promo (opsional)</label><input name="code" maxlength="50" value="<?= e($_POST['code'] ?? $editPromo['code'] ?? '') ?>"></div><div class="field"><label>Kuota (kosong = tanpa batas)</label><input name="quota" type="number" min="1" value="<?= e($_POST['quota'] ?? $editPromo['quota'] ?? '') ?>"></div></div>
                <div class="field"><label>Minimum transaksi (Rp)</label><input name="min_transaction" type="number" min="0" required value="<?= e($_POST['min_transaction'] ?? $editPromo['min_transaction'] ?? 0) ?>"></div>
                <div class="two-col"><div class="field"><label>Mulai</label><input name="starts_at" type="datetime-local" required value="<?= e($_POST['starts_at'] ?? (isset($editPromo['starts_at']) ? str_replace(' ', 'T', substr($editPromo['starts_at'], 0, 16)) : date('Y-m-d\TH:i'))) ?>"></div><div class="field"><label>Berakhir</label><input name="ends_at" type="datetime-local" required value="<?= e($_POST['ends_at'] ?? (isset($editPromo['ends_at']) ? str_replace(' ', 'T', substr($editPromo['ends_at'], 0, 16)) : date('Y-m-d\TH:i', strtotime('+30 days')))) ?>"></div></div>
                <label class="check-field"><input type="checkbox" name="members_only" value="1" <?= !empty($editPromo['members_only']) ? 'checked' : '' ?>> Khusus member aktif</label><button type="submit">Simpan promo</button><?php if ($editPromo): ?><a class="button button-outline" href="<?= e(app_url('/admin/promo-member.php#promos')) ?>">Batal edit</a><?php endif; ?>
            </form></div>
            <div><h2>Daftar promo</h2><?php foreach ($promos as $promo): ?><article class="panel"><div class="section-heading"><div><h3><?= e($promo['name']) ?></h3><div class="detail"><?= $promo['discount_type'] === 'percent' ? (int) $promo['discount_value'] . '%' : rupiah($promo['discount_value']) ?> · <?= $promo['code'] ? 'Kode ' . e($promo['code']) : 'otomatis' ?> · kuota <?= $promo['quota'] === null ? '∞' : (int) $promo['used_count'] . '/' . (int) $promo['quota'] ?></div></div><span class="<?= (int) $promo['is_active'] ? 'status status-paid' : 'status status-inactive' ?>"><?= (int) $promo['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></div><p class="detail"><?= e($promo['description']) ?><br><?= e(date('d M Y H:i', strtotime($promo['starts_at']))) ?> – <?= e(date('d M Y H:i', strtotime($promo['ends_at']))) ?></p><div class="actions"><a class="button button-small button-dark" href="<?= e(app_url('/admin/promo-member.php?promo=' . (int) $promo['id'] . '#promos')) ?>">Edit</a><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $promo['id'] ?>"><input type="hidden" name="kind" value="promo"><button class="button-small button-outline" name="action" value="toggle" type="submit"><?= (int) $promo['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form><form method="post" onsubmit="return confirm('Hapus promo ini?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $promo['id'] ?>"><button class="button-small button-danger" name="action" value="delete_promo" type="submit">Hapus</button></form></div></article><?php endforeach; ?></div>
        </div>
    </section>

    <section id="bundles" class="admin-promo-section">
        <div class="two-col">
            <div class="panel">
                <h2><?= $editBundle ? 'Edit paket bundling' : 'Buat paket bundling' ?></h2>
                <form class="form-stack" method="post" enctype="multipart/form-data" id="bundle-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_bundle">
                    <input type="hidden" name="id" value="<?= (int) ($editBundle['id'] ?? 0) ?: '' ?>">
                    <div class="field">
                        <label for="bundle-name">Nama paket</label>
                        <input id="bundle-name" name="name" required value="<?= e($_POST['name'] ?? $editBundle['name'] ?? '') ?>">
                    </div>
                    <div class="field">
                        <label for="bundle-description">Deskripsi</label>
                        <textarea id="bundle-description" name="description"><?= e($_POST['description'] ?? $editBundle['description'] ?? '') ?></textarea>
                    </div>
                    <div class="two-col">
                        <div class="field">
                            <label for="bundle-regular-price">Harga normal (otomatis dihitung)</label>
                            <input id="bundle-regular-price" name="regular_price" type="number" min="1" readonly>
                        </div>
                        <div class="field">
                            <label for="bundle-price">Harga bundling (Rp)</label>
                            <input id="bundle-price" name="bundle_price" type="number" min="1" required value="<?= e($_POST['bundle_price'] ?? $editBundle['bundle_price'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="field">
                        <label for="bundle-rank">Akses paket</label>
                        <select id="bundle-rank" name="minimum_member_rank">
                            <option value="0">Untuk semua pelanggan</option>
                            <?php foreach ([1 => 'Silver', 2 => 'Gold', 3 => 'Platinum'] as $rank => $tier): ?>
                                <option value="<?= $rank ?>" <?= (int) ($_POST['minimum_member_rank'] ?? $editBundle['minimum_member_rank'] ?? 0) === $rank ? 'selected' : '' ?>>Member <?= e($tier) ?> ke atas</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <strong>Produk dan layanan</strong>
                        <div id="bundle-item-list" class="form-stack">
                            <?php foreach ($bundleFormItems as $index => $bundleItem): ?>
                                <div class="two-col bundle-item-row">
                                    <div class="field">
                                        <label for="bundle-item-<?= $index ?>">Pilih produk atau layanan</label>
                                        <select id="bundle-item-<?= $index ?>" name="items[]" required>
                                            <option value="">Pilih item katalog</option>
                                            <?php if ($products): ?>
                                                <optgroup label="Produk">
                                                    <?php foreach ($products as $product): ?>
                                                        <?php $optionValue = 'product:' . $product['id']; ?>
                                                        <option value="<?= e($optionValue) ?>" data-price="<?= (int) $product['price'] ?>" <?= $bundleItem['item'] === $optionValue ? 'selected' : '' ?>><?= e($product['name']) ?> — <?= e(rupiah($product['price'])) ?></option>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            <?php endif; ?>
                                            <?php if ($services): ?>
                                                <optgroup label="Layanan">
                                                    <?php foreach ($services as $service): ?>
                                                        <?php $optionValue = 'service:' . $service['id']; ?>
                                                        <option value="<?= e($optionValue) ?>" data-price="<?= (int) $service['price'] ?>" <?= $bundleItem['item'] === $optionValue ? 'selected' : '' ?>><?= e($service['name']) ?> — <?= e(rupiah($service['price'])) ?></option>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            <?php endif; ?>
                                        </select>
                                    </div>
                                    <div class="field">
                                        <label for="bundle-quantity-<?= $index ?>">Jumlah</label>
                                        <div class="actions">
                                            <input id="bundle-quantity-<?= $index ?>" name="quantities[]" type="number" min="1" max="99" required value="<?= e($bundleItem['quantity']) ?>">
                                            <button class="button button-small button-outline bundle-remove-item" type="button" aria-label="Hapus item">Hapus</button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="button button-outline" id="bundle-add-item" type="button">Tambah produk/layanan</button>
                        <small>Daftar pilihan mengikuti produk dan layanan aktif di katalog.</small>
                    </div>
                    <template id="bundle-item-template">
                        <div class="two-col bundle-item-row">
                            <div class="field">
                                <label for="bundle-item-new">Pilih produk atau layanan</label>
                                <select id="bundle-item-new" name="items[]" required>
                                    <option value="">Pilih item katalog</option>
                                    <?php if ($products): ?>
                                        <optgroup label="Produk">
                                            <?php foreach ($products as $product): ?>
                                                <option value="product:<?= (int) $product['id'] ?>" data-price="<?= (int) $product['price'] ?>"><?= e($product['name']) ?> — <?= e(rupiah($product['price'])) ?></option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endif; ?>
                                    <?php if ($services): ?>
                                        <optgroup label="Layanan">
                                            <?php foreach ($services as $service): ?>
                                                <option value="service:<?= (int) $service['id'] ?>" data-price="<?= (int) $service['price'] ?>"><?= e($service['name']) ?> — <?= e(rupiah($service['price'])) ?></option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="bundle-quantity-new">Jumlah</label>
                                <div class="actions">
                                    <input id="bundle-quantity-new" name="quantities[]" type="number" min="1" max="99" required value="1">
                                    <button class="button button-small button-outline bundle-remove-item" type="button" aria-label="Hapus item">Hapus</button>
                                </div>
                            </div>
                        </div>
                    </template>
                    <div class="two-col">
                        <div class="field">
                            <label for="bundle-starts-at">Mulai</label>
                            <input id="bundle-starts-at" name="starts_at" type="datetime-local" required value="<?= e($_POST['starts_at'] ?? (isset($editBundle['starts_at']) ? str_replace(' ', 'T', substr($editBundle['starts_at'], 0, 16)) : date('Y-m-d\TH:i'))) ?>">
                        </div>
                        <div class="field">
                            <label for="bundle-ends-at">Berakhir</label>
                            <input id="bundle-ends-at" name="ends_at" type="datetime-local" required value="<?= e($_POST['ends_at'] ?? (isset($editBundle['ends_at']) ? str_replace(' ', 'T', substr($editBundle['ends_at'], 0, 16)) : date('Y-m-d\TH:i', strtotime('+30 days')))) ?>">
                        </div>
                    </div>
                    <?php if (!empty($editBundle['image_url'])): ?>
                        <img class="bundle-image" src="<?= e(catalog_image_url($editBundle['image_url'])) ?>" alt="<?= e($editBundle['name']) ?>">
                    <?php endif; ?>
                    <div class="field">
                        <label for="bundle-image">Gambar paket</label>
                        <input id="bundle-image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <button type="submit">Simpan paket</button>
                </form>
            </div>
            <div>
                <h2>Daftar paket</h2>
                <?php foreach ($bundles as $bundle): ?>
                    <article class="panel">
                        <div class="section-heading">
                            <div>
                                <h3><?= e($bundle['name']) ?></h3>
                                <div class="detail"><?= rupiah($bundle['bundle_price']) ?> · normal <?= rupiah($bundle['regular_price']) ?> · <?= (int) $bundle['minimum_member_rank'] ? 'Member ' . ['','Silver','Gold','Platinum'][(int) $bundle['minimum_member_rank']] . '+' : 'Publik' ?></div>
                            </div>
                            <span class="<?= (int) $bundle['is_active'] ? 'status status-paid' : 'status status-inactive' ?>"><?= (int) $bundle['is_active'] ? 'Aktif' : 'Nonaktif' ?></span>
                        </div>
                        <div class="actions">
                            <a class="button button-small button-dark" href="<?= e(app_url('/admin/promo-member.php?bundle=' . (int) $bundle['id'] . '#bundles')) ?>">Edit</a>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $bundle['id'] ?>"><input type="hidden" name="kind" value="bundle"><button class="button-small button-outline" name="action" value="toggle" type="submit"><?= (int) $bundle['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
                            <form method="post" onsubmit="return confirm('Hapus paket ini?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $bundle['id'] ?>"><button class="button-small button-danger" name="action" value="delete_bundle" type="submit">Hapus</button></form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <script>
        (() => {
            const form = document.getElementById('bundle-form');
            const itemList = document.getElementById('bundle-item-list');
            const template = document.getElementById('bundle-item-template');
            const regularPrice = document.getElementById('bundle-regular-price');
            if (!form || !itemList || !template || !regularPrice) return;
            let nextItemId = itemList.querySelectorAll('.bundle-item-row').length;

            const updateRegularPrice = () => {
                let total = 0;
                itemList.querySelectorAll('.bundle-item-row').forEach((row) => {
                    const select = row.querySelector('select[name="items[]"]');
                    const quantity = row.querySelector('input[name="quantities[]"]');
                    const price = Number(select.selectedOptions[0]?.dataset.price || 0);
                    total += price * Number(quantity.value || 0);
                });
                regularPrice.value = total > 0 ? String(total) : '';
            };

            document.getElementById('bundle-add-item').addEventListener('click', () => {
                const newRow = template.content.cloneNode(true);
                const select = newRow.querySelector('select[name="items[]"]');
                const quantity = newRow.querySelector('input[name="quantities[]"]');
                select.id = `bundle-item-${nextItemId}`;
                quantity.id = `bundle-quantity-${nextItemId}`;
                newRow.querySelector('label').htmlFor = select.id;
                newRow.querySelectorAll('label')[1].htmlFor = quantity.id;
                nextItemId += 1;
                itemList.append(newRow);
                updateRegularPrice();
            });
            itemList.addEventListener('change', updateRegularPrice);
            itemList.addEventListener('input', updateRegularPrice);
            itemList.addEventListener('click', (event) => {
                const removeButton = event.target.closest('.bundle-remove-item');
                if (!removeButton) return;
                const rows = itemList.querySelectorAll('.bundle-item-row');
                if (rows.length === 1) {
                    rows[0].querySelector('select[name="items[]"]').value = '';
                    rows[0].querySelector('input[name="quantities[]"]').value = '1';
                } else {
                    removeButton.closest('.bundle-item-row').remove();
                }
                updateRegularPrice();
            });
            updateRegularPrice();
        })();
    </script>

    <section id="loyalty" class="admin-promo-section">
        <div class="two-col"><div class="panel"><h2>Program stamp loyalty</h2><form class="form-stack" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save_program"><div class="field"><label>Stamp untuk reward</label><input name="stamp_goal" type="number" min="1" max="20" required value="<?= (int) $program['stamp_goal'] ?>"></div><div class="field"><label>Layanan haircut reguler yang memenuhi syarat</label><select name="eligible_service_id" required><?php foreach ($services as $service): ?><option value="<?= (int) $service['id'] ?>" <?= (int) $program['eligible_service_id'] === (int) $service['id'] ? 'selected' : '' ?>><?= e($service['name']) ?></option><?php endforeach; ?></select></div><label class="check-field"><input type="checkbox" name="program_active" value="1" <?= (int) $program['is_active'] ? 'checked' : '' ?>> Program aktif</label><button type="submit">Simpan program</button></form><p class="detail">Stamp hanya bertambah satu kali saat booking layanan terpilih berstatus selesai dan pembayaran terkonfirmasi. Penukaran dicatat sebagai pengurangan stamp.</p></div><div class="panel"><h2>Progress pelanggan</h2><?php if ($stampLeaders): ?><div class="table-wrap"><table><thead><tr><th>Pelanggan</th><th>Stamp bersih</th><th>Reward tersedia</th></tr></thead><tbody><?php foreach ($stampLeaders as $customer): ?><tr><td><?= e($customer['name']) ?><div class="detail"><?= e($customer['email']) ?></div></td><td><?= (int) $customer['stamp_balance'] ?></td><td><?= intdiv(max(0, (int) $customer['stamp_balance']), max(1, (int) $program['stamp_goal'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="detail">Belum ada stamp pelanggan.</p><?php endif; ?></div></div><div class="panel"><h2>Riwayat stamp &amp; penukaran</h2><?php if ($recentStamps): ?><div class="table-wrap"><table><thead><tr><th>Pelanggan</th><th>Aktivitas</th><th>Perubahan</th><th>Tanggal</th></tr></thead><tbody><?php foreach ($recentStamps as $stamp): ?><tr><td><?= e($stamp['customer_name']) ?></td><td><?= e($stamp['description']) ?></td><td><?= (int) $stamp['amount'] > 0 ? '+' : '' ?><?= (int) $stamp['amount'] ?></td><td><?= e(date('d M Y H:i', strtotime($stamp['created_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="detail">Belum ada aktivitas.</p><?php endif; ?></div>
    </section>

    <section id="membership" class="admin-promo-section">
        <div class="two-col"><div class="panel"><h2><?= $editPackage ? 'Edit paket membership' : 'Tambah paket membership' ?></h2><form class="form-stack" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save_package"><input type="hidden" name="id" value="<?= (int) ($editPackage['id'] ?? 0) ?: '' ?>"><div class="field"><label>Nama</label><input name="name" maxlength="50" required value="<?= e($_POST['name'] ?? $editPackage['name'] ?? '') ?>"></div><div class="field"><label>Deskripsi</label><input name="description" maxlength="500" value="<?= e($_POST['description'] ?? $editPackage['description'] ?? '') ?>"></div><div class="two-col"><div class="field"><label>Harga per bulan (Rp)</label><input name="price" type="number" min="1" required value="<?= e($_POST['price'] ?? $editPackage['price'] ?? '') ?>"></div><div class="field"><label>Kredit haircut reguler</label><input name="credits" type="number" min="1" max="30" required value="<?= e($_POST['credits'] ?? $editPackage['haircut_credits'] ?? '') ?>"></div></div><div class="field"><label>Diskon produk (%)</label><input name="product_discount" type="number" min="0" max="100" required value="<?= e($_POST['product_discount'] ?? $editPackage['product_discount'] ?? '') ?>"></div><label class="check-field"><input type="checkbox" name="priority_booking" value="1" <?= !empty($_POST['priority_booking']) || (!isset($_POST['action']) && !empty($editPackage['priority_booking'])) ? 'checked' : '' ?>> Prioritas booking selama membership aktif</label><div class="field"><label>Benefit (satu benefit per baris)</label><textarea name="benefits" required><?= e($_POST['benefits'] ?? $editPackage['benefits'] ?? '') ?></textarea></div><button type="submit">Simpan paket</button></form></div><div><h2>Paket tersedia</h2><?php foreach ($packages as $package): ?><article class="panel"><div class="section-heading"><div><h3><?= e($package['name']) ?></h3><div class="detail"><?= rupiah($package['price']) ?>/bulan · <?= (int) $package['haircut_credits'] ?> kredit · diskon produk <?= (int) $package['product_discount'] ?>%<?= (int) $package['priority_booking'] ? ' · prioritas booking' : '' ?></div></div><span class="<?= (int) $package['is_active'] ? 'status status-paid' : 'status status-inactive' ?>"><?= (int) $package['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></div><p class="detail"><?= nl2br(e($package['benefits'])) ?></p><div class="actions"><a class="button button-small button-dark" href="<?= e(app_url('/admin/promo-member.php?package=' . (int) $package['id'] . '#membership')) ?>">Edit</a><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $package['id'] ?>"><input type="hidden" name="kind" value="package"><button class="button-small button-outline" name="action" value="toggle" type="submit"><?= (int) $package['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form></div></article><?php endforeach; ?></div></div>
        <div class="panel"><h2>Konfigurasi voucher &amp; layanan add-on</h2><div class="grid promo-member-grid"><?php foreach ($packages as $package): ?><article class="panel"><h3><?= e($package['name']) ?></h3><form class="form-stack" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save_package_benefits"><input type="hidden" name="id" value="<?= (int) $package['id'] ?>"><div class="field"><label>Voucher ulang tahun (Rp; 0 = nonaktif)</label><input name="birthday_voucher_amount" type="number" min="0" required value="<?= (int) $package['birthday_voucher_amount'] ?>"></div><div class="field"><label>Layanan add-on gratis per bulan</label><select name="monthly_addon_service_id" <?= (int) $package['sort_order'] === 3 ? '' : 'disabled' ?>><option value="">Tidak diatur</option><?php foreach ($services as $service): ?><option value="<?= (int) $service['id'] ?>" <?= (int) ($package['monthly_addon_service_id'] ?? 0) === (int) $service['id'] ? 'selected' : '' ?>><?= e($service['name']) ?></option><?php endforeach; ?></select><?php if ((int) $package['sort_order'] !== 3): ?><small>Hanya tersedia untuk paket Platinum.</small><?php endif; ?></div><button type="submit">Simpan benefit</button></form></article><?php endforeach; ?></div></div>
        <div class="panel" id="membership-payments"><h2>Verifikasi pembayaran membership</h2><?php if ($members): ?><div class="table-wrap"><table><thead><tr><th>Pelanggan</th><th>Paket</th><th>Jumlah</th><th>Diajukan</th><th>Aksi</th></tr></thead><tbody><?php foreach ($members as $member): ?><tr><td><?= e($member['customer_name']) ?><div class="detail"><?= e($member['email']) ?><br><?= e($member['phone']) ?><br>Tanggal lahir: <?= $member['birth_date'] ? e(date('d M Y', strtotime($member['birth_date']))) : '—' ?></div></td><td><?= e($member['package_name']) ?></td><td><?= rupiah($member['base_price'] ?: $member['price_paid']) ?> + PPN <?= rupiah($member['tax_amount']) ?><br><strong>Total <?= rupiah($member['price_paid']) ?></strong><div><a href="<?= e(app_url('/customer/membership-payment-proof.php?membership_id=' . (int) $member['id'])) ?>" target="_blank" rel="noopener noreferrer">Lihat bukti transfer</a></div></td><td><?= e(date('d M Y H:i', strtotime($member['created_at']))) ?></td><td><div class="actions"><?php foreach (['approve' => 'Verifikasi & aktifkan', 'reject' => 'Tolak'] as $decision => $label): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="membership_payment"><input type="hidden" name="id" value="<?= (int) $member['id'] ?>"><input type="hidden" name="decision" value="<?= e($decision) ?>"><button class="button-small <?= $decision === 'reject' ? 'button-outline' : '' ?>" type="submit"><?= e($label) ?></button></form><?php endforeach; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">Tidak ada pembayaran membership yang menunggu verifikasi.</div><?php endif; ?></div>
        <div class="panel"><h2>Riwayat transaksi membership</h2><?php if ($allMemberships): ?><div class="table-wrap"><table><thead><tr><th>Pelanggan</th><th>Paket</th><th>Pembayaran</th><th>Status &amp; periode</th><th>Kredit</th></tr></thead><tbody><?php foreach ($allMemberships as $member): $displayStatus = $member['status'] === 'active' && $member['ends_at'] <= date('Y-m-d H:i:s') ? 'expired' : $member['status']; ?><tr><td><?= e($member['customer_name']) ?><div class="detail"><?= e($member['email']) ?></div></td><td><?= e($member['package_name']) ?></td><td><?= e(payment_status_label($member['payment_status'])) ?> · <?= rupiah($member['price_paid']) ?><?php if ($member['payment_proof']): ?><div><a href="<?= e(app_url('/customer/membership-payment-proof.php?membership_id=' . (int) $member['id'])) ?>" target="_blank" rel="noopener noreferrer">Bukti transfer</a></div><?php endif; ?></td><td><?= e(status_label($displayStatus)) ?><?php if ($member['starts_at']): ?><div class="detail"><?= e(date('d M Y', strtotime($member['starts_at'])) . ' – ' . date('d M Y', strtotime($member['ends_at']))) ?></div><?php endif; ?></td><td><?= (int) $member['credits_remaining'] ?>/<?= (int) $member['credits_total'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">Belum ada transaksi membership.</div><?php endif; ?></div>
        <div class="panel"><h2>Voucher ulang tahun pelanggan</h2><?php if ($birthdayVouchers): ?><div class="table-wrap"><table><thead><tr><th>Pelanggan</th><th>Kode</th><th>Nominal</th><th>Status</th><th>Berlaku sampai</th></tr></thead><tbody><?php foreach ($birthdayVouchers as $voucher): ?><tr><td><?= e($voucher['customer_name']) ?></td><td><?= e($voucher['code']) ?></td><td><?= rupiah($voucher['discount_value']) ?></td><td><?= (int) $voucher['redeemed'] ? 'Ditukarkan' : ($voucher['ends_at'] < date('Y-m-d H:i:s') ? 'Kedaluwarsa' : 'Tersedia') ?></td><td><?= e(date('d M Y', strtotime($voucher['ends_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty">Belum ada voucher ulang tahun yang diklaim.</div><?php endif; ?></div>
    </section>
</section>
<?php page_footer(); ?>
