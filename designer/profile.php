<?php
session_start();
include('../config.php');
require_once('../admin/init_schema.php');
ensureAdminSchema($conn);

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'designer') {
    header("Location: ../login.php");
    exit;
}

$id = (int)$_SESSION['user_id'];
$saved = isset($_GET['saved']);

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $name = trim($_POST['designer_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $experience = trim($_POST['experience'] ?? '');
    $bio = trim($_POST['bio'] ?? '');
    $accepting = isset($_POST['accepting_applications']) ? 1 : 0;

    $stmt = mysqli_prepare($conn, "UPDATE designer SET designer_name=?, phone=?, experience=?, bio=?, accepting_applications=? WHERE designer_id = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ssssii', $name, $phone, $experience, $bio, $accepting, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    $_SESSION['name'] = $name;
    header("Location: profile.php?saved=1");
    exit;
}

$result = mysqli_query($conn, "SELECT * FROM designer WHERE designer_id = $id");
$designer = mysqli_fetch_assoc($result);
$isAccepting = !isset($designer['accepting_applications']) || (int)$designer['accepting_applications'] === 1;
?>
<!DOCTYPE html>
<html>
<head>
<title>My Profile - CastFlow</title>
<link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="app-shell">
<?php include('menu.php'); ?>
<div class="main">
    <div class="page-head">
        <div class="eyebrow">Account &amp; Availability</div>
        <h1>My Profile</h1>
        <p>Manage your studio details and control whether models can apply to your designs.</p>
    </div>

    <?php if ($saved) { ?>
        <div class="flash-msg flash-ok">Profile and application availability updated.</div>
    <?php } ?>

    <div class="panel">
        <form class="form-grid" method="POST">
            <div class="full"><label>Studio / Designer Name</label>
                <input type="text" name="designer_name" required value="<?php echo htmlspecialchars($designer['designer_name'] ?? ''); ?>"></div>
            <div><label>Email</label>
                <input type="text" value="<?php echo htmlspecialchars($designer['email'] ?? ''); ?>" disabled></div>
            <div><label>Phone</label>
                <input type="text" name="phone" value="<?php echo htmlspecialchars($designer['phone'] ?? ''); ?>"></div>
            <div class="full"><label>Experience</label>
                <input type="text" name="experience" value="<?php echo htmlspecialchars($designer['experience'] ?? ''); ?>"></div>
            <div class="full"><label>Bio</label>
                <textarea name="bio"><?php echo htmlspecialchars($designer['bio'] ?? ''); ?></textarea></div>
            <div class="full">
                <label class="toggle-card">
                    <input type="checkbox" name="accepting_applications" value="1" <?php if ($isAccepting) echo 'checked'; ?>>
                    <div>
                        <strong>Currently Accepting Model Applications</strong>
                        <div class="toggle-sub">
                            <?php if ($isAccepting) { ?>
                                <span class="badge badge-available">Open for Applications</span> Models can request to walk for your designs.
                            <?php } else { ?>
                                <span class="badge badge-unavailable">Closed</span> Models will see that you are not currently accepting applications.
                            <?php } ?>
                        </div>
                    </div>
                </label>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-dark">Save Changes</button>
            </div>
        </form>
    </div>
</div>
</div>
<script src="../js/script.js"></script>
</body>
</html>
