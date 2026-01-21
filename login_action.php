<?php
require_once 'config.php';
require_once 'utility_functions.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = clean_input($_POST['username']);
    $password = $_POST['password'];
    
    $conn = get_db_connection();
    
    // Prepare statement to prevent SQL injection
    $stmt = $conn->prepare("SELECT user_id, username, password_hash, role, full_name, email FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        
        // Verify password
        if (password_verify($password, $user['password_hash'])) {
            // Regenerate session ID on login to prevent session fixation
            // and avoid PRIMARY KEY collisions in the `sessions` table.
            session_regenerate_id(true);

            // Set session variables
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            
            // Insert session record
            $session_id = session_id();
            $stmt2 = $conn->prepare(
                "INSERT INTO sessions (session_id, user_id, login_time, last_activity)
                 VALUES (?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    user_id = VALUES(user_id),
                    login_time = NOW(),
                    last_activity = NOW()"
            );
            $stmt2->bind_param("si", $session_id, $user['user_id']);
            $stmt2->execute();
            $stmt2->close();
            
            // Clean expired holds on login
            clean_expired_holds();
            
            // Redirect based on role
            if ($user['role'] === 'admin') {
                header("Location: admin_dashboard.php");
            } else {
                header("Location: customer_dashboard.php");
            }
            exit();
        } else {
            // Invalid password
            header("Location: login.php?error=invalid");
            exit();
        }
    } else {
        // User not found
        header("Location: login.php?error=invalid");
        exit();
    }
    
    $stmt->close();
    $conn->close();
} else {
    // Direct access not allowed
    header("Location: login.php");
    exit();
}
?>