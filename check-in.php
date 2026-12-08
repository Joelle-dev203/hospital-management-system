<?php
// check-in.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if staff is logged in
if (!isset($_SESSION['staff_id']) && !isset($_SESSION['user_id'])) {
    header("Location: staff-login.php");
    exit();
}

$conn = getConnection();

// Get staff information
if (isset($_SESSION['staff_id'])) {
    $staff_id = $_SESSION['staff_id'];
} else {
    $staff_id = $_SESSION['user_id'];
}

$staff_query = "SELECT first_name, last_name FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($staff_query);
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff_result = $stmt->get_result();
$staff = $staff_result->fetch_assoc();

// Get today's date
$today = date('Y-m-d');

// Get all scheduled appointments for today
$scheduled_query = "
    SELECT 
        a.appointment_id,
        a.appointment_unique_id,
        a.appointment_time,
        a.reason,
        a.status,
        p.patient_id,
        p.patient_unique_id,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.date_of_birth,
        p.phone as patient_phone,
        d.doctor_id,
        d.first_name as doctor_first,
        d.last_name as doctor_last,
        dept.department_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN doctors d ON a.doctor_id = d.doctor_id
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE a.appointment_date = ? 
    AND a.status = 'scheduled'
    ORDER BY a.appointment_time
";
$stmt = $conn->prepare($scheduled_query);
$stmt->bind_param("s", $today);
$stmt->execute();
$scheduled_result = $stmt->get_result();

$scheduled_appointments = [];
while ($row = $scheduled_result->fetch_assoc()) {
    $scheduled_appointments[] = $row;
}

// Get already checked-in patients for today
$checked_in_query = "
    SELECT 
        a.appointment_id,
        a.appointment_unique_id,
        a.appointment_time,
        a.reason,
        a.status,
        p.patient_id,
        p.patient_unique_id,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.date_of_birth,
        d.first_name as doctor_first,
        d.last_name as doctor_last,
        dept.department_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN doctors d ON a.doctor_id = d.doctor_id
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE a.appointment_date = ? 
    AND a.status IN ('checked_in', 'waiting')
    ORDER BY a.appointment_time
";
$stmt = $conn->prepare($checked_in_query);
$stmt->bind_param("s", $today);
$stmt->execute();
$checked_in_result = $stmt->get_result();

$checked_in_patients = [];
while ($row = $checked_in_result->fetch_assoc()) {
    $checked_in_patients[] = $row;
}

// Handle check-in via AJAX
$message = '';
$message_type = '';

if (isset($_POST['ajax']) && $_POST['ajax'] === 'check_in') {
    header('Content-Type: application/json');
    
    $appointment_id = intval($_POST['appointment_id']);
    
    // Update appointment status to checked_in
    $update_query = "UPDATE appointments SET status = 'checked_in' WHERE appointment_id = ?";
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param("i", $appointment_id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Patient checked in successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error checking in patient']);
    }
    exit();
}

