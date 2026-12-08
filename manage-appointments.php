<?php
// manage-appointments.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if staff is logged in
if (!isset($_SESSION['staff_id'])) {
    header("Location: staff-login.php");
    exit();
}

$conn = getConnection();
$staff_id = $_SESSION['staff_id'];

// Get staff information
$staff_query = "SELECT * FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($staff_query);
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff_result = $stmt->get_result();
$staff = $staff_result->fetch_assoc();

// Handle AJAX requests
if (isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    // Assign doctor to appointment
    if ($_POST['ajax'] === 'assign_doctor') {
        $appointment_id = intval($_POST['appointment_id']);
        $doctor_id = intval($_POST['doctor_id']);
        $appointment_date = $_POST['appointment_date'];
        $appointment_time = $_POST['appointment_time'];
        
        // Check if slot is available
        $check = $conn->prepare("SELECT appointment_id FROM appointments 
                                 WHERE doctor_id = ? AND appointment_date = ? 
                                 AND appointment_time = ? AND status NOT IN ('cancelled', 'no_show')
                                 AND appointment_id != ?");
        $check->bind_param("issi", $doctor_id, $appointment_date, $appointment_time, $appointment_id);
        $check->execute();
        $check->store_result();
        
        if ($check->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Doctor not available at this time']);
            exit();
        }
        
        // Update appointment
        $sql = "UPDATE appointments SET doctor_id = ?, appointment_date = ?, appointment_time = ?, status = 'scheduled' WHERE appointment_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("issi", $doctor_id, $appointment_date, $appointment_time, $appointment_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Doctor assigned successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
    
    // Update appointment status (NEW - for receptionist to update any status)
    if ($_POST['ajax'] === 'update_appointment_status') {
        $appointment_id = intval($_POST['appointment_id']);
        $new_status = $_POST['status'];
        $doctor_id = isset($_POST['doctor_id']) ? intval($_POST['doctor_id']) : null;
        
        // Start building the update query
        if ($doctor_id && $new_status === 'scheduled') {
            // If assigning doctor and scheduling
            $sql = "UPDATE appointments SET status = ?, doctor_id = ? WHERE appointment_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sii", $new_status, $doctor_id, $appointment_id);
        } else {
            // Just updating status
            $sql = "UPDATE appointments SET status = ? WHERE appointment_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si", $new_status, $appointment_id);
        }
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Appointment status updated to ' . $new_status]);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
    
    // Check in patient
    if ($_POST['ajax'] === 'check_in') {
        $appointment_id = intval($_POST['appointment_id']);
        
        $sql = "UPDATE appointments SET status = 'checked_in' WHERE appointment_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $appointment_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Patient checked in']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
    
    // Get doctors by department
    if ($_POST['ajax'] === 'get_doctors' && isset($_POST['department_id'])) {
        $dept_id = intval($_POST['department_id']);
        
        $doctor_query = "SELECT doctor_id, first_name, last_name, specialization 
                         FROM doctors 
                         WHERE department_id = ? AND status = 'active'
                         ORDER BY first_name";
        $stmt = $conn->prepare($doctor_query);
        $stmt->bind_param("i", $dept_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $doctors = [];
        while ($row = $result->fetch_assoc()) {
            $doctors[] = [
                'id' => $row['doctor_id'],
                'name' => 'Dr. ' . $row['first_name'] . ' ' . $row['last_name'],
                'specialization' => $row['specialization']
            ];
        }
        
        echo json_encode($doctors);
        exit();
    }
    
    // Cancel appointment
    if ($_POST['ajax'] === 'cancel_appointment') {
        $appointment_id = intval($_POST['appointment_id']);
        
        $sql = "UPDATE appointments SET status = 'cancelled' WHERE appointment_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $appointment_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Appointment cancelled']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
}

// Get filter parameters
$filter_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'pending';

// Get appointments with patient info
if ($filter_status == 'pending') {
    // Show all pending appointments regardless of date
    $query = "
        SELECT 
            a.*,
            p.first_name as patient_first,
            p.last_name as patient_last,
            p.patient_unique_id,
            p.phone as patient_phone,
            p.date_of_birth,
            d.doctor_id as assigned_doctor_id,
            d.first_name as doctor_first,
            d.last_name as doctor_last,
            dept.department_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
        LEFT JOIN departments dept ON d.department_id = dept.department_id
        WHERE a.status = 'pending'
        ORDER BY a.appointment_date, a.appointment_time";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
} else {
    // For other statuses, filter by date
    $query = "
        SELECT 
            a.*,
            p.first_name as patient_first,
            p.last_name as patient_last,
            p.patient_unique_id,
            p.phone as patient_phone,
            p.date_of_birth,
            d.doctor_id as assigned_doctor_id,
            d.first_name as doctor_first,
            d.last_name as doctor_last,
            dept.department_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
        LEFT JOIN departments dept ON d.department_id = dept.department_id
        WHERE a.appointment_date = ? AND a.status = ?
        ORDER BY a.appointment_time";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $filter_date, $filter_status);
    $stmt->execute();
}

$appointments_result = $stmt->get_result();

$appointments = [];
while ($row = $appointments_result->fetch_assoc()) {
    $appointments[] = $row;
}

// Get all departments for dropdown
$depts_query = "SELECT department_id, department_name FROM departments WHERE status = 'active' ORDER BY department_name";
$depts_result = $conn->query($depts_query);
$departments = $depts_result->fetch_all(MYSQLI_ASSOC);

// Get all doctors for quick reference
$doctors_query = "SELECT d.*, dept.department_name 
                  FROM doctors d 
                  LEFT JOIN departments dept ON d.department_id = dept.department_id 
                  WHERE d.status = 'active' 
                  ORDER BY d.first_name";
$doctors_result = $conn->query($doctors_query);
$all_doctors = $doctors_result->fetch_all(MYSQLI_ASSOC);

$conn->close();

// Helper function for status badge class
function getStatusClass($status) {
    $status = strtolower($status);
    if ($status === 'pending') {
        return 'status-pending';
    } elseif ($status === 'checked_in') {
        return 'status-checked';
    } elseif ($status === 'completed') {
        return 'status-completed';
    } elseif ($status === 'cancelled' || $status === 'no_show') {
        return 'status-cancelled';
    } else {
        return 'status-scheduled';
    }
}

// Helper function for status display text
function getStatusText($status) {
    $status = strtolower($status);
    if ($status === 'checked_in') {
        return 'checked in';
    } elseif ($status === 'no_show') {
        return 'no show';
    } else {
        return $status;
    }
}

// Helper function to get next available statuses
function getNextStatuses($current_status) {
    $statuses = [];
    switch($current_status) {
        case 'pending':
            $statuses = ['scheduled', 'cancelled'];
            break;
        case 'scheduled':
            $statuses = ['checked_in', 'cancelled'];
            break;
        case 'checked_in':
            $statuses = ['completed', 'cancelled'];
            break;
        case 'completed':
            $statuses = [];
            break;
        case 'cancelled':
            $statuses = ['pending'];
            break;
        default:
            $statuses = ['cancelled'];
    }
    return $statuses;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · manage appointments</title>
    <!-- Your original fonts and icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* YOUR ORIGINAL STYLES - RESTORED */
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
            text-decoration: none;
        }

        .btn-primary:hover {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
        }

        .filters-section {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .filter-row {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: flex-end;
        }

        .filter-group {
            flex: 1;
            min-width: 200px;
        }

        .filter-group label {
            display: block;
            color: #9aafd4;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .filter-select, .filter-input {
            width: 100%;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.8rem 1.5rem;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }

        .filter-select option {
            background: #0b0f1c;
        }

        .filter-select:focus, .filter-input:focus {
            border-color: #4d7cff;
        }

        .btn-filter {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            padding: 0.8rem 2rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            font-size: 1rem;
            min-width: 120px;
        }

        .btn-filter:hover {
            border-color: #4d7cff;
            color: white;
        }

        .appointments-table {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 1.5rem;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 1.2rem 1rem;
            color: #9aafd4;
            font-weight: 500;
            border-bottom: 2px solid #2d3855;
        }

        td {
            padding: 1.2rem 1rem;
            border-bottom: 1px solid #2a3650;
        }

        tr:hover td {
            background: rgba(77, 124, 255, 0.05);
        }

        .status-badge {
            padding: 0.4rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
            display: inline-block;
        }

        .status-pending {
            background: rgba(255, 193, 7, 0.1);
            color: #ffd966;
            border: 1px solid #ffc107;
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

        .status-completed {
            background: rgba(160, 120, 255, 0.1);
            color: #b89eff;
            border: 1px solid #8b6eff;
        }

        .status-cancelled {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
        }

        .action-btns {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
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
            font-size: 1rem;
        }

        .action-btn:hover {
            border-color: #4d7cff;
            color: white;
        }

        .action-btn.assign:hover {
            border-color: #4ade80;
            color: #4ade80;
        }

        .action-btn.checkin:hover {
            border-color: #4ade80;
            color: #4ade80;
        }

        .action-btn.cancel:hover {
            border-color: #ff6b6b;
            color: #ff6b6b;
        }

        .action-btn.status-btn {
            width: auto;
            border-radius: 30px;
            padding: 0 12px;
            font-size: 0.8rem;
        }

        .action-btn.status-btn:hover {
            background: #2b5bcf;
            border-color: #4d7cff;
            color: white;
        }

        .status-dropdown {
            background: rgba(20, 30, 50, 0.9);
            border: 1px solid #3f5590;
            border-radius: 30px;
            padding: 0.3rem 1rem;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 0.9rem;
            cursor: pointer;
            outline: none;
        }

        .status-dropdown option {
            background: #0b0f1c;
        }

        .no-doctor {
            color: #ffb3b3;
            font-style: italic;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(10px);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: rgba(8, 15, 30, 0.95);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 60px;
            padding: 3rem;
            max-width: 500px;
            width: 90%;
        }

        .modal-content h2 {
            margin-bottom: 2rem;
            text-align: center;
            color: white;
        }

        .modal-content .form-group {
            margin-bottom: 1.5rem;
        }

        .modal-content label {
            display: block;
            color: #9aafd4;
            margin-bottom: 0.5rem;
        }

        .modal-content select, .modal-content input {
            width: 100%;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 1rem 1.5rem;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
        }

        .modal-content select option {
            background: #0b0f1c;
        }

        .modal-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        .modal-buttons button {
            flex: 1;
            padding: 1rem;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-save {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
        }

        .btn-cancel {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
        }

        .btn-save:hover {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
        }

        .btn-cancel:hover {
            border-color: #4d7cff;
            color: white;
        }

        .empty-message {
            text-align: center;
            padding: 3rem;
            color: #8a9fd1;
            font-style: italic;
        }

        @media (max-width: 1000px) {
            .filter-row { flex-direction: column; align-items: stretch; }
            .btn-filter { width: 100%; }
        }
    </style>
</head>
<body>
    <!-- Your original 3D canvas background -->
    <canvas id="canvas-bg"></canvas>
    <div class="glow-spot"></div>
    <div class="glow-spot2"></div>

    <!-- Modal for assigning doctor -->
    <div class="modal" id="assignModal">
        <div class="modal-content">
            <h2>assign doctor</h2>
            <input type="hidden" id="assign_appointment_id">
            
            <div class="form-group">
                <label>select department</label>
                <select id="modal_department" onchange="loadModalDoctors()">
                    <option value="">Choose department</option>
                    <?php foreach ($departments as $dept): ?>
                    <option value="<?php echo $dept['department_id']; ?>">
                        <?php echo htmlspecialchars($dept['department_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>select doctor</label>
                <select id="modal_doctor">
                    <option value="">First select a department</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>date</label>
                <input type="date" id="modal_date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo date('Y-m-d'); ?>">
            </div>
            
            <div class="form-group">
                <label>time</label>
                <select id="modal_time">
                    <option value="09:00">09:00 AM</option>
                    <option value="10:00">10:00 AM</option>
                    <option value="11:00">11:00 AM</option>
                    <option value="13:00">01:00 PM</option>
                    <option value="14:00">02:00 PM</option>
                    <option value="15:00">03:00 PM</option>
                    <option value="16:00">04:00 PM</option>
                </select>
            </div>
            
            <div class="modal-buttons">
                <button class="btn-cancel" onclick="closeAssignModal()">cancel</button>
                <button class="btn-save" onclick="assignDoctor()">assign</button>
            </div>
        </div>
    </div>

    <!-- Quick Status Update Modal -->
    <div class="modal" id="statusModal">
        <div class="modal-content">
            <h2>update status</h2>
            <input type="hidden" id="status_appointment_id">
            
            <div class="form-group">
                <label>select new status</label>
                <select id="new_status">
                    <option value="pending">Pending</option>
                    <option value="scheduled">Scheduled</option>
                    <option value="checked_in">Checked In</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="no_show">No Show</option>
                </select>
            </div>
            
            <div class="form-group" id="doctor_select_group" style="display: none;">
                <label>assign doctor</label>
                <select id="status_doctor_id">
                    <option value="">Select doctor</option>
                    <?php foreach ($all_doctors as $doc): ?>
                    <option value="<?php echo $doc['doctor_id']; ?>">
                        Dr. <?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="modal-buttons">
                <button class="btn-cancel" onclick="closeStatusModal()">cancel</button>
                <button class="btn-save" onclick="updateAppointmentStatus()">update</button>
            </div>
        </div>
    </div>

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
            <h1>manage appointments</h1>
            <a href="book-appointment-staff.php" class="btn-primary">
                <i class="fas fa-plus-circle"></i> new appointment
            </a>
        </div>

        <!-- filters -->
        <div class="filters-section">
            <form method="GET" action="">
                <div class="filter-row">
                    <div class="filter-group">
                        <label>date</label>
                        <input type="date" class="filter-input" name="date" value="<?php echo htmlspecialchars($filter_date); ?>">
                    </div>
                    <div class="filter-group">
                        <label>status</label>
                        <select class="filter-select" name="status">
                            <option value="">all status</option>
                            <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>pending</option>
                            <option value="scheduled" <?php echo $filter_status == 'scheduled' ? 'selected' : ''; ?>>scheduled</option>
                            <option value="checked_in" <?php echo $filter_status == 'checked_in' ? 'selected' : ''; ?>>checked in</option>
                            <option value="completed" <?php echo $filter_status == 'completed' ? 'selected' : ''; ?>>completed</option>
                            <option value="cancelled" <?php echo $filter_status == 'cancelled' ? 'selected' : ''; ?>>cancelled</option>
                        </select>
                    </div>
                    <button type="submit" class="btn-filter">
                        <i class="fas fa-filter"></i> apply
                    </button>
                </div>
            </form>
        </div>

        <!-- appointments table -->
        <div class="appointments-table">
            <table>
                <thead>
                    <tr>
                        <th>date</th>
                        <th>time</th>
                        <th>patient</th>
                        <th>doctor</th>
                        <th>reason</th>
                        <th>status</th>
                        <th>actions</th>
                    </tr>
                </thead>
                <tbody id="appointmentsBody">
                    <?php if (empty($appointments)): ?>
                    <tr>
                        <td colspan="7" class="empty-message">No appointments found</td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($appointments as $appt): 
                            $patient_name = $appt['patient_first'] . ' ' . $appt['patient_last'];
                            $doctor_name = isset($appt['assigned_doctor_id']) && $appt['assigned_doctor_id'] ? 'Dr. ' . $appt['doctor_first'] . ' ' . $appt['doctor_last'] : '<span class="no-doctor">not assigned</span>';
                            $appt_time = date('h:i A', strtotime($appt['appointment_time']));
                            $appt_date = date('M j, Y', strtotime($appt['appointment_date']));
                            $statusClass = getStatusClass($appt['status']);
                            $statusText = getStatusText($appt['status']);
                        ?>
                        <tr>
                            <td><?php echo $appt_date; ?></td>
                            <td><strong><?php echo $appt_time; ?></strong></td>
                            <td>
                                <?php echo htmlspecialchars($patient_name); ?><br>
                                <small><?php echo htmlspecialchars($appt['patient_unique_id']); ?></small><br>
                                <small><?php echo htmlspecialchars($appt['patient_phone']); ?></small>
                            </td>
                            <td><?php echo $doctor_name; ?></td>
                            <td><?php echo htmlspecialchars($appt['reason']); ?></td>
                            <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo $statusText; ?></span></td>
                            <td>
                                <div class="action-btns">
                                    <!-- Status update button (always available) -->
                                    <button class="action-btn" onclick="openStatusModal(<?php echo $appt['appointment_id']; ?>, '<?php echo $appt['status']; ?>')" title="update status">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    
                                    <?php if ($appt['status'] === 'pending'): ?>
                                    <!-- Assign doctor button for pending appointments -->
                                    <button class="action-btn assign" onclick="openAssignModal(<?php echo $appt['appointment_id']; ?>)" title="assign doctor">
                                        <i class="fas fa-user-md"></i>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($appt['status'] === 'scheduled'): ?>
                                    <button class="action-btn checkin" onclick="quickUpdateStatus(<?php echo $appt['appointment_id']; ?>, 'checked_in')" title="check in">
                                        <i class="fas fa-check"></i>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($appt['status'] === 'checked_in'): ?>
                                    <button class="action-btn" onclick="quickUpdateStatus(<?php echo $appt['appointment_id']; ?>, 'completed')" title="complete">
                                        <i class="fas fa-check-double"></i>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if (!in_array($appt['status'], ['completed', 'cancelled', 'no_show'])): ?>
                                    <button class="action-btn cancel" onclick="quickUpdateStatus(<?php echo $appt['appointment_id']; ?>, 'cancelled')" title="cancel">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script>
        // Your original Three.js background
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

        // Status Modal functions
        let currentStatusAppointmentId = null;

        function openStatusModal(appointmentId, currentStatus) {
            currentStatusAppointmentId = appointmentId;
            document.getElementById('status_appointment_id').value = appointmentId;
            document.getElementById('new_status').value = currentStatus;
            
            // Show doctor select only if status is scheduled
            document.getElementById('doctor_select_group').style.display = 
                (currentStatus === 'pending') ? 'block' : 'none';
            
            document.getElementById('statusModal').classList.add('active');
        }

        function closeStatusModal() {
            document.getElementById('statusModal').classList.remove('active');
        }

        function updateAppointmentStatus() {
            const appointmentId = document.getElementById('status_appointment_id').value;
            const newStatus = document.getElementById('new_status').value;
            const doctorId = document.getElementById('status_doctor_id').value;
            
            let body = 'ajax=update_appointment_status&appointment_id=' + appointmentId + '&status=' + newStatus;
            
            // If doctor is selected and status is scheduled, include doctor_id
            if (newStatus === 'scheduled' && doctorId) {
                body += '&doctor_id=' + doctorId;
            }
            
            fetch('manage-appointments.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: body
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error updating status');
                console.error(error);
            });
        }

        // Quick status update (one-click)
        function quickUpdateStatus(appointmentId, newStatus) {
            if (!confirm(`Change appointment status to ${newStatus}?`)) {
                return;
            }
            
            fetch('manage-appointments.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax=update_appointment_status&appointment_id=' + appointmentId + '&status=' + newStatus
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error updating status');
                console.error(error);
            });
        }

        // Modal functions for assigning doctor
        let currentAppointmentId = null;

        function openAssignModal(appointmentId) {
            currentAppointmentId = appointmentId;
            document.getElementById('assign_appointment_id').value = appointmentId;
            document.getElementById('assignModal').classList.add('active');
        }

        function closeAssignModal() {
            document.getElementById('assignModal').classList.remove('active');
        }

        function loadModalDoctors() {
            const deptId = document.getElementById('modal_department').value;
            const doctorSelect = document.getElementById('modal_doctor');
            
            if (!deptId) {
                doctorSelect.innerHTML = '<option value="">First select a department</option>';
                return;
            }

            fetch('manage-appointments.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax=get_doctors&department_id=' + deptId
            })
            .then(response => response.json())
            .then(doctors => {
                let options = '<option value="">Choose doctor</option>';
                doctors.forEach(doc => {
                    options += `<option value="${doc.id}">${doc.name} - ${doc.specialization}</option>`;
                });
                doctorSelect.innerHTML = options;
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error loading doctors');
            });
        }

        function assignDoctor() {
            const doctorId = document.getElementById('modal_doctor').value;
            const date = document.getElementById('modal_date').value;
            const time = document.getElementById('modal_time').value;
            
            if (!doctorId) {
                alert('Please select a doctor');
                return;
            }
            
            if (!date || !time) {
                alert('Please select date and time');
                return;
            }
            
            fetch('manage-appointments.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax=assign_doctor&appointment_id=' + currentAppointmentId + 
                      '&doctor_id=' + doctorId + 
                      '&appointment_date=' + date + 
                      '&appointment_time=' + time
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Doctor assigned successfully');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error assigning doctor');
                console.error(error);
            });
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>