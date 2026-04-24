<?php
// dashboard/handyman/availability.php
ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'Manage Availability');
require_once '../../includes/config/constants.php';
require_once '../../includes/config/session.php';
require_once '../../includes/config/database.php';
require_once '../../includes/functions/profile_functions.php';

requireLogin();
if (!isHandyman()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$user = getUserProfile($user_id);
$message = '';
$message_type = '';

// ============== TABLE CREATION FUNCTIONS ==============

if (!function_exists('createHandymanSettingsTable')) {
    function createHandymanSettingsTable() {
        global $pdo;
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS handyman_settings (
                    id INT(11) AUTO_INCREMENT PRIMARY KEY,
                    handyman_id INT(11) NOT NULL UNIQUE,
                    emergency_available TINYINT(1) DEFAULT 0,
                    emergency_rate DECIMAL(10,2) DEFAULT 0.00,
                    emergency_notes TEXT,
                    business_name VARCHAR(255),
                    business_address TEXT,
                    business_phone VARCHAR(20),
                    years_experience INT(3),
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                    INDEX (handyman_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            return true;
        } catch (PDOException $e) {
            error_log("Error creating handyman_settings table: " . $e->getMessage());
            return false;
        }
    }
}

// ============== AVAILABILITY FUNCTIONS ==============

if (!function_exists('getHandymanAvailability')) {
    function getHandymanAvailability($handyman_id) {
        global $pdo;
        $availability = [];
        
        try {
            // Check if table exists
            $check = $pdo->query("SHOW TABLES LIKE 'handyman_availability'");
            if ($check->rowCount() == 0) {
                return [];
            }
            
            $stmt = $pdo->prepare("SELECT * FROM handyman_availability WHERE handyman_id = ?");
            $stmt->execute([$handyman_id]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Map numeric days (0-6) to string days for the UI
            $day_map = [
                0 => 'sunday',
                1 => 'monday',
                2 => 'tuesday',
                3 => 'wednesday',
                4 => 'thursday',
                5 => 'friday',
                6 => 'saturday'
            ];
            
            foreach ($results as $row) {
                $day_string = $day_map[$row['day_of_week']] ?? 'monday';
                $availability[$day_string] = [
                    'available' => (bool)$row['is_available'],
                    'start_time' => substr($row['start_time'], 0, 5),
                    'end_time' => substr($row['end_time'], 0, 5)
                ];
            }
            
            return $availability;
        } catch (PDOException $e) {
            error_log("Error getting availability: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('saveHandymanAvailability')) {
    function saveHandymanAvailability($handyman_id, $availability_data) {
        global $pdo;
        try {
            // Log the received data
            error_log("=== SAVE HANDYMAN AVAILABILITY START ===");
            error_log("Handyman ID: " . $handyman_id);
            error_log("Received availability data: " . print_r($availability_data, true));
            
            // Create table with correct column names
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS handyman_availability (
                    id INT(11) AUTO_INCREMENT PRIMARY KEY,
                    handyman_id INT(11) NOT NULL,
                    day_of_week TINYINT(1) NOT NULL,
                    start_time TIME NOT NULL,
                    end_time TIME NOT NULL,
                    is_available TINYINT(1) DEFAULT 1,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                    INDEX (handyman_id),
                    UNIQUE KEY unique_handyman_day (handyman_id, day_of_week)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            
            // Map string days to numeric values (0-6)
            // 0 = Sunday, 1 = Monday, 2 = Tuesday, 3 = Wednesday, 4 = Thursday, 5 = Friday, 6 = Saturday
            $day_to_number = [
                'sunday' => 0,
                'monday' => 1,
                'tuesday' => 2,
                'wednesday' => 3,
                'thursday' => 4,
                'friday' => 5,
                'saturday' => 6
            ];
            
            // Begin transaction
            $pdo->beginTransaction();
            
            // First, get all existing records to see what we're working with
            $stmt = $pdo->prepare("SELECT day_of_week, is_available FROM handyman_availability WHERE handyman_id = ?");
            $stmt->execute([$handyman_id]);
            $existing = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            error_log("Existing records before update: " . print_r($existing, true));
            
            // Process each day
            foreach ($day_to_number as $day_string => $day_of_week) {
                // Default values
                $is_available = 0;
                $start_time = '09:00:00';
                $end_time = '17:00:00';
                
                // Check if data exists for this day in the submitted form
                if (isset($availability_data[$day_string])) {
                    $day_settings = $availability_data[$day_string];
                    error_log("Processing $day_string: " . print_r($day_settings, true));
                    
                    // IMPORTANT: Check if available is set
                    if (isset($day_settings['available'])) {
                        // Convert to integer (0 or 1) - handle both string and integer values
                        $is_available = intval($day_settings['available']);
                        error_log("$day_string available value: " . $is_available . " (original: " . $day_settings['available'] . ")");
                    } else {
                        // If available is not set, default to 0 (unavailable)
                        error_log("$day_string has no available field set, defaulting to 0");
                        $is_available = 0;
                    }
                    
                    // Set times
                    if (isset($day_settings['start_time']) && !empty($day_settings['start_time'])) {
                        $start_time = $day_settings['start_time'];
                        if (strlen($start_time) == 5) {
                            $start_time .= ':00';
                        }
                    }
                    
                    if (isset($day_settings['end_time']) && !empty($day_settings['end_time'])) {
                        $end_time = $day_settings['end_time'];
                        if (strlen($end_time) == 5) {
                            $end_time .= ':00';
                        }
                    }
                } else {
                    error_log("WARNING: No data for $day_string in form submission, using defaults");
                }
                
                error_log("Saving $day_string (day $day_of_week) - available: $is_available, start: $start_time, end: $end_time");
                
                // Check if record exists
                $stmt = $pdo->prepare("SELECT id FROM handyman_availability WHERE handyman_id = ? AND day_of_week = ?");
                $stmt->execute([$handyman_id, $day_of_week]);
                $existing_record = $stmt->fetch();
                
                if ($existing_record) {
                    // Update existing
                    $stmt = $pdo->prepare("
                        UPDATE handyman_availability 
                        SET start_time = ?, end_time = ?, is_available = ?, updated_at = NOW()
                        WHERE handyman_id = ? AND day_of_week = ?
                    ");
                    $result = $stmt->execute([$start_time, $end_time, $is_available, $handyman_id, $day_of_week]);
                    error_log("Updated $day_string: " . ($result ? "SUCCESS" : "FAILED"));
                } else {
                    // Insert new
                    $stmt = $pdo->prepare("
                        INSERT INTO handyman_availability (handyman_id, day_of_week, start_time, end_time, is_available)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $result = $stmt->execute([$handyman_id, $day_of_week, $start_time, $end_time, $is_available]);
                    error_log("Inserted $day_string: " . ($result ? "SUCCESS" : "FAILED"));
                }
                
                if (!$result) {
                    throw new Exception("Failed to save availability for day: $day_string");
                }
            }
            
            // Verify what was saved
            $stmt = $pdo->prepare("SELECT day_of_week, is_available FROM handyman_availability WHERE handyman_id = ? ORDER BY day_of_week");
            $stmt->execute([$handyman_id]);
            $after = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            error_log("Records after update: " . print_r($after, true));
            
            $pdo->commit();
            error_log("=== SAVE HANDYMAN AVAILABILITY SUCCESS ===");
            return true;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("=== SAVE HANDYMAN AVAILABILITY ERROR ===");
            error_log("Error: " . $e->getMessage());
            error_log("Stack trace: " . $e->getTraceAsString());
            return false;
        }
    }
}

// ============== TIME OFF FUNCTIONS ==============

if (!function_exists('getTimeOffPeriods')) {
    function getTimeOffPeriods($handyman_id) {
        global $pdo;
        try {
            // Create table if not exists with your exact schema
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS handyman_time_off (
                    id INT(11) AUTO_INCREMENT PRIMARY KEY,
                    handyman_id INT(11) NOT NULL,
                    start_date DATE NOT NULL,
                    end_date DATE NOT NULL,
                    reason TEXT,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX (handyman_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            
            $stmt = $pdo->prepare("
                SELECT * FROM handyman_time_off 
                WHERE handyman_id = ? AND end_date >= CURDATE()
                ORDER BY start_date ASC
            ");
            $stmt->execute([$handyman_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error getting time off: " . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('addTimeOffPeriod')) {
    function addTimeOffPeriod($handyman_id, $start_date, $end_date, $reason = '') {
        global $pdo;
        try {
            $stmt = $pdo->prepare("
                INSERT INTO handyman_time_off (handyman_id, start_date, end_date, reason)
                VALUES (?, ?, ?, ?)
            ");
            return $stmt->execute([$handyman_id, $start_date, $end_date, $reason]);
        } catch (PDOException $e) {
            error_log("Error adding time off: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('deleteTimeOffPeriod')) {
    function deleteTimeOffPeriod($handyman_id, $time_off_id) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("DELETE FROM handyman_time_off WHERE id = ? AND handyman_id = ?");
            return $stmt->execute([$time_off_id, $handyman_id]);
        } catch (PDOException $e) {
            error_log("Error deleting time off: " . $e->getMessage());
            return false;
        }
    }
}

// ============== EMERGENCY SETTINGS FUNCTIONS ==============

if (!function_exists('getEmergencySettings')) {
    function getEmergencySettings($handyman_id) {
        global $pdo;
        try {
            createHandymanSettingsTable();
            
            $stmt = $pdo->prepare("SELECT * FROM handyman_settings WHERE handyman_id = ?");
            $stmt->execute([$handyman_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                return [
                    'emergency_available' => (int)$result['emergency_available'],
                    'emergency_rate' => (float)$result['emergency_rate'],
                    'emergency_notes' => $result['emergency_notes'] ?? ''
                ];
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO handyman_settings (handyman_id, emergency_available, emergency_rate, emergency_notes)
                    VALUES (?, 0, 0.00, '')
                ");
                $stmt->execute([$handyman_id]);
                
                return [
                    'emergency_available' => 0,
                    'emergency_rate' => 0.00,
                    'emergency_notes' => ''
                ];
            }
        } catch (PDOException $e) {
            error_log("Error getting emergency settings: " . $e->getMessage());
            return ['emergency_available' => 0, 'emergency_rate' => 0.00, 'emergency_notes' => ''];
        }
    }
}

if (!function_exists('updateEmergencySettings')) {
    function updateEmergencySettings($handyman_id, $emergency_available, $emergency_rate, $emergency_notes) {
        global $pdo;
        try {
            createHandymanSettingsTable();
            
            $stmt = $pdo->prepare("SELECT id FROM handyman_settings WHERE handyman_id = ?");
            $stmt->execute([$handyman_id]);
            $exists = $stmt->fetch();
            
            if ($exists) {
                $stmt = $pdo->prepare("
                    UPDATE handyman_settings 
                    SET emergency_available = ?, 
                        emergency_rate = ?, 
                        emergency_notes = ?,
                        updated_at = NOW()
                    WHERE handyman_id = ?
                ");
                return $stmt->execute([$emergency_available, $emergency_rate, $emergency_notes, $handyman_id]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO handyman_settings 
                    (handyman_id, emergency_available, emergency_rate, emergency_notes) 
                    VALUES (?, ?, ?, ?)
                ");
                return $stmt->execute([$handyman_id, $emergency_available, $emergency_rate, $emergency_notes]);
            }
        } catch (PDOException $e) {
            error_log("Error updating emergency settings: " . $e->getMessage());
            return false;
        }
    }
}

// ============== AJAX HANDLER ==============
if (isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    try {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'update_availability':
                    $availability_data = $_POST['availability'] ?? [];
                    
                    // Log received data for debugging
                    error_log("=== AJAX UPDATE AVAILABILITY ===");
                    error_log("Raw POST data: " . print_r($_POST, true));
                    error_log("Availability data: " . print_r($availability_data, true));
                    
                    $success = saveHandymanAvailability($user_id, $availability_data);
                    
                    if ($success) {
                        $availability = getHandymanAvailability($user_id);
                        $time_off_periods = getTimeOffPeriods($user_id);
                        
                        // Calculate available days
                        $available_days = 0;
                        foreach ($availability as $day) {
                            if ($day['available']) {
                                $available_days++;
                            }
                        }
                        
                        echo json_encode([
                            'success' => true,
                            'message' => 'Availability settings updated successfully!',
                            'availability' => $availability,
                            'time_off' => $time_off_periods,
                            'stats' => [
                                'available_days' => $available_days
                            ]
                        ]);
                    } else {
                        echo json_encode([
                            'success' => false,
                            'message' => 'Failed to update availability settings.'
                        ]);
                    }
                    exit;
                    
                case 'add_time_off':
                    $start_date = $_POST['start_date'] ?? '';
                    $end_date = $_POST['end_date'] ?? '';
                    $reason = $_POST['reason'] ?? '';
                    
                    if (!empty($start_date) && !empty($end_date)) {
                        if (strtotime($end_date) >= strtotime($start_date)) {
                            $success = addTimeOffPeriod($user_id, $start_date, $end_date, $reason);
                            
                            if ($success) {
                                $time_off_periods = getTimeOffPeriods($user_id);
                                $availability = getHandymanAvailability($user_id);
                                
                                echo json_encode([
                                    'success' => true,
                                    'message' => 'Time off period added successfully!',
                                    'time_off' => $time_off_periods,
                                    'availability' => $availability,
                                    'stats' => [
                                        'time_off_count' => count($time_off_periods)
                                    ]
                                ]);
                            } else {
                                echo json_encode([
                                    'success' => false,
                                    'message' => 'Failed to add time off period.'
                                ]);
                            }
                        } else {
                            echo json_encode([
                                'success' => false,
                                'message' => 'End date must be after or equal to start date.'
                            ]);
                        }
                    } else {
                        echo json_encode([
                            'success' => false,
                            'message' => 'Please select both start and end dates.'
                        ]);
                    }
                    exit;
                    
                case 'delete_time_off':
                    $time_off_id = $_POST['time_off_id'] ?? 0;
                    
                    if ($time_off_id > 0) {
                        $success = deleteTimeOffPeriod($user_id, $time_off_id);
                        
                        if ($success) {
                            $time_off_periods = getTimeOffPeriods($user_id);
                            
                            echo json_encode([
                                'success' => true,
                                'message' => 'Time off period removed successfully!',
                                'time_off' => $time_off_periods,
                                'stats' => [
                                    'time_off_count' => count($time_off_periods)
                                ]
                            ]);
                        } else {
                            echo json_encode([
                                'success' => false,
                                'message' => 'Failed to remove time off period.'
                            ]);
                        }
                    }
                    exit;
                    
                case 'update_emergency':
                    $emergency_available = isset($_POST['emergency_available']) ? 1 : 0;
                    $emergency_rate = floatval($_POST['emergency_rate'] ?? 0);
                    $emergency_notes = $_POST['emergency_notes'] ?? '';
                    
                    $success = updateEmergencySettings($user_id, $emergency_available, $emergency_rate, $emergency_notes);
                    
                    if ($success) {
                        $emergency_settings = getEmergencySettings($user_id);
                        
                        echo json_encode([
                            'success' => true,
                            'message' => 'Emergency settings updated successfully!',
                            'emergency' => $emergency_settings
                        ]);
                    } else {
                        echo json_encode([
                            'success' => false,
                            'message' => 'Failed to update emergency settings.'
                        ]);
                    }
                    exit;
                    
                case 'refresh_data':
                    $availability = getHandymanAvailability($user_id);
                    $time_off_periods = getTimeOffPeriods($user_id);
                    $emergency_settings = getEmergencySettings($user_id);
                    
                    // Calculate available days
                    $available_days = 0;
                    foreach ($availability as $day) {
                        if ($day['available']) {
                            $available_days++;
                        }
                    }
                    
                    echo json_encode([
                        'success' => true,
                        'availability' => $availability,
                        'time_off' => $time_off_periods,
                        'emergency' => $emergency_settings,
                        'stats' => [
                            'available_days' => $available_days,
                            'time_off_count' => count($time_off_periods),
                            'emergency_available' => $emergency_settings['emergency_available'] ? 'Yes' : 'No',
                            'emergency_rate' => '$' . number_format($emergency_settings['emergency_rate'], 0)
                        ]
                    ]);
                    exit;
            }
        }
    } catch (Exception $e) {
        error_log("AJAX Error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
        exit;
    }
}

// ============== GET CURRENT DATA ==============

// Get current availability
$availability = getHandymanAvailability($user_id);
$time_off_periods = getTimeOffPeriods($user_id);
$emergency_settings = getEmergencySettings($user_id);

// Handle regular form submissions (non-AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['ajax'])) {
    try {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'update_availability':
                    $availability_data = $_POST['availability'] ?? [];
                    $success = saveHandymanAvailability($user_id, $availability_data);
                    if ($success) {
                        $message = 'Availability settings updated successfully!';
                        $message_type = 'success';
                        $availability = getHandymanAvailability($user_id);
                    } else {
                        $message = 'Failed to update availability settings. Please try again.';
                        $message_type = 'danger';
                    }
                    break;
                    
                case 'add_time_off':
                    $start_date = $_POST['start_date'] ?? '';
                    $end_date = $_POST['end_date'] ?? '';
                    $reason = $_POST['reason'] ?? '';
                    
                    if (!empty($start_date) && !empty($end_date)) {
                        if (strtotime($end_date) >= strtotime($start_date)) {
                            $success = addTimeOffPeriod($user_id, $start_date, $end_date, $reason);
                            if ($success) {
                                $message = 'Time off period added successfully!';
                                $message_type = 'success';
                                $time_off_periods = getTimeOffPeriods($user_id);
                            } else {
                                $message = 'Failed to add time off period.';
                                $message_type = 'danger';
                            }
                        } else {
                            $message = 'End date must be after or equal to start date.';
                            $message_type = 'warning';
                        }
                    } else {
                        $message = 'Please select both start and end dates.';
                        $message_type = 'warning';
                    }
                    break;
                    
                case 'delete_time_off':
                    $time_off_id = $_POST['time_off_id'] ?? 0;
                    if ($time_off_id > 0) {
                        $success = deleteTimeOffPeriod($user_id, $time_off_id);
                        if ($success) {
                            $message = 'Time off period removed successfully!';
                            $message_type = 'success';
                            $time_off_periods = getTimeOffPeriods($user_id);
                        } else {
                            $message = 'Failed to remove time off period.';
                            $message_type = 'danger';
                        }
                    }
                    break;
                    
                case 'update_emergency_settings':
                    $emergency_available = isset($_POST['emergency_available']) ? 1 : 0;
                    $emergency_rate = floatval($_POST['emergency_rate'] ?? 0);
                    $emergency_notes = $_POST['emergency_notes'] ?? '';
                    
                    $success = updateEmergencySettings($user_id, $emergency_available, $emergency_rate, $emergency_notes);
                    if ($success) {
                        $message = 'Emergency settings updated successfully!';
                        $message_type = 'success';
                        $emergency_settings = getEmergencySettings($user_id);
                    } else {
                        $message = 'Failed to update emergency settings.';
                        $message_type = 'danger';
                    }
                    break;
            }
        }
    } catch (Exception $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'danger';
        error_log("Availability error: " . $e->getMessage());
    }
}

// Default availability structure if none exists
if (empty($availability)) {
    $availability = [
        'monday' => ['available' => 1, 'start_time' => '09:00', 'end_time' => '17:00'],
        'tuesday' => ['available' => 1, 'start_time' => '09:00', 'end_time' => '17:00'],
        'wednesday' => ['available' => 1, 'start_time' => '09:00', 'end_time' => '17:00'],
        'thursday' => ['available' => 1, 'start_time' => '09:00', 'end_time' => '17:00'],
        'friday' => ['available' => 1, 'start_time' => '09:00', 'end_time' => '17:00'],
        'saturday' => ['available' => 0, 'start_time' => '10:00', 'end_time' => '14:00'],
        'sunday' => ['available' => 0, 'start_time' => '10:00', 'end_time' => '14:00']
    ];
}

require_once '../../includes/components/header.php';
?>

<!-- ALL YOUR EXISTING CSS STYLES - KEEP EXACTLY AS IS -->
<style>
:root {
    --availability-primary: #3498db;
    --availability-success: #27ae60;
    --availability-warning: #f39c12;
    --availability-danger: #e74c3c;
    --availability-info: #3498db;
    --availability-light: #ecf0f1;
    --availability-dark: #2c3e50;
    --pro-logo-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --calendar-available: #27ae60;
    --calendar-unavailable: #e74c3c;
    --calendar-timeoff: #f39c12;
    --calendar-today: #3498db;
    --calendar-weekend: #f8f9fa;
}

.availability-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

/* Header Styles with ProHandyman Logo */
.availability-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 20px;
    padding: 30px;
    color: white;
    margin-bottom: 30px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 20px 40px rgba(102,126,234,0.3);
}

.availability-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

.availability-header::after {
    content: 'ProHandyman';
    position: absolute;
    bottom: 10px;
    right: 20px;
    font-size: 3rem;
    font-weight: 800;
    opacity: 0.1;
    color: white;
    text-transform: uppercase;
    letter-spacing: 5px;
    pointer-events: none;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.header-icon {
    width: 80px;
    height: 80px;
    background: rgba(255,255,255,0.2);
    backdrop-filter: blur(10px);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2.5rem;
    margin-bottom: 15px;
    border: 2px solid rgba(255,255,255,0.3);
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
}

/* Brand Watermark */
.brand-watermark {
    position: relative;
    overflow: hidden;
}

.brand-watermark::after {
    content: 'PRO';
    position: absolute;
    bottom: 5px;
    right: 10px;
    font-size: 1.5rem;
    font-weight: 700;
    opacity: 0.1;
    color: inherit;
    pointer-events: none;
}

/* Card Styles */
.availability-card {
    background: white;
    border-radius: 15px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transition: all 0.3s ease;
    border: 1px solid rgba(0,0,0,0.03);
    position: relative;
    overflow: hidden;
}

.availability-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 30px rgba(102,126,234,0.15);
}

.availability-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: var(--pro-logo-gradient);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.availability-card:hover::before {
    opacity: 1;
}

.card-title {
    font-size: 1.25rem;
    font-weight: 600;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f0f0;
    display: flex;
    align-items: center;
}

.card-title i {
    margin-right: 10px;
    color: #667eea;
}

/* Day Schedule Styles */
.day-schedule {
    background: #f8f9fa;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    border: 1px solid transparent;
    position: relative;
    overflow: hidden;
}

.day-schedule:hover {
    background: white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    border-color: #667eea;
}

.day-schedule::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, transparent 50%, rgba(102,126,234,0.1) 50%);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.day-schedule:hover::before {
    opacity: 1;
}

.day-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 15px;
}

.day-name {
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--availability-dark);
    display: flex;
    align-items: center;
}

.day-name i {
    margin-right: 10px;
    color: #667eea;
}

.availability-toggle {
    display: flex;
    align-items: center;
    gap: 10px;
}

.availability-toggle .form-check-input {
    width: 50px;
    height: 25px;
    cursor: pointer;
}

.availability-toggle .form-check-input:checked {
    background-color: var(--availability-success);
    border-color: var(--availability-success);
}

.time-range {
    display: flex;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.time-input-group {
    flex: 1;
    min-width: 140px;
}

.time-input-group label {
    display: block;
    font-size: 0.85rem;
    color: #7f8c8d;
    margin-bottom: 5px;
}

.time-input-group input[type="time"] {
    width: 100%;
    padding: 10px 15px;
    border: 2px solid #e0e0e0;
    border-radius: 10px;
    font-size: 0.95rem;
    transition: all 0.3s ease;
}

.time-input-group input[type="time"]:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.time-input-group input[type="time"]:disabled {
    background-color: #f5f5f5;
    cursor: not-allowed;
}

/* Time Off Styles */
.time-off-item {
    background: #f8f9fa;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 15px;
    border-left: 4px solid var(--availability-warning);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.time-off-item:hover {
    background: white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
}

.time-off-item::before {
    content: '⏰';
    position: absolute;
    bottom: 5px;
    right: 10px;
    font-size: 2rem;
    opacity: 0.1;
}

.time-off-dates {
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--availability-dark);
    margin-bottom: 8px;
}

.time-off-dates i {
    margin-right: 10px;
    color: var(--availability-warning);
}

.time-off-reason {
    color: #7f8c8d;
    margin-bottom: 15px;
    font-style: italic;
}

.time-off-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}

/* Emergency Settings */
.emergency-setting {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    border-radius: 12px;
    padding: 20px;
    color: white;
    margin-bottom: 15px;
    position: relative;
    overflow: hidden;
}

.emergency-setting::before {
    content: '⚠️';
    position: absolute;
    bottom: 5px;
    right: 10px;
    font-size: 3rem;
    opacity: 0.2;
}

.emergency-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 15px;
}

.emergency-header h6 {
    margin: 0;
    font-size: 1.1rem;
    font-weight: 600;
}

.emergency-rate {
    font-size: 1.5rem;
    font-weight: 700;
}

/* Button Styles */
.btn-save {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    padding: 12px 30px;
    border-radius: 50px;
    font-weight: 600;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.btn-save:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
    color: white;
}

.btn-save::after {
    content: 'PRO';
    position: absolute;
    top: 50%;
    right: -20px;
    transform: translateY(-50%);
    font-size: 0.7rem;
    font-weight: 800;
    background: rgba(255,255,255,0.2);
    padding: 2px 8px;
    border-radius: 20px;
    opacity: 0;
    transition: opacity 0.3s ease;
}

.btn-save:hover::after {
    opacity: 1;
    right: 10px;
}

.btn-outline-save {
    background: transparent;
    color: #667eea;
    border: 2px solid #667eea;
    padding: 10px 25px;
    border-radius: 50px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn-outline-save:hover {
    background: #667eea;
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(102,126,234,0.3);
}

.btn-add-timeoff {
    background: linear-gradient(135deg, #f39c12 0%, #f1c40f 100%);
    color: white;
    border: none;
    padding: 12px 25px;
    border-radius: 50px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn-add-timeoff:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(243,156,18,0.3);
    color: white;
}

.btn-remove {
    background: var(--availability-danger);
    color: white;
    border: none;
    padding: 8px 15px;
    border-radius: 50px;
    font-size: 0.9rem;
    transition: all 0.3s ease;
}

.btn-remove:hover {
    background: #c0392b;
    transform: translateY(-2px);
    box-shadow: 0 5px 10px rgba(231,76,60,0.3);
    color: white;
}

/* Status Indicators */
.status-badge {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 500;
}

.status-available {
    background: rgba(39, 174, 96, 0.1);
    color: #27ae60;
}

.status-unavailable {
    background: rgba(231, 76, 60, 0.1);
    color: #e74c3c;
}

.status-limited {
    background: rgba(243, 156, 18, 0.1);
    color: #f39c12;
}

/* Stats Cards */
.stat-card-mini {
    background: #f8f9fa;
    border-radius: 12px;
    padding: 15px;
    text-align: center;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.stat-card-mini:hover {
    background: white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transform: translateY(-3px);
}

.stat-card-mini::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: var(--pro-logo-gradient);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.stat-card-mini:hover::before {
    opacity: 1;
}

.stat-value-mini {
    font-size: 1.8rem;
    font-weight: 700;
    color: #667eea;
    line-height: 1.2;
}

.stat-label-mini {
    font-size: 0.85rem;
    color: #7f8c8d;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Modal Styles */
.modal-availability {
    border-radius: 20px;
    border: none;
}

.modal-availability .modal-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 20px 20px 0 0;
    padding: 20px 25px;
}

.modal-availability .modal-header .btn-close {
    filter: brightness(0) invert(1);
}

.modal-availability .modal-body {
    padding: 25px;
}

.modal-availability .modal-footer {
    border-top: 1px solid #ecf0f1;
    padding: 15px 25px;
}

/* Form Controls */
.form-control-modern {
    border: 2px solid #e0e0e0;
    border-radius: 10px;
    padding: 12px 15px;
    transition: all 0.3s ease;
    width: 100%;
}

.form-control-modern:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.form-control-modern.error {
    border-color: var(--availability-danger);
}

/* Week View Grid */
.week-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 10px;
    margin-bottom: 20px;
}

.week-day-card {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 15px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s ease;
}

.week-day-card:hover {
    background: white;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    transform: translateY(-3px);
}

.week-day-card.active {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.week-day-name {
    font-weight: 600;
    margin-bottom: 5px;
}

.week-day-status {
    font-size: 0.8rem;
    padding: 3px 8px;
    border-radius: 50px;
    display: inline-block;
}

/* Responsive */
@media (max-width: 768px) {
    .availability-header {
        padding: 20px;
    }
    
    .header-icon {
        width: 60px;
        height: 60px;
        font-size: 2rem;
    }
    
    .time-range {
        flex-direction: column;
        gap: 10px;
    }
    
    .time-input-group {
        width: 100%;
    }
    
    .week-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .day-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
}

/* Loading Animation */
@keyframes pulse {
    0% { opacity: 1; }
    50% { opacity: 0.5; }
    100% { opacity: 1; }
}

.loading {
    animation: pulse 1.5s infinite;
}

/* Tooltip Styles */
.custom-tooltip {
    position: relative;
    display: inline-block;
}

.custom-tooltip:hover::after {
    content: attr(data-tooltip);
    position: absolute;
    bottom: 100%;
    left: 50%;
    transform: translateX(-50%);
    background: var(--availability-dark);
    color: white;
    padding: 5px 10px;
    border-radius: 5px;
    font-size: 0.8rem;
    white-space: nowrap;
    z-index: 1000;
}

/* ===== ENHANCED CALENDAR STYLES WITH PROHANDYMAN BRANDING ===== */
.calendar-preview {
    background: white;
    border-radius: 20px;
    padding: 25px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.08);
    position: relative;
    overflow: hidden;
}

.calendar-preview::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(102,126,234,0.03) 0%, transparent 70%);
    animation: rotate 30s linear infinite;
    z-index: 0;
}

.calendar-preview::after {
    content: 'ProHandyman';
    position: absolute;
    bottom: 10px;
    right: 20px;
    font-size: 2rem;
    font-weight: 800;
    opacity: 0.05;
    color: #667eea;
    text-transform: uppercase;
    letter-spacing: 3px;
    pointer-events: none;
    z-index: 0;
}

.calendar-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
    position: relative;
    z-index: 1;
}

.calendar-header h5 {
    font-size: 1.3rem;
    font-weight: 700;
    color: var(--availability-dark);
    background: linear-gradient(135deg, #667eea, #764ba2);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    margin: 0;
}

.calendar-header button {
    background: white;
    border: 2px solid #e0e0e0;
    color: #667eea;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
}

.calendar-header button:hover {
    background: var(--pro-logo-gradient);
    border-color: transparent;
    color: white;
    transform: scale(1.1);
}

.calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 8px;
    position: relative;
    z-index: 1;
}

.calendar-grid .text-center.fw-bold {
    color: #667eea;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 10px 0;
    background: rgba(102,126,234,0.05);
    border-radius: 8px;
}

.calendar-day {
    aspect-ratio: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f8f9fa;
    border-radius: 12px;
    font-size: 0.95rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    border: 2px solid transparent;
}

.calendar-day:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(102,126,234,0.2);
    border-color: #667eea;
}

.calendar-day.available {
    background: rgba(39, 174, 96, 0.15);
    color: #27ae60;
    font-weight: 600;
    border-color: rgba(39, 174, 96, 0.3);
}

.calendar-day.available:hover {
    background: rgba(39, 174, 96, 0.25);
    box-shadow: 0 5px 15px rgba(39, 174, 96, 0.3);
}

.calendar-day.unavailable {
    background: rgba(231, 76, 60, 0.15);
    color: #e74c3c;
    border-color: rgba(231, 76, 60, 0.3);
}

.calendar-day.unavailable:hover {
    background: rgba(231, 76, 60, 0.25);
    box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
}

.calendar-day.today {
    border: 3px solid #667eea;
    font-weight: 800;
    position: relative;
}

.calendar-day.today::after {
    content: 'TODAY';
    position: absolute;
    top: 2px;
    right: 2px;
    font-size: 0.5rem;
    font-weight: 700;
    color: #667eea;
    background: white;
    padding: 2px 4px;
    border-radius: 4px;
    opacity: 0.8;
}

/* Weekend days styling */
.calendar-day[data-weekend="true"] {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
}

/* Calendar legend */
.calendar-legend {
    display: flex;
    gap: 20px;
    justify-content: center;
    margin-top: 20px;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 50px;
    position: relative;
    z-index: 1;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.9rem;
}

.legend-color {
    width: 20px;
    height: 20px;
    border-radius: 6px;
}

.legend-color.available {
    background: rgba(39, 174, 96, 0.3);
    border: 2px solid #27ae60;
}

.legend-color.unavailable {
    background: rgba(231, 76, 60, 0.3);
    border: 2px solid #e74c3c;
}

.legend-color.timeoff {
    background: rgba(243, 156, 18, 0.3);
    border: 2px solid #f39c12;
}

.legend-color.today {
    background: white;
    border: 2px solid #667eea;
    position: relative;
}

/* Summary Stats */
.summary-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 25px;
    position: relative;
    z-index: 1;
}

.summary-item {
    background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
    border-radius: 15px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 5px 15px rgba(0,0,0,0.03);
    border: 1px solid rgba(0,0,0,0.03);
    transition: all 0.3s ease;
}

.summary-item:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(102,126,234,0.1);
}

.summary-item.available:hover {
    background: linear-gradient(135deg, #f0fff4 0%, #ffffff 100%);
}

.summary-item.unavailable:hover {
    background: linear-gradient(135deg, #fff5f5 0%, #ffffff 100%);
}

.summary-item.timeoff:hover {
    background: linear-gradient(135deg, #fff9e6 0%, #ffffff 100%);
}

.summary-label {
    font-size: 0.9rem;
    color: #7f8c8d;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.summary-value {
    font-size: 2rem;
    font-weight: 800;
    color: var(--availability-dark);
    line-height: 1.2;
}

.summary-item.available .summary-value {
    color: #27ae60;
}

.summary-item.unavailable .summary-value {
    color: #e74c3c;
}

.summary-item.timeoff .summary-value {
    color: #f39c12;
}

/* Info Box */
.info-box {
    background: #f8f9fa;
    border-radius: 12px;
    padding: 15px;
    margin-top: 15px;
    border-left: 4px solid #667eea;
    position: relative;
    overflow: hidden;
}

.info-box::after {
    content: 'PRO';
    position: absolute;
    bottom: 5px;
    right: 10px;
    font-size: 1rem;
    font-weight: 700;
    opacity: 0.1;
    color: #667eea;
}

.info-box.warning {
    border-left-color: #f39c12;
    background: #fff9e6;
}

.info-box.success {
    border-left-color: #27ae60;
    background: #f0fff4;
}

.info-box.danger {
    border-left-color: #e74c3c;
    background: #fff5f5;
}

/* Toast Notifications */
.toast-notification {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 9999;
    min-width: 300px;
    background: white;
    border-radius: 10px;
    padding: 15px 20px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.15);
    display: none;
    animation: slideIn 0.3s ease;
    border-left: 4px solid transparent;
}

.toast-notification.show {
    display: block;
}

.toast-notification.success {
    border-left-color: #27ae60;
}

.toast-notification.error {
    border-left-color: #e74c3c;
}

.toast-notification.warning {
    border-left-color: #f39c12;
}

@keyframes slideIn {
    from {
        transform: translateX(100%);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}

/* Loading Overlay */
.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255,255,255,0.8);
    backdrop-filter: blur(5px);
    z-index: 10000;
    display: none;
    justify-content: center;
    align-items: center;
}

.loading-overlay.show {
    display: flex;
}

.loading-spinner {
    width: 60px;
    height: 60px;
    border: 5px solid #f3f3f3;
    border-top: 5px solid #667eea;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

.loading-spinner::after {
    content: 'PRO';
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    font-size: 0.8rem;
    font-weight: 700;
    color: #667eea;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
</style>

<!-- Toast Notification Container -->
<div id="toastNotification" class="toast-notification">
    <div class="d-flex align-items-center">
        <i class="fas fa-check-circle me-2" id="toastIcon"></i>
        <div id="toastMessage" class="flex-grow-1"></div>
        <button type="button" class="btn-close" onclick="hideToast()"></button>
    </div>
</div>

<!-- Loading Overlay -->
<div id="loadingOverlay" class="loading-overlay">
    <div class="loading-spinner"></div>
</div>

<div class="availability-container">
    <!-- Header with ProHandyman branding -->
    <div class="availability-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <div class="header-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <h1 class="display-6 mb-2">Manage Your Availability</h1>
                <p class="lead mb-0">
                    Set your working hours and time off to let homeowners know when you're available for jobs.
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <div class="d-flex justify-content-md-end gap-2">
                    <a href="<?php echo url('dashboard/handyman/dashboard.php'); ?>" class="btn btn-outline-light">
                        <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Display Messages (for non-AJAX) -->
    <?php if ($message && !isset($_POST['ajax'])): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
            <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Quick Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-value-mini" id="statAvailableDays">
                    <?php
                    $available_days = 0;
                    foreach ($availability as $day => $settings) {
                        if (isset($settings['available']) && $settings['available']) {
                            $available_days++;
                        }
                    }
                    echo $available_days;
                    ?>
                </div>
                <div class="stat-label-mini">Available Days/Week</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-value-mini" id="statTimeOffCount">
                    <?php echo count($time_off_periods); ?>
                </div>
                <div class="stat-label-mini">Time Off Periods</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-value-mini" id="statEmergencyAvailable">
                    <?php echo isset($emergency_settings['emergency_available']) && $emergency_settings['emergency_available'] ? 'Yes' : 'No'; ?>
                </div>
                <div class="stat-label-mini">Emergency Available</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card-mini">
                <div class="stat-value-mini" id="statEmergencyRate">
                    <?php echo isset($emergency_settings['emergency_rate']) ? '$' . number_format($emergency_settings['emergency_rate'], 0) : '$0'; ?>
                </div>
                <div class="stat-label-mini">Emergency Rate</div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="row">
        <!-- Left Column - Weekly Schedule -->
        <div class="col-lg-8">
            <div class="availability-card">
                <div class="card-title">
                    <i class="fas fa-clock"></i>
                    Weekly Schedule
                </div>
                
                <form id="availabilityForm" onsubmit="return submitAvailabilityForm(event)">
                    <input type="hidden" name="action" value="update_availability">
                    <input type="hidden" name="ajax" value="1">
                    
                    <!-- Week View Grid -->
                    <div class="week-grid mb-4">
                        <?php 
                        $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
                        $day_labels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
                        foreach ($days as $index => $day):
                            $is_available = isset($availability[$day]['available']) && $availability[$day]['available'];
                        ?>
                        <div class="week-day-card <?php echo $is_available ? 'active' : ''; ?>" data-day="<?php echo $day; ?>">
                            <div class="week-day-name"><?php echo $day_labels[$index]; ?></div>
                            <div class="week-day-status <?php echo $is_available ? 'status-available' : 'status-unavailable'; ?>">
                                <?php echo $is_available ? 'Available' : 'Unavailable'; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Day Schedule Details -->
                    <?php foreach ($days as $day): ?>
                    <div class="day-schedule" id="schedule-<?php echo $day; ?>">
                        <div class="day-header">
                            <div class="day-name">
                                <i class="fas fa-<?php 
                                    echo $day == 'monday' ? 'sun' : 
                                        ($day == 'tuesday' ? 'cloud-sun' : 
                                        ($day == 'wednesday' ? 'cloud' : 
                                        ($day == 'thursday' ? 'cloud-rain' : 
                                        ($day == 'friday' ? 'umbrella' : 
                                        ($day == 'saturday' ? 'moon' : 'star'))))); 
                                ?>"></i>
                                <?php echo ucfirst($day); ?>
                            </div>
                            <div class="availability-toggle">
                                <span class="small <?php echo isset($availability[$day]['available']) && $availability[$day]['available'] ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo isset($availability[$day]['available']) && $availability[$day]['available'] ? 'Available' : 'Unavailable'; ?>
                                </span>
                                <div class="form-check form-switch">
                                    <input class="form-check-input day-toggle" type="checkbox" 
                                           name="availability[<?php echo $day; ?>][available]" 
                                           value="1" 
                                           <?php echo isset($availability[$day]['available']) && $availability[$day]['available'] ? 'checked' : ''; ?>
                                           data-day="<?php echo $day; ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="time-range" id="time-range-<?php echo $day; ?>" 
                             style="<?php echo isset($availability[$day]['available']) && $availability[$day]['available'] ? '' : 'display: none;'; ?>">
                            <div class="time-input-group">
                                <label>Start Time</label>
                                <input type="time" class="form-control-modern" 
                                       name="availability[<?php echo $day; ?>][start_time]" 
                                       value="<?php echo isset($availability[$day]['start_time']) ? htmlspecialchars($availability[$day]['start_time']) : '09:00'; ?>"
                                       <?php echo isset($availability[$day]['available']) && $availability[$day]['available'] ? '' : 'disabled'; ?>>
                            </div>
                            <div class="time-input-group">
                                <label>End Time</label>
                                <input type="time" class="form-control-modern" 
                                       name="availability[<?php echo $day; ?>][end_time]" 
                                       value="<?php echo isset($availability[$day]['end_time']) ? htmlspecialchars($availability[$day]['end_time']) : '17:00'; ?>"
                                       <?php echo isset($availability[$day]['available']) && $availability[$day]['available'] ? '' : 'disabled'; ?>>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    
                    <div class="text-center mt-4">
                        <button type="submit" class="btn-save" id="saveAvailabilityBtn">
                            <i class="fas fa-save me-2"></i>Save Weekly Schedule
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Right Column - Time Off & Emergency -->
        <div class="col-lg-4">
            <!-- Time Off Section -->
            <div class="availability-card">
                <div class="card-title">
                    <i class="fas fa-umbrella-beach"></i>
                    Time Off / Unavailable Periods
                </div>
                
                <!-- Add Time Off Form -->
                <button class="btn-add-timeoff w-100 mb-4" onclick="openAddTimeOffModal()">
                    <i class="fas fa-plus me-2"></i>Add Time Off Period
                </button>
                
                <!-- Time Off List Container -->
                <div id="timeOffList">
                    <?php if (empty($time_off_periods)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-calendar-check fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No time off periods scheduled.</p>
                            <p class="small text-muted">Add time off when you're unavailable for work.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($time_off_periods as $period): ?>
                        <div class="time-off-item" id="timeoff-<?php echo $period['id']; ?>">
                            <div class="time-off-dates">
                                <i class="fas fa-calendar-alt"></i>
                                <?php echo date('M d, Y', strtotime($period['start_date'])); ?> - 
                                <?php echo date('M d, Y', strtotime($period['end_date'])); ?>
                            </div>
                            <?php if (!empty($period['reason'])): ?>
                            <div class="time-off-reason">
                                <i class="fas fa-comment me-1"></i>
                                <?php echo htmlspecialchars($period['reason']); ?>
                            </div>
                            <?php endif; ?>
                            <div class="time-off-actions">
                                <button type="button" class="btn-remove btn-sm" onclick="deleteTimeOff(<?php echo $period['id']; ?>)">
                                    <i class="fas fa-trash me-1"></i>Remove
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Emergency/After Hours Section -->
            <div class="availability-card">
                <div class="card-title">
                    <i class="fas fa-exclamation-triangle"></i>
                    Emergency & After Hours
                </div>
                
                <form id="emergencyForm" onsubmit="return submitEmergencyForm(event)">
                    <input type="hidden" name="action" value="update_emergency">
                    <input type="hidden" name="ajax" value="1">
                    
                    <div class="emergency-setting">
                        <div class="emergency-header">
                            <h6><i class="fas fa-bolt me-2"></i>Emergency Availability</h6>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" 
                                       name="emergency_available" value="1"
                                       id="emergencyAvailable"
                                       <?php echo isset($emergency_settings['emergency_available']) && $emergency_settings['emergency_available'] ? 'checked' : ''; ?>>
                            </div>
                        </div>
                        <p class="small mb-3">
                            Enable to accept emergency jobs outside your regular hours (evenings, weekends, holidays)
                        </p>
                        
                        <div class="mb-3">
                            <label class="form-label">Emergency Rate (per hour)</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control-modern" 
                                       name="emergency_rate" 
                                       id="emergencyRate"
                                       value="<?php echo isset($emergency_settings['emergency_rate']) ? htmlspecialchars($emergency_settings['emergency_rate']) : '0'; ?>"
                                       step="0.01" min="0">
                            </div>
                            <div class="form-text">Set a premium rate for emergency/after hours jobs</div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Additional Notes</label>
                            <textarea class="form-control-modern" name="emergency_notes" id="emergencyNotes" rows="2" 
                                      placeholder="E.g., Available for plumbing emergencies only"><?php echo isset($emergency_settings['emergency_notes']) ? htmlspecialchars($emergency_settings['emergency_notes']) : ''; ?></textarea>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-outline-save w-100" id="saveEmergencyBtn">
                        <i class="fas fa-save me-2"></i>Save Emergency Settings
                    </button>
                </form>
            </div>
            
            <!-- Tips Card -->
            <div class="availability-card">
                <div class="card-title">
                    <i class="fas fa-lightbulb"></i>
                    Tips for Managing Availability
                </div>
                
                <ul class="list-unstyled">
                    <li class="mb-3">
                        <i class="fas fa-check-circle text-success me-2"></i>
                        <strong>Be realistic</strong> - Only mark times you're actually available
                    </li>
                    <li class="mb-3">
                        <i class="fas fa-check-circle text-success me-2"></i>
                        <strong>Update regularly</strong> - Keep your schedule current
                    </li>
                    <li class="mb-3">
                        <i class="fas fa-check-circle text-success me-2"></i>
                        <strong>Plan ahead</strong> - Add time off well in advance
                    </li>
                    <li class="mb-3">
                        <i class="fas fa-check-circle text-success me-2"></i>
                        <strong>Emergency jobs</strong> - Set a fair premium rate
                    </li>
                    <li class="mb-3">
                        <i class="fas fa-check-circle text-success me-2"></i>
                        <strong>Consistency</strong> - Maintain regular hours when possible
                    </li>
                </ul>
            </div>
        </div>
    </div>
    
    <!-- Enhanced Calendar Preview Section with ProHandyman Branding -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="availability-card">
                <div class="card-title">
                    <i class="fas fa-calendar-alt"></i>
                    Monthly Availability Preview
                </div>
                
                <div class="calendar-preview">
                    <div class="calendar-header">
                        <button class="btn btn-sm" id="prevMonth">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <h5 id="currentMonthDisplay"><?php echo date('F Y'); ?></h5>
                        <button class="btn btn-sm" id="nextMonth">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                    
                    <div class="calendar-grid" id="calendarGrid">
                        <!-- Calendar will be populated by JavaScript -->
                    </div>
                    
                    <!-- Calendar Legend -->
                    <div class="calendar-legend">
                        <div class="legend-item">
                            <div class="legend-color available"></div>
                            <span>Available</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-color unavailable"></div>
                            <span>Unavailable</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-color timeoff"></div>
                            <span>Time Off</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-color today"></div>
                            <span>Today</span>
                        </div>
                    </div>
                    
                    <div class="summary-stats">
                        <div class="summary-item available">
                            <div class="summary-label">Available Days</div>
                            <div class="summary-value" id="availableDaysCount">0</div>
                        </div>
                        <div class="summary-item unavailable">
                            <div class="summary-label">Unavailable Days</div>
                            <div class="summary-value" id="unavailableDaysCount">0</div>
                        </div>
                        <div class="summary-item timeoff">
                            <div class="summary-label">Time Off</div>
                            <div class="summary-value" id="timeOffDaysCount">0</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Total Hours</div>
                            <div class="summary-value" id="totalHoursCount">0</div>
                        </div>
                    </div>
                    
                    <!-- ProHandyman Branding Note -->
                    <div class="info-box success mt-3">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>ProHandyman Availability Calendar</strong> - Your weekly schedule applies to every week. 
                            Time off periods override your regular schedule for specific dates.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Time Off Modal -->
<div class="modal fade" id="addTimeOffModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content modal-availability">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-umbrella-beach me-2"></i>
                    Add Time Off Period
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="addTimeOffForm" onsubmit="return submitTimeOffForm(event)">
                <input type="hidden" name="action" value="add_time_off">
                <input type="hidden" name="ajax" value="1">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" class="form-control-modern" name="start_date" id="timeoffStartDate"
                               min="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">End Date</label>
                        <input type="date" class="form-control-modern" name="end_date" id="timeoffEndDate"
                               min="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Reason (Optional)</label>
                        <textarea class="form-control-modern" name="reason" id="timeoffReason" rows="2" 
                                  placeholder="E.g., Vacation, Personal time, Training"></textarea>
                    </div>
                    
                    <div class="info-box mt-3">
                        <i class="fas fa-info-circle me-2"></i>
                        You won't receive job requests during this period.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-save" id="addTimeOffBtn">
                        <i class="fas fa-plus me-2"></i>Add Period
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Global variables
let currentYear = <?php echo date('Y'); ?>;
let currentMonth = <?php echo date('n') - 1; ?>; // JavaScript months are 0-based
let availability = <?php echo json_encode($availability); ?>;
let timeOffPeriods = <?php echo json_encode($time_off_periods); ?>;
let emergencySettings = <?php echo json_encode($emergency_settings); ?>;

// Toast notification functions
function showToast(message, type = 'success') {
    const toast = document.getElementById('toastNotification');
    const icon = document.getElementById('toastIcon');
    const messageEl = document.getElementById('toastMessage');
    
    toast.className = 'toast-notification show ' + type;
    
    if (type === 'success') {
        icon.className = 'fas fa-check-circle me-2 text-success';
    } else if (type === 'error') {
        icon.className = 'fas fa-exclamation-circle me-2 text-danger';
    } else if (type === 'warning') {
        icon.className = 'fas fa-exclamation-triangle me-2 text-warning';
    }
    
    messageEl.textContent = message;
    
    setTimeout(() => {
        hideToast();
    }, 5000);
}

function hideToast() {
    document.getElementById('toastNotification').classList.remove('show');
}

// Loading overlay functions
function showLoading() {
    document.getElementById('loadingOverlay').classList.add('show');
}

function hideLoading() {
    document.getElementById('loadingOverlay').classList.remove('show');
}

// Submit availability form via AJAX - FIXED VERSION
function submitAvailabilityForm(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    
    // CRITICAL FIX: Ensure ALL days are included with proper values
    const days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    
    // Log current state for debugging
    console.log('=== SUBMITTING AVAILABILITY FORM ===');
    
    // First, remove any existing availability entries to avoid duplicates
    days.forEach(day => {
        // Remove all entries for this day to start fresh
        while (formData.has(`availability[${day}][available]`)) {
            formData.delete(`availability[${day}][available]`);
        }
        while (formData.has(`availability[${day}][start_time]`)) {
            formData.delete(`availability[${day}][start_time]`);
        }
        while (formData.has(`availability[${day}][end_time]`)) {
            formData.delete(`availability[${day}][end_time]`);
        }
    });
    
    // Now add all days with their correct values
    days.forEach(day => {
        const checkbox = document.querySelector(`input[name="availability[${day}][available]"]`);
        const startTime = document.querySelector(`input[name="availability[${day}][start_time]"]`);
        const endTime = document.querySelector(`input[name="availability[${day}][end_time]"]`);
        
        // IMPORTANT: Always set the available flag (1 for checked, 0 for unchecked)
        const isChecked = checkbox ? checkbox.checked : false;
        // Use '1' for checked, '0' for unchecked - this is critical!
        const availableValue = isChecked ? '1' : '0';
        
        // Log each day's values
        console.log(`${day}: checked=${isChecked}, available=${availableValue}, start=${startTime ? startTime.value : '09:00'}, end=${endTime ? endTime.value : '17:00'}`);
        
        // Always set the available field - this is critical!
        formData.append(`availability[${day}][available]`, availableValue);
        
        // Always set start and end times (use defaults if missing)
        const startValue = startTime ? startTime.value : '09:00';
        const endValue = endTime ? endTime.value : '17:00';
        
        formData.append(`availability[${day}][start_time]`, startValue);
        formData.append(`availability[${day}][end_time]`, endValue);
    });
    
    // Log the data being sent for debugging
    console.log('FormData entries:');
    for (let pair of formData.entries()) {
        console.log(pair[0] + ': ' + pair[1]);
    }
    
    showLoading();
    
    // Disable submit button
    const submitBtn = document.getElementById('saveAvailabilityBtn');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
    submitBtn.disabled = true;
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        hideLoading();
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        
        console.log('Response data:', data);
        
        if (data.success) {
            showToast(data.message, 'success');
            
            // Update local data
            if (data.availability) {
                availability = data.availability;
                console.log('Updated availability:', availability);
            }
            if (data.time_off) {
                timeOffPeriods = data.time_off;
            }
            
            // Update stats
            if (data.stats) {
                document.getElementById('statAvailableDays').textContent = data.stats.available_days;
                document.getElementById('statTimeOffCount').textContent = data.stats.time_off_count || timeOffPeriods.length;
            }
            
            // Update UI
            updateAvailabilityUI();
            generateCalendar(currentYear, currentMonth);
        } else {
            showToast(data.message || 'Failed to save availability', 'error');
        }
    })
    .catch(error => {
        hideLoading();
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        showToast('An error occurred. Please try again.', 'error');
        console.error('Error:', error);
    });
    
    return false;
}

// Submit time off form via AJAX
function submitTimeOffForm(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    
    const startDate = new Date(formData.get('start_date'));
    const endDate = new Date(formData.get('end_date'));
    
    if (endDate < startDate) {
        showToast('End date cannot be before start date.', 'warning');
        return false;
    }
    
    showLoading();
    
    // Disable submit button
    const submitBtn = document.getElementById('addTimeOffBtn');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Adding...';
    submitBtn.disabled = true;
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        hideLoading();
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        
        if (data.success) {
            showToast(data.message, 'success');
            
            // Update local data
            timeOffPeriods = data.time_off;
            if (data.availability) {
                availability = data.availability;
            }
            
            // Update stats
            if (data.stats) {
                document.getElementById('statTimeOffCount').textContent = data.stats.time_off_count;
            }
            
            // Update UI
            updateTimeOffUI();
            updateAvailabilityUI();
            generateCalendar(currentYear, currentMonth);
            
            // Close modal
            bootstrap.Modal.getInstance(document.getElementById('addTimeOffModal')).hide();
            document.getElementById('addTimeOffForm').reset();
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        hideLoading();
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        showToast('An error occurred. Please try again.', 'error');
        console.error('Error:', error);
    });
    
    return false;
}

// Delete time off via AJAX
function deleteTimeOff(timeOffId) {
    if (!confirm('Are you sure you want to remove this time off period?')) {
        return;
    }
    
    showLoading();
    
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'delete_time_off');
    formData.append('time_off_id', timeOffId);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        hideLoading();
        
        if (data.success) {
            showToast(data.message, 'success');
            
            // Update local data
            timeOffPeriods = data.time_off;
            
            // Update stats
            if (data.stats) {
                document.getElementById('statTimeOffCount').textContent = data.stats.time_off_count;
            }
            
            // Update UI
            updateTimeOffUI();
            generateCalendar(currentYear, currentMonth);
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(error => {
        hideLoading();
        showToast('An error occurred. Please try again.', 'error');
        console.error('Error:', error);
    });
}

// Submit emergency form via AJAX
function submitEmergencyForm(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    
    showLoading();
    
    // Disable submit button
    const submitBtn = document.getElementById('saveEmergencyBtn');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
    submitBtn.disabled = true;
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        hideLoading();
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        
        if (data.success) {
            showToast(data.message, 'success');
            
            // Update local data
            if (data.emergency) {
                emergencySettings = data.emergency;
                
                // Update form fields
                document.getElementById('emergencyAvailable').checked = 
                    data.emergency.emergency_available == 1;
                document.getElementById('emergencyRate').value = 
                    data.emergency.emergency_rate || 0;
                document.getElementById('emergencyNotes').value = 
                    data.emergency.emergency_notes || '';
                
                // Update stats
                document.getElementById('statEmergencyAvailable').textContent = 
                    data.emergency.emergency_available ? 'Yes' : 'No';
                
                const rate = Number(data.emergency.emergency_rate).toLocaleString(undefined, {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 0
                });
                document.getElementById('statEmergencyRate').textContent = '$' + rate;
            }
            
            // Refresh all data to ensure consistency
            setTimeout(refreshData, 500);
        } else {
            showToast(data.message || 'Failed to update emergency settings', 'error');
        }
    })
    .catch(error => {
        hideLoading();
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        showToast('An error occurred. Please try again.', 'error');
        console.error('Error:', error);
    });
    
    return false;
}

// Refresh all data via AJAX
function refreshData() {
    const formData = new FormData();
    formData.append('ajax', '1');
    formData.append('action', 'refresh_data');
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update local data
            availability = data.availability;
            timeOffPeriods = data.time_off;
            emergencySettings = data.emergency;
            
            // Update stats
            if (data.stats) {
                document.getElementById('statAvailableDays').textContent = data.stats.available_days;
                document.getElementById('statTimeOffCount').textContent = data.stats.time_off_count;
                document.getElementById('statEmergencyAvailable').textContent = data.stats.emergency_available;
                document.getElementById('statEmergencyRate').textContent = data.stats.emergency_rate;
            }
            
            // Update UI
            updateAvailabilityUI();
            updateTimeOffUI();
            updateEmergencyUI();
            generateCalendar(currentYear, currentMonth);
        }
    })
    .catch(error => {
        console.error('Error refreshing data:', error);
    });
}

// Update availability UI - FIXED VERSION
function updateAvailabilityUI() {
    const days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    
    console.log('Updating UI with availability:', availability);
    
    days.forEach(day => {
        const dayData = availability[day] || { available: 0, start_time: '09:00', end_time: '17:00' };
        const isAvailable = dayData.available ? true : false;
        
        console.log(`Updating ${day}: available=${isAvailable}, start=${dayData.start_time}, end=${dayData.end_time}`);
        
        // Update toggle
        const toggle = document.querySelector(`input[name="availability[${day}][available]"]`);
        if (toggle) {
            toggle.checked = isAvailable;
            
            // Update time range visibility and inputs
            const timeRange = document.getElementById(`time-range-${day}`);
            const timeInputs = timeRange ? timeRange.querySelectorAll('input[type="time"]') : [];
            const statusSpan = document.querySelector(`#schedule-${day} .availability-toggle span`);
            const weekCard = document.querySelector(`.week-day-card[data-day="${day}"]`);
            
            if (timeRange) {
                if (isAvailable) {
                    timeRange.style.display = 'flex';
                    timeInputs.forEach(input => input.disabled = false);
                    if (statusSpan) {
                        statusSpan.textContent = 'Available';
                        statusSpan.className = 'small text-success';
                    }
                    if (weekCard) {
                        weekCard.classList.add('active');
                        const statusEl = weekCard.querySelector('.week-day-status');
                        if (statusEl) {
                            statusEl.className = 'week-day-status status-available';
                            statusEl.textContent = 'Available';
                        }
                    }
                } else {
                    timeRange.style.display = 'none';
                    timeInputs.forEach(input => input.disabled = true);
                    if (statusSpan) {
                        statusSpan.textContent = 'Unavailable';
                        statusSpan.className = 'small text-danger';
                    }
                    if (weekCard) {
                        weekCard.classList.remove('active');
                        const statusEl = weekCard.querySelector('.week-day-status');
                        if (statusEl) {
                            statusEl.className = 'week-day-status status-unavailable';
                            statusEl.textContent = 'Unavailable';
                        }
                    }
                }
            }
        }
        
        // Update time input values
        const startInput = document.querySelector(`input[name="availability[${day}][start_time]"]`);
        const endInput = document.querySelector(`input[name="availability[${day}][end_time]"]`);
        
        if (startInput) {
            startInput.value = dayData.start_time || '09:00';
        }
        if (endInput) {
            endInput.value = dayData.end_time || '17:00';
        }
    });
}

// Update time off UI
function updateTimeOffUI() {
    const timeOffList = document.getElementById('timeOffList');
    
    if (!timeOffPeriods || timeOffPeriods.length === 0) {
        timeOffList.innerHTML = `
            <div class="text-center py-4">
                <i class="fas fa-calendar-check fa-3x text-muted mb-3"></i>
                <p class="text-muted">No time off periods scheduled.</p>
                <p class="small text-muted">Add time off when you're unavailable for work.</p>
            </div>
        `;
        return;
    }
    
    let html = '';
    timeOffPeriods.forEach(period => {
        const startDate = new Date(period.start_date);
        const endDate = new Date(period.end_date);
        
        html += `
            <div class="time-off-item" id="timeoff-${period.id}">
                <div class="time-off-dates">
                    <i class="fas fa-calendar-alt"></i>
                    ${startDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })} - 
                    ${endDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}
                </div>
                ${period.reason ? `
                    <div class="time-off-reason">
                        <i class="fas fa-comment me-1"></i>
                        ${escapeHtml(period.reason)}
                    </div>
                ` : ''}
                <div class="time-off-actions">
                    <button type="button" class="btn-remove btn-sm" onclick="deleteTimeOff(${period.id})">
                        <i class="fas fa-trash me-1"></i>Remove
                    </button>
                </div>
            </div>
        `;
    });
    
    timeOffList.innerHTML = html;
}

// Update emergency UI
function updateEmergencyUI() {
    document.getElementById('emergencyAvailable').checked = emergencySettings.emergency_available == 1;
    document.getElementById('emergencyRate').value = emergencySettings.emergency_rate || 0;
    document.getElementById('emergencyNotes').value = emergencySettings.emergency_notes || '';
}

// Escape HTML for security
function escapeHtml(text) {
    const div = document.createElement('div');
    div.appendChild(document.createTextNode(text));
    return div.innerHTML;
}

// Calendar functionality - THIS IS WORKING CORRECTLY
function generateCalendar(year, month) {
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const firstDay = new Date(year, month, 1).getDay();
    const today = new Date();
    
    let calendarHtml = '';
    const dayLabels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    
    // Add day labels
    dayLabels.forEach(day => {
        calendarHtml += `<div class="text-center fw-bold small py-2">${day}</div>`;
    });
    
    // Empty cells for days before month starts
    for (let i = 0; i < firstDay; i++) {
        calendarHtml += '<div></div>';
    }
    
    // Fill in the days
    for (let d = 1; d <= daysInMonth; d++) {
        const date = new Date(year, month, d);
        const dayOfWeek = date.getDay();
        const dayName = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'][dayOfWeek];
        
        // Check if this day is in time off periods (specific dates, not recurring)
        const isTimeOff = timeOffPeriods.some(period => {
            const start = new Date(period.start_date);
            const end = new Date(period.end_date);
            return date >= start && date <= end;
        });
        
        // Check if this day is available based on weekly schedule (RECURRING weekly pattern)
        const dayData = availability[dayName] || { available: 0 };
        const isScheduledAvailable = dayData.available || false;
        
        let dayClass = 'calendar-day';
        
        // Time off overrides weekly schedule for specific dates
        if (isTimeOff) {
            dayClass += ' unavailable'; // Mark as unavailable for time off
        } else if (isScheduledAvailable) {
            dayClass += ' available'; // Mark as available based on weekly schedule
        } else {
            dayClass += ' unavailable'; // Mark as unavailable based on weekly schedule
        }
        
        // Mark weekend days
        if (dayOfWeek === 0 || dayOfWeek === 6) {
            dayClass += ' weekend';
        }
        
        if (date.toDateString() === today.toDateString()) {
            dayClass += ' today';
        }
        
        calendarHtml += `<div class="${dayClass}" data-weekend="${dayOfWeek === 0 || dayOfWeek === 6}">${d}</div>`;
    }
    
    document.getElementById('calendarGrid').innerHTML = calendarHtml;
    document.getElementById('currentMonthDisplay').textContent = 
        new Date(year, month).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    
    // Update stats
    updateCalendarStats(year, month);
}

function updateCalendarStats(year, month) {
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    let available = 0, unavailable = 0, timeOff = 0, totalHours = 0;
    
    for (let d = 1; d <= daysInMonth; d++) {
        const date = new Date(year, month, d);
        const dayOfWeek = date.getDay();
        const dayName = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'][dayOfWeek];
        
        // Check time off (specific dates)
        const isTimeOff = timeOffPeriods.some(period => {
            const start = new Date(period.start_date);
            const end = new Date(period.end_date);
            return date >= start && date <= end;
        });
        
        if (isTimeOff) {
            timeOff++;
            unavailable++;
            continue;
        }
        
        // Check scheduled availability (weekly recurring)
        const dayData = availability[dayName] || { available: 0 };
        if (dayData.available) {
            available++;
            // Calculate hours
            if (dayData.start_time && dayData.end_time) {
                const start = dayData.start_time.split(':');
                const end = dayData.end_time.split(':');
                const hours = (parseInt(end[0]) + parseInt(end[1])/60) - (parseInt(start[0]) + parseInt(start[1])/60);
                totalHours += hours;
            }
        } else {
            unavailable++;
        }
    }
    
    document.getElementById('availableDaysCount').textContent = available;
    document.getElementById('unavailableDaysCount').textContent = unavailable;
    document.getElementById('timeOffDaysCount').textContent = timeOff;
    document.getElementById('totalHoursCount').textContent = (Math.round(totalHours * 10) / 10).toFixed(1);
}

// Open add time off modal
function openAddTimeOffModal() {
    // Set min dates
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('timeoffStartDate').min = today;
    document.getElementById('timeoffEndDate').min = today;
    
    const modal = new bootstrap.Modal(document.getElementById('addTimeOffModal'));
    modal.show();
}

$(document).ready(function() {
    // Toggle time inputs based on availability checkbox
    $('.day-toggle').change(function() {
        const day = $(this).data('day');
        const timeRange = $(`#time-range-${day}`);
        const timeInputs = timeRange.find('input[type="time"]');
        const statusSpan = $(this).closest('.availability-toggle').find('span');
        const weekCard = $(`.week-day-card[data-day="${day}"]`);
        
        if ($(this).is(':checked')) {
            timeRange.slideDown();
            timeInputs.prop('disabled', false);
            statusSpan.text('Available').removeClass('text-danger').addClass('text-success');
            weekCard.addClass('active');
            weekCard.find('.week-day-status').removeClass('status-unavailable').addClass('status-available').text('Available');
        } else {
            timeRange.slideUp();
            timeInputs.prop('disabled', true);
            statusSpan.text('Unavailable').removeClass('text-success').addClass('text-danger');
            weekCard.removeClass('active');
            weekCard.find('.week-day-status').removeClass('status-available').addClass('status-unavailable').text('Unavailable');
        }
    });
    
    // Week day card click
    $('.week-day-card').click(function() {
        const day = $(this).data('day');
        const toggle = $(`#schedule-${day}`).find('.day-toggle');
        toggle.prop('checked', !toggle.prop('checked')).trigger('change');
    });
    
    // Initialize calendar
    generateCalendar(currentYear, currentMonth);
    
    // Month navigation
    $('#prevMonth').click(function() {
        currentMonth--;
        if (currentMonth < 0) {
            currentMonth = 11;
            currentYear--;
        }
        generateCalendar(currentYear, currentMonth);
    });
    
    $('#nextMonth').click(function() {
        currentMonth++;
        if (currentMonth > 11) {
            currentMonth = 0;
            currentYear++;
        }
        generateCalendar(currentYear, currentMonth);
    });
    
    // Auto-refresh data every 30 seconds
    setInterval(refreshData, 30000);
    
    // Animate numbers on load
    $('.stat-value-mini').each(function() {
        let $this = $(this);
        let text = $this.text();
        let num = parseFloat(text.replace(/[$,]/g, ''));
        if (!isNaN(num) && num > 0) {
            $({ count: 0 }).animate({ count: num }, {
                duration: 1000,
                step: function() {
                    $this.text(text.includes('$') ? '$' + Math.round(this.count).toLocaleString() : Math.round(this.count).toLocaleString());
                }
            });
        }
    });
});
</script>

<?php
// Create upload directory if needed
if (!file_exists('../../uploads/')) {
    mkdir('../../uploads/', 0777, true);
}

require_once '../../includes/components/footer.php';
ob_end_flush();
?>