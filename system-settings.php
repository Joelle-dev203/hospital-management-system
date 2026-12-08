<?php
// system-settings.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin-login.php");
    exit();
}

$conn = getConnection();
$admin_id = $_SESSION['admin_id'];

// Get admin information for header
$admin_query = "SELECT * FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($admin_query);
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin_result = $stmt->get_result();
$admin = $admin_result->fetch_assoc();

// Check if settings table exists, create if not
$settings_table_check = $conn->query("SHOW TABLES LIKE 'system_settings'");
if ($settings_table_check->num_rows == 0) {
    $create_settings_table = "
        CREATE TABLE system_settings (
            setting_id INT PRIMARY KEY AUTO_INCREMENT,
            setting_key VARCHAR(100) UNIQUE NOT NULL,
            setting_value TEXT,
            setting_type ENUM('text', 'number', 'boolean', 'json', 'time') DEFAULT 'text',
            description TEXT,
            updated_by INT,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (updated_by) REFERENCES admins(admin_id)
        )
    ";
    $conn->query($create_settings_table);
    
    // Insert default settings
    $default_settings = [
        ['hospital_name', 'Nexus Hospital', 'text', 'Hospital display name'],
        ['hospital_phone', '+237 123 456 789', 'text', 'Main contact number'],
        ['hospital_email', 'info@nexus.cm', 'text', 'General inquiries email'],
        ['hospital_address', '123 Health Avenue, Douala, Cameroon', 'text', 'Physical address'],
        ['currency', 'XAF', 'text', 'Default currency'],
        ['timezone', 'WAT', 'text', 'System timezone'],
        ['tax_rate', '19.25', 'number', 'Default tax rate percentage'],
        ['weekday_start', '08:00', 'time', 'Weekday opening time'],
        ['weekday_end', '18:00', 'time', 'Weekday closing time'],
        ['saturday_start', '09:00', 'time', 'Saturday opening time'],
        ['saturday_end', '14:00', 'time', 'Saturday closing time'],
        ['sunday_start', '10:00', 'time', 'Sunday opening time'],
        ['sunday_end', '12:00', 'time', 'Sunday closing time'],
        ['appointment_slot_duration', '30', 'number', 'Default appointment slot in minutes'],
        ['auto_invoice', '1', 'boolean', 'Enable automatic invoice generation'],
        ['insurance_verification', '1', 'boolean', 'Require insurance verification'],
        ['online_payments', '1', 'boolean', 'Allow online payments'],
        ['sms_reminders', '1', 'boolean', 'Send SMS appointment reminders'],
        ['email_reminders', '1', 'boolean', 'Send email appointment reminders'],
        ['whatsapp_notifications', '0', 'boolean', 'Send WhatsApp notifications'],
        ['reminder_hours', '2', 'number', 'Hours before appointment to send reminder'],
        ['2fa_staff', '1', 'boolean', 'Two-factor authentication for staff'],
        ['2fa_doctors', '1', 'boolean', 'Two-factor authentication for doctors'],
        ['2fa_admins', '1', 'boolean', 'Two-factor authentication for admins'],
        ['password_expiry_days', '90', 'number', 'Days before password expires'],
        ['session_timeout', '30', 'number', 'Session timeout in minutes'],
        ['auto_backup', '1', 'boolean', 'Enable automatic daily backup']
    ];
    
    $insert = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value, setting_type, description) VALUES (?, ?, ?, ?)");
    foreach ($default_settings as $setting) {
        $insert->bind_param("ssss", $setting[0], $setting[1], $setting[2], $setting[3]);
        $insert->execute();
    }
}

