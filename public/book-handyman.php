<?php
/**
 * BOOK HANDYMAN PAGE
 * Allows homeowners to book a handyman
 */

ob_start();

// Define URL helper function
function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

// Define page title
define('PAGE_TITLE', 'Book Handyman');

// Required includes
require_once __DIR__ . '/../includes/config/constants.php';
require_once __DIR__ . '/../includes/config/database.php';
require_once __DIR__ . '/../includes/config/session.php';
require_once __DIR__ . '/../includes/functions/profile_functions.php';
require_once __DIR__ . '/../includes/functions/booking_functions.php';
require_once __DIR__ . '/../includes/functions/upload_functions.php';
require_once __DIR__ . '/../includes/functions/avatar_functions.php';

// Require login and homeowner role
requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$handyman_id = $_GET['id'] ?? 0;
$job_id = $_GET['job_id'] ?? null;

if (!$handyman_id) {
    header('Location: ' . url('public/search.php'));
    exit();
}

// Get handyman data
try {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            u.id,
            u.first_name,
            u.last_name,
            u.avatar,
            u.location,
            hp.business_name,
            hp.hourly_rate,
            hp.rating_avg,
            hp.jobs_completed
        FROM users u
        LEFT JOIN handyman_profiles hp ON u.id = hp.user_id
        WHERE u.id = ? AND u.user_type = 'handyman' AND u.account_status = 'active'
    ");
    $stmt->execute([$handyman_id]);
    $handyman = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$handyman) {
        header('Location: ' . url('public/search.php'));
        exit();
    }
    
    // Get homeowner's jobs for selection
    $stmt = $pdo->prepare("
        SELECT id, title, description, location, budget, status
        FROM jobs
        WHERE homeowner_id = ? AND status IN ('open', 'pending')
        ORDER BY created_at DESC
    ");
    $stmt->execute([$user_id]);
    $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get handyman availability
    $stmt = $pdo->prepare("
        SELECT * FROM handyman_availability
        WHERE handyman_id = ? AND is_available = 1
        ORDER BY day_of_week
    ");
    $stmt->execute([$handyman_id]);
    $availability = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log("Error loading booking page: " . $e->getMessage());
    header('Location: ' . url('public/search.php'));
    exit();
}

// Helper function to generate clean avatar URL
function getBookingAvatarUrl($avatar, $first_name, $last_name, $size = 80) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=667eea&color=fff&bold=true&length=2";
}

// Handle booking submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_job_id = $_POST['job_id'] ?? null;
    $description = $_POST['description'] ?? '';
    $scheduled_date = $_POST['scheduled_date'] ?? '';
    $scheduled_time = $_POST['scheduled_time'] ?? '';
    $duration_hours = $_POST['duration_hours'] ?? 1;
    $location = $_POST['location'] ?? '';
    $notes = $_POST['notes'] ?? '';
    $proposed_rate = $_POST['proposed_rate'] ?? $handyman['hourly_rate'] ?? 0;
    
    // Validate inputs
    $errors = [];
    
    if (empty($scheduled_date)) {
        $errors[] = 'Please select a date';
    }
    
    if (empty($scheduled_time)) {
        $errors[] = 'Please select a time';
    }
    
    if (empty($description) && !$selected_job_id) {
        $errors[] = 'Please provide a job description or select an existing job';
    }
    
    if (empty($errors)) {
        $booking_data = [
            'handyman_id' => $handyman_id,
            'homeowner_id' => $user_id,
            'job_id' => $selected_job_id ?: null,
            'description' => $description,
            'scheduled_date' => $scheduled_date,
            'scheduled_time' => $scheduled_time,
            'duration_hours' => $duration_hours,
            'proposed_rate' => $proposed_rate,
            'location' => $location,
            'notes' => $notes
        ];
        
        $result = createBooking($booking_data);
        
        if ($result['success']) {
            $_SESSION['success_message'] = 'Booking request sent successfully!';
            header('Location: ' . url('dashboard/homeowner/bookings.php'));
            exit();
        } else {
            $error = $result['message'];
        }
    }
}

// Include header
require_once __DIR__ . '/../includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

body {
    background: var(--gradient);
    min-height: 100vh;
}

