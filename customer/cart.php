<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') {
    redirect('/admin/dashboard.php');
}
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
    $bundleId = filter_input(INPUT_POST, 'bundle_id', FILTER_VALIDATE_INT);
    if ($action === 'clear') {
        $_SESSION['cart'] = [];
        $_SESSION['bundle_cart'] = [];
    } elseif ($action === 'remove' && $productId) {
        unset($_SESSION['cart'][$productId]);
    } elseif ($action === 'remove_bundle' && $bundleId) {
        unset($_SESSION['bundle_cart'][$bundleId]);
    } elseif ($action === 'update' && $productId) {
        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        if ($quantity && $quantity <= 99) {
            $_SESSION['cart'][$productId] = $quantity;
        } else {
            unset($_SESSION['cart'][$productId]);
        }
    } elseif ($action === 'update_bundle' && $bundleId) {
        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        if ($quantity && $quantity <= 99) {
            $_SESSION['bundle_cart'][$bundleId] = $quantity;
        } else {
            unset($_SESSION['bundle_cart'][$bundleId]);
        }
    }
    flash('Keranjang diperbarui.');
    redirect('/customer/cart.php');
}
$cart = $_SESSION['cart'] ?? [];
$bundleCart = $_SESSION['bundle_cart'] ?? [];
$items = [];
$bundles = [];
if ($cart) {
    $ids = array_map('intval', array_keys($cart));
    $query = $pdo->prepare('SELECT * FROM products WHERE is_active = 1 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $query->execute($ids);
    $items = $query->fetchAll();
    $found = array_map('intval', array_column($items, 'id'));
    foreach (array_keys($cart) as $id) {
        if (!in_array((int) $id, $found, true)) {
            unset($_SESSION['cart'][$id]);
        }
    }
}
if ($bundleCart) {
    $ids = array_map('intval', array_keys($bundleCart));
    $query = $pdo->prepare('SELECT * FROM bundles WHERE is_active = 1 AND starts_at <= NOW() AND ends_at >= NOW() AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $query->execute($ids);
    $bundles = $query->fetchAll();
    $found = array_map('intval', array_column($bundles, 'id'));
    foreach (array_keys($bundleCart) as $id) {
        if (!in_array((int) $id, $found, true)) {
            unset($_SESSION['bundle_cart'][$id]);
        }
    }
}
$total = 0;
foreach ($items as $item) {
    $total += (int) $item['price'] * min(99, (int) $cart[$item['id']]);
}
foreach ($bundles as $bundle) {
    $total += (int) $bundle['bundle_price'] * min(99, (int) $bundleCart[$bundle['id']]);
}
page_header('Keranjang belanja');
?>
<section class="container dashboard-wrap"><div class="dashboard-head"><div><span class="eyebrow">Produk dan paket pilihanmu</span><h1>Keranjang belanja.</h1></div><a class="button button-outline" href="<?= e(app_url('/products.php')) ?>">Lanjut belanja</a></div><?php customer_nav('cart'); ?><?php if ($items || $bundles): ?><div class="cart-layout"><div class="panel">
<?php foreach ($items as $item): $quantity = min(99, (int) $cart[$item['id']]); ?><div class="cart-line"><img src="<?= e(catalog_image_url($item['image_url'])) ?>" alt=""><div><strong><?= e($item['name']) ?></strong><div class="detail"><?= rupiah($item['price']) ?> · stok <?= (int) $item['stock'] ?></div><form class="actions" method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>"><input class="quantity" name="quantity" type="number" min="1" max="99" value="<?= $quantity ?>"><button class="button-small button-dark" name="action" value="update" type="submit">Ubah</button><button class="button-small button-outline" name="action" value="remove" type="submit">Hapus</button></form><?php if ((int) $item['stock'] < $quantity): ?><div class="stock-note">Jumlah melebihi stok. Checkout akan menolak pesanan sampai jumlah disesuaikan.</div><?php endif; ?></div><strong><?= rupiah((int) $item['price'] * $quantity) ?></strong></div><?php endforeach; ?>
<?php foreach ($bundles as $bundle): $quantity = min(99, (int) $bundleCart[$bundle['id']]); ?><div class="cart-line"><div class="bundle-cart-mark">DF</div><div><strong><?= e($bundle['name']) ?></strong><div class="detail">Paket bundling · <?= rupiah($bundle['bundle_price']) ?> per paket</div><form class="actions" method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="bundle_id" value="<?= (int) $bundle['id'] ?>"><input class="quantity" name="quantity" type="number" min="1" max="99" value="<?= $quantity ?>"><button class="button-small button-dark" name="action" value="update_bundle" type="submit">Ubah</button><button class="button-small button-outline" name="action" value="remove_bundle" type="submit">Hapus</button></form></div><strong><?= rupiah((int) $bundle['bundle_price'] * $quantity) ?></strong></div><?php endforeach; ?>
</div><aside class="panel"><h2>Ringkasan</h2><div class="summary-line"><span>Subtotal</span><strong><?= rupiah($total) ?></strong></div><div class="summary-line"><span>Pengiriman</span><span>Dihitung saat checkout</span></div><div class="summary-line summary-total"><span>Total sementara</span><strong><?= rupiah($total) ?></strong></div><p class="detail">Harga promo atau member dihitung dan divalidasi kembali saat checkout. Stok baru berkurang setelah pesanan berhasil dibuat.</p><a class="button" style="width:100%" href="<?= e(app_url('/customer/checkout.php')) ?>">Lanjut checkout</a><form method="post" style="margin-top:10px"><?= csrf_field() ?><button class="button button-outline" style="width:100%" name="action" value="clear" type="submit">Kosongkan keranjang</button></form></aside></div><?php else: ?><div class="empty">Keranjangmu masih kosong. <a href="<?= e(app_url('/products.php')) ?>">Lihat produk pilihan barber →</a> · <a href="<?= e(app_url('/customer/promo-member.php#bundling')) ?>">Lihat paket bundling →</a></div><?php endif; ?></section>
<?php page_footer(); ?>
