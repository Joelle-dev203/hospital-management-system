<?php
// register-patient.php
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

// Get staff information for header
if (isset($_SESSION['staff_id'])) {
    $staff_id = $_SESSION['staff_id'];
    $staff_query = "SELECT first_name, last_name FROM staff WHERE staff_id = ?";
} else {
    $staff_id = $_SESSION['user_id'];
    $staff_query = "SELECT first_name, last_name FROM staff WHERE staff_id = ?";
}

$stmt = $conn->prepare($staff_query);
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff_result = $stmt->get_result();
$staff = $staff_result->fetch_assoc();

// Get departments for dropdown
$depts_query = "SELECT department_id, department_name FROM departments WHERE status = 'active' ORDER BY department_name";
$departments = $conn->query($depts_query);

// Get doctors for dropdown (will be loaded via AJAX based on department)
$doctors_query = "SELECT doctor_id, first_name, last_name, specialization FROM doctors WHERE status = 'active' ORDER BY first_name";
$doctors = $conn->query($doctors_query);

$message = '';
$message_type = '';
$patient_id = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_patient'])) {
    
    // ===== PATIENT INFORMATION =====
    $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
    $last_name = mysqli_real_escape_string($conn, $_POST['last_name']);
    $dob = $_POST['dob'];
    $gender = $_POST['gender'];
    $marital_status = mysqli_real_escape_string($conn, $_POST['marital_status'] ?? '');
    $occupation = mysqli_real_escape_string($conn, $_POST['occupation'] ?? '');
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $alt_phone = mysqli_real_escape_string($conn, $_POST['alt_phone'] ?? '');
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);
    $city = mysqli_real_escape_string($conn, $_POST['city'] ?? '');
    $region = mysqli_real_escape_string($conn, $_POST['region'] ?? '');
    $postal_code = mysqli_real_escape_string($conn, $_POST['postal_code'] ?? '');
    
    // Emergency contact
    $emergency_name = mysqli_real_escape_string($conn, $_POST['emergency_name'] ?? '');
    $emergency_relation = mysqli_real_escape_string($conn, $_POST['emergency_relation'] ?? '');
    $emergency_phone = mysqli_real_escape_string($conn, $_POST['emergency_phone'] ?? '');
    
    // Insurance
    $has_insurance = isset($_POST['has_insurance']) ? 1 : 0;
    $insurance_provider = $has_insurance ? mysqli_real_escape_string($conn, $_POST['insurance_provider'] ?? '') : null;
    $policy_number = $has_insurance ? mysqli_real_escape_string($conn, $_POST['policy_number'] ?? '') : null;
    $coverage = $has_insurance ? mysqli_real_escape_string($conn, $_POST['coverage'] ?? '') : null;
    $insurance_expiry = $has_insurance ? $_POST['insurance_expiry'] ?? null : null;
    
    $notes = mysqli_real_escape_string($conn, $_POST['notes'] ?? '');
    
    // ===== APPOINTMENT INFORMATION =====
    $book_appointment = isset($_POST['book_appointment']) ? 1 : 0;
    $doctor_id = $book_appointment ? intval($_POST['doctor_id']) : null;
    $appointment_date = $book_appointment ? $_POST['appointment_date'] : null;
    $appointment_time = $book_appointment ? $_POST['appointment_time'] : null;
    $appointment_reason = $book_appointment ? mysqli_real_escape_string($conn, $_POST['appointment_reason'] ?? '') : '';
    
    // Validate required fields
    $errors = [];
    if (empty($first_name)) $errors[] = "First name is required";
    if (empty($last_name)) $errors[] = "Last name is required";
    if (empty($dob)) $errors[] = "Date of birth is required";
    if (empty($gender)) $errors[] = "Gender is required";
    if (empty($phone)) $errors[] = "Phone number is required";
    if (empty($email)) $errors[] = "Email is required";
    if (empty($address)) $errors[] = "Address is required";
    
    // Validate email format
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }
    
    // Check for duplicate email
    if (!empty($email)) {
        $check_email = $conn->prepare("SELECT patient_id FROM patients WHERE email = ?");
        $check_email->bind_param("s", $email);
        $check_email->execute();
        $check_email->store_result();
        if ($check_email->num_rows > 0) {
            $errors[] = "Email already exists in database";
        }
    }
    
    // Check for duplicate phone
    if (!empty($phone)) {
        $check_phone = $conn->prepare("SELECT patient_id FROM patients WHERE phone = ?");
        $check_phone->bind_param("s", $phone);
        $check_phone->execute();
        $check_phone->store_result();
        if ($check_phone->num_rows > 0) {
            $errors[] = "Phone number already exists in database";
        }
    }
    
    // Validate appointment fields if booking appointment
    if ($book_appointment) {
        if (empty($doctor_id)) $errors[] = "Please select a doctor";
        if (empty($appointment_date)) $errors[] = "Appointment date is required";
        if (empty($appointment_time)) $errors[] = "Appointment time is required";
        if (empty($appointment_reason)) $errors[] = "Reason for visit is required";
        
        // Check if slot is available
        if (!empty($doctor_id) && !empty($appointment_date) && !empty($appointment_time)) {
            $check_slot = $conn->prepare("SELECT appointment_id FROM appointments 
                                         WHERE doctor_id = ? AND appointment_date = ? AND appointment_time = ? 
                                         AND status NOT IN ('cancelled', 'no_show')");
            $check_slot->bind_param("iss", $doctor_id, $appointment_date, $appointment_time);
            $check_slot->execute();
            $check_slot->store_result();
            if ($check_slot->num_rows > 0) {
                $errors[] = "This time slot is already booked! Please select another time.";
            }
        }
    }
    
    if (empty($errors)) {
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Generate unique patient ID
            $patient_unique_id = 'P-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
            
            // Insert patient
            $sql = "INSERT INTO patients (
                patient_unique_id, first_name, last_name, date_of_birth, gender,
                marital_status, occupation, phone, alternate_phone, email, address,
                city, region, postal_code, emergency_contact_name, emergency_contact_relation,
                emergency_contact_phone, insurance_provider, insurance_policy_number,
                insurance_coverage, insurance_expiry, notes, registered_by, registration_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            
            $registered_by = $staff['first_name'] . ' ' . $staff['last_name'];
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "sssssssssssssssssssssss",
                $patient_unique_id,
                $first_name,
                $last_name,
                $dob,
                $gender,
                $marital_status,
                $occupation,
                $phone,
                $alt_phone,
                $email,
                $address,
                $city,
                $region,
                $postal_code,
                $emergency_name,
                $emergency_relation,
                $emergency_phone,
                $insurance_provider,
                $policy_number,
                $coverage,
                $insurance_expiry,
                $notes,
                $registered_by
            );
            
            if (!$stmt->execute()) {
                throw new Exception("Error inserting patient: " . $conn->error);
            }
            
            $new_patient_id = $stmt->insert_id;
            
            // Book appointment if requested
            if ($book_appointment) {
                $appointment_unique_id = 'A-' . date('Ymd') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
                
                $sql = "INSERT INTO appointments (
                    appointment_unique_id, patient_id, doctor_id, 
                    appointment_date, appointment_time, reason, status, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, 'scheduled', ?, NOW())";
                
                $stmt = $conn->prepare($sql);
                $created_by = $staff['first_name'] . ' ' . $staff['last_name'];
                $stmt->bind_param("siissss", $appointment_unique_id, $new_patient_id, $doctor_id, $appointment_date, $appointment_time, $appointment_reason, $created_by);
                
                if (!$stmt->execute()) {
                    throw new Exception("Error booking appointment: " . $conn->error);
                }
                
                $appointment_id = $appointment_unique_id;
            }
            
            // Commit transaction
            $conn->commit();
            
            $message = "Patient registered successfully! ID: " . $patient_unique_id;
            if ($book_appointment) {
                $message .= " and appointment booked (ID: " . $appointment_unique_id . ")";
            }
            $message_type = "success";
            $patient_id = $patient_unique_id;
            
        } catch (Exception $e) {
            $conn->rollback();
            $message = "Error: " . $e->getMessage();
            $message_type = "error";
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "error";
    }
}