.booking-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.booking-header {
    background: white;
    border-radius: 30px;
    padding: 30px;
    margin-bottom: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.handyman-summary {
    display: flex;
    align-items: center;
    gap: 20px;
}

.handyman-avatar {
    width: 80px;
    height: 80px;
    border-radius: 15px;
    object-fit: cover;
    background: #667eea;
}

/* Style for ui-avatars */
.handyman-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.booking-form {
    background: white;
    border-radius: 30px;
    padding: 30px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
}

.form-section {
    margin-bottom: 30px;
    padding-bottom: 20px;
    border-bottom: 1px solid #e2e8f0;
}

.form-section-title {
    font-size: 1.2rem;
    font-weight: 600;
    margin-bottom: 20px;
    color: var(--primary);
}

.availability-badge {
    display: inline-block;
    padding: 5px 15px;
    background: rgba(72,187,120,0.1);
    color: #48bb78;
    border-radius: 50px;
    font-size: 0.9rem;
    margin-right: 10px;
    margin-bottom: 10px;
}

.rating-stars {
    color: #f6ad55;
}

.rating-stars i {
    margin-right: 2px;
}

.job-preview-card {
    background: #f7fafc;
    border-radius: 15px;
    padding: 20px;
    margin-top: 20px;
    border-left: 4px solid var(--primary);
    display: none;
}

.job-preview-card.show {
    display: block;
    animation: slideDown 0.3s ease;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.price-calculator {
    background: linear-gradient(135deg, #667eea10 0%, #764ba210 100%);
    border-radius: 15px;
    padding: 20px;
    margin-top: 15px;
}

.price-item {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px dashed #e2e8f0;
}

.price-item:last-child {
    border-bottom: none;
    font-weight: 700;
    color: var(--primary);
    font-size: 1.2rem;
}

/* Avatar wrapper */
.avatar-wrapper {
    display: flex;
    align-items: center;
    justify-content: center;
}
</style>

<div class="booking-wrapper">
    <!-- Booking Header -->
    <div class="booking-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="display-5 fw-bold mb-3">
                    <i class="fas fa-calendar-check me-3 text-primary"></i>
                    Book a Handyman
                </h1>
                <p class="lead mb-0">
                    Complete the form below to request a booking with 
                    <span class="fw-bold text-primary">
                        <?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>
                    </span>
                </p>
            </div>
            <div class="col-md-4">
                <div class="handyman-summary">
                    <div class="avatar-wrapper">
                        <?php
                        // Generate clean avatar URL
                        $handyman_avatar_url = getBookingAvatarUrl(
                            $handyman['avatar'] ?? null,
                            $handyman['first_name'] ?? '',
                            $handyman['last_name'] ?? '',
                            80
                        );
                        ?>
                        <img src="<?php echo $handyman_avatar_url; ?>" 
                             alt="<?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?>" 
                             class="handyman-avatar">
                    </div>
                    <div>
                        <h5 class="mb-1"><?php echo htmlspecialchars($handyman['first_name'] . ' ' . $handyman['last_name']); ?></h5>
                        <?php if (!empty($handyman['business_name'])): ?>
                            <p class="text-muted mb-1"><?php echo htmlspecialchars($handyman['business_name']); ?></p>
                        <?php endif; ?>
                        <p class="mb-0">
                            <span class="rating-stars">
                                <?php 
                                $rating = round($handyman['rating_avg'] ?? 0);
                                for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="<?php echo $i <= $rating ? 'fas' : 'far'; ?> fa-star"></i>
                                <?php endfor; ?>
                                <span class="ms-1 text-muted">(<?php echo number_format($handyman['rating_avg'] ?? 0, 1); ?>)</span>
                            </span>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle me-2"></i>
            <ul class="mb-0">
                <?php foreach ($errors as $err): ?>
                    <li><?php echo $err; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <!-- Booking Form -->
    <form method="POST" class="booking-form" id="bookingForm">
        <!-- Job Selection -->
        <div class="form-section">
            <h5 class="form-section-title">
                <i class="fas fa-briefcase me-2"></i>
                Job Details
            </h5>
            
            <div class="mb-3">
                <label class="form-label fw-bold">Select Existing Job (Optional)</label>
                <select class="form-select" name="job_id" id="jobSelect">
                    <option value="">-- Create New Job --</option>
                    <?php foreach ($jobs as $job): ?>
                        <option value="<?php echo $job['id']; ?>" 
                                data-title="<?php echo htmlspecialchars($job['title']); ?>"
                                data-description="<?php echo htmlspecialchars($job['description']); ?>"
                                data-location="<?php echo htmlspecialchars($job['location']); ?>"
                                data-budget="<?php echo $job['budget']; ?>">
                            <?php echo htmlspecialchars($job['title']); ?> 
                            (<?php echo ucfirst($job['status']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Select an existing job to pre-fill the form</div>
            </div>
            
            <!-- Job Preview -->
            <div class="job-preview-card" id="jobPreview">
                <h6 class="fw-bold mb-3">Selected Job Details:</h6>
                <p class="mb-2"><strong>Title:</strong> <span id="previewTitle"></span></p>
                <p class="mb-2"><strong>Description:</strong> <span id="previewDescription"></span></p>
                <p class="mb-2"><strong>Location:</strong> <span id="previewLocation"></span></p>
                <p class="mb-0"><strong>Budget:</strong> $<span id="previewBudget"></span></p>
            </div>
            
            <div class="mb-3">
                <label class="form-label fw-bold">Job Description <span class="text-danger">*</span></label>
                <textarea class="form-control" name="description" id="description" rows="4" required><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                <div class="form-text">Describe the work you need done in detail</div>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-bold">Location</label>
                    <input type="text" class="form-control" name="location" id="location" 
                           value="<?php echo htmlspecialchars($_POST['location'] ?? ''); ?>"
                           placeholder="Enter job location">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-bold">Proposed Rate ($/hour)</label>
                    <input type="number" class="form-control" name="proposed_rate" id="proposedRate"
                           value="<?php echo htmlspecialchars($_POST['proposed_rate'] ?? $handyman['hourly_rate'] ?? 0); ?>"
                           step="0.01" min="0" required>
                </div>
            </div>
        </div>

        <!-- Schedule -->
        <div class="form-section">
            <h5 class="form-section-title">
                <i class="fas fa-clock me-2"></i>
                Schedule
            </h5>
            
            <?php if (!empty($availability)): ?>
                <div class="mb-3">
                    <label class="form-label fw-bold">Handyman's Availability</label>
                    <div>
                        <?php 
                        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                        foreach ($availability as $avail): ?>
                            <span class="availability-badge">
                                <?php echo $days[$avail['day_of_week']]; ?>: 
                                <?php echo substr($avail['start_time'], 0, 5); ?> - 
                                <?php echo substr($avail['end_time'], 0, 5); ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold">Preferred Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="scheduled_date" id="scheduledDate"
                           min="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo htmlspecialchars($_POST['scheduled_date'] ?? ''); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold">Preferred Time <span class="text-danger">*</span></label>
                    <input type="time" class="form-control" name="scheduled_time" id="scheduledTime"
                           value="<?php echo htmlspecialchars($_POST['scheduled_time'] ?? ''); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold">Estimated Duration (hours)</label>
                    <select class="form-select" name="duration_hours" id="durationHours">
                        <?php for ($i = 1; $i <= 8; $i++): ?>
                            <option value="<?php echo $i; ?>" <?php echo ($_POST['duration_hours'] ?? 1) == $i ? 'selected' : ''; ?>>
                                <?php echo $i; ?> hour<?php echo $i > 1 ? 's' : ''; ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- Additional Notes -->
        <div class="form-section">
            <h5 class="form-section-title">
                <i class="fas fa-sticky-note me-2"></i>
                Additional Notes
            </h5>
            
            <div class="mb-3">
                <label class="form-label fw-bold">Notes for Handyman</label>
                <textarea class="form-control" name="notes" rows="3"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                <div class="form-text">Any special instructions or requirements</div>
            </div>
        </div>

        <!-- Pricing Summary -->
        <div class="form-section">
            <h5 class="form-section-title">
                <i class="fas fa-calculator me-2"></i>
                Estimated Cost
            </h5>
            
            <div class="price-calculator">
                <div class="price-item">
                    <span>Hourly Rate:</span>
                    <span class="fw-bold">$<span id="displayRate"><?php echo $handyman['hourly_rate'] ?? 0; ?></span>/hr</span>
                </div>
                <div class="price-item">
                    <span>Duration:</span>
                    <span class="fw-bold" id="displayDuration">1 hour</span>
                </div>
                <div class="price-item">
                    <span>Subtotal:</span>
                    <span class="fw-bold">$<span id="subtotal"><?php echo ($handyman['hourly_rate'] ?? 0) * 1; ?></span></span>
                </div>
                <div class="price-item">
                    <span>Service Fee (5%):</span>
                    <span class="fw-bold">$<span id="serviceFee"><?php echo round(($handyman['hourly_rate'] ?? 0) * 1 * 0.05, 2); ?></span></span>
                </div>
                <div class="price-item">
                    <span>Total Estimate:</span>
                    <span class="fw-bold text-primary fs-5">$<span id="total"><?php echo round(($handyman['hourly_rate'] ?? 0) * 1 * 1.05, 2); ?></span></span>
                </div>
            </div>
            
            <p class="text-muted small mb-0 mt-3">
                <i class="fas fa-info-circle me-1"></i>
                Final cost may vary based on actual time and materials. The service fee covers platform costs and insurance.
            </p>
        </div>

        <!-- Submit -->
        <div class="text-end">
            <a href="<?php echo url('public/handyman-profile.php?id=' . $handyman_id); ?>" class="btn btn-secondary btn-lg me-2">
                <i class="fas fa-times me-2"></i>
                Cancel
            </a>
            <button type="submit" class="btn btn-primary btn-lg" id="submitBtn">
                <i class="fas fa-paper-plane me-2"></i>
                Send Booking Request
            </button>
        </div>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    // Job selection auto-fill
    $('#jobSelect').on('change', function() {
        var selected = $(this).find('option:selected');
        if (selected.val()) {
            $('#description').val(selected.data('description'));
            $('#location').val(selected.data('location'));
            $('#proposedRate').val(selected.data('budget') / 8); // Approximate hourly rate based on budget
            
            // Show job preview
            $('#previewTitle').text(selected.data('title'));
            $('#previewDescription').text(selected.data('description'));
            $('#previewLocation').text(selected.data('location'));
            $('#previewBudget').text(selected.data('budget'));
            $('#jobPreview').addClass('show');
        } else {
            $('#description').val('');
            $('#location').val('');
            $('#jobPreview').removeClass('show');
        }
        updateEstimate();
    });
    
    // Calculate estimated total
    function updateEstimate() {
        var hourlyRate = parseFloat($('#proposedRate').val()) || <?php echo $handyman['hourly_rate'] ?? 0; ?>;
        var duration = parseInt($('#durationHours').val()) || 1;
        var subtotal = hourlyRate * duration;
        var serviceFee = subtotal * 0.05;
        var total = subtotal + serviceFee;
        
        $('#displayRate').text(hourlyRate.toFixed(2));
        $('#displayDuration').text(duration + ' hour' + (duration > 1 ? 's' : ''));
        $('#subtotal').text(subtotal.toFixed(2));
        $('#serviceFee').text(serviceFee.toFixed(2));
        $('#total').text(total.toFixed(2));
    }
    
    $('#proposedRate, #durationHours').on('input change', updateEstimate);
    updateEstimate(); // Initial calculation
    
    // Date validation
    var today = new Date().toISOString().split('T')[0];
    $('#scheduledDate').attr('min', today);
    
    // Form submission handling
    $('#bookingForm').on('submit', function(e) {
        var submitBtn = $('#submitBtn');
        submitBtn.prop('disabled', true);
        submitBtn.html('<span class="spinner-border spinner-border-sm me-2"></span>Sending...');
        
        // Form will submit normally - this just provides visual feedback
        return true;
    });
    
    // Time slot suggestions based on availability
    $('#scheduledDate').on('change', function() {
        var selectedDate = $(this).val();
        if (selectedDate) {
            var dayOfWeek = new Date(selectedDate).getDay();
            
            // Highlight available time slots based on handyman's availability
            <?php foreach ($availability as $avail): ?>
                if (dayOfWeek === <?php echo $avail['day_of_week']; ?>) {
                    // This day has availability
                    var startTime = '<?php echo substr($avail['start_time'], 0, 5); ?>';
                    var endTime = '<?php echo substr($avail['end_time'], 0, 5); ?>';
                    $('#scheduledTime').attr('placeholder', 'Available ' + startTime + ' - ' + endTime);
                }
            <?php endforeach; ?>
        }
    });
});
</script>

<?php
require_once __DIR__ . '/../includes/components/footer.php';
ob_end_flush();
?>