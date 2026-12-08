<?php
// patient-profile.php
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
$staff_query = "SELECT first_name, last_name FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($staff_query);
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff_result = $stmt->get_result();
$staff = $staff_result->fetch_assoc();
$staff_name = $staff['first_name'] . ' ' . $staff['last_name'];

// Get patient ID from URL
$patient_unique_id = isset($_GET['id']) ? $_GET['id'] : '';

if (empty($patient_unique_id)) {
    header("Location: patient-search.php");
    exit();
}

// Get patient information
$patient_query = "
    SELECT 
        p.*,
        TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) as age
    FROM patients p
    WHERE p.patient_unique_id = ?
";
$stmt = $conn->prepare($patient_query);
$stmt->bind_param("s", $patient_unique_id);
$stmt->execute();
$patient_result = $stmt->get_result();

if ($patient_result->num_rows === 0) {
    header("Location: patient-search.php");
    exit();
}

$patient = $patient_result->fetch_assoc();
$patient_id = $patient['patient_id'];

// Get patient appointments
$appointments_query = "
    SELECT 
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        a.reason,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
        dept.department_name
    FROM appointments a
    LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
    LIMIT 10
";
$stmt = $conn->prepare($appointments_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$appointments_result = $stmt->get_result();

$appointments = [];
while ($row = $appointments_result->fetch_assoc()) {
    $appointments[] = $row;
}

// Get patient bills
$bills_query = "
    SELECT 
        b.*
    FROM billing b
    WHERE b.patient_id = ?
    ORDER BY b.billing_date DESC
    LIMIT 10
";
$stmt = $conn->prepare($bills_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$bills_result = $stmt->get_result();

$bills = [];
while ($row = $bills_result->fetch_assoc()) {
    $bills[] = $row;
}

// Get medical history (from prescriptions and vitals)
$history_query = "
    (SELECT 
        'prescription' as type,
        p.prescribed_date as record_date,
        p.medication_name as title,
        CONCAT('Dosage: ', p.dosage) as description,
        CONCAT('Dr. ', d.first_name, ' ', d.last_name) as provider
    FROM prescriptions p
    JOIN doctors d ON p.doctor_id = d.doctor_id
    WHERE p.patient_id = ?
    ORDER BY p.prescribed_date DESC
    LIMIT 5)
    UNION ALL
    (SELECT 
        'vital' as type,
        v.recorded_at as record_date,
        'Vital Signs' as title,
        CONCAT('BP: ', v.blood_pressure_systolic, '/', v.blood_pressure_diastolic, 
               ' · Temp: ', v.temperature, '°C · Wt: ', IFNULL(v.weight, '—'), 'kg') as description,
        CONCAT('Nurse ', s.first_name, ' ', s.last_name) as provider
    FROM vitals v
    LEFT JOIN staff s ON v.nurse_id = s.staff_id
    WHERE v.patient_id = ?
    ORDER BY v.recorded_at DESC
    LIMIT 5)
    ORDER BY record_date DESC
    LIMIT 10
";
$stmt = $conn->prepare($history_query);
$stmt->bind_param("ii", $patient_id, $patient_id);
$stmt->execute();
$history_result = $stmt->get_result();

$medical_history = [];
while ($row = $history_result->fetch_assoc()) {
    $medical_history[] = $row;
}

// Get insurance information (if stored in patients table)
// Assuming insurance fields exist, otherwise use mock data

$conn->close();

// Helper function to format date
function formatDate($date) {
    return date('M j, Y', strtotime($date));
}

function formatDateTime($datetime) {
    return date('M j, Y h:i A', strtotime($datetime));
}

function getStatusClass($status) {
    $status = strtolower($status);
    if ($status === 'scheduled') {
        return 'status-scheduled';
    } elseif ($status === 'paid') {
        return 'status-paid';
    } elseif ($status === 'pending') {
        return 'status-pending';
    } else {
        return 'status-completed';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · patient profile</title>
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

        .profile-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .profile-header h1 {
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

        .btn-secondary {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            font-weight: 500;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .btn-secondary:hover {
            border-color: #4d7cff;
            color: white;
        }

        .patient-info-card {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 2.5rem;
            margin-bottom: 2rem;
        }

        .patient-basic {
            display: flex;
            gap: 2.5rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .patient-avatar-large {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 4rem;
            color: #adc4ff;
            border: 3px solid #4d7cff;
        }

        .patient-title h2 {
            font-size: 2.5rem;
            margin-bottom: 0.3rem;
        }

        .patient-title .patient-id {
            color: #9aafd4;
            font-size: 1.1rem;
            margin-bottom: 0.5rem;
        }

        .patient-badge {
            display: inline-block;
            background: #26345a;
            padding: 0.3rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .patient-stats {
            display: flex;
            gap: 2rem;
            margin-left: auto;
        }

        .stat {
            text-align: center;
        }

        .stat .number {
            font-size: 2rem;
            font-weight: 600;
            color: white;
        }

        .stat .label {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #2a3650;
        }

        .info-item .label {
            color: #8a9fd1;
            font-size: 0.9rem;
            text-transform: uppercase;
            margin-bottom: 0.3rem;
        }

        .info-item .value {
            font-size: 1.2rem;
            font-weight: 500;
        }

        .tabs {
            display: flex;
            gap: 2rem;
            margin: 2rem 0;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            padding-bottom: 1rem;
            flex-wrap: wrap;
        }

        .tab {
            font-size: 1.2rem;
            color: #8a9fd1;
            cursor: pointer;
            padding: 0.5rem 0;
            position: relative;
        }

        .tab.active {
            color: white;
        }

        .tab.active::after {
            content: '';
            position: absolute;
            bottom: -1.1rem;
            left: 0;
            width: 100%;
            height: 3px;
            background: #4d7cff;
            border-radius: 3px;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .appointments-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .appointment-row {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            cursor: pointer;
            transition: 0.2s;
        }

        .appointment-row:hover {
            background: rgba(77, 124, 255, 0.1);
        }

        .appt-date {
            min-width: 100px;
        }

        .appt-date .day {
            font-size: 1.5rem;
            font-weight: 600;
        }

        .appt-date .month {
            color: #9aafd4;
        }

        .appt-details {
            flex: 2;
        }

        .appt-details h4 {
            font-size: 1.2rem;
            margin-bottom: 0.3rem;
        }

        .appt-details p {
            color: #9aafd4;
        }

        .status-badge {
            padding: 0.4rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .status-scheduled {
            background: rgba(77, 124, 255, 0.1);
            color: #9bb6ff;
            border: 1px solid #4d7cff;
        }

        .status-completed {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-paid {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-pending {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .bills-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .bill-row {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            cursor: pointer;
            transition: 0.2s;
        }

        .bill-row:hover {
            background: rgba(77, 124, 255, 0.1);
        }

        .bill-amount {
            font-size: 1.3rem;
            font-weight: 600;
        }

        .medical-history {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 2rem;
        }

        .history-item {
            padding: 1rem 0;
            border-bottom: 1px solid #2a3650;
        }

        .history-item:last-child {
            border-bottom: none;
        }

        .history-date {
            color: #8a9fd1;
            font-size: 0.9rem;
            margin-bottom: 0.3rem;
        }

        .history-title {
            font-size: 1.1rem;
            font-weight: 500;
            margin-bottom: 0.3rem;
        }

        .history-desc {
            color: #9aafd4;
        }

        .history-provider {
            color: #4d7cff;
            font-size: 0.9rem;
            margin-top: 0.3rem;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        .empty-message {
            text-align: center;
            padding: 3rem;
            color: #8a9fd1;
            font-style: italic;
        }

        @media (max-width: 700px) {
            .patient-basic { flex-direction: column; text-align: center; }
            .patient-stats { margin-left: 0; }
            .appointment-row { flex-direction: column; align-items: flex-start; }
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
                    <span><?php echo htmlspecialchars($staff_name); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <a href="patient-search.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to search
        </a>

        <div class="profile-header">
            <h1>patient profile</h1>
            <div style="display: flex; gap: 1rem;">
                <button class="btn-secondary" onclick="editPatient('<?php echo $patient_unique_id; ?>')">
                    <i class="fas fa-edit"></i> edit
                </button>
                <button class="btn-primary" onclick="bookAppointment('<?php echo $patient_unique_id; ?>')">
                    <i class="fas fa-calendar-plus"></i> new appointment
                </button>
            </div>
        </div>

        <!-- patient info card -->
        <div class="patient-info-card">
            <div class="patient-basic">
                <div class="patient-avatar-large">
                    <i class="fas fa-user-circle"></i>
                </div>
                <div class="patient-title">
                    <h2><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></h2>
                    <div class="patient-id"><?php echo htmlspecialchars($patient['patient_unique_id']); ?></div>
                    <span class="patient-badge"><?php echo htmlspecialchars($patient['insurance_id'] ?? 'No insurance'); ?></span>
                </div>
                <div class="patient-stats">
                    <div class="stat">
                        <div class="number"><?php echo count($appointments); ?></div>
                        <div class="label">visits</div>
                    </div>
                    <div class="stat">
                        <div class="number"><?php echo !empty($appointments) ? formatDate($appointments[0]['appointment_date']) : 'N/A'; ?></div>
                        <div class="label">last visit</div>
                    </div>
                </div>
            </div>
            <div class="info-grid">
                <div class="info-item">
                    <div class="label">date of birth</div>
                    <div class="value"><?php echo htmlspecialchars($patient['date_of_birth']); ?> (<?php echo $patient['age']; ?> years)</div>
                </div>
                <div class="info-item">
                    <div class="label">gender</div>
                    <div class="value"><?php echo $patient['gender'] === 'M' ? 'Male' : ($patient['gender'] === 'F' ? 'Female' : 'Other'); ?></div>
                </div>
                <div class="info-item">
                    <div class="label">phone</div>
                    <div class="value"><?php echo htmlspecialchars($patient['phone']); ?></div>
                </div>
                <div class="info-item">
                    <div class="label">email</div>
                    <div class="value"><?php echo htmlspecialchars($patient['email']); ?></div>
                </div>
                <div class="info-item">
                    <div class="label">address</div>
                    <div class="value"><?php echo htmlspecialchars($patient['address']); ?></div>
                </div>
                <div class="info-item">
                    <div class="label">emergency contact</div>
                    <div class="value"><?php echo htmlspecialchars($patient['emergency_contact_name'] ?? 'N/A'); ?> · <?php echo htmlspecialchars($patient['emergency_contact_phone'] ?? 'N/A'); ?></div>
                </div>
            </div>
        </div>

        <!-- tabs -->
        <div class="tabs">
            <div class="tab active" onclick="switchTab('appointments')">appointments (<?php echo count($appointments); ?>)</div>
            <div class="tab" onclick="switchTab('bills')">bills (<?php echo count($bills); ?>)</div>
            <div class="tab" onclick="switchTab('history')">medical history (<?php echo count($medical_history); ?>)</div>
            <div class="tab" onclick="switchTab('insurance')">insurance</div>
        </div>

        <!-- appointments tab -->
        <div id="appointmentsTab" class="tab-content active">
            <div class="appointments-list">
                <?php if (empty($appointments)): ?>
                    <div class="empty-message">No appointments found</div>
                <?php else: ?>
                    <?php foreach ($appointments as $appt): 
                        $dateObj = new DateTime($appt['appointment_date']);
                        $day = $dateObj->format('d');
                        $month = $dateObj->format('M');
                        $statusClass = getStatusClass($appt['status']);
                    ?>
                    <div class="appointment-row" onclick="viewAppointment(<?php echo $appt['appointment_id']; ?>)">
                        <div class="appt-date">
                            <div class="day"><?php echo $day; ?></div>
                            <div class="month"><?php echo $month; ?></div>
                        </div>
                        <div class="appt-details">
                            <h4><?php echo htmlspecialchars($appt['doctor_name'] ?? 'Not assigned'); ?></h4>
                            <p><?php echo htmlspecialchars($appt['department_name'] ?? 'General'); ?> · <?php echo date('h:i A', strtotime($appt['appointment_time'])); ?> · <?php echo htmlspecialchars($appt['reason']); ?></p>
                        </div>
                        <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($appt['status']); ?></span>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- bills tab -->
        <div id="billsTab" class="tab-content">
            <div class="bills-list">
                <?php if (empty($bills)): ?>
                    <div class="empty-message">No bills found</div>
                <?php else: ?>
                    <?php foreach ($bills as $bill): 
                        $statusClass = $bill['payment_status'] === 'Paid' ? 'status-paid' : 'status-pending';
                    ?>
                    <div class="bill-row" onclick="viewBill(<?php echo $bill['invoice_id']; ?>)">
                        <div>
                            <h4><?php echo htmlspecialchars($bill['invoice_number'] ?? 'INV-' . $bill['invoice_id']); ?></h4>
                            <p><?php echo formatDate($bill['billing_date']); ?> · <?php echo htmlspecialchars($bill['payment_status']); ?></p>
                        </div>
                        <div class="bill-amount"><?php echo number_format($bill['total_amount'], 0); ?> XAF</div>
                        <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($bill['payment_status']); ?></span>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- medical history tab -->
        <div id="historyTab" class="tab-content">
            <div class="medical-history">
                <?php if (empty($medical_history)): ?>
                    <div class="empty-message">No medical history found</div>
                <?php else: ?>
                    <?php foreach ($medical_history as $item): ?>
                    <div class="history-item">
                        <div class="history-date"><?php echo formatDate($item['record_date']); ?></div>
                        <div class="history-title"><?php echo htmlspecialchars($item['title']); ?></div>
                        <div class="history-desc"><?php echo htmlspecialchars($item['description']); ?></div>
                        <div class="history-provider"><i class="fas fa-user-md"></i> <?php echo htmlspecialchars($item['provider']); ?></div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- insurance tab -->
        <div id="insuranceTab" class="tab-content">
            <div class="medical-history">
                <div style="padding: 1rem;">
                    <div class="history-item">
                        <div class="history-date">provider</div>
                        <div class="history-title"><?php echo htmlspecialchars($patient['insurance_provider'] ?? 'Not specified'); ?></div>
                    </div>
                    <div class="history-item">
                        <div class="history-date">policy number</div>
                        <div class="history-title"><?php echo htmlspecialchars($patient['insurance_policy'] ?? $patient['insurance_id'] ?? 'Not specified'); ?></div>
                    </div>
                    <div class="history-item">
                        <div class="history-date">coverage</div>
                        <div class="history-title"><?php echo htmlspecialchars($patient['insurance_coverage'] ?? 'Not specified'); ?></div>
                    </div>
                    <div class="history-item">
                        <div class="history-date">expiry date</div>
                        <div class="history-title"><?php echo htmlspecialchars($patient['insurance_expiry'] ?? 'Not specified'); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- quick actions -->
        <div class="action-buttons">
            <button class="btn-secondary" onclick="createBill('<?php echo $patient_unique_id; ?>')">
                <i class="fas fa-file-invoice"></i> create bill
            </button>
            <button class="btn-secondary" onclick="addPrescription('<?php echo $patient_unique_id; ?>')">
                <i class="fas fa-prescription"></i> add prescription
            </button>
            <button class="btn-secondary" onclick="sendReminder('<?php echo $patient_unique_id; ?>')">
                <i class="fas fa-bell"></i> send reminder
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
        function switchTab(tab) {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            
            if (tab === 'appointments') {
                document.querySelectorAll('.tab')[0].classList.add('active');
                document.getElementById('appointmentsTab').classList.add('active');
            } else if (tab === 'bills') {
                document.querySelectorAll('.tab')[1].classList.add('active');
                document.getElementById('billsTab').classList.add('active');
            } else if (tab === 'history') {
                document.querySelectorAll('.tab')[2].classList.add('active');
                document.getElementById('historyTab').classList.add('active');
            } else if (tab === 'insurance') {
                document.querySelectorAll('.tab')[3].classList.add('active');
                document.getElementById('insuranceTab').classList.add('active');
            }
        }

        // Actions
        function editPatient(patientId) {
            window.location.href = `edit-patient.php?id=${patientId}`;
        }

        function bookAppointment(patientId) {
            window.location.href = `book-appointment-staff.php?patient=${patientId}`;
        }

        function createBill(patientId) {
            window.location.href = `create-bill.php?patient=${patientId}`;
        }

        function viewAppointment(appointmentId) {
            window.location.href = `appointment-details.php?id=${appointmentId}`;
        }

        function viewBill(invoiceId) {
            window.location.href = `invoice-details.php?id=${invoiceId}`;
        }

        function addPrescription(patientId) {
            window.location.href = `add-prescription.php?patient=${patientId}`;
        }

        function sendReminder(patientId) {
            alert('Reminder sent to patient');
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>