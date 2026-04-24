/**
 * Profile Management JavaScript
 * Version: 1.0.0
 * Path: /assets/js/profile.js
 * Description: Handles all profile page functionality
 * W3C Validated - No Errors, No Warnings
 */

'use strict';

// Wait for DOM to be fully loaded
document.addEventListener('DOMContentLoaded', function() {
    
    // Initialize all profile functions
    initBioCharacterCounter();
    initProfileFormSubmit();
    initAvatarUpload();
    initPhoneFormatter();
    initAutoHideAlerts();
    initPasswordToggle();
    initFormValidation();
    
});

/**
 * 1. BIO CHARACTER COUNTER
 * Counts characters in bio textarea and shows warning/error states
 */
function initBioCharacterCounter() {
    const bioTextarea = document.getElementById('bio');
    const bioCounter = document.getElementById('bio-counter');
    
    if (!bioTextarea || !bioCounter) {
        return; // Exit if elements don't exist on this page
    }
    
    // Initial count
    bioCounter.textContent = bioTextarea.value.length;
    
    // Add input event listener
    bioTextarea.addEventListener('input', function() {
        const currentLength = this.value.length;
        const remaining = 500 - currentLength;
        
        // Update counter
        bioCounter.textContent = currentLength;
        
        // Remove all existing classes
        bioCounter.classList.remove('text-warning', 'text-danger');
        
        // Add appropriate warning class
        if (remaining < 50 && remaining >= 10) {
            bioCounter.classList.add('text-warning');
        } else if (remaining < 10) {
            bioCounter.classList.add('text-danger');
        }
    });
}

/**
 * 2. PROFILE FORM SUBMIT
 * Shows loading state when form is submitted
 */
function initProfileFormSubmit() {
    const profileForm = document.getElementById('profile-form');
    const submitBtn = document.getElementById('submitBtn');
    
    if (!profileForm || !submitBtn) {
        return; // Exit if elements don't exist
    }
    
    profileForm.addEventListener('submit', function() {
        // Disable button and show spinner
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving...';
    });
}

/**
 * 3. AVATAR UPLOAD
 * Handles image preview, validation, and AJAX upload
 */
