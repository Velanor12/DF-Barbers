<?php
require __DIR__ . '/../app/bootstrap.php';
if (current_user()) {
    redirect(current_user()['role'] === 'admin' ? '/admin/dashboard.php' : '/index.php');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($phone) < 8 || strlen($password) < 8) {
        $error = 'Isi nama, email, nomor telepon yang valid, dan kata sandi minimal 8 karakter.';
    } else {
        try {
            $stmt = db()->prepare("INSERT INTO users (name, email, phone, password, role) VALUES (?, ?, ?, ?, 'customer')");
            $stmt->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
            flash('Pendaftaran berhasil. Silakan masuk menggunakan email dan kata sandi yang baru Anda daftarkan.');
            redirect('/auth/login.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $error = 'Email tersebut sudah terdaftar.';
            } else {
                throw $exception;
            }
        }
    }
}
page_header('Daftar');
?>
<section class="customer-auth customer-auth--register">
    <div class="customer-auth__card">
        <a class="customer-auth__brand" href="<?= e(app_url('/index.php')) ?>">
            <img src="<?= e(app_url('/assets/logo-df.webp')) ?>" alt="DF Barbershop">
        </a>
        <span class="customer-auth__eyebrow">Gabung bersama kami</span>
        <h1>Buat akun pelanggan.</h1>
        <p class="customer-auth__intro">Booking kursi dan pesan barber essentials dengan mudah.</p>

        <?php if ($error): ?>
            <div class="customer-auth__message customer-auth__message--error" role="alert">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form class="customer-auth__form" method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label for="name">Nama lengkap</label>
                <input id="name" name="name" required autocomplete="name" value="<?= e($_POST['name'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="phone">Nomor telepon</label>
                <input id="phone" name="phone" type="tel" required autocomplete="tel" value="<?= e($_POST['phone'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="password">Kata sandi (minimal 8 karakter)</label>
                <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
            </div>
            <button type="submit">Buat akun</button>
        </form>

        <p class="customer-auth__note">Sudah punya akun? <a href="<?= e(app_url('/auth/login.php')) ?>">Masuk</a></p>
    </div>
</section>
<?php page_footer(); ?>