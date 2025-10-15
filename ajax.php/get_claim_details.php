<?php
require_once '../config/session_check.php';
require_once '../config/dbconn.php';

if (!isStudent()) {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['status' => 'error', 'message' => 'Access denied']);
    exit();
}

$user_id = $_SESSION['user_id'];

if (isset($_GET['claim_id'])) {
    $claim_id = intval($_GET['claim_id']);
    
    // Get claim details with evidence images
    $stmt = $conn->prepare("
        SELECT c.*, i.title, i.description, i.item_type, i.status as item_status
        FROM claims c 
        JOIN items i ON c.item_id = i.item_id 
        WHERE c.claim_id = ? AND c.claimant_id = ?
    ");
    $stmt->bind_param("ii", $claim_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Claim not found']);
        exit();
    }
    
    $claim = $result->fetch_assoc();
    $stmt->close();
    
    // Get evidence images
    $evidence_stmt = $conn->prepare("SELECT image_path FROM claim_evidence WHERE claim_id = ? ORDER BY uploaded_at ASC");
    $evidence_stmt->bind_param("i", $claim_id);
    $evidence_stmt->execute();
    $evidence_result = $evidence_stmt->get_result();
    $evidence_images = [];
    while ($row = $evidence_result->fetch_assoc()) {
        $evidence_images[] = $row['image_path'];
    }
    $evidence_stmt->close();
    
    $claim['evidence_images'] = $evidence_images;
    
    echo json_encode(['status' => 'success', 'claim' => $claim]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Claim ID not provided']);
}

$conn->close();
?>