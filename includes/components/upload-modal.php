<?php
/**
 * Reusable Upload Modal Component
 * Handles file uploads with preview
 * Version: 1.0.0
 */

if (!function_exists('renderUploadModal')) {
    function renderUploadModal($modal_id, $title, $upload_url, $options = []) {
        $accept = $options['accept'] ?? 'image/*';
        $max_size = $options['max_size'] ?? 5; // MB
        $multiple = $options['multiple'] ?? false;
        $show_cropper = $options['show_cropper'] ?? false;
        ?>
        
        <!-- Upload Modal -->
        <div class="modal fade" id="<?php echo $modal_id; ?>" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fas fa-upload"></i> <?php echo $title; ?>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    
                    <div class="modal-body">
                        <!-- Upload Form -->
                        <form id="<?php echo $modal_id; ?>Form" enctype="multipart/form-data">
                            <!-- Drop Zone -->
                            <div class="upload-dropzone text-center p-4" id="<?php echo $modal_id; ?>Dropzone">
                                <i class="fas fa-cloud-upload-alt fa-3x text-muted mb-3"></i>
                                <h6>Drag & Drop files here</h6>
                                <p class="text-muted small">or</p>
                                
                                <div class="mb-3">
                                    <label for="<?php echo $modal_id; ?>File" class="btn btn-outline-primary">
                                        <i class="fas fa-folder-open"></i> Browse Files
                                    </label>
                                    <input type="file" class="d-none" id="<?php echo $modal_id; ?>File" 
                                           name="file" accept="<?php echo $accept; ?>" 
                                           <?php echo $multiple ? 'multiple' : ''; ?>>
                                </div>
                                
                                <p class="text-muted small mb-0">
                                    Maximum file size: <?php echo $max_size; ?>MB
                                </p>
                            </div>
                            
                            <!-- Preview Container -->
                            <div id="<?php echo $modal_id; ?>Preview" class="preview-container mt-3" style="display: none;">
                                <?php if ($show_cropper): ?>
                                    <div class="cropper-container">
                                        <img id="<?php echo $modal_id; ?>Cropper" src="" alt="Preview" class="img-fluid">
                                    </div>
                                <?php else: ?>
                                    <div class="row" id="<?php echo $modal_id; ?>PreviewGrid"></div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Progress Bar -->
                            <div class="progress mt-3" id="<?php echo $modal_id; ?>Progress" style="display: none;">
                                <div class="progress-bar progress-bar-striped progress-bar-animated" 
                                     role="progressbar" style="width: 0%"></div>
                            </div>
                            
                            <!-- Additional Fields -->
                            <?php if (!empty($options['fields'])): ?>
                                <div class="additional-fields mt-3">
                                    <?php foreach ($options['fields'] as $field): ?>
                                        <div class="mb-3">
                                            <label for="<?php echo $modal_id; ?>_<?php echo $field['name']; ?>" 
                                                   class="form-label">
                                                <?php echo $field['label']; ?>
                                            </label>
                                            
                                            <?php if ($field['type'] == 'textarea'): ?>
                                                <textarea class="form-control" 
                                                          id="<?php echo $modal_id; ?>_<?php echo $field['name']; ?>" 
                                                          name="<?php echo $field['name']; ?>" 
                                                          rows="3"><?php echo $field['value'] ?? ''; ?></textarea>
                                            <?php elseif ($field['type'] == 'select'): ?>
                                                <select class="form-control" 
                                                        id="<?php echo $modal_id; ?>_<?php echo $field['name']; ?>" 
                                                        name="<?php echo $field['name']; ?>">
                                                    <?php foreach ($field['options'] as $value => $label): ?>
                                                        <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            <?php else: ?>
                                                <input type="<?php echo $field['type'] ?? 'text'; ?>" 
                                                       class="form-control" 
                                                       id="<?php echo $modal_id; ?>_<?php echo $field['name']; ?>" 
                                                       name="<?php echo $field['name']; ?>" 
                                                       value="<?php echo $field['value'] ?? ''; ?>"
                                                       <?php echo isset($field['required']) && $field['required'] ? 'required' : ''; ?>>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </form>
                        
                        <!-- Error Message -->
                        <div id="<?php echo $modal_id; ?>Error" class="alert alert-danger mt-3" style="display: none;"></div>
                        
                        <!-- Success Message -->
                        <div id="<?php echo $modal_id; ?>Success" class="alert alert-success mt-3" style="display: none;"></div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                        <button type="button" class="btn btn-primary" id="<?php echo $modal_id; ?>UploadBtn">
                            <i class="fas fa-upload"></i> Upload
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
        $(document).ready(function() {
            initializeUploadModal('<?php echo $modal_id; ?>', {
                uploadUrl: '<?php echo $upload_url; ?>',
                maxSize: <?php echo $max_size * 1024 * 1024; ?>,
                multiple: <?php echo $multiple ? 'true' : 'false'; ?>,
                showCropper: <?php echo $show_cropper ? 'true' : 'false'; ?>
            });
        });
        
        function initializeUploadModal(modalId, options) {
            let $modal = $('#' + modalId);
            let $dropzone = $('#' + modalId + 'Dropzone');
            let $fileInput = $('#' + modalId + 'File');
            let $preview = $('#' + modalId + 'Preview');
            let $progress = $('#' + modalId + 'Progress');
            let $progressBar = $progress.find('.progress-bar');
            let $uploadBtn = $('#' + modalId + 'UploadBtn');
            let $error = $('#' + modalId + 'Error');
            let $success = $('#' + modalId + 'Success');
            let $form = $('#' + modalId + 'Form');
            
            let selectedFiles = [];
            
            // Click on dropzone
            $dropzone.on('click', function(e) {
                if (!$(e.target).is('label') && !$(e.target).is('input')) {
                    $fileInput.click();
                }
            });
            
            // File input change
            $fileInput.on('change', function() {
                handleFiles(this.files);
            });
            
            // Drag & drop events
            $dropzone.on('dragover', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).addClass('dragover');
            });
            
            $dropzone.on('dragleave', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).removeClass('dragover');
            });
            
            $dropzone.on('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).removeClass('dragover');
                
                let files = e.originalEvent.dataTransfer.files;
                handleFiles(files);
            });
            
            // Handle selected files
            function handleFiles(files) {
                $error.hide();
                
                if (files.length === 0) return;
                
                // Check multiple
                if (!options.multiple && files.length > 1) {
                    showError('Please select only one file');
                    return;
                }
                
                // Check each file
                for (let i = 0; i < files.length; i++) {
                    let file = files[i];
                    
                    // Check file size
                    if (file.size > options.maxSize) {
                        showError(`File "${file.name}" exceeds size limit`);
                        return;
                    }
                    
                    // Check file type
                    let allowedTypes = options.accept ? options.accept.split(',') : [];
                    if (allowedTypes.length > 0) {
                        let fileType = file.type;
                        let valid = false;
                        
                        for (let type of allowedTypes) {
                            if (type.includes('*')) {
                                let pattern = type.replace('*', '');
                                if (fileType.startsWith(pattern)) {
                                    valid = true;
                                    break;
                                }
                            } else if (fileType === type) {
                                valid = true;
                                break;
                            }
                        }
                        
                        if (!valid) {
                            showError(`File "${file.name}" type not allowed`);
                            return;
                        }
                    }
                }
                
                selectedFiles = files;
                
                // Show preview
                if (options.showCropper) {
                    showCropperPreview(files[0]);
                } else {
                    showPreview(files);
                }
            }
            
            // Show preview for multiple files
            function showPreview(files) {
                let $grid = $('#' + modalId + 'PreviewGrid');
                $grid.empty();
                
                for (let i = 0; i < files.length; i++) {
                    let file = files[i];
                    let reader = new FileReader();
                    
                    reader.onload = function(e) {
                        if (file.type.startsWith('image/')) {
                            $grid.append(`
                                <div class="col-4 mb-2">
                                    <div class="preview-item">
                                        <img src="${e.target.result}" class="img-thumbnail" style="height: 100px; object-fit: cover;">
                                        <small class="d-block text-truncate">${file.name}</small>
                                    </div>
                                </div>
                            `);
                        } else {
                            $grid.append(`
                                <div class="col-4 mb-2">
                                    <div class="preview-item text-center p-2 border">
                                        <i class="fas fa-file fa-2x text-muted"></i>
                                        <small class="d-block text-truncate">${file.name}</small>
                                    </div>
                                </div>
                            `);
                        }
                    }
                    
                    reader.readAsDataURL(file);
                }
                
                $preview.show();
            }
            
            // Show cropper preview
            function showCropperPreview(file) {
                let reader = new FileReader();
                reader.onload = function(e) {
                    let $cropperImg = $('#' + modalId + 'Cropper');
                    $cropperImg.attr('src', e.target.result);
                    
                    // Initialize cropper
                    if ($cropperImg.data('cropper')) {
                        $cropperImg.data('cropper').destroy();
                    }
                    
                    $cropperImg.cropper({
                        aspectRatio: 1,
                        viewMode: 1,
                        dragMode: 'move',
                        autoCropArea: 0.8,
                        restore: false,
                        guides: true,
                        center: true,
                        highlight: false,
                        cropBoxMovable: true,
                        cropBoxResizable: true,
                        toggleDragModeOnDblclick: false
                    });
                }
                reader.readAsDataURL(file);
                
                $preview.show();
            }
            
            // Upload button click
            $uploadBtn.on('click', function() {
                if (selectedFiles.length === 0) {
                    showError('Please select files to upload');
                    return;
                }
                
                let formData = new FormData($form[0]);
                
                // Add files
                for (let i = 0; i < selectedFiles.length; i++) {
                    formData.append('files[]', selectedFiles[i]);
                }
                
                // Add cropper data
                if (options.showCropper) {
                    let $cropperImg = $('#' + modalId + 'Cropper');
                    if ($cropperImg.data('cropper')) {
                        let cropperData = $cropperImg.data('cropper').getCroppedCanvas().toDataURL();
                        formData.append('cropped_image', cropperData);
                    }
                }
                
                // Disable button and show progress
                $uploadBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Uploading...');
                $progress.show();
                $error.hide();
                $success.hide();
                
                $.ajax({
                    url: options.uploadUrl,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    xhr: function() {
                        let xhr = new window.XMLHttpRequest();
                        
                        xhr.upload.addEventListener('progress', function(e) {
                            if (e.lengthComputable) {
                                let percent = Math.round((e.loaded / e.total) * 100);
                                $progressBar.css('width', percent + '%').text(percent + '%');
                            }
                        }, false);
                        
                        return xhr;
                    },
                    success: function(response) {
                        if (response.success) {
                            $success.html('<i class="fas fa-check-circle"></i> ' + response.message).show();
                            
                            // Reset form
                            setTimeout(function() {
                                $modal.modal('hide');
                                if (typeof response.callback === 'function') {
                                    response.callback(response);
                                }
                            }, 1500);
                        } else {
                            showError(response.message);
                        }
                    },
                    error: function(xhr, status, error) {
                        showError('Upload failed. Please try again.');
                    },
                    complete: function() {
                        $uploadBtn.prop('disabled', false).html('<i class="fas fa-upload"></i> Upload');
                        $progress.hide();
                        $progressBar.css('width', '0%');
                    }
                });
            });
            
            // Reset on modal hide
            $modal.on('hidden.bs.modal', function() {
                $fileInput.val('');
                $preview.hide();
                $error.hide();
                $success.hide();
                $progress.hide();
                selectedFiles = [];
                
                if (options.showCropper) {
                    let $cropperImg = $('#' + modalId + 'Cropper');
                    if ($cropperImg.data('cropper')) {
                        $cropperImg.data('cropper').destroy();
                    }
                }
            });
            
            // Show error
            function showError(message) {
                $error.html('<i class="fas fa-exclamation-circle"></i> ' + message).show();
            }
        }
        </script>
        
        <style>
        .upload-dropzone {
            border: 2px dashed #dee2e6;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .upload-dropzone:hover {
            border-color: #007bff;
            background-color: rgba(0,123,255,0.1);
        }
        
        .upload-dropzone.dragover {
            border-color: #28a745;
            background-color: rgba(40,167,69,0.1);
        }
        
        .preview-item {
            position: relative;
        }
        
        .preview-item .remove-btn {
            position: absolute;
            top: -5px;
            right: -5px;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background-color: #dc3545;
            color: white;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 12px;
        }
        
        .cropper-container {
            max-height: 300px;
            overflow: hidden;
        }
        
        .cropper-container img {
            max-width: 100%;
        }
        </style>
        <?php
    }
}
?>