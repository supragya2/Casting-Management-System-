<?php
session_start();
include('../config.php');
require_once('../admin/init_schema.php');
require_once('../includes/calendar.php');
ensureAdminSchema($conn);

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'model') {
    header("Location: ../login.php");
    exit;
}

$id = (int)$_SESSION['user_id'];
$flash = "";
$flash_type = "ok";

// Selected month/year for calendar
$calYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$calMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
if ($calMonth < 1 || $calMonth > 12) $calMonth = (int)date('n');
if ($calYear < 2000 || $calYear > 2100) $calYear = (int)date('Y');

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $date = trim($_POST['date'] ?? '');
    $shoot_time = trim($_POST['shoot_time'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $status = ($_POST['status'] ?? 'available') === 'unavailable' ? 'unavailable' : 'available';
    $limitation = trim($_POST['limitation'] ?? '');

    if ($date === '') {
        $flash = "Please select a shooting date.";
        $flash_type = "err";
    } else {
        $timeVal = ($shoot_time !== '') ? $shoot_time : null;
        $locVal = ($location !== '') ? $location : null;
        $stmt = mysqli_prepare($conn, "INSERT INTO model_availability (model_id, avail_date, shoot_time, location, status, limitation) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'isssss', $id, $date, $timeVal, $locVal, $status, $limitation);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            header("Location: availability.php?saved=1&year=" . (int)date('Y', strtotime($date)) . "&month=" . (int)date('n', strtotime($date)));
            exit;
        }
    }
}

if (isset($_GET['saved'])) {
    $flash = "Availability slot saved to your calendar.";
}

if (isset($_GET['delete'])) {
    $aid = (int)$_GET['delete'];
    $stmt = mysqli_prepare($conn, "DELETE FROM model_availability WHERE availability_id = ? AND model_id = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ii', $aid, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    header("Location: availability.php?deleted=1&year=$calYear&month=$calMonth");
    exit;
}

if (isset($_GET['deleted'])) {
    $flash = "Availability slot removed.";
}

// Fetch availability rows
$stmt = mysqli_prepare($conn, "SELECT * FROM model_availability WHERE model_id = ? ORDER BY avail_date ASC, shoot_time ASC");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$rowsRes = mysqli_stmt_get_result($stmt);
$availRows = [];
$eventsByDay = [];

while ($r = mysqli_fetch_assoc($rowsRes)) {
    $availRows[] = $r;
    $d = $r['avail_date'];
    $timeText = !empty($r['shoot_time']) ? date('g:i A', strtotime($r['shoot_time'])) : 'All day';
    $locText = !empty($r['location']) ? $r['location'] : '';
    $sub = $timeText . ($locText !== '' ? ' · ' . $locText : '');
    $isAvail = (strtolower($r['status']) === 'available');
    $eventsByDay[$d][] = [
        'label' => $isAvail ? 'Available' : 'Unavailable',
        'sub' => $sub,
        'class' => $isAvail ? 'cal-ev-available' : 'cal-ev-unavailable',
        'title' => ucfirst($r['status']) . ' — ' . $sub . (!empty($r['limitation']) ? ' (' . $r['limitation'] . ')' : '')
    ];
}
mysqli_stmt_close($stmt);

// Also overlay confirmed/pending bookings onto the availability calendar
$bStmt = mysqli_prepare($conn, "
    SELECT b.*, ds.designer_name
    FROM bookings b
    LEFT JOIN designer ds ON b.designer_id = ds.designer_id
    WHERE b.model_id = ? AND b.status IN ('confirmed', 'pending')
    ORDER BY b.shoot_date ASC, b.shoot_time ASC
");
mysqli_stmt_bind_param($bStmt, 'i', $id);
mysqli_stmt_execute($bStmt);
$bRes = mysqli_stmt_get_result($bStmt);
while ($b = mysqli_fetch_assoc($bRes)) {
    $d = $b['shoot_date'];
    $t = date('g:i A', strtotime($b['shoot_time']));
    $eventsByDay[$d][] = [
        'label' => 'Shoot: ' . ($b['designer_name'] ?? 'Booking'),
        'sub' => $t . ' · ' . $b['location'],
        'class' => ($b['status'] === 'confirmed') ? 'cal-ev-confirmed' : 'cal-ev-pending',
        'title' => ucfirst($b['status']) . ' Booking with ' . ($b['designer_name'] ?? 'Designer') . ' at ' . $t . ' — ' . $b['location']
    ];
}
mysqli_stmt_close($bStmt);
?>
<!DOCTYPE html>
<html>
<head>
<title>My Availability - CastFlow</title>
<link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="app-shell">
<?php include('menu.php'); ?>
<div class="main">
    <div class="page-head">
        <div class="eyebrow">Schedule &amp; Shoots</div>
        <h1>My Availability Calendar</h1>
        <p>Set your available shooting dates, times, and locations so designers know when to book you.</p>
    </div>

    <?php if ($flash !== "") { ?>
        <div class="flash-msg <?php echo ($flash_type === 'ok') ? 'flash-ok' : 'flash-err'; ?>">
            <?php echo htmlspecialchars($flash); ?>
        </div>
    <?php } ?>

    <div class="panel" style="margin-bottom:32px; max-width:760px;">
        <h3 style="font-family:var(--font-serif); font-size:19px; margin-bottom:14px;">Add Availability Slot</h3>
        <form class="form-grid" method="POST">
            <div>
                <label>Shooting Date</label>
                <input type="date" name="date" required value="<?php echo htmlspecialchars(date('Y-m-d')); ?>">
            </div>
            <div>
                <label>Shooting Time</label>
                <input type="time" name="shoot_time" placeholder="e.g. 10:00">
            </div>
            <div>
                <label>Shooting Location</label>
                <input type="text" name="location" placeholder="e.g. Kathmandu Studio / Pokhara">
            </div>
            <div>
                <label>Status</label>
                <select name="status">
                    <option value="available">Available</option>
                    <option value="unavailable">Unavailable</option>
                </select>
            </div>
            <div class="full">
                <label>Notes / Limitations (optional)</label>
                <input type="text" name="limitation" placeholder="e.g. Available for indoor editorial shoots only">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-dark">Add to Calendar</button>
            </div>
        </form>
    </div>

    <div class="cal-legend">
        <span><i class="legend-dot dot-available"></i> Available</span>
        <span><i class="legend-dot dot-unavailable"></i> Unavailable</span>
        <span><i class="legend-dot dot-confirmed"></i> Confirmed Booking</span>
        <span><i class="legend-dot dot-pending"></i> Pending Booking</span>
    </div>

    <?php renderMonthCalendar($calYear, $calMonth, $eventsByDay, 'availability.php'); ?>

    <h3 style="font-family:var(--font-serif); font-size:20px; margin:34px 0 14px;">All Availability Slots</h3>

    <?php if (empty($availRows)) { ?>
        <div class="empty-state">No dates added yet. Add a shooting date, time, and location above.</div>
    <?php } else { ?>
        <div class="table-wrap">
        <table class="data-table">
            <tr><th>Date</th><th>Shooting Time</th><th>Location</th><th>Status</th><th>Notes</th><th></th></tr>
            <?php foreach ($availRows as $r) { ?>
            <tr>
                <td><strong><?php echo htmlspecialchars(date('M j, Y', strtotime($r['avail_date']))); ?></strong></td>
                <td><?php echo !empty($r['shoot_time']) ? htmlspecialchars(date('g:i A', strtotime($r['shoot_time']))) : '<span style="color:#999;">All day</span>'; ?></td>
                <td><?php echo !empty($r['location']) ? htmlspecialchars($r['location']) : '<span style="color:#999;">Any location</span>'; ?></td>
                <td><span class="badge badge-<?php echo htmlspecialchars(strtolower($r['status'])); ?>"><?php echo htmlspecialchars(ucfirst($r['status'])); ?></span></td>
                <td><?php echo htmlspecialchars($r['limitation'] ?? ''); ?></td>
                <td><a href="availability.php?delete=<?php echo (int)$r['availability_id']; ?>&year=<?php echo $calYear; ?>&month=<?php echo $calMonth; ?>" class="btn btn-sm btn-danger" data-confirm="Remove this availability slot?">Delete</a></td>
            </tr>
            <?php } ?>
        </table>
        </div>
    <?php } ?>
</div>
</div>
<script src="../js/script.js"></script>
</body>
</html>
