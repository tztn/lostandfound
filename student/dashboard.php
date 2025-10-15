<?php
require_once '../config/session_check.php';
if (!isStudent()) {
    header('Location: ../index.php');
    exit();
}

require_once '../config/dbconn.php';
$user_id = $_SESSION['user_id'];

// Get user stats
$lost_items = 0;
$found_items = 0;
$pending_claims = 0;

try {
    // Lost items count
    $lost_stmt = $conn->prepare("SELECT COUNT(*) as count FROM items WHERE user_id = ? AND item_type = 'lost'");
    $lost_stmt->bind_param("i", $user_id);
    $lost_stmt->execute();
    $lost_result = $lost_stmt->get_result();
    $lost_items = $lost_result->fetch_assoc()['count'];
    $lost_stmt->close();
    
    // Found items count
    $found_stmt = $conn->prepare("SELECT COUNT(*) as count FROM items WHERE user_id = ? AND item_type = 'found'");
    $found_stmt->bind_param("i", $user_id);
    $found_stmt->execute();
    $found_result = $found_stmt->get_result();
    $found_items = $found_result->fetch_assoc()['count'];
    $found_stmt->close();
    
    // Pending claims count
    $claims_stmt = $conn->prepare("SELECT COUNT(*) as count FROM claims WHERE claimant_id = ? AND status = 'pending'");
    $claims_stmt->bind_param("i", $user_id);
    $claims_stmt->execute();
    $claims_result = $claims_stmt->get_result();
    $pending_claims = $claims_result->fetch_assoc()['count'];
    $claims_stmt->close();

    // Get recent items with images
    $recent_stmt = $conn->prepare("
        SELECT i.*, c.category_name, 
               (SELECT image_path FROM item_images WHERE item_id = i.item_id ORDER BY uploaded_at ASC LIMIT 1) as primary_image
        FROM items i 
        LEFT JOIN categories c ON i.category_id = c.category_id 
        WHERE i.user_id = ? 
        ORDER BY i.created_at DESC 
        LIMIT 8
    ");
    $recent_stmt->bind_param("i", $user_id);
    $recent_stmt->execute();
    $recent_items = $recent_stmt->get_result();
    $recent_stmt->close();
    
} catch (Exception $e) {
    error_log("Student dashboard error: " . $e->getMessage());
    $recent_items = false;
}

// Function to get image count for an item
function getItemImageCount($conn, $item_id) {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM item_images WHERE item_id = ?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $count = $result->fetch_assoc()['count'];
    $stmt->close();
    return $count;
}

// Function to get item images
function getItemImages($conn, $item_id) {
    $stmt = $conn->prepare("SELECT image_path FROM item_images WHERE item_id = ? ORDER BY uploaded_at ASC");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $images = [];
    while ($row = $result->fetch_assoc()) {
        $images[] = $row['image_path'];
    }
    $stmt->close();
    return $images;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <!-- DataTables CSS -->
        <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">

    <link rel="stylesheet" href="../css/student/dashboard.css">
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
            
         
            <a class="navbar-brand fw-bold d-flex align-items-center" href="#">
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
            <a href="dashboard.php" class="nav-link active">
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
            <a href="account.php" class="nav-link">
                <i class="bi bi-person-circle"></i>
                <span>My Account</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="container-fluid">
           
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="mb-2">Welcome back, <?php echo $_SESSION['first_name']; ?>!</h2>
                    <p class="text-muted">Here's your lost and found activity summary.</p>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row g-3 mb-5">
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Lost Items Reported</h6>
                                    <h2 class="text-white mb-0"><?php echo $lost_items; ?></h2>
                                    <small class="text-white-50">Total lost items</small>
                                </div>
                                <i class="bi bi-search text-white fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Found Items Reported</h6>
                                    <h2 class="text-white mb-0"><?php echo $found_items; ?></h2>
                                    <small class="text-white-50">Total found items</small>
                                </div>
                                <i class="bi bi-check-circle text-white fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-warning">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Pending Claims</h6>
                                    <h2 class="text-white mb-0"><?php echo $pending_claims; ?></h2>
                                    <small class="text-white-50">Awaiting review</small>
                                </div>
                                <i class="bi bi-clock text-white fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-info">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Total Reports</h6>
                                    <h2 class="text-white mb-0"><?php echo $lost_items + $found_items; ?></h2>
                                    <small class="text-white-50">All your reports</small>
                                </div>
                                <i class="bi bi-file-text text-white fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Reports with Images -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Recent Reports</h5>
                            <a href="reports.php" class="btn btn-sm btn-outline-primary">View All Items</a>
                        </div>
                        <div class="card-body">
                            <?php if ($recent_items->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table id="recentTable" class="table table-hover align-middle">
                                        <thead class="table-primary">
                                            <tr>
                                                <th>Image</th>
                                                <th>Title</th>
                                                <th>Type</th>
                                                <th>Category</th>
                                                <th>Date</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while($item = $recent_items->fetch_assoc()): 
                                                $itemImages = getItemImages($conn, $item['item_id']);
                                                $hasImages = !empty($itemImages);
                                                $firstImage = $hasImages ? $itemImages[0] : null;
                                                $imageCount = count($itemImages);
                                            ?>
                                            <tr>
                                                <td>
                                                    <?php if ($hasImages): ?>
                                                        <img src="../<?php echo htmlspecialchars($firstImage); ?>" 
                                                            alt="Item Image"
                                                            class="rounded"
                                                            style="width: 60px; height: 60px; object-fit: cover; cursor: pointer;"
                                                            onclick="showItemImages(<?php echo $item['item_id']; ?>, <?php echo htmlspecialchars(json_encode($itemImages)); ?>)">
                                                        <?php if ($imageCount > 1): ?>
                                                            <span class="badge bg-secondary ms-1"><?php echo $imageCount; ?></span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <i class="bi bi-image text-muted fs-4"></i>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($item['title']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $item['item_type'] === 'lost' ? 'danger' : 'success'; ?>">
                                                        <?php echo ucfirst($item['item_type']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo htmlspecialchars($item['category_name']); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($item['date_lost_found'])); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        switch($item['status']) {
                                                            case 'approved': echo 'success'; break;
                                                            case 'pending': echo 'warning'; break;
                                                            case 'rejected': echo 'danger'; break;
                                                            case 'claimed': echo 'info'; break;
                                                            case 'returned': echo 'secondary'; break;
                                                            default: echo 'secondary';
                                                        }
                                                    ?>">
                                                        <?php echo ucfirst($item['status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="bi bi-inbox display-1 text-muted"></i>
                                    <h5 class="text-muted mt-3">No reports yet</h5>
                                    <p class="text-muted mb-4">Start by reporting a lost or found item.</p>
                                    <div class="mt-3">
                                        <a href="report_lost.php" class="btn btn-primary me-2">
                                            <i class="bi bi-plus-circle me-1"></i>Report Lost Item
                                        </a>
                                        <a href="report_found.php" class="btn btn-outline-primary">
                                            <i class="bi bi-plus-circle-dotted me-1"></i>Report Found Item
                                        </a>
                                    </div>
                                </div>
                            <?php endif; ?>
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

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>
    <!-- DataTables JS -->
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>


    <script>
        $(document).ready(function() {
            const sidebar = $('#sidebar');
            const mainContent = $('#mainContent');
            const desktopToggle = $('#desktopToggle');
            const mobileToggle = $('#mobileToggle');
            let isCollapsed = false;


            $('#recentTable').DataTable({
                pageLength: 5,
                order: [[4, 'desc']], // sort by date column (5th column)
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search reports..."
                }
            });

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

            // Desktop sidebar toggle
            desktopToggle.on('click', function() {
                isCollapsed = !isCollapsed;
                sidebar.toggleClass('collapsed', isCollapsed);
                mainContent.toggleClass('expanded', isCollapsed);
                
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
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>