<?php
// includes/config/mail_config.php

// Prevent multiple inclusions and constant redefinition
if (!defined('MAIL_CONFIG_LOADED')) {
    define('MAIL_CONFIG_LOADED', true);

    // Environment setting
    if (!defined('ENVIRONMENT')) {
        define('ENVIRONMENT', 'production'); // Change to 'production' to send real emails
    }

    // Mail settings - set to false to send real emails
    if (!defined('MAIL_DEV_MODE')) {
        define('MAIL_DEV_MODE', false); // Set to false to send real emails via Gmail
    }

    // SMTP Settings for Gmail
    if (!defined('MAIL_HOST')) {
        define('MAIL_HOST', 'smtp.gmail.com');
    }

    if (!defined('MAIL_PORT')) {
        define('MAIL_PORT', 587);
    }

    if (!defined('MAIL_USERNAME')) {
        define('MAIL_USERNAME', 'dominickaris234@gmail.com');
    }

    if (!defined('MAIL_PASSWORD')) {
        // This is your Gmail App Password (16 characters)
        define('MAIL_PASSWORD', 'hdve xaoc mnxl kujc');
    }

    if (!defined('MAIL_ENCRYPTION')) {
        define('MAIL_ENCRYPTION', 'tls');
    }

    if (!defined('MAIL_FROM')) {
        define('MAIL_FROM', 'dominickaris234@gmail.com');
    }

    if (!defined('MAIL_FROM_NAME')) {
        define('MAIL_FROM_NAME', 'ProHandyman');
    }

    // Optional: Set reply-to address
    if (!defined('MAIL_REPLY_TO')) {
        define('MAIL_REPLY_TO', 'dominickaris234@gmail.com');
    }

    if (!defined('MAIL_REPLY_TO_NAME')) {
        define('MAIL_REPLY_TO_NAME', 'ProHandyman Support');
    }

    // Create logs directory for development fallback
    $log_dir = __DIR__ . '/../../logs/emails/';
    if (!file_exists($log_dir)) {
        mkdir($log_dir, 0777, true);
    }

    if (!defined('LOGS_PATH')) {
        define('LOGS_PATH', __DIR__ . '/../../logs/');
    }

    if (!defined('EMAIL_LOGS_PATH')) {
        define('EMAIL_LOGS_PATH', $log_dir);
    }
}
?>