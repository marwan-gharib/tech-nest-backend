<?php
// Copy this file to config/local.php (which is git-ignored) and fill in real values.
// Every key can also be provided as an environment variable with the same name.
return [
    'DB_HOST' => 'localhost',
    'DB_NAME' => 'ecommerce_db',
    'DB_USER' => 'root',
    'DB_PASS' => '',

    'SMTP_HOST'       => 'smtp.gmail.com',
    'SMTP_PORT'       => 587,
    'SMTP_USERNAME'   => '',
    'SMTP_PASSWORD'   => '', // Gmail App Password
    'SMTP_FROM_EMAIL' => '', // defaults to SMTP_USERNAME
    'SMTP_FROM_NAME'  => 'Tech Nest',
];