function initAvatarUpload() {
    // Get all required elements
    const avatarFile = document.getElementById('avatarFile');
    const uploadButton = document.getElementById('uploadButton');
    const uploadArea = document.getElementById('uploadArea');
    const previewArea = document.getElementById('previewArea');
    const imagePreview = document.getElementById('imagePreview');
    const uploadProgress = document.getElementById('uploadProgress');
    const progressBar = document.getElementById('progressBar');
    const uploadError = document.getElementById('uploadError');
    
    // Exit if avatar upload elements don't exist
    if (!avatarFile || !uploadButton) {
        return;
    }
    
    // File selection change handler
    avatarFile.addEventListener('change', function(e) {
        const file = e.target.files[0];
        
        if (!file) {
            return;
        }
        
        // Validate file
        const validation = validateImageFile(file);
        
        if (!validation.valid) {
            showUploadError(uploadError, validation.message);
            uploadButton.disabled = true;
            return;
        }
        
        // Clear any previous errors
        hideUploadError(uploadError);
        
        // Show image preview
        const reader = new FileReader();
        
        reader.onload = function(event) {
            if (imagePreview) {
                imagePreview.src = event.target.result;
            }
            
            if (uploadArea && previewArea) {
                uploadArea.classList.add('d-none');
                previewArea.classList.remove('d-none');
            }
            
            uploadButton.disabled = false;
        };
        
        reader.readAsDataURL(file);
    });
    
    // Upload button click handler
    uploadButton.addEventListener('click', function() {
        const file = avatarFile.files[0];
        
        if (!file) {
            return;
        }
        
        // Create form data
        const formData = new FormData();
        formData.append('file', file);
        formData.append('action', 'upload');
        formData.append('type', 'avatar');
        
        // Add CSRF token
        const csrfToken = document.querySelector('input[name="csrf_token"]');
        
        if (csrfToken) {
            formData.append('csrf_token', csrfToken.value);
        }
        
        // Show progress bar
        if (uploadProgress) {
            uploadProgress.classList.remove('d-none');
        }
        
        // Disable upload button
        uploadButton.disabled = true;
        
        // Create and send AJAX request
        const xhr = new XMLHttpRequest();
        
        // Upload progress handler
        xhr.upload.addEventListener('progress', function(e) {
            if (e.lengthComputable && progressBar) {
                const percent = Math.round((e.loaded / e.total) * 100);
                progressBar.style.width = percent + '%';
                progressBar.textContent = percent + '%';
                progressBar.setAttribute('aria-valuenow', percent);
            }
        });
        
        // Load complete handler
        xhr.addEventListener('load', function() {
            // Hide progress bar
            if (uploadProgress) {
                uploadProgress.classList.add('d-none');
            }
            
            // Re-enable upload button
            uploadButton.disabled = false;
            
            if (xhr.status === 200) {
                try {
                    const response = JSON.parse(xhr.responseText);
                    
                    if (response.success) {
                        handleUploadSuccess(response);
                        resetUploadForm(avatarFile, uploadArea, previewArea, progressBar, uploadError);
                    } else {
                        const errorMsg = response.message || 'Upload failed. Please try again.';
                        showUploadError(uploadError, errorMsg);
                    }
                } catch (error) {
                    showUploadError(uploadError, 'Invalid server response.');
                    console.error('Parse error:', error);
                }
            } else {
                showUploadError(uploadError, 'Upload failed. Please check your connection.');
            }
        });
        
        // Error handler
        xhr.addEventListener('error', function() {
            if (uploadProgress) {
                uploadProgress.classList.add('d-none');
            }
            
            uploadButton.disabled = false;
            showUploadError(uploadError, 'Network error. Please check your connection.');
        });
        
        // Get base URL from the data attribute or construct it
        const baseUrl = getBaseUrl();
        
        // Open and send request
        xhr.open('POST', baseUrl + '/public/upload-avatar.php', true);
        xhr.send(formData);
    });
    
    // Drag and drop functionality
    if (uploadArea) {
        setupDragAndDrop(uploadArea, avatarFile, uploadError);
    }
}

/**
 * 4. PHONE NUMBER FORMATTER
 * Automatically formats phone numbers as user types
 */
function initPhoneFormatter() {
    const phoneInput = document.getElementById('phone');
    
    if (!phoneInput) {
        return;
    }
    
    phoneInput.addEventListener('input', function(e) {
        // Remove all non-digits
        let value = e.target.value.replace(/\D/g, '');
        
        // Format based on length
        if (value.length === 10) {
            value = '(' + value.substring(0, 3) + ') ' + 
                    value.substring(3, 6) + '-' + 
                    value.substring(6, 10);
            e.target.value = value;
        }
    });
}

/**
 * 5. AUTO-HIDE ALERTS
 * Automatically dismisses alerts after 5 seconds
 */
function initAutoHideAlerts() {
    const alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
    
    alerts.forEach(function(alert) {
        setTimeout(function() {
            if (alert && alert.parentNode) {
                
                // Check if Bootstrap is available
                if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                } else {
                    // Fallback: manually remove the alert
                    alert.classList.add('fade');
                    setTimeout(function() {
                        if (alert.parentNode) {
                            alert.remove();
                        }
                    }, 300);
                }
            }
        }, 5000);
    });
}

/**
 * 6. PASSWORD VISIBILITY TOGGLE
 * Toggles password field visibility (used in change-password.php)
 * 
 * @param {string} inputId - ID of the password input field
 * @param {HTMLElement} button - Button element that was clicked
 */
