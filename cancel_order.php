<?php
require_once 'config.php';
require_once 'utility_functions.php';

check_customer();
clean_expired_holds();

$conn = get_db_connection();
$customer_id = (int)$_SESSION['user_id'];
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

if ($order_id <= 0) {
    $conn->close();
    header('Location: customer_dashboard.php?type=error&msg=' . urlencode('Missing order id'));
    exit();
}

// Load order + ensure it belongs to this customer
$stmt = $conn->prepare("SELECT order_id, order_date, total_amount, payment_status FROM orders WHERE order_id = ? AND customer_id = ?");
$stmt->bind_param('ii', $order_id, $customer_id);
$stmt->execute();
$res = $stmt->get_result();
$order = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$order) {
    $conn->close();
    header('Location: customer_dashboard.php?type=error&msg=' . urlencode('Order not found'));
    exit();
}

if ($order['payment_status'] !== 'completed') {
    $conn->close();
    header('Location: customer_dashboard.php?type=error&msg=' . urlencode('Only completed orders can be cancelled'));
    exit();
}

// Determine which event(s) are in this order
$event_ids = [];
$event = null;
$stmt = $conn->prepare(
    "SELECT DISTINCT e.event_id, e.event_name, e.event_date, e.event_time
     FROM order_items oi
     JOIN seats s ON oi.seat_id = s.seat_id
     JOIN events e ON s.event_id = e.event_id
     WHERE oi.order_id = ?"
);
$stmt->bind_param('i', $order_id);
$stmt->execute();
$res = $stmt->get_result();
while ($res && ($r = $res->fetch_assoc())) {
    $event_ids[] = (int)$r['event_id'];
    if ($event === null) {
        $event = $r;
    }
}
$stmt->close();

if (count($event_ids) === 0 || $event === null) {
    $conn->close();
    header('Location: customer_dashboard.php?type=error&msg=' . urlencode('This order has no tickets'));
    exit();
}

if (count($event_ids) > 1) {
    $conn->close();
    header('Location: customer_dashboard.php?type=error&msg=' . urlencode('This order contains tickets for multiple events and cannot be cancelled online'));
    exit();
}

// Compute refund policy based on time to event
$event_dt = new DateTime($event['event_date'] . ' ' . $event['event_time']);
$now = new DateTime('now');
$seconds_until_event = $event_dt->getTimestamp() - $now->getTimestamp();

if ($seconds_until_event <= 0) {
    $conn->close();
    header('Location: customer_dashboard.php?type=error&msg=' . urlencode('This event has already started/passed and cannot be cancelled'));
    exit();
}

$refund_percent = 0;
if ($seconds_until_event >= 7 * 86400) {
    $refund_percent = 100;
} elseif ($seconds_until_event >= 3 * 86400) {
    $refund_percent = 50;
} else {
    $refund_percent = 0;
}

