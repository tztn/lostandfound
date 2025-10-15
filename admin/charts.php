<?php
require_once '../config/session_check.php';
require_once '../config/dbconn.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isAdmin()) {
    header('Location: ../index.php');
    exit();
}

// Get date range filters
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$end_date = $_GET['end_date'] ?? date('Y-m-t'); // Last day of current month

// Validate dates
if (!strtotime($start_date)) $start_date = date('Y-m-01');
if (!strtotime($end_date)) $end_date = date('Y-m-t');

// Get overall statistics
$stats_query = $conn->query("
    SELECT 
        (SELECT COUNT(*) FROM users) as total_users,
        (SELECT COUNT(*) FROM items) as total_items,
        (SELECT COUNT(*) FROM claims) as total_claims,
        (SELECT COUNT(*) FROM items WHERE status = 'pending') as pending_items,
        (SELECT COUNT(*) FROM claims WHERE status = 'pending') as pending_claims,
        (SELECT COUNT(*) FROM items WHERE item_type = 'lost') as lost_items,
        (SELECT COUNT(*) FROM items WHERE item_type = 'found') as found_items,
        (SELECT COUNT(*) FROM items WHERE status = 'claimed') as claimed_items,
        (SELECT COUNT(*) FROM items WHERE status = 'returned') as returned_items
");
$stats = $stats_query->fetch_assoc();

// Get items by category
$categories_query = $conn->query("
    SELECT c.category_name, COUNT(i.item_id) as item_count
    FROM categories c 
    LEFT JOIN items i ON c.category_id = i.category_id 
    GROUP BY c.category_id, c.category_name 
    ORDER BY item_count DESC
");

// Get items by status
$status_query = $conn->query("
    SELECT status, COUNT(*) as count 
    FROM items 
    GROUP BY status 
    ORDER BY count DESC
");

// Get claims by status
$claims_status_query = $conn->query("
    SELECT status, COUNT(*) as count 
    FROM claims 
    GROUP BY status 
    ORDER BY count DESC
");

// Get monthly trends for the current year
$monthly_trends_query = $conn->query("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        COUNT(*) as items_count,
        SUM(CASE WHEN item_type = 'lost' THEN 1 ELSE 0 END) as lost_count,
        SUM(CASE WHEN item_type = 'found' THEN 1 ELSE 0 END) as found_count
    FROM items 
    WHERE YEAR(created_at) = YEAR(CURDATE())
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
");

// Get top categories with lost/found breakdown
$top_categories_query = $conn->query("
    SELECT 
        c.category_name,
        COUNT(i.item_id) as total_items,
        SUM(CASE WHEN i.item_type = 'lost' THEN 1 ELSE 0 END) as lost_count,
        SUM(CASE WHEN i.item_type = 'found' THEN 1 ELSE 0 END) as found_count
    FROM categories c 
    LEFT JOIN items i ON c.category_id = i.category_id 
    GROUP BY c.category_id, c.category_name 
    HAVING total_items > 0
    ORDER BY total_items DESC 
    LIMIT 10
");

// Get user activity stats
$user_activity_query = $conn->query("
    SELECT 
        u.user_id,
        u.first_name,
        u.last_name,
        u.email,
        COUNT(i.item_id) as items_posted,
        COUNT(cl.claim_id) as claims_made
    FROM users u 
    LEFT JOIN items i ON u.user_id = i.user_id 
    LEFT JOIN claims cl ON u.user_id = cl.claimant_id 
    GROUP BY u.user_id, u.first_name, u.last_name, u.email 
    ORDER BY items_posted DESC, claims_made DESC 
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="../css/admin/admin_dashboard.css">
    <style>
        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
            margin-bottom: 1rem;
        }
        
        .filter-card {
            background: #fff;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
        
        .export-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
        }
        
        .export-btn:hover {
            background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
            color: white;
        }
        
        .chart-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .chart-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
        }
        
        .quick-action-card {
            transition: all 0.3s;
            cursor: pointer;
            border: none;
            border-radius: 1rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
        
        .quick-action-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
        }
        
        .action-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
        }
        
        .small-chart {
            height: 200px;
        }
        
        @media (max-width: 768px) {
            .chart-container {
                height: 250px;
            }
            
            .filter-card {
                padding: 1rem;
            }
        }
        
        @media (max-width: 576px) {
            .chart-container {
                height: 200px;
            }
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
            <a href="admin_dashboard.php" class="nav-link">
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
            <a href="charts.php" class="nav-link active">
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
                    <h2 class="mb-2">Reports & Analytics</h2>
                    <p class="text-muted">Comprehensive insights and system statistics.</p>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="row mb-4">
                <div class="col-12">
                    <h4 class="mb-3">Quick Actions</h4>
                    <div class="row g-3">
                        <div class="col-md-3 col-6">
                            <button class="card quick-action-card text-decoration-none w-100 border-0 bg-transparent" onclick="applyDateFilter()">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-primary text-white mx-auto mb-2">
                                        <i class="bi bi-filter"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Apply Filters</h6>
                                    <small class="text-muted">Update date range</small>
                                </div>
                            </button>
                        </div>
                        <div class="col-md-3 col-6">
                            <button class="card quick-action-card text-decoration-none w-100 border-0 bg-transparent" onclick="resetDateFilter()">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-success text-white mx-auto mb-2">
                                        <i class="bi bi-arrow-clockwise"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Reset Filters</h6>
                                    <small class="text-muted">Clear all filters</small>
                                </div>
                            </button>
                        </div>
                        <div class="col-md-3 col-6">
                            <button class="card quick-action-card text-decoration-none w-100 border-0 bg-transparent" onclick="exportReports()">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-warning text-white mx-auto mb-2">
                                        <i class="bi bi-download"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Export Data</h6>
                                    <small class="text-muted">Download reports</small>
                                </div>
                            </button>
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

            <!-- Date Filters -->
            <div class="card filter-card">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" class="form-control" id="startDate" value="<?php echo $start_date; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">End Date</label>
                        <input type="date" class="form-control" id="endDate" value="<?php echo $end_date; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label>
                        <button class="btn btn-primary w-100" onclick="applyDateFilter()">
                            <i class="bi bi-filter me-2"></i>Apply Filter
                        </button>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label>
                        <button class="btn btn-outline-secondary w-100" onclick="resetDateFilter()">
                            <i class="bi bi-arrow-clockwise me-2"></i>Reset
                        </button>
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Total Users</h6>
                                    <h2 class="text-white mb-0"><?php echo $stats['total_users']; ?></h2>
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
                                    <h2 class="text-white mb-0"><?php echo $stats['total_items']; ?></h2>
                                </div>
                                <i class="bi bi-box text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-info">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Total Claims</h6>
                                    <h2 class="text-white mb-0"><?php echo $stats['total_claims']; ?></h2>
                                </div>
                                <i class="bi bi-clipboard-check text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-warning">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Pending Actions</h6>
                                    <h2 class="text-white mb-0"><?php echo $stats['pending_items'] + $stats['pending_claims']; ?></h2>
                                    <small class="text-white-50">
                                        <?php echo $stats['pending_items']; ?> items + <?php echo $stats['pending_claims']; ?> claims
                                    </small>
                                </div>
                                <i class="bi bi-clock text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Additional Stats Cards -->
            <div class="row g-3 mb-4">
                <div class="col-xl-4 col-md-6">
                    <div class="card stat-card text-bg-danger">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Lost Items</h6>
                                    <h2 class="text-white mb-0"><?php echo $stats['lost_items']; ?></h2>
                                </div>
                                <i class="bi bi-search text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-4 col-md-6">
                    <div class="card stat-card text-bg-success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Found Items</h6>
                                    <h2 class="text-white mb-0"><?php echo $stats['found_items']; ?></h2>
                                </div>
                                <i class="bi bi-check-circle text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-4 col-md-6">
                    <div class="card stat-card text-bg-secondary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Items Returned</h6>
                                    <h2 class="text-white mb-0"><?php echo $stats['returned_items']; ?></h2>
                                </div>
                                <i class="bi bi-arrow-return-left text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts Row 1 -->
            <div class="row g-3 mb-4">
                <!-- Items by Category -->
                <div class="col-lg-6">
                    <div class="card chart-card">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Items by Category</h5>
                            <span class="badge bg-primary"><?php echo $categories_query->num_rows; ?> categories</span>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="categoryChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Items by Status -->
                <div class="col-lg-6">
                    <div class="card chart-card">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Items by Status</h5>
                            <span class="badge bg-primary"><?php echo $status_query->num_rows; ?> statuses</span>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="statusChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts Row 2 -->
            <div class="row g-3 mb-4">
                <!-- Monthly Trends -->
                <div class="col-lg-8">
                    <div class="card chart-card">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Monthly Trends (<?php echo date('Y'); ?>)</h5>
                            <span class="badge bg-primary"><?php echo $monthly_trends_query->num_rows; ?> months</span>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="monthlyTrendsChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Claims Distribution -->
                <div class="col-lg-4">
                    <div class="card chart-card">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Claims Distribution</h5>
                            <span class="badge bg-primary"><?php echo $claims_status_query->num_rows; ?> statuses</span>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="claimsChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts Row 3 -->
            <div class="row g-3 mb-4">
                <!-- Top Categories Breakdown -->
                <div class="col-lg-6">
                    <div class="card chart-card">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Top Categories Breakdown</h5>
                            <span class="badge bg-primary">Lost vs Found</span>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="categoriesBreakdownChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- User Activity -->
                <div class="col-lg-6">
                    <div class="card chart-card">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Top Users by Activity</h5>
                            <span class="badge bg-primary">Top 10</span>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="userActivityChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Links Section -->
            <div class="row g-3">
                <!-- System Overview -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header bg-white">
                            <h5 class="card-title mb-0">System Overview</h5>
                        </div>
                        <div class="card-body">
                            <div class="row text-center">
                                <div class="col-6 mb-3">
                                    <div class="border-end">
                                        <h3 class="text-danger"><?php echo $stats['lost_items']; ?></h3>
                                        <small class="text-muted">Lost Items</small>
                                    </div>
                                </div>
                                <div class="col-6 mb-3">
                                    <h3 class="text-success"><?php echo $stats['found_items']; ?></h3>
                                    <small class="text-muted">Found Items</small>
                                </div>
                            </div>
                            <div class="row text-center">
                                <div class="col-6">
                                    <div class="border-end">
                                        <h3 class="text-info"><?php echo $stats['claimed_items']; ?></h3>
                                        <small class="text-muted">Claimed</small>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <h3 class="text-secondary"><?php echo $stats['returned_items']; ?></h3>
                                    <small class="text-muted">Returned</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Management -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header bg-white">
                            <h5 class="card-title mb-0">Quick Management</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <a href="claims.php?status=pending" class="btn btn-info">
                                    <i class="bi bi-clipboard-check me-2"></i>Process Pending Claims
                                    <span class="badge bg-dark ms-2"><?php echo $stats['pending_claims']; ?></span>
                                </a>
                                <a href="users.php" class="btn btn-success">
                                    <i class="bi bi-people me-2"></i>Manage Users
                                </a>
                                <a href="reported_items.php" class="btn btn-danger">
                                    <i class="bi bi-flag me-2"></i>Review Reports
                                </a>
                            </div>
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
        // Initialize Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Items by Category Chart
            const categoryCtx = document.getElementById('categoryChart').getContext('2d');
            new Chart(categoryCtx, {
                type: 'bar',
                data: {
                    labels: [<?php 
                        $categories_query->data_seek(0);
                        while($cat = $categories_query->fetch_assoc()) {
                            echo "'" . addslashes($cat['category_name']) . "',";
                        }
                    ?>],
                    datasets: [{
                        label: 'Items',
                        data: [<?php 
                            $categories_query->data_seek(0);
                            while($cat = $categories_query->fetch_assoc()) {
                                echo $cat['item_count'] . ",";
                            }
                        ?>],
                        backgroundColor: 'rgba(54, 162, 235, 0.8)',
                        borderColor: 'rgba(54, 162, 235, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    },
                    plugins: {
                        legend: {
                            labels: {
                                font: {
                                    size: window.innerWidth < 576 ? 10 : 12
                                }
                            }
                        }
                    }
                }
            });

            // Items by Status Chart
            const statusCtx = document.getElementById('statusChart').getContext('2d');
            new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: [<?php 
                        $status_query->data_seek(0);
                        while($status = $status_query->fetch_assoc()) {
                            echo "'" . ucfirst($status['status']) . "',";
                        }
                    ?>],
                    datasets: [{
                        data: [<?php 
                            $status_query->data_seek(0);
                            while($status = $status_query->fetch_assoc()) {
                                echo $status['count'] . ",";
                            }
                        ?>],
                        backgroundColor: [
                            '#ffc107', // pending - yellow
                            '#198754', // approved - green
                            '#dc3545', // rejected - red
                            '#0dcaf0', // claimed - info
                            '#6c757d'  // returned - secondary
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: window.innerWidth < 768 ? 'bottom' : 'right',
                            labels: {
                                font: {
                                    size: window.innerWidth < 576 ? 10 : 12
                                }
                            }
                        }
                    }
                }
            });

            // Monthly Trends Chart
            const trendsCtx = document.getElementById('monthlyTrendsChart').getContext('2d');
            new Chart(trendsCtx, {
                type: 'line',
                data: {
                    labels: [<?php 
                        $monthly_trends_query->data_seek(0);
                        while($trend = $monthly_trends_query->fetch_assoc()) {
                            echo "'" . date('M', strtotime($trend['month'] . '-01')) . "',";
                        }
                    ?>],
                    datasets: [{
                        label: 'Lost Items',
                        data: [<?php 
                            $monthly_trends_query->data_seek(0);
                            while($trend = $monthly_trends_query->fetch_assoc()) {
                                echo $trend['lost_count'] . ",";
                            }
                        ?>],
                        borderColor: '#dc3545',
                        backgroundColor: 'rgba(220, 53, 69, 0.1)',
                        tension: 0.4,
                        fill: true
                    }, {
                        label: 'Found Items',
                        data: [<?php 
                            $monthly_trends_query->data_seek(0);
                            while($trend = $monthly_trends_query->fetch_assoc()) {
                                echo $trend['found_count'] . ",";
                            }
                        ?>],
                        borderColor: '#198754',
                        backgroundColor: 'rgba(25, 135, 84, 0.1)',
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    },
                    plugins: {
                        legend: {
                            labels: {
                                font: {
                                    size: window.innerWidth < 576 ? 10 : 12
                                }
                            }
                        }
                    }
                }
            });

            // Claims Distribution Chart
            const claimsCtx = document.getElementById('claimsChart').getContext('2d');
            new Chart(claimsCtx, {
                type: 'pie',
                data: {
                    labels: [<?php 
                        $claims_status_query->data_seek(0);
                        while($claim = $claims_status_query->fetch_assoc()) {
                            echo "'" . ucfirst($claim['status']) . "',";
                        }
                    ?>],
                    datasets: [{
                        data: [<?php 
                            $claims_status_query->data_seek(0);
                            while($claim = $claims_status_query->fetch_assoc()) {
                                echo $claim['count'] . ",";
                            }
                        ?>],
                        backgroundColor: [
                            '#ffc107', // pending
                            '#198754', // approved
                            '#dc3545'  // rejected
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: window.innerWidth < 768 ? 'bottom' : 'right',
                            labels: {
                                font: {
                                    size: window.innerWidth < 576 ? 10 : 12
                                }
                            }
                        }
                    }
                }
            });

            // Categories Breakdown Chart
            const categoriesBreakdownCtx = document.getElementById('categoriesBreakdownChart').getContext('2d');
            new Chart(categoriesBreakdownCtx, {
                type: 'bar',
                data: {
                    labels: [<?php 
                        $top_categories_query->data_seek(0);
                        while($cat = $top_categories_query->fetch_assoc()) {
                            echo "'" . addslashes($cat['category_name']) . "',";
                        }
                    ?>],
                    datasets: [{
                        label: 'Lost Items',
                        data: [<?php 
                            $top_categories_query->data_seek(0);
                            while($cat = $top_categories_query->fetch_assoc()) {
                                echo $cat['lost_count'] . ",";
                            }
                        ?>],
                        backgroundColor: 'rgba(220, 53, 69, 0.8)',
                        borderColor: 'rgba(220, 53, 69, 1)',
                        borderWidth: 1
                    }, {
                        label: 'Found Items',
                        data: [<?php 
                            $top_categories_query->data_seek(0);
                            while($cat = $top_categories_query->fetch_assoc()) {
                                echo $cat['found_count'] . ",";
                            }
                        ?>],
                        backgroundColor: 'rgba(25, 135, 84, 0.8)',
                        borderColor: 'rgba(25, 135, 84, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            stacked: true,
                        },
                        y: {
                            stacked: true,
                            beginAtZero: true
                        }
                    },
                    plugins: {
                        legend: {
                            labels: {
                                font: {
                                    size: window.innerWidth < 576 ? 10 : 12
                                }
                            }
                        }
                    }
                }
            });

            // User Activity Chart
            const userActivityCtx = document.getElementById('userActivityChart').getContext('2d');
            new Chart(userActivityCtx, {
                type: 'bar',
                data: {
                    labels: [<?php 
                        $user_activity_query->data_seek(0);
                        while($user = $user_activity_query->fetch_assoc()) {
                            echo "'" . addslashes($user['first_name'] . ' ' . $user['last_name']) . "',";
                        }
                    ?>],
                    datasets: [{
                        label: 'Items Posted',
                        data: [<?php 
                            $user_activity_query->data_seek(0);
                            while($user = $user_activity_query->fetch_assoc()) {
                                echo $user['items_posted'] . ",";
                            }
                        ?>],
                        backgroundColor: 'rgba(54, 162, 235, 0.8)',
                        borderColor: 'rgba(54, 162, 235, 1)',
                        borderWidth: 1
                    }, {
                        label: 'Claims Made',
                        data: [<?php 
                            $user_activity_query->data_seek(0);
                            while($user = $user_activity_query->fetch_assoc()) {
                                echo $user['claims_made'] . ",";
                            }
                        ?>],
                        backgroundColor: 'rgba(255, 159, 64, 0.8)',
                        borderColor: 'rgba(255, 159, 64, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    },
                    plugins: {
                        legend: {
                            labels: {
                                font: {
                                    size: window.innerWidth < 576 ? 10 : 12
                                }
                            }
                        }
                    }
                }
            });
        });

        // Filter Functions
        function applyDateFilter() {
            const startDate = document.getElementById('startDate').value;
            const endDate = document.getElementById('endDate').value;
            
            if (startDate && endDate) {
                window.location.href = `charts.php?start_date=${startDate}&end_date=${endDate}`;
            }
        }

        function resetDateFilter() {
            window.location.href = 'charts.php';
        }

        function exportReports() {
            Swal.fire({
                title: 'Export Report',
                text: 'This feature will generate a comprehensive PDF report of all analytics.',
                icon: 'info',
                showCancelButton: true,
                confirmButtonText: 'Generate PDF',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Simulate PDF generation
                    Swal.fire({
                        title: 'Report Generated!',
                        text: 'Your analytics report has been prepared for download.',
                        icon: 'success',
                        timer: 2000,
                        showConfirmButton: false
                    });
                }
            });
        }

        // Sidebar functionality (same as admin dashboard)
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
                
                // Refresh charts on resize
                setTimeout(() => {
                    window.dispatchEvent(new Event('resize'));
                }, 100);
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