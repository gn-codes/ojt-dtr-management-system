<?php
require __DIR__ . '/includes/app.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ($u = current_user()) log_activity((int)$u['id'], 'logout', 'Signed out');
    $_SESSION = [];
    session_regenerate_id(true);
    flash('success', 'You have been signed out.');
}
redirect('login.php');
