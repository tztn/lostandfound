<?php
require_once '../config/session_check.php';
require_once '../config/dbconn.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isAdmin()) {
    header('Location: ../index.php');
    exit();
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $item_id = intval($_POST['item_id']);
        
        switch ($_POST['action']) {
            case 'resolve':
                // Remove resolved_at since the column doesn't exist
                $stmt = $conn->prepare("UPDATE reported_items SET status = 'resolved', updated_at = NOW() WHERE item_id = ?");
                $stmt->bind_param("i", $item_id);
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = "Report resolved successfully.";
                } else {
                    $_SESSION['error_message'] = "Error resolving report: " . $stmt->error;
                }
                $stmt->close();
                break;
                
            case 'delete_item':
                // Delete the item and all related reports
                $conn->begin_transaction();
                try {
                    // Delete from item_reports first
                    $stmt1 = $conn->prepare("DELETE FROM item_reports WHERE item_id = ?");
                    $stmt1->bind_param("i", $item_id);
                    $stmt1->execute();
                    $stmt1->close();
                    
                    // Delete from reported_items
                    $stmt2 = $conn->prepare("DELETE FROM reported_items WHERE item_id = ?");
                    $stmt2->bind_param("i", $item_id);
                    $stmt2->execute();
                    $stmt2->close();
                    
                    // Delete the item itself
                    $stmt3 = $conn->prepare("DELETE FROM items WHERE item_id = ?");
                    $stmt3->bind_param("i", $item_id);
                    $stmt3->execute();
                    $stmt3->close();
                    
                    $conn->commit();
                    $_SESSION['success_message'] = "Item and all reports deleted successfully.";
                } catch (Exception $e) {
                    $conn->rollback();
                    $_SESSION['error_message'] = "Error deleting item: " . $e->getMessage();
                }
                break;
                
            case 'mark_under_review':
                $stmt = $conn->prepare("UPDATE reported_items SET status = 'under_review', updated_at = NOW() WHERE item_id = ?");
                $stmt->bind_param("i", $item_id);
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = "Item marked for review.";
                } else {
                    $_SESSION['error_message'] = "Error updating status: " . $stmt->error;
                }
                $stmt->close();
                break;
        }
        
        header("Location: reported_items.php");
        exit();
    }
}

// Get filter parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$type_filter = isset($_GET['type']) ? $_GET['type'] : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Build query
$query = "
    SELECT 
        ri.*,
        i.item_id,
        i.title,
        i.description,
        i.item_type,
        i.location,
        i.date_lost_found,
        i.color,
        i.brand,
        i.status as item_status,
        i.created_at as item_created,
        COUNT(ir.report_id) as total_reports,
        GROUP_CONCAT(DISTINCT ir.report_type SEPARATOR ', ') as report_types,
        GROUP_CONCAT(DISTINCT ir.reason SEPARATOR '| ') as report_reasons,
        u.user_id,
        u.first_name,
        u.last_name,
        u.student_number,
        u.email,
        c.category_name
    FROM reported_items ri
    LEFT JOIN items i ON ri.item_id = i.item_id
    LEFT JOIN item_reports ir ON ri.item_id = ir.item_id
    LEFT JOIN users u ON i.user_id = u.user_id
    LEFT JOIN categories c ON i.category_id = c.category_id
    WHERE 1=1
";

$params = [];
$types = "";

if (!empty($status_filter) && $status_filter !== 'all') {
    $query .= " AND ri.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if (!empty($type_filter) && $type_filter !== 'all') {
    $query .= " AND i.item_type = ?";
    $params[] = $type_filter;
    $types .= "s";
}

if (!empty($search)) {
    $query .= " AND (i.title LIKE ? OR i.description LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.student_number LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "sssss";
}

$query .= " GROUP BY ri.item_id ORDER BY ri.updated_at DESC";

// Execute query
$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$reported_items = $stmt->get_result();
$stmt->close();

