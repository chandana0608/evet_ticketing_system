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
    header('Location: customer_dashboard.php');
    exit();
}

$message = '';
$message_type = '';
if (isset($_GET['msg'])) {
    $message = (string)$_GET['msg'];
    $message_type = isset($_GET['type']) ? (string)$_GET['type'] : 'info';
}

// Load event
$stmt = $conn->prepare(
    "SELECT e.event_id, e.event_name, e.event_description, e.event_date, e.event_time,
            v.venue_name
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
    header('Location: customer_dashboard.php');
    exit();
}

// Handle hold request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $seat_ids = $_POST['seat_ids'] ?? [];
    if (!is_array($seat_ids)) {
        $seat_ids = [];
    }

    // Normalize seat IDs
    $normalized = [];
    foreach ($seat_ids as $sid) {
        $sid = (int)$sid;
        if ($sid > 0) {
            $normalized[$sid] = true;
        }
    }
    $seat_ids = array_keys($normalized);

    if (count($seat_ids) === 0) {
        $conn->close();
        header('Location: seatmap.php?event_id=' . $event_id . '&type=error&msg=' . urlencode('Please select at least one available seat.'));
        exit();
    }

    if (count($seat_ids) > 10) {
        $conn->close();
        header('Location: seatmap.php?event_id=' . $event_id . '&type=error&msg=' . urlencode('Please select up to 10 seats at a time.'));
        exit();
    }

    $errors = [];
    $held_count = 0;

    foreach ($seat_ids as $seat_id) {
        // Ensure seat belongs to this event and is available
        $stmt = $conn->prepare("SELECT status FROM seats WHERE seat_id = ? AND event_id = ?");
        $stmt->bind_param('ii', $seat_id, $event_id);
        $stmt->execute();
        $seat_res = $stmt->get_result();
        $seat = $seat_res ? $seat_res->fetch_assoc() : null;
        $stmt->close();

        if (!$seat) {
            $errors[] = "Seat ID {$seat_id} not found for this event.";
            continue;
        }

        if ($seat['status'] !== 'available') {
            $errors[] = "Seat ID {$seat_id} is not available.";
            continue;
        }

        // Call stored procedure to hold seat (handles concurrency)
        $duration = (int)HOLD_DURATION_MINUTES;
        $stmt = $conn->prepare("CALL hold_seat(?, ?, ?)");
        if (!$stmt) {
            $errors[] = 'Failed to prepare hold procedure.';
            break;
        }
        $stmt->bind_param('iii', $seat_id, $customer_id, $duration);
        $ok = $stmt->execute();
        $err = $stmt->error;
        $stmt->close();

        // Clear any remaining results from the procedure to avoid "Commands out of sync".
        while ($conn->more_results() && $conn->next_result()) {
            // no-op
        }

        if (!$ok) {
            $errors[] = "Failed to hold seat ID {$seat_id}. {$err}";
            continue;
        }

        $held_count++;
    }

    $conn->close();

    if ($held_count > 0 && count($errors) === 0) {
        header('Location: seatmap.php?event_id=' . $event_id . '&type=success&msg=' . urlencode("Held {$held_count} seat(s). Complete purchase before it expires."));
        exit();
    }

    if ($held_count > 0) {
        header('Location: seatmap.php?event_id=' . $event_id . '&type=error&msg=' . urlencode("Held {$held_count} seat(s), but some failed: " . implode(' | ', $errors)));
        exit();
    }

    header('Location: seatmap.php?event_id=' . $event_id . '&type=error&msg=' . urlencode(implode(' | ', $errors)));
    exit();
}

// My active holds for this event (so we can label them)
$my_hold_seats = [];
$stmt = $conn->prepare(
    "SELECT h.seat_id
     FROM holds h
     JOIN seats s ON h.seat_id = s.seat_id
     WHERE h.customer_id = ? AND s.event_id = ? AND h.expiry_time > NOW()"
);
$stmt->bind_param('ii', $customer_id, $event_id);
$stmt->execute();
$res = $stmt->get_result();
while ($res && ($r = $res->fetch_assoc())) {
    $my_hold_seats[(int)$r['seat_id']] = true;
}
$stmt->close();

