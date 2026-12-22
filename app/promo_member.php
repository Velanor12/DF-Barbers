<?php
declare(strict_types=1);

const MEMBERSHIP_PPN_RATE = 11;

function ensure_promo_member_schema(PDO $pdo): void
{
    $columns = [
        'users' => [
            'birth_date' => 'DATE NULL',
        ],
        'orders' => [
            'discount_amount' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'promotion_code' => 'VARCHAR(50) NULL',
            'promotion_id' => 'INT UNSIGNED NULL',
            'discount_source' => "VARCHAR(20) NOT NULL DEFAULT 'none'",
            'membership_id' => 'INT UNSIGNED NULL',
        ],
        'bookings' => [
            'payment_status' => "VARCHAR(20) NOT NULL DEFAULT 'pending'",
            'payment_method' => "VARCHAR(30) NOT NULL DEFAULT 'bank_transfer'",
            'payment_proof' => 'VARCHAR(255) NULL',
            'price_paid' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'discount_amount' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'promotion_code' => 'VARCHAR(50) NULL',
            'membership_id' => 'INT UNSIGNED NULL',
            'reward_redeemed' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'membership_benefit' => "VARCHAR(20) NOT NULL DEFAULT ''",
        ],
    ];
    foreach ($columns as $table => $tableColumns) {
        $existing = array_column($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(), 'Field');
        foreach ($tableColumns as $column => $definition) {
            if (!in_array($column, $existing, true)) {
                $pdo->exec("ALTER TABLE `{$table}` ADD `{$column}` {$definition}");
            }
        }
    }

    $definitions = [
        "CREATE TABLE IF NOT EXISTS app_migrations (
            migration_key VARCHAR(100) PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS promotions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            name VARCHAR(150) NOT NULL,
            description TEXT NOT NULL,
            discount_type VARCHAR(10) NOT NULL,
            discount_value INT UNSIGNED NOT NULL,
            code VARCHAR(50) NULL UNIQUE,
            min_transaction INT UNSIGNED NOT NULL DEFAULT 0,
            quota INT UNSIGNED NULL,
            used_count INT UNSIGNED NOT NULL DEFAULT 0,
            starts_at DATETIME NOT NULL,
            ends_at DATETIME NOT NULL,
            members_only TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX promotions_active_period (is_active, starts_at, ends_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS promotion_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            promotion_id INT UNSIGNED NOT NULL,
            item_type VARCHAR(10) NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            UNIQUE KEY promotion_item_unique (promotion_id, item_type, item_id),
            CONSTRAINT promotion_items_promotion_fk FOREIGN KEY (promotion_id) REFERENCES promotions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS bundles (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            description TEXT NOT NULL,
            image_url VARCHAR(2048) NOT NULL DEFAULT '',
            regular_price INT UNSIGNED NOT NULL,
            bundle_price INT UNSIGNED NOT NULL,
            minimum_member_rank TINYINT UNSIGNED NOT NULL DEFAULT 0,
            starts_at DATETIME NOT NULL,
            ends_at DATETIME NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX bundles_active_period (is_active, starts_at, ends_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS bundle_items (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            bundle_id INT UNSIGNED NOT NULL,
            item_type VARCHAR(10) NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            INDEX bundle_items_parent (bundle_id),
            CONSTRAINT bundle_items_bundle_fk FOREIGN KEY (bundle_id) REFERENCES bundles(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS order_lines (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            item_type VARCHAR(20) NOT NULL,
            item_id INT UNSIGNED NULL,
            item_name VARCHAR(150) NOT NULL,
            unit_price INT UNSIGNED NOT NULL,
            quantity SMALLINT UNSIGNED NOT NULL,
            INDEX order_lines_order (order_id),
            CONSTRAINT order_lines_order_fk FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS promotion_redemptions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            promotion_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            order_id INT UNSIGNED NULL UNIQUE,
            booking_id INT UNSIGNED NULL UNIQUE,
            discount_amount INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT promotion_redemptions_promotion_fk FOREIGN KEY (promotion_id) REFERENCES promotions(id),
            CONSTRAINT promotion_redemptions_user_fk FOREIGN KEY (user_id) REFERENCES users(id),
            INDEX promotion_redemptions_user (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS loyalty_programs (
            id TINYINT UNSIGNED PRIMARY KEY,
            stamp_goal TINYINT UNSIGNED NOT NULL DEFAULT 6,
            eligible_service_id INT UNSIGNED NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS loyalty_stamps (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED NULL,
            event_type VARCHAR(20) NOT NULL,
            amount SMALLINT NOT NULL,
            description VARCHAR(190) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY loyalty_booking_event (booking_id, event_type),
            INDEX loyalty_user_history (user_id, created_at),
            CONSTRAINT loyalty_stamps_user_fk FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS membership_packages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            description VARCHAR(500) NOT NULL,
            price INT UNSIGNED NOT NULL,
            haircut_credits TINYINT UNSIGNED NOT NULL,
            product_discount TINYINT UNSIGNED NOT NULL DEFAULT 0,
            priority_booking TINYINT(1) NOT NULL DEFAULT 0,
            birthday_voucher_amount INT UNSIGNED NOT NULL DEFAULT 0,
            monthly_addon_service_id INT UNSIGNED NULL,
            benefits TEXT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS customer_memberships (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            package_id INT UNSIGNED NOT NULL,
            package_name VARCHAR(50) NOT NULL,
            base_price INT UNSIGNED NOT NULL DEFAULT 0,
            tax_amount INT UNSIGNED NOT NULL DEFAULT 0,
            price_paid INT UNSIGNED NOT NULL,
            credits_total TINYINT UNSIGNED NOT NULL,
            credits_remaining TINYINT UNSIGNED NOT NULL,
            product_discount TINYINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            payment_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            payment_method VARCHAR(30) NOT NULL DEFAULT 'bank_transfer',
            payment_proof VARCHAR(255) NULL,
            approval_notified_at DATETIME NULL,
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX customer_memberships_user (user_id, status, ends_at),
            CONSTRAINT customer_memberships_user_fk FOREIGN KEY (user_id) REFERENCES users(id),
            CONSTRAINT customer_memberships_package_fk FOREIGN KEY (package_id) REFERENCES membership_packages(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS membership_credit_usage (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            membership_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED NOT NULL UNIQUE,
            status VARCHAR(20) NOT NULL DEFAULT 'used',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            refunded_at DATETIME NULL,
            CONSTRAINT membership_credit_usage_membership_fk FOREIGN KEY (membership_id) REFERENCES customer_memberships(id),
            CONSTRAINT membership_credit_usage_booking_fk FOREIGN KEY (booking_id) REFERENCES bookings(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS membership_addon_usage (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            membership_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED NOT NULL UNIQUE,
            usage_period CHAR(7) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'used',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            refunded_at DATETIME NULL,
            INDEX membership_addon_month (membership_id, usage_period, status),
            CONSTRAINT membership_addon_membership_fk FOREIGN KEY (membership_id) REFERENCES customer_memberships(id),
            CONSTRAINT membership_addon_booking_fk FOREIGN KEY (booking_id) REFERENCES bookings(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS birthday_vouchers (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            membership_id INT UNSIGNED NOT NULL,
            promotion_id INT UNSIGNED NOT NULL UNIQUE,
            voucher_year SMALLINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY birthday_voucher_year (user_id, voucher_year),
            CONSTRAINT birthday_vouchers_user_fk FOREIGN KEY (user_id) REFERENCES users(id),
            CONSTRAINT birthday_vouchers_membership_fk FOREIGN KEY (membership_id) REFERENCES customer_memberships(id),
            CONSTRAINT birthday_vouchers_promotion_fk FOREIGN KEY (promotion_id) REFERENCES promotions(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($definitions as $definition) {
        $pdo->exec($definition);
    }
    $membershipColumns = array_column($pdo->query("SHOW COLUMNS FROM customer_memberships")->fetchAll(), 'Field');
    foreach ([
        'base_price' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'tax_amount' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'payment_proof' => 'VARCHAR(255) NULL',
        'approval_notified_at' => 'DATETIME NULL',
    ] as $column => $definition) {
        if (!in_array($column, $membershipColumns, true)) {
            $pdo->exec("ALTER TABLE customer_memberships ADD `{$column}` {$definition}");
        }
    }
    $bundleColumns = array_column($pdo->query("SHOW COLUMNS FROM bundles")->fetchAll(), 'Field');
    if (!in_array('minimum_member_rank', $bundleColumns, true)) {
        $pdo->exec('ALTER TABLE bundles ADD minimum_member_rank TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER bundle_price');
    }
    $packageColumns = array_column($pdo->query("SHOW COLUMNS FROM membership_packages")->fetchAll(), 'Field');
    if (!in_array('priority_booking', $packageColumns, true)) {
        $pdo->exec('ALTER TABLE membership_packages ADD priority_booking TINYINT(1) NOT NULL DEFAULT 0 AFTER product_discount');
    }
    if (!in_array('birthday_voucher_amount', $packageColumns, true)) {
        $pdo->exec('ALTER TABLE membership_packages ADD birthday_voucher_amount INT UNSIGNED NOT NULL DEFAULT 0 AFTER priority_booking');
    }
    if (!in_array('monthly_addon_service_id', $packageColumns, true)) {
        $pdo->exec('ALTER TABLE membership_packages ADD monthly_addon_service_id INT UNSIGNED NULL AFTER birthday_voucher_amount');
    }
    $promotionColumns = array_column($pdo->query("SHOW COLUMNS FROM promotions")->fetchAll(), 'Field');
    if (!in_array('user_id', $promotionColumns, true)) {
        $pdo->exec('ALTER TABLE promotions ADD user_id INT UNSIGNED NULL AFTER id');
    }

    $regularService = $pdo->prepare('SELECT id FROM services WHERE name = ? ORDER BY id LIMIT 1');
    $regularService->execute(['Classic Haircut']);
    $serviceId = $regularService->fetchColumn();
    $program = $pdo->prepare('INSERT IGNORE INTO loyalty_programs (id, stamp_goal, eligible_service_id, is_active) VALUES (1, 6, ?, 1)');
    $program->execute([$serviceId ?: null]);

    $packages = [
        ['Silver', '2 kredit haircut reguler per bulan.', 69000, 2, 5, 0, 0, null, "2 kredit haircut reguler\nDiskon produk 5%\nPromo khusus member", 1],
        ['Gold', '4 kredit haircut reguler per bulan.', 129000, 4, 8, 1, 20000, null, "4 kredit haircut reguler\nDiskon produk 8%\nPrioritas booking\nVoucher ulang tahun\nAkses promo bundling tertentu", 2],
        ['Platinum', '6 kredit haircut reguler per bulan.', 189000, 6, 10, 1, 0, null, "6 kredit haircut reguler\nDiskon produk 10%\nPrioritas booking\n1 layanan add-on sederhana gratis per bulan\nPromo eksklusif", 3],
    ];
    $insertPackage = $pdo->prepare('INSERT IGNORE INTO membership_packages (name, description, price, haircut_credits, product_discount, priority_booking, birthday_voucher_amount, monthly_addon_service_id, benefits, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($packages as $package) {
        $insertPackage->execute($package);
    }
    $initializeBenefits = $pdo->prepare("INSERT IGNORE INTO app_migrations (migration_key) VALUES ('promo_member_benefits_20261020')");
    $initializeBenefits->execute();
    if ($initializeBenefits->rowCount() === 1) {
        $pdo->exec("UPDATE membership_packages SET birthday_voucher_amount = 20000 WHERE name = 'Gold' AND birthday_voucher_amount = 0");
    }
}

function apply_promo_member_backfill(PDO $pdo): void
{
    $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare("INSERT IGNORE INTO app_migrations (migration_key) VALUES ('promo_member_20261018')");
        $insert->execute();
        if ($insert->rowCount() === 0) {
            $pdo->commit();
            return;
        }
        $pdo->exec("UPDATE bookings b JOIN services s ON s.id = b.service_id
            SET b.price_paid = s.price
            WHERE b.price_paid = 0 AND b.discount_amount = 0 AND b.membership_id IS NULL AND b.reward_redeemed = 0");
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function active_membership(PDO $pdo, int $userId, bool $lock = false): ?array
{
    $sql = "SELECT cm.*, mp.sort_order AS package_sort_order, mp.birthday_voucher_amount, mp.monthly_addon_service_id FROM customer_memberships cm
        JOIN membership_packages mp ON mp.id = cm.package_id
        WHERE cm.user_id = ? AND cm.status = 'active' AND cm.payment_status = 'paid'
            AND cm.starts_at <= NOW() AND cm.ends_at > NOW()
        ORDER BY cm.ends_at DESC, cm.id DESC LIMIT 1";
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $statement = $pdo->prepare($sql);
    $statement->execute([$userId]);
    return $statement->fetch() ?: null;
}

function promotion_for_checkout(PDO $pdo, string $code, int $userId, array $items, int $subtotal, bool $lock = false, ?int $promotionId = null): array
{
    $empty = ['promotion' => null, 'discount' => 0, 'error' => ''];
    $code = strtoupper(trim($code));
    if ($code === '' && $promotionId === null) {
        $automatic = $pdo->query("SELECT id FROM promotions WHERE code IS NULL AND is_active = 1 AND starts_at <= NOW() AND ends_at >= NOW() ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($automatic as $automaticId) {
            $candidate = promotion_for_checkout($pdo, '', $userId, $items, $subtotal, $lock, (int) $automaticId);
            if ($candidate['discount'] > 0) {
                return $candidate;
            }
        }
        return $empty;
    }
    $sql = $promotionId !== null
        ? 'SELECT * FROM promotions WHERE id = ? LIMIT 1'
        : 'SELECT * FROM promotions WHERE UPPER(code) = ? AND code IS NOT NULL LIMIT 1';
    $statement = $pdo->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
    $statement->execute([$promotionId ?? $code]);
    $promotion = $statement->fetch();
    if (!$promotion || !(int) $promotion['is_active']) {
        $empty['error'] = $promotionId === null ? 'Kode promo tidak ditemukan atau sedang nonaktif.' : '';
        return $empty;
    }
    if (!empty($promotion['user_id']) && (int) $promotion['user_id'] !== $userId) {
        $empty['error'] = 'Voucher ini hanya berlaku untuk pelanggan yang menerimanya.';
        return $empty;
    }
    $now = date('Y-m-d H:i:s');
    if ($promotion['starts_at'] > $now || $promotion['ends_at'] < $now) {
        $empty['error'] = 'Periode promo belum dimulai atau sudah berakhir.';
        return $empty;
    }
    if ($promotion['quota'] !== null && (int) $promotion['used_count'] >= (int) $promotion['quota']) {
        $empty['error'] = 'Kuota promo sudah habis.';
        return $empty;
    }
    if ($promotion['members_only'] && !active_membership($pdo, $userId, $lock)) {
        $empty['error'] = 'Promo ini hanya berlaku untuk member aktif.';
        return $empty;
    }
    if ($subtotal < (int) $promotion['min_transaction']) {
        $empty['error'] = 'Minimum transaksi promo belum terpenuhi.';
        return $empty;
    }
    $itemQuery = $pdo->prepare('SELECT item_type, item_id FROM promotion_items WHERE promotion_id = ?');
    $itemQuery->execute([$promotion['id']]);
    $rules = $itemQuery->fetchAll();
    $eligible = 0;
    foreach ($items as $item) {
        $matches = !$rules;
        foreach ($rules as $rule) {
            if ($item['type'] === $rule['item_type'] && (int) $item['id'] === (int) $rule['item_id']) {
                $matches = true;
                break;
            }
        }
        if ($matches) {
            $eligible += (int) $item['amount'];
        }
    }
    if ($eligible < 1) {
        $empty['error'] = 'Item di keranjang tidak termasuk promo ini.';
        return $empty;
    }
    $discount = $promotion['discount_type'] === 'percent'
        ? (int) floor($eligible * min(100, (int) $promotion['discount_value']) / 100)
        : min($eligible, (int) $promotion['discount_value']);
    if ($discount < 1) {
        $empty['error'] = 'Nilai promo tidak menghasilkan potongan untuk transaksi ini.';
        return $empty;
    }
    return ['promotion' => $promotion, 'discount' => min($discount, $subtotal), 'error' => ''];
}

function reserve_promotion(PDO $pdo, array $promotion, int $userId, int $discount, string $column, int $referenceId): void
{
    if (!in_array($column, ['order_id', 'booking_id'], true)) {
        throw new InvalidArgumentException('Jenis referensi promo tidak valid.');
    }
    $update = $pdo->prepare('UPDATE promotions SET used_count = used_count + 1 WHERE id = ? AND is_active = 1 AND (quota IS NULL OR used_count < quota) AND starts_at <= NOW() AND ends_at >= NOW()');
    $update->execute([$promotion['id']]);
    if ($update->rowCount() !== 1) {
        throw new RuntimeException('Kuota atau periode promo baru saja berubah. Coba lagi.');
    }
    $insert = $pdo->prepare("INSERT INTO promotion_redemptions (promotion_id, user_id, {$column}, discount_amount) VALUES (?, ?, ?, ?)");
    $insert->execute([$promotion['id'], $userId, $referenceId, $discount]);
}

function release_promotion(PDO $pdo, string $column, int $referenceId): void
{
    if (!in_array($column, ['order_id', 'booking_id'], true)) {
        throw new InvalidArgumentException('Jenis referensi promo tidak valid.');
    }
    $query = $pdo->prepare("SELECT id, promotion_id FROM promotion_redemptions WHERE {$column} = ? FOR UPDATE");
    $query->execute([$referenceId]);
    $redemption = $query->fetch();
    if ($redemption) {
        $pdo->prepare('DELETE FROM promotion_redemptions WHERE id = ?')->execute([$redemption['id']]);
        $pdo->prepare('UPDATE promotions SET used_count = GREATEST(used_count - 1, 0) WHERE id = ?')->execute([$redemption['promotion_id']]);
    }
}

function award_booking_stamp(PDO $pdo, int $bookingId): void
{
    $query = $pdo->prepare("SELECT b.user_id, b.service_id FROM bookings b WHERE b.id = ? AND b.status = 'completed' AND b.payment_status = 'paid' AND b.reward_redeemed = 0");
    $query->execute([$bookingId]);
    $booking = $query->fetch();
    $program = $pdo->query('SELECT eligible_service_id, is_active FROM loyalty_programs WHERE id = 1')->fetch();
    if (!$booking || !$program || !(int) $program['is_active'] || !$program['eligible_service_id'] || (int) $booking['service_id'] !== (int) $program['eligible_service_id']) {
        return;
    }
    $insert = $pdo->prepare("INSERT IGNORE INTO loyalty_stamps (user_id, booking_id, event_type, amount, description) VALUES (?, ?, 'earned', 1, 'Haircut reguler selesai dan dibayar')");
    $insert->execute([$booking['user_id'], $bookingId]);
}

function loyalty_balance(PDO $pdo, int $userId): int
{
    $statement = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM loyalty_stamps WHERE user_id = ?');
    $statement->execute([$userId]);
    return max(0, (int) $statement->fetchColumn());
}

function refund_membership_credit(PDO $pdo, int $bookingId): void
{
    $query = $pdo->prepare("SELECT mcu.id, mcu.membership_id FROM membership_credit_usage mcu WHERE mcu.booking_id = ? AND mcu.status = 'used' FOR UPDATE");
    $query->execute([$bookingId]);
    $usage = $query->fetch();
    if ($usage) {
        $pdo->prepare("UPDATE membership_credit_usage SET status = 'refunded', refunded_at = NOW() WHERE id = ?")->execute([$usage['id']]);
        $pdo->prepare("UPDATE customer_memberships SET credits_remaining = LEAST(credits_total, credits_remaining + 1) WHERE id = ?")->execute([$usage['membership_id']]);
    }
}

function refund_membership_addon(PDO $pdo, int $bookingId): void
{
    $query = $pdo->prepare("SELECT id FROM membership_addon_usage WHERE booking_id = ? AND status = 'used' FOR UPDATE");
    $query->execute([$bookingId]);
    $usageId = $query->fetchColumn();
    if ($usageId) {
        $pdo->prepare("UPDATE membership_addon_usage SET status = 'refunded', refunded_at = NOW() WHERE id = ?")->execute([$usageId]);
    }
}

function claim_birthday_voucher(PDO $pdo, int $userId): string
{
    $pdo->beginTransaction();
    try {
        $userQuery = $pdo->prepare('SELECT birth_date FROM users WHERE id = ? AND role = \'customer\' FOR UPDATE');
        $userQuery->execute([$userId]);
        $birthDate = $userQuery->fetchColumn();
        if (!$birthDate || date('m', strtotime((string) $birthDate)) !== date('m')) {
            throw new RuntimeException('Voucher ulang tahun hanya dapat diklaim pada bulan ulang tahun setelah tanggal lahir diisi di profil.');
        }
        $membership = active_membership($pdo, $userId, true);
        if (!$membership || (int) $membership['package_sort_order'] !== 2 || (int) $membership['birthday_voucher_amount'] < 1) {
            throw new RuntimeException('Voucher ulang tahun hanya tersedia untuk member Gold aktif.');
        }
        $year = (int) date('Y');
        $existing = $pdo->prepare("SELECT p.code FROM birthday_vouchers bv JOIN promotions p ON p.id = bv.promotion_id WHERE bv.user_id = ? AND bv.voucher_year = ? FOR UPDATE");
        $existing->execute([$userId, $year]);
        $code = $existing->fetchColumn();
        if ($code !== false) {
            $pdo->commit();
            return (string) $code;
        }
        $birthdayMonth = date('m', strtotime((string) $birthDate));
        $startsAt = $year . '-' . $birthdayMonth . '-01 00:00:00';
        $endsAt = (new DateTimeImmutable($startsAt))->modify('last day of this month')->setTime(23, 59, 59)->format('Y-m-d H:i:s');
        $code = 'BDAY-' . $userId . '-' . $year . '-' . strtoupper(bin2hex(random_bytes(3)));
        $insertPromo = $pdo->prepare("INSERT INTO promotions (user_id, name, description, discount_type, discount_value, code, min_transaction, quota, starts_at, ends_at, members_only, is_active) VALUES (?, 'Voucher ulang tahun Gold', 'Voucher ulang tahun khusus member Gold.', 'fixed', ?, ?, 0, 1, ?, ?, 1, 1)");
        $insertPromo->execute([$userId, $membership['birthday_voucher_amount'], $code, $startsAt, $endsAt]);
        $promotionId = (int) $pdo->lastInsertId();
        $insertVoucher = $pdo->prepare('INSERT INTO birthday_vouchers (user_id, membership_id, promotion_id, voucher_year) VALUES (?, ?, ?, ?)');
        $insertVoucher->execute([$userId, $membership['id'], $promotionId, $year]);
        $pdo->commit();
        return $code;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function refund_booking_reward(PDO $pdo, int $bookingId, int $userId): void
{
    $query = $pdo->prepare('SELECT reward_redeemed FROM bookings WHERE id = ? AND user_id = ? FOR UPDATE');
    $query->execute([$bookingId, $userId]);
    if ((int) $query->fetchColumn() !== 1) {
        return;
    }
    $program = $pdo->query('SELECT stamp_goal FROM loyalty_programs WHERE id = 1')->fetchColumn();
    $exists = $pdo->prepare("SELECT id FROM loyalty_stamps WHERE booking_id = ? AND event_type = 'reward_refunded' LIMIT 1");
    $exists->execute([$bookingId]);
    if ($exists->fetchColumn()) {
        return;
    }
    $insert = $pdo->prepare("INSERT INTO loyalty_stamps (user_id, booking_id, event_type, amount, description) VALUES (?, ?, 'reward_refunded', ?, 'Reward dikembalikan karena booking dibatalkan')");
    $insert->execute([$userId, $bookingId, max(1, (int) $program)]);
}
