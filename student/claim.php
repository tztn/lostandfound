<?php
require_once '../config/session_check.php';
if (!isStudent()) {
    header('Location: ../index.php');
    exit();
}

require_once '../config/dbconn.php';

$user_id = $_SESSION['user_id'];
$item_id = isset($_GET['item_id']) ? intval($_GET['item_id']) : 0;

// Get item details if item_id is provided
$item = null;
$itemImages = [];
if ($item_id > 0) {
    $stmt = $conn->prepare("SELECT i.*, c.category_name, u.first_name, u.last_name, u.email 
                           FROM items i 
                           JOIN categories c ON i.category_id = c.category_id 
                           JOIN users u ON i.user_id = u.user_id 
                           WHERE i.item_id = ? AND i.status = 'approved' AND i.item_type = 'found'");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $item = $result->fetch_assoc();
    $stmt->close();
    
    // Get item images
    if ($item) {
        $img_stmt = $conn->prepare("SELECT image_path FROM item_images WHERE item_id = ? ORDER BY uploaded_at ASC");
        $img_stmt->bind_param("i", $item_id);
        $img_stmt->execute();
        $img_result = $img_stmt->get_result();
        while ($img_row = $img_result->fetch_assoc()) {
            $itemImages[] = $img_row['image_path'];
        }
        $img_stmt->close();
    }
}

// Handle claim submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $item_id = intval($_POST['item_id']);
    $proof = $conn->real_escape_string(trim($_POST['proof_of_ownership']));
    
    // Validate proof of ownership - improved validation
    $clean_proof = strip_tags($proof);
    $clean_proof = preg_replace('/\s+/', ' ', $clean_proof); // Replace multiple spaces with single space
    $clean_proof = trim($clean_proof);
    
    if (empty($clean_proof) || strlen($clean_proof) < 10) {
        echo json_encode(['status' => 'error', 'message' => 'Please provide detailed proof of ownership (at least 10 meaningful characters).']);
        exit();
    }
    
    // Check if item exists and is available for claim
    $check_item = $conn->prepare("SELECT item_id FROM items WHERE item_id = ? AND status = 'approved' AND item_type = 'found'");
    $check_item->bind_param("i", $item_id);
    $check_item->execute();
    $check_item->store_result();
    
    if ($check_item->num_rows == 0) {
        echo json_encode(['status' => 'error', 'message' => 'Item not found or not available for claim.']);
        $check_item->close();
        exit();
    }
    $check_item->close();
    
    // Check if user already claimed this item
    $check_stmt = $conn->prepare("SELECT claim_id FROM claims WHERE item_id = ? AND claimant_id = ?");
    $check_stmt->bind_param("ii", $item_id, $user_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'You have already submitted a claim for this item.']);
        $check_stmt->close();
        exit();
    }
    $check_stmt->close();
    
    // Handle claim evidence images
    $evidence_images = [];
    if (isset($_POST['evidence_images']) && !empty($_POST['evidence_images'])) {
        $evidence_images = json_decode($_POST['evidence_images'], true);
        // Validate evidence images array
        if (!is_array($evidence_images)) {
            $evidence_images = [];
        }
    }
    
    $stmt = $conn->prepare("INSERT INTO claims (item_id, claimant_id, proof_of_ownership) VALUES (?, ?, ?)");
    $stmt->bind_param("iis", $item_id, $user_id, $proof);
    
    if ($stmt->execute()) {
        $claim_id = $conn->insert_id;
        
        // Save evidence images if any
        if (!empty($evidence_images)) {
            foreach ($evidence_images as $image_path) {
                $evidence_stmt = $conn->prepare("INSERT INTO claim_evidence (claim_id, image_path) VALUES (?, ?)");
                $evidence_stmt->bind_param("is", $claim_id, $image_path);
                $evidence_stmt->execute();
                $evidence_stmt->close();
            }
        }
        
        echo json_encode(['status' => 'success', 'message' => 'Claim submitted successfully! The admin will review your claim.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error submitting claim: ' . $stmt->error]);
    }
    $stmt->close();
    exit();
}

