<?php
// includes/functions/auth_functions.php

// Prevent multiple declarations
if (!class_exists('Auth')) {

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/functions/mail_functions.php';

class Auth {
    private $db;
    private $debug = true; // Set to true for debugging
    
    public function __construct() {
        $this->establishDatabaseConnection();
    }
    
    /**
     * Establish database connection with multiple fallback options
     */
    private function establishDatabaseConnection() {
        // Try to get connection from global variables
        global $pdo, $conn, $database;
        
        // Check various possible connection sources
        $connectionSources = [
            'global $pdo' => isset($pdo) && $pdo instanceof PDO ? $pdo : null,
            'global $conn' => isset($conn) && $conn instanceof PDO ? $conn : null,
            'global $database->conn' => isset($database) && isset($database->conn) && $database->conn instanceof PDO ? $database->conn : null,
            'global $database->pdo' => isset($database) && isset($database->pdo) && $database->pdo instanceof PDO ? $database->pdo : null,
        ];
        
        foreach ($connectionSources as $source => $connection) {
            if ($connection instanceof PDO) {
                $this->db = $connection;
                if ($this->testConnection()) {
                    $this->logDebug("Database connection established via $source");
                    return true;
                }
            }
        }
        
        // If no global connection found, try to create new Database instance
        if (class_exists('Database')) {
            try {
                $database = new Database();
                
                if (isset($database->conn) && $database->conn instanceof PDO) {
                    $this->db = $database->conn;
                    if ($this->testConnection()) {
                        $this->logDebug("Database connection established via new Database()");
                        return true;
                    }
                }
            } catch (Exception $e) {
                $this->logError("Failed to create Database instance: " . $e->getMessage());
            }
        }
        
        // Last resort: direct PDO connection
        try {
            $host = defined('DB_HOST') ? DB_HOST : 'localhost';
            $dbname = defined('DB_NAME') ? DB_NAME : 'handyman_platform';
            $username = defined('DB_USER') ? DB_USER : 'root';
            $password = defined('DB_PASS') ? DB_PASS : '';
            $charset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';
            
            $dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            
            $this->db = new PDO($dsn, $username, $password, $options);
            
            if ($this->testConnection()) {
                $this->logDebug("Database connection established via direct PDO");
                return true;
            }
            
        } catch (PDOException $e) {
            $this->logError("Direct PDO connection failed: " . $e->getMessage());
        }
        
        $this->logError("All database connection attempts failed");
        $this->db = null;
        return false;
    }
    
    /**
     * Test database connection
     */
    private function testConnection() {
        if (!$this->db) {
            return false;
        }
        
        try {
            $this->db->query("SELECT 1")->fetch();
            return true;
        } catch (PDOException $e) {
            $this->logError("Database connection test failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Log debug messages
     */
    private function logDebug($message) {
        if ($this->debug) {
            error_log("Auth Debug: " . $message);
        }
    }
    
    /**
     * Log error messages
     */
    private function logError($message) {
        error_log("Auth Error: " . $message);
    }
    
    /**
     * Check database connection
     */
    private function checkConnection() {
        if (!$this->db) {
            return false;
        }
        
        try {
            $this->db->query("SELECT 1")->fetch();
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }
    
    /**
     * Register a new user (Step 1 - Validate and store in session)
     */
    public function register($data) {
        $errors = [];
        
        // Check database connection
        if (!$this->checkConnection()) {
            $errors[] = "System error: Database connection failed. Please try again later.";
            return ['success' => false, 'errors' => $errors];
        }
        
        // Validation
        if (empty($data['email'])) {
            $errors[] = "Email is required";
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format";
        }
        
        if (empty($data['password'])) {
            $errors[] = "Password is required";
        } elseif (strlen($data['password']) < 8) {
            $errors[] = "Password must be at least 8 characters";
        } elseif (!preg_match('/[A-Za-z]/', $data['password']) || !preg_match('/[0-9]/', $data['password'])) {
            $errors[] = "Password must contain both letters and numbers";
        }
        
        if ($data['password'] !== $data['confirm_password']) {
            $errors[] = "Passwords do not match";
        }
        
        if (empty($data['first_name'])) {
            $errors[] = "First name is required";
        }
        
        if (empty($data['last_name'])) {
            $errors[] = "Last name is required";
        }
        
        if (!isset($data['terms'])) {
            $errors[] = "You must agree to the Terms of Service";
        }
        
        // Check if email already exists
        if (empty($errors)) {
            try {
                $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$data['email']]);
                
                if ($stmt->fetch()) {
                    $errors[] = "Email already registered";
                }
            } catch (PDOException $e) {
                $errors[] = "Database error checking email";
                $this->logError("Email check error: " . $e->getMessage());
            }
        }
        
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }
        
        // Store data in session for OTP verification
        $_SESSION['registration_data'] = [
            'email' => $data['email'],
            'password' => password_hash($data['password'], PASSWORD_DEFAULT),
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'user_type' => $data['user_type'] ?? 'homeowner',
            'phone' => $data['phone'] ?? null
        ];
        
        $_SESSION['registration_email'] = $data['email'];
        
        // Generate and send OTP
        $otp = generateOTP();
        $_SESSION['registration_otp'] = $otp;
        $_SESSION['otp_expiry'] = time() + 600; // 10 minutes
        
        // Send OTP email
        sendOTPEmail($data['email'], $otp, $data['first_name']);
        
        return ['success' => true, 'requires_verification' => true];
    }
    
    /**
     * Complete registration after OTP verification - FIXED for complete table structure
     */
    public function completeRegistration($user_data) {
        $errors = [];
        
        // Log everything
        $this->logDebug("========== STARTING REGISTRATION ==========");
        $this->logDebug("User data received: " . print_r($user_data, true));
        
        // Check database connection
        if (!$this->checkConnection()) {
            $errors[] = "System error: Database connection failed. Please try again later.";
            $this->logError("Database connection failed in completeRegistration");
            return ['success' => false, 'errors' => $errors];
        }
        
        try {
            // Get table structure to see all columns
            $columns = [];
            $colQuery = $this->db->query("DESCRIBE users");
            $columnDetails = [];
            $this->logDebug("Users table structure:");
            while ($col = $colQuery->fetch(PDO::FETCH_ASSOC)) {
                $columns[$col['Field']] = $col;
                $columnDetails[$col['Field']] = $col;
                $this->logDebug("  - {$col['Field']}: {$col['Type']} {$col['Null']} {$col['Key']}");
            }
            
            // Check if email already exists (case insensitive)
            $email = $user_data['email'];
            $this->logDebug("Checking if email exists: " . $email);
            
            $checkStmt = $this->db->prepare("SELECT id, email FROM users WHERE LOWER(email) = LOWER(?)");
            $checkStmt->execute([$email]);
            $existingUser = $checkStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existingUser) {
                $this->logError("Email FOUND in database: " . print_r($existingUser, true));
                $errors[] = "This email is already registered. Please use a different email or try logging in.";
                return ['success' => false, 'errors' => $errors];
            }
            
            $this->logDebug("Email NOT found in database - good to proceed");
            
            // Generate username from email (part before @)
            $username = strtolower(explode('@', $email)[0]);
            // Remove any special characters from username
            $username = preg_replace('/[^a-z0-9]/', '', $username);
            
            // Make sure username is unique
            $baseUsername = $username;
            $counter = 1;
            while (true) {
                $checkUserStmt = $this->db->prepare("SELECT id FROM users WHERE username = ?");
                $checkUserStmt->execute([$username]);
                if (!$checkUserStmt->fetch()) {
                    break;
                }
                $username = $baseUsername . $counter;
                $counter++;
            }
            
            // Build insert query dynamically based on existing columns
            $insertFields = [];
            $insertPlaceholders = [];
            $params = [];
            
            // Define all fields and their values based on your table structure
            $fieldValues = [
                'username' => $username,
                'email' => $email,
                'password' => $user_data['password'],
                'first_name' => $user_data['first_name'],
                'last_name' => $user_data['last_name'],
                'user_type' => $user_data['user_type'] ?? 'homeowner',
                'phone' => $user_data['phone'] ?? null,
                'email_verified' => 1, // Email verified after OTP
                'is_verified' => 1, // User is verified
                'account_status' => 'active',
                'email_notifications' => 1,
                'sms_notifications' => 0,
                'two_factor_enabled' => 0,
                'email_verified_at' => date('Y-m-d H:i:s'), // Set current time
                'created_at' => null, // Will use NOW()
                'updated_at' => null, // Will use NOW()
                'bio' => null,
                'address' => null,
                'city' => null,
                'location' => null,
                'state' => null,
                'zip_code' => null,
                'profile_image' => null,
                'avatar' => null,
                'verification_token' => null,
                'reset_token' => null,
                'reset_token_expiry' => null,
                'latitude' => null,
                'longitude' => null,
                'last_login' => null,
                'deleted_at' => null,
                'phone_verified_at' => null,
                'two_factor_secret' => null
            ];
            
            // Add each field that exists in the table
            foreach ($fieldValues as $field => $value) {
                if (isset($columns[$field])) {
                    $insertFields[] = $field;
                    
                    if ($value === null) {
                        // For fields that should be NULL
                        $insertPlaceholders[] = '?';
                        $params[] = null;
                    } elseif ($field === 'created_at' || $field === 'updated_at') {
                        // For timestamp fields that should use NOW()
                        $insertPlaceholders[] = 'NOW()';
                    } else {
                        $insertPlaceholders[] = '?';
                        $params[] = $value;
                    }
                    $this->logDebug("Adding field: $field = " . ($value ?? 'NULL'));
                } else {
                    $this->logDebug("Field $field does not exist in table - skipping");
                }
            }
            
            // Make sure we have required fields
            $requiredFields = ['email', 'password', 'first_name', 'last_name', 'username'];
            foreach ($requiredFields as $field) {
                if (!in_array($field, $insertFields)) {
                    throw new Exception("Required field '$field' is missing from insert!");
                }
            }
            
            // Build and execute the insert query
            $sql = "INSERT INTO users (" . implode(', ', $insertFields) . ") 
                    VALUES (" . implode(', ', $insertPlaceholders) . ")";
            
            $this->logDebug("Final SQL Query: " . $sql);
            $this->logDebug("Final Params: " . print_r($params, true));
            
            $stmt = $this->db->prepare($sql);
            
            if (!$stmt) {
                $errorInfo = $this->db->errorInfo();
                throw new Exception("Failed to prepare statement: " . print_r($errorInfo, true));
            }
            
            $success = $stmt->execute($params);
            
            if (!$success) {
                $errorInfo = $stmt->errorInfo();
                throw new Exception("Failed to insert user: " . print_r($errorInfo, true));
            }
            
            $user_id = $this->db->lastInsertId();
            $this->logDebug("SUCCESS! User inserted with ID: " . $user_id);
            
            // Get list of tables
            $tables = $this->db->query("SHOW TABLES");
            $tableList = [];
            while ($table = $tables->fetch(PDO::FETCH_NUM)) {
                $tableList[] = $table[0];
            }
            
            // Create profile based on user type (if tables exist)
            if (in_array('handyman_profiles', $tableList) && ($user_data['user_type'] ?? '') === 'handyman') {
                try {
                    // Check handyman_profiles structure
                    $profileCols = $this->db->query("DESCRIBE handyman_profiles");
                    $profileColumns = [];
                    while ($col = $profileCols->fetch(PDO::FETCH_ASSOC)) {
                        $profileColumns[] = $col['Field'];
                    }
                    
                    if (in_array('user_id', $profileColumns)) {
                        $profileFields = ['user_id'];
                        $profilePlaceholders = ['?'];
                        $profileParams = [$user_id];
                        
                        if (in_array('created_at', $profileColumns)) {
                            $profileFields[] = 'created_at';
                            $profilePlaceholders[] = 'NOW()';
                        }
                        
                        $profileSql = "INSERT INTO handyman_profiles (" . implode(', ', $profileFields) . ") 
                                      VALUES (" . implode(', ', $profilePlaceholders) . ")";
                        $profileStmt = $this->db->prepare($profileSql);
                        $profileStmt->execute($profileParams);
                        $this->logDebug("Handyman profile created");
                    }
                } catch (Exception $e) {
                    $this->logError("Profile creation failed (non-critical): " . $e->getMessage());
                }
            } elseif (in_array('homeowner_preferences', $tableList) && ($user_data['user_type'] ?? '') === 'homeowner') {
                try {
                    // Check homeowner_preferences structure
                    $profileCols = $this->db->query("DESCRIBE homeowner_preferences");
                    $profileColumns = [];
                    while ($col = $profileCols->fetch(PDO::FETCH_ASSOC)) {
                        $profileColumns[] = $col['Field'];
                    }
                    
                    if (in_array('user_id', $profileColumns)) {
                        $profileFields = ['user_id'];
                        $profilePlaceholders = ['?'];
                        $profileParams = [$user_id];
                        
                        if (in_array('created_at', $profileColumns)) {
                            $profileFields[] = 'created_at';
                            $profilePlaceholders[] = 'NOW()';
                        }
                        
                        $profileSql = "INSERT INTO homeowner_preferences (" . implode(', ', $profileFields) . ") 
                                      VALUES (" . implode(', ', $profilePlaceholders) . ")";
                        $profileStmt = $this->db->prepare($profileSql);
                        $profileStmt->execute($profileParams);
                        $this->logDebug("Homeowner preferences created");
                    }
                } catch (Exception $e) {
                    $this->logError("Profile creation failed (non-critical): " . $e->getMessage());
                }
            }
            
            // Send welcome email
            try {
                sendWelcomeEmail($user_data['email'], $user_data['first_name']);
                $this->logDebug("Welcome email sent");
            } catch (Exception $e) {
                $this->logError("Welcome email failed (non-critical): " . $e->getMessage());
            }
            
            // Clean up session
            unset($_SESSION['registration_data']);
            unset($_SESSION['registration_email']);
            unset($_SESSION['registration_otp']);
            unset($_SESSION['otp_expiry']);
            
            $this->logDebug("========== REGISTRATION COMPLETE ==========");
            
            return ['success' => true, 'user_id' => $user_id];
            
        } catch (PDOException $e) {
            $this->logError("PDO Exception: " . $e->getMessage());
            $this->logError("Stack trace: " . $e->getTraceAsString());
            $errors[] = "Registration failed: Database error - " . $e->getMessage();
            return ['success' => false, 'errors' => $errors];
            
        } catch (Exception $e) {
            $this->logError("General Exception: " . $e->getMessage());
            $this->logError("Stack trace: " . $e->getTraceAsString());
            $errors[] = "Registration failed: " . $e->getMessage();
            return ['success' => false, 'errors' => $errors];
        }
    }
    
    /**
     * Login user - FIXED VERSION
     */
    public function login($email, $password) {
        $errors = [];
        
        // Check database connection
        if (!$this->checkConnection()) {
            $errors[] = "Database connection error. Please try again later.";
            return ['success' => false, 'errors' => $errors];
        }
        
        if (empty($email) || empty($password)) {
            $errors[] = "Email and password are required";
            return ['success' => false, 'errors' => $errors];
        }
        
        try {
            // Get user by email - select all columns to be safe
            $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                $errors[] = "Invalid email or password";
                return ['success' => false, 'errors' => $errors];
            }
            
            // Verify password
            if (!password_verify($password, $user['password'])) {
                $errors[] = "Invalid email or password";
                return ['success' => false, 'errors' => $errors];
            }
            
            // Check account status if column exists
            if (isset($user['account_status']) && $user['account_status'] !== 'active') {
                if ($user['account_status'] === 'suspended') {
                    $errors[] = "Your account has been suspended. Please contact support.";
                } elseif ($user['account_status'] === 'inactive') {
                    $errors[] = "Your account is inactive. Please contact support.";
                } else {
                    $errors[] = "Account status: " . $user['account_status'];
                }
                return ['success' => false, 'errors' => $errors];
            }
            
            // Check if email is verified - if column exists and is 0, require verification
            if (isset($user['email_verified']) && $user['email_verified'] == 0) {
                // Auto-verify for existing users
                try {
                    $verifyStmt = $this->db->prepare("UPDATE users SET email_verified = 1 WHERE id = ?");
                    $verifyStmt->execute([$user['id']]);
                } catch (Exception $e) {
                    // If auto-verify fails, require verification
                    $otp = generateOTP();
                    $_SESSION['registration_email'] = $email;
                    $_SESSION['registration_otp'] = $otp;
                    $_SESSION['otp_expiry'] = time() + 600;
                    
                    sendOTPEmail($email, $otp, $user['first_name'] ?? 'User');
                    
                    return [
                        'success' => false, 
                        'requires_verification' => true, 
                        'message' => 'Please verify your email address. A new verification code has been sent.'
                    ];
                }
            }
            
            // Set session variables
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_type'] = $user['user_type'] ?? 'homeowner';
            $_SESSION['user_name'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
            $_SESSION['login_time'] = time();
            $_SESSION['last_activity'] = time();
            
            // Clean up any old registration data
            unset($_SESSION['registration_email']);
            unset($_SESSION['registration_otp']);
            unset($_SESSION['otp_expiry']);
            unset($_SESSION['registration_data']);
            
            // Update last login if column exists
            try {
                $updateStmt = $this->db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                $updateStmt->execute([$user['id']]);
            } catch (PDOException $e) {
                // Column might not exist, ignore
            }
            
            return [
                'success' => true, 
                'user_type' => $user['user_type'] ?? 'homeowner',
                'user_id' => $user['id'],
                'user_name' => $_SESSION['user_name']
            ];
            
        } catch(PDOException $e) {
            $errors[] = "Login error. Please try again.";
            $this->logError("Login PDO error: " . $e->getMessage());
            return ['success' => false, 'errors' => $errors];
        } catch(Exception $e) {
            $errors[] = "Login error. Please try again.";
            $this->logError("Login general error: " . $e->getMessage());
            return ['success' => false, 'errors' => $errors];
        }
    }
    
    /**
     * Verify OTP
     */
    public function verifyOTP($email, $otp) {
        if (!isset($_SESSION['registration_email']) || $_SESSION['registration_email'] !== $email) {
            return ['success' => false, 'message' => 'Invalid verification session'];
        }
        
        if (!isset($_SESSION['registration_otp']) || !isset($_SESSION['otp_expiry'])) {
            return ['success' => false, 'message' => 'No verification code found'];
        }
        
        if (time() > $_SESSION['otp_expiry']) {
            return ['success' => false, 'message' => 'Verification code has expired'];
        }
        
        if ((string)$otp !== (string)$_SESSION['registration_otp']) {
            return ['success' => false, 'message' => 'Invalid verification code'];
        }
        
        // Update user's email_verified status if column exists
        try {
            $stmt = $this->db->prepare("UPDATE users SET email_verified = 1 WHERE email = ?");
            $stmt->execute([$email]);
        } catch (Exception $e) {
            // Column might not exist, ignore
        }
        
        // Clear OTP from session
        unset($_SESSION['registration_otp']);
        unset($_SESSION['otp_expiry']);
        
        return ['success' => true];
    }
    
    /**
     * Resend OTP
     */
    public function resendOTP($email) {
        if (!isset($_SESSION['registration_email']) || $_SESSION['registration_email'] !== $email) {
            return ['success' => false, 'message' => 'Invalid session'];
        }
        
        // Generate new OTP
        $otp = generateOTP();
        $_SESSION['registration_otp'] = $otp;
        $_SESSION['otp_expiry'] = time() + 600; // 10 minutes
        
        // Get user's first name from session data if available
        $firstName = $_SESSION['registration_data']['first_name'] ?? 'User';
        
        // Send OTP email
        sendOTPEmail($email, $otp, $firstName);
        
        return ['success' => true, 'message' => 'New verification code sent'];
    }
    
    /**
     * Logout user
     */
    public function logout() {
        // Clear all session variables
        $_SESSION = array();
        
        // Destroy the session cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        // Destroy the session
        session_destroy();
        
        return ['success' => true];
    }
    
    /**
     * Check if user is logged in
     */
    public function isLoggedIn() {
        // Just check if user_id exists in session
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }
    
    /**
     * Get current user data
     */
    public function getCurrentUser() {
        if (!$this->isLoggedIn()) {
            return null;
        }
        
        if (!$this->checkConnection()) {
            return null;
        }
        
        try {
            $stmt = $this->db->prepare("SELECT id, email, first_name, last_name, user_type, phone, created_at FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $this->logError("Get current user error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Check if user has specific role
     */
    public function hasRole($role) {
        if (!$this->isLoggedIn()) {
            return false;
        }
        
        return isset($_SESSION['user_type']) && $_SESSION['user_type'] === $role;
    }
    
    /**
     * Require authentication - redirect if not logged in
     */
    public function requireAuth() {
        if (!$this->isLoggedIn()) {
            header('Location: ' . SITE_URL . 'login.php');
            exit();
        }
        return true;
    }
    
    /**
     * Require specific role - redirect if not authorized
     */
    public function requireRole($role) {
        $this->requireAuth();
        
        if (!$this->hasRole($role)) {
            header('Location: ' . SITE_URL . 'dashboard.php');
            exit();
        }
        return true;
    }
}

/**
 * Generate OTP (One Time Password)
 */
if (!function_exists('generateOTP')) {
    function generateOTP($length = 6) {
        $otp = '';
        for ($i = 0; $i < $length; $i++) {
            $otp .= random_int(0, 9);
        }
        return $otp;
    }
}

/**
 * Send OTP email
 */
if (!function_exists('sendOTPEmail')) {
    function sendOTPEmail($email, $otp, $name = 'User') {
        $subject = "🔐 Your Verification Code - ProHandyman";
        
        $body = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Email Verification</title>
            <style>
                body {
                    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                    background: #f3f4f6;
                    margin: 0;
                    padding: 0;
                }
                .container {
                    max-width: 600px;
                    margin: 30px auto;
                    background: white;
                    border-radius: 10px;
                    overflow: hidden;
                    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
                }
                .header {
                    background: #667eea;
                    padding: 30px;
                    text-align: center;
                }
                .header h1 {
                    color: white;
                    margin: 0;
                    font-size: 28px;
                }
                .content {
                    padding: 30px;
                }
                .otp-code {
                    font-size: 36px;
                    font-weight: bold;
                    letter-spacing: 5px;
                    color: #667eea;
                    text-align: center;
                    padding: 20px;
                    background: #f0f4ff;
                    border-radius: 5px;
                    margin: 20px 0;
                }
                .footer {
                    background: #f9fafb;
                    padding: 20px;
                    text-align: center;
                    color: #6b7280;
                    font-size: 14px;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🔐 Email Verification</h1>
                </div>
                <div class='content'>
                    <p>Hello " . htmlspecialchars($name) . ",</p>
                    <p>Your verification code is:</p>
                    <div class='otp-code'>" . $otp . "</div>
                    <p>This code will expire in 10 minutes.</p>
                    <p>If you didn't request this code, please ignore this email.</p>
                </div>
                <div class='footer'>
                    <p>© " . date('Y') . " ProHandyman. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        return sendMailPHPMailer($email, $subject, $body);
    }
}

/**
 * Send welcome email
 */
if (!function_exists('sendWelcomeEmail')) {
    function sendWelcomeEmail($email, $name) {
        $subject = "🎉 Welcome to ProHandyman!";
        
        $body = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Welcome to ProHandyman</title>
            <style>
                body {
                    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                    background: #f3f4f6;
                    margin: 0;
                    padding: 0;
                }
                .container {
                    max-width: 600px;
                    margin: 30px auto;
                    background: white;
                    border-radius: 10px;
                    overflow: hidden;
                    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
                }
                .header {
                    background: #667eea;
                    padding: 30px;
                    text-align: center;
                }
                .header h1 {
                    color: white;
                    margin: 0;
                    font-size: 28px;
                }
                .content {
                    padding: 30px;
                    text-align: center;
                }
                .btn {
                    display: inline-block;
                    padding: 12px 30px;
                    background: #667eea;
                    color: white;
                    text-decoration: none;
                    border-radius: 5px;
                    margin-top: 20px;
                }
                .footer {
                    background: #f9fafb;
                    padding: 20px;
                    text-align: center;
                    color: #6b7280;
                    font-size: 14px;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🎉 Welcome to ProHandyman!</h1>
                </div>
                <div class='content'>
                    <h2>Hi " . htmlspecialchars($name) . "! 👋</h2>
                    <p>Your account has been successfully created and verified.</p>
                    <a href='" . SITE_URL . "login.php' class='btn'>Log In Now</a>
                </div>
                <div class='footer'>
                    <p>© " . date('Y') . " ProHandyman. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        return sendMailPHPMailer($email, $subject, $body);
    }
}

} // End of class_exists check

// ============================================
// GLOBAL HELPER FUNCTIONS
// ============================================

/**
 * Get Auth instance (singleton)
 */
if (!function_exists('getAuthInstance')) {
    function getAuthInstance() {
        static $auth_instance = null;
        if ($auth_instance === null) {
            $auth_instance = new Auth();
        }
        return $auth_instance;
    }
}

/**
 * Global helper function to check if user is logged in
 */
if (!function_exists('isLoggedIn')) {
    function isLoggedIn() {
        static $auth = null;
        if ($auth === null) {
            $auth = getAuthInstance();
        }
        return $auth->isLoggedIn();
    }
}

/**
 * Global helper function to check if user is admin
 */
if (!function_exists('isAdmin')) {
    function isAdmin() {
        static $auth = null;
        if ($auth === null) {
            $auth = getAuthInstance();
        }
        return $auth->hasRole('admin');
    }
}

/**
 * Global helper function to check if user is handyman
 */
if (!function_exists('isHandyman')) {
    function isHandyman() {
        static $auth = null;
        if ($auth === null) {
            $auth = getAuthInstance();
        }
        return $auth->hasRole('handyman');
    }
}

/**
 * Global helper function to check if user is homeowner
 */
if (!function_exists('isHomeowner')) {
    function isHomeowner() {
        static $auth = null;
        if ($auth === null) {
            $auth = getAuthInstance();
        }
        return $auth->hasRole('homeowner');
    }
}

/**
 * Global helper function to get current user
 */
if (!function_exists('getCurrentUser')) {
    function getCurrentUser() {
        static $auth = null;
        if ($auth === null) {
            $auth = getAuthInstance();
        }
        return $auth->getCurrentUser();
    }
}

/**
 * Global helper function to require authentication
 */
if (!function_exists('requireAuth')) {
    function requireAuth() {
        static $auth = null;
        if ($auth === null) {
            $auth = getAuthInstance();
        }
        return $auth->requireAuth();
    }
}

/**
 * Global helper function to require specific role
 */
if (!function_exists('requireRole')) {
    function requireRole($role) {
        static $auth = null;
        if ($auth === null) {
            $auth = getAuthInstance();
        }
        return $auth->requireRole($role);
    }
}

/**
 * Global helper function to logout
 */
if (!function_exists('logoutUser')) {
    function logoutUser() {
        static $auth = null;
        if ($auth === null) {
            $auth = getAuthInstance();
        }
        return $auth->logout();
    }
}

// ============================================
// DEBUG FUNCTION
// ============================================

/**
 * Debug function to test if auth functions are working
 */
if (!function_exists('testAuthFunctions')) {
    function testAuthFunctions() {
        $status = [
            'session_status' => session_status(),
            'session_id' => session_id(),
            'auth_class_exists' => class_exists('Auth'),
            'auth_instance_created' => function_exists('getAuthInstance'),
            'isLoggedIn_function_exists' => function_exists('isLoggedIn'),
            'isLoggedIn' => isLoggedIn(),
            'user_id' => $_SESSION['user_id'] ?? null,
            'user_type' => $_SESSION['user_type'] ?? null,
            'user_name' => $_SESSION['user_name'] ?? null,
            'last_activity' => $_SESSION['last_activity'] ?? null
        ];
        return $status;
    }
}
/**
 * Send password reset OTP email
 */
function sendPasswordResetOTPEmail($email, $otp, $name = 'User') {
    $subject = "Password Reset OTP - " . SITE_NAME;
    
    $message = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(145deg, #2563eb, #1d4ed8); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9fafb; padding: 30px; border: 1px solid #e5e7eb; border-radius: 0 0 10px 10px; }
            .otp-code { font-size: 36px; font-weight: bold; color: #2563eb; text-align: center; padding: 20px; background: white; border-radius: 10px; margin: 20px 0; letter-spacing: 5px; }
            .footer { text-align: center; margin-top: 20px; color: #6b7280; font-size: 14px; }
            .warning { background: #fef2f2; border: 1px solid #fee2e2; color: #991b1b; padding: 15px; border-radius: 8px; margin: 20px 0; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>Password Reset Request</h2>
            </div>
            <div class='content'>
                <p>Hello " . htmlspecialchars($name) . ",</p>
                <p>We received a request to reset your password for your " . SITE_NAME . " account. Use the following OTP code to proceed:</p>
                
                <div class='otp-code'>" . $otp . "</div>
                
                <div class='warning'>
                    <strong>⚠️ Security Notice:</strong>
                    <ul style='margin-top: 10px;'>
                        <li>This code will expire in 10 minutes</li>
                        <li>Never share this code with anyone</li>
                        <li>If you didn't request this, please ignore this email</li>
                    </ul>
                </div>
                
                <p>If you're having trouble, please contact our support team.</p>
                
                <p>Best regards,<br>" . SITE_NAME . " Team</p>
            </div>
            <div class='footer'>
                <p>&copy; " . date('Y') . " " . SITE_NAME . ". All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: " . SITE_NAME . " <noreply@" . $_SERVER['HTTP_HOST'] . ">\r\n";
    
    if (MAIL_DEV_MODE) {
        error_log("Password Reset OTP for $email: $otp");
        return true;
    }
    
    return mail($email, $subject, $message, $headers);
}
?>