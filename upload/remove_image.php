<?php
require_once '../config/session_check.php';
if (!isAdmin() && !isStudent()) {
    http_response_code(403);
    exit();
}

if (isset($_POST['path'])) {
    $filepath = '../' . $_POST['path'];
    if (file_exists($filepath)) {
        unlink($filepath);
    }
}
echo json_encode(['success' => true]);
?>