// Get user's claims with all statuses
$claim_stmt = $conn->prepare("
    SELECT c.*, i.title, i.item_type, i.description, i.status as item_status
    FROM claims c 
    JOIN items i ON c.item_id = i.item_id 
    WHERE c.claimant_id = ? 
    ORDER BY 
        CASE 
            WHEN c.status = 'pending' THEN 1
            WHEN c.status = 'approved' THEN 2
            WHEN c.status = 'rejected' THEN 3
            ELSE 4
        END,
        c.claimed_at DESC
");
$claim_stmt->bind_param("i", $user_id);
$claim_stmt->execute();
$user_claims = $claim_stmt->get_result();
$claim_stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Claim Item | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    
    <!-- CDN Links for Dropzone and Summernote -->
    <link rel="stylesheet" href="https://unpkg.com/dropzone@6.0.0-beta.2/dist/dropzone.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-lite.min.css">
    
    <link rel="stylesheet" href="../css/student/claim.css">
    <style>
        .bi-arrow-clockwise-animate {
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .evidence-images {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 10px;
        }
        .evidence-images img {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 8px;
            cursor: pointer;
            border: 2px solid #dee2e6;
            transition: border-color 0.3s;
        }
        .evidence-images img:hover {
            border-color: #007bff;
        }
        .claim-status-badge {
            font-size: 0.75em;
        }
        .pickup-info, .rejection-info {
            border-left: 4px solid;
        }
        .pickup-info {
            border-left-color: #198754;
        }
        .rejection-info {
            border-left-color: #dc3545;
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
                <span class="d-none d-sm-inline">NCST Lost & Found</span>
            </a>
            
            <!-- User menu -->
            <div class="dropdown ms-auto">
                <button class="btn btn-outline-light dropdown-toggle d-flex align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <img src="https://api.dicebear.com/7.x/identicon/svg?seed=<?php echo $_SESSION['email']; ?>" 
                         alt="Profile" width="32" height="32" class="rounded-circle me-2">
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
            <a href="claim.php" class="nav-link active">
                <i class="bi bi-box-seam"></i>
                <span>Claim Item</span>
            </a>
            <a href="account.php" class="nav-link">
                <i class="bi bi-person-circle"></i>
                <span>My Account</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2 class="mb-0"><i class="bi bi-box-seam me-2"></i>Claim Item</h2>
                        <div>
                            <button class="btn btn-outline-primary me-2" id="refreshClaims">
                                <i class="bi bi-arrow-clockwise me-1"></i>Refresh Claims
                            </button>
                            <a href="reports.php?type=found" class="btn btn-outline-primary">
                                <i class="bi bi-search me-1"></i>Browse Found Items
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- Claim Form Section -->
                <div class="col-lg-6 mb-4">
                    <div class="card claim-card">
                        <div class="card-header bg-success text-white">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-pencil-square me-2"></i>
                                <?php echo $item ? 'Claim This Item' : 'Submit a Claim'; ?>
                            </h5>
                        </div>
                        <div class="card-body p-4">
                            <?php if ($item): ?>
                                <!-- Item Details with Images -->
                                <div class="card item-card mb-4">
                                    <div class="card-body">
                                        <h6 class="card-title text-success">Item to Claim</h6>
                                        
                                        <!-- Item Images -->
                                        <?php if (!empty($itemImages)): ?>
                                        <div class="position-relative mb-3">
                                            <img src="../<?php echo htmlspecialchars($itemImages[0]); ?>" 
                                                 class="item-image" 
                                                 alt="<?php echo htmlspecialchars($item['title']); ?>"
                                                 onclick="showItemImages(<?php echo $item['item_id']; ?>, <?php echo htmlspecialchars(json_encode($itemImages)); ?>)">
                                            <?php if (count($itemImages) > 1): ?>
                                                <span class="image-count-badge">
                                                    <i class="bi bi-images"></i> <?php echo count($itemImages); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php else: ?>
                                        <div class="image-placeholder mb-3">
                                            <i class="bi bi-image"></i>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <h5 class="mb-2"><?php echo htmlspecialchars($item['title']); ?></h5>
                                        <p class="text-muted mb-2"><?php echo htmlspecialchars($item['description']); ?></p>
                                        <div class="d-flex flex-wrap gap-2 mb-2">
                                            <span class="badge bg-light text-dark"><?php echo htmlspecialchars($item['category_name']); ?></span>
                                            <?php if ($item['color']): ?>
                                                <span class="badge bg-info"><?php echo htmlspecialchars($item['color']); ?></span>
                                            <?php endif; ?>
                                            <?php if ($item['brand']): ?>
                                                <span class="badge bg-warning text-dark"><?php echo htmlspecialchars($item['brand']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-muted small">
                                            <div><i class="bi bi-geo-alt me-1"></i> Found at: <?php echo htmlspecialchars($item['location']); ?></div>
                                            <div><i class="bi bi-calendar me-1"></i> Date found: <?php echo date('M j, Y', strtotime($item['date_lost_found'])); ?></div>
                                            <div><i class="bi bi-person me-1"></i> Reported by: <?php echo htmlspecialchars($item['first_name'] . ' ' . $item['last_name']); ?></div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Claim Form -->
                                <form id="claimForm" enctype="multipart/form-data">
                                    <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">
                                    
                                    <!-- Evidence Images Upload -->
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Evidence Images (Optional)</label>
                                        <div class="alert alert-info">
                                            <i class="bi bi-info-circle me-2"></i>
                                            Upload images that prove this item belongs to you (receipts, old photos, etc.)
                                        </div>
                                        
                                        <div id="evidenceDropzone" class="evidence-dropzone">
                                            <div class="dz-message">
                                                <i class="bi bi-cloud-upload display-6 text-muted"></i>
                                                <h6>Drop evidence images here or click to upload</h6>
                                                <span class="text-muted">(Maximum 5 images, 2MB each)</span>
                                            </div>
                                        </div>
                                        
                                        <div id="evidenceThumbnails" class="d-flex flex-wrap gap-2 mt-2"></div>
                                        <input type="hidden" name="evidence_images" id="evidenceImagesInput" value="[]">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Proof of Ownership *</label>
                                        <textarea class="form-control" id="proof_of_ownership" name="proof_of_ownership" rows="6" 
                                                  placeholder="Please provide detailed information that proves this item belongs to you. Include:
- Specific identifying features
- Contents of the item (if applicable)
- When and where you lost it
- Any other information that can help verify your ownership"
                                                  required></textarea>
                                        <div class="form-text">
                                            Be as detailed as possible. The more specific information you provide, the easier it will be to verify your claim.
                                        </div>
                                    </div>

                                    <div class="alert alert-info">
                                        <h6><i class="bi bi-info-circle me-2"></i>Important Information</h6>
                                        <ul class="mb-0 small">
                                            <li>Your claim will be reviewed by administrators</li>
                                            <li>You will be notified once your claim is processed</li>
                                            <li>Provide accurate information to avoid claim rejection</li>
                                            <li>False claims may result in account suspension</li>
                                            <li>Uploading evidence images increases your chances of approval</li>
                                        </ul>
                                    </div>

                                    <div class="d-grid">
                                        <button type="submit" class="btn btn-success btn-lg" id="submitBtn">
                                            <i class="bi bi-send me-1"></i>
                                            <span id="submitText">Submit Claim</span>
                                            <div id="submitSpinner" class="spinner-border spinner-border-sm d-none" role="status">
                                                <span class="visually-hidden">Loading...</span>
                                            </div>
                                        </button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <!-- No Item Selected -->
                                <div class="text-center py-4">
                                    <i class="bi bi-box-seam display-1 text-muted"></i>
                                    <h4 class="text-muted mt-3">No Item Selected</h4>
                                    <p class="text-muted mb-4">Please select an item from the browse page to claim it.</p>
                                    <a href="reports.php?type=found" class="btn btn-primary">
                                        <i class="bi bi-search me-1"></i>Browse Found Items
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Your Claims Section -->
                <div class="col-lg-6">
                    <div class="card claim-card">
                        <div class="card-header bg-warning text-dark">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-clock me-2"></i>
                                Your Claims
                                <span class="badge bg-primary ms-2" id="claimsCount"><?php echo $user_claims->num_rows; ?></span>
                            </h5>
                        </div>
                        <div class="card-body p-4">
                            <?php if ($user_claims->num_rows > 0): ?>
                                <div class="list-group list-group-flush" id="claimsList">
                                    <?php while($claim = $user_claims->fetch_assoc()): 
                                        $status_badge = match($claim['status']) {
                                            'approved' => 'bg-success',
                                            'rejected' => 'bg-danger',
                                            default => 'bg-warning'
                                        };
                                        $status_text = match($claim['status']) {
                                            'approved' => 'Approved',
                                            'rejected' => 'Rejected',
                                            default => 'Pending'
                                        };
                                    ?>
                                    <div class="list-group-item px-0 claim-item" data-claim-id="<?php echo $claim['claim_id']; ?>">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="mb-0"><?php echo htmlspecialchars($claim['title']); ?></h6>
                                            <span class="badge claim-status-badge <?php echo $status_badge; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </div>
                                        <p class="text-muted small mb-2">
                                            <?php 
                                            $proof_text = strip_tags($claim['proof_of_ownership']);
                                            echo htmlspecialchars(substr($proof_text, 0, 100)) . (strlen($proof_text) > 100 ? '...' : ''); 
                                            ?>
                                        </p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                Submitted: <?php echo date('M j, Y g:i A', strtotime($claim['claimed_at'])); ?>
                                                <?php if ($claim['processed_at']): ?>
                                                    <br>Processed: <?php echo date('M j, Y g:i A', strtotime($claim['processed_at'])); ?>
                                                <?php endif; ?>
                                            </small>
                                            <?php if ($claim['status'] == 'approved'): ?>
                                                <span class="badge bg-success">
                                                    <i class="bi bi-check-circle me-1"></i>Ready for pickup
                                                </span>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-outline-secondary view-claim-details" 
                                                        data-claim-id="<?php echo $claim['claim_id']; ?>"
                                                        data-bs-toggle="tooltip" 
                                                        title="View claim details">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <?php if ($claim['status'] == 'approved' && $claim['admin_notes']): ?>
                                            <div class="pickup-info mt-2 p-2 bg-success bg-opacity-10 rounded">
                                                <small class="text-success">
                                                    <i class="bi bi-check-circle me-1"></i>
                                                    <strong>Admin Notes:</strong> <?php echo htmlspecialchars($claim['admin_notes']); ?>
                                                </small>
                                            </div>
                                        <?php elseif ($claim['status'] == 'rejected' && $claim['admin_notes']): ?>
                                            <div class="rejection-info mt-2 p-2 bg-danger bg-opacity-10 rounded">
                                                <small class="text-danger">
                                                    <i class="bi bi-x-circle me-1"></i>
                                                    <strong>Reason:</strong> <?php echo htmlspecialchars($claim['admin_notes']); ?>
                                                </small>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-inbox display-1 text-muted"></i>
                                    <h5 class="text-muted mt-3">No Claims Submitted</h5>
                                    <p class="text-muted">You haven't submitted any claims yet.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Claim Process Info -->
                    <div class="card claim-card mt-4">
                        <div class="card-header bg-info text-white">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-question-circle me-2"></i>
                                How Claiming Works
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-4 process-step">
                                    <div class="process-icon">
                                        <i class="bi bi-search"></i>
                                    </div>
                                    <h6>1. Find Item</h6>
                                    <small class="text-muted">Browse found items</small>
                                </div>
                                <div class="col-4 process-step">
                                    <div class="process-icon">
                                        <i class="bi bi-pencil"></i>
                                    </div>
                                    <h6>2. Submit Claim</h6>
                                    <small class="text-muted">Provide proof & evidence</small>
                                </div>
                                <div class="col-4 process-step">
                                    <div class="process-icon">
                                        <i class="bi bi-check-circle"></i>
                                    </div>
                                    <h6>3. Get Approved</h6>
                                    <small class="text-muted">Admin reviews your claim</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Image Gallery Modal -->
    <div class="modal fade" id="imageGalleryModal" tabindex="-1" aria-labelledby="imageGalleryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="imageGalleryModalLabel">Item Images</h5>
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

    <!-- View Claim Details Modal -->
    <div class="modal fade" id="viewClaimModal" tabindex="-1" aria-labelledby="viewClaimModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="viewClaimModalLabel">Claim Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="claimDetailsContent">
                    <!-- Claim details will be loaded here -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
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

        // Initialize Summernote for proof of ownership only if element exists
        const proofTextarea = $('#proof_of_ownership');
        if (proofTextarea.length > 0) {
            proofTextarea.summernote({
                height: 200,
                toolbar: [
                    ['style', ['bold', 'italic', 'underline', 'clear']],
                    ['font', ['strikethrough']],
                    ['para', ['ul', 'ol', 'paragraph']],
                    ['insert', ['link']],
                    ['view', ['fullscreen', 'codeview']]
                ],
                placeholder: 'Please provide detailed information that proves this item belongs to you...',
                callbacks: {
                    onChange: function(contents) {
                        // Update the textarea value
                        proofTextarea.val(contents);
                        updateCharCount();
                    }
                }
            });
        }

        // Character counter function
        function updateCharCount() {
            const proofContent = $('#proof_of_ownership').summernote('code');
            let plainText = $(proofContent).text().trim();
            plainText = plainText.replace(/\s+/g, ' ').trim();
            const charCount = plainText.length;
            
            const charCountElement = $('#charCount');
            if (charCountElement.length > 0) {
                charCountElement.text(`Characters: ${charCount}/10 (minimum)`);
                
                if (charCount < 10) {
                    charCountElement.removeClass('text-success').addClass('text-danger');
                } else {
                    charCountElement.removeClass('text-danger').addClass('text-success');
                }
            }
        }

        // Initialize character count
        updateCharCount();

        // Initialize Dropzone for evidence images ONLY if the element exists
        let evidenceDropzone = null;
        
        function initializeDropzone() {
            const dropzoneElement = document.getElementById('evidenceDropzone');
            
            if (!dropzoneElement) {
                console.log('Dropzone element not found - no item selected');
                return;
            }

            // Check if Dropzone is already initialized
            if (evidenceDropzone) {
                evidenceDropzone.destroy();
            }

            Dropzone.autoDiscover = false;
            
            try {
                evidenceDropzone = new Dropzone("#evidenceDropzone", {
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
                            console.log("Upload success:", response);
                            
                            if (response.error) {
                                this.removeFile(file);
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Upload Failed',
                                    text: response.error
                                });
                                return;
                            }
                            
                            // Store the server response (image path) with the file
                            file.serverPath = response.path;
                            
                            // Add thumbnail to preview
                            addEvidenceThumbnail(response.path, file.name);
                            
                            // Update hidden input with all uploaded image paths
                            updateEvidenceImagesInput();
                        });
                        
                        this.on("error", function(file, errorMessage) {
                            console.error("Upload error:", errorMessage);
                            let errorText = 'Upload failed. Please try again.';
                            
                            if (typeof errorMessage === 'object' && errorMessage.error) {
                                errorText = errorMessage.error;
                            } else if (typeof errorMessage === 'string') {
                                errorText = errorMessage;
                            }
                            
                            Swal.fire({
                                icon: 'error',
                                title: 'Upload Failed',
                                text: errorText
                            });
                        });
                        
                        this.on("removedfile", function(file) {
                            console.log("File removed:", file.name);
                            
                            // Remove the image from server if needed
                            if (file.serverPath) {
                                $.post("../upload/remove_image.php", {path: file.serverPath})
                                    .fail(function() {
                                        console.error("Failed to remove file from server");
                                    });
                            }
                            
                            // Remove thumbnail
                            $(`.evidence-thumbnail[data-filename="${file.name}"]`).remove();
                            
                            // Update hidden input
                            updateEvidenceImagesInput();
                        });
                    }
                });
                
                console.log("Dropzone initialized successfully");
            } catch (error) {
                console.error("Error initializing Dropzone:", error);
                Swal.fire({
                    icon: 'error',
                    title: 'Upload Feature Error',
                    text: 'The file upload feature is currently unavailable. Please try again later.'
                });
            }
        }
        
        // Initialize Dropzone when page loads (if item is selected)
        initializeDropzone();
        
        // Function to add evidence thumbnail
        function addEvidenceThumbnail(imagePath, fileName) {
            const thumbnail = `
                <div class="evidence-thumbnail" data-filename="${fileName}">
                    <img src="../${imagePath}" alt="Evidence image" class="img-thumbnail">
                    <div class="remove-evidence" onclick="removeEvidenceImage('${fileName}')">
                        <i class="bi bi-x"></i>
                    </div>
                </div>
            `;
            $('#evidenceThumbnails').append(thumbnail);
        }
        
        // Function to remove evidence image from Dropzone and thumbnail
        window.removeEvidenceImage = function(fileName) {
            if (!evidenceDropzone) return;
            
            // Find the file in Dropzone and remove it
            evidenceDropzone.files.forEach(file => {
                if (file.name === fileName) {
                    evidenceDropzone.removeFile(file);
                }
            });
        }
        
        // Function to update hidden input with evidence image paths
        function updateEvidenceImagesInput() {
            if (!evidenceDropzone) return;
            
            const imagePaths = [];
            evidenceDropzone.files.forEach(file => {
                if (file.serverPath) {
                    imagePaths.push(file.serverPath);
                }
            });
            $('#evidenceImagesInput').val(JSON.stringify(imagePaths));
        }
        
        // Function to show item images in modal
        window.showItemImages = function(itemId, images) {
            const carouselInner = $('#carouselInner');
            carouselInner.empty();
            
            if (images && images.length > 0) {
                images.forEach((image, index) => {
                    const activeClass = index === 0 ? 'active' : '';
                    carouselInner.append(`
                        <div class="carousel-item ${activeClass}">
                            <img src="../${image}" class="d-block w-100" alt="Item image ${index + 1}">
                        </div>
                    `);
                });
                $('#imageGalleryModal').modal('show');
            } else {
                Swal.fire({
                    icon: 'info',
                    title: 'No Images',
                    text: 'No images available for this item.',
                    confirmButtonText: 'OK'
                });
            }
        }

        // Initialize tooltips
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        const tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });

        // View claim details
        $('.view-claim-details').on('click', function() {
            const claimId = $(this).data('claim-id');
            loadClaimDetails(claimId);
        });

        // Load claim details via AJAX
        function loadClaimDetails(claimId) {
            $.ajax({
                url: '../ajax/get_claim_details.php',
                type: 'GET',
                data: { claim_id: claimId },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        displayClaimDetails(response.claim);
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: response.message || 'Failed to load claim details'
                        });
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error loading claim details:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: 'Failed to load claim details. Please try again.'
                    });
                }
            });
        }

        // Display claim details in modal
        function displayClaimDetails(claim) {
            const detailsHtml = `
                <div class="row">
                    <div class="col-md-6">
                        <h6>Item Information</h6>
                        <div class="card mb-3">
                            <div class="card-body">
                                <h6>${claim.title}</h6>
                                <p class="mb-1"><strong>Type:</strong> ${claim.item_type}</p>
                                <p class="mb-1"><strong>Description:</strong> ${claim.description || 'No description'}</p>
                                <p class="mb-0"><strong>Item Status:</strong> <span class="badge bg-secondary">${claim.item_status}</span></p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <h6>Claim Information</h6>
                        <div class="card mb-3">
                            <div class="card-body">
                                <p class="mb-1"><strong>Status:</strong> <span class="badge bg-${claim.status === 'pending' ? 'warning' : claim.status === 'approved' ? 'success' : 'danger'}">${claim.status}</span></p>
                                <p class="mb-1"><strong>Submitted:</strong> ${new Date(claim.claimed_at).toLocaleString()}</p>
                                ${claim.processed_at ? `<p class="mb-1"><strong>Processed:</strong> ${new Date(claim.processed_at).toLocaleString()}</p>` : ''}
                                ${claim.admin_notes ? `<p class="mb-0"><strong>Admin Notes:</strong> ${claim.admin_notes}</p>` : ''}
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-12">
                        <h6>Proof of Ownership</h6>
                        <div class="card">
                            <div class="card-body">
                                <p class="mb-0">${claim.proof_of_ownership || 'No proof provided'}</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                ${claim.evidence_images && claim.evidence_images.length > 0 ? `
                <div class="row mt-3">
                    <div class="col-12">
                        <h6>Evidence Images</h6>
                        <div class="evidence-images">
                            ${claim.evidence_images.map(image => `
                                <img src="../${image}" alt="Evidence" onclick="showImageModal('../${image}')">
                            `).join('')}
                        </div>
                    </div>
                </div>
                ` : ''}
            `;
            
            $('#claimDetailsContent').html(detailsHtml);
            $('#viewClaimModal').modal('show');
        }

        // Show image in modal
        window.showImageModal = function(imageSrc) {
            Swal.fire({
                imageUrl: imageSrc,
                imageAlt: 'Image',
                showCloseButton: true,
                showConfirmButton: false,
                width: '80%'
            });
        }

        // Claim form submission
        $('#claimForm').on('submit', function(e) {
            e.preventDefault();
            
            const btn = $('#submitBtn');
            const text = $('#submitText');
            const spinner = $('#submitSpinner');
            
            // Validate proof content - improved validation
            const proofContent = $('#proof_of_ownership').summernote('code');
            let plainText = $(proofContent).text().trim();
            
            // Clean up the text - remove extra whitespace and normalize
            plainText = plainText.replace(/\s+/g, ' ').trim();
            
            if (plainText.length < 10) {
                Swal.fire({
                    icon: 'error',
                    title: 'Insufficient Proof',
                    text: 'Please provide more detailed proof of ownership (at least 10 meaningful characters). You currently have ' + plainText.length + ' characters.'
                });
                return;
            }
            
            // Show character count for user feedback
            console.log('Proof character count:', plainText.length);
            
            text.text('Submitting...');
            spinner.removeClass('d-none');
            btn.prop('disabled', true);
            
            // Update the textarea with Summernote content
            $('#proof_of_ownership').val(proofContent);
            
            // Prepare form data
            const formData = new FormData(this);
            
            $.ajax({
                url: 'claim.php',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Claim Submitted!',
                            text: response.message,
                            confirmButtonText: 'OK'
                        }).then(() => {
                            window.location.reload();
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
                        text: 'An error occurred while submitting your claim. Please try again.'
                    });
                },
                complete: function() {
                    text.text('Submit Claim');
                    spinner.addClass('d-none');
                    btn.prop('disabled', false);
                }
            });
        });

        // Auto-update claims status
        function checkClaimUpdates() {
            const claimIds = [];
            $('.claim-item').each(function() {
                claimIds.push($(this).data('claim-id'));
            });
            
            if (claimIds.length === 0) return;
            
            $.ajax({
                url: '../ajax/get_claim_status.php',
                type: 'GET',
                data: { claim_ids: JSON.stringify(claimIds) },
                dataType: 'json',
                success: function(response) {
                    if (response.updates && response.updates.length > 0) {
                        response.updates.forEach(update => {
                            updateClaimStatus(update);
                        });
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error checking claim updates:', error);
                }
            });
        }

        // Update individual claim status in the UI
        function updateClaimStatus(update) {
            const claimItem = $(`.claim-item[data-claim-id="${update.claim_id}"]`);
            if (claimItem.length === 0) return;
            
            const statusBadge = claimItem.find('.claim-status-badge');
            const statusText = update.status.charAt(0).toUpperCase() + update.status.slice(1);
            
            // Remove existing status classes
            statusBadge.removeClass('bg-warning bg-success bg-danger');
            
            // Add appropriate class based on status
            switch(update.status) {
                case 'approved':
                    statusBadge.addClass('bg-success').text(statusText);
                    
                    // Add pickup info if approved
                    if (!claimItem.find('.pickup-info').length) {
                        claimItem.find('.d-flex.justify-content-between').after(`
                            <div class="pickup-info mt-2 p-2 bg-success bg-opacity-10 rounded">
                                <small class="text-success">
                                    <i class="bi bi-check-circle me-1"></i>
                                    Your claim has been approved! Please contact the admin to arrange pickup.
                                    ${update.admin_notes ? `<br><strong>Admin Notes:</strong> ${update.admin_notes}` : ''}
                                </small>
                            </div>
                        `);
                    }
                    break;
                    
                case 'rejected':
                    statusBadge.addClass('bg-danger').text(statusText);
                    
                    // Add rejection reason if available
                    if (update.admin_notes && !claimItem.find('.rejection-info').length) {
                        claimItem.find('.d-flex.justify-content-between').after(`
                            <div class="rejection-info mt-2 p-2 bg-danger bg-opacity-10 rounded">
                                <small class="text-danger">
                                    <i class="bi bi-x-circle me-1"></i>
                                    <strong>Reason:</strong> ${update.admin_notes}
                                </small>
                            </div>
                        `);
                    }
                    break;
                    
                default:
                    statusBadge.addClass('bg-warning').text(statusText);
            }
            
            // Show notification for status change
            showStatusNotification(update);
        }

        // Show notification when status changes
        function showStatusNotification(update) {
            const statusMessages = {
                'approved': {
                    title: 'Claim Approved! 🎉',
                    text: `Your claim has been approved! ${update.admin_notes ? 'Admin notes: ' + update.admin_notes : ''}`,
                    icon: 'success'
                },
                'rejected': {
                    title: 'Claim Rejected',
                    text: `Your claim was rejected. ${update.admin_notes ? 'Reason: ' + update.admin_notes : ''}`,
                    icon: 'error'
                }
            };
            
            if (statusMessages[update.status]) {
                const message = statusMessages[update.status];
                Swal.fire({
                    title: message.title,
                    text: message.text,
                    icon: message.icon,
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 5000,
                    timerProgressBar: true
                });
            }
        }

        // Manual refresh button
        $('#refreshClaims').on('click', function() {
            const btn = $(this);
            const icon = btn.find('i');
            
            // Add spinning animation
            icon.addClass('bi-arrow-clockwise-animate');
            btn.prop('disabled', true);
            
            checkClaimUpdates();
            
            // Remove animation after 1 second
            setTimeout(() => {
                icon.removeClass('bi-arrow-clockwise-animate');
                btn.prop('disabled', false);
                
                Swal.fire({
                    title: 'Refreshed!',
                    text: 'Claims status updated',
                    icon: 'success',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2000
                });
            }, 1000);
        });

        // Check for updates every 30 seconds
        setInterval(checkClaimUpdates, 30000);

        // Also check when the page becomes visible
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) {
                checkClaimUpdates();
            }
        });

        // Check for updates when the page loads
        setTimeout(checkClaimUpdates, 2000);
    });
</script>
</body>
</html>
<?php $conn->close(); ?>