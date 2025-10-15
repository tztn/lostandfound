<?php
require_once '../config/dbconn.php';

$error = '';
$success = '';
$email = '';
$valid_token = false;

// Check for a valid token
if (isset($_GET['token']) && !empty($_GET['token'])) {
    $token = trim($_GET['token']);
    
    if (ctype_xdigit($token) && strlen($token) === 64) {
        $stmt = $conn->prepare("SELECT email, reset_expiry FROM users WHERE reset_token = ?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $current_time = date("Y-m-d H:i:s");
            
            if ($user['reset_expiry'] > $current_time) {
                $email = $user['email'];
                $valid_token = true;
            } else {
                $error = "Reset link has expired. Please request a new one.";
            }
        } else {
            $error = "Invalid reset link. Please request a new one.";
        }
    } else {
        $error = "Invalid token format.";
    }
} else {
    $error = "Invalid request. Missing reset token.";
}

//  Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token) {
    $password = trim($_POST['password']);
    $confirm = trim($_POST['confirm_password']);

    if (empty($password) || empty($confirm)) {
        $error = "Please fill out both fields.";
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } else {
        // Hash and update password
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        $update = $conn->prepare("
            UPDATE users 
            SET password_hash = ?, reset_token = NULL, reset_expiry = NULL 
            WHERE email = ? AND reset_token = ?
        ");
        $update->bind_param("sss", $hashed, $email, $token);
        
        if ($update->execute() && $update->affected_rows > 0) {
            $success = "Password has been reset successfully!";
            $valid_token = false; 
        } else {
            $error = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password | NCST Lost & Found</title>
<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.min.css">
<style>
    body {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-direction: column;
        background: linear-gradient(135deg, #007bff, #6610f2);
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        padding: 1rem;
    }
    .welcome {
        color: #fff;
        text-align: center;
        margin-bottom: 2rem;
    }
    .card {
        border-radius: 1rem;
        padding: 2rem;
        max-width: 420px;
        width: 100%;
        background: #fff;
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }
    .logo {
        width: 100px;
        display: block;
        margin: 0 auto 1rem auto;
    }
    @media (max-width: 576px) {
        .card {
            max-width: 340px;
            padding: 1.25rem;
        }
        .logo {
            width: 80px;
        }
    }
</style>
</head>
<body>

<div class="welcome">
    <h2>Reset Your Password</h2>
    <p>Enter a new password to regain access to your account.</p>
</div>

<div class="card text-center">
    <img src="../assets/image/ncstlogo.jpg" alt="NCST Logo" class="logo">
    <h4>Create New Password</h4>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger mt-3">
            <?php echo $error; ?>
            <?php if (strpos($error, 'expired') !== false || strpos($error, 'Invalid') !== false): ?>
                <br><a href="forgot_password.php" class="btn btn-warning btn-sm mt-2">Request New Reset Link</a>
            <?php endif; ?>
        </div>
    <?php elseif (!empty($success)): ?>
        <div class="alert alert-success mt-3">
            <?php echo $success; ?><br>
            <a href="../index.php" class="btn btn-primary mt-2">Go to Login</a>
        </div>
    <?php endif; ?>

    <?php if ($valid_token && empty($success)): ?>
    <form method="POST" class="text-start mt-3">
        <div class="mb-3">
            <label class="form-label">New Password</label>
            <div class="input-group">
                <input type="password" name="password" class="form-control" placeholder="Enter new password" required minlength="6">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
            </div>
            <small class="form-text text-muted">Minimum 6 characters</small>
        </div>

        <div class="mb-3">
            <label class="form-label">Confirm Password</label>
            <div class="input-group">
                <input type="password" name="confirm_password" class="form-control" placeholder="Re-enter password" required minlength="6">
                <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
            </div>
        </div>

        <button type="submit" class="btn btn-success w-100">
            <i class="bi bi-check-circle"></i> Reset Password
        </button>
    </form>
    <?php endif; ?>

    <p class="text-center mt-3">
        <a href="../index.php" class="text-decoration-none">Back to Login</a>
    </p>
</div>

<script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>