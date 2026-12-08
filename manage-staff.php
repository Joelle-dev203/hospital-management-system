<?php
// manage-staff.php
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

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$admin_id = $_SESSION['admin_id'];

// Get admin information for header
$admin_query = "SELECT * FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($admin_query);
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin_result = $stmt->get_result();
$admin = $admin_result->fetch_assoc();

// Handle Add Staff/Doctor Form Submission
$message = '';
$message_type = '';

if (isset($_POST['add_staff'])) {
    $role = mysqli_real_escape_string($conn, $_POST['role']);
    $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
    $last_name = mysqli_real_escape_string($conn, $_POST['last_name']);
    $department_id = !empty($_POST['department_id']) ? intval($_POST['department_id']) : null;
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $hire_date = $_POST['hire_date'];
    
    // First, let's check if the role column is ENUM and convert it to VARCHAR if needed
    $check_column = $conn->query("SHOW COLUMNS FROM staff LIKE 'role'");
    $column_info = $check_column->fetch_assoc();
    
    // If it's ENUM, convert to VARCHAR to avoid truncation errors
    if (strpos($column_info['Type'], 'enum') !== false) {
        $conn->query("ALTER TABLE staff MODIFY COLUMN role VARCHAR(50) NOT NULL DEFAULT 'other'");
    }
    
    // Check if role is doctor
    if ($role === 'doctor') {
        // Insert into doctors table
        $doctor_unique_id = 'D-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        $specialization = mysqli_real_escape_string($conn, $_POST['specialization'] ?? 'General');
        $license_number = mysqli_real_escape_string($conn, $_POST['license_number'] ?? 'LIC-' . mt_rand(10000, 99999));
        
        $sql = "INSERT INTO doctors (
            doctor_unique_id, first_name, last_name, specialization, 
            department_id, phone, email, license_number, joining_date, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            "ssssissss",
            $doctor_unique_id,
            $first_name,
            $last_name,
            $specialization,
            $department_id,
            $phone,
            $email,
            $license_number,
            $hire_date
        );
        
        if ($stmt->execute()) {
            $message = "Doctor added successfully! ID: " . $doctor_unique_id;
            $message_type = "success";
        } else {
            $message = "Error adding doctor: " . $stmt->error;
            $message_type = "error";
        }
    } else {
        // Insert into staff table
        $staff_unique_id = 'S-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        
        $sql = "INSERT INTO staff (
            staff_unique_id, first_name, last_name, role, department_id, 
            phone, email, hire_date, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            "ssssisss",
            $staff_unique_id,
            $first_name,
            $last_name,
            $role,
            $department_id,
            $phone,
            $email,
            $hire_date
        );
        
        if ($stmt->execute()) {
            $message = "Staff member added successfully! ID: " . $staff_unique_id;
            $message_type = "success";
        } else {
            $message = "Error adding staff: " . $stmt->error;
            $message_type = "error";
        }
    }
}

