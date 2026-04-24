/**
 * AJAX File Upload Handler
 * Version: 1.0.0
 */

$(document).ready(function() {
    // Avatar upload form
    $('#avatarUploadForm').on('submit', function(e) {
        e.preventDefault();
        
        let formData = new FormData(this);
        let $btn = $('#uploadBtn');
        let $progress = $('.progress');
        let $progressBar = $('.progress-bar');
        
        // Validate file
        let file = $('#avatar')[0].files[0];
        if (!file) {
            showNotification('Please select a file', 'error');
            return;
        }
        
        // Validate file type
        let allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        if (!allowedTypes.includes(file.type)) {
            showNotification('Invalid file type. Please select JPG, PNG, or GIF.', 'error');
            return;
        }
        
        // Validate file size (2MB)
        if (file.size > 2 * 1024 * 1024) {
            showNotification('File size exceeds 2MB limit.', 'error');
            return;
        }
        
        // Disable button and show progress
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Uploading...');
        $progress.show();
        
        $.ajax({
            url: '/upload-avatar.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            xhr: function() {
                let xhr = new window.XMLHttpRequest();
                
                // Upload progress
                xhr.upload.addEventListener('progress', function(e) {
                    if (e.lengthComputable) {
                        let percent = Math.round((e.loaded / e.total) * 100);
                        $progressBar.css('width', percent + '%').attr('aria-valuenow', percent);
                    }
                }, false);
                
                return xhr;
            },
            success: function(response) {
                if (response.success) {
                    // Update avatar image
                    $('#profileAvatar').attr('src', response.avatar_url + '?t=' + new Date().getTime());
                    
                    // Show success message
                    showNotification(response.message, 'success');
                    
                    // Close modal after 1 second
                    setTimeout(function() {
                        $('#uploadAvatarModal').modal('hide');
                    }, 1000);
                } else {
                    showNotification(response.message, 'error');
                }
            },
            error: function(xhr, status, error) {
                let message = 'Upload failed. Please try again.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                showNotification(message, 'error');
            },
            complete: function() {
                // Reset button and progress
                $btn.prop('disabled', false).html('<i class="fas fa-upload"></i> Upload');
                $progress.hide();
                $progressBar.css('width', '0%');
                
                // Reset form
                $('#avatarUploadForm')[0].reset();
                $('#uploadPreview').hide();
            }
        });
    });
    
    // Document upload
    $('.document-upload-form').on('submit', function(e) {
        e.preventDefault();
        
        let formData = new FormData(this);
        let $form = $(this);
        let $btn = $form.find('button[type="submit"]');
        let documentType = $form.data('document-type');
        
        // Validate file
        let fileInput = $form.find('input[type="file"]')[0];
        if (!fileInput.files || !fileInput.files[0]) {
            showNotification('Please select a file', 'error');
            return;
        }
        
        let file = fileInput.files[0];
        
        // Validate file type
        let allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'];
        if (!allowedTypes.includes(file.type)) {
            showNotification('Invalid file type. Please select JPG, PNG, GIF, or PDF.', 'error');
            return;
        }
        
        // Validate file size (10MB)
        if (file.size > 10 * 1024 * 1024) {
            showNotification('File size exceeds 10MB limit.', 'error');
            return;
        }
        
        // Disable button
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Uploading...');
        
        $.ajax({
            url: '/dashboard/handyman/upload-document.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    showNotification(response.message, 'success');
                    
                    // Update document list
                    if (typeof loadDocuments === 'function') {
                        loadDocuments();
                    }
                    
                    // Reset form
                    $form[0].reset();
                    
                    // Close modal if exists
                    let modal = $form.closest('.modal');
                    if (modal.length) {
                        setTimeout(function() {
                            modal.modal('hide');
                        }, 1000);
                    }
                } else {
                    showNotification(response.message, 'error');
                }
            },
            error: function(xhr, status, error) {
                let message = 'Upload failed. Please try again.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                showNotification(message, 'error');
            },
            complete: function() {
                $btn.prop('disabled', false).html('<i class="fas fa-upload"></i> Upload Document');
            }
        });
    });
    
    // Portfolio image upload
    $('#portfolioUploadForm').on('submit', function(e) {
        e.preventDefault();
        
        let formData = new FormData(this);
        let $btn = $('#uploadPortfolioBtn');
        
        // Validate file
        let fileInput = $('#portfolio_image')[0];
        if (!fileInput.files || !fileInput.files[0]) {
            showNotification('Please select an image', 'error');
            return;
        }
        
        let file = fileInput.files[0];
        
        // Validate file type
        let allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        if (!allowedTypes.includes(file.type)) {
            showNotification('Invalid file type. Please select JPG, PNG, or GIF.', 'error');
            return;
        }
        
        // Validate file size (5MB)
        if (file.size > 5 * 1024 * 1024) {
            showNotification('File size exceeds 5MB limit.', 'error');
            return;
        }
        
        // Disable button
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Uploading...');
        
        $.ajax({
            url: '/dashboard/handyman/upload-portfolio.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    showNotification(response.message, 'success');
                    
                    // Reload portfolio grid
                    if (typeof loadPortfolio === 'function') {
                        loadPortfolio();
                    }
                    
                    // Reset form
                    $('#portfolioUploadForm')[0].reset();
                    $('#portfolioPreview').hide();
                    
                    // Close modal
                    setTimeout(function() {
                        $('#uploadPortfolioModal').modal('hide');
                    }, 1000);
                } else {
                    showNotification(response.message, 'error');
                }
            },
            error: function(xhr, status, error) {
                let message = 'Upload failed. Please try again.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                showNotification(message, 'error');
            },
            complete: function() {
                $btn.prop('disabled', false).html('<i class="fas fa-upload"></i> Upload to Portfolio');
            }
        });
    });
    
    // Drag and drop upload
    $('.dropzone').on('dragover', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).addClass('dragover');
    });
    
    $('.dropzone').on('dragleave', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('dragover');
    });
    
    $('.dropzone').on('drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('dragover');
        
        let files = e.originalEvent.dataTransfer.files;
        if (files.length > 0) {
            let $fileInput = $(this).find('input[type="file"]');
            $fileInput.prop('files', files);
            
            // Trigger change event
            $fileInput.trigger('change');
            
            // Show preview if it's an image
            if (files[0].type.startsWith('image/')) {
                showImagePreview(files[0], $(this).find('.preview-container'));
            }
        }
    });
    
    // Image preview on file select
    $('input[type="file"][accept*="image"]').on('change', function() {
        let file = this.files[0];
        if (file) {
            let $preview = $(this).closest('.upload-area').find('.preview-container');
            showImagePreview(file, $preview);
        }
    });
});

