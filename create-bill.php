<?php
// create-bill.php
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

$message = '';
$message_type = '';
$invoice_id = '';

// Get patient ID from URL if provided
$selected_patient_id = isset($_GET['patient']) ? intval($_GET['patient']) : 0;
$selected_appointment_id = isset($_GET['appointment']) ? intval($_GET['appointment']) : 0;

// Get patient details if ID provided
$selected_patient = null;
if ($selected_patient_id > 0) {
    $patient_query = "SELECT patient_id, patient_unique_id, first_name, last_name FROM patients WHERE patient_id = ?";
    $stmt = $conn->prepare($patient_query);
    $stmt->bind_param("i", $selected_patient_id);
    $stmt->execute();
    $patient_result = $stmt->get_result();
    if ($patient_result->num_rows > 0) {
        $selected_patient = $patient_result->fetch_assoc();
    }
}

// Get appointment details if ID provided
$selected_appointment = null;
if ($selected_appointment_id > 0) {
    $appt_query = "
        SELECT a.*, 
               d.first_name as doctor_first, d.last_name as doctor_last,
               p.first_name as patient_first, p.last_name as patient_last,
               p.patient_unique_id
        FROM appointments a
        JOIN doctors d ON a.doctor_id = d.doctor_id
        JOIN patients p ON a.patient_id = p.patient_id
        WHERE a.appointment_id = ?
    ";
    $stmt = $conn->prepare($appt_query);
    $stmt->bind_param("i", $selected_appointment_id);
    $stmt->execute();
    $appt_result = $stmt->get_result();
    if ($appt_result->num_rows > 0) {
        $selected_appointment = $appt_result->fetch_assoc();
        $selected_patient_id = $selected_appointment['patient_id'];
        
        // Get patient info from appointment
        $patient_query = "SELECT patient_id, patient_unique_id, first_name, last_name FROM patients WHERE patient_id = ?";
        $stmt = $conn->prepare($patient_query);
        $stmt->bind_param("i", $selected_patient_id);
        $stmt->execute();
        $patient_result = $stmt->get_result();
        $selected_patient = $patient_result->fetch_assoc();
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_bill'])) {
    
    $patient_id = intval($_POST['patient_id']);
    $appointment_id = !empty($_POST['appointment_id']) ? intval($_POST['appointment_id']) : null;
    $invoice_date = $_POST['invoice_date'];
    $due_date = $_POST['due_date'];
    
    // Get consultation and lab fees
    $consultation_fee = floatval($_POST['consultation_fee'] ?? 0);
    $lab_fee = floatval($_POST['lab_fee'] ?? 0);
    $other_fee = floatval($_POST['other_fee'] ?? 0);
    $other_description = mysqli_real_escape_string($conn, $_POST['other_description'] ?? 'Other services');
    
    $notes = mysqli_real_escape_string($conn, $_POST['notes'] ?? '');
    
    // Calculate totals
    $subtotal = $consultation_fee + $lab_fee + $other_fee;
    $tax_rate = 19.25; // Fixed tax rate
    $tax_amount = $subtotal * ($tax_rate / 100);
    $total_amount = $subtotal + $tax_amount;
    
    // Validate
    $errors = [];
    if ($patient_id <= 0) $errors[] = "Please select a patient";
    if ($subtotal <= 0) $errors[] = "At least one fee must be entered";
    if (empty($invoice_date)) $errors[] = "Invoice date is required";
    if (empty($due_date)) $errors[] = "Due date is required";
    
    if (empty($errors)) {
        // Generate unique invoice ID
        $invoice_unique_id = 'INV-' . date('Ymd') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // Check if billing table exists, create if not
        $table_check = $conn->query("SHOW TABLES LIKE 'billing'");
        if ($table_check->num_rows == 0) {
            $create_table = "
                CREATE TABLE billing (
                    invoice_id INT PRIMARY KEY AUTO_INCREMENT,
                    invoice_unique_id VARCHAR(30) UNIQUE NOT NULL,
                    patient_id INT NOT NULL,
                    appointment_id INT,
                    invoice_date DATE NOT NULL,
                    due_date DATE NOT NULL,
                    consultation_fee DECIMAL(10,2) DEFAULT 0,
                    lab_fee DECIMAL(10,2) DEFAULT 0,
                    other_fee DECIMAL(10,2) DEFAULT 0,
                    other_description VARCHAR(255),
                    subtotal DECIMAL(10,2) NOT NULL,
                    tax_rate DECIMAL(5,2) DEFAULT 19.25,
                    tax_amount DECIMAL(10,2) DEFAULT 0,
                    total_amount DECIMAL(10,2) NOT NULL,
                    amount_paid DECIMAL(10,2) DEFAULT 0,
                    balance DECIMAL(10,2) GENERATED ALWAYS AS (total_amount - amount_paid) STORED,
                    payment_status ENUM('paid', 'partial', 'pending', 'overdue') DEFAULT 'pending',
                    notes TEXT,
                    created_by VARCHAR(100),
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_patient (patient_id),
                    INDEX idx_status (payment_status),
                    FOREIGN KEY (patient_id) REFERENCES patients(patient_id),
                    FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id)
                )
            ";
            if (!$conn->query($create_table)) {
                $message = "Error creating billing table: " . $conn->error;
                $message_type = "error";
            }
        }
        
        if (empty($message)) {
            // Insert billing record - FIXED: Correct number of parameters
            $created_by = $staff['first_name'] . ' ' . $staff['last_name'];
            $sql = "INSERT INTO billing (
                invoice_unique_id, patient_id, appointment_id, invoice_date, due_date,
                consultation_fee, lab_fee, other_fee, other_description,
                subtotal, tax_rate, tax_amount, total_amount, notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $conn->prepare($sql);
            if ($stmt === false) {
                $message = "Error preparing statement: " . $conn->error;
                $message_type = "error";
            } else {
                // FIXED: 15 parameters with correct types (s for string, i for integer, d for double)
                $stmt->bind_param(
                    "siissddddddddss", 
                    $invoice_unique_id,  // s
                    $patient_id,         // i
                    $appointment_id,     // i (can be null)
                    $invoice_date,       // s
                    $due_date,           // s
                    $consultation_fee,   // d
                    $lab_fee,            // d
                    $other_fee,          // d
                    $other_description,  // s
                    $subtotal,           // d
                    $tax_rate,           // d
                    $tax_amount,         // d
                    $total_amount,       // d
                    $notes,              // s
                    $created_by          // s
                );
                
                if ($stmt->execute()) {
                    $invoice_id = $invoice_unique_id;
                    $message = "Invoice created successfully! ID: " . $invoice_unique_id;
                    $message_type = "success";
                } else {
                    $message = "Error creating invoice: " . $stmt->error;
                    $message_type = "error";
                }
            }
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "error";
    }
}

// Search patients via AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] === 'search_patients') {
    header('Content-Type: application/json');
    
    $search = '%' . $_GET['q'] . '%';
    $query = "SELECT patient_id, patient_unique_id, first_name, last_name FROM patients WHERE 
              first_name LIKE ? OR last_name LIKE ? OR patient_unique_id LIKE ? OR phone LIKE ?
              LIMIT 10";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssss", $search, $search, $search, $search);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $patients = [];
    while ($row = $result->fetch_assoc()) {
        $patients[] = $row;
    }
    
    echo json_encode($patients);
    exit();
}

