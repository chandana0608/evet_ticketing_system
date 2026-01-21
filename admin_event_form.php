<?php
require_once 'config.php';
require_once 'utility_functions.php';

check_admin();
clean_expired_holds();

$conn = get_db_connection();

$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
$is_edit = $event_id > 0;

$errors = [];

// Load venues for dropdown
$venues = [];
$venues_result = $conn->query("SELECT venue_id, venue_name, total_seats FROM venues ORDER BY venue_name");
if ($venues_result) {
    while ($v = $venues_result->fetch_assoc()) {
        $venues[] = $v;
    }
}

// Defaults
$form = [
    'event_name' => '',
    'event_description' => '',
    'event_date' => '',
    'event_time' => '',
    'venue_id' => 0,
    'vip_rows' => 3,
    'vip_price' => 150.00,
    'regular_price' => 75.00,
    'seats_per_row' => 10,
];

if ($is_edit) {
    $stmt = $conn->prepare("SELECT event_id, venue_id, event_name, event_description, event_date, event_time FROM events WHERE event_id = ?");
    $stmt->bind_param('i', $event_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        $conn->close();
        header('Location: admin_dashboard.php?type=error&msg=' . urlencode('Event not found'));
        exit();
    }

    $form['event_name'] = $row['event_name'];
    $form['event_description'] = $row['event_description'];
    $form['event_date'] = $row['event_date'];
    $form['event_time'] = $row['event_time'];
    $form['venue_id'] = (int)$row['venue_id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['event_name'] = trim((string)($_POST['event_name'] ?? ''));
    $form['event_description'] = trim((string)($_POST['event_description'] ?? ''));
    $form['event_date'] = trim((string)($_POST['event_date'] ?? ''));
    $form['event_time'] = trim((string)($_POST['event_time'] ?? ''));
    $form['venue_id'] = (int)($_POST['venue_id'] ?? 0);

    $form['vip_rows'] = (int)($_POST['vip_rows'] ?? 3);
    $form['vip_price'] = (float)($_POST['vip_price'] ?? 150.00);
    $form['regular_price'] = (float)($_POST['regular_price'] ?? 75.00);
    $form['seats_per_row'] = (int)($_POST['seats_per_row'] ?? 10);

    if ($form['event_name'] === '') {
        $errors[] = 'Event name is required.';
    }
    if ($form['event_date'] === '') {
        $errors[] = 'Event date is required.';
    }
    if ($form['event_time'] === '') {
        $errors[] = 'Event time is required.';
    }
    if ($form['venue_id'] <= 0) {
        $errors[] = 'Please select a venue.';
    }

    // Validate venue exists and get capacity
    $venue_total_seats = 0;
    $venue_name = '';
    if ($form['venue_id'] > 0) {
        $stmt = $conn->prepare("SELECT venue_name, total_seats FROM venues WHERE venue_id = ?");
        $stmt->bind_param('i', $form['venue_id']);
        $stmt->execute();
        $res = $stmt->get_result();
        $v = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$v) {
            $errors[] = 'Selected venue not found.';
        } else {
            $venue_total_seats = (int)$v['total_seats'];
            $venue_name = (string)$v['venue_name'];
            if ($venue_total_seats <= 0) {
                $errors[] = 'Selected venue has invalid total seats.';
            }
        }
    }

    // For edit, keep venue fixed (to avoid complicated seat regeneration)
    if ($is_edit) {
        $form['vip_rows'] = 3;
        $form['vip_price'] = 150.00;
        $form['regular_price'] = 75.00;
        $form['seats_per_row'] = 10;

        // Ensure venue_id stays the original
        $stmt = $conn->prepare("SELECT venue_id FROM events WHERE event_id = ?");
        $stmt->bind_param('i', $event_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if ($row) {
            $form['venue_id'] = (int)$row['venue_id'];
        }
    }

    if (count($errors) === 0) {
        if ($is_edit) {
            $stmt = $conn->prepare("UPDATE events SET event_name = ?, event_description = ?, event_date = ?, event_time = ? WHERE event_id = ?");
            $stmt->bind_param('ssssi', $form['event_name'], $form['event_description'], $form['event_date'], $form['event_time'], $event_id);
            $ok = $stmt->execute();
            $stmt->close();

            $conn->close();

            if ($ok) {
                header('Location: admin_dashboard.php?type=success&msg=' . urlencode('Event updated successfully'));
            } else {
                header('Location: admin_dashboard.php?type=error&msg=' . urlencode('Failed to update event'));
            }
            exit();
        }

        // Create event + generate seats
        $conn->begin_transaction();
        try {
            $created_by = (int)$_SESSION['user_id'];
            $stmt = $conn->prepare("INSERT INTO events (venue_id, event_name, event_description, event_date, event_time, created_by) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('issssi', $form['venue_id'], $form['event_name'], $form['event_description'], $form['event_date'], $form['event_time'], $created_by);
            if (!$stmt->execute()) {
                throw new Exception('Failed to create event');
            }
            $new_event_id = (int)$conn->insert_id;
            $stmt->close();

            generate_seats_for_event(
                $conn,
                $new_event_id,
                $venue_total_seats,
                $form['seats_per_row'],
                $form['vip_rows'],
                $form['vip_price'],
                $form['regular_price']
            );

            $conn->commit();
            $conn->close();

            header('Location: admin_dashboard.php?type=success&msg=' . urlencode('Event created and seats generated (' . $venue_name . ')'));
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $conn->close();
            header('Location: admin_dashboard.php?type=error&msg=' . urlencode('Failed to create event: ' . $e->getMessage()));
            exit();
        }
    }
}

$title = $is_edit ? 'Edit Event' : 'Add Event';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($title); ?> - Admin</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f7fa; }
        .navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .navbar a { color: white; text-decoration: none; padding: 8px 14px; border-radius: 6px; transition: background 0.3s; }
        .navbar a:hover { background: rgba(255,255,255,0.2); }
        .container { max-width: 900px; margin: 30px auto; padding: 0 20px; }
        .card { background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        h1 { font-size: 20px; color: #333; margin-bottom: 18px; }
        label { display:block; margin: 14px 0 6px; color:#555; font-weight: 600; font-size: 14px; }
        input, textarea, select { width: 100%; padding: 11px 12px; border: 2px solid #e0e0e0; border-radius: 8px; font-size: 14px; }
        textarea { min-height: 110px; resize: vertical; }
        input:focus, textarea:focus, select:focus { outline:none; border-color:#667eea; }
        .row { display:grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .hint { color:#777; font-size: 12px; margin-top: 6px; }
        .error { background:#fde7e9; color:#b42318; border:1px solid #f6c9cf; padding: 12px 14px; border-radius: 10px; margin-bottom: 16px; }
        .btnbar { display:flex; gap: 10px; margin-top: 18px; }
        .btn { display:inline-block; padding: 10px 16px; border-radius: 8px; text-decoration:none; font-weight: 700; border:none; cursor:pointer; }
        .btn-primary { background:#667eea; color:white; }
        .btn-primary:hover { background:#5568d3; }
        .btn-secondary { background:#f0f2ff; color:#3f51b5; }
        .disabled { opacity:0.65; pointer-events:none; }
    </style>
</head>
<body>
    <div class="navbar">
        <div><?php echo h($title); ?></div>
        <div>
            <a href="admin_dashboard.php">Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <div class="card">
            <h1><?php echo h($title); ?></h1>

            <?php if (count($errors) > 0): ?>
                <div class="error">
                    <?php foreach ($errors as $e): ?>
                        <div><?php echo h($e); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <label for="event_name">Event Name</label>
                <input id="event_name" name="event_name" type="text" value="<?php echo h($form['event_name']); ?>" required>

                <label for="event_description">Description</label>
                <textarea id="event_description" name="event_description"><?php echo h($form['event_description']); ?></textarea>

                <div class="row">
                    <div>
                        <label for="event_date">Event Date</label>
                        <input id="event_date" name="event_date" type="date" value="<?php echo h($form['event_date']); ?>" required>
                    </div>
                    <div>
                        <label for="event_time">Event Time</label>
                        <input id="event_time" name="event_time" type="time" value="<?php echo h($form['event_time']); ?>" required>
                    </div>
                </div>

                <label for="venue_id">Venue</label>
                <select id="venue_id" name="venue_id" <?php echo $is_edit ? 'disabled' : ''; ?> required>
                    <option value="0">-- Select Venue --</option>
                    <?php foreach ($venues as $v): ?>
                        <option value="<?php echo (int)$v['venue_id']; ?>" <?php echo ((int)$v['venue_id'] === (int)$form['venue_id']) ? 'selected' : ''; ?>>
                            <?php echo h($v['venue_name']); ?> (<?php echo (int)$v['total_seats']; ?> seats)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($is_edit): ?>
                    <div class="hint">Venue cannot be changed on edit (to avoid breaking existing seats/orders).</div>
                <?php else: ?>
                    <div class="hint">Seats will be auto-generated for this venue when you create the event.</div>
                <?php endif; ?>

                <?php if (!$is_edit): ?>
                    <div class="row">
                        <div>
                            <label for="seats_per_row">Seats Per Row</label>
                            <input id="seats_per_row" name="seats_per_row" type="number" min="1" max="50" value="<?php echo (int)$form['seats_per_row']; ?>">
                        </div>
                        <div>
                            <label for="vip_rows">VIP Rows (from Row A)</label>
                            <input id="vip_rows" name="vip_rows" type="number" min="0" max="50" value="<?php echo (int)$form['vip_rows']; ?>">
                        </div>
                    </div>
                    <div class="row">
                        <div>
                            <label for="vip_price">VIP Price</label>
                            <input id="vip_price" name="vip_price" type="number" step="0.01" min="0" value="<?php echo h($form['vip_price']); ?>">
                        </div>
                        <div>
                            <label for="regular_price">Regular Price</label>
                            <input id="regular_price" name="regular_price" type="number" step="0.01" min="0" value="<?php echo h($form['regular_price']); ?>">
                        </div>
                    </div>
                <?php endif; ?>

                <div class="btnbar">
                    <button class="btn btn-primary" type="submit"><?php echo $is_edit ? 'Save Changes' : 'Create Event'; ?></button>
                    <a class="btn btn-secondary" href="admin_dashboard.php">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
