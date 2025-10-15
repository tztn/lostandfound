<?php
require_once '../config/session_check.php';
require_once '../config/dbconn.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isAdmin()) {
    header('Location: ../index.php');
    exit();
}

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['user_id'])) {
        $user_id = $_POST['user_id'];
        $action = $_POST['action'];
        
        try {
            if ($action === 'delete') {
                $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
                $message = "User deleted successfully";
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = $message;
                }
                $stmt->close();
            } elseif ($action === 'make_admin') {
                $stmt = $conn->prepare("UPDATE users SET user_role = 'admin' WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
                $message = "User promoted to admin successfully";
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = $message;
                }
                $stmt->close();
            } elseif ($action === 'make_student') {
                $stmt = $conn->prepare("UPDATE users SET user_role = 'student' WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
                $message = "User changed to student role successfully";
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = $message;
                }
                $stmt->close();
            }
        } catch (Exception $e) {
            $_SESSION['error'] = "Error processing request: " . $e->getMessage();
        }
        
        header("Location: users.php");
        exit();
    }
}

// Get all users with filters
$role_filter = $_GET['role'] ?? 'all';
$search = $_GET['search'] ?? '';

$query = "SELECT user_id, first_name, last_name, email, user_role, student_number, course, contact_number, created_at 
          FROM users WHERE 1=1";

$params = [];
$types = "";

if ($role_filter !== 'all') {
    $query .= " AND user_role = ?";
    $params[] = $role_filter;
    $types .= "s";
}

if (!empty($search)) {
    $query .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR student_number LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ssss";
}

$query .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users_result = $stmt->get_result();

// Get counts for filters
$counts_query = $conn->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN user_role = 'student' THEN 1 ELSE 0 END) as students,
        SUM(CASE WHEN user_role = 'admin' THEN 1 ELSE 0 END) as admins
    FROM users
