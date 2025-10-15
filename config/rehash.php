<?php
require_once "dbconn.php"; 

$email = "admin@ncst.edu.ph";  
$newPlainPassword = "admin123"; 

$hashedPassword = password_hash($newPlainPassword, PASSWORD_DEFAULT);

$stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
$stmt->bind_param("ss", $hashedPassword, $email);

if ($stmt->execute()) {
    echo "Password rehashed successfully for $email";
} else {
    echo "Error: " . $conn->error;
}