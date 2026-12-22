<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
if ($user['role'] === 'admin') redirect('/admin/dashboard.php');
$profileQuery = db()->prepare('SELECT birth_date FROM users WHERE id = ?');
$profileQuery->execute([$user['id']]);
$birthDate = $profileQuery->fetchColumn() ?: '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'profile') {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $birthDateInput = trim($_POST['birth_date'] ?? '');
        $birthDateParsed = $birthDateInput === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $birthDateInput);
        $birthDateErrors = DateTimeImmutable::getLastErrors();
        $birthDateValid = $birthDateInput === '' || ($birthDateParsed
            && $birthDateParsed->format('Y-m-d') === $birthDateInput
            && (!$birthDateErrors || (!$birthDateErrors['warning_count'] && !$birthDateErrors['error_count']))
            && $birthDateInput <= date('Y-m-d'));
        if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($phone) < 8 || !$birthDateValid) {
            $error = 'Periksa nama, email, nomor telepon, dan tanggal lahir.';
        } else {
            try {
                $stmt = db()->prepare('UPDATE users SET name = ?, email = ?, phone = ?, birth_date = ? WHERE id = ?');
                $stmt->execute([$name, $email, $phone, $birthDateInput !== '' ? $birthDateInput : null, $user['id']]);
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                $_SESSION['user']['phone'] = $phone;
                $birthDate = $birthDateInput;
                flash('Profil berhasil diperbarui.');
                redirect('/customer/profile.php');
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') $error = 'Email tersebut sudah digunakan akun lain.';
                else throw $exception;
            }
        }
    } elseif ($action === 'password') {
        $stmt = db()->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        if (!password_verify($_POST['current_password'] ?? '', $stmt->fetchColumn())) {
            $error = 'Kata sandi saat ini tidak sesuai.';
        } elseif (strlen($_POST['new_password'] ?? '') < 8) {
            $error = 'Kata sandi baru minimal 8 karakter.';
        } elseif (($_POST['new_password'] ?? '') !== ($_POST['confirm_password'] ?? '')) {
            $error = 'Konfirmasi kata sandi baru tidak sama.';
        } else {
            $update = db()->prepare('UPDATE users SET password = ? WHERE id = ?');
            $update->execute([password_hash($_POST['new_password'], PASSWORD_DEFAULT), $user['id']]);
            flash('Kata sandi berhasil diganti.');
            redirect('/customer/profile.php');
        }
    }
}
page_header('Profil saya');
?>
<section class="container dashboard-wrap"><div class="dashboard-head"><div><span class="eyebrow">Pengaturan akun</span><h1>Profil saya.</h1></div></div><?php customer_nav('profile'); ?><?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?><div class="two-col"><section class="panel"><h2>Data pelanggan</h2><form class="form-stack" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="profile"><div class="field"><label for="name">Nama lengkap</label><input id="name" name="name" required value="<?= e($_POST['name'] ?? $user['name']) ?>"></div><div class="field"><label for="email">Email</label><input id="email" name="email" type="email" required value="<?= e($_POST['email'] ?? $user['email']) ?>"></div><div class="field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" type="tel" required value="<?= e($_POST['phone'] ?? $user['phone']) ?>"></div><div class="field"><label for="birth_date">Tanggal lahir (untuk voucher ulang tahun Gold)</label><input id="birth_date" name="birth_date" type="date" max="<?= date('Y-m-d') ?>" value="<?= e($_POST['birth_date'] ?? $birthDate) ?>"><small>Opsional. Voucher ulang tahun tersedia selama bulan kelahiran saat membership Gold aktif.</small></div><button type="submit">Simpan profil</button></form></section><section class="panel"><h2>Ganti kata sandi</h2><form class="form-stack" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password"><div class="field"><label for="current_password">Kata sandi saat ini</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password"></div><div class="field"><label for="new_password">Kata sandi baru</label><input id="new_password" name="new_password" type="password" minlength="8" required autocomplete="new-password"></div><div class="field"><label for="confirm_password">Ulangi kata sandi baru</label><input id="confirm_password" name="confirm_password" type="password" minlength="8" required autocomplete="new-password"></div><button class="button-dark" type="submit">Ganti kata sandi</button></form></section></div></section>
<?php page_footer(); ?>