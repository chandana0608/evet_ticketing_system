<?php
require_once 'config.php';
require_once 'utility_functions.php';

check_admin();
clean_expired_holds();

$conn = get_db_connection();

$message = '';
$message_type = '';
if (isset($_GET['msg'])) {
    $message = (string)$_GET['msg'];
    $message_type = isset($_GET['type']) ? (string)$_GET['type'] : 'info';
}

$events_sql = "
    SELECT v.event_id, v.event_name, v.event_date, v.event_time, v.venue_name,
           v.total_seats, v.available_seats, v.held_seats, v.sold_seats
    FROM event_seating_view v
    ORDER BY v.event_date, v.event_time
";
$events_result = $conn->query($events_sql);

?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Event Ticketing</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f7fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .navbar h1 { font-size: 22px; }
        .navbar .user-info { display: flex; align-items: center; gap: 16px; }
        .navbar a { color: white; text-decoration: none; padding: 8px 14px; border-radius: 6px; transition: background 0.3s; }
        .navbar a:hover { background: rgba(255,255,255,0.2); }
        .container { max-width: 1200px; margin: 30px auto; padding: 0 20px; }
        .section { background: white; padding: 25px; border-radius: 10px; margin-bottom: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .section-header { display:flex; align-items:center; justify-content:space-between; gap: 12px; margin-bottom: 18px; }
        .section h2 { color: #333; }
        .btn { display:inline-block; padding: 10px 16px; border-radius: 8px; text-decoration:none; font-weight: 600; }
        .btn-primary { background: #667eea; color: white; }
        .btn-primary:hover { background: #5568d3; }
        .btn-secondary { background: #f0f2ff; color: #3f51b5; }
        .btn-danger { background: #ffecec; color: #b42318; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0; vertical-align: top; }
        th { background: #f8f9fa; color: #333; font-weight: 600; }
        .badge { display:inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .b-available { background:#e9f8ef; color:#137333; }
        .b-held { background:#fff3cd; color:#856404; }
        .b-sold { background:#fde7e9; color:#b42318; }
        .flash { padding: 12px 14px; border-radius: 10px; margin-bottom: 18px; border: 1px solid #e0e0e0; background:#f8f9fa; color:#333; }
        .flash.success { background:#e9f8ef; border-color:#c8efd7; color:#137333; }
        .flash.error { background:#fde7e9; border-color:#f6c9cf; color:#b42318; }
        .actions { display:flex; flex-wrap:wrap; gap: 8px; }
    </style>
</head>
<body>
    <div class="navbar">
        <h1>Admin Dashboard</h1>
        <div class="user-info">
            <span><?php echo h($_SESSION['full_name']); ?></span>
            <a href="logout_action.php">Logout</a>
        </div>
    </div>

    <div class="container">
        <?php if ($message !== ''): ?>
            <div class="flash <?php echo h($message_type); ?>"><?php echo h($message); ?></div>
        <?php endif; ?>

        <div class="section">
            <div class="section-header">
                <h2>Events</h2>
                <a class="btn btn-primary" href="admin_event_form.php">+ Add Event</a>
            </div>

            <?php if ($events_result && $events_result->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Date/Time</th>
                            <th>Venue</th>
                            <th>Seats</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $events_result->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700; color:#333; margin-bottom:4px;"><?php echo h($row['event_name']); ?></div>
                                    <div style="color:#666; font-size:13px;">Event ID: <?php echo (int)$row['event_id']; ?></div>
                                </td>
                                <td>
                                    <div style="color:#333; font-weight:600;"><?php echo h($row['event_date']); ?></div>
                                    <div style="color:#666; font-size:13px;"><?php echo h($row['event_time']); ?></div>
                                </td>
                                <td>
                                    <div style="font-weight:600; color:#333;"><?php echo h($row['venue_name']); ?></div>
                                </td>
                                <td>
                                    <span class="badge b-available">Available: <?php echo (int)$row['available_seats']; ?></span>
                                    <span class="badge b-held">Held: <?php echo (int)$row['held_seats']; ?></span>
                                    <span class="badge b-sold">Sold: <?php echo (int)$row['sold_seats']; ?></span>
                                    <div style="margin-top:6px; color:#666; font-size:13px;">Total: <?php echo (int)$row['total_seats']; ?></div>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a class="btn btn-secondary" href="admin_event_seats.php?event_id=<?php echo (int)$row['event_id']; ?>">View Seats</a>
                                        <a class="btn btn-secondary" href="admin_event_form.php?event_id=<?php echo (int)$row['event_id']; ?>">Edit</a>
                                        <a class="btn btn-danger" href="admin_event_delete.php?event_id=<?php echo (int)$row['event_id']; ?>">Delete</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="color:#777; padding: 18px 0;">No events found. Click “Add Event” to create one.</div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>

<?php
$conn->close();
?>