// Check for duplicates via AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] === 'check_duplicates') {
    header('Content-Type: application/json');
    
    $first_name = $_GET['first_name'] ?? '';
    $last_name = $_GET['last_name'] ?? '';
    $phone = $_GET['phone'] ?? '';
    $email = $_GET['email'] ?? '';
    
    $conditions = [];
    $params = [];
    $types = "";
    
    if (!empty($first_name) && !empty($last_name)) {
        $conditions[] = "(first_name = ? AND last_name = ?)";
        $params[] = $first_name;
        $params[] = $last_name;
        $types .= "ss";
    }
    
    if (!empty($phone)) {
        $conditions[] = "phone = ?";
        $params[] = $phone;
        $types .= "s";
    }
    
    if (!empty($email)) {
        $conditions[] = "email = ?";
        $params[] = $email;
        $types .= "s";
    }
    
    if (empty($conditions)) {
        echo json_encode(['found' => false, 'message' => 'No criteria provided']);
        exit();
    }
    
    $sql = "SELECT patient_unique_id, first_name, last_name, phone, email FROM patients WHERE " . implode(" OR ", $conditions) . " LIMIT 5";
    $stmt = $conn->prepare($sql);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $duplicates = [];
    while ($row = $result->fetch_assoc()) {
        $duplicates[] = $row;
    }
    
    if (count($duplicates) > 0) {
        echo json_encode(['found' => true, 'duplicates' => $duplicates]);
    } else {
        echo json_encode(['found' => false, 'message' => 'No duplicates found']);
    }
    exit();
}

