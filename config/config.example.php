<?php
// Copy this file to config.php and adjust for your machine.
// XAMPP defaults: user "root" with an empty password.
return [
    'db_host' => '127.0.0.1',
    'db_name' => 'ojt_dtr_system',
    'db_user' => 'root',
    'db_pass' => '',
    'session_timeout_minutes' => 30,   // idle timeout
    'max_failed_logins'       => 5,    // per username within the lockout window
    'lockout_minutes'         => 15,
    'page_size'               => 10,
];