// Handle settings update
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    $section = $_POST['section'] ?? 'general';
    $updated = false;
    
    // Process different setting sections
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'setting_') === 0) {
            $setting_key = substr($key, 8); // Remove 'setting_' prefix
            $setting_value = mysqli_real_escape_string($conn, $value);
            
            $update = $conn->prepare("UPDATE system_settings SET setting_value = ?, updated_by = ? WHERE setting_key = ?");
            $update->bind_param("sis", $setting_value, $admin_id, $setting_key);
            if ($update->execute()) {
                $updated = true;
            }
        }
    }
    
    // Handle checkbox toggles (checkboxes don't send value when unchecked)
    $checkboxes = [
        'auto_invoice', 'insurance_verification', 'online_payments',
        'sms_reminders', 'email_reminders', 'whatsapp_notifications',
        '2fa_staff', '2fa_doctors', '2fa_admins', 'auto_backup'
    ];
    
    foreach ($checkboxes as $checkbox) {
        if (!isset($_POST['setting_' . $checkbox])) {
            $update = $conn->prepare("UPDATE system_settings SET setting_value = '0', updated_by = ? WHERE setting_key = ?");
            $update->bind_param("is", $admin_id, $checkbox);
            $update->execute();
            $updated = true;
        }
    }
    
    if ($updated) {
        $message = "Settings saved successfully!";
        $message_type = "success";
    } else {
        $message = "No changes were made.";
        $message_type = "info";
    }
}

