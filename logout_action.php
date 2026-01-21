<?php
require_once 'config.php';
require_once 'utility_functions.php';

// Delete session from database
if (isset($_SESSION['user_id'])) {
    $conn = get_db_connection();
    $session_id = session_id();
    
    $stmt = $conn->prepare("DELETE FROM sessions WHERE session_id = ?");
    $stmt->bind_param("s", $session_id);
    $stmt->execute();
    $stmt->close();
    $conn->close();
}

// Destroy session
session_destroy();

// Re-start session just to store one-time flash message
session_start();
set_flash('success', 'You have been logged out successfully.');

// Redirect to login
header("Location: login.php");
exit();
?>