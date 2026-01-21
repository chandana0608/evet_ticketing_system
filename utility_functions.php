<?php
require_once 'config.php';

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function set_flash($type, $message) {
    $_SESSION['flash'] = [
        'type' => (string)$type,
        'message' => (string)$message,
    ];
}

function consume_flash() {
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

// Database connection
function get_db_connection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    return $conn;
}

// Check if user is logged in
function check_login() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
}

// Check if user is admin
function check_admin() {
    check_login();
    if ($_SESSION['role'] !== 'admin') {
        die("Access denied. Admin privileges required.");
    }
}

// Check if user is customer
function check_customer() {
    check_login();
    if ($_SESSION['role'] !== 'customer') {
        die("Access denied. Customer account required.");
    }
}

// Sanitize input to prevent XSS
function clean_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Format currency
function format_currency($amount) {
    return '$' . number_format($amount, 2);
}

// Format date
function format_date($date) {
    return date('F j, Y', strtotime($date));
}

// Format time
function format_time($time) {
    return date('g:i A', strtotime($time));
}

// Check if hold is expired
function is_hold_expired($expiry_time) {
    return strtotime($expiry_time) < time();
}

// Clean expired holds (call this periodically)
function clean_expired_holds() {
    $conn = get_db_connection();
    
    // Get expired holds
    $sql = "SELECT seat_id FROM holds WHERE expiry_time < NOW()";
    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        // Free the seats
        $conn->query("UPDATE seats SET status = 'available' 
                      WHERE seat_id IN (SELECT seat_id FROM holds WHERE expiry_time < NOW())");
        
        // Delete expired holds
        $conn->query("DELETE FROM holds WHERE expiry_time < NOW()");
    }
    
    $conn->close();
}

function row_label_from_index($index) {
    // 1 -> A, 26 -> Z, 27 -> AA, etc.
    $index = (int)$index;
    if ($index <= 0) {
        return '';
    }

    $label = '';
    while ($index > 0) {
        $index--; // Make it 0-based
        $label = chr(65 + ($index % 26)) . $label;
        $index = intdiv($index, 26);
    }

    return $label;
}

function generate_seats_for_event($conn, $event_id, $total_seats, $seats_per_row = 10, $vip_rows = 3, $vip_price = 150.00, $regular_price = 75.00) {
    $event_id = (int)$event_id;
    $total_seats = (int)$total_seats;
    $seats_per_row = max(1, (int)$seats_per_row);
    $vip_rows = max(0, (int)$vip_rows);

    if ($event_id <= 0 || $total_seats <= 0) {
        throw new Exception('Invalid event or venue seating capacity');
    }

    $stmt = $conn->prepare(
        "INSERT INTO seats (event_id, seat_number, row_letter, seat_type, price, status) VALUES (?, ?, ?, ?, ?, 'available')"
    );
    if (!$stmt) {
        throw new Exception('Failed to prepare seat insert');
    }

    $inserted = 0;
    $row_index = 1;

    while ($inserted < $total_seats) {
        $row_label = row_label_from_index($row_index);
        for ($seat_num = 1; $seat_num <= $seats_per_row && $inserted < $total_seats; $seat_num++) {
            $is_vip = ($row_index <= $vip_rows);
            $seat_type = $is_vip ? 'vip' : 'regular';
            $price = $is_vip ? (float)$vip_price : (float)$regular_price;
            $seat_number = (string)$seat_num;

            $stmt->bind_param('isssd', $event_id, $seat_number, $row_label, $seat_type, $price);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new Exception('Failed inserting seats: ' . $conn->error);
            }
            $inserted++;
        }
        $row_index++;
    }

    $stmt->close();
}
?>