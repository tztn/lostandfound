<?php
require_once '../config/dbconn.php';

// Check if a token is provided
if (!isset($_GET['token']) || empty($_GET['token'])) {
    echo "<h2 style='color:red;text-align:center;'>No verification token provided.</h2>";
    exit;
}

$token = $_GET['token'];

// Use prepared statements to find matching user
$stmt = $conn->prepare("SELECT user_id FROM users WHERE verification_token = ? AND is_verified = 0");
$stmt->bind_param("s", $token);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();

    // Update user to verified
    $update = $conn->prepare("UPDATE users SET is_verified = 1, verification_token = NULL WHERE user_id = ?");
    $update->bind_param("i", $user['user_id']);
    $update->execute();

    // Success message
    echo "
    <div style='
        display:flex;
        align-items:center;
        justify-content:center;
        height:100vh;
        background:linear-gradient(135deg, #007bff, #6610f2);
        font-family:Segoe UI, sans-serif;
        color:#fff;
        text-align:center;
        flex-direction:column;
    '>
        <h2 style='margin-bottom:1rem;'> Your account has been verified!</h2>
        <p>You can now <a href='../index.php' style='color:#fff;text-decoration:underline;font-weight:bold;'>login here</a>.</p>
    </div>";
} else {
    echo "
    <div style='
        display:flex;
        align-items:center;
        justify-content:center;
        height:100vh;
        background:linear-gradient(135deg, #6c757d, #343a40);
        font-family:Segoe UI, sans-serif;
        color:#fff;
        text-align:center;
        flex-direction:column;
    '>
        <h2 style='margin-bottom:1rem;'> Invalid or expired token.</h2>
        <p>If you already verified your account, <a href='../index.php' style='color:#fff;text-decoration:underline;'>login here</a>.</p>
    </div>";
}
?>
