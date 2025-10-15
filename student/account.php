<?php
require_once '../config/session_check.php';
if (!isStudent()) {
    header('Location: ../index.php');
    exit();
}

require_once '../config/dbconn.php';

$user_id = $_SESSION['user_id'];

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $first_name = $conn->real_escape_string(trim($_POST['first_name']));
    $last_name = $conn->real_escape_string(trim($_POST['last_name']));
    $course = $conn->real_escape_string(trim($_POST['course']));
    $contact_number = $conn->real_escape_string(trim($_POST['contact_number']));
    $address = $conn->real_escape_string(trim($_POST['address']));
    
    // Validate contact number format
    if (!preg_match('/^09\d{9}$/', $contact_number)) {
        echo json_encode(['status' => 'error', 'message' => 'Please enter a valid 11-digit Philippine mobile number starting with 09.']);
        exit();
    }
    
    // Handle profile picture upload
    $profile_picture = null;
    if (isset($_POST['profile_picture']) && !empty($_POST['profile_picture'])) {
        $profile_picture = $conn->real_escape_string($_POST['profile_picture']);
    }
    
    if ($profile_picture) {
        $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, course = ?, contact_number = ?, address = ?, profile_picture = ?, updated_at = NOW() WHERE user_id = ?");
        $stmt->bind_param("ssssssi", $first_name, $last_name, $course, $contact_number, $address, $profile_picture, $user_id);
    } else {
        $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, course = ?, contact_number = ?, address = ?, updated_at = NOW() WHERE user_id = ?");
        $stmt->bind_param("sssssi", $first_name, $last_name, $course, $contact_number, $address, $user_id);
    }
    
    if ($stmt->execute()) {
        $_SESSION['first_name'] = $first_name;
        $_SESSION['last_name'] = $last_name;
        if ($profile_picture) {
            $_SESSION['profile_picture'] = $profile_picture;
        }
        echo json_encode(['status' => 'success', 'message' => 'Profile updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error updating profile: ' . $stmt->error]);
    }
    $stmt->close();
    exit();
}

