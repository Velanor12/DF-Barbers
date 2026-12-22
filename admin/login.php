<?php
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) {
    redirect(
        current_user()['role'] === 'admin'
            ? '/admin/dashboard.php'
            : '/customer/dashboard.php'
    );
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare(
        'SELECT * FROM users WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (
        !$user ||
        !password_verify($password, $user['password'])
    ) {
        $error = 'Email atau kata sandi tidak cocok.';
    } elseif (!(int) $user['is_active']) {
        $error = 'Akun admin tidak aktif.';
    } elseif ($user['role'] !== 'admin') {
        $error = 'Akun ini bukan akun administrator.';
    } else {
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id'    => (int) $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
            'role'  => $user['role']
        ];

        redirect('/admin/dashboard.php');
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#172c4b">
    <title>Login Administrator | DF Barbershop</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(app_url('/assets/admin-login.css')) ?>">
</head>
<body class="admin-login">
    <main class="admin-login__main">
        <section class="admin-login__card" aria-labelledby="admin-login-title">
            <h1 class="admin-login__welcome">Selamat Datang Kembali, Admin!</h1>
            <img
                class="admin-login__logo"
                src="<?= e(app_url('/assets/logo-df.webp')) ?>"
                alt="Logo DF Barbershop"
            >
            <h2 id="admin-login-title">Masuk Kembali ke Akunmu</h2>

            <?php if ($error): ?>
                <div class="admin-login__error" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form class="admin-login__form" method="post">
                <?= csrf_field() ?>

                <div class="admin-login__field">
                    <label for="email">Email</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        required
                        autocomplete="username"
                        value="<?= e($_POST['email'] ?? '') ?>"
                    >
                </div>

                <div class="admin-login__field">
                    <label for="password">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="current-password"
                    >
                </div>

                <button type="submit">Masuk</button>
            </form>

            <a class="admin-login__back" href="<?= e(app_url('/index.php')) ?>">
                Kembali ke website
            </a>
        </section>
    </main>
</body>
</html>
