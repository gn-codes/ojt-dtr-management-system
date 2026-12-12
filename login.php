<?php
require __DIR__ . '/includes/app.php';
$accounts = user_count();
if ($accounts === null) exit(error_page('Database not ready', 'The database tables were not found. Import database/schema.sql in phpMyAdmin, then reload this page.'));
if ($accounts === 0) redirect('setup.php');   // clean install: create the first admin
if (current_user()) redirect('dashboard.php');

$error = null;
$username = '';

function auth_page_start(string $title): void { ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | OJT DTR</title>
<link rel="stylesheet" href="assets/vendor/bootstrap/css/bootstrap.min.css"><link rel="stylesheet" href="assets/css/app.css"></head>
<body class="auth-body"><main class="auth-card">
<?php }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $ip = client_ip();
    $window = date('Y-m-d H:i:s', time() - (int)cfg('lockout_minutes', 15) * 60);
    $max = (int)cfg('max_failed_logins', 5);

    $userFails = (int)q('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND was_successful = 0 AND attempted_at > ?', [$username, $window])->fetchColumn();
    $ipFails = (int)q('SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND was_successful = 0 AND attempted_at > ?', [$ip, $window])->fetchColumn();

    if ($username === '' || $password === '') {
        $error = 'Enter your username and password.';
    } elseif ($userFails >= $max || $ipFails >= $max * 4) {
        $error = 'Too many failed attempts. Please wait ' . (int)cfg('lockout_minutes', 15) . ' minutes and try again.';
        log_activity(null, 'login_locked', 'Locked out: ' . mb_substr($username, 0, 50));
    } else {
        $user = q('SELECT * FROM users WHERE username = ? AND is_active = 1', [$username])->fetch();
        // Always run a verify to keep timing similar for unknown usernames.
        $hash = $user['password_hash'] ?? '$2y$10$W1LM4Ic6CBqGKW7VW1Cfs.FZMsTodEzWb1TGTPKcSEmI617Asltqi';
        $ok = password_verify($password, $hash) && $user;
        q('INSERT INTO login_attempts (username, ip_address, was_successful, attempted_at) VALUES (?,?,?,?)', [mb_substr($username, 0, 50), $ip, $ok ? 1 : 0, now()]);
        if ($ok) {
            session_regenerate_id(true);
            $_SESSION = ['uid' => (int)$user['id'], 'last_activity' => time()];
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $user['id']]);
            q('DELETE FROM login_attempts WHERE username = ? AND was_successful = 0', [$username]);
            log_activity((int)$user['id'], 'login', 'Signed in');
            redirect('dashboard.php');
        }
        log_activity(null, 'login_failed', 'Failed sign-in: ' . mb_substr($username, 0, 50));
        $error = 'Incorrect username or password.';
    }
}
auth_page_start('Sign in');
?>
<h1 class="h4 mb-1">OJT DTR Management System</h1>
<p class="text-secondary mb-4">Sign in to record or review your daily time record.</p>
<?php foreach (flashes() as [$type, $msg]): ?><div class="alert alert-<?= e($type) ?>" role="status"><?= e($msg) ?></div><?php endforeach; ?>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" autocomplete="off" novalidate>
  <?= csrf_field() ?>
  <div class="mb-3"><label class="form-label" for="username">Username</label>
    <input class="form-control" id="username" name="username" maxlength="50" value="<?= e($username) ?>" required autofocus autocomplete="username"></div>
  <div class="mb-4"><label class="form-label" for="password">Password</label>
    <input class="form-control" id="password" type="password" name="password" required autocomplete="current-password"></div>
  <button class="btn btn-primary w-100" type="submit">Sign in</button>
</form>
<p class="small text-secondary mt-3 mb-0">Forgot your password? Ask the Head Supervisor/Admin to reset it.</p>
</main></body></html>
