<?php
require_once '../config/dbconn.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require '../vendor/autoload.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $error = '';
    $success = '';

    if (!empty($email)) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                // Generate reset token + expiry
                $token = bin2hex(random_bytes(32)); 
                $expiry = date("Y-m-d H:i:s", strtotime('+1 hour'));

                $clear = $conn->prepare("UPDATE users SET reset_token = NULL, reset_expiry = NULL WHERE email = ?");
                $clear->bind_param("s", $email);
                $clear->execute();
                // Set new token
                $update = $conn->prepare("UPDATE users SET reset_token = ?, reset_expiry = ? WHERE email = ?");
                $update->bind_param("sss", $token, $expiry, $email);
                
                if ($update->execute()) {
                    // Use absolute URL for reset link
                    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'];
                    $resetLink = "$protocol://$host/lost_and_found_system/auth/reset_password.php?token=$token";

                    // Send reset email
                    $mail = new PHPMailer(true);
                    try {
                        $mail->isSMTP();
                        $mail->Host       = 'smtp.gmail.com';
                        $mail->SMTPAuth   = true;
                        $mail->Username   = 'agoilotristanray@gmail.com';
                        $mail->Password   = 'nijtowztqfrrxvrn';
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port       = 587;

                        $mail->setFrom('agoilotristanray@gmail.com', 'NCST Lost & Found');
                        $mail->addAddress($email);

                        $mail->isHTML(true);
                        $mail->Subject = 'Password Reset Request';
                        $mail->Body    = "
                            <h3>NCST Lost & Found - Password Reset</h3>
                            <p>Click the link below to reset your password:</p>
                            <a href='$resetLink' style='padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 5px;'>Reset Password</a>
                            <p>Or copy this link: $resetLink</p>
                            <p><strong>This link will expire in 1 hour.</strong></p>
                            <p>If you didn't request this, please ignore this email.</p>
                        ";

                        $mail->send();
                        $success = "Password reset link has been sent to your email.";
                    } catch (Exception $e) {
                        error_log("Mail Error: " . $e->getMessage());
                        $error = "Email could not be sent. Please try again later.";
                    }
                } else {
                    $error = "Database error. Please try again.";
                }
            } else {
                $success = "If the email exists in our system, a reset link has been sent.";
            }
        }
    } else {
        $error = "Please enter your email address.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password | NCST Lost & Found</title>
<link rel="stylesheet" href="../node_modules/bootstrap/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="../node_modules/bootstrap-icons/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="../node_modules/sweetalert2/dist/sweetalert2.min.css">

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
    <h2>Forgot Password</h2>
    <p>We'll help you reset access to your account.</p>
</div>

<div class="card text-center">
    <img src="../assets/image/ncstlogo.jpg" alt="NCST Logo" class="logo">
    <h4>Reset Your Password</h4>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger mt-3"><?php echo $error; ?></div>
    <?php elseif (!empty($success)): ?>
        <div class="alert alert-success mt-3"><?php echo $success; ?></div>
    <?php endif; ?>

    <form method="POST" class="text-start mt-3">
        <div class="mb-3">
            <label class="form-label">Enter your registered email</label>
            <input type="email" class="form-control" name="email" placeholder="you@example.com" required>
        </div>
        <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-envelope"></i> Send Reset Link
        </button>
    </form>

    <p class="text-center mt-3">
        <a href="../index.php" class="text-decoration-none">Back to Login</a>
    </p>
</div>

<script src="../node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>
<script src="../node_modules/sweetalert2/dist/sweetalert2.all.min.js"></script>

</body>
</html>