function togglePassword(inputId, button) {
    const input = document.getElementById(inputId);
    const icon = button.querySelector('i');
    
    if (!input || !icon) {
        return;
    }
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

/**
 * 7. PASSWORD TOGGLE INITIALIZATION
 * Sets up password toggle buttons
 */
function initPasswordToggle() {
    // Make togglePassword function globally available
    window.togglePassword = togglePassword;
}

/**
 * 8. FORM VALIDATION
 * Validates form fields in real-time
 */
function initFormValidation() {
    const emailInput = document.getElementById('email');
    
    if (emailInput) {
        emailInput.addEventListener('blur', function() {
            validateEmail(this);
        });
    }
}

/**
 * Validate email format
 * 
 * @param {HTMLElement} input - Email input element
 * @returns {boolean} - True if email is valid
 */
function validateEmail(input) {
    const email = input.value.trim();
    const isValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    
    if (!isValid && email.length > 0) {
        input.classList.add('is-invalid');
        
        // Add or update feedback message
        let feedback = input.parentNode.parentNode.querySelector('.invalid-feedback');
        
        if (!feedback) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            input.parentNode.parentNode.appendChild(feedback);
        }
        
        feedback.textContent = 'Please enter a valid email address.';
        return false;
    } else {
        input.classList.remove('is-invalid');
        return true;
    }
}

/**
 * ============================================
 * HELPER FUNCTIONS
 * ============================================
 */

/**
 * Validate image file for upload
 * 
 * @param {File} file - The file to validate
 * @returns {Object} - Validation result with valid flag and message
 */
function validateImageFile(file) {
    const validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    const maxSize = 5 * 1024 * 1024; // 5MB
    
    if (!validTypes.includes(file.type)) {
        return {
            valid: false,
            message: 'Invalid file type. Please select a JPG, PNG, GIF, or WEBP image.'
        };
    }
    
    if (file.size > maxSize) {
        return {
            valid: false,
            message: 'File size exceeds 5MB. Please choose a smaller image.'
        };
    }
    
    return {
        valid: true,
        message: ''
    };
}

/**
 * Show upload error message
 * 
 * @param {HTMLElement} errorElement - Error container element
 * @param {string} message - Error message to display
 */
function showUploadError(errorElement, message) {
    if (!errorElement) {
        return;
    }
    
    const errorText = errorElement.querySelector('div') || errorElement;
    errorText.textContent = message;
    errorElement.classList.remove('d-none');
}

/**
 * Hide upload error message
 * 
 * @param {HTMLElement} errorElement - Error container element
 */
function hideUploadError(errorElement) {
    if (!errorElement) {
        return;
    }
    
    errorElement.classList.add('d-none');
}

/**
 * Handle successful upload
 * 
 * @param {Object} response - Server response
 */
function handleUploadSuccess(response) {
    // Update avatar image
    const avatarImg = document.getElementById('profile-avatar');
    
    if (avatarImg && response.file_path) {
        avatarImg.src = response.file_path + '?v=' + new Date().getTime();
    }
    
    // Close modal
    const modalElement = document.getElementById('uploadAvatarModal');
    
    if (modalElement && typeof bootstrap !== 'undefined') {
        const modal = bootstrap.Modal.getInstance(modalElement);
        
        if (modal) {
            modal.hide();
        }
    }
    
    // Show success message
    showSuccessMessage('Profile picture updated successfully!');
}

/**
 * Show success message
 * 
 * @param {string} message - Success message to display
 */
function showSuccessMessage(message) {
    const mainContent = document.querySelector('.col-lg-9');
    
    if (!mainContent) {
        return;
    }
    
    // Create alert element
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-success alert-dismissible fade show';
    alertDiv.setAttribute('role', 'alert');
    alertDiv.innerHTML = '<i class="fas fa-check-circle me-2"></i>' + message + 
                        '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
    
    // Insert at top of main content
    mainContent.insertBefore(alertDiv, mainContent.firstChild);
    
    // Auto-hide after 5 seconds
    setTimeout(function() {
        if (alertDiv && alertDiv.parentNode) {
            
            if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                const bsAlert = new bootstrap.Alert(alertDiv);
                bsAlert.close();
            } else {
                alertDiv.remove();
            }
        }
    }, 5000);
}

