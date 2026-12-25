<?php
require_once('auth_check.php');
require_once('../includes/calendar.php');

$flash = "";
$flash_type = "ok";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_id'], $_POST['new_status'])) {
    $booking_id = (int)$_POST['booking_id'];
    $new_status = $_POST['new_status'];
    if (in_array($new_status, ['pending', 'confirmed', 'cancelled'])) {
        $stmt = mysqli_prepare($conn, "UPDATE bookings SET status = ? WHERE booking_id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'si', $new_status, $booking_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $flash = "Booking #$booking_id updated to " . ucfirst($new_status) . ".";
        }
    }
}

$calYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$calMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$statusFilter = $_GET['status'] ?? 'all';
$search = trim($_GET['search'] ?? '');
$searchEsc = mysqli_real_escape_string($conn, $search);

$sql = "
    SELECT b.*, m.model_name, ds.designer_name, d.design_name
    FROM bookings b
    LEFT JOIN model m ON b.model_id = m.model_id
    LEFT JOIN designer ds ON b.designer_id = ds.designer_id
    LEFT JOIN design d ON b.design_id = d.design_id
    WHERE 1=1
";
if (in_array($statusFilter, ['pending', 'confirmed', 'cancelled'])) {
    $sql .= " AND b.status = '$statusFilter'";
}
if ($search !== '') {
    $sql .= " AND (m.model_name LIKE '%$searchEsc%' OR ds.designer_name LIKE '%$searchEsc%' OR b.location LIKE '%$searchEsc%' OR b.project_details LIKE '%$searchEsc%')";
}
$sql .= " ORDER BY b.shoot_date DESC, b.shoot_time DESC";

$res = mysqli_query($conn, $sql);
$rows = [];
$eventsByDay = [];
if ($res) {
    while ($r = mysqli_fetch_assoc($res)) {
        $rows[] = $r;
        $t = date('g:i A', strtotime($r['shoot_time']));
        $eventsByDay[$r['shoot_date']][] = [
            'label' => ($r['designer_name'] ?? 'Designer') . ' × ' . ($r['model_name'] ?? 'Model'),
            'sub' => $t . ' · ' . $r['location'],
            'class' => 'cal-ev-' . $r['status'],
            'title' => ucfirst($r['status']) . ' — ' . ($r['project_details'] ?? '')
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bookings &amp; Schedule &bull; CastFlow Admin</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="app-shell">
    <?php include('menu.php'); ?>
    <div class="main" style="max-width: 1400px;">
        <div class="page-head">
            <div class="eyebrow">Operations &bull; Scheduling</div>
            <h1>Shoot Bookings &amp; Calendar</h1>
            <p>Monitor all scheduled fashion shoots, locations, times, and confirmation statuses across the platform.</p>
        </div>

        <?php if ($flash !== "") { ?>
            <div class="flash-msg <?php echo ($flash_type === 'ok') ? 'flash-ok' : 'flash-err'; ?>">
                <?php echo htmlspecialchars($flash); ?>
            </div>
        <?php } ?>

        <form method="GET" action="bookings.php" class="filter-bar">
            <div class="filter-group">
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search model, designer, location..." class="filter-input" style="min-width:280px;">
                <select name="status" class="filter-select">
                    <option value="all" <?php if ($statusFilter === 'all') echo 'selected'; ?>>Status: All</option>
                    <option value="confirmed" <?php if ($statusFilter === 'confirmed') echo 'selected'; ?>>Confirmed</option>
                    <option value="pending" <?php if ($statusFilter === 'pending') echo 'selected'; ?>>Pending</option>
                    <option value="cancelled" <?php if ($statusFilter === 'cancelled') echo 'selected'; ?>>Cancelled</option>
                </select>
                <button type="submit" class="btn btn-sm btn-dark">Filter</button>
                <?php if ($search !== '' || $statusFilter !== 'all') { ?>
                    <a href="bookings.php" class="btn btn-sm btn-ghost">Reset</a>
                <?php } ?>
            </div>
            <div style="font-size: 13px; color: #777;">
                Total <strong><?php echo count($rows); ?></strong> bookings
            </div>
        </form>

        <div class="cal-legend">
            <span><i class="legend-dot dot-confirmed"></i> Confirmed</span>
            <span><i class="legend-dot dot-pending"></i> Pending</span>
            <span><i class="legend-dot dot-cancelled"></i> Cancelled</span>
        </div>
        <?php renderMonthCalendar($calYear, $calMonth, $eventsByDay, 'bookings.php', ['status' => $statusFilter, 'search' => $search]); ?>

        <h3 style="font-family:var(--font-serif); font-size:20px; margin:34px 0 14px;">All Booking Records</h3>
        <?php if (empty($rows)) { ?>
            <div class="empty-state">No bookings found.</div>
        <?php } else { ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date &amp; Time</th>
                            <th>Designer</th>
                            <th>Model</th>
                            <th>Location</th>
                            <th>Project Details</th>
                            <th>Status</th>
                            <th>Update</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $b) { ?>
                        <tr>
                            <td style="color:#888; font-size:12px;">#<?php echo (int)$b['booking_id']; ?></td>
                            <td style="white-space:nowrap;">
                                <strong><?php echo htmlspecialchars(date('M j, Y', strtotime($b['shoot_date']))); ?></strong>
                                <div style="font-size:12px; color:#666;"><?php echo htmlspecialchars(date('g:i A', strtotime($b['shoot_time']))); ?></div>
                            </td>
                            <td><?php echo htmlspecialchars($b['designer_name'] ?? 'Unknown'); ?></td>
                            <td><?php echo htmlspecialchars($b['model_name'] ?? 'Unknown'); ?></td>
                            <td><?php echo htmlspecialchars($b['location']); ?></td>
                            <td style="max-width:240px; font-size:12.5px; color:#555;"><?php echo htmlspecialchars($b['project_details'] ?? ''); ?></td>
                            <td><span class="badge badge-<?php echo htmlspecialchars($b['status']); ?>"><?php echo htmlspecialchars(ucfirst($b['status'])); ?></span></td>
                            <td>
                                <form method="POST" onchange="this.submit();">
                                    <input type="hidden" name="booking_id" value="<?php echo (int)$b['booking_id']; ?>">
                                    <select name="new_status" class="filter-select" style="padding:5px 8px; font-size:11px;">
                                        <option value="pending" <?php if ($b['status'] === 'pending') echo 'selected'; ?>>Pending</option>
                                        <option value="confirmed" <?php if ($b['status'] === 'confirmed') echo 'selected'; ?>>Confirmed</option>
                                        <option value="cancelled" <?php if ($b['status'] === 'cancelled') echo 'selected'; ?>>Cancelled</option>
                                    </select>
                                </form>
                            </td>
                        </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>
</div>
</body>
</html>