// Get all settings
$settings = [];
$settings_result = $conn->query("SELECT setting_key, setting_value FROM system_settings");
while ($row = $settings_result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get audit logs (from audit_logs table if exists)
$audit_logs = [];
$audit_table_check = $conn->query("SHOW TABLES LIKE 'audit_logs'");
if ($audit_table_check->num_rows > 0) {
    $audit_query = "
        SELECT 
            al.*,
            a.username as admin_name
        FROM audit_logs al
        LEFT JOIN admins a ON al.user_id = a.admin_id
        ORDER BY al.created_at DESC
        LIMIT 20
    ";
    $audit_result = $conn->query($audit_query);
    while ($row = $audit_result->fetch_assoc()) {
        $audit_logs[] = $row;
    }
}

// Get last backup info (from a hypothetical backups table or file system)
$last_backup = '2026-03-10 03:00 AM';
$backup_size = '2.4 GB';

// Handle backup actions
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'backup') {
        // In a real system, you'd trigger a database backup here
        $message = "Backup started. This may take a few minutes.";
        $message_type = "success";
    } elseif ($_GET['action'] === 'restore') {
        $message = "Restore functionality requires manual intervention.";
        $message_type = "warning";
    } elseif ($_GET['action'] === 'export_logs') {
        // Export audit logs as CSV
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="audit_logs_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, ['ID', 'User', 'Action', 'Table', 'Record ID', 'Timestamp']);
        
        foreach ($audit_logs as $log) {
            fputcsv($output, [
                $log['log_id'],
                $log['admin_name'] ?? $log['user_type'] . ' ' . $log['user_id'],
                $log['action'],
                $log['table_name'],
                $log['record_id'],
                $log['created_at']
            ]);
        }
        fclose($output);
        exit();
    } elseif ($_GET['action'] === 'reset') {
        // This would be a dangerous operation - require confirmation
        $message = "System reset requires multiple confirmations. Operation cancelled.";
        $message_type = "error";
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · system settings</title>
    <!-- same fonts and icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Space Grotesk', sans-serif;
            background-color: #0b0f1c;
            color: #eef5ff;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        #canvas-bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            z-index: 0;
        }

        .glow-spot {
            position: fixed;
            width: 70vmax;
            height: 70vmax;
            border-radius: 50%;
            background: radial-gradient(circle at 30% 30%, rgba(180, 70, 255, 0.18), transparent 70%);
            top: -20vh;
            right: -10vw;
            z-index: 1;
            pointer-events: none;
        }
        
        .glow-spot2 {
            left: -10vw;
            bottom: -10vh;
            width: 60vmax;
            height: 60vmax;
            background: radial-gradient(circle, rgba(180, 70, 255, 0.12), transparent 70%);
            position: fixed;
            border-radius: 50%;
            z-index: 1;
        }

        .content {
            position: relative;
            z-index: 10;
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }

        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.2rem 0;
            border-bottom: 1px solid rgba(255,255,255,0.06);
            margin-bottom: 2rem;
        }

        .logo {
            font-size: 2rem;
            font-weight: 700;
            background: linear-gradient(130deg, #d4a0ff, #b46aff, #c084fc);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .admin-badge {
            background: rgba(180, 106, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(180, 106, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .admin-badge i {
            color: #b46aff;
        }

        .logout-btn {
            background: transparent;
            border: 1px solid #ff6b6b;
            color: #ffb3b3;
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
        }

        .logout-btn:hover {
            background: rgba(255, 107, 107, 0.1);
            border-color: #ff8a8a;
            color: white;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #8fa3d1;
            text-decoration: none;
            margin-bottom: 2rem;
            font-size: 1rem;
        }

        .back-link:hover {
            color: white;
            gap: 12px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .page-header h1 {
            font-size: 2.8rem;
            font-weight: 600;
            background: linear-gradient(145deg, #ffffff, #e0b0ff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .message {
            padding: 1rem 2rem;
            border-radius: 40px;
            margin-bottom: 2rem;
            text-align: center;
        }

        .message-success {
            background: rgba(74, 222, 128, 0.1);
            border: 1px solid #4ade80;
            color: #86efac;
        }

        .message-error {
            background: rgba(255, 107, 107, 0.1);
            border: 1px solid #ff6b6b;
            color: #ffb3b3;
        }

        .message-warning {
            background: rgba(255, 179, 77, 0.1);
            border: 1px solid #ffb34d;
            color: #ffb34d;
        }

        .message-info {
            background: rgba(77, 124, 255, 0.1);
            border: 1px solid #4d7cff;
            color: #9bb6ff;
        }

        .settings-container {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 2rem;
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 2rem;
        }

        .settings-sidebar {
            border-right: 1px solid #2a3650;
            padding-right: 2rem;
        }

        .settings-menu {
            list-style: none;
        }

        .settings-menu li {
            padding: 1rem 1.5rem;
            margin-bottom: 0.5rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            gap: 1rem;
            color: #9aafd4;
        }

        .settings-menu li i {
            width: 24px;
            color: #b46aff;
        }

        .settings-menu li:hover {
            background: rgba(180, 106, 255, 0.1);
            color: white;
        }

        .settings-menu li.active {
            background: #b46aff;
            color: white;
        }

        .settings-menu li.active i {
            color: white;
        }

        .settings-content {
            padding-left: 1rem;
        }

        .settings-section {
            display: none;
        }

        .settings-section.active {
            display: block;
        }

        .section-title {
            font-size: 1.5rem;
            color: #d3e5ff;
            margin-bottom: 2rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            color: #9aafd4;
            margin-bottom: 0.5rem;
        }

        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            background: #0b0f1c;
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 1rem 1.5rem;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }

        .form-group textarea {
            border-radius: 30px;
            resize: vertical;
            min-height: 100px;
        }

        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: #b46aff;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        .toggle-switch {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #0b0f1c;
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.5rem 1.5rem;
        }

        .toggle-switch input[type="checkbox"] {
            width: 50px;
            height: 25px;
            appearance: none;
            background: #2a3650;
            border-radius: 25px;
            position: relative;
            cursor: pointer;
            transition: 0.2s;
        }

        .toggle-switch input[type="checkbox"]:checked {
            background: #b46aff;
        }

        .toggle-switch input[type="checkbox"]::before {
            content: '';
            position: absolute;
            width: 21px;
            height: 21px;
            background: white;
            border-radius: 50%;
            top: 2px;
            left: 2px;
            transition: 0.2s;
        }

        .toggle-switch input[type="checkbox"]:checked::before {
            left: 27px;
        }

        .time-slot-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .time-slot {
            background: #0b0f1c;
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.8rem;
            text-align: center;
            cursor: pointer;
            transition: 0.2s;
        }

        .time-slot:hover {
            border-color: #b46aff;
        }

        .time-slot.selected {
            background: #b46aff;
            border-color: #b46aff;
        }

        .btn-primary {
            background: linear-gradient(145deg, #8f4acf, #6a2b9e);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.1rem;
            font-weight: 600;
            padding: 1rem 3rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-top: 2rem;
        }

        .btn-primary:hover {
            background: linear-gradient(145deg, #a45ae8, #7e3ab0);
            transform: scale(1.02);
        }

        .btn-secondary {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            margin-right: 1rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-secondary:hover {
            border-color: #b46aff;
            color: white;
        }

        .btn-danger {
            background: transparent;
            border: 2px solid #ff6b6b;
            color: #ffb3b3;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-danger:hover {
            background: rgba(255, 107, 107, 0.1);
            color: white;
        }

        .danger-zone {
            margin-top: 3rem;
            padding: 2rem;
            border: 2px solid #ff6b6b;
            border-radius: 40px;
            background: rgba(255, 107, 107, 0.05);
        }

        .danger-zone h3 {
            color: #ff6b6b;
            margin-bottom: 1rem;
        }

        @media (max-width: 900px) {
            .settings-container { grid-template-columns: 1fr; }
            .settings-sidebar { border-right: none; padding-right: 0; }
        }
    </style>
</head>
<body>
    <canvas id="canvas-bg"></canvas>
    <div class="glow-spot"></div>
    <div class="glow-spot2"></div>

    <div class="content">
        <nav class="navbar">
            <div class="logo">
                <i class="fas fa-stethoscope"></i> NEXUS ADMIN
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="admin-badge">
                    <i class="fas fa-shield-alt"></i>
                    <span><?php echo htmlspecialchars($admin['full_name'] ?? 'Admin'); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <a href="admin-dashboard.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header">
            <h1>system settings</h1>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php 
                    echo $message_type === 'success' ? 'fa-check-circle' : 
                        ($message_type === 'error' ? 'fa-exclamation-circle' : 
                        ($message_type === 'warning' ? 'fa-exclamation-triangle' : 'fa-info-circle')); 
                ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="settings-container">
            <!-- sidebar menu -->
            <div class="settings-sidebar">
                <ul class="settings-menu">
                    <li class="active" onclick="switchSection('general')">
                        <i class="fas fa-hospital"></i> general
                    </li>
                    <li onclick="switchSection('hours')">
                        <i class="fas fa-clock"></i> working hours
                    </li>
                    <li onclick="switchSection('billing')">
                        <i class="fas fa-file-invoice"></i> billing
                    </li>
                    <li onclick="switchSection('notifications')">
                        <i class="fas fa-bell"></i> notifications
                    </li>
                    <li onclick="switchSection('security')">
                        <i class="fas fa-shield-alt"></i> security
                    </li>
                    <li onclick="switchSection('backup')">
                        <i class="fas fa-database"></i> backup
                    </li>
                    <li onclick="switchSection('audit')">
                        <i class="fas fa-history"></i> audit logs
                    </li>
                </ul>
            </div>

            <!-- content area -->
            <div class="settings-content">
                <form method="POST" action="">
                    <input type="hidden" name="section" id="current_section" value="general">
                    
                    <!-- general settings -->
                    <div id="general" class="settings-section active">
                        <h2 class="section-title">general hospital settings</h2>
                        
                        <div class="form-group">
                            <label>hospital name</label>
                            <input type="text" name="setting_hospital_name" value="<?php echo htmlspecialchars($settings['hospital_name'] ?? 'Nexus Hospital'); ?>">
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label>phone</label>
                                <input type="text" name="setting_hospital_phone" value="<?php echo htmlspecialchars($settings['hospital_phone'] ?? '+237 123 456 789'); ?>">
                            </div>
                            <div class="form-group">
                                <label>email</label>
                                <input type="email" name="setting_hospital_email" value="<?php echo htmlspecialchars($settings['hospital_email'] ?? 'info@nexus.cm'); ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>address</label>
                            <textarea name="setting_hospital_address"><?php echo htmlspecialchars($settings['hospital_address'] ?? '123 Health Avenue, Douala, Cameroon'); ?></textarea>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label>currency</label>
                                <select name="setting_currency">
                                    <option value="XAF" <?php echo ($settings['currency'] ?? 'XAF') === 'XAF' ? 'selected' : ''; ?>>XAF - Central African CFA</option>
                                    <option value="USD" <?php echo ($settings['currency'] ?? '') === 'USD' ? 'selected' : ''; ?>>USD - US Dollar</option>
                                    <option value="EUR" <?php echo ($settings['currency'] ?? '') === 'EUR' ? 'selected' : ''; ?>>EUR - Euro</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>timezone</label>
                                <select name="setting_timezone">
                                    <option value="WAT" <?php echo ($settings['timezone'] ?? 'WAT') === 'WAT' ? 'selected' : ''; ?>>WAT - West Africa Time</option>
                                    <option value="GMT" <?php echo ($settings['timezone'] ?? '') === 'GMT' ? 'selected' : ''; ?>>GMT - Greenwich Mean Time</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- working hours -->
                    <div id="hours" class="settings-section">
                        <h2 class="section-title">working hours</h2>

                        <div class="form-group">
                            <label>weekday hours</label>
                            <div class="form-row">
                                <input type="time" name="setting_weekday_start" value="<?php echo htmlspecialchars($settings['weekday_start'] ?? '08:00'); ?>">
                                <span style="align-self: center;">to</span>
                                <input type="time" name="setting_weekday_end" value="<?php echo htmlspecialchars($settings['weekday_end'] ?? '18:00'); ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>saturday hours</label>
                            <div class="form-row">
                                <input type="time" name="setting_saturday_start" value="<?php echo htmlspecialchars($settings['saturday_start'] ?? '09:00'); ?>">
                                <span style="align-self: center;">to</span>
                                <input type="time" name="setting_saturday_end" value="<?php echo htmlspecialchars($settings['saturday_end'] ?? '14:00'); ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>sunday hours</label>
                            <div class="form-row">
                                <input type="time" name="setting_sunday_start" value="<?php echo htmlspecialchars($settings['sunday_start'] ?? '10:00'); ?>">
                                <span style="align-self: center;">to</span>
                                <input type="time" name="setting_sunday_end" value="<?php echo htmlspecialchars($settings['sunday_end'] ?? '12:00'); ?>">
                            </div>
                        </div>

                        <h3 style="margin: 2rem 0 1rem;">appointment slots</h3>
                        <div class="form-group">
                            <label>slot duration (minutes)</label>
                            <input type="number" name="setting_appointment_slot_duration" value="<?php echo htmlspecialchars($settings['appointment_slot_duration'] ?? '30'); ?>" min="15" step="5">
                        </div>
                    </div>

                    <!-- billing settings -->
                    <div id="billing" class="settings-section">
                        <h2 class="section-title">billing settings</h2>

                        <div class="form-group">
                            <label>tax rate (%)</label>
                            <input type="number" name="setting_tax_rate" value="<?php echo htmlspecialchars($settings['tax_rate'] ?? '19.25'); ?>" step="0.01">
                        </div>

                        <div class="toggle-switch">
                            <span>enable automatic invoice generation</span>
                            <input type="checkbox" name="setting_auto_invoice" value="1" <?php echo ($settings['auto_invoice'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>

                        <div class="toggle-switch" style="margin-top: 1rem;">
                            <span>require insurance verification</span>
                            <input type="checkbox" name="setting_insurance_verification" value="1" <?php echo ($settings['insurance_verification'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>

                        <div class="toggle-switch" style="margin-top: 1rem;">
                            <span>allow online payments</span>
                            <input type="checkbox" name="setting_online_payments" value="1" <?php echo ($settings['online_payments'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <!-- notifications -->
                    <div id="notifications" class="settings-section">
                        <h2 class="section-title">notification settings</h2>

                        <div class="toggle-switch">
                            <span>SMS reminders</span>
                            <input type="checkbox" name="setting_sms_reminders" value="1" <?php echo ($settings['sms_reminders'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>

                        <div class="toggle-switch" style="margin-top: 1rem;">
                            <span>email reminders</span>
                            <input type="checkbox" name="setting_email_reminders" value="1" <?php echo ($settings['email_reminders'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>

                        <div class="toggle-switch" style="margin-top: 1rem;">
                            <span>whatsapp notifications</span>
                            <input type="checkbox" name="setting_whatsapp_notifications" value="1" <?php echo ($settings['whatsapp_notifications'] ?? '0') == '1' ? 'checked' : ''; ?>>
                        </div>

                        <div class="form-group" style="margin-top: 2rem;">
                            <label>reminder timing (hours before)</label>
                            <select name="setting_reminder_hours">
                                <option value="1" <?php echo ($settings['reminder_hours'] ?? '2') == '1' ? 'selected' : ''; ?>>1 hour</option>
                                <option value="2" <?php echo ($settings['reminder_hours'] ?? '2') == '2' ? 'selected' : ''; ?>>2 hours</option>
                                <option value="4" <?php echo ($settings['reminder_hours'] ?? '2') == '4' ? 'selected' : ''; ?>>4 hours</option>
                                <option value="24" <?php echo ($settings['reminder_hours'] ?? '2') == '24' ? 'selected' : ''; ?>>24 hours</option>
                            </select>
                        </div>
                    </div>

                    <!-- security -->
                    <div id="security" class="settings-section">
                        <h2 class="section-title">security settings</h2>

                        <div class="toggle-switch">
                            <span>two-factor authentication for staff</span>
                            <input type="checkbox" name="setting_2fa_staff" value="1" <?php echo ($settings['2fa_staff'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>

                        <div class="toggle-switch" style="margin-top: 1rem;">
                            <span>two-factor authentication for doctors</span>
                            <input type="checkbox" name="setting_2fa_doctors" value="1" <?php echo ($settings['2fa_doctors'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>

                        <div class="toggle-switch" style="margin-top: 1rem;">
                            <span>two-factor authentication for admins</span>
                            <input type="checkbox" name="setting_2fa_admins" value="1" <?php echo ($settings['2fa_admins'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>

                        <div class="form-group" style="margin-top: 2rem;">
                            <label>password expiry (days)</label>
                            <input type="number" name="setting_password_expiry_days" value="<?php echo htmlspecialchars($settings['password_expiry_days'] ?? '90'); ?>">
                        </div>

                        <div class="form-group">
                            <label>session timeout (minutes)</label>
                            <input type="number" name="setting_session_timeout" value="<?php echo htmlspecialchars($settings['session_timeout'] ?? '30'); ?>">
                        </div>
                    </div>

                    <!-- backup -->
                    <div id="backup" class="settings-section">
                        <h2 class="section-title">backup & restore</h2>

                        <div style="background: #0b0f1c; border-radius: 40px; padding: 2rem; text-align: center; margin-bottom: 2rem;">
                            <i class="fas fa-database" style="font-size: 3rem; color: #b46aff; margin-bottom: 1rem;"></i>
                            <p>last backup: <?php echo $last_backup; ?></p>
                            <p style="color: #9aafd4; margin-top: 0.5rem;">size: <?php echo $backup_size; ?></p>
                        </div>

                        <div style="display: flex; gap: 1rem;">
                            <a href="?action=backup" class="btn-primary" style="text-decoration: none;">
                                <i class="fas fa-cloud-upload-alt"></i> backup now
                            </a>
                            <a href="?action=restore" class="btn-secondary" style="text-decoration: none;" onclick="return confirm('Restore from backup? This will overwrite current data.')">
                                <i class="fas fa-cloud-download-alt"></i> restore
                            </a>
                        </div>

                        <div class="toggle-switch" style="margin-top: 2rem;">
                            <span>automatic daily backup</span>
                            <input type="checkbox" name="setting_auto_backup" value="1" <?php echo ($settings['auto_backup'] ?? '1') == '1' ? 'checked' : ''; ?>>
                        </div>
                    </div>

                    <!-- audit logs -->
                    <div id="audit" class="settings-section">
                        <h2 class="section-title">audit logs</h2>

                        <div style="background: #0b0f1c; border-radius: 40px; padding: 1rem; max-height: 400px; overflow-y: auto;">
                            <?php if (empty($audit_logs)): ?>
                                <div style="padding: 2rem; text-align: center; color: #8a9fd1;">No audit logs found</div>
                            <?php else: ?>
                                <?php foreach ($audit_logs as $log): ?>
                                <div style="padding: 1rem; border-bottom: 1px solid #2a3650;">
                                    <div style="display: flex; justify-content: space-between;">
                                        <span><i class="fas fa-user-shield"></i> <?php echo htmlspecialchars($log['admin_name'] ?? $log['user_type'] ?? 'System'); ?></span>
                                        <span style="color: #8a9fd1;"><?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?></span>
                                    </div>
                                    <div style="color: #b46aff;"><?php echo htmlspecialchars($log['action'] . ' on ' . $log['table_name']); ?></div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <a href="?action=export_logs" class="btn-secondary" style="margin-top: 1rem; display: inline-block;">
                            <i class="fas fa-download"></i> export logs
                        </a>
                    </div>

                    <!-- save button for all sections -->
                    <button type="submit" name="save_settings" class="btn-primary">
                        <i class="fas fa-save"></i> save changes
                    </button>
                </form>
            </div>
        </div>

        <!-- danger zone -->
        <div class="danger-zone">
            <h3><i class="fas fa-exclamation-triangle"></i> danger zone</h3>
            <p style="margin-bottom: 1.5rem; color: #ffb3b3;">These actions are irreversible. Please proceed with caution.</p>
            <a href="?action=reset" class="btn-danger" onclick="return confirm('⚠️ WARNING: This will delete ALL hospital data. Are you absolutely sure?')">
                <i class="fas fa-trash-alt"></i> reset all data
            </a>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script>
        // Three.js background
        (function initThree() {
            const canvas = document.getElementById('canvas-bg');
            const scene = new THREE.Scene();
            const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
            camera.position.z = 30;
            const renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true });
            renderer.setSize(window.innerWidth, window.innerHeight);
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));

            const particlesGeometry = new THREE.BufferGeometry();
            const posArray = new Float32Array(2000 * 3);
            for(let i = 0; i < 2000 * 3; i += 3) {
                posArray[i] = (Math.random() - 0.5) * 100;
                posArray[i+1] = (Math.random() - 0.5) * 70;
                posArray[i+2] = (Math.random() - 0.5) * 60;
            }
            particlesGeometry.setAttribute('position', new THREE.BufferAttribute(posArray, 3));
            const particlesMaterial = new THREE.PointsMaterial({ color: 0xb46aff, size: 0.2, transparent: true, opacity: 0.5, blending: THREE.AdditiveBlending });
            const particlesMesh = new THREE.Points(particlesGeometry, particlesMaterial);
            scene.add(particlesMesh);

            function animate() {
                requestAnimationFrame(animate);
                particlesMesh.rotation.y += 0.0003;
                renderer.render(scene, camera);
            }
            animate();

            window.addEventListener('resize', () => {
                camera.aspect = window.innerWidth / window.innerHeight;
                camera.updateProjectionMatrix();
                renderer.setSize(window.innerWidth, window.innerHeight);
            });
        })();

        // Switch settings section
        function switchSection(section) {
            document.querySelectorAll('.settings-menu li').forEach(item => item.classList.remove('active'));
            document.querySelectorAll('.settings-section').forEach(s => s.classList.remove('active'));
            
            event.target.closest('li').classList.add('active');
            document.getElementById(section).classList.add('active');
            document.getElementById('current_section').value = section;
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>