<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

class CatalogImageException extends RuntimeException {}

function catalog_image_url(string $path): string
{
    if (str_starts_with($path, 'https://')) {
        return $path;
    }
    return str_starts_with($path, '/') ? $path : app_url('/' . ltrim($path, '/'));
}

function save_catalog_image(string $field): ?string
{
    $file = $_FILES[$field] ?? null;
    if ($file === null) {
        return null;
    }
    if (!is_array($file) || !is_int($file['error'] ?? null)) {
        throw new CatalogImageException('Foto gagal diunggah. Silakan coba lagi.');
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new CatalogImageException('Foto gagal diunggah. Silakan coba lagi.');
    }
    $temporaryFile = $file['tmp_name'] ?? '';
    $size = is_string($temporaryFile) ? filesize($temporaryFile) : false;
    if ($size === false || $size > 5 * 1024 * 1024) {
        throw new CatalogImageException('Ukuran foto maksimal 5 MB.');
    }

    $image = @getimagesize($temporaryFile);
    $formats = [
        IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
        IMAGETYPE_PNG => ['png', 'image/png'],
        IMAGETYPE_WEBP => ['webp', 'image/webp'],
    ];
    $format = $image ? ($formats[$image[2]] ?? null) : null;
    if (!$format || ($image['mime'] ?? '') !== $format[1]) {
        throw new CatalogImageException('Format foto harus JPEG, PNG, atau WebP.');
    }

    $directory = dirname(__DIR__) . '/assets/uploads';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new CatalogImageException('Folder penyimpanan foto tidak dapat dibuat.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $format[0];
    if (!move_uploaded_file($temporaryFile, $directory . '/' . $filename)) {
        throw new CatalogImageException('Foto tidak dapat disimpan. Periksa izin folder assets.');
    }
    return app_url('/assets/uploads/' . $filename);
}

function delete_catalog_image(?string $path): void
{
    $localPath = $path ? (parse_url($path, PHP_URL_PATH) ?: '') : '';
    if (!preg_match('~(?:^|/)assets/uploads/([a-f0-9]{32}\.(?:jpg|png|webp))$~', $localPath, $matches)) {
        return;
    }
    $file = dirname(__DIR__) . '/assets/uploads/' . $matches[1];
    if (is_file($file)) {
        unlink($file);
    }
}

function app_url(string $path): string
{
    $override = getenv('APP_BASE_PATH');
    if ($override !== false) {
        $base = rtrim($override, '/');
    } else {
        $scriptPath = parse_url($_SERVER['SCRIPT_NAME'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = rtrim(str_replace('\\', '/', dirname($scriptPath)), '/');
        if (in_array(basename($base), ['admin', 'auth', 'customer'], true)) {
            $base = rtrim(dirname($base), '/');
        }
        if ($base === '.' || $base === '/') {
            $base = '';
        }
    }
    return $base . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

function csrf_field(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf']) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    $expected = $_SESSION['csrf'] ?? '';
    if (!is_string($token) || $expected === '' || !hash_equals($expected, $token)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('Silakan masuk untuk melanjutkan.', 'error');
        redirect('/auth/login.php');
    }
    $stmt = db()->prepare('SELECT is_active FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    if (!(int) $stmt->fetchColumn()) {
        unset($_SESSION['user']);
        session_regenerate_id(true);
        flash('Akun tidak aktif atau tidak ditemukan.', 'error');
        redirect('/auth/login.php');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    $stmt = db()->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $role = $stmt->fetchColumn();
    if ($role !== 'admin') {
        http_response_code(403);
        exit('Akses hanya untuk admin.');
    }
    $_SESSION['user']['role'] = $role;
    $user['role'] = $role;
    return $user;
}

function rupiah(int|float|string $amount): string
{
    return 'Rp' . number_format((float) $amount, 0, ',', '.');
}

function financial_summary(PDO $pdo): array
{
    $demoServiceIncome = 7600000;
    $demoProductIncome = 900000;
    $demoExpenses = 2100000;

    $serviceIncome = (int) $pdo->query("
        SELECT COALESCE(SUM(b.price_paid), 0)
        FROM bookings b
        WHERE b.status = 'completed' AND b.payment_status = 'paid'
    ")->fetchColumn();
    $productIncome = (int) $pdo->query("
        SELECT COALESCE(SUM(GREATEST(o.subtotal - o.discount_amount, 0)), 0)
        FROM orders o
        WHERE o.payment_status = 'paid' AND o.status <> 'cancelled'
    ")->fetchColumn();
    $membershipIncome = (int) $pdo->query("
        SELECT COALESCE(SUM(price_paid), 0)
        FROM customer_memberships
        WHERE payment_status = 'paid'
    ")->fetchColumn();
    $recordedExpenses = (int) $pdo->query('SELECT COALESCE(SUM(amount), 0) FROM finance_expenses')->fetchColumn();

    $serviceIncome += $demoServiceIncome;
    $productIncome += $demoProductIncome;
    $income = $serviceIncome + $productIncome + $membershipIncome;
    $expenses = $demoExpenses + $recordedExpenses;

    return [
        'service_income' => $serviceIncome,
        'product_income' => $productIncome,
        'membership_income' => $membershipIncome,
        'income' => $income,
        'expenses' => $expenses,
        'profit' => $income - $expenses,
        'demo_service_income' => $demoServiceIncome,
        'demo_product_income' => $demoProductIncome,
        'demo_expenses' => $demoExpenses,
        'recorded_expenses' => $recordedExpenses,
    ];
}

function status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Menunggu', 'confirmed' => 'Dikonfirmasi', 'rejected' => 'Ditolak',
        'completed' => 'Selesai', 'paid' => 'Dibayar', 'processing' => 'Diproses', 'shipped' => 'Dikirim',
        'cancelled' => 'Dibatalkan', 'inactive' => 'Nonaktif', 'active' => 'Aktif',
        'expired' => 'Kedaluwarsa', default => ucfirst($status),
    };
}

function payment_method_label(string $method): string
{
    return match ($method) {
        'bank_transfer' => 'Transfer bank',
        'cod' => 'Bayar di tempat (COD)',
        default => ucfirst($method),
    };
}

function shipping_method_label(string $method): string
{
    return match ($method) {
        'regular' => 'Reguler',
        'express' => 'Ekspres',
        'sameday' => 'Sameday',
        default => ucfirst($method),
    };
}

function payment_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Belum dibayar',
        'submitted' => 'Sudah bayar · menunggu konfirmasi admin',
        'paid' => 'Sudah dibayar',
        default => ucfirst($status),
    };
}

function status_class(string $status): string
{
    return 'status status-' . preg_replace('/[^a-z]/', '', $status);
}

function customer_nav(string $active): void
{
    $items = ['dashboard' => 'Ringkasan', 'booking' => 'Booking baru', 'bookings' => 'Riwayat booking', 'cart' => 'Keranjang', 'orders' => 'Pesanan', 'profile' => 'Profil'];
    echo '<nav class="dashboard-nav">';
    foreach ($items as $path => $label) {
        echo '<a class="' . ($active === $path ? 'active' : '') . '" href="' . e(app_url('/customer/' . $path . '.php')) . '">' . e($label) . '</a>';
    }
    echo '</nav>';
}

function admin_nav(string $active, ?array $notifications = null): void
{
    $notifications ??= admin_notification_counts();
    $items = [
        'dashboard' => ['label' => 'Ringkasan', 'path' => 'dashboard'],
        'promotions' => ['label' => 'Banner', 'path' => 'promotions'],
        'promo-member' => ['label' => 'Promo & Member', 'path' => 'promo-member'],
        'services' => ['label' => 'Layanan', 'path' => 'services'],
        'bookings' => ['label' => 'Booking', 'path' => 'bookings', 'count' => $notifications['bookings']],
        'products' => ['label' => 'Produk', 'path' => 'products'],
        'orders' => ['label' => 'Pesanan', 'path' => 'orders', 'count' => $notifications['orders']],
        'finance' => ['label' => 'Keuangan', 'path' => 'finance'],
        'analytics' => ['label' => 'Analitik', 'path' => 'analytics'],
        'customers' => ['label' => 'Pelanggan', 'path' => 'customers'],
    ];
    echo '<nav class="admin-sidebar__nav" aria-label="Navigasi admin">';
    foreach ($items as $key => $item) {
        echo '<a class="admin-sidebar__link' . ($active === $key ? ' is-active' : '') . '" href="' . e(app_url('/admin/' . $item['path'] . '.php')) . '"><span>' . e($item['label']) . '</span>';
        if (!empty($item['count'])) {
            echo '<span class="admin-badge" aria-label="' . (int) $item['count'] . ' belum dikelola">' . (int) $item['count'] . '</span>';
        }
        echo '</a>';
    }
    echo '</nav>';
}

function admin_notification_counts(): array
{
    $bookings = (int) db()->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetchColumn();
    $orders = (int) db()->query("SELECT COUNT(*) FROM orders WHERE status = 'pending' OR (payment_status = 'pending' AND status <> 'cancelled')")->fetchColumn();
    return ['bookings' => $bookings, 'orders' => $orders];
}

function page_header(string $title): void
{
    $user = current_user();
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    $count = array_sum($_SESSION['cart'] ?? []);
    $scriptDirectory = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $isCustomerArea = $scriptDirectory === 'customer';
    $isAdminArea = $scriptDirectory === 'admin';
    $isAuthArea = $scriptDirectory === 'auth' && in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['login.php', 'register.php'], true);
    $weekdays = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $today = $weekdays[(int) date('N')] . ', ' . date('d') . ' ' . $months[(int) date('n')] . ' ' . date('Y');
    $siteStyleVersion = (int) filemtime(__DIR__ . '/../assets/site-overrides.css');
    $adminStyleVersion = (int) filemtime(__DIR__ . '/../assets/admin-panel.css');
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#172c4b">
        <title><?= e($title) ?> | DF Barbershop</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?= e(app_url('/assets/style.css')) ?>">
        <link rel="stylesheet" href="<?= e(app_url('/assets/site-overrides.css')) ?>?v=<?= $siteStyleVersion ?>">
        <?php if ($isAdminArea): ?><link rel="stylesheet" href="<?= e(app_url('/assets/admin-panel.css')) ?>?v=<?= $adminStyleVersion ?>"><?php endif; ?>
        <?php if ($isAuthArea): ?><link rel="stylesheet" href="<?= e(app_url('/assets/customer-auth.css')) ?>"><?php endif; ?>
    </head>
    <body class="<?= $isAdminArea ? 'admin-area' : ($isCustomerArea ? 'customer-area' : ($isAuthArea ? 'customer-auth-area' : '')) ?>">
    <?php if ($isAdminArea): ?>
    <?php $notifications = admin_notification_counts(); ?>
    <div class="admin-layout">
        <aside class="admin-sidebar">
            <a class="admin-brand" href="<?= e(app_url('/admin/dashboard.php')) ?>">
                <img src="<?= e(app_url('/assets/logo-df.webp')) ?>" alt="">
                <span>DF Barbershop<small>Panel Admin</small></span>
            </a>
            <details class="admin-profile-menu">
                <summary class="admin-sidebar__profile">
                    <span class="admin-avatar"><?= e(strtoupper(substr(trim($user['name'] ?? 'A'), 0, 1))) ?></span>
                    <span><strong><?= e($user['name'] ?? 'Admin') ?></strong><small>Profil Admin</small></span>
                    <svg class="admin-profile-menu__chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
                </summary>
                <div class="admin-profile-menu__dropdown">
                    <a href="<?= e(app_url('/admin/password.php')) ?>">Ganti kata sandi</a>
                </div>
            </details>
            <?php admin_nav(pathinfo($_SERVER['SCRIPT_NAME'] ?? '', PATHINFO_FILENAME), $notifications); ?>
        </aside>
        <div class="admin-content">
            <header class="admin-topbar">
                <div class="admin-topbar__title">
                    <span>DF Barbershop Admin</span>
                    <h1>Panel Operasional</h1>
                </div>
                <div class="admin-topbar__actions">
                    <a class="admin-website-link" href="<?= e(app_url('/index.php')) ?>" target="_blank" rel="noopener noreferrer">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3h7v7M10 14 21 3M19 13v7a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h7"/></svg>
                        Lihat Website
                    </a>
                    <a class="admin-notification" href="<?= e(app_url($notifications['bookings'] > 0 ? '/admin/bookings.php' : '/admin/orders.php')) ?>" aria-label="<?= (int) ($notifications['bookings'] + $notifications['orders']) ?> notifikasi belum dikelola">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        <?php if ($notifications['bookings'] + $notifications['orders'] > 0): ?>
                            <span class="admin-notification__count"><?= (int) ($notifications['bookings'] + $notifications['orders']) ?></span>
                        <?php endif; ?>
                    </a>
                    <time><?= e($today) ?></time>
                    <form class="admin-logout-form" method="post" action="<?= e(app_url('/auth/logout.php')) ?>">
                        <?= csrf_field() ?>
                        <button class="admin-logout-button" type="submit">Keluar</button>
                    </form>
                </div>
            </header>
            <main class="admin-main">
                <?php if ($flash): ?><div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php else: ?>
    <header class="site-header">
        <a class="brand" href="<?= e(app_url('/index.php')) ?>"><img class="brand-logo" src="<?= e(app_url('/assets/logo-df.webp')) ?>" alt="DF Barbershop"><span>DF <b>BARBERSHOP</b></span></a>
        <nav class="main-nav" aria-label="Navigasi utama">
            <a href="<?= e(app_url('/index.php')) ?>">Beranda</a><a href="<?= e(app_url('/products.php')) ?>">Produk</a><a href="<?= e(app_url('/services.php')) ?>">Layanan</a><a href="<?= e(app_url('/customer/promo-member.php')) ?>">Promo &amp; Member</a><a href="<?= e(app_url('/about.php')) ?>">Tentang</a>
        </nav>
        <div class="header-actions">
            <?php if ($user): ?>
                <?php if ($user['role'] === 'admin'): ?>
                    <details class="profile-menu">
                        <summary aria-label="Menu profil admin"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg></summary>
                        <div class="profile-dropdown">
                            <strong><?= e($user['name']) ?></strong>
                            <a href="<?= e(app_url('/admin/dashboard.php')) ?>">Panel admin</a>
                            <a href="<?= e(app_url('/admin/promotions.php')) ?>">Banner beranda</a>
                            <form method="post" action="<?= e(app_url('/auth/logout.php')) ?>"><?= csrf_field() ?><button type="submit">Keluar</button></form>
                        </div>
                    </details>
                <?php else: ?>
                    <a class="icon-link cart-link" href="<?= e(app_url('/customer/cart.php')) ?>" aria-label="Keranjang belanja">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h2l2.2 12.1a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 8H6"/><circle cx="10" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg>
                        <?php if ($count > 0): ?><span><?= (int) $count ?></span><?php endif; ?>
                    </a>
                    <details class="profile-menu">
                        <summary aria-label="Menu profil"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg></summary>
                        <div class="profile-dropdown">
                            <strong><?= e($user['name']) ?></strong>
                            <a href="<?= e(app_url('/customer/dashboard.php')) ?>">Ringkasan akun</a>
                            <a href="<?= e(app_url('/customer/booking.php')) ?>">Booking baru</a>
                            <a href="<?= e(app_url('/customer/bookings.php')) ?>">Riwayat booking</a>
                            <a href="<?= e(app_url('/customer/orders.php')) ?>">Pesanan saya</a>
                            <a href="<?= e(app_url('/customer/profile.php')) ?>">Profil & pengaturan</a>
                            <form method="post" action="<?= e(app_url('/auth/logout.php')) ?>"><?= csrf_field() ?><button type="submit">Keluar</button></form>
                        </div>
                    </details>
                <?php endif; ?>
            <?php else: ?>
                <a class="nav-account" href="<?= e(app_url('/auth/login.php')) ?>">Masuk</a><a class="button button-small" href="<?= e(app_url('/auth/register.php')) ?>">Daftar</a>
            <?php endif; ?>
        </div>
    </header>
    <main>
    <?php if ($flash): ?><div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php endif; ?>
    <?php
}

function page_footer(): void
{
    $isAdminArea = basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'admin';
    ?>
    <?php if ($isAdminArea): ?>
            </main>
            <footer class="admin-footer">© <?= date('Y') ?> DF Barbershop · Panel Operasional</footer>
        </div>
    </div>
    <?php else: ?>
    </main>
    <footer class="site-footer"><a class="brand brand-light" href="<?= e(app_url('/index.php')) ?>"><img class="brand-logo" src="<?= e(app_url('/assets/logo-df.webp')) ?>" alt="DF Barbershop"><span>DF <b>BARBERSHOP</b></span></a><p>Potongan rapi. Hari yang lebih baik.</p><span>Buka setiap hari, 09:00–22:00 WIB</span><span>© <?= date('Y') ?> DF Barbershop</span></footer>
    <?php endif; ?>
    </body>
    </html>
    <?php
}