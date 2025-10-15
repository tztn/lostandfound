<?php
require_once '../config/session_check.php';
require_once '../config/dbconn.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isAdmin()) {
    header('Location: ../index.php');
    exit();
}

// Handle claim actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['claim_id'])) {
        $claim_id = intval($_POST['claim_id']);
        $action = $_POST['action'];
        $admin_notes = isset($_POST['admin_notes']) ? trim($_POST['admin_notes']) : '';
        
        try {
            // Validate claim exists
            $check_stmt = $conn->prepare("SELECT claim_id, item_id FROM claims WHERE claim_id = ?");
            $check_stmt->bind_param("i", $claim_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                $_SESSION['error'] = "Claim not found.";
                header("Location: claims.php");
                exit();
            }
            
            $claim_data = $check_result->fetch_assoc();
            $check_stmt->close();
            
            if ($action === 'approve') {
                // Start transaction for atomic operations
                $conn->begin_transaction();
                
                try {
                    // Update claim status
                    $stmt = $conn->prepare("UPDATE claims SET status = 'approved', admin_notes = ?, processed_at = NOW() WHERE claim_id = ?");
                    $stmt->bind_param("si", $admin_notes, $claim_id);
                    $stmt->execute();
                    $stmt->close();
                    
                    // Update item status to claimed
                    $update_item = $conn->prepare("UPDATE items SET status = 'claimed' WHERE item_id = ?");
                    $update_item->bind_param("i", $claim_data['item_id']);
                    $update_item->execute();
                    $update_item->close();
                    
                    // Reject all other pending claims for the same item
                    $reject_others = $conn->prepare("UPDATE claims SET status = 'rejected', admin_notes = 'Claim approved for another user', processed_at = NOW() WHERE item_id = ? AND claim_id != ? AND status = 'pending'");
                    $reject_others->bind_param("ii", $claim_data['item_id'], $claim_id);
                    $reject_others->execute();
                    $reject_others->close();
                    
                    $conn->commit();
                    $_SESSION['success'] = "Claim approved successfully and other claims for this item were rejected.";
                    
                } catch (Exception $e) {
                    $conn->rollback();
                    throw $e;
                }
                
            } elseif ($action === 'reject') {
                $stmt = $conn->prepare("UPDATE claims SET status = 'rejected', admin_notes = ?, processed_at = NOW() WHERE claim_id = ?");
                $stmt->bind_param("si", $admin_notes, $claim_id);
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = "Claim rejected successfully.";
                }
                $stmt->close();
                
            } elseif ($action === 'delete') {
                // Get claim evidence images before deletion
                $evidence_stmt = $conn->prepare("SELECT image_path FROM claim_evidence WHERE claim_id = ?");
                $evidence_stmt->bind_param("i", $claim_id);
                $evidence_stmt->execute();
                $evidence_result = $evidence_stmt->get_result();
                $evidence_images = [];
                while ($row = $evidence_result->fetch_assoc()) {
                    $evidence_images[] = $row['image_path'];
                }
                $evidence_stmt->close();
                
                // Delete claim evidence first
                $delete_evidence = $conn->prepare("DELETE FROM claim_evidence WHERE claim_id = ?");
                $delete_evidence->bind_param("i", $claim_id);
                $delete_evidence->execute();
                $delete_evidence->close();
                
                // Delete the claim
                $stmt = $conn->prepare("DELETE FROM claims WHERE claim_id = ?");
                $stmt->bind_param("i", $claim_id);
                
                if ($stmt->execute()) {
                    // Delete evidence images from server
                    foreach ($evidence_images as $image_path) {
                        if (file_exists("../" . $image_path)) {
                            unlink("../" . $image_path);
                        }
                    }
                    $_SESSION['success'] = "Claim deleted successfully.";
                }
                $stmt->close();
            }
            
        } catch (Exception $e) {
            $_SESSION['error'] = "Error processing request: " . $e->getMessage();
        }
        
        header("Location: claims.php");
        exit();
    }
}

