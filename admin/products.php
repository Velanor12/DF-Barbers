<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editing = null;
if ($editId) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch() ?: null;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_INT);
        $stock = filter_input(INPUT_POST, 'stock', FILTER_VALIDATE_INT);
        $image = $editing['image_url'] ?? '';
        if (mb_strlen($name) < 2 || $price === false || $price < 0 || $stock === false || $stock < 0) {
            $error = 'Periksa nama, harga, dan stok produk.';
        } else {
            try {
                $uploadedImage = save_catalog_image('image');
                if ($uploadedImage !== null) {
                    $image = $uploadedImage;
                }
                $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                if ($id) {
                    $stmt = $pdo->prepare('UPDATE products SET name = ?, description = ?, price = ?, stock = ?, image_url = ? WHERE id = ?');
                    $stmt->execute([$name, $description, $price, $stock, $image, $id]);
                    if ($uploadedImage !== null) {
                        delete_catalog_image($editing['image_url'] ?? null);
                    }
                    flash('Produk berhasil diperbarui.');
                } else {
                    $stmt = $pdo->prepare('INSERT INTO products (name, description, price, stock, image_url) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute([$name, $description, $price, $stock, $image]);
                    flash('Produk baru berhasil ditambahkan.');
                }
                redirect('/admin/products.php');
            } catch (CatalogImageException $exception) {
                $error = $exception->getMessage();
            }
        }
    } elseif ($action === 'toggle') {
        $stmt = $pdo->prepare('UPDATE products SET is_active = CASE is_active WHEN 1 THEN 0 ELSE 1 END WHERE id = ?');
        $stmt->execute([filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT)]);
        flash('Status produk diperbarui.');
        redirect('/admin/products.php');
    }
}
$products = $pdo->query('SELECT * FROM products ORDER BY is_active DESC, name')->fetchAll();
page_header('Kelola produk');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head"><div><span class="eyebrow">Stok dan katalog</span><h1>Kelola produk.</h1></div></div>
    <div class="two-col">
        <section class="panel">
            <h2><?= $editing ? 'Edit produk' : 'Tambah produk' ?></h2>
            <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
            <form class="form-stack" method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?: '' ?>">
                <div class="field"><label for="name">Nama produk</label><input id="name" name="name" required value="<?= e($_POST['name'] ?? $editing['name'] ?? '') ?>"></div>
                <div class="field"><label for="description">Deskripsi</label><textarea id="description" name="description"><?= e($_POST['description'] ?? $editing['description'] ?? '') ?></textarea></div>
                <div class="two-col">
                    <div class="field"><label for="price">Harga (Rp)</label><input id="price" name="price" type="number" min="0" required value="<?= e($_POST['price'] ?? $editing['price'] ?? '') ?>"></div>
                    <div class="field"><label for="stock">Stok</label><input id="stock" name="stock" type="number" min="0" required value="<?= e($_POST['stock'] ?? $editing['stock'] ?? 0) ?>"></div>
                </div>
                <?php if (!empty($editing['image_url'])): ?><img class="admin-image-preview" src="<?= e(catalog_image_url($editing['image_url'])) ?>" alt="Foto <?= e($editing['name']) ?>" style="width:100%;max-height:220px;object-fit:cover"><?php endif; ?>
                <div class="field"><label for="image">Foto produk</label><input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp"><small>JPEG, PNG, atau WebP. Maksimal 5 MB. Kosongkan untuk mempertahankan foto saat ini.</small></div>
                <div class="actions"><button type="submit"><?= $editing ? 'Simpan perubahan' : 'Tambah produk' ?></button><?php if ($editing): ?><a class="button button-outline" href="<?= e(app_url('/admin/products.php')) ?>">Batal</a><?php endif; ?></div>
            </form>
        </section>
        <section>
            <div class="section-heading"><div><span class="eyebrow">Daftar katalog</span><h2 class="section-title" style="font-size:28px"><?= count($products) ?> produk</h2></div></div>
            <?php foreach ($products as $product): ?>
                <article class="panel">
                    <div class="section-heading"><div><h3 style="margin:0;font:600 20px var(--serif)"><?= e($product['name']) ?></h3><div class="detail"><?= rupiah($product['price']) ?> · stok <?= (int) $product['stock'] ?></div></div><span class="<?= (int) $product['is_active'] ? 'status status-paid' : 'status status-inactive' ?>"><?= (int) $product['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></div>
                    <div class="actions"><a class="button button-small button-dark" href="<?= e(app_url('/admin/products.php') . '?edit=' . (int) $product['id']) ?>">Edit</a><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><button class="button-small button-outline" name="action" value="toggle" type="submit"><?= (int) $product['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form></div>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
</section>
<?php page_footer(); ?>