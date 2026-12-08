<?php
// doctor-dashboard.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if doctor is logged in
if (!isset($_SESSION['doctor_id'])) {
    header("Location: doctor-login.php");
    exit();
}

$conn = getConnection();
$doctor_id = $_SESSION['doctor_id'];

// Get doctor information
$doctor_query = "SELECT d.*, dept.department_name 
                 FROM doctors d
                 LEFT JOIN departments dept ON d.department_id = dept.department_id
                 WHERE d.doctor_id = ?";
$stmt = $conn->prepare($doctor_query);
$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$doctor_result = $stmt->get_result();
$doctor = $doctor_result->fetch_assoc();

// Get today's appointments
$today = date('Y-m-d');
$appointments_query = "
    SELECT 
        a.*,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.date_of_birth,
        p.patient_unique_id
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    WHERE a.doctor_id = ? AND a.appointment_date = ?
    ORDER BY a.appointment_time
";
$stmt = $conn->prepare($appointments_query);
$stmt->bind_param("is", $doctor_id, $today);
$stmt->execute();
$appointments_result = $stmt->get_result();

$today_appointments = [];
$stats = [
    'total' => 0,
    'waiting' => 0,
    'completed' => 0,
    'scheduled' => 0
];

while ($row = $appointments_result->fetch_assoc()) {
    $today_appointments[] = $row;
    $stats['total']++;
    
    $status = strtolower($row['status']);
    if ($status === 'checked_in' || $status === 'waiting') {
        $stats['waiting']++;
    } elseif ($status === 'completed') {
        $stats['completed']++;
    } elseif ($status === 'scheduled' || $status === 'confirmed') {
        $stats['scheduled']++;
    }
}

// Get this week's count
$week_start = date('Y-m-d', strtotime('monday this week'));
$week_end = date('Y-m-d', strtotime('sunday this week'));
$week_query = "
    SELECT COUNT(*) as total
    FROM appointments
    WHERE doctor_id = ? AND appointment_date BETWEEN ? AND ?
";
$stmt = $conn->prepare($week_query);
$stmt->bind_param("iss", $doctor_id, $week_start, $week_end);
$stmt->execute();
$week_result = $stmt->get_result();
$week_data = $week_result->fetch_assoc();
$week_count = $week_data['total'] ?? 0;

// Get recent patients (last 5 unique patients)
$recent_query = "
    SELECT DISTINCT
        p.patient_id,
        p.patient_unique_id,
        p.first_name,
        p.last_name,
        p.date_of_birth,
        MAX(a.appointment_date) as last_visit,
        a.reason
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    WHERE a.doctor_id = ?
    GROUP BY p.patient_id
    ORDER BY last_visit DESC
    LIMIT 4
";
$stmt = $conn->prepare($recent_query);
$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$recent_result = $stmt->get_result();

$recent_patients = [];
while ($row = $recent_result->fetch_assoc()) {
    $recent_patients[] = $row;
}

// Get pending lab tests ordered by this doctor
$pending_lab_query = "
    SELECT 
        lt.*,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id,
        TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) as patient_age
    FROM lab_tests lt
    JOIN patients p ON lt.patient_id = p.patient_id
    WHERE lt.doctor_id = ? AND lt.status IN ('pending', 'in_progress')
    ORDER BY 
        CASE lt.priority
            WHEN 'stat' THEN 1
            WHEN 'urgent' THEN 2
            ELSE 3
        END,
        lt.requested_date DESC
    LIMIT 5
";
$stmt = $conn->prepare($pending_lab_query);
$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$pending_lab_result = $stmt->get_result();

$pending_lab_tests = [];
while ($row = $pending_lab_result->fetch_assoc()) {
    $pending_lab_tests[] = $row;
}

