<?php
require __DIR__ . '/../app/bootstrap.php';
$admin = require_admin();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = db()->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->execute([$admin['id']]);
    if (!password_verify($_POST['current_password'] ?? '', $stmt->fetchColumn())) {
        $error = 'Kata sandi saat ini tidak sesuai.';
    } elseif (strlen($_POST['new_password'] ?? '') < 8) {
        $error = 'Kata sandi baru minimal 8 karakter.';
    } elseif (($_POST['new_password'] ?? '') !== ($_POST['confirm_password'] ?? '')) {
        $error = 'Konfirmasi kata sandi baru tidak sama.';
    } else {
        $update = db()->prepare('UPDATE users SET password = ? WHERE id = ?');
        $update->execute([password_hash($_POST['new_password'], PASSWORD_DEFAULT), $admin['id']]);
        flash('Kata sandi admin berhasil diganti.');
        redirect('/admin/password.php');
    }
}
page_header('Ganti password admin');
?>
<section class="container dashboard-wrap"><div class="dashboard-head"><div><span class="eyebrow">Keamanan akun</span><h1>Ganti kata sandi.</h1></div></div><section class="panel" style="max-width:600px"><h2>Kata sandi admin</h2><?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?><form class="form-stack" method="post"><?= csrf_field() ?><div class="field"><label for="current_password">Kata sandi saat ini</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password"></div><div class="field"><label for="new_password">Kata sandi baru (minimal 8 karakter)</label><input id="new_password" name="new_password" type="password" minlength="8" required autocomplete="new-password"></div><div class="field"><label for="confirm_password">Ulangi kata sandi baru</label><input id="confirm_password" name="confirm_password" type="password" minlength="8" required autocomplete="new-password"></div><button type="submit">Simpan kata sandi</button></form></section></section>
<?php page_footer(); ?>