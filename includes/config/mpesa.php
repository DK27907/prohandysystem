<?php
/**
 * M-PESA CONFIGURATION FILE
 * Complete configuration for Safaricom M-PESA API integration
 * Includes sandbox and production settings
 */

// Prevent multiple declarations
if (!defined('MPESA_CONFIG_LOADED')) {
    define('MPESA_CONFIG_LOADED', true);

    class MpesaConfig {
        
        /**
         * M-PESA API Environment
         * Set to 'sandbox' for testing, 'production' for live
         */
        private static $environment = 'sandbox'; // Change to 'production' for live
        
        /**
         * M-PESA API Credentials
         * Get these from Safaricom Developer Portal
         * Sandbox: https://developer.safaricom.co.ke
         * Production: Apply via Safaricom
         */
        
        // Sandbox Credentials (Testing)
        private static $sandbox = [
            'consumer_key' => 'YOUR_SANDBOX_CONSUMER_KEY', // Get from developer portal
            'consumer_secret' => 'YOUR_SANDBOX_CONSUMER_SECRET', // Get from developer portal
            'shortcode' => '174379', // Sandbox test shortcode
            'passkey' => 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919', // Sandbox test passkey
            'base_url' => 'https://sandbox.safaricom.co.ke',
            'initiator_name' => 'testapi', // For B2C transactions
            'security_credential' => 'YOUR_SANDBOX_SECURITY_CREDENTIAL' // For B2C
        ];
        
        // Production Credentials (Live)
        private static $production = [
            'consumer_key' => 'YOUR_PRODUCTION_CONSUMER_KEY', // Provided by Safaricom
            'consumer_secret' => 'YOUR_PRODUCTION_CONSUMER_SECRET', // Provided by Safaricom
            'shortcode' => 'YOUR_PAYBILL_NUMBER', // Your Paybill/Till number
            'passkey' => 'YOUR_PRODUCTION_PASSKEY', // Provided by Safaricom
            'base_url' => 'https://api.safaricom.co.ke',
            'initiator_name' => 'YOUR_INITIATOR_NAME', // Your API user
            'security_credential' => 'YOUR_PRODUCTION_SECURITY_CREDENTIAL' // Encrypted password
        ];
        
        /**
         * Callback URLs
         * Update these with your actual domain
         */
        private static $callback_urls = [
            'sandbox' => [
                'stk_push' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/stk-callback.php',
                'b2c' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/b2c-callback.php',
                'timeout' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/timeout.php',
                'result' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/result.php',
                'confirmation' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/confirmation.php',
                'validation' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/validation.php'
            ],
            'production' => [
                'stk_push' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/stk-callback.php',
                'b2c' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/b2c-callback.php',
                'timeout' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/timeout.php',
                'result' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/result.php',
                'confirmation' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/confirmation.php',
                'validation' => 'https://yourdomain.com/handyman_platform/includes/payments/mpesa/validation.php'
            ]
        ];
        
        /**
         * Transaction Types
         */
        const TRANSACTION_TYPES = [
            'stk_push' => 'CustomerPayBillOnline',
            'b2c' => 'BusinessPayment',
            'b2b' => 'BusinessPayBill',
            'c2b' => 'CustomerPayBillOnline'
        ];
        
        /**
         * Command IDs for B2C
         */
        const B2C_COMMANDS = [
            'salary' => 'SalaryPayment',
            'business' => 'BusinessPayment',
            'promotion' => 'PromotionPayment'
        ];
        
        /**
         * Get current environment config
         */
        private static function getConfig() {
            return self::$environment === 'production' ? self::$production : self::$sandbox;
        }
        
        /**
         * Get environment-specific callback URLs
         */
        private static function getCallbackUrls() {
            return self::$callback_urls[self::$environment];
        }
        
        /**
         * Get M-PESA API base URL
         */
        public static function getBaseUrl() {
            $config = self::getConfig();
            return $config['base_url'];
        }
        
        /**
         * Get consumer key
         */
        public static function getConsumerKey() {
            $config = self::getConfig();
            return $config['consumer_key'];
        }
        
        /**
         * Get consumer secret
         */
        public static function getConsumerSecret() {
            $config = self::getConfig();
            return $config['consumer_secret'];
        }
        
        /**
         * Get business shortcode (Paybill/Till)
         */
        public static function getShortcode() {
            $config = self::getConfig();
            return $config['shortcode'];
        }
        
        /**
         * Get passkey
         */
        public static function getPasskey() {
            $config = self::getConfig();
            return $config['passkey'];
        }
        
        /**
         * Get initiator name for B2C
         */
        public static function getInitiatorName() {
            $config = self::getConfig();
            return $config['initiator_name'];
        }
        
        /**
         * Get security credential for B2C
         */
        public static function getSecurityCredential() {
            $config = self::getConfig();
            return $config['security_credential'];
        }
        
        /**
         * Get STK Push callback URL
         */
        public static function getStkCallbackUrl() {
            $urls = self::getCallbackUrls();
            return $urls['stk_push'];
        }
        
        /**
         * Get B2C callback URL
         */
        public static function getB2CCallbackUrl() {
            $urls = self::getCallbackUrls();
            return $urls['b2c'];
        }
        
        /**
         * Get timeout URL
         */
        public static function getTimeoutUrl() {
            $urls = self::getCallbackUrls();
            return $urls['timeout'];
        }
        
        /**
         * Get result URL
         */
        public static function getResultUrl() {
            $urls = self::getCallbackUrls();
            return $urls['result'];
        }
        
        /**
         * Get confirmation URL
         */
        public static function getConfirmationUrl() {
            $urls = self::getCallbackUrls();
            return $urls['confirmation'];
        }
        
        /**
         * Get validation URL
         */
        public static function getValidationUrl() {
            $urls = self::getCallbackUrls();
            return $urls['validation'];
        }
        
        /**
         * Generate access token for API authentication
         */
        public static function generateAccessToken() {
            $consumer_key = self::getConsumerKey();
            $consumer_secret = self::getConsumerSecret();
            $base_url = self::getBaseUrl();
            
            $credentials = base64_encode($consumer_key . ':' . $consumer_secret);
            
            $ch = curl_init($base_url . '/oauth/v1/generate?grant_type=client_credentials');
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Authorization: Basic ' . $credentials,
                'Content-Type: application/json'
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            
            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            
            if ($error) {
                error_log("M-PESA Access Token CURL Error: " . $error);
                return null;
            }
            
            if ($http_code !== 200) {
                error_log("M-PESA Access Token HTTP Error: " . $http_code . " Response: " . $response);
                return null;
            }
            
            $result = json_decode($response, true);
            
            if (isset($result['access_token'])) {
                return $result['access_token'];
            }
            
            error_log("M-PESA Access Token Response Error: " . print_r($result, true));
            return null;
        }
        
        /**
         * Generate password for STK Push
         */
        public static function generatePassword() {
            $shortcode = self::getShortcode();
            $passkey = self::getPasskey();
            $timestamp = date('YmdHis');
            
            $password = base64_encode($shortcode . $passkey . $timestamp);
            
            return [
                'password' => $password,
                'timestamp' => $timestamp
            ];
        }
        
        /**
         * Format phone number to M-PESA format (254XXXXXXXXX)
         */
        public static function formatPhoneNumber($phone) {
            // Remove any non-numeric characters
            $phone = preg_replace('/[^0-9]/', '', $phone);
            
            // Remove leading zeros or +254
            if (substr($phone, 0, 3) === '254') {
                return $phone;
            } elseif (substr($phone, 0, 1) === '0') {
                return '254' . substr($phone, 1);
            } elseif (substr($phone, 0, 4) === '+254') {
                return substr($phone, 1);
            } else {
                return '254' . $phone;
            }
        }
        
        /**
         * Validate phone number for M-PESA
         */
        public static function validatePhoneNumber($phone) {
            $formatted = self::formatPhoneNumber($phone);
            
            // Check if it's exactly 12 digits (254 + 9 digits)
            if (preg_match('/^254[0-9]{9}$/', $formatted)) {
                return ['valid' => true, 'phone' => $formatted];
            }
            
            return ['valid' => false, 'message' => 'Invalid phone number format. Must be a valid Safaricom number.'];
        }
        
        /**
         * Generate security credential for B2C
         * In production, this should be generated using the provided public certificate
         */
        public static function generateSecurityCredential($password) {
            // In sandbox, you can use the test credential directly
            if (self::$environment === 'sandbox') {
                return self::getSecurityCredential();
            }
            
            // In production, you need to encrypt the password using the public certificate
            // This is a simplified example - in production, use proper encryption
            $publicKey = file_get_contents(__DIR__ . '/certificates/production.cer');
            openssl_public_encrypt($password, $encrypted, $publicKey);
            return base64_encode($encrypted);
        }
        
        /**
         * Get STK Push request data
         */
        public static function getStkPushData($phone, $amount, $reference, $description, $callback_url = null) {
            $shortcode = self::getShortcode();
            $password_data = self::generatePassword();
            $callback = $callback_url ?: self::getStkCallbackUrl();
            
            // Format phone number
            $phone_formatted = self::formatPhoneNumber($phone);
            
            return [
                'BusinessShortCode' => $shortcode,
                'Password' => $password_data['password'],
                'Timestamp' => $password_data['timestamp'],
                'TransactionType' => self::TRANSACTION_TYPES['stk_push'],
                'Amount' => round($amount),
                'PartyA' => $phone_formatted,
                'PartyB' => $shortcode,
                'PhoneNumber' => $phone_formatted,
                'CallBackURL' => $callback,
                'AccountReference' => $reference,
                'TransactionDesc' => $description,
                'Remark' => $description
            ];
        }
        
        /**
         * Get B2C payment request data
         */
        public static function getB2CData($phone, $amount, $reference, $command = 'business') {
            $shortcode = self::getShortcode();
            $initiator = self::getInitiatorName();
            $security = self::getSecurityCredential();
            
            // Format phone number
            $phone_formatted = self::formatPhoneNumber($phone);
            
            // Get command ID
            $command_id = self::B2C_COMMANDS[$command] ?? self::B2C_COMMANDS['business'];
            
            return [
                'InitiatorName' => $initiator,
                'SecurityCredential' => $security,
                'CommandID' => $command_id,
                'Amount' => round($amount),
                'PartyA' => $shortcode,
                'PartyB' => $phone_formatted,
                'Remarks' => 'Payment for ' . $reference,
                'QueueTimeOutURL' => self::getTimeoutUrl(),
                'ResultURL' => self::getResultUrl(),
                'Occasion' => $reference
            ];
        }
        
        /**
         * Get transaction status query data
         */
        public static function getTransactionStatusData($transaction_id, $command = 'BusinessPayment') {
            $shortcode = self::getShortcode();
            $initiator = self::getInitiatorName();
            $security = self::getSecurityCredential();
            
            return [
                'Initiator' => $initiator,
                'SecurityCredential' => $security,
                'CommandID' => 'TransactionStatusQuery',
                'TransactionID' => $transaction_id,
                'PartyA' => $shortcode,
                'IdentifierType' => '4',
                'ResultURL' => self::getResultUrl(),
                'QueueTimeOutURL' => self::getTimeoutUrl(),
                'Remarks' => 'Transaction Status Query',
                'Occasion' => $transaction_id
            ];
        }
        
        /**
         * Get account balance query data
         */
        public static function getAccountBalanceData() {
            $shortcode = self::getShortcode();
            $initiator = self::getInitiatorName();
            $security = self::getSecurityCredential();
            
            return [
                'Initiator' => $initiator,
                'SecurityCredential' => $security,
                'CommandID' => 'AccountBalance',
                'PartyA' => $shortcode,
                'IdentifierType' => '4',
                'Remarks' => 'Account Balance Query',
                'QueueTimeOutURL' => self::getTimeoutUrl(),
                'ResultURL' => self::getResultUrl()
            ];
        }
        
        /**
         * Log M-PESA API requests and responses for debugging
         */
        public static function logMpesaTransaction($type, $request, $response, $status = 'pending') {
            $log_dir = __DIR__ . '/../../logs/mpesa/';
            
            // Create log directory if it doesn't exist
            if (!is_dir($log_dir)) {
                mkdir($log_dir, 0755, true);
            }
            
            $log_file = $log_dir . date('Y-m-d') . '.log';
            $timestamp = date('Y-m-d H:i:s');
            
            $log_entry = sprintf(
                "[%s] Type: %s | Status: %s\nRequest: %s\nResponse: %s\n%s\n",
                $timestamp,
                $type,
                $status,
                json_encode($request, JSON_PRETTY_PRINT),
                json_encode($response, JSON_PRETTY_PRINT),
                str_repeat('-', 80)
            );
            
            file_put_contents($log_file, $log_entry, FILE_APPEND);
        }
        
        /**
         * Check if current environment is sandbox
         */
        public static function isSandbox() {
            return self::$environment === 'sandbox';
        }
        
        /**
         * Check if current environment is production
         */
        public static function isProduction() {
            return self::$environment === 'production';
        }
        
        /**
         * Get environment name
         */
        public static function getEnvironment() {
            return self::$environment;
        }
    }

    /**
     * Define constants for easy access
     * These match the ones used in other files
     */
    if (!defined('MPESA_CONSUMER_KEY')) {
        define('MPESA_CONSUMER_KEY', MpesaConfig::getConsumerKey());
    }
    
    if (!defined('MPESA_CONSUMER_SECRET')) {
        define('MPESA_CONSUMER_SECRET', MpesaConfig::getConsumerSecret());
    }
    
    if (!defined('MPESA_SHORTCODE')) {
        define('MPESA_SHORTCODE', MpesaConfig::getShortcode());
    }
    
    if (!defined('MPESA_PASSKEY')) {
        define('MPESA_PASSKEY', MpesaConfig::getPasskey());
    }
    
    if (!defined('MPESA_CALLBACK_URL')) {
        define('MPESA_CALLBACK_URL', MpesaConfig::getStkCallbackUrl());
    }
    
    if (!defined('MPESA_INITIATOR_NAME')) {
        define('MPESA_INITIATOR_NAME', MpesaConfig::getInitiatorName());
    }
    
    if (!defined('MPESA_SECURITY_CREDENTIAL')) {
        define('MPESA_SECURITY_CREDENTIAL', MpesaConfig::getSecurityCredential());
    }
    
    if (!defined('MPESA_B2C_CALLBACK_URL')) {
        define('MPESA_B2C_CALLBACK_URL', MpesaConfig::getB2CCallbackUrl());
    }
    
    if (!defined('MPESA_TIMEOUT_URL')) {
        define('MPESA_TIMEOUT_URL', MpesaConfig::getTimeoutUrl());
    }
    
    if (!defined('MPESA_RESULT_URL')) {
        define('MPESA_RESULT_URL', MpesaConfig::getResultUrl());
    }
    
    if (!defined('MPESA_ENVIRONMENT')) {
        define('MPESA_ENVIRONMENT', MpesaConfig::getEnvironment());
    }
}
?>