// Get completed lab results
$completed_lab_query = "
    SELECT 
        lt.*,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id,
        CONCAT(s.first_name, ' ', s.last_name) as technician_name
    FROM lab_tests lt
    JOIN patients p ON lt.patient_id = p.patient_id
    LEFT JOIN staff s ON lt.performed_by = s.staff_id
    WHERE lt.doctor_id = ? AND lt.status = 'completed'
    ORDER BY lt.result_date DESC
    LIMIT 5
";
$stmt = $conn->prepare($completed_lab_query);
$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$completed_lab_result = $stmt->get_result();

$completed_lab_tests = [];
while ($row = $completed_lab_result->fetch_assoc()) {
    $completed_lab_tests[] = $row;
}

// Check if lab_tests table exists
$lab_table_check = $conn->query("SHOW TABLES LIKE 'lab_tests'");
$lab_table_exists = $lab_table_check->num_rows > 0;

// If lab table doesn't exist, create it
if (!$lab_table_exists) {
    $create_table = "
        CREATE TABLE lab_tests (
            test_id INT AUTO_INCREMENT PRIMARY KEY,
            test_unique_id VARCHAR(20) UNIQUE NOT NULL,
            patient_id INT NOT NULL,
            doctor_id INT NOT NULL,
            test_name VARCHAR(100) NOT NULL,
            test_type VARCHAR(50),
            priority ENUM('routine', 'urgent', 'stat') DEFAULT 'routine',
            requested_date DATETIME DEFAULT CURRENT_TIMESTAMP,
            collection_date DATETIME NULL,
            result_date DATETIME NULL,
            result_value TEXT,
            normal_range VARCHAR(100),
            units VARCHAR(20),
            status ENUM('pending', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
            notes TEXT,
            performed_by INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (patient_id) REFERENCES patients(patient_id),
            FOREIGN KEY (doctor_id) REFERENCES doctors(doctor_id),
            FOREIGN KEY (performed_by) REFERENCES staff(staff_id)
        )
    ";
    $conn->query($create_table);
}

// Handle lab test order form submission
$lab_message = '';
$lab_message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_lab_test'])) {
    $patient_id = intval($_POST['patient_id']);
    $test_name = mysqli_real_escape_string($conn, $_POST['test_name']);
    $test_type = mysqli_real_escape_string($conn, $_POST['test_type']);
    $priority = mysqli_real_escape_string($conn, $_POST['priority']);
    $notes = mysqli_real_escape_string($conn, $_POST['notes'] ?? '');
    
    // Generate unique test ID
    $test_unique_id = 'LAB-' . date('Ymd') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
    
    $insert_query = "INSERT INTO lab_tests (test_unique_id, patient_id, doctor_id, test_name, test_type, priority, notes, status) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')";
    $stmt = $conn->prepare($insert_query);
    $stmt->bind_param("siissss", $test_unique_id, $patient_id, $doctor_id, $test_name, $test_type, $priority, $notes);
    
    if ($stmt->execute()) {
        $lab_message = "Lab test ordered successfully! Test ID: " . $test_unique_id;
        $lab_message_type = "success";
    } else {
        $lab_message = "Error ordering lab test: " . $conn->error;
        $lab_message_type = "error";
    }
}

$conn->close();

// Calculate age function
function calculateAge($dob) {
    $birthDate = new DateTime($dob);
    $today = new DateTime();
    $age = $today->diff($birthDate);
    return $age->y;
}

// Get greeting based on time
$hour = date('H');
if ($hour < 12) {
    $greeting = "Good morning";
} elseif ($hour < 17) {
    $greeting = "Good afternoon";
} else {
    $greeting = "Good evening";
}

