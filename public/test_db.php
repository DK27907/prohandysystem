<?php
// public/test_db.php

// Define page title
define('PAGE_TITLE', 'Database Test');

// Include configuration
require_once '../includes/config/constants.php';
require_once '../includes/config/database.php';

// Include header
require_once '../includes/components/header.php';
?>

<div class="container py-5">
    <h1 class="mb-4">Database Connection Test</h1>
    
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Connection Status</h5>
            
            <?php
            // Test database connection
            try {
                // Test 1: Check if connection exists
                if (isset($db) && $db instanceof PDO) {
                    echo "<div class='alert alert-success'>
                            <i class='fas fa-check-circle me-2'></i>
                            <strong>✓ Database connection established successfully!</strong>
                          </div>";
                    
                    // Test 2: Query the database
                    $stmt = $db->query("SELECT COUNT(*) as user_count FROM users");
                    $result = $stmt->fetch();
                    $userCount = $result['user_count'];
                    
                    echo "<p>Total users in database: <strong>" . $userCount . "</strong></p>";
                    
                    // Test 3: List all users
                    if ($userCount > 0) {
                        echo "<h6 class='mt-4'>Registered Users:</h6>";
                        $stmt = $db->query("SELECT id, email, first_name, last_name, user_type, is_verified FROM users ORDER BY id");
                        $users = $stmt->fetchAll();
                        
                        echo "<table class='table table-sm table-bordered'>
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Email</th>
                                        <th>Name</th>
                                        <th>Type</th>
                                        <th>Verified</th>
                                    </tr>
                                </thead>
                                <tbody>";
                        
                        foreach ($users as $user) {
                            echo "<tr>
                                    <td>" . $user['id'] . "</td>
                                    <td>" . htmlspecialchars($user['email']) . "</td>
                                    <td>" . htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) . "</td>
                                    <td><span class='badge bg-info'>" . $user['user_type'] . "</span></td>
                                    <td>" . ($user['is_verified'] ? '✅ Yes' : '❌ No') . "</td>
                                  </tr>";
                        }
                        
                        echo "</tbody></table>";
                    }
                    
                } else {
                    echo "<div class='alert alert-danger'>
                            <i class='fas fa-times-circle me-2'></i>
                            <strong>✗ Database connection failed!</strong>
                          </div>";
                }
                
            } catch(PDOException $e) {
                echo "<div class='alert alert-danger'>
                        <i class='fas fa-times-circle me-2'></i>
                        <strong>✗ Database Error:</strong> " . htmlspecialchars($e->getMessage()) . "
                      </div>";
            }
            ?>
            
            <div class="mt-4">
                <h6>Test Links:</h6>
                <div class="d-flex gap-2">
                    <a href="<?php echo SITE_URL; ?>index.php" class="btn btn-primary">
                        <i class="fas fa-home me-2"></i> Home Page
                    </a>
                    <a href="<?php echo SITE_URL; ?>register.php" class="btn btn-success">
                        <i class="fas fa-user-plus me-2"></i> Test Registration
                    </a>
                    <a href="<?php echo SITE_URL; ?>login.php" class="btn btn-warning">
                        <i class="fas fa-sign-in-alt me-2"></i> Test Login
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// Include footer
require_once '../includes/components/footer.php';
?>