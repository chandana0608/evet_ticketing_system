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

// Event header
$stmt = $conn->prepare(
    "SELECT e.event_id, e.event_name, e.event_description, e.event_date, e.event_time,
            v.venue_name, v.total_seats
     FROM events e
     JOIN venues v ON e.venue_id = v.venue_id
     WHERE e.event_id = ?"
);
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

// Seat summary
$summary = ['total' => 0, 'available' => 0, 'held' => 0, 'sold' => 0];
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available,
        SUM(CASE WHEN status = 'held' THEN 1 ELSE 0 END) AS held,
        SUM(CASE WHEN status = 'sold' THEN 1 ELSE 0 END) AS sold
     FROM seats
     WHERE event_id = ?"
);
$stmt->bind_param('i', $event_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res) {
    $summary = $res->fetch_assoc();
}
$stmt->close();

// Seats list (for grid)
$seats = [];
$stmt = $conn->prepare(
    "SELECT seat_id, row_letter, seat_number, seat_type, price, status
     FROM seats
     WHERE event_id = ?
     ORDER BY LENGTH(row_letter), row_letter, CAST(seat_number AS UNSIGNED)"
);
$stmt->bind_param('i', $event_id);
$stmt->execute();
$res = $stmt->get_result();
while ($res && ($s = $res->fetch_assoc())) {
    $seats[] = $s;
}
$stmt->close();

// Held seats with customer info
$held_rows = [];
$stmt = $conn->prepare(
    "SELECT h.hold_id, h.expiry_time,
            u.user_id, u.username, u.full_name,
            s.seat_id, s.row_letter, s.seat_number, s.price
     FROM holds h
     JOIN users u ON h.customer_id = u.user_id
     JOIN seats s ON h.seat_id = s.seat_id
     WHERE s.event_id = ? AND h.expiry_time > NOW()
     ORDER BY h.expiry_time"
);
$stmt->bind_param('i', $event_id);
$stmt->execute();
$res = $stmt->get_result();
while ($res && ($r = $res->fetch_assoc())) {
    $held_rows[] = $r;
}
$stmt->close();

// Sold seats with order + customer info
$sold_rows = [];
$stmt = $conn->prepare(
    "SELECT o.order_id, o.order_date, o.payment_status,
            u.user_id, u.username, u.full_name,
            s.seat_id, s.row_letter, s.seat_number,
            oi.price
     FROM order_items oi
     JOIN orders o ON oi.order_id = o.order_id
     JOIN users u ON o.customer_id = u.user_id
     JOIN seats s ON oi.seat_id = s.seat_id
    WHERE s.event_id = ? AND o.payment_status = 'completed'
     ORDER BY o.order_date DESC"
);
$stmt->bind_param('i', $event_id);
$stmt->execute();
$res = $stmt->get_result();
while ($res && ($r = $res->fetch_assoc())) {
    $sold_rows[] = $r;
}
$stmt->close();

$conn->close();