// Priority badge function
function getPriorityBadge($priority) {
    switch($priority) {
        case 'stat':
            return '<span class="badge badge-stat">STAT</span>';
        case 'urgent':
            return '<span class="badge badge-urgent">URGENT</span>';
        default:
            return '<span class="badge badge-routine">Routine</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · doctor dashboard</title>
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
            background: radial-gradient(circle at 30% 30%, rgba(40, 90, 210, 0.18), transparent 70%);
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
            background: radial-gradient(circle, rgba(120, 80, 255, 0.12), transparent 70%);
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
            background: linear-gradient(130deg, #a0e9ff, #6b8cff, #c084fc);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .doctor-badge {
            background: rgba(77, 180, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(77, 180, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .doctor-badge i {
            color: #4db4ff;
        }

        .doctor-specialty {
            background: #1e3a4a;
            padding: 0.2rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            margin-left: 10px;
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

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 3rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .dashboard-header h1 {
            font-size: 2.8rem;
            font-weight: 600;
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .date-display {
            background: rgba(20, 30, 50, 0.4);
            padding: 0.8rem 2rem;
            border-radius: 40px;
            border: 1px solid #2d3855;
        }

        .welcome-message {
            background: rgba(77, 180, 255, 0.1);
            border-left: 4px solid #4db4ff;
            border-radius: 30px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .welcome-message h2 {
            font-size: 1.8rem;
        }

        .welcome-message p {
            color: #9aafd4;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .stat-card {
            background: rgba(20, 30, 50, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.8rem;
            border-left: 4px solid #4db4ff;
            transition: 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #4db4ff;
        }

        .stat-card .label {
            color: #9aafd4;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
        }

        .stat-card .value {
            font-size: 2.5rem;
            font-weight: 600;
        }

        .stat-card .sub {
            color: #8a9fd1;
            font-size: 0.9rem;
            margin-top: 0.5rem;
        }

        .section-title {
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
            color: #d3e5ff;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
            color: #4db4ff;
        }

        .schedule-panel {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
            margin-bottom: 3rem;
        }

        .schedule-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .schedule-header h2 {
            font-size: 1.8rem;
            color: #d3e5ff;
        }

        .view-link {
            color: #4db4ff;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .appointment-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.2rem;
            border-bottom: 1px solid #2a3650;
            flex-wrap: wrap;
            gap: 1rem;
            cursor: pointer;
            transition: 0.2s;
            border-radius: 20px;
        }

        .appointment-row:hover {
            background: rgba(77, 180, 255, 0.1);
        }

        .appointment-row:last-child {
            border-bottom: none;
        }

        .appt-time {
            font-size: 1.2rem;
            font-weight: 600;
            min-width: 100px;
            color: #4db4ff;
        }

        .appt-patient {
            flex: 2;
        }

        .appt-patient h4 {
            font-size: 1.2rem;
            margin-bottom: 0.2rem;
        }

        .appt-patient p {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .appt-reason {
            flex: 1;
            color: #9aafd4;
        }

        .appt-status {
            padding: 0.4rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .status-waiting, .status-checked_in {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .status-scheduled, .status-confirmed {
            background: rgba(77, 180, 255, 0.1);
            color: #9bb6ff;
            border: 1px solid #4db4ff;
        }

        .status-completed {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .action-btn {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            font-size: 0.9rem;
        }

        .action-btn:hover {
            border-color: #4db4ff;
            color: white;
        }

        .action-btn.small {
            padding: 0.3rem 1rem;
            font-size: 0.8rem;
        }

        .patients-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .patient-card {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            cursor: pointer;
            transition: 0.2s;
        }

        .patient-card:hover {
            border-color: #4db4ff;
            transform: translateY(-2px);
        }

        .patient-card-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .patient-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: #adc4ff;
        }

        .patient-card-info h4 {
            font-size: 1.2rem;
            margin-bottom: 0.2rem;
        }

        .patient-card-info p {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .patient-card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #2a3650;
        }

        .last-visit {
            color: #8a9fd1;
            font-size: 0.9rem;
        }

        /* Lab tests section */
        .lab-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .lab-panel {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
        }

        .lab-panel h3 {
            color: #d3e5ff;
            margin-bottom: 1.5rem;
            font-size: 1.4rem;
        }

        .lab-item {
            padding: 1rem;
            border-bottom: 1px solid #2a3650;
        }

        .lab-item:last-child {
            border-bottom: none;
        }

        .lab-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }

        .lab-patient {
            font-weight: 600;
        }

        .lab-test {
            color: #4db4ff;
        }

        .lab-details {
            display: flex;
            gap: 1rem;
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .badge {
            padding: 0.3rem 0.8rem;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .badge-stat {
            background: rgba(255, 71, 71, 0.1);
            color: #ff6b6b;
            border: 1px solid #ff6b6b;
        }

        .badge-urgent {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .badge-routine {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .lab-result {
            background: rgba(74, 222, 128, 0.05);
            border-radius: 20px;
            padding: 0.8rem;
            margin-top: 0.5rem;
            font-size: 0.9rem;
        }

        .lab-result .value {
            color: #4ade80;
            font-weight: 600;
        }

        .order-lab-form {
            background: rgba(20, 30, 50, 0.4);
            border-radius: 30px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            color: #9aafd4;
            margin-bottom: 0.3rem;
            font-size: 0.9rem;
        }

        .form-control {
            width: 100%;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 30px;
            padding: 0.8rem 1.2rem;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
        }

        .form-control:focus {
            border-color: #4db4ff;
            outline: none;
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

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #8a9fd1;
        }

        @media (max-width: 700px) {
            .appointment-row { flex-direction: column; align-items: flex-start; }
            .appt-time { min-width: auto; }
            .lab-section { grid-template-columns: 1fr; }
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
                <i class="fas fa-stethoscope"></i> NEXUS DOCTOR
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="doctor-badge">
                    <i class="fas fa-user-md"></i>
                    <span><?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></span>
                    <span class="doctor-specialty"><?php echo htmlspecialchars($doctor['specialization'] ?? 'General'); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <div class="dashboard-header">
            <h1>doctor dashboard</h1>
            <div class="date-display">
                <i class="far fa-calendar"></i> 
                <span><?php echo date('l, F j, Y'); ?></span>
            </div>
        </div>

        <!-- welcome message -->
        <div class="welcome-message">
            <div>
                <h2><?php echo $greeting; ?>, Dr. <?php echo htmlspecialchars($doctor['last_name']); ?></h2>
                <p>you have <span id="todayCount"><?php echo $stats['total']; ?></span> appointments today</p>
            </div>
            <a href="my-schedule.php" class="view-link">
                view full schedule <i class="fas fa-arrow-right"></i>
            </a>
        </div>

        <!-- stats cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="label">today's patients</div>
                <div class="value"><?php echo $stats['total']; ?></div>
                <div class="sub"><?php echo $stats['waiting']; ?> waiting · <?php echo $stats['completed']; ?> completed</div>
            </div>
            <div class="stat-card">
                <div class="label">this week</div>
                <div class="value"><?php echo $week_count; ?></div>
                <div class="sub">
                    <?php 
                    $last_week = $week_count - 5; // Mock comparison
                    echo $last_week > 0 ? '+' . $last_week : $last_week; 
                    ?> vs last week
                </div>
            </div>
            <div class="stat-card">
                <div class="label">pending lab tests</div>
                <div class="value"><?php echo count($pending_lab_tests); ?></div>
                <div class="sub">awaiting results</div>
            </div>
            <div class="stat-card">
                <div class="label">results received</div>
                <div class="value"><?php echo count($completed_lab_tests); ?></div>
                <div class="sub">completed tests</div>
            </div>
        </div>

        <!-- Lab Tests Section -->
        <div class="lab-section">
            <!-- Order Lab Test Form -->
            <div class="lab-panel">
                <h3><i class="fas fa-flask"></i> order lab test</h3>
                
                <?php if ($lab_message): ?>
                    <div class="message message-<?php echo $lab_message_type; ?>" style="margin-bottom: 1rem;">
                        <?php echo $lab_message; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="order-lab-form">
                    <div class="form-group">
                        <label>select patient</label>
                        <select name="patient_id" class="form-control" required>
                            <option value="">-- select patient --</option>
                            <?php foreach ($recent_patients as $patient): ?>
                                <option value="<?php echo $patient['patient_id']; ?>">
                                    <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?> (<?php echo $patient['patient_unique_id']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>test name</label>
                            <input type="text" name="test_name" class="form-control" placeholder="e.g., Complete Blood Count" required>
                        </div>
                        <div class="form-group">
                            <label>test type</label>
                            <input type="text" name="test_type" class="form-control" placeholder="e.g., Hematology">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>priority</label>
                            <select name="priority" class="form-control" required>
                                <option value="routine">Routine</option>
                                <option value="urgent">Urgent</option>
                                <option value="stat">STAT</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>notes / instructions</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Any special instructions for the lab..."></textarea>
                    </div>

                    <button type="submit" name="order_lab_test" class="action-btn" style="width: 100%; padding: 1rem;">
                        <i class="fas fa-flask"></i> order lab test
                    </button>
                </form>
            </div>

            <!-- Pending Lab Tests -->
            <div class="lab-panel">
                <h3><i class="fas fa-hourglass-half"></i> pending lab tests (<?php echo count($pending_lab_tests); ?>)</h3>
                
                <?php if (empty($pending_lab_tests)): ?>
                    <div class="empty-state" style="padding: 2rem;">
                        <p>No pending lab tests</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($pending_lab_tests as $test): ?>
                        <div class="lab-item">
                            <div class="lab-header">
                                <span class="lab-patient"><?php echo htmlspecialchars($test['patient_first'] . ' ' . $test['patient_last']); ?></span>
                                <?php echo getPriorityBadge($test['priority']); ?>
                            </div>
                            <div class="lab-test"><?php echo htmlspecialchars($test['test_name']); ?></div>
                            <div class="lab-details">
                                <span>Ordered: <?php echo date('M j, H:i', strtotime($test['requested_date'])); ?></span>
                                <span>Status: <?php echo ucfirst($test['status']); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Completed Lab Results -->
        <?php if (!empty($completed_lab_tests)): ?>
        <div class="schedule-panel">
            <div class="schedule-header">
                <h2><i class="fas fa-check-circle"></i> completed lab results</h2>
                <a href="lab-results.php" class="view-link">
                    view all <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <div>
                <?php foreach ($completed_lab_tests as $test): ?>
                    <div class="appointment-row" onclick="viewLabResult(<?php echo $test['test_id']; ?>)">
                        <div class="appt-time"><?php echo date('M j', strtotime($test['result_date'])); ?></div>
                        <div class="appt-patient" style="flex: 3;">
                            <h4><?php echo htmlspecialchars($test['patient_first'] . ' ' . $test['patient_last']); ?></h4>
                            <p><?php echo htmlspecialchars($test['test_name']); ?></p>
                            <div class="lab-result">
                                <span class="value"><?php echo htmlspecialchars($test['result_value']); ?> <?php echo $test['units']; ?></span>
                                <span style="color: #9aafd4; margin-left: 1rem;">Normal: <?php echo htmlspecialchars($test['normal_range'] ?? 'N/A'); ?></span>
                            </div>
                        </div>
                        <span class="appt-status status-completed">completed</span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- today's schedule -->
        <div class="schedule-panel">
            <div class="schedule-header">
                <h2><i class="fas fa-clock"></i> today's schedule</h2>
                <a href="my-schedule.php" class="view-link">
                    manage schedule <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <div id="todaySchedule">
                <?php if (empty($today_appointments)): ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-check" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <p>No appointments scheduled for today</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($today_appointments as $appt): 
                        $patient_name = $appt['patient_first'] . ' ' . $appt['patient_last'];
                        $age = calculateAge($appt['date_of_birth']);
                        $status = strtolower($appt['status']);
                        
                        $statusClass = '';
                        if (in_array($status, ['checked_in', 'waiting'])) {
                            $statusClass = 'status-waiting';
                        } elseif ($status === 'completed') {
                            $statusClass = 'status-completed';
                        } else {
                            $statusClass = 'status-scheduled';
                        }
                        
                        $appt_time = date('h:i A', strtotime($appt['appointment_time']));
                    ?>
                    <div class="appointment-row" onclick="viewPatient('<?php echo $appt['patient_unique_id']; ?>')">
                        <div class="appt-time"><?php echo $appt_time; ?></div>
                        <div class="appt-patient">
                            <h4><?php echo htmlspecialchars($patient_name); ?></h4>
                            <p><?php echo $age; ?> yrs · <?php echo htmlspecialchars($appt['reason']); ?></p>
                        </div>
                        <div class="appt-reason"></div>
                        <span class="appt-status <?php echo $statusClass; ?>"><?php echo ucfirst($appt['status']); ?></span>
                        <?php if ($status === 'checked_in' || $status === 'waiting'): ?>
                            <button class="action-btn" onclick="event.stopPropagation(); startConsultation('<?php echo $appt['appointment_id']; ?>')">
                                start
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- recent patients -->
        <div class="section-title">
            <i class="fas fa-history"></i>
            <h2>recent patients</h2>
            <a href="patient-search.php" class="view-link" style="margin-left: auto; font-size: 1rem;">
                view all <i class="fas fa-arrow-right"></i>
            </a>
        </div>

        <div class="patients-grid">
            <?php if (empty($recent_patients)): ?>
                <div class="empty-state" style="grid-column: 1/-1;">
                    <p>No recent patients found</p>
                </div>
            <?php else: ?>
                <?php foreach ($recent_patients as $patient): 
                    $age = calculateAge($patient['date_of_birth']);
                    $last_visit = new DateTime($patient['last_visit']);
                    $formatted_date = $last_visit->format('M j, Y');
                ?>
                <div class="patient-card" onclick="viewPatientProfile('<?php echo $patient['patient_unique_id']; ?>')">
                    <div class="patient-card-header">
                        <div class="patient-avatar">
                            <i class="fas fa-user-circle"></i>
                        </div>
                        <div class="patient-card-info">
                            <h4><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></h4>
                            <p><?php echo $age; ?> yrs · <?php echo htmlspecialchars($patient['reason'] ?? 'Checkup'); ?></p>
                        </div>
                    </div>
                    <div class="patient-card-footer">
                        <span class="last-visit">last: <?php echo $formatted_date; ?></span>
                        <button class="action-btn" onclick="event.stopPropagation(); viewPatientProfile('<?php echo $patient['patient_unique_id']; ?>')">
                            view
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- quick actions -->
        <div class="section-title">
            <i class="fas fa-bolt"></i>
            <h2>quick actions</h2>
        </div>

        <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
            <button class="action-btn" onclick="window.location.href='patient-search.php'">
                <i class="fas fa-search"></i> search patients
            </button>
            <button class="action-btn" onclick="window.location.href='my-schedule.php'">
                <i class="fas fa-calendar"></i> my schedule
            </button>
            <button class="action-btn" onclick="window.location.href='add-prescription.php'">
                <i class="fas fa-prescription"></i> new prescription
            </button>
            <button class="action-btn" onclick="window.location.href='lab-results.php'">
                <i class="fas fa-flask"></i> lab results
            </button>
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
            const particlesMaterial = new THREE.PointsMaterial({ color: 0x4db4ff, size: 0.2, transparent: true, opacity: 0.5, blending: THREE.AdditiveBlending });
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

        // Actions
        function viewPatient(patientId) {
            window.location.href = `patient-history.php?id=${patientId}`;
        }

        function viewPatientProfile(patientId) {
            window.location.href = `patient-history.php?id=${patientId}`;
        }

        function startConsultation(appointmentId) {
            window.location.href = `consultation.php?appointment=${appointmentId}`;
        }

        function viewLabResult(testId) {
            window.location.href = `lab-result-detail.php?test_id=${testId}`;
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>