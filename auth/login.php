<?php
require __DIR__ . '/../app/bootstrap.php';
if (current_user()) {
    redirect(current_user()['role'] === 'admin' ? '/admin/dashboard.php' : '/index.php');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($_POST['password'] ?? '', $user['password'])) {
        $error = 'Email atau kata sandi tidak cocok.';
    } elseif (!(int) $user['is_active']) {
        $error = 'Akun ini dinonaktifkan. Hubungi admin untuk bantuan.';
    } elseif ($user['role'] !== 'customer') {
        $error = 'Halaman ini hanya untuk akun pelanggan. Silakan masuk melalui halaman admin.';
    } else {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'phone' => $user['phone'], 'role' => $user['role']];
        redirect($user['role'] === 'admin' ? '/admin/dashboard.php' : '/index.php');
    }
}
page_header('Masuk');
?>
<section class="customer-auth">
    <div class="customer-auth__card">
        <a class="customer-auth__brand" href="<?= e(app_url('/index.php')) ?>">
            <img src="<?= e(app_url('/assets/logo-df.webp')) ?>" alt="DF Barbershop">
        </a>
        <span class="customer-auth__eyebrow">Selamat datang kembali</span>
        <h1>Masuk ke akunmu.</h1>
        <p class="customer-auth__intro">Atur booking dan pesananmu dari satu tempat.</p>

        <?php if ($error): ?>
            <div class="customer-auth__message customer-auth__message--error" role="alert">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form class="customer-auth__form" method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>">
            </div>
            <div class="field">
                <label for="password">Kata sandi</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">
            </div>
            <button type="submit">Masuk</button>
        </form>

        <p class="customer-auth__note">Belum punya akun? <a href="<?= e(app_url('/auth/register.php')) ?>">Daftar di sini</a></p>
        <p class="customer-auth__admin">Administrator? <a href="<?= e(app_url('/admin/login.php')) ?>">Masuk melalui halaman admin</a></p>
    </div>
</section>
<?php page_footer(); ?>