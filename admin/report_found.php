<?php
require_once '../config/session_check.php';
if (!isAdmin()) {
    header('Location: ../index.php');
    exit();
}

require_once '../config/dbconn.php';

$user_id = $_SESSION['user_id'];

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title = $conn->real_escape_string(trim($_POST['title']));
    $description = $conn->real_escape_string(trim($_POST['description']));
    $category_id = intval($_POST['category_id']);
    $category_other = $conn->real_escape_string(trim($_POST['category_other']));
    $location = $conn->real_escape_string(trim($_POST['location']));
    $location_other = $conn->real_escape_string(trim($_POST['location_other']));
    $date_found = $conn->real_escape_string($_POST['date_found']);
    $color = $conn->real_escape_string(trim($_POST['color']));
    $color_other = $conn->real_escape_string(trim($_POST['color_other']));
    $brand = $conn->real_escape_string(trim($_POST['brand']));
    $brand_other = $conn->real_escape_string(trim($_POST['brand_other']));
    $contact_info = $conn->real_escape_string(trim($_POST['contact_info']));
    
    // Use "other" values if provided
    if (!empty($category_other) && $category_id == -1) {
        // Insert new category and get its ID
        $stmt = $conn->prepare("INSERT INTO categories (category_name) VALUES (?)");
        $stmt->bind_param("s", $category_other);
        if ($stmt->execute()) {
            $category_id = $conn->insert_id;
        }
        $stmt->close();
    }
    
    if (!empty($location_other)) {
        $location = $location_other;
    }
    
    if (!empty($color_other)) {
        $color = $color_other;
    }
    
    if (!empty($brand_other)) {
        $brand = $brand_other;
    }
    
    // Basic validation
    if (empty($title) || empty($description) || empty($location) || empty($date_found) || $category_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please fill in all required fields.']);
        exit();
    }
    
    // Validate date is not in the future
    if (strtotime($date_found) > time()) {
        echo json_encode(['status' => 'error', 'message' => 'Date found cannot be in the future.']);
        exit();
    }
    
    // Insert item with 'approved' status since admin is reporting
    $stmt = $conn->prepare("INSERT INTO items (user_id, category_id, title, description, item_type, location, date_lost_found, color, brand, contact_info, status) VALUES (?, ?, ?, ?, 'found', ?, ?, ?, ?, ?, 'approved')");
    $stmt->bind_param("iisssssss", $user_id, $category_id, $title, $description, $location, $date_found, $color, $brand, $contact_info);

    
    if ($stmt->execute()) {
        $item_id = $conn->insert_id;
        
        // Handle image uploads if any
        if (isset($_POST['uploaded_images']) && !empty($_POST['uploaded_images'])) {
            $image_paths = json_decode($_POST['uploaded_images'], true);
            
            foreach ($image_paths as $image_path) {
                $stmt_img = $conn->prepare("INSERT INTO item_images (item_id, image_path) VALUES (?, ?)");
                $stmt_img->bind_param("is", $item_id, $image_path);
                $stmt_img->execute();
                $stmt_img->close();
            }
        }
        
        echo json_encode(['status' => 'success', 'message' => 'Found item reported successfully! The item has been automatically approved.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error reporting found item: ' . $stmt->error]);
    }
    $stmt->close();
    exit();
}

// Get categories for dropdown
$categories = $conn->query("SELECT * FROM categories ORDER BY category_name");

