<?php
/* One-time first-run setup: creates the first Head Supervisor/Admin account.
 * Only available while the users table is empty; unavailable forever after that. */
require __DIR__ . '/includes/app.php';

$count = user_count();
if ($count === null) exit(error_page('Database not ready', 'The database tables were not found. Import database/schema.sql in phpMyAdmin, then reload this page.'));
if ($count > 0) { flash('info', 'Setup is already complete. Please sign in.'); redirect('login.php'); }

$errors = [];
$username = ''; $fullName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string)($_POST['username'] ?? ''));
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $pw = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');

    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) $errors[] = 'Username must be 3 to 50 characters: letters, numbers, dot, dash or underscore.';
    if ($fullName === '' || mb_strlen($fullName) > 120) $errors[] = 'Enter your full name (up to 120 characters).';
    $errors = array_merge($errors, password_problems($pw));
    if ($pw !== $confirm) $errors[] = 'The password and confirmation do not match.';

    if (!$errors) {
        // A named lock makes "check that no account exists, then create one" atomic across simultaneous requests.
        $got = (int)q("SELECT GET_LOCK('ojt_dtr_setup', 10)")->fetchColumn();
        if ($got !== 1) {
            $errors[] = 'Setup is busy. Please try again in a moment.';
        } else {
            try {
                if (user_count() !== 0) { flash('info', 'Setup is already complete. Please sign in.'); redirect('login.php'); }
                q('INSERT INTO users (username, full_name, role, password_hash, must_change_password, is_active, created_at, updated_at) VALUES (?,?,"admin",?,0,1,?,?)',
                  [$username, $fullName, password_hash($pw, PASSWORD_DEFAULT), now(), now()]);
                $newId = (int)db()->lastInsertId();
                log_activity($newId, 'setup_admin_created', "First admin account '$username' created through the setup page");
            } finally {
                q("SELECT RELEASE_LOCK('ojt_dtr_setup')");
            }
            flash('success', 'The administrator account was created. Sign in to continue.');
            redirect('login.php');
        }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>First-time setup | OJT DTR</title>
<link rel="stylesheet" href="assets/vendor/bootstrap/css/bootstrap.min.css"><link rel="stylesheet" href="assets/css/app.css"></head>
<body class="auth-body"><main class="auth-card">
<h1 class="h4 mb-1">First-time setup</h1>
<p class="text-secondary mb-4">No accounts exist yet. Create the Head Supervisor/Admin account. This page disappears once the account is created.</p>
<?php if ($errors): ?><div class="alert alert-danger" role="alert"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" autocomplete="off" novalidate>
  <?= csrf_field() ?>
  <div class="mb-3"><label class="form-label required" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" maxlength="120" value="<?= e($fullName) ?>" required autofocus></div>
  <div class="mb-3"><label class="form-label required" for="username">Username</label><input class="form-control" id="username" name="username" maxlength="50" value="<?= e($username) ?>" required autocomplete="username"></div>
  <div class="mb-3"><label class="form-label required" for="password">Password</label><input class="form-control" type="password" id="password" name="password" required autocomplete="new-password" aria-describedby="pwhelp"><div id="pwhelp" class="form-text">At least 8 characters, with letters and numbers.</div></div>
  <div class="mb-4"><label class="form-label required" for="confirm">Confirm password</label><input class="form-control" type="password" id="confirm" name="confirm" required autocomplete="new-password"></div>
  <button class="btn btn-primary w-100" type="submit">Create administrator account</button>
</form>
</main></body></html>