$refund_amount = ((float)$order['total_amount']) * ($refund_percent / 100.0);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $agree = isset($_POST['agree']) && $_POST['agree'] === '1';
    if (!$agree) {
        $errors[] = 'Please confirm that you understand the cancellation policy.';
    }

    if (count($errors) === 0) {
        $conn->begin_transaction();
        try {
            // Re-check status inside transaction
            $stmt = $conn->prepare("SELECT payment_status FROM orders WHERE order_id = ? AND customer_id = ? FOR UPDATE");
            $stmt->bind_param('ii', $order_id, $customer_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
            if (!$row || $row['payment_status'] !== 'completed') {
                throw new Exception('Order is not cancellable.');
            }

            // Lock seats for this order
            $seat_ids = [];
            $stmt = $conn->prepare(
                "SELECT s.seat_id
                 FROM order_items oi
                 JOIN seats s ON oi.seat_id = s.seat_id
                 WHERE oi.order_id = ?
                 FOR UPDATE"
            );
            $stmt->bind_param('i', $order_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($res && ($r = $res->fetch_assoc())) {
                $seat_ids[] = (int)$r['seat_id'];
            }
            $stmt->close();

            if (count($seat_ids) === 0) {
                throw new Exception('No seats found for this order.');
            }

            // Make seats available again
            $in = implode(',', array_fill(0, count($seat_ids), '?'));
            $types = str_repeat('i', count($seat_ids));
            $sql = "UPDATE seats SET status = 'available' WHERE seat_id IN ($in)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$seat_ids);
            if (!$stmt->execute()) {
                throw new Exception('Failed to release seats.');
            }
            $stmt->close();

            // Mark order refunded
            $status = 'refunded';
            $stmt = $conn->prepare("UPDATE orders SET payment_status = ? WHERE order_id = ? AND customer_id = ?");
            $stmt->bind_param('sii', $status, $order_id, $customer_id);
            if (!$stmt->execute()) {
                throw new Exception('Failed to update order status.');
            }
            $stmt->close();

            $conn->commit();
            $conn->close();

            $msg = "Order #{$order_id} cancelled. Refund: " . format_currency($refund_amount) . " ({$refund_percent}%).";
            header('Location: customer_dashboard.php?type=success&msg=' . urlencode($msg));
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = $e->getMessage();
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cancel Ticket - Order #<?php echo (int)$order_id; ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f7fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .navbar a { color: white; text-decoration: none; padding: 8px 14px; border-radius: 6px; transition: background 0.3s; }
        .navbar a:hover { background: rgba(255,255,255,0.2); }
        .container { max-width: 900px; margin: 30px auto; padding: 0 20px; }
        .card { background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        h1 { font-size: 20px; color: #333; margin-bottom: 8px; }
        .meta { color:#666; font-size: 13px; }
        .policy { margin-top: 18px; padding: 16px; border-radius: 10px; background:#f8f9fa; border: 1px solid #e0e0e0; line-height: 1.55; color:#333; }
        .policy ul { margin-left: 18px; margin-top: 8px; }
        .notice { margin-top: 12px; padding: 12px 14px; border-radius: 10px; border: 1px solid #e0e0e0; }
        .notice.success { background:#e9f8ef; border-color:#c8efd7; color:#137333; }
        .notice.warn { background:#fff3cd; border-color:#ffeeba; color:#856404; }
        .notice.error { background:#fde7e9; border-color:#f6c9cf; color:#b42318; }
        .btn { padding: 12px 16px; border-radius: 10px; border:none; cursor:pointer; font-weight: 900; }
        .btn-danger { background:#b42318; color:white; }
        .btn-secondary { background:#f0f2ff; color:#3f51b5; text-decoration:none; display:inline-block; }
        .actions { display:flex; gap: 10px; margin-top: 16px; align-items:center; flex-wrap: wrap; }
        label { display:flex; align-items:center; gap: 10px; margin-top: 14px; color:#333; font-weight: 600; }
        input[type="checkbox"] { width: 18px; height: 18px; }
    </style>
</head>
<body>
    <div class="navbar">
        <div>Cancel Ticket</div>
        <div>
            <a href="customer_dashboard.php">Back</a>
        </div>
    </div>

    <div class="container">
        <div class="card">
            <h1>Cancel Order #<?php echo (int)$order_id; ?></h1>
            <div class="meta"><?php echo h($event['event_name']); ?> • <?php echo h($event['event_date']); ?> <?php echo h($event['event_time']); ?></div>
            <div class="meta" style="margin-top:6px;">Paid Amount: <?php echo h(format_currency($order['total_amount'])); ?></div>

            <div class="policy">
                <strong>Cancellation Policy</strong>
                <ul>
                    <li>Cancel <strong>7 days or more</strong> before the event: <strong>100% refund</strong></li>
                    <li>Cancel <strong>3 days or more</strong> before the event: <strong>50% refund</strong></li>
                    <li>Cancel <strong>within 2 days</strong> of the event: <strong>0% refund</strong></li>
                </ul>
            </div>

            <?php if (count($errors) > 0): ?>
                <div class="notice error" style="margin-top:12px;">
                    <?php foreach ($errors as $e): ?>
                        <div><?php echo h($e); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php
                $notice_class = ($refund_percent === 100) ? 'success' : (($refund_percent === 50) ? 'warn' : 'error');
            ?>
            <div class="notice <?php echo h($notice_class); ?>">
                Your refund if you cancel now: <strong><?php echo h(format_currency($refund_amount)); ?></strong> (<?php echo (int)$refund_percent; ?>%).
            </div>

            <form method="POST">
                <label>
                    <input type="checkbox" name="agree" value="1">
                    I understand the cancellation policy and want to cancel this ticket.
                </label>

                <div class="actions">
                    <button class="btn btn-danger" type="submit">Cancel Ticket</button>
                    <a class="btn-secondary btn" href="customer_dashboard.php">Keep Ticket</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
