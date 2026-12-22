<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare('SELECT * FROM promo_banners WHERE id = ?');
    $stmt->execute([$id]);
    $banner = $stmt->fetch();
    if (!$banner) {
        http_response_code(404);
        exit('Banner tidak ditemukan.');
    }

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $buttonLabel = trim($_POST['button_label'] ?? '');
    $productId = $banner['kind'] === 'product' ? filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT) : null;
    $serviceId = $banner['kind'] === 'service' ? filter_input(INPUT_POST, 'service_id', FILTER_VALIDATE_INT) : null;
    $productIsActive = false;
    if ($productId) {
        $check = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_active = 1');
        $check->execute([$productId]);
        $productIsActive = (bool) $check->fetchColumn();
    }
    $serviceIsActive = false;
    if ($serviceId) {
        $check = $pdo->prepare('SELECT id FROM services WHERE id = ? AND is_active = 1');
        $check->execute([$serviceId]);
        $serviceIsActive = (bool) $check->fetchColumn();
    }

    if ($title === '' || mb_strlen($title) > 150 || $description === '' || $buttonLabel === '' || mb_strlen($buttonLabel) > 60) {
        $errors[$id] = 'Isi judul, deskripsi, dan teks tombol dengan benar.';
    } elseif ($banner['kind'] === 'product' && !$productIsActive) {
        $errors[$id] = 'Pilih produk aktif yang tersedia.';
    } elseif ($banner['kind'] === 'service' && !$serviceIsActive) {
        $errors[$id] = 'Pilih layanan aktif yang tersedia.';
    } else {
        try {
            $image = $banner['image_url'];
            $uploadedImage = save_catalog_image('image');
            if ($uploadedImage !== null) {
                $image = $uploadedImage;
            }
            $update = $pdo->prepare('UPDATE promo_banners SET title = ?, description = ?, button_label = ?, image_url = ?, product_id = ?, service_id = ? WHERE id = ?');
            $update->execute([$title, $description, $buttonLabel, $image, $productId, $serviceId, $id]);
            if ($uploadedImage !== null) {
                delete_catalog_image($banner['image_url']);
            }
            flash('Banner berhasil diperbarui.');
            redirect('/admin/promotions.php');
        } catch (CatalogImageException $exception) {
            $errors[$id] = $exception->getMessage();
        }
    }
}

$banners = $pdo->query('SELECT * FROM promo_banners ORDER BY sort_order, id')->fetchAll();
$products = $pdo->query('SELECT id, name FROM products WHERE is_active = 1 ORDER BY name')->fetchAll();
$services = $pdo->query('SELECT id, name FROM services WHERE is_active = 1 ORDER BY name')->fetchAll();
$labels = ['about' => 'Tentang kami', 'product' => 'Produk pilihan', 'service' => 'Layanan pilihan', 'loyalty' => 'Stamp loyalty'];
page_header('Kelola banner beranda');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head"><div><span class="eyebrow">Konten halaman utama</span><h1>Banner promosi.</h1><p class="muted">Atur judul, deskripsi, tombol, gambar, dan pilihan produk atau layanan untuk empat slide beranda.</p></div></div>
    <div class="promo-admin-grid">
        <?php foreach ($banners as $banner): ?>
            <?php
            $id = (int) $banner['id'];
            $isEditing = ($_POST['id'] ?? '') === (string) $id && isset($errors[$id]);
            $title = $isEditing ? ($_POST['title'] ?? $banner['title']) : $banner['title'];
            $description = $isEditing ? ($_POST['description'] ?? $banner['description']) : $banner['description'];
            $buttonLabel = $isEditing ? ($_POST['button_label'] ?? $banner['button_label']) : $banner['button_label'];
            ?>
            <section class="panel promo-admin-card">
                <span class="eyebrow"><?= e($labels[$banner['kind']] ?? $banner['kind']) ?></span>
                <h2><?= e($title) ?></h2>
                <?php if (!empty($banner['image_url'])): ?><img class="promo-admin-preview" src="<?= e(catalog_image_url($banner['image_url'])) ?>" alt="Latar banner <?= e($labels[$banner['kind']] ?? $banner['kind']) ?>"><?php endif; ?>
                <?php if (isset($errors[$id])): ?><div class="flash flash-error"><?= e($errors[$id]) ?></div><?php endif; ?>
                <form class="form-stack" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <div class="field"><label for="title-<?= $id ?>">Judul banner</label><input id="title-<?= $id ?>" name="title" maxlength="150" required value="<?= e($title) ?>"></div>
                    <div class="field"><label for="description-<?= $id ?>">Deskripsi</label><textarea id="description-<?= $id ?>" name="description" required><?= e($description) ?></textarea></div>
                    <div class="field"><label for="button-<?= $id ?>">Teks tombol</label><input id="button-<?= $id ?>" name="button_label" maxlength="60" required value="<?= e($buttonLabel) ?>"></div>
                    <?php if ($banner['kind'] === 'product'): ?>
                        <div class="field"><label for="product-<?= $id ?>">Produk yang ditampilkan</label><select id="product-<?= $id ?>" name="product_id" required><?php foreach ($products as $product): ?><option value="<?= (int) $product['id'] ?>" <?= (int) ($isEditing ? ($_POST['product_id'] ?? 0) : $banner['product_id']) === (int) $product['id'] ? 'selected' : '' ?>><?= e($product['name']) ?></option><?php endforeach; ?></select></div>
                    <?php elseif ($banner['kind'] === 'service'): ?>
                        <div class="field"><label for="service-<?= $id ?>">Layanan yang ditampilkan</label><select id="service-<?= $id ?>" name="service_id" required><?php foreach ($services as $service): ?><option value="<?= (int) $service['id'] ?>" <?= (int) ($isEditing ? ($_POST['service_id'] ?? 0) : $banner['service_id']) === (int) $service['id'] ? 'selected' : '' ?>><?= e($service['name']) ?></option><?php endforeach; ?></select></div>
                    <?php endif; ?>
                    <div class="field"><label for="image-<?= $id ?>">Ganti foto latar</label><input id="image-<?= $id ?>" name="image" type="file" accept="image/jpeg,image/png,image/webp"><small>JPEG, PNG, atau WebP, maksimal 5 MB. Kosongkan untuk mempertahankan foto saat ini.</small></div>
                    <button type="submit">Simpan banner</button>
                </form>
            </section>
        <?php endforeach; ?>
    </div>
</section>
<?php page_footer(); ?>