/**
 * Show image preview
 */
function showImagePreview(file, $container) {
    let reader = new FileReader();
    reader.onload = function(e) {
        $container.html('<img src="' + e.target.result + '" class="img-preview">').show();
    }
    reader.readAsDataURL(file);
}

/**
 * Show notification
 */
function showNotification(message, type = 'info') {
    // Create notification container if it doesn't exist
    if ($('#notificationContainer').length === 0) {
        $('body').append('<div id="notificationContainer" style="position: fixed; top: 20px; right: 20px; z-index: 9999;"></div>');
    }
    
    // Set icon based on type
    let icon = 'fa-info-circle';
    let bgColor = '#17a2b8';
    
    switch(type) {
        case 'success':
            icon = 'fa-check-circle';
            bgColor = '#28a745';
            break;
        case 'error':
            icon = 'fa-exclamation-circle';
            bgColor = '#dc3545';
            break;
        case 'warning':
            icon = 'fa-exclamation-triangle';
            bgColor = '#ffc107';
            break;
    }
    
    // Create notification
    let notificationId = 'notif_' + Date.now();
    let notification = `
        <div id="${notificationId}" class="notification" style="
            background-color: ${bgColor};
            color: white;
            padding: 15px 20px;
            margin-bottom: 10px;
            border-radius: 5px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            animation: slideIn 0.3s ease;
            max-width: 350px;
        ">
            <i class="fas ${icon}" style="margin-right: 10px; font-size: 18px;"></i>
            <div style="flex: 1;">${message}</div>
            <button onclick="$('#${notificationId}').remove()" style="
                background: none;
                border: none;
                color: white;
                cursor: pointer;
                font-size: 18px;
                margin-left: 10px;
            ">×</button>
        </div>
    `;
    
    // Add to container
    $('#notificationContainer').append(notification);
    
    // Auto remove after 5 seconds
    setTimeout(function() {
        $('#' + notificationId).fadeOut(function() {
            $(this).remove();
        });
    }, 5000);
}

// Add animation styles
$('head').append(`
    <style>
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
        
        .dropzone {
            border: 2px dashed #dee2e6;
            border-radius: 5px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s;
        }
        
        .dropzone.dragover {
            border-color: #007bff;
            background-color: rgba(0,123,255,0.1);
        }
        
        .img-preview {
            max-width: 100%;
            max-height: 200px;
            margin-top: 10px;
            border-radius: 5px;
        }
        
        .preview-container {
            margin-top: 10px;
            text-align: center;
        }
    </style>
`);
/**
 * UPLOAD JAVASCRIPT
 * Handles file uploads with progress
 * Phase 2 - Handyman Platform
 */