// Fetch seats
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
$conn->close();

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
    <title>Seat Map - <?php echo h($event['event_name']); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f7fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .navbar a { color: white; text-decoration: none; padding: 8px 14px; border-radius: 6px; transition: background 0.3s; }
        .navbar a:hover { background: rgba(255,255,255,0.2); }
        .container { max-width: 1200px; margin: 30px auto; padding: 0 20px; display:grid; grid-template-columns: 1fr 320px; gap: 18px; }
        .section { background: white; padding: 18px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        h1 { font-size: 18px; color:#333; margin-bottom: 6px; }
        .meta { color:#666; font-size: 13px; }
        .flash { padding: 12px 14px; border-radius: 10px; margin-bottom: 12px; border: 1px solid #e0e0e0; background:#f8f9fa; color:#333; }
        .flash.success { background:#e9f8ef; border-color:#c8efd7; color:#137333; }
        .flash.error { background:#fde7e9; border-color:#f6c9cf; color:#b42318; }

        .seat-row { display:flex; align-items:center; gap: 10px; margin: 10px 0; flex-wrap: wrap; }
        .row-label { width: 34px; font-weight: 800; color:#333; }
        .seat {
            width: 36px; height: 36px; border-radius: 9px; display:flex; align-items:center; justify-content:center;
            font-size: 12px; font-weight: 900; border: 1px solid #e0e0e0; cursor: default;
            user-select: none;
        }
        .seat.available { background:#e9f8ef; color:#137333; cursor: pointer; }
        .seat.held { background:#fff3cd; color:#856404; }
        .seat.sold { background:#fde7e9; color:#b42318; }
        .seat.mine { outline: 3px solid rgba(102,126,234,0.6); }
        .seat.selected { outline: 3px solid rgba(0,0,0,0.25); }

        .legend { display:flex; gap: 12px; flex-wrap: wrap; margin-top: 12px; color:#666; font-size: 13px; }
        .legend-item { display:flex; align-items:center; gap: 8px; }

        .btn { width: 100%; padding: 12px; border-radius: 10px; border:none; cursor:pointer; font-weight: 800; }
        .btn-primary { background:#667eea; color:white; }
        .btn-primary:disabled { opacity:0.6; cursor:not-allowed; }
        .btn-secondary { background:#f0f2ff; color:#3f51b5; text-decoration:none; display:block; text-align:center; margin-top: 10px; }

        .side h2 { font-size: 16px; color:#333; margin-bottom: 10px; }
        .selected-list { margin-top: 10px; }
        .selected-item { display:flex; justify-content:space-between; gap: 10px; padding: 10px 0; border-bottom: 1px solid #f0f0f0; font-size: 13px; color:#444; }
        .pill { display:inline-block; padding: 4px 10px; border-radius: 999px; font-weight: 800; font-size: 12px; }
        .pill.vip { background:#fff3cd; color:#856404; }
        .pill.regular { background:#eef2ff; color:#3f51b5; }
        .total { margin-top: 12px; font-weight: 900; font-size: 16px; color:#333; }
    </style>
</head>
<body>
    <div class="navbar">
        <div>Seat Map</div>
        <div>
            <a href="customer_dashboard.php">Back</a>
            <a href="checkout.php?event_id=<?php echo (int)$event['event_id']; ?>">Checkout</a>
        </div>
    </div>

    <div class="container">
        <div class="section">
            <?php if ($message !== ''): ?>
                <div class="flash <?php echo h($message_type); ?>"><?php echo h($message); ?></div>
            <?php endif; ?>

            <h1><?php echo h($event['event_name']); ?></h1>
            <div class="meta"><?php echo h($event['event_date']); ?> <?php echo h($event['event_time']); ?> • <?php echo h($event['venue_name']); ?></div>
            <?php if (!empty($event['event_description'])): ?>
                <div class="meta" style="margin-top:8px; line-height:1.4;"><?php echo nl2br(h($event['event_description'])); ?></div>
            <?php endif; ?>

            <div class="legend">
                <div class="legend-item"><span class="seat available" style="cursor:default;"></span> Available</div>
                <div class="legend-item"><span class="seat held" style="cursor:default;"></span> Held</div>
                <div class="legend-item"><span class="seat sold" style="cursor:default;"></span> Sold</div>
                <div class="legend-item"><span class="seat held mine" style="cursor:default;"></span> Your hold</div>
            </div>

            <div style="margin-top:16px;">
                <?php if (count($seats_by_row) === 0): ?>
                    <div class="meta" style="padding: 12px 0;">No seats found for this event.</div>
                <?php else: ?>
                    <?php foreach ($seats_by_row as $row_letter => $row_seats): ?>
                        <div class="seat-row">
                            <div class="row-label"><?php echo h($row_letter); ?></div>
                            <?php foreach ($row_seats as $s):
                                $sid = (int)$s['seat_id'];
                                $status = (string)$s['status'];
                                $mine = isset($my_hold_seats[$sid]);
                                $classes = 'seat ' . $status . ($mine ? ' mine' : '');
                                $title = $row_letter . $s['seat_number'] . ' • ' . $s['seat_type'] . ' • $' . $s['price'];
                                $data = '';
                                if ($status === 'available') {
                                    $data = ' data-seat-id="' . $sid . '" data-seat-label="' . h($row_letter . $s['seat_number']) . '" data-seat-type="' . h($s['seat_type']) . '" data-seat-price="' . h($s['price']) . '"';
                                }
                            ?>
                                <div class="<?php echo h($classes); ?>" title="<?php echo h($title); ?>"<?php echo $data; ?>>
                                    <?php echo h($s['seat_number']); ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="section side">
            <h2>VIP / Regular Pricing</h2>
            <div class="meta">Click available seats to select. VIP and Regular prices are shown per seat.</div>

            <form id="holdForm" method="POST">
                <div class="selected-list" id="selectedList"></div>
                <div class="total" id="total">Total: $0.00</div>
                <input type="hidden" name="seat_ids[]" id="seatIds">
                <div style="margin-top:12px;">
                    <button class="btn btn-primary" id="confirmBtn" type="submit" disabled>Confirm Hold</button>
                    <a class="btn-secondary" href="checkout.php?event_id=<?php echo (int)$event['event_id']; ?>">Go to Checkout</a>
                </div>
                <div class="meta" style="margin-top:10px;">Held seats expire in <?php echo (int)HOLD_DURATION_MINUTES; ?> minutes.</div>
            </form>
        </div>
    </div>

<script>
(function () {
    const selected = new Map();
    const selectedList = document.getElementById('selectedList');
    const totalEl = document.getElementById('total');
    const confirmBtn = document.getElementById('confirmBtn');

    function render() {
        selectedList.innerHTML = '';
        let total = 0;

        for (const [seatId, seat] of selected.entries()) {
            total += seat.price;
            const div = document.createElement('div');
            div.className = 'selected-item';
            div.innerHTML = `<div><strong>${seat.label}</strong> <span class="pill ${seat.type}">${seat.type.toUpperCase()}</span></div><div>$${seat.price.toFixed(2)}</div>`;
            selectedList.appendChild(div);
        }

        totalEl.textContent = `Total: $${total.toFixed(2)}`;
        confirmBtn.disabled = selected.size === 0;

        // Update hidden inputs
        // We create inputs dynamically to send seat_ids[] properly
        document.querySelectorAll('input[name="seat_ids[]"][data-dynamic="1"]').forEach(n => n.remove());
        const form = document.getElementById('holdForm');
        for (const seatId of selected.keys()) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'seat_ids[]';
            input.value = String(seatId);
            input.setAttribute('data-dynamic', '1');
            form.appendChild(input);
        }
    }

    document.querySelectorAll('.seat.available').forEach(el => {
        el.addEventListener('click', () => {
            const seatId = parseInt(el.getAttribute('data-seat-id'), 10);
            const label = el.getAttribute('data-seat-label');
            const type = el.getAttribute('data-seat-type');
            const price = parseFloat(el.getAttribute('data-seat-price'));

            if (!seatId || !label || !type || Number.isNaN(price)) return;

            if (selected.has(seatId)) {
                selected.delete(seatId);
                el.classList.remove('selected');
            } else {
                selected.set(seatId, { label, type, price });
                el.classList.add('selected');
            }

            render();
        });
    });

    render();
})();
</script>
</body>
</html>
