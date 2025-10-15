<?php
require_once '../config/session_check.php';
if (!isAdmin() && !isStudent()) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Create upload directory if it doesn't exist
$uploadDir = '../uploads/items/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0755, true); // Use 0755 for better security
}

// Check if file was uploaded properly
if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded or upload error']);
    exit();
}

$file = $_FILES['image'];

// Security: Validate MIME type
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

$allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
if (!in_array($mimeType, $allowedMimeTypes)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid file type. Only images are allowed.']);
    exit();
}

// Validate file size (2MB max)
if ($file['size'] > 2 * 1024 * 1024) {
    http_response_code(400);
    echo json_encode(['error' => 'File too large. Maximum size is 2MB.']);
    exit();
}

// Get and validate extension
$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
if (!in_array($extension, $allowedExtensions)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid file extension.']);
    exit();
}

// Generate secure filename
$filename = uniqid() . '_' . time() . '.' . $extension;
$filepath = $uploadDir . $filename;

// Prevent any path traversal
if (strpos($filename, '..') !== false || strpos($filename, '/') !== false) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid filename']);
    exit();
}

// Move uploaded file
if (move_uploaded_file($file['tmp_name'], $filepath)) {
    // Additional security: check if the file is actually an image
    if (@getimagesize($filepath)) {
        echo json_encode(['path' => 'uploads/items/' . $filename]);
    } else {
        // Not a valid image, delete it
        unlink($filepath);
        http_response_code(400);
        echo json_encode(['error' => 'Uploaded file is not a valid image']);
    }
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to upload file']);
}
?>