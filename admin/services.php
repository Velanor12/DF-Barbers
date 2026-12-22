<?php
require __DIR__ . '/../app/bootstrap.php';
require_admin();
$pdo = db();
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editing = null;
if ($editId) {
    $stmt = $pdo->prepare('SELECT * FROM services WHERE id = ?');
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
        $duration = filter_input(INPUT_POST, 'duration', FILTER_VALIDATE_INT);
        if (mb_strlen($name) < 2 || !$price || $price < 0 || !$duration || $duration < 10 || $duration > 240) {
            $error = 'Isi nama, harga, dan durasi layanan dengan benar.';
        } else {
            try {
                $uploadedImage = save_catalog_image('image');
                $image = $uploadedImage ?? ($editing['image_url'] ?? '');
                $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                if ($id) {
                    $stmt = $pdo->prepare('UPDATE services SET name = ?, description = ?, price = ?, duration = ?, image_url = ? WHERE id = ?');
                    $stmt->execute([$name, $description, $price, $duration, $image, $id]);
                    if ($uploadedImage !== null) {
                        delete_catalog_image($editing['image_url'] ?? null);
                    }
                    flash('Layanan berhasil diperbarui.');
                } else {
                    $stmt = $pdo->prepare('INSERT INTO services (name, description, price, duration, image_url) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute([$name, $description, $price, $duration, $image]);
                    flash('Layanan baru berhasil ditambahkan.');
                }
                redirect('/admin/services.php');
            } catch (CatalogImageException $exception) {
                $error = $exception->getMessage();
            }
        }
    } elseif ($action === 'toggle') {
        $stmt = $pdo->prepare('UPDATE services SET is_active = CASE is_active WHEN 1 THEN 0 ELSE 1 END WHERE id = ?');
        $stmt->execute([filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT)]);
        flash('Status layanan diperbarui.');
        redirect('/admin/services.php');
    }
}
$services = $pdo->query('SELECT * FROM services ORDER BY is_active DESC, name')->fetchAll();
page_header('Kelola layanan');
?>
<section class="container dashboard-wrap">
    <div class="dashboard-head"><div><span class="eyebrow">Katalog barber</span><h1>Kelola layanan.</h1></div></div>
    <div class="two-col">
        <section class="panel">
            <h2><?= $editing ? 'Edit layanan' : 'Tambah layanan' ?></h2>
            <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
            <form class="form-stack" method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?: '' ?>">
                <div class="field"><label for="name">Nama layanan</label><input id="name" name="name" required value="<?= e($_POST['name'] ?? $editing['name'] ?? '') ?>"></div>
                <div class="field"><label for="description">Deskripsi</label><textarea id="description" name="description"><?= e($_POST['description'] ?? $editing['description'] ?? '') ?></textarea></div>
                <div class="two-col">
                    <div class="field"><label for="price">Harga (Rp)</label><input id="price" name="price" type="number" min="0" required value="<?= e($_POST['price'] ?? $editing['price'] ?? '') ?>"></div>
                    <div class="field"><label for="duration">Durasi (menit)</label><input id="duration" name="duration" type="number" min="10" max="240" required value="<?= e($_POST['duration'] ?? $editing['duration'] ?? 30) ?>"></div>
                </div>
                <?php if (!empty($editing['image_url'])): ?><img class="admin-image-preview" src="<?= e(catalog_image_url($editing['image_url'])) ?>" alt="Foto <?= e($editing['name']) ?>" style="width:100%;max-height:220px;object-fit:cover"><?php endif; ?>
                <div class="field"><label for="image">Foto layanan</label><input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp"><small>JPEG, PNG, atau WebP. Maksimal 5 MB. Kosongkan untuk mempertahankan foto saat ini.</small></div>
                <div class="actions"><button type="submit"><?= $editing ? 'Simpan perubahan' : 'Tambah layanan' ?></button><?php if ($editing): ?><a class="button button-outline" href="<?= e(app_url('/admin/services.php')) ?>">Batal</a><?php endif; ?></div>
            </form>
        </section>
        <section>
            <div class="section-heading"><div><span class="eyebrow">Daftar layanan</span><h2 class="section-title" style="font-size:28px"><?= count($services) ?> layanan</h2></div></div>
            <?php foreach ($services as $service): ?>
                <article class="panel">
                    <div class="section-heading"><div><h3 style="margin:0;font:600 20px var(--serif)"><?= e($service['name']) ?></h3><div class="detail"><?= rupiah($service['price']) ?> · <?= (int) $service['duration'] ?> menit · <?= e($service['description']) ?></div></div><span class="<?= (int) $service['is_active'] ? 'status status-paid' : 'status status-inactive' ?>"><?= (int) $service['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></div>
                    <div class="actions"><a class="button button-small button-dark" href="<?= e(app_url('/admin/services.php') . '?edit=' . (int) $service['id']) ?>">Edit</a><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $service['id'] ?>"><button class="button-small button-outline" name="action" value="toggle" type="submit"><?= (int) $service['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form></div>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
</section>
<?php page_footer(); ?>