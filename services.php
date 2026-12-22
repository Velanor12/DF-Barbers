<?php
require __DIR__ . '/app/bootstrap.php';
$services = db()->query('SELECT * FROM services WHERE is_active = 1 ORDER BY price')->fetchAll();
page_header('Layanan');
?>
<section class="container page-intro"><span class="eyebrow">Menu layanan</span><h1 class="page-title">Waktu untuk tampil lebih rapi.</h1><p>Setiap layanan dimulai dengan konsultasi singkat, supaya hasil akhirnya pas dengan gaya dan kebutuhanmu.</p></section>
<section class="container section" style="padding-top:10px"><div class="grid">
<?php foreach ($services as $service): ?><article class="service-card"><?php if (!empty($service['image_url'])): ?><img class="product-image" src="<?= e(catalog_image_url($service['image_url'])) ?>" alt="<?= e($service['name']) ?>" loading="lazy"><?php endif; ?><span class="eyebrow"><?= (int) $service['duration'] ?> menit</span><h3><?= e($service['name']) ?></h3><p><?= e($service['description']) ?></p><div class="service-card-bottom"><strong class="price"><?= rupiah($service['price']) ?></strong><a class="button button-small" href="<?= e(app_url('/customer/booking.php')) ?>">Pilih layanan</a></div></article><?php endforeach; ?>
</div></section>
<section class="banner"><div class="container banner-row"><div><h2>Sudah tahu jadwalmu?</h2><p>Amankan kursi favoritmu dengan booking online.</p></div><a class="button" href="<?= e(app_url('/customer/booking.php')) ?>">Booking sekarang</a></div></section>
<?php page_footer(); ?>