// Get counts for filters
$total_reported = $conn->query("SELECT COUNT(*) as count FROM reported_items")->fetch_assoc()['count'];
$under_review_count = $conn->query("SELECT COUNT(*) as count FROM reported_items WHERE status = 'under_review'")->fetch_assoc()['count'];
$resolved_count = $conn->query("SELECT COUNT(*) as count FROM reported_items WHERE status = 'resolved'")->fetch_assoc()['count'];
$pending_count = $conn->query("SELECT COUNT(*) as count FROM reported_items WHERE status = 'pending'")->fetch_assoc()['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Reported Items | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="../css/admin/reported_items.css">
    <style>
        .report-reason {
            max-height: 100px;
            overflow-y: auto;
            font-size: 0.875rem;
        }
        .status-badge {
            font-size: 0.75rem;
        }
        .item-card {
            transition: transform 0.2s ease;
        }
        .item-card:hover {
            transform: translateY(-2px);
        }
        .report-types {
            font-size: 0.8rem;
        }
        .filter-card {
            background: #fff;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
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
            
            <a class="navbar-brand fw-bold d-flex align-items-center" href="admin_dashboard.php">
                <img src="../assets/image/logo.png" alt="NCST Logo" class="me-2">
                <span class="d-none d-sm-inline">NCST Lost & Found - Admin</span>
            </a>
            
            <div class="dropdown ms-auto">
                <button class="btn btn-outline-light dropdown-toggle d-flex align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <img src="https://api.dicebear.com/7.x/identicon/svg?seed=<?php echo $_SESSION['email']; ?>" 
                         alt="Profile" width="32" height="32" class="rounded-circle me-2">
                    <span class="d-none d-md-inline">Admin</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="#"><i class="bi bi-person-circle me-2"></i>Admin Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="../auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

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
            <!-- Page Header -->
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="mb-2">Reported Items</h2>
                    <p class="text-muted">Manage and review items reported by students.</p>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Total Reported</h6>
                                    <h2 class="text-white mb-0"><?php echo $total_reported; ?></h2>
                                </div>
                                <i class="bi bi-flag text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-warning">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Under Review</h6>
                                    <h2 class="text-white mb-0"><?php echo $under_review_count; ?></h2>
                                </div>
                                <i class="bi bi-eye text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Resolved</h6>
                                    <h2 class="text-white mb-0"><?php echo $resolved_count; ?></h2>
                                </div>
                                <i class="bi bi-check-circle text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-secondary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Pending</h6>
                                    <h2 class="text-white mb-0"><?php echo $pending_count; ?></h2>
                                </div>
                                <i class="bi bi-clock text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="row mb-4">
                <div class="col-12">
                    <h4 class="mb-3">Quick Actions</h4>
                    <div class="row g-3">
                        <div class="col-md-3 col-6">
                            <a href="reported_items.php?status=pending" class="card quick-action-card text-decoration-none">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-secondary text-white mx-auto mb-2">
                                        <i class="bi bi-clock"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Pending</h6>
                                    <small class="text-muted">Review pending reports</small>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="reported_items.php?status=under_review" class="card quick-action-card text-decoration-none">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-warning text-white mx-auto mb-2">
                                        <i class="bi bi-eye"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Under Review</h6>
                                    <small class="text-muted">Items being reviewed</small>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="reported_items.php?status=resolved" class="card quick-action-card text-decoration-none">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-success text-white mx-auto mb-2">
                                        <i class="bi bi-check-circle"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Resolved</h6>
                                    <small class="text-muted">Completed reports</small>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="admin_dashboard.php" class="card quick-action-card text-decoration-none">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-info text-white mx-auto mb-2">
                                        <i class="bi bi-speedometer2"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Dashboard</h6>
                                    <small class="text-muted">Back to dashboard</small>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="card filter-card">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status" onchange="updateFilters()">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="under_review" <?php echo $status_filter === 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                            <option value="resolved" <?php echo $status_filter === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Item Type</label>
                        <select class="form-select" name="type" onchange="updateFilters()">
                            <option value="all" <?php echo $type_filter === 'all' ? 'selected' : ''; ?>>All Types</option>
                            <option value="lost" <?php echo $type_filter === 'lost' ? 'selected' : ''; ?>>Lost Items</option>
                            <option value="found" <?php echo $type_filter === 'found' ? 'selected' : ''; ?>>Found Items</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Search</label>
                        <div class="input-group">
                            <input type="text" class="form-control" placeholder="Search by title, description, or student..." 
                                   name="search" value="<?php echo htmlspecialchars($search); ?>" id="searchInput">
                            <button class="btn btn-outline-primary" type="button" onclick="updateFilters()">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-outline-secondary w-100" onclick="clearFilters()">
                            <i class="bi bi-arrow-clockwise me-2"></i>Reset
                        </button>
                    </div>
                </div>
            </div>

            <!-- Reported Items List -->
            <div class="row">
                <?php if ($reported_items->num_rows > 0): ?>
                    <?php while($report = $reported_items->fetch_assoc()): ?>
                        <div class="col-lg-6 col-xl-4 mb-4">
                            <div class="card item-card h-100">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="badge status-badge bg-<?php 
                                            echo $report['status'] == 'resolved' ? 'success' : 
                                                 ($report['status'] == 'under_review' ? 'warning' : 'secondary'); 
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $report['status'])); ?>
                                        </span>
                                        <span class="badge status-badge bg-<?php echo $report['item_type'] == 'lost' ? 'danger' : 'success'; ?>">
                                            <?php echo ucfirst($report['item_type']); ?>
                                        </span>
                                    </div>
                                    <span class="badge bg-danger">
                                        <i class="bi bi-flag"></i> <?php echo $report['total_reports']; ?> reports
                                    </span>
                                </div>
                                <div class="card-body">
                                    <h5 class="card-title"><?php echo htmlspecialchars($report['title']); ?></h5>
                                    <p class="card-text text-muted small"><?php echo htmlspecialchars($report['description']); ?></p>
                                    
                                    <div class="mb-3">
                                        <small class="text-muted">Category: <?php echo htmlspecialchars($report['category_name']); ?></small>
                                        <?php if (!empty($report['color'])): ?>
                                            <span class="badge bg-info ms-2"><?php echo htmlspecialchars($report['color']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($report['brand'])): ?>
                                            <span class="badge bg-warning ms-1"><?php echo htmlspecialchars($report['brand']); ?></span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="report-types mb-2">
                                        <strong>Report Types:</strong>
                                        <span class="text-muted"><?php echo htmlspecialchars($report['report_types']); ?></span>
                                    </div>

                                    <div class="report-reason mb-3 p-2 bg-light rounded">
                                        <strong>Reasons:</strong><br>
                                        <?php 
                                        $reasons = explode('| ', $report['report_reasons']);
                                        foreach ($reasons as $reason): 
                                            if (!empty(trim($reason))):
                                        ?>
                                            <span class="badge bg-light text-dark mb-1"><?php echo htmlspecialchars($reason); ?></span><br>
                                        <?php 
                                            endif;
                                        endforeach; 
                                        ?>
                                    </div>

                                    <div class="item-meta small text-muted mb-3">
                                        <div class="mb-1">
                                            <i class="bi bi-geo-alt"></i>
                                            <span><?php echo htmlspecialchars($report['location']); ?></span>
                                        </div>
                                        <div class="mb-1">
                                            <i class="bi bi-calendar"></i>
                                            <span>
                                                <?php if ($report['item_type'] == 'lost'): ?>
                                                    Lost: <?php echo date('M j, Y', strtotime($report['date_lost_found'])); ?>
                                                <?php else: ?>
                                                    Found: <?php echo date('M j, Y', strtotime($report['date_lost_found'])); ?>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                        <div class="mb-1">
                                            <i class="bi bi-person"></i>
                                            <span>By: <?php echo htmlspecialchars($report['first_name'] . ' ' . $report['last_name']); ?></span>
                                        </div>
                                        <div>
                                            <i class="bi bi-person-badge"></i>
                                            <span>Student #: <?php echo htmlspecialchars($report['student_number'] ?? 'N/A'); ?></span>
                                        </div>
                                    </div>

                                    <div class="d-flex gap-2 flex-wrap">
                                        <?php if ($report['status'] != 'resolved'): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="item_id" value="<?php echo $report['item_id']; ?>">
                                                <input type="hidden" name="action" value="resolve">
                                                <button type="submit" class="btn btn-success btn-sm">
                                                    <i class="bi bi-check-circle"></i> Resolve
                                                </button>
                                            </form>
                                            
                                            <?php if ($report['status'] != 'under_review'): ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="item_id" value="<?php echo $report['item_id']; ?>">
                                                    <input type="hidden" name="action" value="mark_under_review">
                                                    <button type="submit" class="btn btn-warning btn-sm">
                                                        <i class="bi bi-eye"></i> Mark for Review
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this item and all its reports? This action cannot be undone.');">
                                            <input type="hidden" name="item_id" value="<?php echo $report['item_id']; ?>">
                                            <input type="hidden" name="action" value="delete_item">
                                            <button type="submit" class="btn btn-danger btn-sm">
                                                <i class="bi bi-trash"></i> Delete Item
                                            </button>
                                        </form>
                                        
                                        <a href="../student/reports.php?search=<?php echo urlencode($report['title']); ?>" 
                                           class="btn btn-info btn-sm" target="_blank">
                                            <i class="bi bi-eye"></i> View in System
                                        </a>
                                    </div>
                                </div>
                                <div class="card-footer text-muted small">
                                    Last updated: <?php echo date('M j, Y g:i A', strtotime($report['updated_at'])); ?>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="col-12">
                        <div class="text-center py-5">
                            <i class="bi bi-flag display-1 text-muted"></i>
                            <h4 class="text-muted mt-3">No Reported Items Found</h4>
                            <p class="text-muted">
                                <?php if (!empty($search) || !empty($status_filter) || !empty($type_filter)): ?>
                                    Try adjusting your filters to see more results.
                                <?php else: ?>
                                    There are no reported items at the moment.
                                <?php endif; ?>
                            </p>
                            <?php if (!empty($search) || !empty($status_filter) || !empty($type_filter)): ?>
                                <a href="reported_items.php" class="btn btn-primary">
                                    <i class="bi bi-arrow-clockwise me-1"></i>Clear Filters
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>

    <script>
        function updateFilters() {
            const status = document.querySelector('select[name="status"]').value;
            const type = document.querySelector('select[name="type"]').value;
            const search = document.getElementById('searchInput').value;
            
            const params = new URLSearchParams();
            if (status !== 'all') params.append('status', status);
            if (type !== 'all') params.append('type', type);
            if (search) params.append('search', search);
            
            window.location.href = 'reported_items.php?' + params.toString();
        }

        function clearFilters() {
            window.location.href = 'reported_items.php';
        }

        // Sidebar functionality
        $(document).ready(function() {
            const sidebar = $('#sidebar');
            const mainContent = $('#mainContent');
            const desktopToggle = $('#desktopToggle');
            const mobileToggle = $('#mobileToggle');
            const sidebarBackdrop = $('#sidebarBackdrop');
            let isCollapsed = false;

            desktopToggle.on('click', function() {
                isCollapsed = !isCollapsed;
                sidebar.toggleClass('collapsed', isCollapsed);
                mainContent.toggleClass('expanded', isCollapsed);
                
                const icon = $(this).find('i');
                icon.toggleClass('bi-list', !isCollapsed);
                icon.toggleClass('bi-layout-sidebar', isCollapsed);
            });

            mobileToggle.on('click', function() {
                sidebar.toggleClass('mobile-open');
                sidebarBackdrop.toggleClass('show');
            });

            sidebarBackdrop.on('click', function() {
                sidebar.removeClass('mobile-open');
                sidebarBackdrop.removeClass('show');
            });

            $(document).on('click', function(e) {
                if ($(window).width() <= 768) {
                    if (!sidebar.is(e.target) && sidebar.has(e.target).length === 0 && 
                        !mobileToggle.is(e.target) && mobileToggle.has(e.target).length === 0) {
                        sidebar.removeClass('mobile-open');
                        sidebarBackdrop.removeClass('show');
                    }
                }
            });

            $(window).on('resize', function() {
                if ($(window).width() > 768) {
                    sidebar.removeClass('mobile-open');
                    sidebarBackdrop.removeClass('show');
                }
            });

            // Show messages
            <?php if (isset($_SESSION['success_message'])): ?>
                Swal.fire({
                    icon: 'success',
                    title: 'Success',
                    text: '<?php echo $_SESSION['success_message']; ?>',
                    timer: 3000,
                    showConfirmButton: false
                });
                <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: '<?php echo $_SESSION['error_message']; ?>',
                    confirmButtonText: 'OK'
                });
                <?php unset($_SESSION['error_message']); ?>
            <?php endif; ?>
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>