// Handle AJAX requests for edit/delete
if (isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_POST['ajax'] === 'edit_staff') {
        $staff_id = intval($_POST['staff_id']);
        $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
        $last_name = mysqli_real_escape_string($conn, $_POST['last_name']);
        $role = mysqli_real_escape_string($conn, $_POST['role']);
        $department_id = !empty($_POST['department_id']) ? intval($_POST['department_id']) : null;
        $phone = mysqli_real_escape_string($conn, $_POST['phone']);
        $email = mysqli_real_escape_string($conn, $_POST['email']);
        $status = mysqli_real_escape_string($conn, $_POST['status']);
        
        $sql = "UPDATE staff SET 
                first_name = ?, last_name = ?, role = ?, 
                department_id = ?, phone = ?, email = ?, status = ?
                WHERE staff_id = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssisssi", $first_name, $last_name, $role, $department_id, $phone, $email, $status, $staff_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Staff updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
    
    if ($_POST['ajax'] === 'edit_doctor') {
        $doctor_id = intval($_POST['doctor_id']);
        $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
        $last_name = mysqli_real_escape_string($conn, $_POST['last_name']);
        $specialization = mysqli_real_escape_string($conn, $_POST['specialization']);
        $department_id = !empty($_POST['department_id']) ? intval($_POST['department_id']) : null;
        $phone = mysqli_real_escape_string($conn, $_POST['phone']);
        $email = mysqli_real_escape_string($conn, $_POST['email']);
        $status = mysqli_real_escape_string($conn, $_POST['status']);
        
        $sql = "UPDATE doctors SET 
                first_name = ?, last_name = ?, specialization = ?, 
                department_id = ?, phone = ?, email = ?, status = ?
                WHERE doctor_id = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssisssi", $first_name, $last_name, $specialization, $department_id, $phone, $email, $status, $doctor_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Doctor updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
    
    if ($_POST['ajax'] === 'delete_staff') {
        $staff_id = intval($_POST['staff_id']);
        $sql = "UPDATE staff SET status = 'inactive' WHERE staff_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $staff_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Staff deactivated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
    
    if ($_POST['ajax'] === 'delete_doctor') {
        $doctor_id = intval($_POST['doctor_id']);
        $sql = "UPDATE doctors SET status = 'inactive' WHERE doctor_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $doctor_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Doctor deactivated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
}

// Get all staff with department names
$staff_query = "
    SELECT 
        s.*,
        d.department_name,
        'staff' as person_type
    FROM staff s
    LEFT JOIN departments d ON s.department_id = d.department_id
    ORDER BY s.staff_id DESC
";
$staff_result = $conn->query($staff_query);

// Get all doctors with department names
$doctors_query = "
    SELECT 
        doc.*,
        d.department_name,
        'doctor' as person_type,
        doc.specialization as role_display
    FROM doctors doc
    LEFT JOIN departments d ON doc.department_id = d.department_id
    ORDER BY doc.doctor_id DESC
";
$doctors_result = $conn->query($doctors_query);

// Combine for display
$all_personnel = [];

if ($staff_result) {
    while ($row = $staff_result->fetch_assoc()) {
        $all_personnel[] = $row;
    }
}

if ($doctors_result) {
    while ($row = $doctors_result->fetch_assoc()) {
        $all_personnel[] = $row;
    }
}

// Sort by ID descending (newest first)
usort($all_personnel, function($a, $b) {
    $id_a = $a[$a['person_type'] . '_id'] ?? 0;
    $id_b = $b[$b['person_type'] . '_id'] ?? 0;
    return $id_b - $id_a;
});

// Calculate stats
$stats = [
    'total' => 0,
    'doctors' => 0,
    'nurses' => 0,
    'reception' => 0,
    'admin' => 0,
    'lab' => 0,
    'pharmacy' => 0,
    'other' => 0
];

foreach ($all_personnel as $person) {
    $stats['total']++;
    
    if ($person['person_type'] === 'doctor') {
        $stats['doctors']++;
    } else {
        $role = strtolower($person['role']);
        if (strpos($role, 'nurse') !== false) $stats['nurses']++;
        elseif (strpos($role, 'reception') !== false) $stats['reception']++;
        elseif (strpos($role, 'admin') !== false || strpos($role, 'hr') !== false) $stats['admin']++;
        elseif (strpos($role, 'lab') !== false) $stats['lab']++;
        elseif (strpos($role, 'pharmacy') !== false || strpos($role, 'pharmacist') !== false) $stats['pharmacy']++;
        else $stats['other']++;
    }
}

// Get departments for dropdown
$dept_query = "SELECT department_id, department_name FROM departments ORDER BY department_name";
$departments = $conn->query($dept_query);

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · manage staff</title>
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

        .btn-primary {
            background: linear-gradient(145deg, #8f4acf, #6a2b9e);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.1rem;
            font-weight: 600;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .btn-primary:hover {
            background: linear-gradient(145deg, #a45ae8, #7e3ab0);
            transform: scale(1.02);
        }

        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: rgba(20, 30, 50, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            border-left: 4px solid #b46aff;
        }

        .stat-card .label {
            color: #9aafd4;
            font-size: 0.9rem;
            text-transform: uppercase;
        }

        .stat-card .value {
            font-size: 2rem;
            font-weight: 600;
            margin-top: 0.5rem;
        }

        .role-tabs {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .role-tab {
            background: transparent;
            border: 1px solid #3f5590;
            color: #c5d5ff;
            padding: 0.8rem 2rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            font-size: 1rem;
        }

        .role-tab.active {
            background: #b46aff;
            border-color: #b46aff;
            color: white;
        }

        .role-tab:hover {
            border-color: #b46aff;
            color: white;
        }

        .staff-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .staff-card {
            background: rgba(15, 25, 45, 0.6);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 1.8rem;
            transition: 0.2s;
            position: relative;
        }

        .staff-card:hover {
            border-color: #b46aff;
            transform: translateY(-2px);
        }

        .staff-header {
            display: flex;
            gap: 1.5rem;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .staff-avatar {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #adc4ff;
            border: 2px solid #b46aff;
        }

        .staff-info h3 {
            font-size: 1.3rem;
            margin-bottom: 0.3rem;
        }

        .staff-id {
            color: #9aafd4;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .staff-role-badge {
            display: inline-block;
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            background: rgba(180, 106, 255, 0.1);
            color: #b46aff;
            border: 1px solid #b46aff;
        }

        .type-badge {
            display: inline-block;
            padding: 0.2rem 0.8rem;
            border-radius: 30px;
            font-size: 0.7rem;
            margin-left: 0.5rem;
            background: rgba(255, 255, 255, 0.1);
            color: #c5d5ff;
            border: 1px solid #3f5590;
        }

        .staff-details {
            margin: 1.5rem 0;
            padding: 1rem 0;
            border-top: 1px solid #2a3650;
            border-bottom: 1px solid #2a3650;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
        }

        .detail-label {
            color: #8a9fd1;
        }

        .detail-value {
            color: white;
        }

        .staff-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1.5rem;
        }

        .staff-status {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .status-active {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-onleave {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .status-inactive {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
        }

        .staff-actions {
            display: flex;
            gap: 0.5rem;
        }

        .action-btn {
            background: transparent;
            border: 1px solid #3f5590;
            color: #c5d5ff;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .action-btn:hover {
            border-color: #b46aff;
            color: white;
        }

        .action-btn.delete:hover {
            border-color: #ff6b6b;
            color: #ff6b6b;
        }

        .add-staff-card {
            background: rgba(15, 25, 45, 0.3);
            border: 2px dashed #3f5590;
            border-radius: 40px;
            padding: 2rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: 0.2s;
            min-height: 300px;
        }

        .add-staff-card:hover {
            border-color: #b46aff;
            background: rgba(180, 106, 255, 0.05);
        }

        .add-staff-card i {
            font-size: 3rem;
            color: #b46aff;
            margin-bottom: 1rem;
        }

        .add-staff-card h3 {
            font-size: 1.3rem;
            margin-bottom: 0.5rem;
        }

        .add-staff-card p {
            color: #9aafd4;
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

        /* modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: #1a2542;
            border-radius: 50px;
            padding: 3rem;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal h2 {
            margin-bottom: 2rem;
            color: #d3e5ff;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            color: #9aafd4;
            margin-bottom: 0.5rem;
        }

        .form-group input, .form-group select {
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

        .form-group input:focus, .form-group select:focus {
            border-color: #b46aff;
        }

        .doctor-fields {
            display: none;
            padding: 1rem;
            background: rgba(180, 106, 255, 0.1);
            border-radius: 30px;
            margin-bottom: 1rem;
        }

        .doctor-fields.visible {
            display: block;
        }

        .modal-actions {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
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
            flex: 1;
        }

        .btn-secondary:hover {
            border-color: #b46aff;
            color: white;
        }

        @media (max-width: 700px) {
            .staff-grid { grid-template-columns: 1fr; }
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
                    <span><?php echo htmlspecialchars($admin['full_name'] ?? $admin['first_name'] . ' ' . $admin['last_name'] ?? 'Admin'); ?></span>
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
            <h1>manage staff</h1>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- stats cards -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="label">total personnel</div>
                <div class="value"><?php echo $stats['total']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">doctors</div>
                <div class="value"><?php echo $stats['doctors']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">nurses</div>
                <div class="value"><?php echo $stats['nurses']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">reception</div>
                <div class="value"><?php echo $stats['reception']; ?></div>
            </div>
        </div>

        <!-- role filters -->
        <div class="role-tabs">
            <button class="role-tab active" onclick="filterStaff('all')">all</button>
            <button class="role-tab" onclick="filterStaff('doctor')">doctors</button>
            <button class="role-tab" onclick="filterStaff('nurse')">nurses</button>
            <button class="role-tab" onclick="filterStaff('reception')">reception</button>
            <button class="role-tab" onclick="filterStaff('lab')">lab</button>
            <button class="role-tab" onclick="filterStaff('pharmacy')">pharmacy</button>
        </div>

        <!-- staff grid -->
        <div class="staff-grid" id="staffGrid">
            <?php foreach ($all_personnel as $person): 
                $statusClass = $person['status'] === 'active' ? 'status-active' :
                              ($person['status'] === 'onleave' ? 'status-onleave' : 'status-inactive');
                $full_name = $person['first_name'] . ' ' . $person['last_name'];
                
                if ($person['person_type'] === 'doctor') {
                    $role_display = 'doctor';
                    $id_display = $person['doctor_unique_id'];
                    $icon = 'fa-user-md';
                    $data_role = 'doctor';
                    $person_id = $person['doctor_id'];
                } else {
                    $role_display = $person['role'];
                    $id_display = $person['staff_unique_id'];
                    $icon = 'fa-user-nurse';
                    $data_role = strtolower($person['role']);
                    $person_id = $person['staff_id'];
                }
            ?>
            <div class="staff-card" data-role="<?php echo $data_role; ?>" data-status="<?php echo $person['status']; ?>">
                <div class="staff-header">
                    <div class="staff-avatar">
                        <i class="fas <?php echo $icon; ?>"></i>
                    </div>
                    <div class="staff-info">
                        <h3><?php echo htmlspecialchars($full_name); ?></h3>
                        <div class="staff-id"><?php echo htmlspecialchars($id_display); ?></div>
                        <span class="staff-role-badge"><?php echo htmlspecialchars($role_display); ?></span>
                        <span class="type-badge"><?php echo $person['person_type']; ?></span>
                    </div>
                </div>
                <div class="staff-details">
                    <div class="detail-row">
                        <span class="detail-label">department</span>
                        <span class="detail-value"><?php echo htmlspecialchars($person['department_name'] ?? 'Not assigned'); ?></span>
                    </div>
                    <?php if ($person['person_type'] === 'doctor' && !empty($person['specialization'])): ?>
                    <div class="detail-row">
                        <span class="detail-label">specialization</span>
                        <span class="detail-value"><?php echo htmlspecialchars($person['specialization']); ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="detail-row">
                        <span class="detail-label">phone</span>
                        <span class="detail-value"><?php echo htmlspecialchars($person['phone'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">email</span>
                        <span class="detail-value"><?php echo htmlspecialchars($person['email'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">hire date</span>
                        <span class="detail-value"><?php echo htmlspecialchars($person['hire_date'] ?? $person['joining_date'] ?? 'N/A'); ?></span>
                    </div>
                </div>
                <div class="staff-footer">
                    <span class="staff-status <?php echo $statusClass; ?>"><?php echo ucfirst($person['status']); ?></span>
                    <div class="staff-actions">
                        <button class="action-btn" onclick="editPerson('<?php echo $person['person_type']; ?>', <?php echo $person_id; ?>)"><i class="fas fa-edit"></i></button>
                        <button class="action-btn" onclick="viewPerson('<?php echo $person['person_type']; ?>', '<?php echo $id_display; ?>')"><i class="fas fa-eye"></i></button>
                        <button class="action-btn delete" onclick="deletePerson('<?php echo $person['person_type']; ?>', <?php echo $person_id; ?>)"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Add "Add Staff" card -->
            <div class="add-staff-card" onclick="openAddModal()">
                <i class="fas fa-user-plus"></i>
                <h3>add new staff</h3>
                <p>hire doctor, nurse, receptionist, etc.</p>
            </div>
        </div>

        <!-- add staff modal -->
        <div id="addStaffModal" class="modal">
            <div class="modal-content">
                <h2><i class="fas fa-user-plus"></i> add new staff</h2>
                <form method="POST" action="">
                    <div class="form-group">
                        <label>first name *</label>
                        <input type="text" name="first_name" required placeholder="e.g., Marie">
                    </div>
                    <div class="form-group">
                        <label>last name *</label>
                        <input type="text" name="last_name" required placeholder="e.g., Claire">
                    </div>
                    <div class="form-group">
                        <label>role *</label>
                        <select name="role" id="roleSelect" required onchange="toggleDoctorFields()">
                            <option value="">select role</option>
                            <option value="nurse">nurse</option>
                            <option value="receptionist">receptionist</option>
                            <option value="doctor">Doctor</option>
                            <option value="lab technician">lab technician</option>
                            <option value="pharmacist">pharmacist</option>
                        </select>
                    </div>

                    <!-- Doctor-specific fields -->
                    <div id="doctorFields" class="doctor-fields">
                        <div class="form-group">
                            <label>specialization</label>
                            <input type="text" name="specialization" placeholder="e.g., Cardiology">
                        </div>
                        <div class="form-group">
                            <label>license number</label>
                            <input type="text" name="license_number" placeholder="e.g., LIC-12345">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>department</label>
                        <select name="department_id">
                            <option value="">select department (optional)</option>
                            <?php 
                            if ($departments) {
                                $departments->data_seek(0);
                                while ($dept = $departments->fetch_assoc()): 
                            ?>
                            <option value="<?php echo $dept['department_id']; ?>">
                                <?php echo htmlspecialchars($dept['department_name']); ?>
                            </option>
                            <?php 
                                endwhile;
                            } 
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>phone *</label>
                        <input type="text" name="phone" required placeholder="+237 6XX XXX XXX">
                    </div>
                    <div class="form-group">
                        <label>email *</label>
                        <input type="email" name="email" required placeholder="staff@nexus.com">
                    </div>
                    <div class="form-group">
                        <label>hire date *</label>
                        <input type="date" name="hire_date" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" onclick="closeModal()">cancel</button>
                        <button type="submit" name="add_staff" class="btn-primary" style="flex:1;">add staff</button>
                    </div>
                </form>
            </div>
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

        // Toggle doctor fields
        function toggleDoctorFields() {
            const role = document.getElementById('roleSelect').value;
            const doctorFields = document.getElementById('doctorFields');
            
            if (role === 'doctor') {
                doctorFields.classList.add('visible');
                // Make doctor fields required
                const inputs = doctorFields.querySelectorAll('input');
                inputs.forEach(input => {
                    input.required = true;
                });
            } else {
                doctorFields.classList.remove('visible');
                // Remove required from doctor fields
                const inputs = doctorFields.querySelectorAll('input');
                inputs.forEach(input => {
                    input.required = false;
                });
            }
        }

        // Filter staff by role
        function filterStaff(role) {
            document.querySelectorAll('.role-tab').forEach(tab => tab.classList.remove('active'));
            event.target.classList.add('active');
            
            const cards = document.querySelectorAll('.staff-card');
            
            cards.forEach(card => {
                if (role === 'all') {
                    card.style.display = 'block';
                } else {
                    const cardRole = card.getAttribute('data-role');
                    if (cardRole && cardRole.includes(role)) {
                        card.style.display = 'block';
                    } else {
                        card.style.display = 'none';
                    }
                }
            });
        }

        // Modal functions
        function openAddModal() {
            document.getElementById('addStaffModal').classList.add('active');
            document.getElementById('doctorFields').classList.remove('visible');
        }

        function closeModal() {
            document.getElementById('addStaffModal').classList.remove('active');
        }

        // Person actions
        function editPerson(type, id) {
            window.location.href = `edit-${type}.php?id=${id}`;
        }

        function viewPerson(type, id) {
            window.location.href = `${type}-profile.php?id=${id}`;
        }

        function deletePerson(type, id) {
            if (confirm(`Are you sure you want to deactivate this ${type}?`)) {
                fetch('manage-staff.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `ajax=delete_${type}&${type}_id=` + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert(data.message);
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        function logout() {
            window.location.href = 'logout.php';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('addStaffModal');
            if (event.target === modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>