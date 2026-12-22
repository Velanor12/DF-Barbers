<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/promo_member.php';

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $database = getenv('DB_NAME') ?: 'df_barber';
    $dsn = getenv('DB_DSN') ?: "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
    $pdo = new PDO($dsn, getenv('DB_USER') ?: 'root', getenv('DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $imageColumn = $pdo->query("SHOW COLUMNS FROM services LIKE 'image_url'")->fetch();
    if (!$imageColumn) {
        $pdo->exec("ALTER TABLE services ADD image_url VARCHAR(2048) NOT NULL DEFAULT '' AFTER duration");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS promo_banners (
        id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(20) NOT NULL UNIQUE,
        title VARCHAR(150) NOT NULL,
        description TEXT NOT NULL,
        button_label VARCHAR(60) NOT NULL,
        image_url VARCHAR(2048) NOT NULL DEFAULT '',
        product_id INT UNSIGNED NULL,
        service_id INT UNSIGNED NULL,
        sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_expenses (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        description VARCHAR(150) NOT NULL,
        category VARCHAR(30) NOT NULL,
        amount BIGINT UNSIGNED NOT NULL,
        expense_date DATE NOT NULL,
        notes VARCHAR(500) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX finance_expenses_date (expense_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $bannerSeeds = [
        ['about', 'Lebih dari sekadar potong rambut.', 'Temukan ruang yang nyaman, barber berpengalaman, dan perhatian pada detail di setiap kunjungan.', 'Tentang kami', 'https://images.unsplash.com/photo-1503951914875-452162b0f3f1?auto=format&fit=crop&w=1800&q=85', 1],
        ['product', 'Rawat gaya, setiap hari.', 'Produk pilihan barber untuk menjaga rambut tetap rapi dan mudah ditata di rumah.', 'Jelajahi produk', '', 2],
        ['service', 'Saatnya tampil lebih rapi.', 'Pilih layanan yang pas dan nikmati konsultasi personal bersama barber kami.', 'Pilih layanan', '', 3],
        ['loyalty', 'Kumpulkan 6 stamp, dapatkan haircut gratis.', 'Setiap haircut reguler selesai dan dibayar mendapatkan 1 stamp. Tukarkan 6 stamp dengan 1 haircut reguler gratis.', 'Lihat stamp loyalty', 'assets/uploads/barber-interior.webp', 4],
    ];
    $insertBanner = $pdo->prepare('INSERT IGNORE INTO promo_banners (kind, title, description, button_label, image_url, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($bannerSeeds as $banner) {
        $insertBanner->execute($banner);
    }
    $pdo->prepare("UPDATE promo_banners SET title = ?, description = ?, button_label = ? WHERE kind = 'loyalty' AND title = ?")
        ->execute(['Kumpulkan 6 stamp, dapatkan haircut gratis.', 'Setiap haircut reguler selesai dan dibayar mendapatkan 1 stamp. Tukarkan 6 stamp dengan 1 haircut reguler gratis.', 'Lihat stamp loyalty', '10 kali datang, hadiah spesial menanti.']);

    $orderColumns = array_column($pdo->query('SHOW COLUMNS FROM orders')->fetchAll(), 'Field');
    $orderMigrations = [
        'subtotal' => "ALTER TABLE orders ADD subtotal INT UNSIGNED NOT NULL DEFAULT 0 AFTER notes",
        'shipping_cost' => "ALTER TABLE orders ADD shipping_cost INT UNSIGNED NOT NULL DEFAULT 0 AFTER subtotal",
        'payment_method' => "ALTER TABLE orders ADD payment_method VARCHAR(30) NOT NULL DEFAULT 'bank_transfer' AFTER total",
        'shipping_method' => "ALTER TABLE orders ADD shipping_method VARCHAR(30) NOT NULL DEFAULT 'regular' AFTER payment_method",
        'payment_status' => "ALTER TABLE orders ADD payment_status VARCHAR(20) NOT NULL DEFAULT 'pending' AFTER shipping_method",
        'payment_proof' => "ALTER TABLE orders ADD payment_proof VARCHAR(255) NULL DEFAULT NULL AFTER payment_status",
    ];
    foreach ($orderMigrations as $column => $migration) {
        if (!in_array($column, $orderColumns, true)) {
            $pdo->exec($migration);
        }
    }
    $pdo->exec('UPDATE orders SET subtotal = total WHERE subtotal = 0 AND shipping_cost = 0');
    $pdo->exec("UPDATE orders SET payment_status = 'paid' WHERE status IN ('paid', 'shipped', 'completed') AND payment_status = 'pending'");
    ensure_promo_member_schema($pdo);
    apply_promo_member_backfill($pdo);

    $admin = $pdo->prepare("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
    $admin->execute();
    if (!$admin->fetchColumn()) {
        $insert = $pdo->prepare('INSERT INTO users (name, email, phone, password, role, is_active) VALUES (?, ?, ?, ?, ?, 1)');
        $insert->execute(['DF Barbershop Admin', 'admin@dfbarber.local', '-', password_hash('Admin123!', PASSWORD_DEFAULT), 'admin']);
    }

    return $pdo;
}