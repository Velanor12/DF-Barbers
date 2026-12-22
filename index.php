<?php
require __DIR__ . '/app/bootstrap.php';
$services = db()->query('SELECT * FROM services WHERE is_active = 1 ORDER BY id')->fetchAll();
$products = db()->query('SELECT * FROM products WHERE is_active = 1 ORDER BY id')->fetchAll();
$serviceMap = array_column($services, null, 'id');
$productMap = array_column($products, null, 'id');
$banners = db()->query('SELECT * FROM promo_banners ORDER BY sort_order, id')->fetchAll();
page_header('Potongan yang punya karakter');
?>
<section class="promo-carousel" aria-label="Promo DF Barbershop">
    <div class="promo-slides">
        <?php foreach ($banners as $index => $banner):
            $kind = $banner['kind'];
            $featuredProduct = $kind === 'product' ? ($productMap[(int) $banner['product_id']] ?? ($products[0] ?? null)) : null;
            $featuredService = $kind === 'service' ? ($serviceMap[(int) $banner['service_id']] ?? ($services[0] ?? null)) : null;
            $image = $banner['image_url'];
            if ($image === '' && $featuredProduct) $image = $featuredProduct['image_url'];
            if ($image === '' && $featuredService) $image = $featuredService['image_url'];
            if ($image === '') $image = 'https://images.unsplash.com/photo-1503951914875-452162b0f3f1?auto=format&fit=crop&w=1800&q=85';
            $target = match ($kind) {
                'product' => '/products.php',
                'service' => '/services.php',
                'loyalty' => '/customer/promo-member.php#stamp',
                default => '/about.php',
            };
            ?>
            <article class="promo-slide<?= $index === 0 ? ' is-active' : '' ?>" aria-hidden="<?= $index === 0 ? 'false' : 'true' ?>">
                <img class="promo-background" src="<?= e(catalog_image_url($image)) ?>" alt="" aria-hidden="true">
                <div class="promo-content">
                    <span class="eyebrow"><?= e(match ($kind) { 'about' => 'Kenali DF Barbershop', 'product' => 'Barber essentials', 'service' => 'Layanan barber', default => 'Program loyalitas' }) ?></span>
                    <h1><?= e($banner['title']) ?></h1>
                    <p><?= e($banner['description']) ?></p>
                    <?php if ($featuredProduct): ?><div class="promo-featured"><?= e($featuredProduct['name']) ?> <span><?= rupiah($featuredProduct['price']) ?></span></div><?php endif; ?>
                    <?php if ($featuredService): ?><div class="promo-featured"><?= e($featuredService['name']) ?> <span><?= rupiah($featuredService['price']) ?> · <?= (int) $featuredService['duration'] ?> menit</span></div><?php endif; ?>
                    <?php if ($kind === 'loyalty'): ?><div class="loyalty-stamps" aria-label="6 stamp untuk dikumpulkan"><?php for ($stamp = 0; $stamp < 6; $stamp++): ?><span><?= $stamp + 1 ?></span><?php endfor; ?></div><?php endif; ?>
                    <a class="button promo-button" href="<?= e(app_url($target)) ?>"><?= e($banner['button_label']) ?></a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if (count($banners) > 1): ?>
        <button class="promo-arrow promo-prev" type="button" aria-label="Banner sebelumnya">&#10094;</button>
        <button class="promo-arrow promo-next" type="button" aria-label="Banner berikutnya">&#10095;</button>
        <div class="promo-dots" role="group" aria-label="Pilih banner">
            <?php foreach ($banners as $index => $_banner): ?><button type="button" class="<?= $index === 0 ? 'is-active' : '' ?>" aria-label="Tampilkan banner <?= $index + 1 ?>" aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>"></button><?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<script>
