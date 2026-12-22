<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') {
    redirect('/admin/dashboard.php');
}
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}
$activeMembership = active_membership($pdo, (int) $user['id']);
$memberRank = (int) ($activeMembership['package_sort_order'] ?? 0);
$cart = $_SESSION['cart'] ?? [];
$bundleCart = $_SESSION['bundle_cart'] ?? [];
$cart = array_filter($cart, static fn($quantity): bool => is_numeric($quantity) && (int) $quantity > 0);
$bundleCart = array_filter($bundleCart, static fn($quantity): bool => is_numeric($quantity) && (int) $quantity > 0);
if (!$cart && !$bundleCart) {
    flash('Keranjangmu masih kosong.', 'error');
    redirect('/customer/cart.php');
}
$productIds = array_map('intval', array_keys($cart));
$bundleIds = array_map('intval', array_keys($bundleCart));
$placeholders = static fn(array $ids): string => implode(',', array_fill(0, count($ids), '?'));

$loadProducts = static function (PDO $pdo, array $ids, bool $lock = false) use ($placeholders): array {
    if (!$ids) {
        return [];
    }
    $query = $pdo->prepare('SELECT * FROM products WHERE is_active = 1 AND id IN (' . $placeholders($ids) . ')' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute($ids);
    return $query->fetchAll();
};
$loadBundles = static function (PDO $pdo, array $ids, bool $lock = false) use ($placeholders, &$memberRank): array {
    if (!$ids) {
        return [];
    }
    $query = $pdo->prepare('SELECT * FROM bundles WHERE is_active = 1 AND starts_at <= NOW() AND ends_at >= NOW() AND (minimum_member_rank = 0 OR minimum_member_rank <= ?) AND id IN (' . $placeholders($ids) . ')' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute(array_merge([$memberRank], $ids));
    $bundles = [];
    $itemsQuery = $pdo->prepare("SELECT bi.item_type, bi.item_id, bi.quantity,
            COALESCE(p.name, s.name) AS item_name,
            COALESCE(p.price, s.price) AS item_price,
            COALESCE(p.stock, 0) AS item_stock,
            COALESCE(p.is_active, s.is_active, 0) AS item_active
        FROM bundle_items bi
        LEFT JOIN products p ON bi.item_type = 'product' AND p.id = bi.item_id
        LEFT JOIN services s ON bi.item_type = 'service' AND s.id = bi.item_id
        WHERE bi.bundle_id = ? ORDER BY bi.id" . ($lock ? ' FOR UPDATE' : ''));
    foreach ($query->fetchAll() as $bundle) {
        $itemsQuery->execute([$bundle['id']]);
        $bundle['items'] = $itemsQuery->fetchAll();
        $bundles[(int) $bundle['id']] = $bundle;
    }
    return $bundles;
};

$items = $loadProducts($pdo, $productIds);
$productMap = array_column($items, null, 'id');
$bundleMap = $loadBundles($pdo, $bundleIds);
$error = '';
if (count($productMap) !== count($productIds) || count($bundleMap) !== count($bundleIds)) {
    $error = 'Ada produk atau paket yang sudah tidak tersedia. Periksa kembali keranjang.';
}
foreach ($bundleMap as $bundle) {
    if (!$bundle['items']) {
        $error = 'Salah satu paket tidak memiliki rincian item. Hubungi admin.';
    }
    foreach ($bundle['items'] as $bundleItem) {
        if (!$bundleItem['item_name'] || !(int) $bundleItem['item_active']) {
            $error = 'Ada item di dalam paket yang sudah tidak tersedia.';
        }
    }
}

$shippingOptions = ['regular' => 7500, 'express' => 15000, 'sameday' => 30000];
$locationOptions = [
    'Jakarta Pusat' => ['Cempaka Putih', 'Gambir', 'Johar Baru', 'Kemayoran', 'Menteng', 'Sawah Besar', 'Senen', 'Tanah Abang'],
    'Jakarta Utara' => ['Cilincing', 'Kelapa Gading', 'Koja', 'Pademangan', 'Penjaringan', 'Tanjung Priok'],
    'Jakarta Barat' => ['Cengkareng', 'Grogol Petamburan', 'Kalideres', 'Kebon Jeruk', 'Kembangan', 'Palmerah', 'Taman Sari', 'Tambora'],
    'Jakarta Selatan' => ['Cilandak', 'Jagakarsa', 'Kebayoran Baru', 'Kebayoran Lama', 'Mampang Prapatan', 'Pancoran', 'Pasar Minggu', 'Pesanggrahan', 'Setiabudi', 'Tebet'],
    'Jakarta Timur' => ['Cakung', 'Cipayung', 'Ciracas', 'Duren Sawit', 'Jatinegara', 'Kramat Jati', 'Makasar', 'Matraman', 'Pasar Rebo', 'Pulo Gadung'],
    'Kepulauan Seribu' => ['Kepulauan Seribu Selatan', 'Kepulauan Seribu Utara'],
    'Kota Bogor' => ['Bogor Barat', 'Bogor Selatan', 'Bogor Tengah', 'Bogor Timur', 'Bogor Utara', 'Tanah Sareal'],
    'Kabupaten Bogor' => ['Babakan Madang', 'Bojonggede', 'Caringin', 'Cariu', 'Ciampea', 'Ciawi', 'Cibinong', 'Cibungbulang', 'Cigombong', 'Cigudeg', 'Cijeruk', 'Cileungsi', 'Ciomas', 'Cisarua', 'Ciseeng', 'Citeureup', 'Dramaga', 'Gunung Putri', 'Gunung Sindur', 'Jasinga', 'Jonggol', 'Kemang', 'Klapanunggal', 'Leuwiliang', 'Leuwisadeng', 'Megamendung', 'Nanggung', 'Pamijahan', 'Parung', 'Parung Panjang', 'Ranca Bungur', 'Rumpin', 'Sukajaya', 'Sukamakmur', 'Sukaraja', 'Tajurhalang', 'Tamansari', 'Tanjungsari', 'Tenjo', 'Tenjolaya'],
    'Kota Depok' => ['Beji', 'Bojongsari', 'Cilodong', 'Cimanggis', 'Cinere', 'Cipayung', 'Limo', 'Pancoran Mas', 'Sawangan', 'Sukmajaya', 'Tapos'],
    'Kota Tangerang' => ['Batuceper', 'Benda', 'Cibodas', 'Ciledug', 'Cipondoh', 'Jatiuwung', 'Karang Tengah', 'Karawaci', 'Larangan', 'Neglasari', 'Periuk', 'Pinang', 'Tangerang'],
    'Kabupaten Tangerang' => ['Balaraja', 'Cikupa', 'Cisauk', 'Cisoka', 'Curug', 'Gunung Kaler', 'Jambe', 'Jayanti', 'Kelapa Dua', 'Kemiri', 'Kosambi', 'Kresek', 'Kronjo', 'Legok', 'Mauk', 'Mekar Baru', 'Pagedangan', 'Pakuhaji', 'Panongan', 'Pasar Kemis', 'Rajeg', 'Sepatan', 'Sepatan Timur', 'Sindang Jaya', 'Solear', 'Sukadiri', 'Sukamulya', 'Teluknaga', 'Tigaraksa'],
    'Kota Tangerang Selatan' => ['Ciputat', 'Ciputat Timur', 'Pamulang', 'Pondok Aren', 'Serpong', 'Serpong Utara', 'Setu'],
    'Kota Bekasi' => ['Bantargebang', 'Bekasi Barat', 'Bekasi Selatan', 'Bekasi Timur', 'Bekasi Utara', 'Jatiasih', 'Jatisampurna', 'Medan Satria', 'Mustika Jaya', 'Pondok Gede', 'Pondok Melati', 'Rawalumbu'],
    'Kabupaten Bekasi' => ['Babelan', 'Bojongmangu', 'Cabangbungin', 'Cibarusah', 'Cibitung', 'Cikarang Barat', 'Cikarang Pusat', 'Cikarang Selatan', 'Cikarang Timur', 'Cikarang Utara', 'Karangbahagia', 'Kedungwaringin', 'Muara Gembong', 'Pebayuran', 'Serang Baru', 'Setu', 'Sukakarya', 'Sukatani', 'Sukawangi', 'Tambelang', 'Tambun Selatan', 'Tambun Utara', 'Tarumajaya'],
];
$savePaymentProof = static function (): string {
    $file = $_FILES['payment_proof'] ?? null;
    if (!is_array($file) || !is_int($file['error'] ?? null)) {
        throw new RuntimeException('Unggahan bukti transfer tidak valid. Coba pilih file kembali.');
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Unggah bukti transfer terlebih dahulu sebelum membuat pesanan.');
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
$hasShippableItems = (bool) $items;
foreach ($bundleMap as $bundle) {
    foreach ($bundle['items'] as $bundleItem) {
        if ($bundleItem['item_type'] === 'product') {
            $hasShippableItems = true;
        }
    }
}
$paymentMethods = ['bank_transfer', 'cod'];
$postedShipping = $_POST['shipping_method'] ?? 'regular';
$shippingSelectionValid = is_string($postedShipping) && isset($shippingOptions[$postedShipping]);
$selectedShipping = $shippingSelectionValid ? $postedShipping : 'regular';
$postedPayment = $_POST['payment_method'] ?? 'bank_transfer';
$selectedPayment = is_string($postedPayment) ? $postedPayment : '';
$promoCode = $_POST['promo_code'] ?? '';
$promoCode = is_string($promoCode) ? trim($promoCode) : '';
$noteInput = $_POST['notes'] ?? '';
$notes = is_string($noteInput) ? trim($noteInput) : '';
$subtotal = 0;
$promoItems = [];
$stockDemand = [];
foreach ($items as $item) {
    $quantity = (int) $cart[$item['id']];
    $subtotal += (int) $item['price'] * $quantity;
    $promoItems[] = ['type' => 'product', 'id' => (int) $item['id'], 'amount' => (int) $item['price'] * $quantity];
    $stockDemand[(int) $item['id']] = ($stockDemand[(int) $item['id']] ?? 0) + $quantity;
}
foreach ($bundleMap as $bundleId => $bundle) {
    $bundleQuantity = (int) $bundleCart[$bundleId];
    $bundleTotal = (int) $bundle['bundle_price'] * $bundleQuantity;
    $subtotal += $bundleTotal;
    $regularTotal = 0;
    foreach ($bundle['items'] as $item) {
        $regularTotal += (int) $item['item_price'] * (int) $item['quantity'];
    }
    $allocated = 0;
    $lastItem = count($bundle['items']) - 1;
    foreach ($bundle['items'] as $index => $item) {
        $portion = $index === $lastItem || $regularTotal < 1
            ? $bundleTotal - $allocated
            : (int) floor($bundleTotal * ((int) $item['item_price'] * (int) $item['quantity']) / $regularTotal);
        $allocated += $portion;
        $promoItems[] = ['type' => $item['item_type'], 'id' => (int) $item['item_id'], 'amount' => $portion];
        if ($item['item_type'] === 'product') {
            $stockDemand[(int) $item['item_id']] = ($stockDemand[(int) $item['item_id']] ?? 0) + (int) $item['quantity'] * $bundleQuantity;
        }
    }
}
$shippingCost = $hasShippableItems ? $shippingOptions[$selectedShipping] : 0;
$promoResult = ['promotion' => null, 'discount' => 0, 'error' => ''];
if ($promoCode !== '') {
    $promoResult = promotion_for_checkout($pdo, $promoCode, (int) $user['id'], $promoItems, $subtotal);
}
$member = active_membership($pdo, (int) $user['id']);
$memberDiscount = $member && $items
    ? (int) floor(array_sum(array_map(static fn(array $item): int => (int) $item['price'] * (int) $cart[$item['id']], $items)) * (int) $member['product_discount'] / 100)
    : 0;
$discount = max($memberDiscount, (int) $promoResult['discount']);
$appliedPromo = $discount > 0 && $promoResult['promotion'] && (int) $promoResult['discount'] >= $memberDiscount
    ? $promoResult['promotion']
    : null;
if ($promoCode !== '' && $promoResult['error'] !== '') {
    $error = $promoResult['error'];
}
$grandTotal = max(0, $subtotal - $discount) + $shippingCost;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $postedName = $_POST['recipient_name'] ?? '';
    $postedPhone = $_POST['phone'] ?? '';
    $postedAddress = $_POST['address'] ?? '';
    $postedCity = $_POST['city'] ?? '';
    $postedDistrict = $_POST['district'] ?? '';
    if (!is_string($postedName) || !is_string($postedPhone) || !is_string($postedAddress)
        || !is_string($postedCity) || !is_string($postedDistrict) || !is_string($noteInput)) {
        $error = 'Data checkout tidak valid. Periksa kembali formulir.';
    } elseif (!in_array($selectedPayment, $paymentMethods, true) || !$shippingSelectionValid) {
        $error = 'Pilih metode pembayaran dan pengiriman yang tersedia.';
    } else {
        $name = trim($postedName);
        $phone = trim($postedPhone);
        $address = trim($postedAddress);
        $city = trim($postedCity);
        $district = trim($postedDistrict);
        if (mb_strlen($name) < 2 || mb_strlen($phone) < 8 || mb_strlen($address) < 8
            || mb_strlen($address) > 1000 || mb_strlen($notes) > 500
            || !isset($locationOptions[$city]) || !in_array($district, $locationOptions[$city] ?? [], true)) {
            $error = 'Isi nama, nomor telepon, alamat, kota, dan kecamatan yang valid. Catatan maksimal 500 karakter.';
        } else {
            $address .= ', Kecamatan ' . $district . ', ' . $city;
            $savedPaymentProof = null;
            try {
                if ($selectedPayment === 'bank_transfer') {
                    $savedPaymentProof = $savePaymentProof();
                }
                $pdo->beginTransaction();
                $currentMember = active_membership($pdo, (int) $user['id'], true);
                $memberRank = (int) ($currentMember['package_sort_order'] ?? 0);
                $lockedBundles = $loadBundles($pdo, $bundleIds, true);
                $lockedProducts = $loadProducts($pdo, array_map('intval', array_keys($stockDemand)), true);
                $lockedProductMap = array_column($lockedProducts, null, 'id');
                if (count($lockedBundles) !== count($bundleIds) || count($lockedProducts) !== count($stockDemand)) {
                    throw new RuntimeException('Paket atau produk berubah. Muat ulang checkout lalu coba lagi.');
                }
                $lockedSubtotal = 0;
                $lockedPromoItems = [];
                $lockedStockDemand = [];
                foreach ($lockedProducts as $item) {
                    $quantity = (int) ($cart[$item['id']] ?? 0);
                    if ($quantity > 0) {
                        if ((int) $productMap[$item['id']]['price'] !== (int) $item['price']) {
                            throw new RuntimeException('Harga produk berubah. Muat ulang checkout sebelum membuat pesanan.');
                        }
                        $lockedSubtotal += (int) $item['price'] * $quantity;
                        $lockedPromoItems[] = ['type' => 'product', 'id' => (int) $item['id'], 'amount' => (int) $item['price'] * $quantity];
                        $lockedStockDemand[(int) $item['id']] = $quantity;
                    }
                }
                foreach ($lockedBundles as $bundleId => $bundle) {
                    $previousItems = $bundleMap[$bundleId]['items'];
                    $bundleChanged = (int) $bundleMap[$bundleId]['bundle_price'] !== (int) $bundle['bundle_price']
                        || count($previousItems) !== count($bundle['items']);
                    foreach ($bundle['items'] as $index => $bundleItem) {
                        $previous = $previousItems[$index] ?? null;
                        if (!$previous || $previous['item_type'] !== $bundleItem['item_type']
                            || (int) $previous['item_id'] !== (int) $bundleItem['item_id']
                            || (int) $previous['quantity'] !== (int) $bundleItem['quantity']
                            || (int) $previous['item_price'] !== (int) $bundleItem['item_price']) {
                            $bundleChanged = true;
                            break;
                        }
                    }
                    if ($bundleChanged) {
                        throw new RuntimeException('Isi atau harga paket bundling berubah. Muat ulang checkout.');
                    }
                    $bundleQuantity = (int) $bundleCart[$bundleId];
                    $bundleAmount = (int) $bundle['bundle_price'] * $bundleQuantity;
                    $lockedSubtotal += $bundleAmount;
                    $regularTotal = 0;
                    foreach ($bundle['items'] as $bundleItem) {
                        if (!$bundleItem['item_name'] || !(int) $bundleItem['item_active']) {
                            throw new RuntimeException('Item dalam paket bundling sudah tidak tersedia.');
                        }
                        $regularTotal += (int) $bundleItem['item_price'] * (int) $bundleItem['quantity'];
                    }
                    $allocated = 0;
                    $lastItem = count($bundle['items']) - 1;
                    foreach ($bundle['items'] as $index => $bundleItem) {
                        $portion = $index === $lastItem || $regularTotal < 1
                            ? $bundleAmount - $allocated
                            : (int) floor($bundleAmount * ((int) $bundleItem['item_price'] * (int) $bundleItem['quantity']) / $regularTotal);
                        $allocated += $portion;
                        $lockedPromoItems[] = ['type' => $bundleItem['item_type'], 'id' => (int) $bundleItem['item_id'], 'amount' => $portion];
                        if ($bundleItem['item_type'] === 'product') {
                            $lockedStockDemand[(int) $bundleItem['item_id']] = ($lockedStockDemand[(int) $bundleItem['item_id']] ?? 0) + (int) $bundleItem['quantity'] * $bundleQuantity;
                        }
                    }
                }
                foreach ($lockedStockDemand as $productId => $quantity) {
                    if ((int) $lockedProductMap[$productId]['stock'] < $quantity) {
                        throw new RuntimeException('Stok ' . $lockedProductMap[$productId]['name'] . ' tidak mencukupi.');
                    }
                }
                $currentMemberDiscount = $currentMember && $items
                    ? (int) floor(array_sum(array_map(static fn(array $item): int => (int) $lockedProductMap[$item['id']]['price'] * (int) $cart[$item['id']], $items)) * (int) $currentMember['product_discount'] / 100)
                    : 0;
                $currentPromo = $promoCode !== ''
                    ? promotion_for_checkout($pdo, $promoCode, (int) $user['id'], $lockedPromoItems, $lockedSubtotal, true)
                    : ['promotion' => null, 'discount' => 0, 'error' => ''];
                if ($currentPromo['error'] !== '') {
                    throw new RuntimeException($currentPromo['error']);
                }
                $currentDiscount = max($currentMemberDiscount, (int) $currentPromo['discount']);
                $currentPromotion = $currentPromo['promotion'] && (int) $currentPromo['discount'] >= $currentMemberDiscount
                    ? $currentPromo['promotion']
                    : null;
                $currentShipping = $hasShippableItems ? $shippingOptions[$selectedShipping] : 0;
                $discountSource = $currentPromotion ? 'promotion' : ($currentMemberDiscount > 0 ? 'membership' : 'none');
                $order = $pdo->prepare("INSERT INTO orders (user_id, recipient_name, phone, address, notes, subtotal, shipping_cost, total, payment_method, shipping_method, payment_status, status, payment_proof, discount_amount, promotion_code, promotion_id, discount_source, membership_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', ?, ?, ?, ?, ?, ?)");
                $order->execute([
                    $user['id'], $name, $phone, $address, mb_substr($notes, 0, 500),
                    $lockedSubtotal, $currentShipping, max(0, $lockedSubtotal - $currentDiscount) + $currentShipping,
                    $selectedPayment, $hasShippableItems ? $selectedShipping : 'none', $savedPaymentProof, $currentDiscount,
                    $currentPromotion ? $promoCode : null, $currentPromotion['id'] ?? null,
                    $discountSource, $discountSource === 'membership' ? $currentMember['id'] : null,
                ]);
                $orderId = (int) $pdo->lastInsertId();
                $decrement = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?');
                foreach ($lockedStockDemand as $productId => $quantity) {
                    $decrement->execute([$quantity, $productId, $quantity]);
                    if ($decrement->rowCount() !== 1) {
                        throw new RuntimeException('Stok ' . $lockedProductMap[$productId]['name'] . ' baru saja berubah. Coba lagi.');
                    }
                }
                $orderItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, price, quantity) VALUES (?, ?, ?, ?, ?)');
                $orderLine = $pdo->prepare('INSERT INTO order_lines (order_id, item_type, item_id, item_name, unit_price, quantity) VALUES (?, ?, ?, ?, ?, ?)');
                foreach ($lockedProducts as $item) {
                    $quantity = (int) ($cart[$item['id']] ?? 0);
                    if ($quantity > 0) {
                        $orderItem->execute([$orderId, $item['id'], $item['name'], $item['price'], $quantity]);
                        $orderLine->execute([$orderId, 'product', $item['id'], $item['name'], $item['price'], $quantity]);
                    }
                }
                foreach ($lockedBundles as $bundleId => $bundle) {
                    $bundleQuantity = (int) $bundleCart[$bundleId];
                    $orderLine->execute([$orderId, 'bundle', $bundleId, $bundle['name'], $bundle['bundle_price'], $bundleQuantity]);
                    foreach ($bundle['items'] as $bundleItem) {
                        $quantity = (int) $bundleItem['quantity'] * $bundleQuantity;
                        $orderLine->execute([$orderId, $bundleItem['item_type'] === 'product' ? 'bundle_product' : 'bundle_service', $bundleItem['item_id'], $bundleItem['item_name'], 0, $quantity]);
                        if ($bundleItem['item_type'] === 'product') {
                            $orderItem->execute([$orderId, $bundleItem['item_id'], $bundle['name'] . ' · ' . $bundleItem['item_name'], 0, $quantity]);
                        }
                    }
                }
                if ($currentPromotion) {
                    reserve_promotion($pdo, $currentPromotion, (int) $user['id'], (int) $currentPromo['discount'], 'order_id', $orderId);
                }
                $pdo->commit();
                $_SESSION['cart'] = [];
                $_SESSION['bundle_cart'] = [];
                flash($selectedPayment === 'cod'
                    ? 'Pesanan COD dibuat. Admin akan menyiapkan pengiriman dan pembayaran dilakukan saat pesanan diterima.'
                    : 'Pesanan dan bukti transfer berhasil dikirim. Admin akan mengonfirmasi pembayaran sebelum pesanan diproses.');
                redirect('/customer/orders.php');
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
}
$formCity = is_string($_POST['city'] ?? null) ? $_POST['city'] : '';
$formDistrict = is_string($_POST['district'] ?? null) ? $_POST['district'] : '';
$formName = is_string($_POST['recipient_name'] ?? null) ? $_POST['recipient_name'] : $user['name'];
$formPhone = is_string($_POST['phone'] ?? null) ? $_POST['phone'] : $user['phone'];
$formAddress = is_string($_POST['address'] ?? null) ? $_POST['address'] : '';
page_header('Checkout');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head"><div><span class="eyebrow">Satu langkah lagi</span><h1>Konfirmasi pesanan.</h1></div></div>
    <?php customer_nav('cart'); ?>
    <div class="cart-layout">
        <section class="panel">
            <h2>Informasi penerima</h2>
            <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
            <form class="form-stack" method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <div class="field"><label for="recipient_name">Nama penerima</label><input id="recipient_name" name="recipient_name" required value="<?= e($formName) ?>"></div>
                <div class="field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" type="tel" required value="<?= e($formPhone) ?>"></div>
                <div class="field"><label for="address">Alamat</label><textarea id="address" name="address" maxlength="1000" required><?= e($formAddress) ?></textarea></div>
                <div class="field"><label for="city">Kota / Kabupaten</label><select id="city" name="city" required><option value="">Pilih kota / kabupaten</option><?php foreach ($locationOptions as $cityName => $districts): ?><option value="<?= e($cityName) ?>" <?= $formCity === $cityName ? 'selected' : '' ?>><?= e($cityName) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="district">Kecamatan</label><select id="district" name="district" required data-selected="<?= e($formDistrict) ?>"><option value="">Pilih kecamatan</option></select></div>
                <div class="field"><label for="promo_code">Kode promo (opsional)</label><input id="promo_code" name="promo_code" maxlength="50" value="<?= e($promoCode) ?>" placeholder="Masukkan kode promo"><small>Promo divalidasi ulang saat pesanan dibuat. Diskon member dan promo tidak ditumpuk; potongan terbesar yang digunakan.</small></div>
                <div class="field"><label for="payment_method">Metode pembayaran</label><select id="payment_method" name="payment_method" required><option value="bank_transfer" <?= $selectedPayment === 'bank_transfer' ? 'selected' : '' ?>>Transfer bank</option><option value="cod" <?= $selectedPayment === 'cod' ? 'selected' : '' ?>>Bayar di tempat (COD)</option></select></div>
                <div class="field" id="payment-proof-field"><label for="payment_proof">Bukti transfer <span aria-hidden="true">*</span></label><input id="payment_proof" name="payment_proof" type="file" accept="image/jpeg,image/png,image/webp"><small>Wajib diunggah sebelum membuat pesanan transfer. Format JPEG, PNG, atau WebP, maksimal 5 MB.</small></div>
                <?php if ($hasShippableItems): ?>
                    <div class="field"><label for="shipping_method">Metode pengiriman</label><select id="shipping_method" name="shipping_method" required>
                        <option value="regular" data-cost="<?= $shippingOptions['regular'] ?>" <?= $selectedShipping === 'regular' ? 'selected' : '' ?>>Reguler · 2–3 hari · <?= rupiah($shippingOptions['regular']) ?></option>
                        <option value="express" data-cost="<?= $shippingOptions['express'] ?>" <?= $selectedShipping === 'express' ? 'selected' : '' ?>>Ekspres · 1–2 hari · <?= rupiah($shippingOptions['express']) ?></option>
                        <option value="sameday" data-cost="<?= $shippingOptions['sameday'] ?>" <?= $selectedShipping === 'sameday' ? 'selected' : '' ?>>Sameday · 5–8 jam · <?= rupiah($shippingOptions['sameday']) ?></option>
                    </select></div>
                <?php endif; ?>
                <div class="field"><label for="notes">Catatan (opsional)</label><textarea id="notes" name="notes" maxlength="500"><?= e($notes) ?></textarea></div>
                <button id="checkout-submit" type="submit">Buat pesanan · <?= rupiah($grandTotal) ?></button>
            </form>
        </section>
        <aside class="panel">
            <h2>Pesananmu</h2>
            <?php foreach ($items as $item): $quantity = (int) $cart[$item['id']]; ?><div class="summary-line"><span><?= e($item['name']) ?> × <?= $quantity ?></span><strong><?= rupiah((int) $item['price'] * $quantity) ?></strong></div><?php endforeach; ?>
            <?php foreach ($bundleMap as $bundleId => $bundle): ?><div class="summary-line"><span><?= e($bundle['name']) ?> × <?= (int) $bundleCart[$bundleId] ?></span><strong><?= rupiah((int) $bundle['bundle_price'] * (int) $bundleCart[$bundleId]) ?></strong></div><?php foreach ($bundle['items'] as $bundleItem): ?><div class="summary-line detail"><span>↳ <?= e($bundleItem['item_name']) ?> × <?= (int) $bundleItem['quantity'] * (int) $bundleCart[$bundleId] ?></span><span>Termasuk paket</span></div><?php endforeach; ?><?php endforeach; ?>
            <div class="summary-line"><span>Subtotal</span><strong><?= rupiah($subtotal) ?></strong></div>
            <?php if ($memberDiscount > 0): ?><div class="summary-line"><span>Diskon member<?= $discount === $memberDiscount ? ' · diterapkan' : ' · tidak ditumpuk' ?></span><strong>−<?= rupiah($memberDiscount) ?></strong></div><?php endif; ?>
            <?php if ((int) $promoResult['discount'] > 0): ?><div class="summary-line"><span>Promo <?= e($promoCode) ?><?= $discount === (int) $promoResult['discount'] ? '' : ' · tidak ditumpuk' ?></span><strong>−<?= rupiah($promoResult['discount']) ?></strong></div><?php endif; ?>
            <div class="summary-line"><span>Ongkir</span><strong id="shipping-cost"><?= rupiah($shippingCost) ?></strong></div>
            <div class="summary-line summary-total"><span>Total</span><strong id="order-total"><?= rupiah($grandTotal) ?></strong></div>
            <p class="detail">Untuk transfer bank, bukti transfer wajib diunggah dan pembayaran menunggu konfirmasi admin. Untuk COD, pembayaran dilakukan saat pesanan diterima.</p>
        </aside>
    </div>
</section>
<script>
const locationOptions = <?= json_encode($locationOptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const citySelect = document.getElementById('city');
const districtSelect = document.getElementById('district');
const updateDistricts = () => {
    const districts = locationOptions[citySelect.value] || [];
    districtSelect.replaceChildren(new Option('Pilih kecamatan', ''));
    districts.forEach(district => {
        const option = new Option(district, district);
        option.selected = district === districtSelect.dataset.selected;
        districtSelect.add(option);
    });
};
citySelect.addEventListener('change', () => {
    districtSelect.dataset.selected = '';
    updateDistricts();
});
updateDistricts();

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

const shippingSelect = document.getElementById('shipping_method');
if (shippingSelect) {
    const subtotal = <?= $subtotal - $discount ?>;
    const rupiahFormat = amount => 'Rp' + new Intl.NumberFormat('id-ID').format(amount);
    const updateShippingTotal = () => {
        const cost = Number(shippingSelect.selectedOptions[0].dataset.cost);
        document.getElementById('shipping-cost').textContent = rupiahFormat(cost);
        document.getElementById('order-total').textContent = rupiahFormat(subtotal + cost);
        document.getElementById('checkout-submit').textContent = 'Buat pesanan · ' + rupiahFormat(subtotal + cost);
    };
    shippingSelect.addEventListener('change', updateShippingTotal);
}
</script>
<?php page_footer(); ?>