// Get common locations, colors, and brands for suggestions
$locations = $conn->query("SELECT DISTINCT location FROM items WHERE location IS NOT NULL AND location != '' ORDER BY location LIMIT 20");
$colors = $conn->query("SELECT DISTINCT color FROM items WHERE color IS NOT NULL AND color != '' ORDER BY color LIMIT 20");
$brands = $conn->query("SELECT DISTINCT brand FROM items WHERE brand IS NOT NULL AND brand != '' ORDER BY brand LIMIT 20");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Found Item | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    
    <!-- CDN Links for Dropzone and Summernote -->
    <link rel="stylesheet" href="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.css">
    
    <link rel="stylesheet" href="../css/student/report_found.css">
    <style>
        .dropzone {
            border: 2px dashed #dee2e6;
            border-radius: 8px;
            background: #f8f9fa;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        .dropzone:hover {
            border-color: #0d6efd;
            background: #e9ecef;
        }
        .dropzone .dz-message {
            margin: 2em 0;
            color: #6c757d;
        }
        .image-preview {
            margin-top: 20px;
        }
        .carousel-item img {
            max-height: 300px;
            object-fit: contain;
        }
        .carousel-control-prev, .carousel-control-next {
            background-color: rgba(0,0,0,0.3);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            top: 50%;
            transform: translateY(-50%);
        }
        .other-input {
            display: none;
            margin-top: 10px;
        }
        .note-editor {
            border-radius: 8px;
            overflow: hidden;
        }
        .note-editor .note-toolbar {
            background-color: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
        .note-editor .note-editable {
            min-height: 200px;
        }
        .dz-preview {
            margin: 10px;
        }
        .dz-image img {
            border-radius: 8px;
        }
        .dz-details, .dz-progress, .dz-error-message {
            display: none;
        }
        .uploaded-images-container {
            margin-top: 20px;
        }
        .image-thumbnail {
            position: relative;
            display: inline-block;
            margin: 5px;
        }
        .image-thumbnail img {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #dee2e6;
        }
        .remove-image {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #dc3545;
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 12px;
            border: 2px solid white;
        }
        .admin-badge {
            background: linear-gradient(45deg, #28a745, #20c997);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-left: 8px;
        }
    </style>
</head>
<body>
    
    <nav class="navbar navbar-dark bg-primary navbar-expand-lg fixed-top">
        <div class="container-fluid">
        
            <button class="navbar-toggler me-2" type="button" id="mobileToggle" aria-label="Toggle sidebar">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            
            <button class="btn btn-outline-light d-none d-lg-inline-flex me-3" id="desktopToggle" aria-label="Toggle sidebar">
                <i class="bi bi-list"></i>
            </button>
            
            
            <a class="navbar-brand fw-bold d-flex align-items-center" href="dashboard.php">
                <img src="../assets/image/logo.png" alt="NCST Logo" class="me-2">
                <span class="d-none d-sm-inline">NCST Lost & Found - Admin</span>
            </a>
            
            <!-- User menu -->
            <div class="dropdown ms-auto">
                <button class="btn btn-outline-light dropdown-toggle d-flex align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <img src="https://api.dicebear.com/7.x/identicon/svg?seed=<?php echo $_SESSION['email']; ?>" 
                         alt="Profile" width="32" height="32" class="rounded-circle me-2">
                    <span class="d-none d-md-inline"><?php echo $_SESSION['first_name']; ?></span>
                    <span class="admin-badge">ADMIN</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="account.php"><i class="bi bi-person-circle me-2"></i>My Account</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="../auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

     <div class="sidebar" id="sidebar">
        <div class="nav flex-column">
            <a href="admin_dashboard.php" class="nav-link">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </a>
            <a href="reports.php" class="nav-link">
                <i class="bi bi-box"></i>
                <span>Browse Items</span>
            </a>
            <a href="report_found.php" class="nav-link active">
                <i class="bi bi-plus-circle"></i>
                <span>Report Found</span>
            </a>
            <a href="claims.php" class="nav-link">
                <i class="bi bi-clipboard-check"></i>
                <span>Manage Claims</span>
            </a>
            <a href="users.php" class="nav-link">
                <i class="bi bi-people"></i>
                <span>Manage Users</span>
            </a>
            <a href="reported_items.php" class="nav-link">
                <i class="bi bi-flag"></i>
                <span>Reported Items</span>
            </a>
            <a href="charts.php" class="nav-link">
                <i class="bi bi-graph-up"></i>
                <span>Charts</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-10 col-xl-8">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2 class="mb-0"><i class="bi bi-plus-circle-dotted me-2"></i>Report Found Item <span class="admin-badge">ADMIN</span></h2>
                        <a href="admin_dashboard.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
                        </a>
                    </div>

                    <div class="card report-card">
                        <div class="card-header bg-success text-white">
                            <h5 class="card-title mb-0"><i class="bi bi-info-circle me-2"></i>Found Item Information</h5>
                        </div>
                        <div class="card-body p-4">
                            <form id="reportForm" enctype="multipart/form-data">
                                <!-- Image Upload Section -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-images me-2"></i>Item Images</h6>
                                    <div class="alert alert-info">
                                        <i class="bi bi-info-circle me-2"></i>Upload clear images of the found item. You can upload multiple images.
                                    </div>
                                    
                                    <div id="imageDropzone" class="dropzone">
                                        <div class="dz-message">
                                            <i class="bi bi-cloud-upload display-4 text-muted"></i>
                                            <h5>Drop images here or click to upload</h5>
                                            <span class="text-muted">(Maximum 5 images, 2MB each)</span>
                                        </div>
                                    </div>
                                    
                                    <div id="uploadedImages" class="uploaded-images-container"></div>
                                    
                                    <input type="hidden" name="uploaded_images" id="uploadedImagesInput">
                                </div>

                                <!-- Basic Information Section -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-card-text me-2"></i>Basic Information</h6>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Item Title *</label>
                                            <input type="text" class="form-control" name="title" 
                                                   placeholder="e.g., Black Wallet, Samsung Phone, etc." required
                                                   maxlength="100">
                                            <div class="form-text">Brief description of the found item</div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Category *</label>
                                            <select class="form-control" name="category_id" id="category_id" required>
                                                <option value="">Select a category</option>
                                                <?php 
                                                $categories->data_seek(0); // Reset pointer
                                                while($category = $categories->fetch_assoc()): ?>
                                                    <option value="<?php echo $category['category_id']; ?>">
                                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                                    </option>
                                                <?php endwhile; ?>
                                                <option value="-1">Other (Please specify)</option>
                                            </select>
                                            <div id="category_other_container" class="other-input">
                                                <input type="text" class="form-control mt-2" name="category_other" 
                                                       placeholder="Enter new category name" maxlength="50">
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Description *</label>
                                        <textarea class="form-control" id="description" name="description" rows="4" 
                                                  placeholder="Provide detailed description of the item, including any distinctive features, contents, condition, etc."
                                                  required></textarea>
                                        <div class="form-text">Be as detailed as possible to help the owner identify their item</div>
                                    </div>
                                </div>

                                <!-- Location & Date Section -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-geo-alt me-2"></i>Location & Date</h6>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Where did you find it? *</label>
                                            <select class="form-control" name="location" id="location">
                                                <option value="">Select a location</option>
                                                <?php 
                                                if ($locations && $locations->num_rows > 0) {
                                                    $locations->data_seek(0);
                                                    while($loc = $locations->fetch_assoc()): ?>
                                                        <option value="<?php echo htmlspecialchars($loc['location']); ?>">
                                                            <?php echo htmlspecialchars($loc['location']); ?>
                                                        </option>
                                                    <?php endwhile;
                                                } ?>
                                                <option value="-1">Other (Please specify)</option>
                                            </select>
                                            <div id="location_other_container" class="other-input">
                                                <input type="text" class="form-control mt-2" name="location_other" 
                                                       placeholder="Enter location where you found the item" maxlength="100">
                                            </div>
                                            <div class="form-text">Specific location where you found the item</div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">When did you find it? *</label>
                                            <input type="date" class="form-control" name="date_found" 
                                                   max="<?php echo date('Y-m-d'); ?>" required>
                                            <div class="form-text">Date when you found the item</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Item Details Section -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-tags me-2"></i>Item Details</h6>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Color</label>
                                            <select class="form-control" name="color" id="color">
                                                <option value="">Select a color</option>
                                                <?php 
                                                if ($colors && $colors->num_rows > 0) {
                                                    $colors->data_seek(0);
                                                    while($col = $colors->fetch_assoc()): ?>
                                                        <option value="<?php echo htmlspecialchars($col['color']); ?>">
                                                            <?php echo htmlspecialchars($col['color']); ?>
                                                        </option>
                                                    <?php endwhile;
                                                } ?>
                                                <option value="-1">Other (Please specify)</option>
                                            </select>
                                            <div id="color_other_container" class="other-input">
                                                <input type="text" class="form-control mt-2" name="color_other" 
                                                       placeholder="Enter color of the item" maxlength="30">
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label fw-semibold">Brand</label>
                                            <select class="form-control" name="brand" id="brand">
                                                <option value="">Select a brand</option>
                                                <?php 
                                                if ($brands && $brands->num_rows > 0) {
                                                    $brands->data_seek(0);
                                                    while($br = $brands->fetch_assoc()): ?>
                                                        <option value="<?php echo htmlspecialchars($br['brand']); ?>">
                                                            <?php echo htmlspecialchars($br['brand']); ?>
                                                        </option>
                                                    <?php endwhile;
                                                } ?>
                                                <option value="-1">Other (Please specify)</option>
                                            </select>
                                            <div id="brand_other_container" class="other-input">
                                                <input type="text" class="form-control mt-2" name="brand_other" 
                                                       placeholder="Enter brand of the item" maxlength="50">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Contact Information -->
                                <div class="form-section">
                                    <h6 class="section-title"><i class="bi bi-telephone me-2"></i>Contact Information</h6>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">How to Contact You</label>
                                        <input type="text" class="form-control" name="contact_info" 
                                               placeholder="e.g., Alternative phone number, specific instructions for contact"
                                               value="<?php echo $_SESSION['contact_number'] ?? ''; ?>">
                                        <div class="form-text">How should the owner contact you to claim their item? (Your registered contact number will be used if left blank)</div>
                                    </div>
                                </div>

                                <!-- Important Notes -->
                                <div class="alert alert-success">
                                    <h6><i class="bi bi-exclamation-circle me-2"></i>Important Notes</h6>
                                    <ul class="mb-0">
                                        <li><strong>Admin Report:</strong> This item will be automatically approved and published immediately</li>
                                        <li>Provide accurate information to help the rightful owner identify their item</li>
                                        <li>Do not include sensitive personal information in the description</li>
                                        <li>You will be contacted when someone claims the item</li>
                                        <li>Keep the item safe until it is claimed by the rightful owner</li>
                                    </ul>
                                </div>

                                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                    <a href="admin_dashboard.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-x-circle me-1"></i>Cancel
                                    </a>
                                    <button type="submit" class="btn btn-success" id="submitBtn">
                                        <i class="bi bi-send me-1"></i>
                                        <span id="submitText">Submit Report</span>
                                        <div id="submitSpinner" class="spinner-border spinner-border-sm d-none" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Image Preview Modal -->
    <div class="modal fade" id="imagePreviewModal" tabindex="-1" aria-labelledby="imagePreviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="imagePreviewModalLabel">Item Images</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="imageCarousel" class="carousel slide" data-bs-ride="carousel">
                        <div class="carousel-inner" id="carouselInner">
                            <!-- Images will be inserted here by JavaScript -->
                        </div>
                        <button class="carousel-control-prev" type="button" data-bs-target="#imageCarousel" data-bs-slide="prev">
                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Previous</span>
                        </button>
                        <button class="carousel-control-next" type="button" data-bs-target="#imageCarousel" data-bs-slide="next">
                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Next</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>
    
    <!-- CDN Links for Dropzone and Summernote JS -->
    <script src="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone-min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.js"></script>


    <script>
        $(document).ready(function() {
            const sidebar = $('#sidebar');
            const mainContent = $('#mainContent');
            const desktopToggle = $('#desktopToggle');
            const mobileToggle = $('#mobileToggle');
            let isCollapsed = false;
            
            // Initialize Summernote
            $('#description').summernote({
                height: 200,
                toolbar: [
                    ['style', ['bold', 'italic', 'underline', 'clear']],
                    ['font', ['strikethrough']],
                    ['para', ['ul', 'ol', 'paragraph']],
                    ['insert', ['link']],
                    ['view', ['fullscreen', 'codeview']]
                ],
                placeholder: 'Provide detailed description of the item, including any distinctive features, contents, condition, etc.'
            });

            // Initialize Dropzone
            Dropzone.autoDiscover = false;
            const myDropzone = new Dropzone("#imageDropzone", {
                url: "../upload/upload_image.php",
                paramName: "image",
                maxFilesize: 2, // MB
                maxFiles: 5,
                acceptedFiles: "image/*",
                addRemoveLinks: false,
                dictDefaultMessage: "",
                dictFileTooBig: "File is too big ({{filesize}}MB). Max filesize: {{maxFilesize}}MB.",
                dictInvalidFileType: "You can't upload files of this type.",
                dictMaxFilesExceeded: "You can only upload up to {{maxFiles}} images.",
                init: function() {
                    this.on("success", function(file, response) {
                        // Store the server response (image path) with the file
                        file.serverPath = response.path;
                        
                        // Add thumbnail to preview
                        addImageThumbnail(response.path, file.name);
                        
                        // Update hidden input with all uploaded image paths
                        updateUploadedImagesInput();
                    });
                    
                    this.on("error", function(file, errorMessage) {
                        console.error("Upload error:", errorMessage);
                        Swal.fire({
                            icon: 'error',
                            title: 'Upload Failed',
                            text: errorMessage
                        });
                    });
                    
                    this.on("removedfile", function(file) {
                        // Remove the image from server if needed
                        if (file.serverPath) {
                            $.post("../upload/remove_image.php", {path: file.serverPath});
                        }
                        
                        // Remove thumbnail
                        $(`.image-thumbnail[data-filename="${file.name}"]`).remove();
                        
                        // Update hidden input
                        updateUploadedImagesInput();
                    });
                }
            });
            
            // Function to add image thumbnail
            function addImageThumbnail(imagePath, fileName) {
                const thumbnail = `
                    <div class="image-thumbnail" data-filename="${fileName}">
                        <img src="../${imagePath}" alt="Uploaded image" class="img-thumbnail">
                        <div class="remove-image" onclick="removeImage('${fileName}')">
                            <i class="bi bi-x"></i>
                        </div>
                    </div>
                `;
                $('#uploadedImages').append(thumbnail);
            }
            
            // Function to remove image from Dropzone and thumbnail
            window.removeImage = function(fileName) {
                // Find the file in Dropzone and remove it
                myDropzone.files.forEach(file => {
                    if (file.name === fileName) {
                        myDropzone.removeFile(file);
                    }
                });
            }
            
            // Function to update hidden input with uploaded image paths
            function updateUploadedImagesInput() {
                const imagePaths = [];
                myDropzone.files.forEach(file => {
                    if (file.serverPath) {
                        imagePaths.push(file.serverPath);
                    }
                });
                $('#uploadedImagesInput').val(JSON.stringify(imagePaths));
            }
            
            // Show image preview in modal
            $(document).on('click', '.image-thumbnail img', function() {
                const images = [];
                $('.image-thumbnail img').each(function() {
                    images.push($(this).attr('src'));
                });
                
                const carouselInner = $('#carouselInner');
                carouselInner.empty();
                
                images.forEach((src, index) => {
                    const activeClass = index === 0 ? 'active' : '';
                    carouselInner.append(`
                        <div class="carousel-item ${activeClass}">
                            <img src="${src}" class="d-block w-100" alt="Item image ${index + 1}">
                        </div>
                    `);
                });
                
                $('#imagePreviewModal').modal('show');
            });
            
            // Handle "Other" option for category, location, color, and brand
            $('#category_id, #location, #color, #brand').on('change', function() {
                const field = $(this).attr('id');
                const value = $(this).val();
                
                if (value === '-1') {
                    $(`#${field}_other_container`).show();
                    $(`#${field}_other_container input`).prop('required', true);
                } else {
                    $(`#${field}_other_container`).hide();
                    $(`#${field}_other_container input`).prop('required', false);
                }
            });
            
            // Desktop sidebar toggle
            desktopToggle.on('click', function() {
                isCollapsed = !isCollapsed;
                sidebar.toggleClass('collapsed', isCollapsed);
                mainContent.toggleClass('expanded', isCollapsed);
                
                // Update toggle icon
                const icon = $(this).find('i');
                icon.toggleClass('bi-list', !isCollapsed);
                icon.toggleClass('bi-layout-sidebar', isCollapsed);
            });

            // Mobile sidebar toggle
            mobileToggle.on('click', function() {
                sidebar.toggleClass('mobile-open');
            });
            
            // Close sidebar when clicking outside on mobile
            $(document).on('click', function(e) {
                if ($(window).width() <= 768) {
                    if (!sidebar.is(e.target) && sidebar.has(e.target).length === 0 && 
                        !mobileToggle.is(e.target) && mobileToggle.has(e.target).length === 0) {
                        sidebar.removeClass('mobile-open');
                    }
                }
            });

            // Handle window resize
            $(window).on('resize', function() {
                if ($(window).width() > 768) {
                    sidebar.removeClass('mobile-open');
                }
            });

            // Form submission
            $('#reportForm').on('submit', function(e) {
                e.preventDefault();
                
                // Validate required fields
                const categoryId = $('#category_id').val();
                const categoryOther = $('#category_other_container input').val();
                
                if (categoryId === '-1' && !categoryOther) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Missing Information',
                        text: 'Please specify the category name.'
                    });
                    return;
                }
                
                const btn = $('#submitBtn');
                const text = $('#submitText');
                const spinner = $('#submitSpinner');
                
                text.text('Submitting...');
                spinner.removeClass('d-none');
                btn.prop('disabled', true);
                
                // Get Summernote content
                const description = $('#description').summernote('code');
                $('#description').val(description);
                
                // Prepare form data
                const formData = new FormData(this);
                
                $.ajax({
                    url: 'report_found.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(response) {
                        if (response.status === 'success') {
                            Swal.fire({
                                icon: 'success',
                                title: 'Report Submitted!',
                                text: response.message,
                                confirmButtonText: 'OK'
                            }).then(() => {
                                window.location.href = 'reports.php';
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Submission Failed',
                                text: response.message
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Error:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'An error occurred while submitting your report. Please try again.'
                        });
                    },
                    complete: function() {
                        text.text('Submit Report');
                        spinner.addClass('d-none');
                        btn.prop('disabled', false);
                    }
                });
            });

            // Set max date to today
            $('input[name="date_found"]').attr('max', new Date().toISOString().split('T')[0]);
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>