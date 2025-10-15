<?php
require_once '../config/session_check.php';
if (!isAdmin()) {
    header('Location: ../index.php');
    exit();
}

require_once '../config/dbconn.php';

$user_id = $_SESSION['user_id'];
$search = isset($_GET['search']) ? $conn->real_escape_string(trim($_GET['search'])) : '';
$category = isset($_GET['category']) ? intval($_GET['category']) : 0;
$type = isset($_GET['type']) ? $conn->real_escape_string($_GET['type']) : '';
$status = 'approved'; 

// Handle report submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['report_item'])) {
    $item_id = intval($_POST['item_id']);
    $reason = $conn->real_escape_string(trim($_POST['reason']));
    $report_type = $conn->real_escape_string($_POST['report_type']);
    
    // Check if user already reported this item
    $check_stmt = $conn->prepare("SELECT report_id FROM item_reports WHERE item_id = ? AND reporter_id = ?");
    $check_stmt->bind_param("ii", $item_id, $user_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'You have already reported this item.']);
        $check_stmt->close();
        exit();
    }
    $check_stmt->close();
    
    // Insert report
    $stmt = $conn->prepare("INSERT INTO item_reports (item_id, reporter_id, reason, report_type) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("iiss", $item_id, $user_id, $reason, $report_type);
    
    if ($stmt->execute()) {
        // Check if this item is already in reported_items table
        $check_reported = $conn->prepare("SELECT reported_item_id, report_count FROM reported_items WHERE item_id = ?");
        $check_reported->bind_param("i", $item_id);
        $check_reported->execute();
        $check_reported->store_result();
        
        if ($check_reported->num_rows > 0) {
            // Update existing record
            $check_reported->bind_result($reported_id, $count);
            $check_reported->fetch();
            $new_count = $count + 1;
            $update_stmt = $conn->prepare("UPDATE reported_items SET report_count = ?, updated_at = NOW() WHERE reported_item_id = ?");
            $update_stmt->bind_param("ii", $new_count, $reported_id);
            $update_stmt->execute();
            $update_stmt->close();
            
            // If report count reaches 3, mark for admin review
            if ($new_count >= 3) {
                $review_stmt = $conn->prepare("UPDATE reported_items SET status = 'under_review' WHERE reported_item_id = ?");
                $review_stmt->bind_param("i", $reported_id);
                $review_stmt->execute();
                $review_stmt->close();
            }
        } else {
            // Insert new record
            $insert_stmt = $conn->prepare("INSERT INTO reported_items (item_id, report_count) VALUES (?, 1)");
            $insert_stmt->bind_param("i", $item_id);
            $insert_stmt->execute();
            $insert_stmt->close();
        }
        $check_reported->close();
        
        echo json_encode(['status' => 'success', 'message' => 'Item reported successfully. Admin will review this item.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error reporting item: ' . $stmt->error]);
    }
    $stmt->close();
    exit();
}

// Function to check if user already reported an item
function hasUserReportedItem($conn, $user_id, $item_id) {
    $stmt = $conn->prepare("SELECT report_id FROM item_reports WHERE item_id = ? AND reporter_id = ?");
    $stmt->bind_param("ii", $item_id, $user_id);
    $stmt->execute();
    $stmt->store_result();
    $has_reported = $stmt->num_rows > 0;
    $stmt->close();
    return $has_reported;
}

