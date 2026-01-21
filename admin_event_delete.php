<?php
require_once 'config.php';
require_once 'utility_functions.php';

check_admin();
clean_expired_holds();

$conn = get_db_connection();

$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
if ($event_id <= 0) {
    $conn->close();
    header('Location: admin_dashboard.php?type=error&msg=' . urlencode('Missing event id'));
    exit();
}

// Load event
$stmt = $conn->prepare("SELECT e.event_id, e.event_name, e.event_date, e.event_time, v.venue_name
                        FROM events e JOIN venues v ON e.venue_id = v.venue_id
                        WHERE e.event_id = ?");
$stmt->bind_param('i', $event_id);
$stmt->execute();
$res = $stmt->get_result();
$event = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$event) {
    $conn->close();
    header('Location: admin_dashboard.php?type=error&msg=' . urlencode('Event not found'));
    exit();
}

// Block deletion if there are any order_items for this event (seats are referenced)
$has_orders = false;
$stmt = $conn->prepare(
    "SELECT 1
     FROM order_items oi
     JOIN seats s ON oi.seat_id = s.seat_id
     WHERE s.event_id = ?
     LIMIT 1"
);
$stmt->bind_param('i', $event_id);
$stmt->execute();
$stmt->store_result();
$has_orders = $stmt->num_rows > 0;
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($has_orders) {
        $conn->close();
        header('Location: admin_dashboard.php?type=error&msg=' . urlencode('Cannot delete: this event has orders/tickets sold'));
        exit();
    }

    // Safe to delete. Seats will cascade-delete; holds will cascade-delete.
    $stmt = $conn->prepare("DELETE FROM events WHERE event_id = ?");
    $stmt->bind_param('i', $event_id);
    $ok = $stmt->execute();
    $stmt->close();
    $conn->close();

    if ($ok) {
        header('Location: admin_dashboard.php?type=success&msg=' . urlencode('Event deleted'));
    } else {
        header('Location: admin_dashboard.php?type=error&msg=' . urlencode('Failed to delete event'));
    }
    exit();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Event - Admin</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f7fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .navbar a { color: white; text-decoration: none; padding: 8px 14px; border-radius: 6px; transition: background 0.3s; }
        .navbar a:hover { background: rgba(255,255,255,0.2); }
        .container { max-width: 900px; margin: 30px auto; padding: 0 20px; }
        .card { background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        h1 { font-size: 20px; color: #333; margin-bottom: 10px; }
        .warning { background:#fff3cd; color:#856404; border:1px solid #ffeeba; padding: 12px 14px; border-radius: 10px; margin: 16px 0; }
        .danger { background:#fde7e9; color:#b42318; border:1px solid #f6c9cf; padding: 12px 14px; border-radius: 10px; margin: 16px 0; }
        .btnbar { display:flex; gap: 10px; margin-top: 16px; }
        .btn { display:inline-block; padding: 10px 16px; border-radius: 8px; text-decoration:none; font-weight: 700; border:none; cursor:pointer; }
        .btn-danger { background:#b42318; color:white; }
        .btn-secondary { background:#f0f2ff; color:#3f51b5; }
        .btn-danger.disabled { opacity:0.5; cursor:not-allowed; }
    </style>
</head>
<body>
    <div class="navbar">
        <div>Delete Event</div>
        <div><a href="admin_dashboard.php">Back</a></div>
    </div>

    <div class="container">
        <div class="card">
            <h1>Delete: <?php echo h($event['event_name']); ?></h1>
            <div style="color:#666; margin-top:6px;">
                <?php echo h($event['event_date']); ?> <?php echo h($event['event_time']); ?> • <?php echo h($event['venue_name']); ?>
            </div>

            <?php if ($has_orders): ?>
                <div class="danger">
                    This event has orders/tickets sold. Deleting it would break order history, so deletion is blocked.
                </div>
            <?php else: ?>
                <div class="warning">
                    This will delete the event and all its seats/holds. This action cannot be undone.
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="btnbar">
                    <button class="btn btn-danger <?php echo $has_orders ? 'disabled' : ''; ?>" type="submit" <?php echo $has_orders ? 'disabled' : ''; ?>>Delete Event</button>
                    <a class="btn btn-secondary" href="admin_dashboard.php">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