(() => {
    const carousel = document.querySelector('.promo-carousel');
    if (!carousel) return;
    const slides = [...carousel.querySelectorAll('.promo-slide')];
    const dots = [...carousel.querySelectorAll('.promo-dots button')];
    let current = 0;
    let timer;
    const show = (index) => {
        current = (index + slides.length) % slides.length;
        slides.forEach((slide, i) => {
            slide.classList.toggle('is-active', i === current);
            slide.setAttribute('aria-hidden', i === current ? 'false' : 'true');
        });
        dots.forEach((dot, i) => {
            dot.classList.toggle('is-active', i === current);
            dot.setAttribute('aria-pressed', i === current ? 'true' : 'false');
        });
    };
    const restart = () => {
        window.clearInterval(timer);
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            timer = window.setInterval(() => show(current + 1), 6000);
        }
    };
    carousel.querySelector('.promo-prev')?.addEventListener('click', () => { show(current - 1); restart(); });
    carousel.querySelector('.promo-next')?.addEventListener('click', () => { show(current + 1); restart(); });
    dots.forEach((dot, index) => dot.addEventListener('click', () => { show(index); restart(); }));
    carousel.addEventListener('mouseenter', () => window.clearInterval(timer));
    carousel.addEventListener('mouseleave', restart);
    carousel.addEventListener('focusin', () => window.clearInterval(timer));
    carousel.addEventListener('focusout', restart);
    let touchStart = null;
    carousel.addEventListener('touchstart', (event) => { touchStart = event.changedTouches[0].clientX; }, { passive: true });
    carousel.addEventListener('touchend', (event) => {
        if (touchStart === null) return;
        const delta = event.changedTouches[0].clientX - touchStart;
        if (Math.abs(delta) > 40) { show(current + (delta < 0 ? 1 : -1)); restart(); }
        touchStart = null;
    }, { passive: true });
    restart();
})();
</script>
<section class="section"><div class="container"><div class="section-heading"><div><span class="eyebrow">The chair is yours</span><h2 class="section-title">Temukan potonganmu.</h2></div><a class="nav-account" href="<?= e(app_url('/services.php')) ?>">Semua layanan →</a></div><div class="grid">
<?php foreach (array_slice($services, 0, 3) as $service): ?><article class="service-card"><?php if (!empty($service['image_url'])): ?><img class="product-image" src="<?= e(catalog_image_url($service['image_url'])) ?>" alt="<?= e($service['name']) ?>" loading="lazy"><?php endif; ?><span class="eyebrow"><?= (int) $service['duration'] ?> menit</span><h3><?= e($service['name']) ?></h3><p><?= e($service['description']) ?></p><div class="service-card-bottom"><strong class="price"><?= rupiah($service['price']) ?></strong><a class="nav-account" href="<?= e(app_url('/customer/booking.php')) ?>">Booking →</a></div></article><?php endforeach; ?>
</div></div></section>
<section class="banner"><div class="container banner-row"><div><span class="eyebrow">Made for your routine</span><h2>Barber essentials, dibawa pulang.</h2><p>Produk pilihan barber untuk menjaga potongan tetap rapi di rumah.</p></div><a class="button button-dark" href="<?= e(app_url('/products.php')) ?>">Lihat katalog</a></div></section>
<section class="section"><div class="container"><div class="section-heading"><div><span class="eyebrow">Shop the look</span><h2 class="section-title">Pilihan barber kami.</h2></div><a class="nav-account" href="<?= e(app_url('/products.php')) ?>">Semua produk →</a></div><div class="grid">
<?php foreach (array_slice($products, 0, 3) as $product): ?><article class="product-card"><img class="product-image" src="<?= e(catalog_image_url($product['image_url'])) ?>" alt="<?= e($product['name']) ?>"><div class="product-content"><h3><?= e($product['name']) ?></h3><p><?= e($product['description']) ?></p><div class="product-bottom"><strong class="price"><?= rupiah($product['price']) ?></strong><a class="nav-account" href="<?= e(app_url('/products.php')) ?>">Lihat →</a></div></div></article><?php endforeach; ?>
</div></div></section>
<?php page_footer(); ?>