// Get all claims for DataTables
$query = "SELECT 
                 cl.*, i.title, i.description, i.item_type, i.status as item_status, i.location,
                 c.category_name, 
                 claimant.first_name as claimant_first, claimant.last_name as claimant_last, 
                 claimant.email as claimant_email, claimant.student_number as claimant_student_no,
                 owner.first_name as owner_first, owner.last_name as owner_last, owner.email as owner_email
          FROM claims cl 
          LEFT JOIN items i ON cl.item_id = i.item_id 
          LEFT JOIN categories c ON i.category_id = c.category_id 
          LEFT JOIN users claimant ON cl.claimant_id = claimant.user_id 
          LEFT JOIN users owner ON i.user_id = owner.user_id 
          ORDER BY cl.claimed_at DESC";

$claims_result = $conn->query($query);

// Get counts for filters
$counts_query = $conn->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
    FROM claims
");
$counts = $counts_query->fetch_assoc();

// Get item images function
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

// Get claim evidence function
function getClaimEvidence($conn, $claim_id) {
    $stmt = $conn->prepare("SELECT image_path FROM claim_evidence WHERE claim_id = ? ORDER BY uploaded_at ASC");
    $stmt->bind_param("i", $claim_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $evidence = [];
    while ($row = $result->fetch_assoc()) {
        $evidence[] = $row['image_path'];
    }
    $stmt->close();
    return $evidence;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Claims | NCST Lost & Found</title>
    <link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="../css/admin/claims.css">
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
                    <h2 class="mb-2">Manage Claims</h2>
                    <p class="text-muted">Review and process item claims.</p>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Total Claims</h6>
                                    <h2 class="text-white mb-0"><?php echo $counts['total']; ?></h2>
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
                                    <h6 class="card-title text-white-50 mb-2">Pending</h6>
                                    <h2 class="text-white mb-0"><?php echo $counts['pending']; ?></h2>
                                </div>
                                <i class="bi bi-clock text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Approved</h6>
                                    <h2 class="text-white mb-0"><?php echo $counts['approved']; ?></h2>
                                </div>
                                <i class="bi bi-check-circle text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6">
                    <div class="card stat-card text-bg-danger">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="card-title text-white-50 mb-2">Rejected</h6>
                                    <h2 class="text-white mb-0"><?php echo $counts['rejected']; ?></h2>
                                </div>
                                <i class="bi bi-x-circle text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Claims Table -->
            <div class="card">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">All Claims</h5>
                    <span class="badge bg-primary"><?php echo $counts['total']; ?> total claims</span>
                </div>
                <div class="card-body">
                    <?php if ($claims_result->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table id="claimsTable" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Claimant Name</th>
                                        <th>Item Owner</th>
                                        <th>Category</th>
                                        <th>Claimed</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($claim = $claims_result->fetch_assoc()): 
                                        $itemImages = getItemImages($conn, $claim['item_id']);
                                        $evidenceImages = getClaimEvidence($conn, $claim['claim_id']);
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <?php if (!empty($itemImages)): ?>
                                                    <img src="../<?php echo htmlspecialchars($itemImages[0]); ?>" 
                                                         alt="Item image" class="item-image me-3">
                                                <?php else: ?>
                                                    <div class="item-image bg-light d-flex align-items-center justify-content-center me-3">
                                                        <i class="bi bi-image text-muted"></i>
                                                    </div>
                                                <?php endif; ?>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($claim['title']); ?></strong>
                                                    <br>
                                                    <small class="text-muted">
                                                        <?php echo ucfirst($claim['item_type']); ?> • 
                                                        <?php echo htmlspecialchars($claim['category_name']); ?>
                                                    </small>
                                                    <?php if ($claim['location']): ?>
                                                        <br>
                                                        <small class="text-muted">
                                                            <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($claim['location']); ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($claim['claimant_first'] . ' ' . $claim['claimant_last']); ?></strong>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo htmlspecialchars($claim['claimant_student_no'] ?? 'N/A'); ?>
                                            </small>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo htmlspecialchars($claim['claimant_email']); ?>
                                            </small>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($claim['owner_first'] . ' ' . $claim['owner_last']); ?></strong>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo htmlspecialchars($claim['owner_email']); ?>
                                            </small>
                                        </td>
                                        <td><?php echo htmlspecialchars($claim['category_name']); ?></td>
                                        <td>
                                            <?php echo date('M j, Y', strtotime($claim['claimed_at'])); ?>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo date('g:i A', strtotime($claim['claimed_at'])); ?>
                                            </small>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $claim['status'] == 'pending' ? 'warning' : 
                                                     ($claim['status'] == 'approved' ? 'success' : 'danger'); 
                                            ?>">
                                                <?php echo ucfirst($claim['status']); ?>
                                            </span>
                                            <?php if ($claim['item_status'] == 'claimed' && $claim['status'] == 'approved'): ?>
                                                <br>
                                                <small class="text-success">Item Claimed</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#viewClaimModal" 
                                                        onclick="viewClaim(<?php echo htmlspecialchars(json_encode($claim)); ?>, <?php echo htmlspecialchars(json_encode($itemImages)); ?>, <?php echo htmlspecialchars(json_encode($evidenceImages)); ?>)">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                
                                                <?php if ($claim['status'] == 'pending'): ?>
                                                <button class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#approveClaimModal" 
                                                        onclick="setClaimAction(<?php echo $claim['claim_id']; ?>, 'approve')">
                                                    <i class="bi bi-check"></i>
                                                </button>
                                                <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectClaimModal" 
                                                        onclick="setClaimAction(<?php echo $claim['claim_id']; ?>, 'reject')">
                                                    <i class="bi bi-x"></i>
                                                </button>
                                                <?php endif; ?>
                                                
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this claim? This action cannot be undone.')">
                                                    <input type="hidden" name="claim_id" value="<?php echo $claim['claim_id']; ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <button type="submit" class="btn btn-outline-dark btn-sm">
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
                            <i class="bi bi-clipboard-check display-1 text-muted"></i>
                            <h4 class="text-muted mt-3">No claims found</h4>
                            <p class="text-muted">There are no claims to display at this time.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- View Claim Modal -->
    <div class="modal fade" id="viewClaimModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Claim Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="claimDetails">
                    <!-- Details will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <!-- Approve Claim Modal -->
    <div class="modal fade" id="approveClaimModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Approve Claim</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="claim_id" id="approveClaimId">
                        <input type="hidden" name="action" value="approve">
                        <div class="mb-3">
                            <label class="form-label">Admin Notes (Optional)</label>
                            <textarea class="form-control" name="admin_notes" rows="3" placeholder="Add any notes about this approval..."></textarea>
                        </div>
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle me-2"></i>
                            Approving this claim will automatically reject all other pending claims for the same item.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">Approve Claim</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Reject Claim Modal -->
    <div class="modal fade" id="rejectClaimModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reject Claim</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="claim_id" id="rejectClaimId">
                        <input type="hidden" name="action" value="reject">
                        <div class="mb-3">
                            <label class="form-label">Reason for Rejection</label>
                            <textarea class="form-control" name="admin_notes" rows="3" placeholder="Please provide a reason for rejecting this claim..." required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Reject Claim</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="../node_modules/jquery/dist/jquery.min.js"></script>
    <script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function() {
            // Initialize DataTable
            $('#claimsTable').DataTable({
                "pageLength": 10,
                "order": [[4, 'desc']], // Sort by claimed date by default
                "language": {
                    "search": "Search claims:",
                    "lengthMenu": "Show _MENU_ claims per page",
                    "info": "Showing _START_ to _END_ of _TOTAL_ claims",
                    "infoEmpty": "No claims available",
                    "infoFiltered": "(filtered from _MAX_ total claims)",
                    "paginate": {
                        "first": "First",
                        "last": "Last",
                        "next": "Next",
                        "previous": "Previous"
                    }
                },
                "columnDefs": [
                    { "orderable": false, "targets": [0, 6] }, // Disable sorting on item and actions columns
                    { "searchable": false, "targets": [4, 5, 6] } // Disable search on date, status, and actions columns
                ]
            });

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

            <?php if (isset($_SESSION['success'])): ?>
                Swal.fire({
                    icon: 'success',
                    title: 'Success',
                    text: '<?php echo $_SESSION['success']; ?>',
                    timer: 3000
                });
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: '<?php echo $_SESSION['error']; ?>'
                });
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
        });

        function setClaimAction(claimId, action) {
            if (action === 'approve') {
                document.getElementById('approveClaimId').value = claimId;
            } else if (action === 'reject') {
                document.getElementById('rejectClaimId').value = claimId;
            }
        }

        function viewClaim(claim, itemImages, evidenceImages) {
            const details = `
                <div class="row">
                    <div class="col-md-6">
                        <strong>Item Information:</strong>
                        <div class="card mt-2">
                            <div class="card-body">
                                <h6>${claim.title}</h6>
                                <p class="mb-1"><strong>Type:</strong> ${claim.item_type.charAt(0).toUpperCase() + claim.item_type.slice(1)}</p>
                                <p class="mb-1"><strong>Category:</strong> ${claim.category_name}</p>
                                <p class="mb-1"><strong>Item Status:</strong> <span class="badge bg-secondary">${claim.item_status}</span></p>
                                ${claim.location ? `<p class="mb-1"><strong>Location:</strong> ${claim.location}</p>` : ''}
                                ${claim.description ? `<p class="mb-0"><strong>Description:</strong> ${claim.description}</p>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <strong>Claim Information:</strong>
                        <div class="card mt-2">
                            <div class="card-body">
                                <p class="mb-1"><strong>Status:</strong> <span class="badge bg-${claim.status === 'pending' ? 'warning' : claim.status === 'approved' ? 'success' : 'danger'}">${claim.status.charAt(0).toUpperCase() + claim.status.slice(1)}</span></p>
                                <p class="mb-1"><strong>Claimed:</strong> ${new Date(claim.claimed_at).toLocaleString()}</p>
                                ${claim.processed_at ? `<p class="mb-1"><strong>Processed:</strong> ${new Date(claim.processed_at).toLocaleString()}</p>` : ''}
                                ${claim.admin_notes ? `<p class="mb-0"><strong>Admin Notes:</strong> ${claim.admin_notes}</p>` : ''}
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="row mt-3">
                    <div class="col-md-6">
                        <strong>Claimant:</strong>
                        <div class="card mt-2">
                            <div class="card-body">
                                <p class="mb-1"><strong>Name:</strong> ${claim.claimant_first} ${claim.claimant_last}</p>
                                <p class="mb-1"><strong>Email:</strong> ${claim.claimant_email}</p>
                                ${claim.claimant_student_no ? `<p class="mb-0"><strong>Student No:</strong> ${claim.claimant_student_no}</p>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <strong>Item Owner:</strong>
                        <div class="card mt-2">
                            <div class="card-body">
                                <p class="mb-1"><strong>Name:</strong> ${claim.owner_first} ${claim.owner_last}</p>
                                <p class="mb-0"><strong>Email:</strong> ${claim.owner_email}</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                ${itemImages && itemImages.length > 0 ? `
                <div class="row mt-3">
                    <div class="col-12">
                        <strong>Item Images:</strong>
                        <div class="evidence-images mt-2">
                            ${itemImages.map((image, index) => `
                                <img src="../${image}" alt="Item image ${index + 1}" onclick="showImageModal('../${image}')">
                            `).join('')}
                        </div>
                    </div>
                </div>
                ` : ''}
                
                ${evidenceImages && evidenceImages.length > 0 ? `
                <div class="row mt-3">
                    <div class="col-12">
                        <strong>Evidence Images:</strong>
                        <div class="evidence-images mt-2">
                            ${evidenceImages.map((image, index) => `
                                <img src="../${image}" alt="Evidence image ${index + 1}" onclick="showImageModal('../${image}')">
                            `).join('')}
                        </div>
                    </div>
                </div>
                ` : ''}
                
                <div class="row mt-3">
                    <div class="col-12">
                        <strong>Proof of Ownership:</strong>
                        <div class="proof-content mt-2">
                            ${claim.proof_of_ownership || 'No proof provided'}
                        </div>
                    </div>
                </div>
            `;
            
            document.getElementById('claimDetails').innerHTML = details;
        }

        function showImageModal(imageSrc) {
            Swal.fire({
                imageUrl: imageSrc,
                imageAlt: 'Evidence Image',
                showCloseButton: true,
                showConfirmButton: false,
                width: '80%'
            });
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>