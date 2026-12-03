<?php

return [
    'smtp' => [
        'host' => 'smtp.gmail.com',  // SMTP server address
        'username' => 'your-email@gmail.com', // Your Gmail address
        'password' => 'your-16-char-app-password', // Gmail App Password
        'port' => 587, // SMTP port (usually 587 for TLS)
        'from_email' => 'your-email@gmail.com', // Sender email address
        'from_name' => 'Repair System' // Sender name
    ],
    'options' => [
        // Set this to your public origin in production, e.g. https://example.com.
        'base_url' => getenv('MAIL_BASE_URL') ?: getenv('APP_URL') ?: 'http://localhost:8080',
        'token_expiry' => 3600, // 1 hour in seconds
        'reset_link_expiry' => '+1 hour' // 1 hour from now
    ]
];