// Get user data
$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    
    <!-- CDN Links for Dropzone -->
    <link rel="stylesheet" href="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone.css">
    
    <link rel="stylesheet" href="../css/student/account.css">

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
                <span class="d-none d-sm-inline">NCST Lost & Found</span>
            </a>
            
            <!-- User menu -->
            <div class="dropdown ms-auto">
                <button class="btn btn-outline-light dropdown-toggle d-flex align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <?php if (!empty($user['profile_picture'])): ?>
                        <img src="../<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                             alt="Profile" width="32" height="32" class="rounded-circle me-2">
                    <?php else: ?>
                        <img src="https://api.dicebear.com/7.x/identicon/svg?seed=<?php echo $_SESSION['email']; ?>" 
                             alt="Profile" width="32" height="32" class="rounded-circle me-2">
                    <?php endif; ?>
                    <span class="d-none d-md-inline"><?php echo $_SESSION['first_name']; ?></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="account.php"><i class="bi bi-person-circle me-2"></i>My Account</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="../auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="nav flex-column">
            <a href="dashboard.php" class="nav-link">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </a>
            <a href="report_lost.php" class="nav-link">
                <i class="bi bi-plus-circle"></i>
                <span>Report Lost Item</span>
            </a>
            <a href="report_found.php" class="nav-link">
                <i class="bi bi-plus-circle-dotted"></i>
                <span>Report Found Item</span>
            </a>
            <a href="reports.php" class="nav-link">
                <i class="bi bi-search"></i>
                <span>Browse Items</span>
            </a>
            <a href="claim.php" class="nav-link">
                <i class="bi bi-box-seam"></i>
                <span>Claim Item</span>
            </a>
            <a href="account.php" class="nav-link active">
                <i class="bi bi-person-circle"></i>
                <span>My Account</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-10 col-xl-8">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2 class="mb-0"><i class="bi bi-person-circle me-2"></i>My Account</h2>
                        <a href="dashboard.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
                        </a>
                    </div>

                    <!-- Profile Information -->
                    <div class="account-section">
                        <h4 class="form-section-title"><i class="bi bi-person me-2"></i>Profile Information</h4>
                        
                        <div class="text-center mb-4">
                            <div class="profile-pic-upload">
                                <?php if (!empty($user['profile_picture'])): ?>
                                    <img src="../<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                                         alt="Profile Picture" 
                                         class="profile-pic"
                                         id="profilePicture">
                                <?php else: ?>
                                    <img src="https://api.dicebear.com/7.x/identicon/svg?seed=<?php echo $user['email']; ?>" 
                                         alt="Profile Picture" 
                                         class="profile-pic"
                                         id="profilePicture">
                                <?php endif; ?>
                                <div class="profile-upload-overlay" onclick="$('#profileDropzone').click()">
                                    <div class="text-center">
                                        <i class="bi bi-camera fs-4"></i>
                                        <small class="d-block">Change Photo</small>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="profileDropzone" class="profile-dropzone d-none">
                                <div class="dz-message">
                                    <i class="bi bi-cloud-upload display-6 text-muted"></i>
                                    <h6>Drop profile picture here or click to upload</h6>
                                    <span class="text-muted">(JPG, PNG, or GIF, max 2MB)</span>
                                </div>
                            </div>
                            
                            <input type="hidden" name="profile_picture" id="profilePictureInput" 
                                   value="<?php echo htmlspecialchars($user['profile_picture'] ?? ''); ?>">
                        </div>

                        <form id="accountForm">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-semibold">First Name</label>
                                    <input type="text" class="form-control" name="first_name" 
                                           value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-semibold">Last Name</label>
                                    <input type="text" class="form-control" name="last_name" 
                                           value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-semibold">Student Number</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['student_number']); ?>" readonly>
                                    <div class="form-text">Student number cannot be changed</div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-semibold">Course</label>
                                    <select class="form-control" name="course" required>
                                        <option value="">Select your course</option>
                                        <option value="BSIT" <?php echo $user['course'] == 'BSIT' ? 'selected' : ''; ?>>BS Information Technology</option>
                                        <option value="BSCS" <?php echo $user['course'] == 'BSCS' ? 'selected' : ''; ?>>BS Computer Science</option>
                                        <option value="BSIS" <?php echo $user['course'] == 'BSIS' ? 'selected' : ''; ?>>BS Information Systems</option>
                                        <option value="BSEE" <?php echo $user['course'] == 'BSEE' ? 'selected' : ''; ?>>BS Electrical Engineering</option>
                                        <option value="BSME" <?php echo $user['course'] == 'BSME' ? 'selected' : ''; ?>>BS Mechanical Engineering</option>
                                        <option value="BSBA" <?php echo $user['course'] == 'BSBA' ? 'selected' : ''; ?>>BS Business Administration</option>
                                        <option value="BSCE" <?php echo $user['course'] == 'BSCE' ? 'selected' : ''; ?>>BS Civil Engineering</option>
                                        <option value="BSArch" <?php echo $user['course'] == 'BSArch' ? 'selected' : ''; ?>>BS Architecture</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Email Address</label>
                                <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" readonly>
                                <div class="form-text">Email address cannot be changed</div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-semibold">Contact Number</label>
                                    <input type="tel" class="form-control" name="contact_number" 
                                           value="<?php echo htmlspecialchars($user['contact_number']); ?>" required
                                           pattern="^09\d{9}$" title="Please enter a valid 11-digit Philippine mobile number starting with 09">
                                    <div class="form-text">Format: 09123456789</div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label fw-semibold">Address</label>
                                    <input type="text" class="form-control" name="address" 
                                           value="<?php echo htmlspecialchars($user['address']); ?>" required
                                           placeholder="Enter your complete address">
                                </div>
                            </div>
                            
                            <div class="mb-4 p-3 bg-light rounded">
                                <h6 class="fw-semibold mb-2"><i class="bi bi-info-circle me-2"></i>Account Information</h6>
                                <div class="row">
                                    <div class="col-md-6">
                                        <small class="text-muted">Member since:</small>
                                        <p class="mb-1 fw-semibold"><?php echo date('F j, Y', strtotime($user['created_at'])); ?></p>
                                    </div>
                                    <div class="col-md-6">
                                        <small class="text-muted">Last updated:</small>
                                        <p class="mb-1 fw-semibold"><?php echo date('F j, Y g:i A', strtotime($user['updated_at'])); ?></p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                <a href="dashboard.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-x-circle me-1"></i>Cancel
                                </a>
                                <button type="submit" class="btn btn-primary" id="updateBtn">
                                    <i class="bi bi-check-circle me-1"></i>
                                    <span id="updateText">Update Profile</span>
                                    <div id="updateSpinner" class="spinner-border spinner-border-sm d-none" role="status">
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

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>
    
    <!-- CDN Links for Dropzone JS -->
    <script src="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone-min.js"></script>

    <script>
        $(document).ready(function() {
            const sidebar = $('#sidebar');
            const mainContent = $('#mainContent');
            const desktopToggle = $('#desktopToggle');
            const mobileToggle = $('#mobileToggle');
            
            // Desktop sidebar toggle
            desktopToggle.on('click', function() {
                sidebar.toggleClass('collapsed');
                mainContent.toggleClass('expanded');
                
                // Update icon
                const icon = $(this).find('i');
                if (sidebar.hasClass('collapsed')) {
                    icon.removeClass('bi-list').addClass('bi-layout-sidebar');
                } else {
                    icon.removeClass('bi-layout-sidebar').addClass('bi-list');
                }
            });

            // Mobile sidebar toggle
            mobileToggle.on('click', function() {
                sidebar.toggleClass('mobile-open');
                
                // Add overlay when sidebar is open on mobile
                if (sidebar.hasClass('mobile-open')) {
                    $('body').append('<div class="sidebar-overlay"></div>');
                    $('.sidebar-overlay').on('click', function() {
                        sidebar.removeClass('mobile-open');
                        $(this).remove();
                    });
                } else {
                    $('.sidebar-overlay').remove();
                }
            });

            // Close sidebar when clicking outside on mobile
            $(document).on('click', function(e) {
                if ($(window).width() <= 768) {
                    if (!$(e.target).closest('#sidebar, #mobileToggle, #desktopToggle').length && 
                        sidebar.hasClass('mobile-open')) {
                        sidebar.removeClass('mobile-open');
                        $('.sidebar-overlay').remove();
                    }
                }
            });

            // Handle window resize
            $(window).on('resize', function() {
                if ($(window).width() > 768) {
                    sidebar.removeClass('mobile-open');
                    $('.sidebar-overlay').remove();
                }
            });

            // Initialize Dropzone for profile picture
            Dropzone.autoDiscover = false;
            const profileDropzone = new Dropzone("#profileDropzone", {
                url: "../upload/upload_image.php",
                paramName: "image",
                maxFilesize: 2, // MB
                maxFiles: 1,
                acceptedFiles: "image/*",
                addRemoveLinks: false,
                dictDefaultMessage: "",
                dictFileTooBig: "File is too big ({{filesize}}MB). Max filesize: {{maxFilesize}}MB.",
                dictInvalidFileType: "You can't upload files of this type.",
                init: function() {
                    this.on("success", function(file, response) {
                        // Update profile picture preview
                        $('#profilePicture').attr('src', '../' + response.path);
                        $('#profilePictureInput').val(response.path);
                        
                        // Show success message
                        Swal.fire({
                            icon: 'success',
                            title: 'Profile Picture Updated!',
                            text: 'Your profile picture has been updated successfully.',
                            timer: 2000,
                            showConfirmButton: false
                        });
                        
                        // Remove the file from dropzone
                        this.removeFile(file);
                    });
                    
                    this.on("error", function(file, errorMessage) {
                        console.error("Upload error:", errorMessage);
                        Swal.fire({
                            icon: 'error',
                            title: 'Upload Failed',
                            text: errorMessage
                        });
                    });
                }
            });

            // Click profile picture to trigger file input
            $('.profile-pic-upload').on('click', function() {
                $('#profileDropzone').click();
            });

            // Account form submission
            $('#accountForm').on('submit', function(e) {
                e.preventDefault();
                
                const btn = $('#updateBtn');
                const text = $('#updateText');
                const spinner = $('#updateSpinner');
                
                text.text('Updating...');
                spinner.removeClass('d-none');
                btn.prop('disabled', true);
                
                $.ajax({
                    url: 'account.php',
                    type: 'POST',
                    data: $(this).serialize(),
                    dataType: 'json',
                    success: function(response) {
                        if (response.status === 'success') {
                            Swal.fire({
                                icon: 'success',
                                title: 'Success!',
                                text: response.message,
                                timer: 2000,
                                showConfirmButton: false
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Update Failed',
                                text: response.message
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Error:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'An error occurred while updating your profile. Please try again.'
                        });
                    },
                    complete: function() {
                        text.text('Update Profile');
                        spinner.addClass('d-none');
                        btn.prop('disabled', false);
                    }
                });
            });

            // Contact number validation
            $('input[name="contact_number"]').on('input', function() {
                const pattern = /^09\d{9}$/;
                if (!pattern.test(this.value)) {
                    this.setCustomValidity("Please enter a valid 11-digit Philippine mobile number starting with 09");
                } else {
                    this.setCustomValidity("");
                }
            });
        });
    </script>
    
</body>
</html>
<?php $conn->close(); ?>