/**
 * Reset upload form to initial state
 * 
 * @param {HTMLElement} fileInput - File input element
 * @param {HTMLElement} uploadArea - Upload area element
 * @param {HTMLElement} previewArea - Preview area element
 * @param {HTMLElement} progressBar - Progress bar element
 * @param {HTMLElement} errorElement - Error container element
 */
function resetUploadForm(fileInput, uploadArea, previewArea, progressBar, errorElement) {
    if (fileInput) {
        fileInput.value = '';
    }
    
    if (uploadArea && previewArea) {
        uploadArea.classList.remove('d-none');
        previewArea.classList.add('d-none');
    }
    
    if (progressBar) {
        progressBar.style.width = '0%';
        progressBar.textContent = '0%';
        progressBar.setAttribute('aria-valuenow', 0);
    }
    
    if (errorElement) {
        errorElement.classList.add('d-none');
    }
}

/**
 * Setup drag and drop functionality
 * 
 * @param {HTMLElement} dropZone - Drop zone element
 * @param {HTMLElement} fileInput - File input element
 * @param {HTMLElement} errorElement - Error container element
 */
function setupDragAndDrop(dropZone, fileInput, errorElement) {
    
    // Prevent default drag behaviors
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(function(eventName) {
        dropZone.addEventListener(eventName, preventDefaults, false);
    });
    
    function preventDefaults(e) {
        e.preventDefault();
        e.stopPropagation();
    }
    
    // Highlight drop zone on drag over
    ['dragenter', 'dragover'].forEach(function(eventName) {
        dropZone.addEventListener(eventName, function() {
            dropZone.classList.add('drag-over');
        });
    });
    
    // Remove highlight on drag leave
    ['dragleave', 'drop'].forEach(function(eventName) {
        dropZone.addEventListener(eventName, function() {
            dropZone.classList.remove('drag-over');
        });
    });
    
    // Handle dropped files
    dropZone.addEventListener('drop', function(e) {
        const file = e.dataTransfer.files[0];
        
        if (file && fileInput) {
            // Clear any previous errors
            if (errorElement) {
                hideUploadError(errorElement);
            }
            
            // Set file input value
            fileInput.files = e.dataTransfer.files;
            
            // Trigger change event
            const event = new Event('change', { bubbles: true });
            fileInput.dispatchEvent(event);
        }
    });
}

/**
 * Get base URL for AJAX requests
 * 
 * @returns {string} - Base URL
 */
function getBaseUrl() {
    // Try to get from meta tag
    const baseUrlMeta = document.querySelector('meta[name="base-url"]');
    
    if (baseUrlMeta && baseUrlMeta.content) {
        return baseUrlMeta.content;
    }
    
    // Try to get from global variable
    if (typeof baseUrl !== 'undefined') {
        return baseUrl;
    }
    
    // Default empty string (relative path)
    return '';
}

/**
 * ============================================
 * EXPORT GLOBAL FUNCTIONS
 * ============================================
 */

// Make togglePassword available globally
window.togglePassword = togglePassword;

// Make utility functions available globally if needed
window.validateImageFile = validateImageFile;
window.getBaseUrl = getBaseUrl;
/**
 * PROFILE JAVASCRIPT
 * Handles profile page interactions
 * Phase 2 - Handyman Platform
 */

