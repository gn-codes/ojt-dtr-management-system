<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_login();
$forced = (bool)$user['must_change_password'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $conf = (string)($_POST['confirm'] ?? '');
    if (!password_verify($cur, $user['password_hash'])) $errors[] = 'Your current password is incorrect.';
    $errors = array_merge($errors, password_problems($new));
    if ($new !== $conf) $errors[] = 'The new password and confirmation do not match.';
    if (!$errors && $new === $cur) $errors[] = 'Choose a new password that is different from the current one.';
    if (!$errors) {
        q('UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), now(), $user['id']]);
        session_regenerate_id(true);
        log_activity((int)$user['id'], 'password_changed', 'User changed own password');
        flash('success', 'Your password has been changed.');
        redirect('dashboard.php');
    }
}

render_header('Change password', $user, $forced ? 'You must set a new password before continuing.' : null);
?>
<div class="panel" style="max-width:520px">
  <?php if ($errors): ?><div class="alert alert-danger" role="alert"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label required" for="current">Current password</label><input class="form-control" type="password" id="current" name="current" required autocomplete="current-password"></div>
    <div class="mb-3"><label class="form-label required" for="new">New password</label><input class="form-control" type="password" id="new" name="new" required autocomplete="new-password" aria-describedby="pwhelp"><div id="pwhelp" class="form-text">At least 8 characters, with letters and numbers.</div></div>
    <div class="mb-4"><label class="form-label required" for="confirm">Confirm new password</label><input class="form-control" type="password" id="confirm" name="confirm" required autocomplete="new-password"></div>
    <button class="btn btn-primary" type="submit">Save new password</button>
  </form>
</div>
<?php render_footer();
