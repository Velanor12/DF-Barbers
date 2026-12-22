<?php
require __DIR__ . '/app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $user = require_login();
    if ($user['role'] !== 'customer') {
        flash('Keranjang hanya tersedia untuk pelanggan.', 'error');
        redirect('/products.php');
    }
    $id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
    $stmt = db()->prepare('SELECT id, name, stock FROM products WHERE id = ? AND is_active = 1');
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    if (!$product || (int) $product['stock'] < 1) {
        flash('Produk sedang habis atau tidak tersedia.', 'error');
    } else {
        $_SESSION['cart'] ??= [];
        $inCart = (int) ($_SESSION['cart'][$id] ?? 0);
        if ($inCart >= (int) $product['stock']) {
            flash('Jumlah di keranjang sudah mencapai stok tersedia.', 'error');
        } else {
            $_SESSION['cart'][$id] = $inCart + 1;
            flash(e($product['name']) . ' ditambahkan ke keranjang.');
        }
    }
    redirect('/products.php');
}
$products = db()->query('SELECT * FROM products WHERE is_active = 1 ORDER BY name')->fetchAll();
page_header('Produk');
?>
<section class="container page-intro"><span class="eyebrow">Barber approved</span><h1 class="page-title">Ritual baik, mulai dari rumah.</h1><p>Produk yang kami pakai sendiri di kursi barber. Pilih kebutuhanmu, lalu konfirmasi pesanan secara manual.</p></section>
<section class="container section" style="padding-top:10px"><div class="grid">
<?php foreach ($products as $product): ?><article class="product-card"><img class="product-image" src="<?= e($product['image_url']) ?>" alt="<?= e($product['name']) ?>" loading="lazy"><div class="product-content"><h3><?= e($product['name']) ?></h3><p><?= e($product['description']) ?></p><div class="product-bottom"><strong class="price"><?= rupiah($product['price']) ?></strong><span class="stock-note">Stok <?= (int) $product['stock'] ?></span></div><?php if ((int) $product['stock'] > 0): ?><form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><button class="button-small" type="submit">Tambah ke tas</button></form><?php else: ?><p class="stock-note">Stok habis</p><?php endif; ?></div></article><?php endforeach; ?>
</div></section>
<?php page_footer(); ?>