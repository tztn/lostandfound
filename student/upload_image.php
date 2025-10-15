<?php
require_once '../config/session_check.php';
if (!isStudent()) {
    header('HTTP/1.1 403 Forbidden'); exit();
}
require_once '../config/dbconn.php';

$user_id = $_SESSION['user_id'];
$uploadDirBase = __DIR__ . '/../uploads/found_items/';
$userDir = $uploadDirBase . $user_id . '/';

// create folder if not exists
if (!is_dir($userDir)) {
    mkdir($userDir, 0755, true);
}

// allow CORS for local requests if needed (careful with production)
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // For delete requests Dropzone will post action=delete
    if (!empty($_POST['action']) && $_POST['action'] === 'delete' && !empty($_POST['filename'])) {
        $fname = basename($_POST['filename']);
        $filePath = $userDir . $fname;
        if (file_exists($filePath)) {
            unlink($filePath);
            echo json_encode(['status'=>'success']);
            exit();
        } else {
            echo json_encode(['status'=>'error','message'=>'File not found']);
            exit();
        }
    }

    // Normal upload
    if (empty($_FILES['file'])) {
        echo json_encode(['status'=>'error','message'=>'No file uploaded']);
        exit();
    }

    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['status'=>'error','message'=>'Upload error code: '.$file['error']]);
        exit();
    }

    // Validate mimetype (basic)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (strpos($mime, 'image/') !== 0) {
        echo json_encode(['status'=>'error','message'=>'Only images allowed']);
        exit();
    }

    // Generate safe filename
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $safeName = uniqid('img_') . '.' . $ext;
    $dst = $userDir . $safeName;

    if (move_uploaded_file($file['tmp_name'], $dst)) {
        // Optionally create thumbnail here
        echo json_encode(['status'=>'success','filename'=>$safeName]);
        exit();
    } else {
        echo json_encode(['status'=>'error','message'=>'Failed to move uploaded file']);
        exit();
    }
}

echo json_encode(['status'=>'error','message'=>'Invalid request']);
exit();