// Get available time slots via AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_slots') {
    header('Content-Type: application/json');
    
    $doctor_id = intval($_GET['doctor_id']);
    $date = $_GET['date'];
    
    // Get booked slots
    $booked_query = "SELECT appointment_time FROM appointments 
                     WHERE doctor_id = ? AND appointment_date = ? 
                     AND status NOT IN ('cancelled', 'no_show')";
    $stmt = $conn->prepare($booked_query);
    $stmt->bind_param("is", $doctor_id, $date);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $booked = [];
    while ($row = $result->fetch_assoc()) {
        $booked[] = $row['appointment_time'];
    }
    
    // Generate all possible slots (9 AM to 5 PM, hourly)
    $all_slots = ['09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
    $available = array_diff($all_slots, $booked);
    
    echo json_encode(array_values($available));
    exit();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · register patient</title>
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

        .registration-form {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 3rem;
            margin-bottom: 2rem;
        }

        .form-section {
            margin-bottom: 3rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #2a3650;
        }

        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .section-title {
            font-size: 1.5rem;
            color: #d3e5ff;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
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

        .input-wrapper textarea {
            min-height: 100px;
            resize: vertical;
        }

        .input-wrapper select {
            cursor: pointer;
        }

        .input-wrapper select option {
            background: #0b0f1c;
            color: white;
        }

        .input-wrapper input::placeholder,
        .input-wrapper textarea::placeholder {
            color: #44567a;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #c5d5ff;
            margin-top: 1rem;
        }

        .checkbox-group input[type="checkbox"] {
            accent-color: #4d7cff;
            width: 18px;
            height: 18px;
        }

        .appointment-section {
            background: rgba(77, 124, 255, 0.1);
            border: 1px solid #4d7cff;
            border-radius: 40px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .appointment-section h3 {
            color: #4d7cff;
            margin-bottom: 1.5rem;
        }

        .time-slots {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin: 1rem 0;
        }

        .time-slot {
            background: rgba(255,255,255,0.02);
            border: 1px solid #2f3b5a;
            border-radius: 40px;
            padding: 0.8rem 2rem;
            cursor: pointer;
            transition: 0.2s;
        }

        .time-slot:hover {
            border-color: #4d7cff;
        }

        .time-slot.selected {
            background: #2b5bcf;
            border-color: #7ba2ff;
        }

        .duplicate-check {
            background: rgba(255, 179, 77, 0.1);
            border: 1px solid #ffb34d;
            border-radius: 40px;
            padding: 1rem 2rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .duplicate-check i {
            color: #ffb34d;
            font-size: 1.5rem;
        }

        .duplicate-check .btn-check {
            background: transparent;
            border: 1px solid #ffb34d;
            color: #ffb34d;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            margin-left: auto;
        }

        .duplicate-check .btn-check:hover {
            background: rgba(255, 179, 77, 0.1);
        }

        .form-actions {
            display: flex;
            gap: 1.5rem;
            margin-top: 3rem;
            flex-wrap: wrap;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1.2rem 3rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex: 1;
            justify-content: center;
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
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1.2rem 3rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex: 1;
            justify-content: center;
            text-decoration: none;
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

        .required-field::after {
            content: '*';
            color: #ff6b6b;
            margin-left: 4px;
        }

        .field-hint {
            color: #6a7daa;
            font-size: 0.8rem;
            margin-top: 0.3rem;
            margin-left: 1.5rem;
        }

        .duplicate-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .duplicate-content {
            background: #1a2542;
            border-radius: 50px;
            padding: 2rem;
            max-width: 600px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }

        .duplicate-item {
            background: rgba(255, 179, 77, 0.1);
            border: 1px solid #ffb34d;
            border-radius: 30px;
            padding: 1rem;
            margin-bottom: 1rem;
        }

        @media (max-width: 700px) {
            .registration-form { padding: 1.5rem; }
            .form-actions { flex-direction: column; }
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

        <a href="patient-search.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to patient search
        </a>

        <div class="page-header">
            <h1>register new patient</h1>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
                <?php if ($patient_id): ?>
                    <br><a href="patient-profile.php?id=<?php echo $patient_id; ?>" style="color: white; text-decoration: underline;">View patient profile</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- duplicate check warning -->
        <div class="duplicate-check">
            <i class="fas fa-exclamation-triangle"></i>
            <span>Check for existing patient before registering a new one</span>
            <button class="btn-check" onclick="checkDuplicates()">
                <i class="fas fa-search"></i> check duplicates
            </button>
        </div>

        <!-- Duplicate results modal -->
        <div id="duplicateModal" class="duplicate-modal">
            <div class="duplicate-content">
                <h2 style="margin-bottom: 1.5rem; color: #ffb34d;">
                    <i class="fas fa-exclamation-triangle"></i> Possible Duplicates Found
                </h2>
                <div id="duplicateList"></div>
                <div style="display: flex; gap: 1rem; margin-top: 2rem;">
                    <button class="btn-secondary" onclick="closeDuplicateModal()">Continue Registration</button>
                    <button class="btn-primary" onclick="viewDuplicate()">View Selected</button>
                </div>
            </div>
        </div>

        <form class="registration-form" method="POST" action="">
            <!-- personal information -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-user-circle"></i>
                    <h2>personal information</h2>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="required-field">first name</label>
                        <div class="input-wrapper">
                            <i class="fas fa-user"></i>
                            <input type="text" name="first_name" id="firstName" placeholder="e.g., John" required value="<?php echo isset($_POST['first_name']) ? htmlspecialchars($_POST['first_name']) : ''; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="required-field">last name</label>
                        <div class="input-wrapper">
                            <i class="fas fa-user"></i>
                            <input type="text" name="last_name" id="lastName" placeholder="e.g., Mbappe" required value="<?php echo isset($_POST['last_name']) ? htmlspecialchars($_POST['last_name']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="required-field">date of birth</label>
                        <div class="input-wrapper">
                            <i class="fas fa-calendar"></i>
                            <input type="date" name="dob" id="dob" required value="<?php echo isset($_POST['dob']) ? htmlspecialchars($_POST['dob']) : ''; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="required-field">gender</label>
                        <div class="input-wrapper">
                            <i class="fas fa-venus-mars"></i>
                            <select name="gender" id="gender" required>
                                <option value="">select gender</option>
                                <option value="M" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'M') ? 'selected' : ''; ?>>male</option>
                                <option value="F" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'F') ? 'selected' : ''; ?>>female</option>
                                <option value="O" <?php echo (isset($_POST['gender']) && $_POST['gender'] === 'O') ? 'selected' : ''; ?>>other</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>marital status</label>
                        <div class="input-wrapper">
                            <i class="fas fa-heart"></i>
                            <select name="marital_status" id="maritalStatus">
                                <option value="">select</option>
                                <option value="single" <?php echo (isset($_POST['marital_status']) && $_POST['marital_status'] === 'single') ? 'selected' : ''; ?>>single</option>
                                <option value="married" <?php echo (isset($_POST['marital_status']) && $_POST['marital_status'] === 'married') ? 'selected' : ''; ?>>married</option>
                                <option value="divorced" <?php echo (isset($_POST['marital_status']) && $_POST['marital_status'] === 'divorced') ? 'selected' : ''; ?>>divorced</option>
                                <option value="widowed" <?php echo (isset($_POST['marital_status']) && $_POST['marital_status'] === 'widowed') ? 'selected' : ''; ?>>widowed</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>occupation</label>
                        <div class="input-wrapper">
                            <i class="fas fa-briefcase"></i>
                            <input type="text" name="occupation" id="occupation" placeholder="e.g., teacher" value="<?php echo isset($_POST['occupation']) ? htmlspecialchars($_POST['occupation']) : ''; ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- contact information -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-address-card"></i>
                    <h2>contact information</h2>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="required-field">phone number</label>
                        <div class="input-wrapper">
                            <i class="fas fa-phone"></i>
                            <input type="tel" name="phone" id="phone" placeholder="+237 6XX XXX XXX" required value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>">
                        </div>
                        <div class="field-hint">primary contact number</div>
                    </div>
                    <div class="form-group">
                        <label>alternate phone</label>
                        <div class="input-wrapper">
                            <i class="fas fa-phone-alt"></i>
                            <input type="tel" name="alt_phone" id="altPhone" placeholder="+237 6XX XXX XXX" value="<?php echo isset($_POST['alt_phone']) ? htmlspecialchars($_POST['alt_phone']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="required-field">email address</label>
                        <div class="input-wrapper">
                            <i class="fas fa-envelope"></i>
                            <input type="email" name="email" id="email" placeholder="patient@example.com" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="required-field">address</label>
                    <div class="input-wrapper">
                        <i class="fas fa-map-marker-alt"></i>
                        <input type="text" name="address" id="address" placeholder="street address" required value="<?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>city</label>
                        <div class="input-wrapper">
                            <i class="fas fa-city"></i>
                            <input type="text" name="city" id="city" placeholder="e.g., Douala" value="<?php echo isset($_POST['city']) ? htmlspecialchars($_POST['city']) : ''; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>region</label>
                        <div class="input-wrapper">
                            <i class="fas fa-map"></i>
                            <select name="region" id="region">
                                <option value="">select region</option>
                                <option value="littoral" <?php echo (isset($_POST['region']) && $_POST['region'] === 'littoral') ? 'selected' : ''; ?>>littoral</option>
                                <option value="centre" <?php echo (isset($_POST['region']) && $_POST['region'] === 'centre') ? 'selected' : ''; ?>>centre</option>
                                <option value="north" <?php echo (isset($_POST['region']) && $_POST['region'] === 'north') ? 'selected' : ''; ?>>north</option>
                                <option value="west" <?php echo (isset($_POST['region']) && $_POST['region'] === 'west') ? 'selected' : ''; ?>>west</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>postal code</label>
                        <div class="input-wrapper">
                            <i class="fas fa-mail-bulk"></i>
                            <input type="text" name="postal_code" id="postalCode" placeholder="e.g., 12345" value="<?php echo isset($_POST['postal_code']) ? htmlspecialchars($_POST['postal_code']) : ''; ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- emergency contact -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-ambulance"></i>
                    <h2>emergency contact</h2>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>contact name</label>
                        <div class="input-wrapper">
                            <i class="fas fa-user"></i>
                            <input type="text" name="emergency_name" id="emergencyName" placeholder="full name" value="<?php echo isset($_POST['emergency_name']) ? htmlspecialchars($_POST['emergency_name']) : ''; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>relationship</label>
                        <div class="input-wrapper">
                            <i class="fas fa-heart"></i>
                            <input type="text" name="emergency_relation" id="emergencyRelation" placeholder="e.g., spouse, parent" value="<?php echo isset($_POST['emergency_relation']) ? htmlspecialchars($_POST['emergency_relation']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>emergency phone</label>
                        <div class="input-wrapper">
                            <i class="fas fa-phone"></i>
                            <input type="tel" name="emergency_phone" id="emergencyPhone" placeholder="+237 6XX XXX XXX" value="<?php echo isset($_POST['emergency_phone']) ? htmlspecialchars($_POST['emergency_phone']) : ''; ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- insurance information -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-shield-alt"></i>
                    <h2>insurance information</h2>
                </div>

                <div class="checkbox-group">
                    <input type="checkbox" name="has_insurance" id="hasInsurance" <?php echo isset($_POST['has_insurance']) ? 'checked' : ''; ?> onchange="toggleInsurance()">
                    <label for="hasInsurance">patient has insurance coverage</label>
                </div>

                <div id="insuranceFields" style="<?php echo isset($_POST['has_insurance']) ? 'display: block;' : 'display: none;'; ?>">
                    <div class="form-row">
                        <div class="form-group">
                            <label>insurance provider</label>
                            <div class="input-wrapper">
                                <i class="fas fa-building"></i>
                                <input type="text" name="insurance_provider" id="insuranceProvider" placeholder="e.g., AXA Cameroon" value="<?php echo isset($_POST['insurance_provider']) ? htmlspecialchars($_POST['insurance_provider']) : ''; ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>policy number</label>
                            <div class="input-wrapper">
                                <i class="fas fa-id-card"></i>
                                <input type="text" name="policy_number" id="policyNumber" placeholder="e.g., INS-12345" value="<?php echo isset($_POST['policy_number']) ? htmlspecialchars($_POST['policy_number']) : ''; ?>">
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>coverage percentage</label>
                            <div class="input-wrapper">
                                <i class="fas fa-percent"></i>
                                <input type="text" name="coverage" id="coverage" placeholder="e.g., 80%" value="<?php echo isset($_POST['coverage']) ? htmlspecialchars($_POST['coverage']) : ''; ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>expiry date</label>
                            <div class="input-wrapper">
                                <i class="fas fa-calendar-times"></i>
                                <input type="date" name="insurance_expiry" id="insuranceExpiry" value="<?php echo isset($_POST['insurance_expiry']) ? htmlspecialchars($_POST['insurance_expiry']) : ''; ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- appointment booking section - NEW -->
            <div class="appointment-section">
                <h3><i class="fas fa-calendar-plus"></i> book appointment (optional)</h3>
                
                <div class="checkbox-group" style="margin-bottom: 1.5rem;">
                    <input type="checkbox" name="book_appointment" id="bookAppointment" <?php echo isset($_POST['book_appointment']) ? 'checked' : ''; ?> onchange="toggleAppointment()">
                    <label for="bookAppointment">book an appointment for this patient</label>
                </div>

                <div id="appointmentFields" style="<?php echo isset($_POST['book_appointment']) ? 'display: block;' : 'display: none;'; ?>">
                    <div class="form-row">
                        <div class="form-group">
                            <label>department</label>
                            <div class="input-wrapper">
                                <i class="fas fa-building"></i>
                                <select name="department" id="department" onchange="loadDoctors()">
                                    <option value="">select department</option>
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
                        </div>
                        <div class="form-group">
                            <label>doctor</label>
                            <div class="input-wrapper">
                                <i class="fas fa-user-md"></i>
                                <select name="doctor_id" id="doctor" onchange="loadTimeSlots()">
                                    <option value="">select doctor</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>appointment date</label>
                            <div class="input-wrapper">
                                <i class="fas fa-calendar"></i>
                                <input type="date" name="appointment_date" id="appointmentDate" min="<?php echo date('Y-m-d'); ?>" onchange="loadTimeSlots()" value="<?php echo isset($_POST['appointment_date']) ? htmlspecialchars($_POST['appointment_date']) : ''; ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>appointment time</label>
                            <div class="input-wrapper">
                                <i class="fas fa-clock"></i>
                                <select name="appointment_time" id="appointmentTime">
                                    <option value="">select time</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>reason for visit</label>
                        <div class="input-wrapper">
                            <i class="fas fa-notes-medical"></i>
                            <textarea name="appointment_reason" id="appointmentReason" placeholder="e.g., chest pain, follow-up, annual checkup..."><?php echo isset($_POST['appointment_reason']) ? htmlspecialchars($_POST['appointment_reason']) : ''; ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- additional notes -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-sticky-note"></i>
                    <h2>additional notes</h2>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <i class="fas fa-pen"></i>
                        <textarea name="notes" id="notes" placeholder="any relevant medical history, allergies, or notes..."><?php echo isset($_POST['notes']) ? htmlspecialchars($_POST['notes']) : ''; ?></textarea>
                    </div>
                </div>
            </div>

            <!-- form actions -->
            <div class="form-actions">
                <button type="button" class="btn-secondary" onclick="cancelRegistration()">
                    <i class="fas fa-times"></i> cancel
                </button>
                <button type="submit" name="register_patient" class="btn-primary">
                    <i class="fas fa-save"></i> register patient
                </button>
            </div>
        </form>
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

        // Toggle insurance fields
        function toggleInsurance() {
            const checked = document.getElementById('hasInsurance').checked;
            document.getElementById('insuranceFields').style.display = checked ? 'block' : 'none';
        }

        // Toggle appointment fields
        function toggleAppointment() {
            const checked = document.getElementById('bookAppointment').checked;
            document.getElementById('appointmentFields').style.display = checked ? 'block' : 'none';
        }

        // Load doctors based on department
        function loadDoctors() {
            const deptId = document.getElementById('department').value;
            const doctorSelect = document.getElementById('doctor');
            
            if (!deptId) {
                doctorSelect.innerHTML = '<option value="">select doctor</option>';
                return;
            }

            // In a real app, you'd fetch doctors by department
            // For now, we'll just show all doctors
            doctorSelect.innerHTML = '<option value="">select doctor</option>';
            <?php 
            if ($doctors) {
                $doctors->data_seek(0);
                while ($doc = $doctors->fetch_assoc()): 
            ?>
            if (true) { // You'd filter by department here
                doctorSelect.innerHTML += `<option value="<?php echo $doc['doctor_id']; ?>">Dr. <?php echo $doc['first_name'] . ' ' . $doc['last_name']; ?> (<?php echo $doc['specialization']; ?>)</option>`;
            }
            <?php 
                endwhile;
            } 
            ?>
        }

        // Load available time slots
        function loadTimeSlots() {
            const doctorId = document.getElementById('doctor').value;
            const date = document.getElementById('appointmentDate').value;
            const timeSelect = document.getElementById('appointmentTime');
            
            if (!doctorId || !date) {
                timeSelect.innerHTML = '<option value="">select time</option>';
                return;
            }

            fetch(`register-patient.php?ajax=get_slots&doctor_id=${doctorId}&date=${date}`)
                .then(response => response.json())
                .then(slots => {
                    timeSelect.innerHTML = '<option value="">select time</option>';
                    slots.forEach(slot => {
                        timeSelect.innerHTML += `<option value="${slot}">${slot}</option>`;
                    });
                });
        }

        // Check for duplicate patients via AJAX
        function checkDuplicates() {
            const firstName = document.getElementById('firstName').value;
            const lastName = document.getElementById('lastName').value;
            const phone = document.getElementById('phone').value;
            const email = document.getElementById('email').value;

            if (!firstName && !lastName && !phone && !email) {
                alert('Please enter at least one field to check for duplicates');
                return;
            }

            let url = `register-patient.php?ajax=check_duplicates&first_name=${encodeURIComponent(firstName)}&last_name=${encodeURIComponent(lastName)}&phone=${encodeURIComponent(phone)}&email=${encodeURIComponent(email)}`;
            
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.found) {
                        showDuplicateModal(data.duplicates);
                    } else {
                        alert('No duplicates found. You can proceed with registration.');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error checking duplicates');
                });
        }

        // Show duplicate modal
        function showDuplicateModal(duplicates) {
            const modal = document.getElementById('duplicateModal');
            const list = document.getElementById('duplicateList');
            
            let html = '<p style="margin-bottom: 1rem;">The following similar patients were found:</p>';
            
            duplicates.forEach(dup => {
                html += `
                    <div class="duplicate-item">
                        <p><strong>${dup.first_name} ${dup.last_name}</strong> (${dup.patient_unique_id})</p>
                        <p>📞 ${dup.phone} | ✉️ ${dup.email}</p>
                        <button class="btn-check" onclick="selectDuplicate('${dup.patient_unique_id}')" style="margin-top: 0.5rem;">
                            <i class="fas fa-eye"></i> view this patient
                        </button>
                    </div>
                `;
            });
            
            list.innerHTML = html;
            modal.style.display = 'flex';
        }

        function closeDuplicateModal() {
            document.getElementById('duplicateModal').style.display = 'none';
        }

        function selectDuplicate(id) {
            window.location.href = `patient-profile.php?id=${id}`;
        }

        function viewDuplicate() {
            alert('Please click on "view this patient" for the duplicate you want to check');
        }

        // Cancel registration
        function cancelRegistration() {
            if (confirm('Discard changes and go back?')) {
                window.location.href = 'patient-search.php';
            }
        }

        // Logout
        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>