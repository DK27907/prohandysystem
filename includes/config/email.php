<?php
// includes/config/email.php

// Define REPLY_TO_NAME if not already defined in constants.php
if (!defined('REPLY_TO_NAME')) {
    define('REPLY_TO_NAME', 'ProHandyman Support');
}

return [
    // SMTP Configuration
    'smtp' => [
        'host' => defined('SMTP_HOST') ? SMTP_HOST : 'smtp.gmail.com',
        'port' => defined('SMTP_PORT') ? SMTP_PORT : 587,
        'username' => defined('SMTP_USER') ? SMTP_USER : '',
        'password' => defined('SMTP_PASS') ? SMTP_PASS : '',
        'encryption' => defined('SMTP_ENCRYPTION') ? SMTP_ENCRYPTION : 'tls',
    ],
    
    // Email Settings
    'from' => [
        'email' => defined('FROM_EMAIL') ? FROM_EMAIL : 'noreply@prohandyman.com',
        'name' => defined('FROM_NAME') ? FROM_NAME : 'ProHandyman Connect',
    ],
    
    'reply_to' => [
        'email' => defined('REPLY_TO_EMAIL') ? REPLY_TO_EMAIL : 'support@prohandyman.com',
        'name' => REPLY_TO_NAME,
    ],
    
    // Email Templates
    'templates' => [
        'path' => defined('EMAIL_TEMPLATES_PATH') ? EMAIL_TEMPLATES_PATH : '',
        'default' => 'default.html',
        'verification' => 'verification.html',
        'password_reset' => 'password-reset.html',
        'announcement' => 'announcement.html',
    ],
    
    // Batch Settings
    'batch_size' => defined('EMAIL_BATCH_SIZE') ? EMAIL_BATCH_SIZE : 50,
    'send_delay' => defined('EMAIL_SEND_DELAY') ? EMAIL_SEND_DELAY : 100000,
    
    // Logging
    'logging' => [
        'enabled' => defined('ENABLE_EMAIL_LOGGING') ? ENABLE_EMAIL_LOGGING : true,
        'save_to_file' => defined('SAVE_EMAILS_TO_FILE') ? SAVE_EMAILS_TO_FILE : true,
        'log_path' => defined('EMAIL_LOG_PATH') ? EMAIL_LOG_PATH : '',
    ],
    
    // Rate Limiting
    'rate_limit' => [
        'max_per_hour' => defined('MAX_EMAILS_PER_HOUR') ? MAX_EMAILS_PER_HOUR : 100,
        'max_per_day' => 1000,
    ],
    
    // Queue Settings (for future implementation)
    'queue' => [
        'enabled' => false,
        'driver' => 'database',
        'table' => 'email_queue',
    ],
];