// Group seats by row for a simple grid
$seats_by_row = [];
foreach ($seats as $s) {
    $seats_by_row[$s['row_letter']][] = $s;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seats - Admin</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f7fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .navbar a { color: white; text-decoration: none; padding: 8px 14px; border-radius: 6px; transition: background 0.3s; }
        .navbar a:hover { background: rgba(255,255,255,0.2); }
        .container { max-width: 1200px; margin: 30px auto; padding: 0 20px; }
        .section { background: white; padding: 25px; border-radius: 10px; margin-bottom: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        h1 { font-size: 20px; color:#333; margin-bottom: 6px; }
        .meta { color:#666; font-size: 13px; }
        .badges { display:flex; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
        .badge { display:inline-block; padding: 5px 12px; border-radius: 999px; font-size: 12px; font-weight: 800; }
        .b-available { background:#e9f8ef; color:#137333; }
        .b-held { background:#fff3cd; color:#856404; }
        .b-sold { background:#fde7e9; color:#b42318; }

        .seat-row { display:flex; align-items:center; gap: 10px; margin: 10px 0; flex-wrap: wrap; }
        .row-label { width: 30px; font-weight: 800; color:#333; }
        .seat { width: 34px; height: 34px; border-radius: 8px; display:flex; align-items:center; justify-content:center; font-size: 12px; font-weight: 800; border: 1px solid #e0e0e0; }
        .seat.available { background:#e9f8ef; color:#137333; }
        .seat.held { background:#fff3cd; color:#856404; }
        .seat.sold { background:#fde7e9; color:#b42318; }
        .legend { display:flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; color:#666; font-size: 13px; }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0; vertical-align: top; }
        th { background: #f8f9fa; color: #333; font-weight: 700; }
        .no-data { color:#777; padding: 12px 0; }
    </style>
</head>
<body>
    <div class="navbar">
        <div>Event Seats</div>
        <div>
            <a href="admin_dashboard.php">Back to Dashboard</a>
            <a href="admin_event_form.php?event_id=<?php echo (int)$event['event_id']; ?>">Edit Event</a>
        </div>
    </div>

    <div class="container">
        <div class="section">
            <h1><?php echo h($event['event_name']); ?></h1>
            <div class="meta"><?php echo h($event['event_date']); ?> <?php echo h($event['event_time']); ?> • <?php echo h($event['venue_name']); ?></div>
            <?php if (!empty($event['event_description'])): ?>
                <div class="meta" style="margin-top:8px; line-height:1.4;"><?php echo nl2br(h($event['event_description'])); ?></div>
            <?php endif; ?>

            <div class="badges">
                <span class="badge b-available">Available: <?php echo (int)$summary['available']; ?></span>
                <span class="badge b-held">Held: <?php echo (int)$summary['held']; ?></span>
                <span class="badge b-sold">Sold: <?php echo (int)$summary['sold']; ?></span>
                <span class="badge" style="background:#eef2ff; color:#3f51b5;">Total: <?php echo (int)$summary['total']; ?></span>
            </div>

            <div class="legend">
                <div><span class="seat available" style="display:inline-flex; vertical-align:middle; margin-right:6px;"></span> Available</div>
                <div><span class="seat held" style="display:inline-flex; vertical-align:middle; margin-right:6px;"></span> Held</div>
                <div><span class="seat sold" style="display:inline-flex; vertical-align:middle; margin-right:6px;"></span> Sold</div>
            </div>
        </div>

        <div class="section">
            <h1>Seat Map</h1>
            <?php if (count($seats_by_row) === 0): ?>
                <div class="no-data">No seats found for this event.</div>
            <?php else: ?>
                <?php foreach ($seats_by_row as $row_letter => $row_seats): ?>
                    <div class="seat-row">
                        <div class="row-label"><?php echo h($row_letter); ?></div>
                        <?php foreach ($row_seats as $s): ?>
                            <div class="seat <?php echo h($s['status']); ?>" title="<?php echo h($row_letter . $s['seat_number']); ?> • <?php echo h($s['seat_type']); ?> • $<?php echo h($s['price']); ?>">
                                <?php echo h($s['seat_number']); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="section">
            <h1>Held Seats (Active)</h1>
            <?php if (count($held_rows) === 0): ?>
                <div class="no-data">No active holds.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Seat</th>
                            <th>Customer</th>
                            <th>Expires</th>
                            <th>Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($held_rows as $r): ?>
                            <tr>
                                <td><?php echo h($r['row_letter'] . $r['seat_number']); ?></td>
                                <td><?php echo h($r['full_name']); ?> (<?php echo h($r['username']); ?>)</td>
                                <td><?php echo h($r['expiry_time']); ?></td>
                                <td>$<?php echo h($r['price']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="section">
            <h1>Sold Seats / Orders</h1>
            <?php if (count($sold_rows) === 0): ?>
                <div class="no-data">No sold seats yet.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Seat</th>
                            <th>Price</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sold_rows as $r): ?>
                            <tr>
                                <td>#<?php echo (int)$r['order_id']; ?><br><span style="color:#666; font-size:13px;"><?php echo h($r['order_date']); ?></span></td>
                                <td><?php echo h($r['full_name']); ?><br><span style="color:#666; font-size:13px;"><?php echo h($r['username']); ?></span></td>
                                <td><?php echo h($r['row_letter'] . $r['seat_number']); ?></td>
                                <td>$<?php echo h($r['price']); ?></td>
                                <td><?php echo h($r['payment_status']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    </div>
</body>
</html>
