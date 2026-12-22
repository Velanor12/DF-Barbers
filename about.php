<?php
require __DIR__ . '/app/bootstrap.php';
$faqs = [
    [
        'question' => 'Bagaimana cara melakukan booking layanan di DF BARBERSHOP?',
        'answer' => 'Pilih layanan yang diinginkan melalui halaman layanan, kemudian isi data booking seperti tanggal dan waktu kunjungan. Setelah itu, kirim pesanan dan tunggu konfirmasi dari admin kami.',
    ],
    [
        'question' => 'Apakah harus melakukan booking sebelum datang?',
        'answer' => 'Tidak wajib, pelanggan tetap bisa datang langsung. Namun, kami menyarankan booking terlebih dahulu agar mendapatkan jadwal layanan yang diinginkan.',
    ],
    [
        'question' => 'Layanan apa saja yang tersedia di DF BARBERSHOP?',
        'answer' => 'Kami menyediakan berbagai layanan perawatan rambut pria, mulai dari potong rambut hingga layanan grooming lainnya. Detail layanan dan harga dapat dilihat pada halaman layanan.',
    ],
    [
        'question' => 'Apakah DF BARBERSHOP menyediakan produk perawatan rambut?',
        'answer' => 'Ya, kami menyediakan berbagai produk perawatan rambut yang dapat dilihat dan dipesan melalui katalog produk di website.',
    ],
    [
        'question' => 'Bagaimana cara mengetahui status pesanan atau booking saya?',
        'answer' => 'Pelanggan dapat masuk ke akun masing-masing untuk melihat riwayat pesanan maupun booking yang telah dibuat.',
    ],
];
$reviews = [
    [
        'name' => 'Andi Pratama',
        'rating' => '5.0',
        'stars' => '★★★★★',
        'quote' => 'Tempatnya nyaman dan hasil potong rambutnya rapi. Barber-nya juga ramah dan teliti. Bakal balik lagi!',
    ],
    [
        'name' => 'Rizky Maulana',
        'rating' => '5.0',
        'stars' => '★★★★★',
        'quote' => 'Pelayanannya bagus, proses booking juga cukup mudah. Jadi tidak perlu khawatir antre terlalu lama.',
    ],
    [
        'name' => 'Fajar Ramadhan',
        'rating' => '4.0',
        'stars' => '★★★★☆',
        'quote' => 'Pilihan model rambutnya cukup banyak dan hasilnya sesuai dengan yang saya inginkan. Recommended!',
    ],
];
page_header('Tentang kami');
?>
<section class="hero" style="min-height:450px;background-position:center 45%"><div class="hero-content"><span class="eyebrow">Lebih dari sekadar potong rambut</span><h1>Ruang untuk jadi diri sendiri.</h1><p>DF Barbershop adalah tempat untuk merapikan penampilan, menemukan gaya yang terasa pas, dan menikmati pengalaman barber yang hangat tanpa terburu-buru.</p></div></section>
<section class="section"><div class="container two-col"><div><span class="eyebrow">Tentang DF Barbershop</span><h2 class="section-title">Tradisi barber, ritme masa kini.</h2></div><div><p class="section-copy">Kami percaya potongan rambut yang baik dimulai dari mendengarkan. Sebelum mulai, barber kami akan memahami gaya dan kebutuhanmu, lalu membantu memilih potongan yang cocok untuk bentuk wajah, rutinitas, dan kepribadianmu.</p><p class="section-copy">Dengan teknik barber yang terasah, perhatian pada detail, dan produk pilihan, kami menjaga setiap kunjungan terasa nyaman—baik untuk potongan rutin maupun saat kamu ingin mencoba penampilan baru.</p><p class="section-copy">Datang langsung atau booking terlebih dahulu. Kami siap menyambutmu setiap hari pukul <strong>09:00–22:00 WIB</strong>.</p></div></div></section>
<section class="section" style="padding-top:0"><div class="container"><div class="section-heading"><div><span class="eyebrow">Pengalamanmu</span><h2 class="section-title">Detail yang membuat nyaman.</h2></div></div><div class="grid"><article class="panel"><h2>Konsultasi personal</h2><p class="section-copy">Ceritakan gaya yang kamu inginkan. Barber kami akan berdiskusi dan memberi saran sebelum mulai memotong.</p></article><article class="panel"><h2>Fokus pada detail</h2><p class="section-copy">Kami memperhatikan bentuk, kerapian, dan hasil akhir agar potongan terasa pas saat kamu meninggalkan kursi barber.</p></article><article class="panel"><h2>Suasana santai</h2><p class="section-copy">Nikmati waktu untuk diri sendiri di tempat yang ramah. Walk-in maupun booking, kamu dipersilakan.</p></article></div></div></section>
<section class="section about-faq"><div class="container"><div class="section-heading"><div><span class="eyebrow">Pertanyaan umum</span><h2 class="section-title">Ada yang ingin kamu tahu?</h2></div></div><div class="about-faq__list"><?php foreach ($faqs as $faq): ?><details class="about-faq__item"><summary><?= e($faq['question']) ?></summary><p><?= e($faq['answer']) ?></p></details><?php endforeach; ?></div></div></section>
<section class="section about-reviews"><div class="container"><div class="section-heading"><div><span class="eyebrow">Cerita pelanggan</span><h2 class="section-title">Kesan setelah berkunjung.</h2></div><span class="about-reviews__sample">Contoh ulasan (dummy)</span></div><div class="about-reviews__grid"><?php foreach ($reviews as $review): ?><article class="about-review"><div class="about-review__heading"><h3><?= e($review['name']) ?></h3><span class="about-review__rating"><?= e($review['rating']) ?> / 5</span></div><div class="about-review__stars" aria-label="Rating <?= e($review['rating']) ?> dari 5"><?= e($review['stars']) ?></div><blockquote>“<?= e($review['quote']) ?>”</blockquote></article><?php endforeach; ?></div></div></section>
<section class="section" style="background:var(--paper)"><div class="container two-col"><div><span class="eyebrow">Kunjungi & hubungi kami</span><h2 class="section-title">Kami tunggu kedatanganmu.</h2><p class="section-copy">Ada pertanyaan atau ingin mengatur kunjungan? Pilih cara yang paling nyaman untuk menghubungi kami.</p></div><div><div class="panel"><h2>Hubungi kami</h2><div class="contact-ctas"><a class="contact-cta contact-cta-whatsapp" href="https://wa.me/6281234567890" target="_blank" rel="noopener noreferrer"><svg class="contact-cta-icon" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 3.5a12.2 12.2 0 0 0-10.4 18.6L4 28l6.1-1.6A12.2 12.2 0 1 0 16 3.5Z"/><path d="M12 10.5c-.4-.8-.8-.8-1.2-.8h-.9c-.3 0-.8.2-1.1.7-.4.4-1.4 1.4-1.4 3.4s1.5 3.9 1.7 4.2c.2.3 2.9 4.6 7 6.2 3.5 1.4 4.2 1.1 5 .9.8-.1 2.6-1.1 3-2.1.4-1 .4-1.9.3-2.1-.1-.2-.4-.3-.9-.6l-2.9-1.4c-.4-.2-.7-.3-1 .3-.3.5-1.1 1.4-1.3 1.7-.2.3-.5.3-.9.1-.4-.2-1.8-.7-3.4-2.1-1.3-1.1-2.1-2.4-2.4-2.8-.2-.4 0-.6.2-.8l.7-.8c.2-.3.3-.5.5-.8.1-.3.1-.6 0-.8l-1.3-3.2Z"/></svg><span class="contact-cta-copy"><strong>Chat WhatsApp</strong><span>+62 812-3456-7890</span></span><span class="contact-cta-arrow" aria-hidden="true">↗</span></a><a class="contact-cta contact-cta-instagram" href="https://www.instagram.com/df_barbershop/" target="_blank" rel="noopener noreferrer"><svg class="contact-cta-icon" viewBox="0 0 32 32" aria-hidden="true"><rect x="4" y="4" width="24" height="24" rx="7"/><circle cx="16" cy="16" r="5.5"/><circle class="instagram-dot" cx="23.5" cy="8.8" r="1.5"/></svg><span class="contact-cta-copy"><strong>Ikuti Instagram</strong><span>@df_barbershop</span></span><span class="contact-cta-arrow" aria-hidden="true">↗</span></a></div></div><div class="panel"><h2>Alamat & jam buka</h2><p class="section-copy"><a href="https://www.google.com/maps/search/?api=1&amp;query=Jl.+Raya+Inpres+No.9b%2C+RT.3%2FRW.2%2C+Kp.+Tengah%2C+Kec.+Kramat+jati%2C+Kota+Jakarta+Timur%2C+Daerah+Khusus+Ibukota+Jakarta+13540" target="_blank" rel="noopener noreferrer">Jl. Raya Inpres No.9b, RT.3/RW.2, Kp. Tengah, Kec. Kramat jati, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13540</a></p><p class="section-copy"><strong>Buka setiap hari, 09:00–22:00 WIB.</strong></p></div></div></div></section>
<section class="banner"><div class="container banner-row"><div><h2>Sampai jumpa di kursi barber.</h2><p>Pilih layanan dan waktu yang paling pas untukmu.</p></div><a class="button" href="<?= e(app_url('/services.php')) ?>">Lihat layanan</a></div></section>
<?php page_footer(); ?>