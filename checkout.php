<?php
require_once 'config.php';
require_once 'utility_functions.php';

check_customer();
clean_expired_holds();

$conn = get_db_connection();
$customer_id = (int)$_SESSION['user_id'];

$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
if ($event_id <= 0) {
    $conn->close();
    header('Location: customer_dashboard.php?type=error&msg=' . urlencode('Please open checkout from an event.'));
    exit();
}

$message = '';
$message_type = '';

// Load active holds
function load_active_holds($conn, $customer_id, $event_id) {
    $holds = [];
    $stmt = $conn->prepare(
        "SELECT h.hold_id, h.expiry_time,
                s.seat_id, s.row_letter, s.seat_number, s.seat_type, s.price,
                e.event_id, e.event_name, e.event_date, e.event_time
         FROM holds h
         JOIN seats s ON h.seat_id = s.seat_id
         JOIN events e ON s.event_id = e.event_id
         WHERE h.customer_id = ? AND e.event_id = ? AND h.expiry_time > NOW()
         ORDER BY h.expiry_time"
    );
    $stmt->bind_param('ii', $customer_id, $event_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($r = $res->fetch_assoc())) {
        $holds[] = $r;
    }
    $stmt->close();
    return $holds;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Complete purchase for all active holds
    $conn->begin_transaction();
    try {
        // Lock active holds
        $stmt = $conn->prepare(
            "SELECT h.seat_id, s.price
             FROM holds h
             JOIN seats s ON h.seat_id = s.seat_id
             WHERE h.customer_id = ? AND s.event_id = ? AND h.expiry_time > NOW()
             FOR UPDATE"
        );
        $stmt->bind_param('ii', $customer_id, $event_id);
        $stmt->execute();
        $res = $stmt->get_result();

        $seat_rows = [];
        $total = 0.0;
        while ($res && ($r = $res->fetch_assoc())) {
            $seat_id = (int)$r['seat_id'];
            $price = (float)$r['price'];
            $seat_rows[] = ['seat_id' => $seat_id, 'price' => $price];
            $total += $price;
        }
        $stmt->close();

        if (count($seat_rows) === 0) {
            throw new Exception('No active holds to purchase.');
        }

        // Create order
        $payment_status = 'pending';
        $stmt = $conn->prepare("INSERT INTO orders (customer_id, total_amount, payment_status) VALUES (?, ?, ?)");
        $stmt->bind_param('ids', $customer_id, $total, $payment_status);
        if (!$stmt->execute()) {
            throw new Exception('Failed to create order.');
        }
        $order_id = (int)$conn->insert_id;
        $stmt->close();

        // Insert order items
        $stmt = $conn->prepare("INSERT INTO order_items (order_id, seat_id, price) VALUES (?, ?, ?)");
        foreach ($seat_rows as $r) {
            $seat_id = (int)$r['seat_id'];
            $price = (float)$r['price'];
            $stmt->bind_param('iid', $order_id, $seat_id, $price);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new Exception('Failed to create order items.');
            }
        }
        $stmt->close();

        // Mark order completed (trigger will set seats to sold and remove holds)
        $payment_status2 = 'completed';
        $stmt = $conn->prepare("UPDATE orders SET payment_status = ? WHERE order_id = ?");
        $stmt->bind_param('si', $payment_status2, $order_id);
        if (!$stmt->execute()) {
            throw new Exception('Failed to complete payment.');
        }
        $stmt->close();

        $conn->commit();
        $conn->close();

        header('Location: customer_dashboard.php?type=success&msg=' . urlencode('Purchase completed. Order #' . $order_id));
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

$holds = load_active_holds($conn, $customer_id, $event_id);
$conn->close();

$total = 0.0;
foreach ($holds as $h) {
    $total += (float)$h['price'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f7fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .navbar a { color: white; text-decoration: none; padding: 8px 14px; border-radius: 6px; transition: background 0.3s; }
        .navbar a:hover { background: rgba(255,255,255,0.2); }
        .container { max-width: 1100px; margin: 30px auto; padding: 0 20px; }
        .section { background: white; padding: 25px; border-radius: 10px; margin-bottom: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        h1 { font-size: 20px; color:#333; margin-bottom: 12px; }
        .meta { color:#666; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0; }
        th { background: #f8f9fa; color: #333; font-weight: 700; }
        .flash { padding: 12px 14px; border-radius: 10px; margin-bottom: 12px; border: 1px solid #e0e0e0; background:#f8f9fa; color:#333; }
        .flash.error { background:#fde7e9; border-color:#f6c9cf; color:#b42318; }
        .btn { padding: 12px 16px; border-radius: 10px; border:none; cursor:pointer; font-weight: 900; }
        .btn-primary { background:#667eea; color:white; }
        .btn-primary:disabled { opacity:0.6; cursor:not-allowed; }
        .total { margin-top: 14px; font-weight: 900; font-size: 18px; color:#333; }
        .no-data { color:#777; padding: 12px 0; }
    </style>
</head>
<body>
    <div class="navbar">
        <div>Checkout</div>
        <div>
            <a href="seatmap.php?event_id=<?php echo (int)$event_id; ?>">Back</a>
        </div>
    </div>

    <div class="container">
        <div class="section">
            <h1>Your Active Holds</h1>
            <div class="meta">Confirm purchase to lock seats for you (they will be sold and removed from holds).</div>

            <?php if ($message !== ''): ?>
                <div class="flash error"><?php echo h($message); ?></div>
            <?php endif; ?>

            <?php if (count($holds) === 0): ?>
                <div class="no-data">No active holds. Go back and select seats first.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Seat</th>
                            <th>Type</th>
                            <th>Price</th>
                            <th>Expires</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($holds as $h): ?>
                            <tr>
                                <td><?php echo h($h['event_name']); ?><br><span class="meta"><?php echo h($h['event_date']); ?> <?php echo h($h['event_time']); ?></span></td>
                                <td><?php echo h($h['row_letter'] . $h['seat_number']); ?></td>
                                <td><?php echo h($h['seat_type']); ?></td>
                                <td><?php echo h(format_currency($h['price'])); ?></td>
                                <td><?php echo h($h['expiry_time']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="total">Total: <?php echo h(format_currency($total)); ?></div>

                <form method="POST" style="margin-top: 12px;">
                    <button class="btn btn-primary" type="submit">Confirm Purchase</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
