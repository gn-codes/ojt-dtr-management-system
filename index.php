<?php
require __DIR__ . '/includes/app.php';
redirect(current_user() ? 'dashboard.php' : 'login.php');