// Search appointments via AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_appointments') {
    header('Content-Type: application/json');
    
    $patient_id = intval($_GET['patient_id']);
    $query = "
        SELECT a.appointment_id, a.appointment_date, a.appointment_time, a.reason,
               d.first_name as doctor_first, d.last_name as doctor_last
        FROM appointments a
        JOIN doctors d ON a.doctor_id = d.doctor_id
        WHERE a.patient_id = ? AND a.status = 'completed'
        ORDER BY a.appointment_date DESC
        LIMIT 10
    ";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $appointments = [];
    while ($row = $result->fetch_assoc()) {
        $appointments[] = $row;
    }
    
    echo json_encode($appointments);
    exit();
}

$conn->close();

// Helper function to format currency (XAF)
function formatXAF($amount) {
    return number_format($amount, 0) . ' XAF';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · create bill</title>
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

        .bill-form {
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

        .input-wrapper textarea {
            min-height: 100px;
            resize: vertical;
        }

        .patient-search {
            position: relative;
        }

        .search-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: #1a2542;
            border: 1px solid #2a3650;
            border-radius: 30px;
            margin-top: 0.5rem;
            max-height: 200px;
            overflow-y: auto;
            z-index: 100;
            display: none;
        }

        .search-result-item {
            padding: 1rem 1.5rem;
            cursor: pointer;
            border-bottom: 1px solid #2a3650;
            transition: 0.2s;
        }

        .search-result-item:hover {
            background: rgba(77, 124, 255, 0.1);
        }

        .search-result-item:last-child {
            border-bottom: none;
        }

        .appointments-list {
            margin-top: 1rem;
        }

        .appointment-item {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid #2a3650;
            border-radius: 30px;
            padding: 1rem;
            margin-bottom: 0.5rem;
            cursor: pointer;
            transition: 0.2s;
        }

        .appointment-item:hover {
            border-color: #4d7cff;
        }

        .appointment-item.selected {
            background: rgba(77, 124, 255, 0.2);
            border-color: #4d7cff;
        }

        .fee-card {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid #2a3650;
            border-radius: 30px;
            padding: 1.5rem;
            margin-bottom: 1rem;
        }

        .fee-row {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .fee-label {
            width: 150px;
            color: #9aafd4;
        }

        .fee-input {
            flex: 1;
        }

        .fee-input input {
            width: 100%;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.8rem 1.5rem;
            color: white;
        }

        .totals {
            background: rgba(77, 124, 255, 0.1);
            border: 1px solid #4d7cff;
            border-radius: 30px;
            padding: 2rem;
            margin-top: 2rem;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            padding: 0.8rem 0;
            border-bottom: 1px solid #2a3650;
            font-size: 1.1rem;
        }

        .total-row:last-child {
            border-bottom: none;
        }

        .grand-total {
            font-size: 1.5rem;
            font-weight: 600;
            color: #4d7cff;
            margin-top: 0.5rem;
            padding-top: 0.5rem;
            border-top: 2px solid #4d7cff;
        }

        .balance-due {
            font-size: 1.8rem;
            font-weight: 700;
            color: #ffb34d;
            text-align: right;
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

        .selected-info {
            background: rgba(77, 124, 255, 0.1);
            border: 1px solid #4d7cff;
            border-radius: 40px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .selected-info i {
            font-size: 2rem;
            color: #4d7cff;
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

        @media (max-width: 700px) {
            .bill-form { padding: 1.5rem; }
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

        <a href="staff-dashboard.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header">
            <h1>create new bill</h1>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
                <?php if ($invoice_id): ?>
                    <br><a href="invoice-details.php?id=<?php echo urlencode($invoice_id); ?>" style="color: white; text-decoration: underline;">View invoice</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- selected patient info -->
        <?php if ($selected_patient): ?>
        <div class="selected-info">
            <i class="fas fa-user-circle"></i>
            <div>
                <strong>Patient:</strong> <?php echo htmlspecialchars($selected_patient['first_name'] . ' ' . $selected_patient['last_name']); ?> 
                (<?php echo htmlspecialchars($selected_patient['patient_unique_id']); ?>)
                <?php if ($selected_appointment): ?>
                    <br><i class="fas fa-calendar-check"></i> 
                    <strong>Appointment:</strong> <?php echo date('M j, Y', strtotime($selected_appointment['appointment_date'])); ?> 
                    with Dr. <?php echo htmlspecialchars($selected_appointment['doctor_last']); ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- bill form -->
        <form class="bill-form" method="POST" action="" id="billForm">
            <input type="hidden" name="patient_id" id="patient_id" value="<?php echo $selected_patient_id; ?>">
            <input type="hidden" name="appointment_id" id="appointment_id" value="<?php echo $selected_appointment_id; ?>">

            <!-- patient selection -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-user"></i>
                    <h2>patient information</h2>
                </div>

                <?php if (!$selected_patient): ?>
                <div class="form-group patient-search">
                    <label>search patient</label>
                    <div class="input-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" id="patientSearch" placeholder="search by name, ID, or phone...">
                    </div>
                    <div class="search-results" id="searchResults"></div>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>appointment (optional)</label>
                    <div class="input-wrapper">
                        <i class="fas fa-calendar"></i>
                        <select name="appointment_select" id="appointmentSelect">
                            <option value="">Select appointment (optional)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- invoice details -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-file-invoice"></i>
                    <h2>invoice details</h2>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>invoice date</label>
                        <div class="input-wrapper">
                            <i class="fas fa-calendar"></i>
                            <input type="date" name="invoice_date" required value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>due date</label>
                        <div class="input-wrapper">
                            <i class="fas fa-calendar-times"></i>
                            <input type="date" name="due_date" required value="<?php echo date('Y-m-d', strtotime('+15 days')); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- fees section -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-coins"></i>
                    <h2>charges</h2>
                </div>

                <div class="fee-card">
                    <div class="fee-row">
                        <div class="fee-label">consultation fee:</div>
                        <div class="fee-input">
                            <input type="number" name="consultation_fee" id="consultationFee" value="0" min="0" step="100" oninput="calculateTotals()">
                        </div>
                    </div>
                    
                    <div class="fee-row">
                        <div class="fee-label">laboratory tests:</div>
                        <div class="fee-input">
                            <input type="number" name="lab_fee" id="labFee" value="0" min="0" step="100" oninput="calculateTotals()">
                        </div>
                    </div>
                    
                    <div class="fee-row">
                        <div class="fee-label">other charges:</div>
                        <div class="fee-input">
                            <input type="number" name="other_fee" id="otherFee" value="0" min="0" step="100" oninput="calculateTotals()">
                        </div>
                    </div>
                    
                    <div class="fee-row">
                        <div class="fee-label">description (other):</div>
                        <div class="fee-input">
                            <input type="text" name="other_description" id="otherDesc" placeholder="e.g., Medication, procedure..." value="Other services">
                        </div>
                    </div>
                </div>

                <!-- totals -->
                <div class="totals">
                    <div class="total-row">
                        <span>subtotal:</span>
                        <span id="subtotal">0 XAF</span>
                    </div>
                    <div class="total-row">
                        <span>tax (19.25%):</span>
                        <span id="taxAmount">0 XAF</span>
                    </div>
                    <div class="total-row grand-total">
                        <span>total amount:</span>
                        <span id="totalAmount">0 XAF</span>
                    </div>
                    <div class="balance-due" id="balanceDue">
                        balance due: 0 XAF
                    </div>
                </div>
            </div>

            <!-- notes -->
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-sticky-note"></i>
                    <h2>notes</h2>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <i class="fas fa-pen"></i>
                        <textarea name="notes" placeholder="any additional notes..."></textarea>
                    </div>
                </div>
            </div>

            <!-- form actions -->
            <div class="form-actions">
                <button type="button" class="btn-secondary" onclick="cancel()">
                    <i class="fas fa-times"></i> cancel
                </button>
                <button type="submit" name="create_bill" class="btn-primary">
                    <i class="fas fa-file-invoice"></i> create invoice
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

        // Patient search
        const searchInput = document.getElementById('patientSearch');
        const searchResults = document.getElementById('searchResults');

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const query = this.value;
                if (query.length < 2) {
                    searchResults.style.display = 'none';
                    return;
                }

                fetch(`create-bill.php?ajax=search_patients&q=${encodeURIComponent(query)}`)
                    .then(response => response.json())
                    .then(patients => {
                        if (patients.length > 0) {
                            let html = '';
                            patients.forEach(p => {
                                html += `
                                    <div class="search-result-item" onclick="selectPatient(${p.patient_id}, '${p.first_name} ${p.last_name}', '${p.patient_unique_id}')">
                                        <strong>${p.first_name} ${p.last_name}</strong><br>
                                        <small>${p.patient_unique_id}</small>
                                    </div>
                                `;
                            });
                            searchResults.innerHTML = html;
                            searchResults.style.display = 'block';
                        } else {
                            searchResults.innerHTML = '<div class="search-result-item">No patients found</div>';
                            searchResults.style.display = 'block';
                        }
                    });
            });
        }

        function selectPatient(id, name, uniqueId) {
            document.getElementById('patient_id').value = id;
            
            // Show selected patient info
            const infoDiv = document.createElement('div');
            infoDiv.className = 'selected-info';
            infoDiv.innerHTML = `<i class="fas fa-user-circle"></i> <div><strong>Patient:</strong> ${name} (${uniqueId})</div>`;
            
            const form = document.getElementById('billForm');
            const existingInfo = document.querySelector('.selected-info');
            if (existingInfo) {
                existingInfo.remove();
            }
            form.insertBefore(infoDiv, form.firstChild);
            
            // Hide search
            searchResults.style.display = 'none';
            searchInput.value = name;
            
            // Load appointments for this patient
            loadAppointments(id);
        }

        function loadAppointments(patientId) {
            fetch(`create-bill.php?ajax=get_appointments&patient_id=${patientId}`)
                .then(response => response.json())
                .then(appointments => {
                    const select = document.getElementById('appointmentSelect');
                    select.innerHTML = '<option value="">Select appointment (optional)</option>';
                    
                    appointments.forEach(a => {
                        const date = new Date(a.appointment_date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                        select.innerHTML += `<option value="${a.appointment_id}">${date} - Dr. ${a.doctor_last} - ${a.reason || 'Consultation'}</option>`;
                    });
                });
        }

        document.getElementById('appointmentSelect')?.addEventListener('change', function() {
            document.getElementById('appointment_id').value = this.value;
        });

        // Calculate totals
        function calculateTotals() {
            const consultation = parseFloat(document.getElementById('consultationFee').value) || 0;
            const lab = parseFloat(document.getElementById('labFee').value) || 0;
            const other = parseFloat(document.getElementById('otherFee').value) || 0;
            
            const subtotal = consultation + lab + other;
            const taxRate = 19.25;
            const tax = subtotal * (taxRate / 100);
            const total = subtotal + tax;
            
            document.getElementById('subtotal').textContent = subtotal.toLocaleString() + ' XAF';
            document.getElementById('taxAmount').textContent = tax.toLocaleString() + ' XAF';
            document.getElementById('totalAmount').textContent = total.toLocaleString() + ' XAF';
            document.getElementById('balanceDue').innerHTML = 'balance due: ' + total.toLocaleString() + ' XAF';
        }

        // Initialize
        calculateTotals();

        function cancel() {
            if (confirm('Discard this invoice?')) {
                window.location.href = 'staff-dashboard.php';
            }
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>