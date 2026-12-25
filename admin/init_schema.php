<?php
// Ensures admin table, required columns, and default admin account exist.
if (!function_exists('ensureAdminSchema')) {
    function ensureAdminSchema($conn) {
        static $checked = false;
        if ($checked || !$conn) return;
        $checked = true;

        $addCol = function($tbl, $col, $def) use ($conn) {
            $q = @mysqli_query($conn, "SHOW COLUMNS FROM `$tbl` LIKE '$col'");
            if ($q && mysqli_num_rows($q) == 0) {
                @mysqli_query($conn, "ALTER TABLE `$tbl` ADD `$col` $def");
            }
        };

        $addCol('model', 'is_verified', "TINYINT(1) NOT NULL DEFAULT 0");
        $addCol('designer', 'is_verified', "TINYINT(1) NOT NULL DEFAULT 0");
        $addCol('request', 'is_verified', "TINYINT(1) NOT NULL DEFAULT 0");
        $addCol('invitation', 'is_verified', "TINYINT(1) NOT NULL DEFAULT 0");
        $addCol('model', 'created_at', "TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        $addCol('designer', 'created_at', "TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        $addCol('designer', 'accepting_applications', "TINYINT(1) NOT NULL DEFAULT 1");
        $addCol('model_availability', 'shoot_time', "TIME DEFAULT NULL");
        $addCol('model_availability', 'location', "VARCHAR(255) DEFAULT NULL");

        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS bookings (
            booking_id INT AUTO_INCREMENT PRIMARY KEY,
            designer_id INT NOT NULL,
            model_id INT NOT NULL,
            design_id INT DEFAULT NULL,
            source_type VARCHAR(20) DEFAULT 'direct',
            source_id INT DEFAULT NULL,
            shoot_date DATE NOT NULL,
            shoot_time TIME NOT NULL,
            location VARCHAR(255) NOT NULL,
            project_details TEXT,
            status VARCHAR(20) DEFAULT 'pending',
            created_by VARCHAR(20) DEFAULT 'designer',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");

        @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS admin (
            admin_id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(100) NOT NULL UNIQUE,
            email VARCHAR(150) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            full_name VARCHAR(100) NOT NULL,
            role VARCHAR(50) DEFAULT 'admin',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        // Seed default admin account if the admin table is empty
        $countRes = @mysqli_query($conn, "SELECT COUNT(*) FROM admin");
        $adminCount = ($countRes) ? (int)mysqli_fetch_row($countRes)[0] : 0;
        if ($adminCount === 0) {
            $defaultHash = password_hash('admin123', PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO admin (username, email, password, full_name, role) VALUES (?, ?, ?, ?, ?)");
            if ($stmt) {
                $u = 'admin';
                $e = 'admin@castflow.com';
                $n = 'Super Administrator';
                $r = 'superadmin';
                mysqli_stmt_bind_param($stmt, 'sssss', $u, $e, $defaultHash, $n, $r);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
    }
}
?>
