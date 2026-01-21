<?php
require_once 'config.php';
require_once 'utility_functions.php';

check_customer();
clean_expired_holds();

$conn = get_db_connection();

// Get all upcoming events with seating info
$sql = "SELECT * FROM event_seating_view WHERE event_date >= CURDATE() ORDER BY event_date, event_time";
$events_result = $conn->query($sql);

// Get customer's active holds
$customer_id = $_SESSION['user_id'];
$holds_sql = "SELECT h.hold_id, h.expiry_time, s.seat_number, s.row_letter, s.price, 
              e.event_id, e.event_name, e.event_date, e.event_time
              FROM holds h
              JOIN seats s ON h.seat_id = s.seat_id
              JOIN events e ON s.event_id = e.event_id
              WHERE h.customer_id = ? AND h.expiry_time > NOW()
              ORDER BY h.expiry_time";
$stmt = $conn->prepare($holds_sql);
$stmt->bind_param("i", $customer_id);
$stmt->execute();
$holds_result = $stmt->get_result();

// Get customer's orders
$orders_sql = "SELECT o.order_id, o.order_date, o.total_amount, o.payment_status,
               e.event_name, e.event_date, e.event_time,
               COUNT(oi.order_item_id) as ticket_count
               FROM orders o
               JOIN order_items oi ON o.order_id = oi.order_id
               JOIN seats s ON oi.seat_id = s.seat_id
               JOIN events e ON s.event_id = e.event_id
               WHERE o.customer_id = ?
               GROUP BY o.order_id
               ORDER BY o.order_date DESC
               LIMIT 10";
$stmt2 = $conn->prepare($orders_sql);
$stmt2->bind_param("i", $customer_id);
$stmt2->execute();
$orders_result = $stmt2->get_result();

