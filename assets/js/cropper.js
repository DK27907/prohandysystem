/**
 * CROPPER.JS - Image Cropping
 * Include this in your HTML: 
 * <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.13/cropper.min.css">
 * <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.13/cropper.min.js"></script>
 * 
 * This file contains initialization code for Cropper.js
 */

$(document).ready(function() {
    // Initialize cropper for avatar
    if ($('#avatar-cropper').length && typeof Cropper !== 'undefined') {
        var image = document.getElementById('avatar-cropper');
        var cropper = new Cropper(image, {
            aspectRatio: 1,
            viewMode: 1,
            dragMode: 'move',
            autoCropArea: 1,
            cropBoxMovable: false,
            cropBoxResizable: false,
            guides: true,
            center: true,
            highlight: false,
            background: true,
            responsive: true,
            checkCrossOrigin: false,
            checkOrientation: true,
            modal: true,
            scalable: true,
            zoomable: true,
            zoomOnTouch: true,
            zoomOnWheel: true,
            movable: true,
            rotatable: false,
            crop: function(event) {
                console.log(event.detail.x);
            }
        });
        
        // Rotate buttons
        $('#rotate-left').click(function() {
            cropper.rotate(-90);
        });
        
        $('#rotate-right').click(function() {
            cropper.rotate(90);
        });
        
        // Zoom buttons
        $('#zoom-in').click(function() {
            cropper.zoom(0.1);
        });
        
        $('#zoom-out').click(function() {
            cropper.zoom(-0.1);
        });
        
        // Reset button
        $('#reset-crop').click(function() {
            cropper.reset();
        });
        
        // Crop and upload
        $('#crop-upload').click(function() {
            var canvas = cropper.getCroppedCanvas({
                width: 300,
                height: 300,
                minWidth: 100,
                minHeight: 100,
                maxWidth: 500,
                maxHeight: 500,
                fillColor: '#fff',
                imageSmoothingEnabled: true,
                imageSmoothingQuality: 'high'
            });
            
            canvas.toBlob(function(blob) {
                var formData = new FormData();
                formData.append('avatar', blob, 'avatar.jpg');
                
                // Show progress
                $('#crop-progress').show();
                $('#crop-upload').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Uploading...');
                
                $.ajax({
                    url: '/upload-avatar.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    xhr: function() {
                        var xhr = new window.XMLHttpRequest();
                        
                        xhr.upload.addEventListener('progress', function(e) {
                            if (e.lengthComputable) {
                                var percent = Math.round((e.loaded / e.total) * 100);
                                $('#crop-progress .progress-bar').css('width', percent + '%').text(percent + '%');
                            }
                        });
                        
                        return xhr;
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#profile-image').attr('src', response.path + '?t=' + new Date().getTime());
                            $('#crop-modal').modal('hide');
                            showNotification('Profile image updated!', 'success');
                        } else {
                            showNotification('Error: ' + response.message, 'danger');
                        }
                    },
                    error: function() {
                        showNotification('Upload failed. Please try again.', 'danger');
                    },
                    complete: function() {
                        $('#crop-progress').hide();
                        $('#crop-progress .progress-bar').css('width', '0%').text('0%');
                        $('#crop-upload').prop('disabled', false).html('<i class="fas fa-check"></i> Crop & Upload');
                    }
                });
            });
        });
    }
    
    // Initialize cropper for portfolio images
    if ($('#portfolio-cropper').length && typeof Cropper !== 'undefined') {
        var portfolioCropper = new Cropper(document.getElementById('portfolio-cropper'), {
            aspectRatio: 16 / 9,
            viewMode: 1,
            autoCropArea: 1,
            guides: true,
            center: true,
            background: true,
            responsive: true
        });
        
        $('#crop-portfolio').click(function() {
            var canvas = portfolioCropper.getCroppedCanvas({
                width: 800,
                height: 450
            });
            
            canvas.toBlob(function(blob) {
                var formData = new FormData();
                formData.append('portfolio_image', blob, 'portfolio.jpg');
                formData.append('title', $('#portfolio-title').val());
                formData.append('description', $('#portfolio-description').val());
                formData.append('category', $('#portfolio-category').val());
                
                $.ajax({
                    url: '/dashboard/handyman/portfolio.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(response) {
                        location.reload();
                    }
                });
            });
        });
    }
});

// Helper function to load image for cropping
function loadImageForCropping(input, cropperId) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        
        reader.onload = function(e) {
            $('#' + cropperId).attr('src', e.target.result);
            
            // Reinitialize cropper with new image
            if (typeof Cropper !== 'undefined') {
                var image = document.getElementById(cropperId);
                
                // Destroy old cropper instance
                if (image.cropper) {
                    image.cropper.destroy();
                }
                
                // Create new cropper
                new Cropper(image, {
                    aspectRatio: 1,
                    viewMode: 1,
                    autoCropArea: 1
                });
            }
        }
        
        reader.readAsDataURL(input.files[0]);
    }
}