// Function to get report count for an item
function getItemReportCount($conn, $item_id) {
    $count = 0;
    $stmt = $conn->prepare("SELECT report_count FROM reported_items WHERE item_id = ?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $stmt->bind_result($count);
    $report_count = 0;
    if ($stmt->fetch()) {
        $report_count = $count;
    }
    $stmt->close();
    return $report_count;
}

// Build query with prepared statements for security
$query = "SELECT i.*, c.category_name, u.first_name, u.last_name, u.email, u.student_number 
          FROM items i 
          JOIN categories c ON i.category_id = c.category_id 
          JOIN users u ON i.user_id = u.user_id 
          WHERE i.status = ?";

$params = [$status];
$types = "s";

if (!empty($search)) {
    $query .= " AND (i.title LIKE ? OR i.description LIKE ? OR i.location LIKE ? OR u.student_number LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ssss";
}

if (!empty($category) && $category > 0) {
    $query .= " AND i.category_id = ?";
    $params[] = $category;
    $types .= "i";
}

if (!empty($type) && in_array($type, ['lost', 'found'])) {
    $query .= " AND i.item_type = ?";
    $params[] = $type;
    $types .= "s";
}

$query .= " ORDER BY i.created_at DESC";

// Prepare and execute query
$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$items = $stmt->get_result();
$stmt->close();

// Get categories for filter
$categories = $conn->query("SELECT * FROM categories ORDER BY category_name");

// Get total counts for badges
$total_stmt = $conn->prepare("SELECT COUNT(*) as count FROM items WHERE status = 'approved'");
$total_stmt->execute();
$total_result = $total_stmt->get_result();
$total_items = $total_result->fetch_assoc()['count'];
$total_stmt->close();

$lost_stmt = $conn->prepare("SELECT COUNT(*) as count FROM items WHERE status = 'approved' AND item_type = 'lost'");
$lost_stmt->execute();
$lost_result = $lost_stmt->get_result();
$lost_count = $lost_result->fetch_assoc()['count'];
$lost_stmt->close();

$found_stmt = $conn->prepare("SELECT COUNT(*) as count FROM items WHERE status = 'approved' AND item_type = 'found'");
$found_stmt->execute();
$found_result = $found_stmt->get_result();
$found_count = $found_result->fetch_assoc()['count'];
$found_stmt->close();

// Function to get images for an item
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
    <title>Browse Items | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="../css/student/reports.css">
    <style>
        /* Sidebar Styles */
        :root { 
            --sidebar-width: 250px;
            --sidebar-collapsed-width: 70px;
        }

        body { 
            background: #f8fafc;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding-top: 56px;
        }

        .sidebar {
            background: #fff;
            border-right: 1px solid #e0e0e0;
            width: var(--sidebar-width);
            min-height: calc(100vh - 56px);
            position: fixed;
            top: 56px;
            left: 0;
            transition: all 0.3s ease;
            z-index: 1000;
            padding: 1rem 0;
        }

        .sidebar.collapsed {
            width: var(--sidebar-collapsed-width);
        }

        .sidebar .nav-link {
            display: flex;
            align-items: center;
            color: #333;
            padding: 0.75rem 1.5rem;
            margin: 0.25rem 1rem;
            border-radius: 0.5rem;
            transition: all 0.2s ease;
            text-decoration: none;
        }

        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: #e3f2fd;
            color: #1976d2;
        }

        .sidebar .nav-link i {
            width: 20px;
            margin-right: 0.75rem;
        }

        .sidebar.collapsed .nav-link span {
            display: none;
        }

        .sidebar.collapsed .nav-link i {
            margin-right: 0;
        }

        .sidebar.collapsed .nav-link {
            justify-content: center;
            padding: 0.75rem;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 2rem;
            transition: margin-left 0.3s ease;
            min-height: calc(100vh - 56px);
        }

        .main-content.expanded {
            margin-left: var(--sidebar-collapsed-width);
        }

        /* Mobile Styles */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                width: 280px;
            }
            
            .sidebar.mobile-open {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0 !important;
                padding: 1rem;
            }
        }

        /* Image Styles */
        .item-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 8px 8px 0 0;
            cursor: pointer;
            transition: transform 0.3s ease;
        }
        .item-image:hover { transform: scale(1.05); }
        .image-placeholder {
            width: 100%;
            height: 200px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 8px 8px 0 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
        }
        .image-count-badge {
            position: absolute;
            top: 10px;
            left: 10px;
            background: rgba(0,0,0,0.7);
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
        }
        .carousel-item img { 
            max-height: 500px; 
            object-fit: contain; 
            border-radius: 8px; 
        }
        
        /* Report Button Styles */
        .report-btn {
            transition: all 0.3s ease;
        }
        
        .report-btn:hover {
            background-color: #ffc107;
            border-color: #ffc107;
            color: #000;
        }
        
        .report-count-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 0.7rem;
            z-index: 1;
        }
        
        .reported-badge {
            position: absolute;
            top: 10px;
            left: 50%;
            transform: translateX(-50%);
            font-size: 0.7rem;
            z-index: 1;
        }

        /* Card Styles */
        .item-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            border: none;
            border-radius: 1rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }

        .item-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
        }

        .filter-card {
            background: #fff;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            border: none;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }

        .stats-badge {
            font-size: 0.875rem;
            padding: 0.5rem 0.75rem;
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
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="account.php"><i class="bi bi-person-circle me-2"></i>My Account</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="../auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Sidebar Backdrop for Mobile -->
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <!-- Sidebar -->
     <div class="sidebar" id="sidebar">
        <div class="nav flex-column">
            <a href="admin_dashboard.php" class="nav-link active">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </a>
            <a href="reports.php" class="nav-link">
                <i class="bi bi-box"></i>
                <span>Browse Items</span>
            </a>
            <a href="report_found.php" class="nav-link">
                <i class="bi bi-box"></i>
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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="mb-1"><i class="bi bi-search me-2"></i>Browse Items</h2>
                    <p class="text-muted mb-0">Search through lost and found items in the NCST community</p>
                </div>
                <div class="d-flex gap-2">
                    <span class="badge bg-primary stats-badge">Total: <?php echo $total_items; ?></span>
                    <span class="badge bg-danger stats-badge">Lost: <?php echo $lost_count; ?></span>
                    <span class="badge bg-success stats-badge">Found: <?php echo $found_count; ?></span>
                </div>
            </div>

            <!-- Filter Card -->
            <div class="card filter-card mb-4">
                <div class="card-body">
                    <form id="filterForm" method="GET">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Search</label>
                                <input type="text" class="form-control" name="search" placeholder="Search by title, description, location, or student number..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Category</label>
                                <select class="form-select" name="category">
                                    <option value="">All Categories</option>
                                    <?php 
                                    $categories->data_seek(0);
                                    while($cat = $categories->fetch_assoc()): ?>
                                        <option value="<?php echo $cat['category_id']; ?>" 
                                                <?php echo $category == $cat['category_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat['category_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Item Type</label>
                                <select class="form-select" name="type">
                                    <option value="">All Types</option>
                                    <option value="lost" <?php echo $type == 'lost' ? 'selected' : ''; ?>>Lost Items</option>
                                    <option value="found" <?php echo $type == 'found' ? 'selected' : ''; ?>>Found Items</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-funnel me-1"></i>Filter
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Card View with Images -->
            <div id="cardView">
                <div class="row">
                    <?php if ($items->num_rows > 0): ?>
                        <?php 
                        $items->data_seek(0);
                        while($item = $items->fetch_assoc()): 
                            $itemImages = getItemImages($conn, $item['item_id']);
                            $hasImages = !empty($itemImages);
                            $firstImage = $hasImages ? $itemImages[0] : null;
                            $report_count = getItemReportCount($conn, $item['item_id']);
                            $has_user_reported = hasUserReportedItem($conn, $user_id, $item['item_id']);
                        ?>
                        <div class="col-xl-4 col-lg-6 col-md-6 mb-4">
                            <div class="card item-card">
                                <!-- Image Section -->
                                <div class="position-relative">
                                    <?php if ($hasImages && $firstImage): ?>
                                        <?php
                                        $image_path = '../' . htmlspecialchars($firstImage);
                                        // Debug: Check if file exists
                                        $file_exists = file_exists($image_path);
                                        ?>
                                        <?php if ($file_exists): ?>
                                            <img src="<?php echo $image_path; ?>" 
                                                 class="item-image" 
                                                 alt="<?php echo htmlspecialchars($item['title']); ?>"
                                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                                 onclick="showItemImages(<?php echo $item['item_id']; ?>, <?php echo htmlspecialchars(json_encode($itemImages)); ?>)">
                                        <?php endif; ?>
                                        <!-- Fallback placeholder that's hidden by default -->
                                        <div class="image-placeholder" style="<?php echo $file_exists ? 'display: none;' : ''; ?>">
                                            <i class="bi bi-image"></i>
                                            <small class="d-block mt-2">Image not found</small>
                                        </div>
                                        <?php if (count($itemImages) > 1): ?>
                                            <span class="image-count-badge">
                                                <i class="bi bi-images"></i> <?php echo count($itemImages); ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="image-placeholder">
                                            <i class="bi bi-image"></i>
                                            <small class="d-block mt-2">No images</small>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Show report count badge if item has reports -->
                                    <?php if ($report_count > 0): ?>
                                        <span class="badge bg-danger report-count-badge">
                                            <i class="bi bi-flag"></i> <?php echo $report_count; ?> report(s)
                                        </span>
                                    <?php endif; ?>
                                    
                                    <!-- Show reported badge if user has reported this item -->
                                    <?php if ($has_user_reported): ?>
                                        <span class="badge bg-warning reported-badge">
                                            <i class="bi bi-check"></i> Reported
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="card-body position-relative">
                                    <span class="badge item-type-badge <?php echo $item['item_type'] == 'lost' ? 'bg-danger' : 'bg-success'; ?>">
                                        <?php echo ucfirst($item['item_type']); ?>
                                    </span>
                                    <h5 class="card-title mb-2"><?php echo htmlspecialchars($item['title']); ?></h5>
                                    <span class="badge bg-light text-dark mb-3"><?php echo htmlspecialchars($item['category_name']); ?></span>
                                    <p class="card-text item-description text-muted mb-3">
                                        <?php echo htmlspecialchars($item['description']); ?>
                                    </p>
                                    <div class="item-meta mb-3">
                                        <div class="mb-1">
                                            <i class="bi bi-geo-alt"></i>
                                            <span>
                                                <?php if ($item['item_type'] == 'lost'): ?>
                                                    Last seen at: <?php echo htmlspecialchars($item['location']); ?>
                                                <?php else: ?>
                                                    Found at: <?php echo htmlspecialchars($item['location']); ?>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                        <div class="mb-1">
                                            <i class="bi bi-calendar"></i>
                                            <span>
                                                <?php if ($item['item_type'] == 'lost'): ?>
                                                    Date lost: <?php echo date('M j, Y', strtotime($item['date_lost_found'])); ?>
                                                <?php else: ?>
                                                    Date found: <?php echo date('M j, Y', strtotime($item['date_lost_found'])); ?>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                       
                                        <div>
                                            <i class="bi bi-person"></i>
                                            <span>Reported by <?php echo htmlspecialchars($item['first_name'] . ' ' . $item['last_name']); ?></span>
                                        </div>
                                    </div>
                                    <?php if (!empty($item['color']) || !empty($item['brand'])): ?>
                                    <div class="mb-3">
                                        <?php if (!empty($item['color'])): ?>
                                            <span class="badge bg-info me-1"><?php echo htmlspecialchars($item['color']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($item['brand'])): ?>
                                            <span class="badge bg-warning"><?php echo htmlspecialchars($item['brand']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                    <div class="d-flex gap-2">
                                        <?php if ($item['item_type'] == 'found'): ?>
                                            <button class="btn btn-primary btn-sm flex-fill" disabled>
                                                <i class="bi bi-box-seam me-1"></i>Claim Item
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-outline-primary btn-sm flex-fill"
                                                    onclick="showContactInfo(<?php echo $item['item_id']; ?>, '<?php echo htmlspecialchars($item['first_name'] . ' ' . $item['last_name']); ?>', '<?php echo htmlspecialchars($item['student_number'] ?? 'N/A'); ?>', '<?php echo htmlspecialchars($item['email']); ?>', '<?php echo htmlspecialchars($item['contact_info'] ?? 'No contact information provided'); ?>')">
                                                <i class="bi bi-eye me-1"></i>View Contact
                                            </button>
                                        <?php endif; ?>
                                        
                                        <!-- Report Button - Only show if user hasn't reported this item -->
                                        <?php if (!$has_user_reported): ?>
                                            <button class="btn btn-outline-warning btn-sm report-btn" 
                                                    data-item-id="<?php echo $item['item_id']; ?>"
                                                    data-bs-toggle="tooltip" 
                                                    title="Report this item">
                                                <i class="bi bi-flag"></i>
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-warning btn-sm" disabled
                                                    data-bs-toggle="tooltip" 
                                                    title="You have already reported this item">
                                                <i class="bi bi-flag-fill"></i>
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($hasImages): ?>
                                            <button class="btn btn-outline-info btn-sm" 
                                                    onclick="showItemImages(<?php echo $item['item_id']; ?>, <?php echo htmlspecialchars(json_encode($itemImages)); ?>)"
                                                    data-bs-toggle="tooltip" title="View Images">
                                                <i class="bi bi-image"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button class="btn btn-outline-secondary btn-sm" 
                                                data-bs-toggle="tooltip" 
                                                title="Reported <?php echo date('M j, Y', strtotime($item['created_at'])); ?>">
                                            <i class="bi bi-info-circle"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-12">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-inbox display-1 text-muted"></i>
                                <h4 class="text-muted mt-3">No items found</h4>
                                <p class="text-muted mb-4">
                                    <?php if (!empty($search) || !empty($category) || !empty($type)): ?>
                                        Try adjusting your search filters
                                    <?php else: ?>
                                        There are currently no items matching your criteria.
                                    <?php endif; ?>
                                </p>
                                <?php if (!empty($search) || !empty($category) || !empty($type)): ?>
                                    <a href="reports.php" class="btn btn-primary">
                                        <i class="bi bi-arrow-clockwise me-1"></i>Clear Filters
                                    </a>
                                <?php else: ?>
                                    <div class="d-flex gap-2 justify-content-center">
                                        <a href="report_lost.php" class="btn btn-primary">
                                            <i class="bi bi-plus-circle me-1"></i>Report Lost Item
                                        </a>
                                        <a href="report_found.php" class="btn btn-success">
                                            <i class="bi bi-plus-circle-dotted me-1"></i>Report Found Item
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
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

            <!-- Report Item Modal -->
            <div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="reportModalLabel">Report Item</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <form id="reportForm">
                                <input type="hidden" name="item_id" id="reportItemId">
                                <input type="hidden" name="report_item" value="1">
                                
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Report Type</label>
                                    <select class="form-select" name="report_type" id="reportType" required>
                                        <option value="">Select report reason</option>
                                        <option value="spam">Spam or misleading</option>
                                        <option value="inappropriate">Inappropriate content</option>
                                        <option value="false_info">False information</option>
                                        <option value="other">Other reason</option>
                                    </select>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Reason for Report</label>
                                    <textarea class="form-control" name="reason" id="reportReason" rows="4" 
                                              placeholder="Please provide detailed reason for reporting this item..." required></textarea>
                                    <div class="form-text">
                                        Your report will be reviewed by administrators. False reports may result in account restrictions.
                                    </div>
                                </div>
                                
                                <div class="alert alert-info">
                                    <h6><i class="bi bi-info-circle me-2"></i>Important</h6>
                                    <ul class="mb-0 small">
                                        <li>Items with 3 or more reports will be automatically flagged for admin review</li>
                                        <li>You can only report an item once</li>
                                        <li>Admin will review and take appropriate action</li>
                                    </ul>
                                </div>
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-warning" id="submitReport">
                                <i class="bi bi-flag me-1"></i>
                                <span id="reportBtnText">Submit Report</span>
                                <div id="reportSpinner" class="spinner-border spinner-border-sm d-none" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>

    <script>
    $(document).ready(function() {
        const sidebar = $('#sidebar');
        const mainContent = $('#mainContent');
        const mobileToggle = $('#mobileToggle');
        const desktopToggle = $('#desktopToggle');
        const sidebarBackdrop = $('#sidebarBackdrop');
        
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
            sidebarBackdrop.toggleClass('show');
        });

        // Backdrop click
        sidebarBackdrop.on('click', function() {
            sidebar.removeClass('mobile-open');
            sidebarBackdrop.removeClass('show');
        });

        // Close sidebar when clicking outside on mobile
        $(document).on('click', function(e) {
            if ($(window).width() <= 768) {
                if (!sidebar.is(e.target) && sidebar.has(e.target).length === 0 && 
                    !mobileToggle.is(e.target) && mobileToggle.has(e.target).length === 0) {
                    sidebar.removeClass('mobile-open');
                    sidebarBackdrop.removeClass('show');
                }
            }
        });
        
        // Handle window resize
        $(window).on('resize', function() {
            if ($(window).width() > 768) {
                sidebar.removeClass('mobile-open');
                sidebarBackdrop.removeClass('show');
            }
        });
        
        // Tooltips
        $('[data-bs-toggle="tooltip"]').tooltip();

        // Function to show item images in modal
        window.showItemImages = function(itemId, images) {
            const carouselInner = $('#carouselInner');
            carouselInner.empty();

            if (images && images.length > 0) {
                let hasValidImages = false;
                
                images.forEach((image, index) => {
                    const imagePath = '../' + image;
                    const activeClass = index === 0 ? 'active' : '';
                    
                    carouselInner.append(`
                        <div class="carousel-item ${activeClass}">
                            <img src="${imagePath}" 
                                 class="d-block w-100" 
                                 alt="Item image ${index + 1}"
                                 onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjIwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZGRkIi8+PHRleHQgeD0iNTAlIiB5PSI1MCUiIGZvbnQtc2l6ZT0iMTgiIHRleHQtYW5jaG9yPSJtaWRkbGUiIGR5PSIuM2VtIj5JbWFnZSBub3QgZm91bmQ8L3RleHQ+PC9zdmc+'">
                        </div>
                    `);
                    hasValidImages = true;
                });
                
                if (hasValidImages) {
                    $('#imageGalleryModal').modal('show');
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Images Not Found',
                        text: 'The image files for this item could not be loaded.',
                        confirmButtonText: 'OK'
                    });
                }
            } else {
                Swal.fire({
                    icon: 'info',
                    title: 'No Images',
                    text: 'No images available for this item.',
                    confirmButtonText: 'OK'
                });
            }
        }

        // Function to show contact info
        window.showContactInfo = function(itemId, reporterName, studentNumber, email, contactInfo) {
            Swal.fire({
                title: 'Contact Information',
                html: `<div class="text-start">
                    <p><strong>Name:</strong> ${reporterName}</p>
                    <p><strong>Email:</strong> ${email}</p>
                    <p><strong>Contact Info:</strong> ${contactInfo}</p>
                    </div>`,
                icon: 'info',
                confirmButtonText: 'Close'
            });
        }

        // Report item functionality
        // Open report modal
        $(document).on('click', '.report-btn', function() {
            const itemId = $(this).data('item-id');
            $('#reportItemId').val(itemId);
            $('#reportForm')[0].reset();
            $('#reportModal').modal('show');
        });

        // Submit report
        $('#submitReport').on('click', function() {
            const btn = $(this);
            const text = $('#reportBtnText');
            const spinner = $('#reportSpinner');
            
            text.text('Submitting...');
            spinner.removeClass('d-none');
            btn.prop('disabled', true);
            
            $.ajax({
                url: 'reports.php',
                type: 'POST',
                data: $('#reportForm').serialize(),
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Report Submitted!',
                            text: response.message,
                            confirmButtonText: 'OK'
                        }).then(() => {
                            $('#reportModal').modal('hide');
                            location.reload(); // Reload to update report counts
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Report Failed',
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
    });
    </script>
</body>
</html>
<?php $conn->close(); ?>