$(document).ready(function() {
    // Initialize file upload inputs
    $('.custom-file-input').on('change', function() {
        var fileName = $(this).val().split('\\').pop();
        $(this).siblings('.custom-file-label').addClass('selected').html(fileName);
    });
    
    // Drag and drop upload
    var dropZone = $('.upload-area');
    
    if (dropZone.length) {
        // Prevent default drag behaviors
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            document.addEventListener(eventName, preventDefaults, false);
        });
        
        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        // Highlight drop zone when dragging over it
        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.on(eventName, function() {
                $(this).addClass('dragover');
            });
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.on(eventName, function() {
                $(this).removeClass('dragover');
            });
        });
        
        // Handle dropped files
        dropZone.on('drop', function(e) {
            var files = e.originalEvent.dataTransfer.files;
            var input = $(this).find('input[type="file"]');
            
            if (input.length) {
                input.prop('files', files);
                input.trigger('change');
                uploadFile(input);
            }
        });
        
        // Click to upload
        dropZone.on('click', function() {
            $(this).find('input[type="file"]').click();
        });
    }
    
    // File validation
    $('input[type="file"]').on('change', function() {
        var file = this.files[0];
        var maxSize = $(this).data('max-size') || 10 * 1024 * 1024; // Default 10MB
        var allowedTypes = $(this).data('allowed-types') || ['image/jpeg', 'image/png', 'image/gif'];
        
        if (file) {
            // Check file size
            if (file.size > maxSize) {
                showUploadError('File size exceeds limit', $(this));
                $(this).val('');
                return;
            }
            
            // Check file type
            if (allowedTypes.length && !allowedTypes.includes(file.type)) {
                showUploadError('File type not allowed', $(this));
                $(this).val('');
                return;
            }
            
            // Auto-upload if enabled
            if ($(this).data('auto-upload')) {
                uploadFile($(this));
            }
        }
    });
    
    // Upload file function
    window.uploadFile = function(input, options) {
        var file = input[0].files[0];
        if (!file) return;
        
        var url = input.data('upload-url') || '/upload.php';
        var formData = new FormData();
        formData.append('file', file);
        
        // Add additional data
        if (input.data('additional')) {
            var additional = input.data('additional').split(',');
            additional.forEach(function(key) {
                var value = $('[name="' + key + '"]').val();
                if (value) formData.append(key, value);
            });
        }
        
        // Show progress bar
        var progressContainer = input.closest('.upload-container').find('.upload-progress');
        var progressBar = progressContainer.find('.progress-bar');
        var statusText = progressContainer.find('.status-text');
        
        progressContainer.show();
        progressBar.css('width', '0%').text('0%');
        statusText.text('Uploading...');
        
        // Disable input during upload
        input.prop('disabled', true);
        
        $.ajax({
            url: url,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            xhr: function() {
                var xhr = new window.XMLHttpRequest();
                
                // Upload progress
                xhr.upload.addEventListener('progress', function(e) {
                    if (e.lengthComputable) {
                        var percent = Math.round((e.loaded / e.total) * 100);
                        progressBar.css('width', percent + '%').text(percent + '%');
                        
                        if (percent === 100) {
                            statusText.text('Processing...');
                        }
                    }
                });
                
                return xhr;
            },
            success: function(response) {
                progressBar.css('width', '100%').text('100%');
                statusText.text('Upload complete!');
                
                if (typeof options === 'function') {
                    options(response);
                } else if (input.data('success')) {
                    var callback = window[input.data('success')];
                    if (typeof callback === 'function') {
                        callback(response);
                    }
                }
                
                // Trigger success event
                input.trigger('uploadComplete', response);
            },
            error: function(xhr, status, error) {
                progressContainer.hide();
                showUploadError('Upload failed: ' + error, input);
                
                // Trigger error event
                input.trigger('uploadError', error);
            },
            complete: function() {
                input.prop('disabled', false);
                
                // Hide progress after delay
                setTimeout(function() {
                    progressContainer.fadeOut();
                }, 2000);
            }
        });
    };
    
    // Show upload error
    function showUploadError(message, input) {
        var errorContainer = input.closest('.upload-container').find('.upload-error');
        errorContainer.text(message).show();
        
        setTimeout(function() {
            errorContainer.fadeOut();
        }, 5000);
    }
    
    // Multiple file upload
    window.uploadMultipleFiles = function(input, options) {
        var files = input[0].files;
        var totalFiles = files.length;
        var uploaded = 0;
        
        for (var i = 0; i < files.length; i++) {
            (function(index) {
                var file = files[index];
                var formData = new FormData();
                formData.append('file[]', file);
                
                $.ajax({
                    url: input.data('upload-url') || '/upload-multiple.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(response) {
                        uploaded++;
                        
                        if (uploaded === totalFiles) {
                            if (typeof options === 'function') {
                                options(response);
                            }
                        }
                    }
                });
            })(i);
        }
    };
    
    // Image preview before upload
    $('.preview-image').on('change', function() {
        var preview = $(this).data('preview');
        var file = this.files[0];
        
        if (file) {
            var reader = new FileReader();
            
            reader.onload = function(e) {
                $('#' + preview).attr('src', e.target.result).show();
            }
            
            reader.readAsDataURL(file);
        }
    });
});