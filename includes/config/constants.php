<?php
// includes/config/constants.php

// ============================================
// ENVIRONMENT SETTINGS
// ============================================
// CHANGE THIS TO 'production' TO ACTUALLY SEND EMAILS
define('ENVIRONMENT', 'production'); // Changed from 'development' to 'production'
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ============================================
// DATABASE CONFIGURATION
// ============================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'handyman_platform');
define('DB_USER', 'root');
define('DB_PASS', '');

// ============================================
// SITE CONFIGURATION
// ============================================
define('SITE_NAME', 'ProHandyman Connect');
define('SITE_TAGLINE', 'Connecting Trusted Professionals with Homeowners');

// Base URL Configuration
$protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'];

// Manual configuration for local development
define('BASE_URL', $protocol . $host . '/handyman_platform/');
define('SITE_URL', BASE_URL . 'public/');
define('ROOT_PATH', dirname(dirname(__FILE__)));

// ============================================
// SESSION SETTINGS
// ============================================
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// ============================================
// SECURITY HEADERS
// ============================================
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('X-XSS-Protection: 1; mode=block');

// ============================================
// APPLICATION SETTINGS
// ============================================
define('PASSWORD_MIN_LENGTH', 8);
define('SESSION_TIMEOUT', 3600);

// ============================================
// EMAIL CONFIGURATION
// ============================================
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'dominickaris234@gmail.com');
define('SMTP_PASS', 'hdve xaoc mnxl kujc'); // This is your App Password
define('FROM_EMAIL', 'noreply@prohandyman.com');
define('FROM_NAME', SITE_NAME);
define('REPLY_TO_EMAIL', 'support@prohandyman.com');
define('REPLY_TO_NAME', 'ProHandyman Support'); // Added this

// Email templates path
define('EMAIL_TEMPLATES_PATH', ROOT_PATH . '/templates/email/');

// Email settings for messaging system
define('SMTP_ENCRYPTION', 'tls');
define('EMAIL_BATCH_SIZE', 50);
define('EMAIL_SEND_DELAY', 100000);
define('ENABLE_EMAIL_LOGGING', true);
define('SAVE_EMAILS_TO_FILE', true);
define('EMAIL_LOG_PATH', ROOT_PATH . '/logs/emails/');

// ============================================
// ANNOUNCEMENT SETTINGS
// ============================================
define('MAX_ANNOUNCEMENT_LENGTH', 10000);
define('ANNOUNCEMENT_TTL', 2592000);
define('ENABLE_AUTO_ARCHIVE', true);

// ============================================
// PAYMENT CONSTANTS
// ============================================
define('PLATFORM_COMMISSION_RATE', 0.10); // 10%
define('MIN_WITHDRAWAL_AMOUNT', 10);
define('PAYMENT_SUCCESS_URL', SITE_URL . 'payment-success.php');
define('PAYMENT_CANCEL_URL', SITE_URL . 'payment-cancel.php');

// ============================================
// RECAPTCHA CONFIGURATION
// ============================================
define('RECAPTCHA_SITE_KEY', 'your_site_key');
define('RECAPTCHA_SECRET_KEY', 'your_secret_key');

// ============================================
// SOCIAL LOGIN CONFIGURATION
// ============================================
define('GOOGLE_CLIENT_ID', 'your_google_client_id');
define('GOOGLE_CLIENT_SECRET', 'your_google_client_secret');
define('GOOGLE_REDIRECT_URI', SITE_URL . 'login.php');

// ============================================
// LOGGING CONFIGURATION
// ============================================
define('LOG_PATH', ROOT_PATH . '/logs/');
define('ENABLE_ERROR_LOGGING', true);
define('ENABLE_ACTIVITY_LOGGING', true);

// ============================================
// DATE AND TIME CONFIGURATION
// ============================================
define('TIMEZONE', 'Africa/Nairobi');
date_default_timezone_set(TIMEZONE);

// ============================================
// RATE LIMITING
// ============================================
define('MAX_EMAILS_PER_HOUR', 100);

// ============================================
// CREATE REQUIRED DIRECTORIES
// ============================================
if (!file_exists(EMAIL_LOG_PATH)) {
    mkdir(EMAIL_LOG_PATH, 0777, true);
}
if (!file_exists(LOG_PATH)) {
    mkdir(LOG_PATH, 0777, true);
}
?>