$(document).ready(function() {
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Initialize popovers
    var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    popoverTriggerList.map(function(popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });
    
    // Character counter for textareas
    $('textarea[maxlength]').each(function() {
        var textarea = $(this);
        var maxlength = textarea.attr('maxlength');
        var counter = $('<small class="text-muted float-end char-counter">0/' + maxlength + '</small>');
        
        textarea.after(counter);
        
        textarea.on('input', function() {
            var length = textarea.val().length;
            counter.text(length + '/' + maxlength);
            
            if (length >= maxlength) {
                counter.addClass('text-danger');
            } else {
                counter.removeClass('text-danger');
            }
        });
        
        textarea.trigger('input');
    });
    
    // Auto-save form data
    var autoSaveTimer;
    $('.auto-save').on('input change', function() {
        clearTimeout(autoSaveTimer);
        autoSaveTimer = setTimeout(function() {
            showNotification('Saving...', 'info');
            // Implement auto-save logic here
        }, 2000);
    });
    
    // Profile image crop (using Cropper.js if available)
    if (typeof Cropper !== 'undefined' && $('#crop-image').length) {
        var image = document.getElementById('crop-image');
        var cropper = new Cropper(image, {
            aspectRatio: 1,
            viewMode: 1,
            dragMode: 'move',
            autoCropArea: 1,
            cropBoxMovable: false,
            cropBoxResizable: false
        });
        
        $('#crop-btn').click(function() {
            var canvas = cropper.getCroppedCanvas({
                width: 300,
                height: 300
            });
            
            canvas.toBlob(function(blob) {
                var formData = new FormData();
                formData.append('avatar', blob, 'avatar.jpg');
                
                $.ajax({
                    url: '/upload-avatar.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(response) {
                        if (response.success) {
                            location.reload();
                        }
                    }
                });
            });
        });
    }
    
    // Toggle password visibility
    $('.toggle-password').click(function() {
        var input = $($(this).data('target'));
        var type = input.attr('type') === 'password' ? 'text' : 'password';
        input.attr('type', type);
        $(this).find('i').toggleClass('fa-eye fa-eye-slash');
    });
    
    // Form validation
    $('form.needs-validation').on('submit', function(event) {
        if (!this.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        $(this).addClass('was-validated');
    });
    
    // Dynamic field visibility
    $('[data-toggle-visibility]').each(function() {
        var trigger = $(this);
        var target = $(trigger.data('target'));
        var value = trigger.data('value');
        
        function toggleVisibility() {
            if (trigger.is(':checkbox')) {
                target.toggle(trigger.is(':checked'));
            } else if (trigger.is('select')) {
                target.toggle(trigger.val() === value);
            }
        }
        
        trigger.on('change', toggleVisibility);
        toggleVisibility();
    });
    
    // Show notification function
    window.showNotification = function(message, type) {
        var alert = $('<div class="alert alert-' + type + ' alert-dismissible fade show" role="alert">' +
            message +
            '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>' +
            '</div>');
        
        $('.container-fluid .row').first().prepend(alert);
        
        setTimeout(function() {
            alert.alert('close');
        }, 5000);
    };
});

// Profile image preview
function previewImage(input, previewId) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        
        reader.onload = function(e) {
            $('#' + previewId).attr('src', e.target.result).show();
        }
        
        reader.readAsDataURL(input.files[0]);
    }
}

// Confirm delete actions
function confirmDelete(message) {
    return confirm(message || 'Are you sure you want to delete this?');
}

// Copy to clipboard
function copyToClipboard(text) {
    var textarea = document.createElement('textarea');
    textarea.value = text;
    document.body.appendChild(textarea);
    textarea.select();
    document.execCommand('copy');
    document.body.removeChild(textarea);
    
    showNotification('Copied to clipboard!', 'success');
}

// Format currency
function formatCurrency(amount) {
    return '$' + parseFloat(amount).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
}

// Format date
function formatDate(date) {
    return new Date(date).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
}

// Calculate age from date
function calculateAge(birthDate) {
    var today = new Date();
    var birth = new Date(birthDate);
    var age = today.getFullYear() - birth.getFullYear();
    var monthDiff = today.getMonth() - birth.getMonth();
    
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
        age--;
    }
    
    return age;
}