$message = '';
$message_type = '';
if (isset($_GET['msg'])) {
    $message = (string)$_GET['msg'];
    $message_type = isset($_GET['type']) ? (string)$_GET['type'] : 'info';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <div class="navbar">
        <h1>Customer Dashboard</h1>
        <div class="user-info">
            <a href="#events">Events</a>
            <span><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
            <a href="logout_action.php">Logout</a>
        </div>
    </div>

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard - Event Ticketing</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f7fa;
        }
        
        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .navbar h1 {
            font-size: 24px;
        }
        
        .navbar .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .navbar a {
            color: white;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 5px;
            transition: background 0.3s;
        }
        
        .navbar a:hover {
            background: rgba(255,255,255,0.2);
        }
        
        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .welcome {
            background: white;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .welcome h2 {
            color: #333;
            margin-bottom: 10px;
        }
        
        .welcome p {
            color: #666;
        }
        
        .section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .section h3 {
            color: #667eea;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .event-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .event-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 20px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .event-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .event-card h4 {
            color: #333;
            margin-bottom: 10px;
            font-size: 18px;
        }
        
        .event-info {
            color: #666;
            font-size: 14px;
            margin-bottom: 15px;
        }
        
        .event-info p {
            margin-bottom: 5px;
        }
        
        .seat-info {
            display: flex;
            justify-content: space-between;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 13px;
        }
        
        .seat-info span {
            color: #555;
        }
        
        .available {
color: #28a745;
font-weight: bold;
}
    .btn {
        display: inline-block;
        padding: 10px 20px;
        background: #667eea;
        color: white;
        text-decoration: none;
        border-radius: 5px;
        text-align: center;
        transition: background 0.3s;
    }
    
    .btn:hover {
        background: #5568d3;
    }
    
    .btn-full {
        width: 100%;
    }
    
    table {
        width: 100%;
        border-collapse: collapse;
    }
    
    th, td {
        padding: 12px;
        text-align: left;
        border-bottom: 1px solid #e0e0e0;
    }
    
    th {
        background: #f8f9fa;
        color: #333;
        font-weight: 600;
    }
    
    .status-badge {
        padding: 4px 12px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: 600;
    }
    
    .status-completed {
        background: #d4edda;
        color: #155724;
    }
    
    .status-pending {
        background: #fff3cd;
        color: #856404;
    }
    
    .timer {
        color: #dc3545;
        font-weight: bold;
        font-size: 12px;
    }
    
    .no-data {
        text-align: center;
        padding: 40px;
        color: #999;
    }
</style>
<div class="container">
    <?php if ($message !== ''): ?>
        <div class="error" style="<?php echo ($message_type === 'success') ? 'background:#efe;color:#155724;border-color:#cfc;' : ''; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>
    <div class="welcome">
        <h2>Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>! 👋</h2>
        <p>Browse upcoming events and book your tickets</p>
    </div>
    
    <?php if ($holds_result->num_rows > 0): ?>
    <div class="section">
        <h3>⏰ Your Active Holds (Complete Purchase Soon!)</h3>
        <table>
            <thead>
                <tr>
                    <th>Event</th>
                    <th>Seat</th>
                    <th>Price</th>
                    <th>Expires In</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($hold = $holds_result->fetch_assoc()): 
                    $expiry = strtotime($hold['expiry_time']);
                    $now = time();
                    $minutes_left = floor(($expiry - $now) / 60);
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($hold['event_name']); ?></td>
                    <td>Row <?php echo $hold['row_letter']; ?>, Seat <?php echo $hold['seat_number']; ?></td>
                    <td><?php echo format_currency($hold['price']); ?></td>
                    <td class="timer"><?php echo $minutes_left; ?> minutes</td>
                    <td><a href="checkout.php?event_id=<?php echo (int)$hold['event_id']; ?>" class="btn">Complete Purchase</a></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    
    <div class="section" id="events">
        <h3>🎉 Upcoming Events</h3>
        <?php if ($events_result->num_rows > 0): ?>
        <div class="event-grid">
            <?php while ($event = $events_result->fetch_assoc()): ?>
            <div class="event-card">
                <h4><?php echo htmlspecialchars($event['event_name']); ?></h4>
                <div class="event-info">
                    <p>📍 <?php echo htmlspecialchars($event['venue_name']); ?></p>
                    <p>📅 <?php echo format_date($event['event_date']); ?></p>
                    <p>🕐 <?php echo format_time($event['event_time']); ?></p>
                </div>
                <div class="seat-info">
                    <span>Total Seats: <?php echo $event['total_seats']; ?></span>
                    <span class="available">Available: <?php echo $event['available_seats']; ?></span>
                </div>
                <a href="seatmap.php?event_id=<?php echo $event['event_id']; ?>" class="btn btn-full">
                    View Seats & Book
                </a>
            </div>
            <?php endwhile; ?>
        </div>
        <?php else: ?>
        <div class="no-data">No upcoming events available</div>
        <?php endif; ?>
    </div>
    
    <div class="section">
        <h3>🎫 My Orders</h3>
        <?php if ($orders_result->num_rows > 0): ?>
        <table>
            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Event</th>
                    <th>Tickets</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($order = $orders_result->fetch_assoc()): ?>
                <tr>
                    <td>#<?php echo $order['order_id']; ?></td>
                    <td><?php echo htmlspecialchars($order['event_name']); ?></td>
                    <td><?php echo $order['ticket_count']; ?> ticket(s)</td>
                    <td><?php echo format_currency($order['total_amount']); ?></td>
                    <td>
                        <span class="status-badge status-<?php echo $order['payment_status']; ?>">
                            <?php echo ucfirst($order['payment_status']); ?>
                        </span>
                    </td>
                    <td><?php echo date('M j, Y', strtotime($order['order_date'])); ?></td>
                    <td>
                        <?php if ($order['payment_status'] === 'completed'): ?>
                            <a class="btn" href="cancel_order.php?order_id=<?php echo (int)$order['order_id']; ?>" style="background:#b42318;">Cancel</a>
                        <?php else: ?>
                            <span style="color:#999;">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php else: ?>
        <div class="no-data">No orders yet. Book your first event!</div>
        <?php endif; ?>
    </div>
</div>