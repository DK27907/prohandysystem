<?php
// includes/config/database.php

// Database configuration - ONLY DEFINE IF NOT ALREADY DEFINED
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
}

if (!defined('DB_NAME')) {
    define('DB_NAME', 'handyman_platform');
}

if (!defined('DB_USER')) {
    define('DB_USER', 'root'); // Change this to your MySQL username
}

if (!defined('DB_PASS')) {
    define('DB_PASS', ''); // Change this to your MySQL password
}

if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

/**
 * Database Class - Handles database connection
 * Provides multiple ways to access the connection for compatibility
 */
class Database {
    private $host = DB_HOST;
    private $db_name = DB_NAME;
    private $username = DB_USER;
    private $password = DB_PASS;
    private $charset = DB_CHARSET;
    
    // Public properties for direct access (used by Auth class)
    public $conn;
    public $pdo;
    public $db;
    
    // Static property for singleton pattern
    private static $instance = null;
    
    /**
     * Constructor - establishes database connection
     */
    public function __construct() {
        $this->connect();
    }
    
    /**
     * Establish database connection
     * @return PDO|null
     */
    private function connect() {
        try {
            $dsn = "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=" . $this->charset;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . $this->charset
            ];
            
            // Create PDO connection
            $connection = new PDO($dsn, $this->username, $this->password, $options);
            
            // Test the connection
            $connection->query("SELECT 1");
            
            // Set all connection properties for maximum compatibility
            $this->conn = $connection;
            $this->pdo = $connection;
            $this->db = $connection;
            
            return $connection;
            
        } catch (PDOException $e) {
            // Log the error
            error_log("Database connection failed in Database class: " . $e->getMessage());
            
            // Set all properties to null on failure
            $this->conn = null;
            $this->pdo = null;
            $this->db = null;
            
            return null;
        }
    }
    
    /**
     * Get the database connection
     * @return PDO|null
     */
    public function getConnection() {
        // If connection doesn't exist or is not valid, try to reconnect
        if (!$this->isConnected()) {
            $this->connect();
        }
        
        return $this->conn;
    }
    
    /**
     * Get PDO connection (alias for getConnection)
     * @return PDO|null
     */
    public function getPdo() {
        return $this->getConnection();
    }
    
    /**
     * Check if connection is valid
     * @return bool
     */
    public function isConnected() {
        if (!$this->conn) {
            return false;
        }
        
        try {
            $this->conn->query("SELECT 1");
            return true;
        } catch (PDOException $e) {
            error_log("Connection test failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Test the database connection
     * @return bool
     */
    public function testConnection() {
        try {
            $this->getConnection();
            return $this->isConnected();
        } catch (Exception $e) {
            error_log("Connection test error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Singleton pattern - get instance
     * @return Database
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Get connection from singleton
     * @return PDO|null
     */
    public static function getConnectionFromSingleton() {
        $instance = self::getInstance();
        return $instance->getConnection();
    }
}

// ============ GLOBAL CONNECTION SETUP ============

// Create database instance
$database = new Database();

// Get connection
$conn = $database->getConnection();
$pdo = $conn; // Alias for backward compatibility

// Make connections globally available in multiple ways
$GLOBALS['database'] = $database;
$GLOBALS['conn'] = $conn;
$GLOBALS['pdo'] = $conn;
$GLOBALS['db'] = $conn;

// Also set as global variables
global $database, $conn, $pdo, $db;

// Define function to get database connection easily
if (!function_exists('getDbConnection')) {
    function getDbConnection() {
        return Database::getConnectionFromSingleton();
    }
}

// Define function to get database instance
if (!function_exists('getDatabase')) {
    function getDatabase() {
        return Database::getInstance();
    }
}

// Optional: Test connection and display error if in development
if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
    if (!$database->isConnected()) {
        error_log("WARNING: Database connection is not active");
    }
}
?>