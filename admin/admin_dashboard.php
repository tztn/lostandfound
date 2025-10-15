<?php   
require_once '../config/session_check.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isAdmin()) {
    header('Location: ../index.php');
    exit();
}

require_once '../config/dbconn.php';

$total_users = 0;
$total_items = 0;
$pending_items = 0;
$pending_claims = 0;
$reported_items_count = 0;
$under_review_count = 0;

try {
    $users_result = $conn->query("SELECT COUNT(*) as count FROM users WHERE user_role = 'student'");
    if ($users_result) $total_users = $users_result->fetch_assoc()['count'];
    
    $items_result = $conn->query("SELECT COUNT(*) as count FROM items");
    if ($items_result) $total_items = $items_result->fetch_assoc()['count'];
    
    $pending_items_result = $conn->query("SELECT COUNT(*) as count FROM items WHERE status = 'pending'");
    if ($pending_items_result) $pending_items = $pending_items_result->fetch_assoc()['count'];
    
    $pending_claims_result = $conn->query("SELECT COUNT(*) as count FROM claims WHERE status = 'pending'");
    if ($pending_claims_result) $pending_claims = $pending_claims_result->fetch_assoc()['count'];

    // Reported items queries
    $reported_items_result = $conn->query("SELECT COUNT(*) as count FROM reported_items WHERE status != 'resolved'");
    if ($reported_items_result) $reported_items_count = $reported_items_result->fetch_assoc()['count'];
    
    $under_review_result = $conn->query("SELECT COUNT(*) as count FROM reported_items WHERE status = 'under_review'");
    if ($under_review_result) $under_review_count = $under_review_result->fetch_assoc()['count'];

    $recent_claims = $conn->query("
        SELECT cl.*, i.title, i.item_type, u.first_name, u.last_name 
        FROM claims cl 
        LEFT JOIN items i ON cl.item_id = i.item_id 
        LEFT JOIN users u ON cl.claimant_id = u.user_id 
        WHERE cl.status = 'pending'
        ORDER BY cl.claimed_at DESC 
        LIMIT 5
    ");

    // Recent reported items
    $recent_reports = $conn->query("
        SELECT ri.*, i.title, i.item_type, i.description, 
               COUNT(ir.report_id) as total_reports,
               u.first_name, u.last_name, u.student_number
        FROM reported_items ri
        LEFT JOIN items i ON ri.item_id = i.item_id
        LEFT JOIN item_reports ir ON ri.item_id = ir.item_id
        LEFT JOIN users u ON i.user_id = u.user_id
        WHERE ri.status != 'resolved'
        GROUP BY ri.item_id
        ORDER BY ri.updated_at DESC 
        LIMIT 5
    ");

} catch (Exception $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $recent_claims = false;
    $recent_reports = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="../css/admin/admin_dashboard.css">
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
            <div class="row mb-4">
                <div class="col-12">
                    <h2 class="mb-2">Welcome back, Admin!</h2>
                    <p class="text-muted">Here's an overview of the Lost & Found system.</p>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row g-3 mb-5">
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Total Students</h6>
                                    <h2 class="text-white mb-0"><?php echo $total_users; ?></h2>
                                </div>
                                <i class="bi bi-people text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Total Items</h6>
                                    <h2 class="text-white mb-0"><?php echo $total_items; ?></h2>
                                </div>
                                <i class="bi bi-box text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-warning">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Pending Items</h6>
                                    <h2 class="text-white mb-0"><?php echo $pending_items; ?></h2>
                                </div>
                                <i class="bi bi-clock text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-info">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Pending Claims</h6>
                                    <h2 class="text-white mb-0"><?php echo $pending_claims; ?></h2>
                                </div>
                                <i class="bi bi-clipboard-check text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Additional Statistics Cards for Reported Items -->
            <div class="row g-3 mb-5">
                <div class="col-xl-4 col-md-6">
                    <div class="card stat-card text-bg-danger">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Reported Items</h6>
                                    <h2 class="text-white mb-0"><?php echo $reported_items_count; ?></h2>
                                </div>
                                <i class="bi bi-flag text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-4 col-md-6">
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
                <div class="col-xl-4 col-md-6">
                    <div class="card stat-card text-bg-secondary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">High Priority</h6>
                                    <h2 class="text-white mb-0"><?php echo $under_review_count; ?></h2>
                                </div>
                                <i class="bi bi-exclamation-triangle text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="row mb-5">
                <div class="col-12">
                    <h4 class="mb-3">Quick Actions</h4>
                    <div class="row g-3">
                        <div class="col-md-4 col-6">
                            <a href="claims.php" class="card quick-action-card text-decoration-none">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-success text-white mx-auto mb-2">
                                        <i class="bi bi-clipboard-check"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Process Claims</h6>
                                    <small class="text-muted">Review item claims</small>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-4 col-6">
                            <a href="users.php" class="card quick-action-card text-decoration-none">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-warning text-white mx-auto mb-2">
                                        <i class="bi bi-people"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Manage Users</h6>
                                    <small class="text-muted">View all users</small>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-4 col-6">
                            <a href="reported_items.php" class="card quick-action-card text-decoration-none">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-danger text-white mx-auto mb-2">
                                        <i class="bi bi-flag"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Reported Items</h6>
                                    <small class="text-muted">Review reported content</small>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="row">
                <!-- Pending Claims -->
                <div class="col-lg-6 mb-4">
                    <div class="card">
                        <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Claims Pending Review</h5>
                            <span class="badge bg-dark"><?php echo $pending_claims; ?></span>
                        </div>
                        <div class="card-body">
                            <?php if ($recent_claims && $recent_claims->num_rows > 0): ?>
                                <div class="list-group list-group-flush">
                                    <?php while($claim = $recent_claims->fetch_assoc()): ?>
                                    <div class="list-group-item px-0">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="mb-0"><?php echo htmlspecialchars($claim['title']); ?></h6>
                                            <span class="badge bg-warning">Pending</span>
                                        </div>
                                        <p class="text-muted small mb-2">
                                            Claim by <?php echo htmlspecialchars($claim['first_name'] . ' ' . $claim['last_name']); ?>
                                        </p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                <?php echo date('M j, Y g:i A', strtotime($claim['claimed_at'])); ?>
                                            </small>
                                            <div class="btn-group btn-group-sm">
                                                <a href="claims.php" class="btn btn-outline-success btn-sm">Approve</a>
                                                <a href="claims.php" class="btn btn-outline-danger btn-sm">Reject</a>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                                <div class="text-center mt-3">
                                    <a href="claims.php" class="btn btn-outline-primary btn-sm">View All Claims</a>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-check-circle display-4 text-muted"></i>
                                    <p class="text-muted mt-2 mb-0">No claims pending review</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Reported Items -->
                <div class="col-lg-6 mb-4">
                    <div class="card">
                        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Reported Items</h5>
                            <span class="badge bg-dark"><?php echo $reported_items_count; ?></span>
                        </div>
                        <div class="card-body">
                            <?php if ($recent_reports && $recent_reports->num_rows > 0): ?>
                                <div class="list-group list-group-flush">
                                    <?php while($report = $recent_reports->fetch_assoc()): ?>
                                    <div class="list-group-item px-0">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="mb-0"><?php echo htmlspecialchars($report['title']); ?></h6>
                                            <span class="badge bg-<?php echo $report['status'] == 'under_review' ? 'warning' : 'secondary'; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $report['status'])); ?>
                                            </span>
                                        </div>
                                        <p class="text-muted small mb-2">
                                            <?php echo substr(htmlspecialchars($report['description']), 0, 80); ?>...
                                        </p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                Reports: <?php echo $report['total_reports']; ?> • 
                                                <?php echo date('M j, Y', strtotime($report['updated_at'])); ?>
                                            </small>
                                            <div class="btn-group btn-group-sm">
                                                <a href="reported_items.php" class="btn btn-outline-info btn-sm">Review</a>
                                                <a href="reported_items.php" class="btn btn-outline-success btn-sm">Resolve</a>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                                <div class="text-center mt-3">
                                    <a href="reported_items.php" class="btn btn-outline-primary btn-sm">View All Reports</a>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-check-circle display-4 text-muted"></i>
                                    <p class="text-muted mt-2 mb-0">No reported items</p>
                                </div>
                            <?php endif; ?>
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

            
            $(document).on('keydown', function(e) {
                if (e.key === 'Escape' && $(window).width() <= 768) {
                    sidebar.removeClass('mobile-open');
                    sidebarBackdrop.removeClass('show');
                }
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>