// Handle walk-in patient registration and check-in
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['walk_in_checkin'])) {
    
    $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
    $last_name = mysqli_real_escape_string($conn, $_POST['last_name']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $doctor_id = intval($_POST['doctor_id']);
    $reason = mysqli_real_escape_string($conn, $_POST['reason']);
    
    // Validate
    $errors = [];
    if (empty($first_name)) $errors[] = "First name is required";
    if (empty($last_name)) $errors[] = "Last name is required";
    if (empty($phone)) $errors[] = "Phone is required";
    if ($doctor_id <= 0) $errors[] = "Please select a doctor";
    
    if (empty($errors)) {
        // Check if patient already exists
        $check_patient = $conn->prepare("SELECT patient_id FROM patients WHERE phone = ?");
        $check_patient->bind_param("s", $phone);
        $check_patient->execute();
        $check_patient->store_result();
        
        if ($check_patient->num_rows > 0) {
            // Patient exists - get ID
            $check_patient->bind_result($existing_patient_id);
            $check_patient->fetch();
            $patient_id = $existing_patient_id;
        } else {
            // Create new patient
            $patient_unique_id = 'P-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
            $email = $phone . '@walkin.patient'; // Placeholder email
            
            $insert_patient = "INSERT INTO patients (patient_unique_id, first_name, last_name, phone, email, address, registration_date) 
                              VALUES (?, ?, ?, ?, ?, 'Walk-in', NOW())";
            $stmt = $conn->prepare($insert_patient);
            $stmt->bind_param("sssss", $patient_unique_id, $first_name, $last_name, $phone, $email);
            
            if ($stmt->execute()) {
                $patient_id = $stmt->insert_id;
            } else {
                $errors[] = "Error creating patient: " . $conn->error;
            }
        }
        
        if (empty($errors)) {
            // Create appointment and check in
            $appointment_unique_id = 'A-' . date('Ymd') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
            $current_time = date('H:i:s');
            
            $insert_appointment = "INSERT INTO appointments (
                appointment_unique_id, patient_id, doctor_id, appointment_date, 
                appointment_time, reason, status, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, 'checked_in', ?)";
            
            $created_by = $staff['first_name'] . ' ' . $staff['last_name'];
            $stmt = $conn->prepare($insert_appointment);
            $stmt->bind_param("siissss", $appointment_unique_id, $patient_id, $doctor_id, $today, $current_time, $reason, $created_by);
            
            if ($stmt->execute()) {
                $message = "Walk-in patient checked in successfully!";
                $message_type = "success";
            } else {
                $errors[] = "Error creating appointment: " . $conn->error;
            }
        }
        
        if (!empty($errors)) {
            $message = implode("<br>", $errors);
            $message_type = "error";
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "error";
    }
}

// Get doctors for dropdown
$doctors_query = "SELECT doctor_id, first_name, last_name, specialization FROM doctors WHERE status = 'active' ORDER BY first_name";
$doctors = $conn->query($doctors_query);

$conn->close();

// Helper function to calculate age
function calculateAge($dob) {
    if (!$dob) return 'N/A';
    $birthDate = new DateTime($dob);
    $today = new DateTime();
    $age = $today->diff($birthDate);
    return $age->y;
}

// Helper function to format time
function formatTime($time) {
    return date('h:i A', strtotime($time));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · patient check-in</title>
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

        .staff-badge {
            background: rgba(79, 131, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(110, 175, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .staff-badge i {
            color: #5f9df3;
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
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .tabs {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            border-bottom: 1px solid #2a3650;
            padding-bottom: 1rem;
        }

        .tab {
            font-size: 1.2rem;
            color: #8a9fd1;
            cursor: pointer;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            transition: 0.2s;
        }

        .tab.active {
            background: #2b5bcf;
            color: white;
        }

        .appointments-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
            max-height: 600px;
            overflow-y: auto;
            padding: 0.5rem;
        }

        .appointment-card {
            background: rgba(15, 25, 45, 0.6);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            transition: 0.2s;
        }

        .appointment-card:hover {
            border-color: #4d7cff;
            transform: translateY(-2px);
        }

        .appointment-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .appointment-time {
            background: #26345a;
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 1.1rem;
            font-weight: 600;
            color: #4d7cff;
        }

        .appointment-status {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
        }

        .status-scheduled {
            background: rgba(77, 124, 255, 0.1);
            color: #9bb6ff;
            border: 1px solid #4d7cff;
        }

        .status-checked {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .patient-info {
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

        .patient-details h3 {
            font-size: 1.2rem;
            margin-bottom: 0.2rem;
        }

        .patient-details p {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .doctor-info {
            margin: 0.5rem 0;
            color: #8a9fd1;
            font-size: 0.95rem;
        }

        .doctor-info i {
            color: #4d7cff;
            margin-right: 0.5rem;
        }

        .reason {
            margin: 1rem 0;
            padding: 0.5rem;
            background: rgba(0, 0, 0, 0.2);
            border-radius: 20px;
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #2a3650;
        }

        .patient-age {
            color: #8a9fd1;
            font-size: 0.9rem;
        }

        .checkin-btn {
            background: #2b5bcf;
            border: none;
            color: white;
            padding: 0.6rem 1.5rem;
            border-radius: 30px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: 0.2s;
        }

        .checkin-btn:hover {
            background: #346ae8;
        }

        .checkin-btn:disabled {
            background: #2a3650;
            cursor: not-allowed;
            opacity: 0.5;
        }

        .walkin-section {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 2rem;
            margin-top: 2rem;
        }

        .walkin-title {
            font-size: 1.5rem;
            color: #d3e5ff;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .walkin-title i {
            color: #4d7cff;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            color: #9aafd4;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .form-group label i {
            margin-right: 8px;
            color: #4d7cff;
        }

        .input-wrapper {
            display: flex;
            align-items: center;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.2rem 1.5rem;
            transition: 0.2s;
        }

        .input-wrapper:hover, .input-wrapper:focus-within {
            border-color: #4f7bff;
            background: rgba(20, 40, 70, 0.5);
        }

        .input-wrapper i {
            color: #5f7bbf;
            font-size: 1.2rem;
            margin-right: 12px;
        }

        .input-wrapper input,
        .input-wrapper select,
        .input-wrapper textarea {
            background: transparent;
            border: none;
            padding: 1rem 0;
            width: 100%;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }

        .input-wrapper select option {
            background: #0b0f1c;
            color: white;
        }

        .walkin-actions {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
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
        }

        .btn-primary:hover {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
        }

        .btn-secondary {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.1rem;
            font-weight: 600;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-secondary:hover {
            border-color: #4d7cff;
            color: white;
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

        .empty-message {
            text-align: center;
            padding: 3rem;
            color: #8a9fd1;
            font-style: italic;
            grid-column: 1 / -1;
        }

        @media (max-width: 700px) {
            .walkin-section { padding: 1.5rem; }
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
                <i class="fas fa-stethoscope"></i> NEXUS STAFF
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="staff-badge">
                    <i class="fas fa-user-tie"></i>
                    <span><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <a href="staff-dashboard.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header">
            <h1>patient check-in</h1>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Tabs -->
        <div class="tabs">
            <div class="tab active" onclick="showTab('scheduled')">Scheduled (<?php echo count($scheduled_appointments); ?>)</div>
            <div class="tab" onclick="showTab('checked')">Checked In (<?php echo count($checked_in_patients); ?>)</div>
        </div>

        <!-- Scheduled Appointments Tab -->
        <div id="scheduled-tab" class="tab-content">
            <?php if (empty($scheduled_appointments)): ?>
                <div class="empty-message">No scheduled appointments for today</div>
            <?php else: ?>
                <div class="appointments-grid">
                    <?php foreach ($scheduled_appointments as $appt): 
                        $patient_name = $appt['patient_first'] . ' ' . $appt['patient_last'];
                        $doctor_name = 'Dr. ' . $appt['doctor_first'] . ' ' . $appt['doctor_last'];
                        $age = calculateAge($appt['date_of_birth']);
                        $appt_time = formatTime($appt['appointment_time']);
                    ?>
                    <div class="appointment-card">
                        <div class="appointment-header">
                            <span class="appointment-time"><?php echo $appt_time; ?></span>
                            <span class="appointment-status status-scheduled">scheduled</span>
                        </div>
                        
                        <div class="patient-info">
                            <div class="patient-avatar">
                                <i class="fas fa-user-circle"></i>
                            </div>
                            <div class="patient-details">
                                <h3><?php echo htmlspecialchars($patient_name); ?></h3>
                                <p><?php echo htmlspecialchars($appt['patient_unique_id']); ?></p>
                            </div>
                        </div>

                        <div class="doctor-info">
                            <i class="fas fa-user-md"></i> <?php echo htmlspecialchars($doctor_name); ?> · <?php echo htmlspecialchars($appt['department_name']); ?>
                        </div>

                        <div class="reason">
                            <i class="fas fa-notes-medical"></i> <?php echo htmlspecialchars($appt['reason'] ?? 'No reason specified'); ?>
                        </div>

                        <div class="card-footer">
                            <span class="patient-age"><i class="far fa-calendar"></i> <?php echo $age; ?> yrs</span>
                            <button class="checkin-btn" onclick="checkInPatient(<?php echo $appt['appointment_id']; ?>)">
                                <i class="fas fa-check-circle"></i> check in
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Checked In Tab -->
        <div id="checked-tab" class="tab-content" style="display: none;">
            <?php if (empty($checked_in_patients)): ?>
                <div class="empty-message">No checked-in patients</div>
            <?php else: ?>
                <div class="appointments-grid">
                    <?php foreach ($checked_in_patients as $appt): 
                        $patient_name = $appt['patient_first'] . ' ' . $appt['patient_last'];
                        $doctor_name = 'Dr. ' . $appt['doctor_first'] . ' ' . $appt['doctor_last'];
                        $age = calculateAge($appt['date_of_birth']);
                        $appt_time = formatTime($appt['appointment_time']);
                        $status_text = $appt['status'] === 'checked_in' ? 'waiting for vitals' : 'waiting for doctor';
                    ?>
                    <div class="appointment-card">
                        <div class="appointment-header">
                            <span class="appointment-time"><?php echo $appt_time; ?></span>
                            <span class="appointment-status status-checked"><?php echo $status_text; ?></span>
                        </div>
                        
                        <div class="patient-info">
                            <div class="patient-avatar">
                                <i class="fas fa-user-circle"></i>
                            </div>
                            <div class="patient-details">
                                <h3><?php echo htmlspecialchars($patient_name); ?></h3>
                                <p><?php echo htmlspecialchars($appt['patient_unique_id']); ?></p>
                            </div>
                        </div>

                        <div class="doctor-info">
                            <i class="fas fa-user-md"></i> <?php echo htmlspecialchars($doctor_name); ?>
                        </div>

                        <div class="card-footer">
                            <span class="patient-age"><i class="far fa-calendar"></i> <?php echo $age; ?> yrs</span>
                            <?php if ($appt['status'] === 'checked_in'): ?>
                                <span style="color: #ffb34d;">Ready for vitals</span>
                            <?php else: ?>
                                <span style="color: #4ade80;">With doctor soon</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Walk-in Check-in Section -->
        <div class="walkin-section">
            <div class="walkin-title">
                <i class="fas fa-walking"></i>
                <h2>walk-in patient check-in</h2>
            </div>

            <form method="POST" action="">
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> first name</label>
                        <div class="input-wrapper">
                            <input type="text" name="first_name" required placeholder="e.g., John">
                        </div>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> last name</label>
                        <div class="input-wrapper">
                            <input type="text" name="last_name" required placeholder="e.g., Doe">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-phone"></i> phone number</label>
                        <div class="input-wrapper">
                            <input type="tel" name="phone" required placeholder="+237 6XX XXX XXX">
                        </div>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-user-md"></i> select doctor</label>
                        <div class="input-wrapper">
                            <select name="doctor_id" required>
                                <option value="">choose doctor</option>
                                <?php 
                                if ($doctors) {
                                    while ($doc = $doctors->fetch_assoc()): 
                                ?>
                                <option value="<?php echo $doc['doctor_id']; ?>">
                                    Dr. <?php echo $doc['first_name'] . ' ' . $doc['last_name']; ?> (<?php echo $doc['specialization']; ?>)
                                </option>
                                <?php 
                                    endwhile;
                                } 
                                ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-notes-medical"></i> reason for visit</label>
                    <div class="input-wrapper">
                        <textarea name="reason" required placeholder="e.g., fever, cough, checkup..."></textarea>
                    </div>
                </div>

                <div class="walkin-actions">
                    <button type="reset" class="btn-secondary">
                        <i class="fas fa-undo"></i> clear
                    </button>
                    <button type="submit" name="walk_in_checkin" class="btn-primary">
                        <i class="fas fa-check-circle"></i> check in walk-in patient
                    </button>
                </div>
            </form>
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
            const particlesMaterial = new THREE.PointsMaterial({ color: 0x6688ff, size: 0.2, transparent: true, opacity: 0.5, blending: THREE.AdditiveBlending });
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

        // Tab switching
        function showTab(tab) {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            event.target.classList.add('active');
            
            if (tab === 'scheduled') {
                document.getElementById('scheduled-tab').style.display = 'block';
                document.getElementById('checked-tab').style.display = 'none';
            } else {
                document.getElementById('scheduled-tab').style.display = 'none';
                document.getElementById('checked-tab').style.display = 'block';
            }
        }

        // Check in patient via AJAX
        function checkInPatient(appointmentId) {
            if (!confirm('Check in this patient?')) {
                return;
            }
            
            fetch('check-in.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax=check_in&appointment_id=' + appointmentId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Patient checked in successfully');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error checking in patient');
                console.error(error);
            });
        }

        // Logout
        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>