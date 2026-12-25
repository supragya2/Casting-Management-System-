<?php
session_start();
include('../config.php');
require_once('../admin/init_schema.php');
require_once('../includes/calendar.php');
ensureAdminSchema($conn);

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'designer') {
    header("Location: ../login.php");
    exit;
}

$designer_id = (int)$_SESSION['user_id'];
$flash = "";
$flash_type = "ok";

$calYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$calMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
if ($calMonth < 1 || $calMonth > 12) $calMonth = (int)date('n');
if ($calYear < 2000 || $calYear > 2100) $calYear = (int)date('Y');
$statusFilter = $_GET['status'] ?? 'all';

// Pre-fill from accepted collaboration link
$prefillModel = isset($_GET['model_id']) ? (int)$_GET['model_id'] : 0;
$prefillDesign = isset($_GET['design_id']) ? (int)$_GET['design_id'] : 0;
$prefillSourceType = $_GET['source_type'] ?? 'direct';
$prefillSourceId = isset($_GET['source_id']) ? (int)$_GET['source_id'] : 0;

// Handle Create / Update Booking Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_booking') {
        $model_id = (int)($_POST['model_id'] ?? 0);
        $design_id = (int)($_POST['design_id'] ?? 0);
        $design_id_sql = $design_id > 0 ? $design_id : null;
        $source_type = in_array($_POST['source_type'] ?? '', ['request', 'invitation', 'direct']) ? $_POST['source_type'] : 'direct';
        $source_id = (int)($_POST['source_id'] ?? 0);
        $shoot_date = trim($_POST['shoot_date'] ?? '');
        $shoot_time = trim($_POST['shoot_time'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $project_details = trim($_POST['project_details'] ?? '');

        if ($model_id <= 0 || $shoot_date === '' || $shoot_time === '' || $location === '') {
            $flash = "Please select a model, shooting date, shooting time, and location.";
            $flash_type = "err";
        } else {
            $created_by = 'designer';
            $status = 'pending';
            $stmt = mysqli_prepare($conn, "
                INSERT INTO bookings (designer_id, model_id, design_id, source_type, source_id, shoot_date, shoot_time, location, project_details, status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'iiisissssss', $designer_id, $model_id, $design_id_sql, $source_type, $source_id, $shoot_date, $shoot_time, $location, $project_details, $status, $created_by);
                if (mysqli_stmt_execute($stmt)) {
                    $flash = "Booking scheduled! Waiting for confirmation or confirm it below.";
                    $calYear = (int)date('Y', strtotime($shoot_date));
                    $calMonth = (int)date('n', strtotime($shoot_date));
                } else {
                    $flash = "Could not create booking: " . mysqli_error($conn);
                    $flash_type = "err";
                }
                mysqli_stmt_close($stmt);
            }
        }
    } elseif ($action === 'confirm' || $action === 'cancel') {
        $booking_id = (int)($_POST['booking_id'] ?? 0);
        $newStatus = ($action === 'confirm') ? 'confirmed' : 'cancelled';
        $stmt = mysqli_prepare($conn, "UPDATE bookings SET status = ? WHERE booking_id = ? AND designer_id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'sii', $newStatus, $booking_id, $designer_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $flash = "Booking marked as " . ucfirst($newStatus) . ".";
        }
    }
}