");
$counts = $counts_query->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="../css/admin/admin_dashboard.css">
    <style>
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e3f2fd;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: #1976d2;
        }
        
        .action-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 0.25rem;
        }
        
        .filter-card {
            background: #fff;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        /* DataTables customization */
        .dataTables_wrapper .dataTables_length,
        .dataTables_wrapper .dataTables_filter,
        .dataTables_wrapper .dataTables_info,
        .dataTables_wrapper .dataTables_paginate {
            padding: 1rem;
        }
        
        .dataTables_wrapper .dataTables_filter input {
            border-radius: 0.5rem;
            border: 1px solid #dee2e6;
            padding: 0.375rem 0.75rem;
        }
        
        .dataTables_wrapper .dataTables_length select {
            border-radius: 0.5rem;
            border: 1px solid #dee2e6;
            padding: 0.375rem 2rem 0.375rem 0.75rem;
        }
        
        .dataTables_wrapper .dataTables_paginate .paginate_button {
            border-radius: 0.5rem !important;
            margin: 0 0.25rem;
        }
        
        table.dataTable thead th, table.dataTable thead td {
            border-bottom: 1px solid #dee2e6;
            font-weight: 600;
        }
        
        table.dataTable tbody tr {
            transition: background-color 0.15s ease;
        }
        
        table.dataTable tbody tr:hover {
            background-color: rgba(0, 0, 0, 0.03) !important;
        }
        
        @media (max-width: 768px) {
            .action-buttons {
                flex-direction: column;
            }
            
            .dataTables_wrapper .dataTables_length,
            .dataTables_wrapper .dataTables_filter {
                text-align: left !important;
                margin-bottom: 0.5rem;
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
                    <h2 class="mb-2">Manage Users</h2>
                    <p class="text-muted">View and manage all system users.</p>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row g-3 mb-4">
                <div class="col-xl-4 col-md-6">
                    <div class="card stat-card text-bg-primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Total Users</h6>
                                    <h2 class="text-white mb-0"><?php echo $counts['total']; ?></h2>
                                </div>
                                <i class="bi bi-people text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-4 col-md-6">
                    <div class="card stat-card text-bg-success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Students</h6>
                                    <h2 class="text-white mb-0"><?php echo $counts['students']; ?></h2>
                                </div>
                                <i class="bi bi-person text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-4 col-md-6">
                    <div class="card stat-card text-bg-warning">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Admins</h6>
                                    <h2 class="text-white mb-0"><?php echo $counts['admins']; ?></h2>
                                </div>
                                <i class="bi bi-shield-check text-white"></i>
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
                            <button class="card quick-action-card text-decoration-none w-100 border-0 bg-transparent" onclick="refreshTable()">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-primary text-white mx-auto mb-2">
                                        <i class="bi bi-arrow-clockwise"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Refresh</h6>
                                    <small class="text-muted">Reload users list</small>
                                </div>
                            </button>
                        </div>
                        <div class="col-md-3 col-6">
                            <button class="card quick-action-card text-decoration-none w-100 border-0 bg-transparent" onclick="clearFilters()">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-success text-white mx-auto mb-2">
                                        <i class="bi bi-filter-circle"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Clear Filters</h6>
                                    <small class="text-muted">Reset all filters</small>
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
                        <div class="col-md-3 col-6">
                            <button class="card quick-action-card text-decoration-none w-100 border-0 bg-transparent" onclick="exportUsers()">
                                <div class="card-body text-center p-3">
                                    <div class="action-icon bg-warning text-white mx-auto mb-2">
                                        <i class="bi bi-download"></i>
                                    </div>
                                    <h6 class="card-title mb-1">Export</h6>
                                    <small class="text-muted">Export users data</small>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="card filter-card">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Role Filter</label>
                        <select class="form-select" id="roleFilter" onchange="updateFilters()">
                            <option value="all" <?php echo $role_filter === 'all' ? 'selected' : ''; ?>>All Roles</option>
                            <option value="student" <?php echo $role_filter === 'student' ? 'selected' : ''; ?>>Student</option>
                            <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Search Users</label>
                        <div class="input-group">
                            <input type="text" class="form-control" placeholder="Search by name, email, or student number..." 
                                   id="searchInput" value="<?php echo htmlspecialchars($search); ?>"
                                   onkeypress="if(event.key === 'Enter') updateFilters()">
                            <button class="btn btn-outline-primary" type="button" onclick="updateFilters()">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Users Table -->
            <div class="card">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">All Users</h5>
                    <span class="badge bg-primary" id="userCount"><?php echo $users_result->num_rows; ?> users</span>
                </div>
                <div class="card-body">
                    <?php if ($users_result->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table id="usersTable" class="table table-hover w-100">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Joined</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($user = $users_result->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="user-avatar me-3">
                                                    <?php echo strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong>
                                                    <br>
                                                    <small class="text-muted">ID: <?php echo $user['user_id']; ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $user['user_role'] == 'admin' ? 'warning' : 'success'; ?>">
                                                <?php echo ucfirst($user['user_role'] ?? 'student'); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#viewUserModal" 
                                                        onclick="viewUser(<?php echo htmlspecialchars(json_encode($user)); ?>)">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                
                                                <?php if (($user['user_role'] ?? 'student') == 'student'): ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                                    <input type="hidden" name="action" value="make_admin">
                                                    <button type="submit" class="btn btn-outline-warning btn-sm" onclick="return confirmAction('make admin')">
                                                        <i class="bi bi-shield-plus"></i>
                                                    </button>
                                                </form>
                                                <?php else: ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                                    <input type="hidden" name="action" value="make_student">
                                                    <button type="submit" class="btn btn-outline-info btn-sm" onclick="return confirmAction('make student')">
                                                        <i class="bi bi-person"></i>
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                                
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirmAction('delete')">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-people display-1 text-muted"></i>
                            <h4 class="text-muted mt-3">No users found</h4>
                            <p class="text-muted">Try adjusting your filters or search terms.</p>
                            <button class="btn btn-primary" onclick="clearFilters()">
                                <i class="bi bi-arrow-clockwise me-2"></i>Clear Filters
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- View User Modal -->
    <div class="modal fade" id="viewUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="userName">User Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="userDetails">
                    <!-- Details will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        let usersTable;
        
        $(document).ready(function() {
            // Initialize DataTable
            if ($('#usersTable').length) {
                usersTable = $('#usersTable').DataTable({
                    "pageLength": 10,
                    "lengthMenu": [10, 25, 50, 100],
                    "language": {
                        "search": "Search users:",
                        "lengthMenu": "Show _MENU_ users",
                        "info": "Showing _START_ to _END_ of _TOTAL_ users",
                        "infoEmpty": "No users available",
                        "infoFiltered": "(filtered from _MAX_ total users)",
                        "paginate": {
                            "first": "First",
                            "last": "Last",
                            "next": "Next",
                            "previous": "Previous"
                        }
                    },
                    "columnDefs": [
                        { "orderable": false, "targets": 4 } // Disable sorting for Actions column
                    ],
                    "drawCallback": function(settings) {
                        // Update user count badge
                        const api = this.api();
                        const count = api.rows().count();
                        $('#userCount').text(count + ' users');
                    }
                });
            }

            // Sidebar functionality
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

            // SweetAlert notifications
            <?php if (isset($_SESSION['success'])): ?>
                Swal.fire({
                    icon: 'success',
                    title: 'Success',
                    text: '<?php echo $_SESSION['success']; ?>',
                    timer: 3000,
                    showConfirmButton: false
                });
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: '<?php echo $_SESSION['error']; ?>',
                    confirmButtonText: 'OK'
                });
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
        });

        function updateFilters() {
            const role = document.getElementById('roleFilter').value;
            const search = document.getElementById('searchInput').value;
            
            const params = new URLSearchParams();
            if (role !== 'all') params.append('role', role);
            if (search) params.append('search', search);
            
            window.location.href = 'users.php?' + params.toString();
        }

        function clearFilters() {
            window.location.href = 'users.php';
        }

        function refreshTable() {
            if (usersTable) {
                usersTable.ajax.reload();
            } else {
                window.location.reload();
            }
        }

        function viewUser(user) {
            document.getElementById('userName').textContent = user.first_name + ' ' + user.last_name;
            
            const details = `
                <div class="row">
                    <div class="col-md-6">
                        <strong>User ID:</strong>
                        <p>${user.user_id}</p>
                    </div>
                    <div class="col-md-6">
                        <strong>Email:</strong>
                        <p>${user.email}</p>
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-md-6">
                        <strong>Student Number:</strong>
                        <p>${user.student_number || 'N/A'}</p>
                    </div>
                    <div class="col-md-6">
                        <strong>Course:</strong>
                        <p>${user.course || 'N/A'}</p>
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-md-6">
                        <strong>Contact Number:</strong>
                        <p>${user.contact_number || 'N/A'}</p>
                    </div>
                    <div class="col-md-6">
                        <strong>Role:</strong>
                        <span class="badge bg-${(user.user_role || 'student') === 'admin' ? 'warning' : 'success'}">
                            ${(user.user_role || 'student').charAt(0).toUpperCase() + (user.user_role || 'student').slice(1)}
                        </span>
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-12">
                        <strong>Member Since:</strong>
                        <p>${new Date(user.created_at).toLocaleDateString('en-US', { 
                            year: 'numeric', 
                            month: 'long', 
                            day: 'numeric' 
                        })}</p>
                    </div>
                </div>
            `;
            
            document.getElementById('userDetails').innerHTML = details;
        }

        function confirmAction(action) {
            return confirm(`Are you sure you want to ${action} this user?`);
        }

        function exportUsers() {
            Swal.fire({
                title: 'Export Users',
                text: 'This feature will be available soon!',
                icon: 'info',
                confirmButtonText: 'OK'
            });
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>