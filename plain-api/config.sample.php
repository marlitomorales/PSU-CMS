<?php
// Copy this file to config.php and set your database account.
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'psu_cms_admin',
    'db_user' => 'root',
    'db_pass' => '',
    'secure_cookie' => false, // set to true when served over HTTPS
    'allowed_origins' => [
        'http://localhost', 'http://127.0.0.1',
        'http://localhost:8000', 'http://127.0.0.1:8000',
        'http://localhost:5500', 'http://127.0.0.1:5500',
    ],
];