// Fetch accepted collaborations (requests & invitations) for quick dropdown
$acceptedCollabs = [];
$r1 = mysqli_query($conn, "
    SELECT 'request' AS src, r.request_id AS src_id, m.model_id, m.model_name, d.design_id, d.design_name
    FROM request r
    LEFT JOIN model m ON r.model_id = m.model_id
    LEFT JOIN design d ON r.design_id = d.design_id
    WHERE r.designer_id = $designer_id AND r.status = 'accepted'
    ORDER BY r.created_at DESC
");
if ($r1) while ($row = mysqli_fetch_assoc($r1)) $acceptedCollabs[] = $row;

$r2 = mysqli_query($conn, "
    SELECT 'invitation' AS src, i.invite_id AS src_id, m.model_id, m.model_name, d.design_id, d.design_name
    FROM invitation i
    LEFT JOIN model m ON i.model_id = m.model_id
    LEFT JOIN design d ON i.design_id = d.design_id
    WHERE i.designer_id = $designer_id AND i.status = 'accepted'
    ORDER BY i.created_at DESC
");
if ($r2) while ($row = mysqli_fetch_assoc($r2)) $acceptedCollabs[] = $row;

// All models & my designs for manual booking
$modelsRes = mysqli_query($conn, "SELECT model_id, model_name FROM model ORDER BY model_name ASC");
$designsRes = mysqli_query($conn, "SELECT design_id, design_name FROM design WHERE designer_id = $designer_id ORDER BY design_name ASC");

// Fetch all bookings for calendar + history
$allBookings = [];
$eventsByDay = [];
$stats = ['total' => 0, 'confirmed' => 0, 'pending' => 0, 'cancelled' => 0];

$bRes = mysqli_query($conn, "
    SELECT b.*, m.model_name, d.design_name
    FROM bookings b
    LEFT JOIN model m ON b.model_id = m.model_id
    LEFT JOIN design d ON b.design_id = d.design_id
    WHERE b.designer_id = $designer_id
    ORDER BY b.shoot_date DESC, b.shoot_time DESC
");
if ($bRes) {
    while ($b = mysqli_fetch_assoc($bRes)) {
        $allBookings[] = $b;
        $stats['total']++;
        if (isset($stats[$b['status']])) $stats[$b['status']]++;

        $d = $b['shoot_date'];
        $timeStr = date('g:i A', strtotime($b['shoot_time']));
        $eventsByDay[$d][] = [
            'label' => ($b['model_name'] ?? 'Model') . ($b['design_name'] ? ' — ' . $b['design_name'] : ''),
            'sub' => $timeStr . ' · ' . $b['location'],
            'class' => 'cal-ev-' . $b['status'],
            'title' => ucfirst($b['status']) . ' | ' . $timeStr . ' at ' . $b['location'] . ($b['project_details'] ? ' | ' . $b['project_details'] : '')
        ];
    }
}

$today = date('Y-m-d');
$filteredBookings = array_filter($allBookings, function($b) use ($statusFilter, $today) {
    if ($statusFilter === 'all') return true;
    if ($statusFilter === 'past') return $b['shoot_date'] < $today;
    return $b['status'] === $statusFilter;
});
?>
<!DOCTYPE html>
<html>
<head>
<title>Bookings &amp; Schedule - CastFlow</title>
<link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="app-shell">
<?php include('menu.php'); ?>
<div class="main" style="max-width:1320px;">
    <div class="page-head">
        <div class="eyebrow">Booking &amp; Scheduling</div>
        <h1>Shoot Bookings &amp; Calendar</h1>
        <p>Schedule shooting dates, times, locations, and project details with your confirmed models.</p>
    </div>

    <?php if ($flash !== "") { ?>
        <div class="flash-msg <?php echo ($flash_type === 'ok') ? 'flash-ok' : 'flash-err'; ?>">
            <?php echo htmlspecialchars($flash); ?>
        </div>
    <?php } ?>

    <div class="stat-row">
        <div class="stat-card"><div class="num"><?php echo $stats['total']; ?></div><div class="label">Total Bookings</div></div>
        <div class="stat-card"><div class="num" style="color:var(--ok);"><?php echo $stats['confirmed']; ?></div><div class="label">Confirmed Shoots</div></div>
        <div class="stat-card"><div class="num" style="color:#93700f;"><?php echo $stats['pending']; ?></div><div class="label">Pending Confirmation</div></div>
        <div class="stat-card"><div class="num" style="color:var(--danger);"><?php echo $stats['cancelled']; ?></div><div class="label">Cancelled</div></div>
    </div>

    <!-- Create Booking Form -->
    <div class="panel" style="max-width:100%; margin-bottom:34px;">
        <h3 style="font-family:var(--font-serif); font-size:20px; margin-bottom:6px;">Schedule a New Booking</h3>
        <p style="font-size:13px; color:#666; margin-bottom:18px;">Confirm a shoot date, time, location, and project brief once you and a model agree to collaborate.</p>

        <?php if (!empty($acceptedCollabs)) { ?>
            <div class="quick-collab-bar">
                <span style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:.4px; color:#555;">Quick-fill from accepted collaboration:</span>
                <?php foreach ($acceptedCollabs as $c) { ?>
                    <a class="chip-link" href="bookings.php?model_id=<?php echo (int)$c['model_id']; ?>&design_id=<?php echo (int)$c['design_id']; ?>&source_type=<?php echo urlencode($c['src']); ?>&source_id=<?php echo (int)$c['src_id']; ?>">
                        <?php echo htmlspecialchars(($c['model_name'] ?? 'Model') . ' · ' . ($c['design_name'] ?? 'Design')); ?>
                    </a>
                <?php } ?>
            </div>
        <?php } ?>

        <form class="form-grid" method="POST">
            <input type="hidden" name="action" value="create_booking">
            <input type="hidden" name="source_type" value="<?php echo htmlspecialchars($prefillSourceType); ?>">
            <input type="hidden" name="source_id" value="<?php echo $prefillSourceId; ?>">

            <div>
                <label>Model</label>
                <select name="model_id" required>
                    <option value="">Select a model</option>
                    <?php while ($m = mysqli_fetch_assoc($modelsRes)) { ?>
                        <option value="<?php echo (int)$m['model_id']; ?>" <?php if ($prefillModel === (int)$m['model_id']) echo 'selected'; ?>>
                            <?php echo htmlspecialchars($m['model_name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            <div>
                <label>Design (optional)</label>
                <select name="design_id">
                    <option value="">Select a design</option>
                    <?php while ($d = mysqli_fetch_assoc($designsRes)) { ?>
                        <option value="<?php echo (int)$d['design_id']; ?>" <?php if ($prefillDesign === (int)$d['design_id']) echo 'selected'; ?>>
                            <?php echo htmlspecialchars($d['design_name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            <div>
                <label>Shooting Date</label>
                <input type="date" name="shoot_date" required value="<?php echo htmlspecialchars(date('Y-m-d')); ?>">
            </div>
            <div>
                <label>Shooting Time</label>
                <input type="time" name="shoot_time" required value="10:00">
            </div>
            <div class="full">
                <label>Shooting Location</label>
                <input type="text" name="location" required placeholder="e.g. CastFlow Studio, Lazimpat, Kathmandu">
            </div>
            <div class="full">
                <label>Project Details</label>
                <textarea name="project_details" placeholder="Shoot concept, outfits, call time notes, photographer contact, makeup instructions..."></textarea>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-dark">Create Booking</button>
            </div>
        </form>
    </div>

    <!-- Calendar View -->
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
        <h3 style="font-family:var(--font-serif); font-size:21px;">Booking Calendar</h3>
        <div class="cal-legend" style="margin-bottom:0;">
            <span><i class="legend-dot dot-confirmed"></i> Confirmed</span>
            <span><i class="legend-dot dot-pending"></i> Pending</span>
            <span><i class="legend-dot dot-cancelled"></i> Cancelled</span>
        </div>
    </div>
    <?php renderMonthCalendar($calYear, $calMonth, $eventsByDay, 'bookings.php', ['status' => $statusFilter]); ?>

    <!-- Booking History -->
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin:38px 0 14px;">
        <h3 style="font-family:var(--font-serif); font-size:21px;">Booking History</h3>
        <div class="tab-container" style="margin-bottom:0; border-bottom:none; padding-bottom:0;">
            <?php foreach (['all' => 'All', 'confirmed' => 'Confirmed', 'pending' => 'Pending', 'cancelled' => 'Cancelled', 'past' => 'Past Shoots'] as $key => $label) { ?>
                <a class="tab-btn <?php if ($statusFilter === $key) echo 'active'; ?>" href="bookings.php?status=<?php echo $key; ?>&year=<?php echo $calYear; ?>&month=<?php echo $calMonth; ?>">
                    <?php echo $label; ?>
                </a>
            <?php } ?>
        </div>
    </div>

    <?php if (empty($filteredBookings)) { ?>
        <div class="empty-state">No bookings found for this filter.</div>
    <?php } else { ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>Model &amp; Design</th>
                        <th>Location</th>
                        <th>Project Details</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($filteredBookings as $b) { ?>
                    <tr>
                        <td style="white-space:nowrap;">
                            <strong><?php echo htmlspecialchars(date('M j, Y', strtotime($b['shoot_date']))); ?></strong>
                            <div style="font-size:12px; color:#666;"><?php echo htmlspecialchars(date('g:i A', strtotime($b['shoot_time']))); ?></div>
                        </td>
                        <td>
                            <strong><a href="model_view.php?id=<?php echo (int)$b['model_id']; ?>"><?php echo htmlspecialchars($b['model_name'] ?? 'Unknown'); ?></a></strong>
                            <div style="font-size:12px; color:#666;"><?php echo htmlspecialchars($b['design_name'] ?? 'General Shoot'); ?></div>
                        </td>
                        <td><?php echo htmlspecialchars($b['location']); ?></td>
                        <td style="max-width:260px; font-size:13px; color:#555;">
                            <?php echo !empty($b['project_details']) ? nl2br(htmlspecialchars($b['project_details'])) : '<span style="color:#999;">&mdash;</span>'; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo htmlspecialchars($b['status']); ?>">
                                <?php echo htmlspecialchars(ucfirst($b['status'])); ?>
                            </span>
                        </td>
                        <td style="text-align:right; white-space:nowrap;">
                            <?php if ($b['status'] === 'pending') { ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="booking_id" value="<?php echo (int)$b['booking_id']; ?>">
                                    <button type="submit" name="action" value="confirm" class="btn btn-sm btn-accept">Confirm</button>
                                    <button type="submit" name="action" value="cancel" class="btn btn-sm btn-danger" data-confirm="Cancel this booking?">Cancel</button>
                                </form>
                            <?php } elseif ($b['status'] === 'confirmed') { ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="booking_id" value="<?php echo (int)$b['booking_id']; ?>">
                                    <button type="submit" name="action" value="cancel" class="btn btn-sm btn-danger" data-confirm="Cancel this confirmed booking?">Cancel</button>
                                </form>
                            <?php } else { ?>
                                <span style="color:#999; font-size:12px;">Closed</span>
                            <?php } ?>
                        </td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>
</div>
<script src="../js/script.js"></script>
</body>
</html>
