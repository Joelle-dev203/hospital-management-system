<?php
// patient-history.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if doctor is logged in
if (!isset($_SESSION['doctor_id']) && !isset($_SESSION['user_id'])) {
    header("Location: doctor-login.php");
    exit();
}

// Verify the user is a doctor
if (isset($_SESSION['user_role']) && $_SESSION['user_role'] !== 'doctor') {
    header("Location: doctor-dashboard.php");
    exit();
}

$conn = getConnection();

// Get doctor information
if (isset($_SESSION['doctor_id'])) {
    $doctor_id = $_SESSION['doctor_id'];
    $doctor_name = $_SESSION['doctor_name'] ?? 'Doctor';
} else {
    $doctor_id = $_SESSION['user_id'];
    $doctor_query = "SELECT first_name, last_name FROM doctors WHERE doctor_id = ?";
    $stmt = $conn->prepare($doctor_query);
    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();
    $doctor_result = $stmt->get_result();
    $doctor = $doctor_result->fetch_assoc();
    $doctor_name = 'Dr. ' . $doctor['first_name'] . ' ' . $doctor['last_name'];
}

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

// Get visit history (appointments with diagnoses from medical_records)
$visits_query = "
    SELECT 
        a.appointment_date,
        a.reason,
        a.status,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
        mr.record_id,
        mr.diagnosis,
        mr.notes as medical_notes,
        mr.created_at as record_date,
        p.prescription_id,
        p.medication_name,
        p.dosage,
        p.frequency,
        p.instructions as prescription_instructions
    FROM appointments a
    JOIN doctors d ON a.doctor_id = d.doctor_id
    LEFT JOIN medical_records mr ON a.appointment_id = mr.appointment_id
    LEFT JOIN prescriptions p ON a.appointment_id = p.appointment_id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
    LIMIT 20
";
$stmt = $conn->prepare($visits_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$visits_result = $stmt->get_result();

$visits = [];
while ($row = $visits_result->fetch_assoc()) {
    $visits[] = $row;
}

// Get all prescriptions
$prescriptions_query = "
    SELECT 
        p.*,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
        a.appointment_date
    FROM prescriptions p
    JOIN doctors d ON p.doctor_id = d.doctor_id
    LEFT JOIN appointments a ON p.appointment_id = a.appointment_id
    WHERE p.patient_id = ?
    ORDER BY p.prescribed_date DESC, p.created_at DESC
";
$stmt = $conn->prepare($prescriptions_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$prescriptions_result = $stmt->get_result();

$prescriptions = [];
while ($row = $prescriptions_result->fetch_assoc()) {
    $prescriptions[] = $row;
}

// Get lab results (if table exists)
$lab_results = [];
$lab_table_check = $conn->query("SHOW TABLES LIKE 'lab_tests'");
if ($lab_table_check->num_rows > 0) {
    $lab_query = "
        SELECT 
            l.*,
            CONCAT(d.first_name, ' ', d.last_name) as doctor_name
        FROM lab_tests l
        JOIN doctors d ON l.doctor_id = d.doctor_id
        WHERE l.patient_id = ?
        ORDER BY l.requested_date DESC
        LIMIT 20
    ";
    $stmt = $conn->prepare($lab_query);
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $lab_result = $stmt->get_result();
    
    while ($row = $lab_result->fetch_assoc()) {
        $lab_results[] = $row;
    }
}

// Get vital signs - ONLY BP, Temperature, Weight
$vitals_query = "
    SELECT 
        v.*,
        CONCAT(s.first_name, ' ', s.last_name) as nurse_name
    FROM vitals v
    LEFT JOIN staff s ON v.nurse_id = s.staff_id
    WHERE v.patient_id = ?
    ORDER BY v.recorded_at DESC
    LIMIT 10
";
$stmt = $conn->prepare($vitals_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$vitals_result = $stmt->get_result();

$vitals = [];
while ($row = $vitals_result->fetch_assoc()) {
    $vitals[] = $row;
}

// Get most recent vitals for summary
$latest_vitals = !empty($vitals) ? $vitals[0] : null;

$conn->close();

// Helper function to format date
function formatDate($date) {
    return date('M j, Y', strtotime($date));
}

function formatDateTime($datetime) {
    return date('M j, Y h:i A', strtotime($datetime));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · patient history</title>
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

        .patient-summary {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .patient-header {
            display: flex;
            gap: 2rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .patient-avatar-large {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: #adc4ff;
            border: 3px solid #4db4ff;
        }

        .patient-title h2 {
            font-size: 2.2rem;
            margin-bottom: 0.3rem;
        }

        .patient-title .patient-id {
            color: #9aafd4;
            font-size: 1rem;
            margin-bottom: 0.5rem;
        }

        .patient-meta {
            display: flex;
            gap: 2rem;
            margin-left: auto;
            flex-wrap: wrap;
        }

        .meta-item {
            text-align: center;
        }

        .meta-item .label {
            color: #8a9fd1;
            font-size: 0.8rem;
            text-transform: uppercase;
        }

        .meta-item .value {
            font-size: 1.3rem;
            font-weight: 600;
            color: #4db4ff;
        }

        .vital-signs {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #2a3650;
        }

        .vital-card {
            background: rgba(20, 30, 50, 0.4);
            border-radius: 30px;
            padding: 1rem;
            text-align: center;
        }

        .vital-card .label {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .vital-card .value {
            font-size: 1.8rem;
            font-weight: 600;
            color: white;
        }

        .vital-card .unit {
            color: #4db4ff;
            font-size: 0.8rem;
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
            background: #4db4ff;
            border-radius: 3px;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .timeline {
            position: relative;
            padding-left: 2rem;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, #4db4ff, #2d3855);
        }

        .timeline-item {
            position: relative;
            padding-bottom: 2rem;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -2.1rem;
            top: 0;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #4db4ff;
            border: 2px solid #0b0f1c;
        }

        .timeline-date {
            color: #4db4ff;
            font-size: 0.9rem;
            margin-bottom: 0.3rem;
        }

        .timeline-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 0.3rem;
        }

        .timeline-doctor {
            color: #9aafd4;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .timeline-notes {
            background: rgba(20, 30, 50, 0.3);
            border-radius: 20px;
            padding: 1rem;
            margin-top: 0.5rem;
        }

        .prescription-card {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            margin-bottom: 1rem;
        }

        .prescription-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .prescription-date {
            color: #4db4ff;
        }

        .prescription-med {
            font-size: 1.2rem;
            font-weight: 600;
        }

        .prescription-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
            padding: 1rem 0;
            border-top: 1px solid #2a3650;
            border-bottom: 1px solid #2a3650;
        }

        .lab-result {
            background: rgba(20, 30, 50, 0.4);
            border-radius: 30px;
            padding: 1.5rem;
            margin-bottom: 1rem;
        }

        .lab-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .lab-name {
            font-size: 1.1rem;
            font-weight: 600;
        }

        .lab-value {
            font-size: 1.3rem;
            color: #4db4ff;
        }

        .lab-range {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b7bcf, #1f5595);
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
            background: linear-gradient(145deg, #348ae8, #2a65b0);
            transform: scale(1.02);
        }

        .btn-secondary {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-secondary:hover {
            border-color: #4db4ff;
            color: white;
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
            .patient-header { flex-direction: column; text-align: center; }
            .patient-meta { margin-left: 0; }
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
                    <span><?php echo htmlspecialchars($doctor_name); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <a href="doctor-dashboard.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header">
            <h1>patient history</h1>
            <div style="display: flex; gap: 1rem;">
                <button class="btn-secondary" onclick="window.location.href='add-prescription.php?patient=<?php echo $patient['patient_unique_id']; ?>'">
                    <i class="fas fa-prescription"></i> new prescription
                </button>
                <button class="btn-primary" onclick="window.location.href='add-note.php?patient=<?php echo $patient['patient_unique_id']; ?>'">
                    <i class="fas fa-notes-medical"></i> add note
                </button>
            </div>
        </div>

        <!-- patient summary -->
        <div class="patient-summary">
            <div class="patient-header">
                <div class="patient-avatar-large">
                    <i class="fas fa-user-circle"></i>
                </div>
                <div class="patient-title">
                    <h2><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></h2>
                    <div class="patient-id">
                        <?php echo htmlspecialchars($patient['patient_unique_id']); ?> · 
                        DOB: <?php echo htmlspecialchars($patient['date_of_birth']); ?> 
                        (<?php echo $patient['age']; ?> yrs)
                    </div>
                </div>
                <div class="patient-meta">
                    <div class="meta-item">
                        <div class="label">blood type</div>
                        <div class="value"><?php echo htmlspecialchars($patient['blood_type'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="meta-item">
                        <div class="label">allergies</div>
                        <div class="value"><?php echo htmlspecialchars($patient['allergies'] ?? 'None'); ?></div>
                    </div>
                </div>
            </div>

            <div class="vital-signs">
                <div class="vital-card">
                    <div class="label">blood pressure</div>
                    <div class="value">
                        <?php 
                        if ($latest_vitals) {
                            echo $latest_vitals['blood_pressure_systolic'] . '/' . $latest_vitals['blood_pressure_diastolic'];
                        } else {
                            echo '—';
                        }
                        ?> 
                        <span class="unit">mmHg</span>
                    </div>
                </div>
                <div class="vital-card">
                    <div class="label">temperature</div>
                    <div class="value"><?php echo $latest_vitals['temperature'] ?? '—'; ?> <span class="unit">°C</span></div>
                </div>
                <div class="vital-card">
                    <div class="label">weight</div>
                    <div class="value"><?php echo $latest_vitals['weight'] ?? '—'; ?> <span class="unit">kg</span></div>
                </div>
            </div>
        </div>

        <!-- tabs -->
        <div class="tabs">
            <div class="tab active" onclick="switchTab('visits')">visit history (<?php echo count($visits); ?>)</div>
            <div class="tab" onclick="switchTab('prescriptions')">prescriptions (<?php echo count($prescriptions); ?>)</div>
            <div class="tab" onclick="switchTab('lab')">lab results (<?php echo count($lab_results); ?>)</div>
            <div class="tab" onclick="switchTab('vitals')">vital signs (<?php echo count($vitals); ?>)</div>
        </div>

        <!-- visit history tab -->
        <div id="visitsTab" class="tab-content active">
            <?php if (empty($visits)): ?>
                <div class="empty-message">No visit history found</div>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($visits as $visit): ?>
                    <div class="timeline-item">
                        <div class="timeline-date"><?php echo formatDate($visit['appointment_date']); ?></div>
                        <div class="timeline-title"><?php echo htmlspecialchars($visit['diagnosis'] ?? 'Consultation'); ?></div>
                        <div class="timeline-doctor"><?php echo htmlspecialchars($visit['doctor_name']); ?></div>
                        <div class="timeline-notes">
                            <p><i class="fas fa-notes-medical"></i> <?php echo htmlspecialchars($visit['medical_notes'] ?? $visit['reason'] ?? 'No notes'); ?></p>
                            <?php if ($visit['medication_name']): ?>
                            <p style="margin-top: 0.5rem; color: #4db4ff;">
                                <i class="fas fa-prescription"></i> 
                                <?php echo htmlspecialchars($visit['medication_name'] . ' ' . ($visit['dosage'] ?? '')); ?>
                            </p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- prescriptions tab -->
        <div id="prescriptionsTab" class="tab-content">
            <?php if (empty($prescriptions)): ?>
                <div class="empty-message">No prescriptions found</div>
            <?php else: ?>
                <?php foreach ($prescriptions as $pres): ?>
                <div class="prescription-card">
                    <div class="prescription-header">
                        <span class="prescription-date"><?php echo formatDate($pres['prescribed_date']); ?></span>
                        <span class="prescription-doctor"><?php echo htmlspecialchars($pres['doctor_name']); ?></span>
                    </div>
                    <div class="prescription-med"><?php echo htmlspecialchars($pres['medication_name']); ?> <?php echo htmlspecialchars($pres['strength'] ?? ''); ?></div>
                    <div class="prescription-details">
                        <div><span class="label">dosage:</span> <?php echo htmlspecialchars($pres['dosage']); ?></div>
                        <div><span class="label">frequency:</span> <?php echo htmlspecialchars($pres['frequency']); ?></div>
                        <div><span class="label">duration:</span> <?php echo htmlspecialchars($pres['duration'] ?? 'N/A'); ?></div>
                        <div><span class="label">refills:</span> <?php echo htmlspecialchars($pres['refills'] ?? '0'); ?></div>
                        <div><span class="label">status:</span> <span style="color: <?php echo $pres['status'] === 'active' ? '#4ade80' : '#8a9fd1'; ?>"><?php echo ucfirst($pres['status']); ?></span></div>
                    </div>
                    <?php if ($pres['instructions']): ?>
                    <p style="color: #9aafd4; font-size: 0.9rem;"><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($pres['instructions']); ?></p>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- lab results tab -->
        <div id="labTab" class="tab-content">
            <?php if (empty($lab_results)): ?>
                <div class="empty-message">No lab results found</div>
            <?php else: ?>
                <?php foreach ($lab_results as $lab): ?>
                <div class="lab-result">
                    <div class="lab-header">
                        <span class="lab-name"><?php echo htmlspecialchars($lab['test_name']); ?></span>
                        <span class="lab-date"><?php echo formatDate($lab['requested_date']); ?></span>
                    </div>
                    <div class="lab-value"><?php echo htmlspecialchars($lab['result_value'] ?? 'Pending'); ?></div>
                    <div class="lab-range">normal range: <?php echo htmlspecialchars($lab['normal_range'] ?? 'N/A'); ?></div>
                    <div style="margin-top: 0.5rem; color: #8a9fd1; font-size: 0.9rem;">
                        <i class="fas fa-user-md"></i> <?php echo htmlspecialchars($lab['doctor_name']); ?> · 
                        Status: <span style="color: <?php echo $lab['status'] === 'completed' ? '#4ade80' : '#ffb34d'; ?>"><?php echo ucfirst($lab['status']); ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- vital signs tab -->
        <div id="vitalsTab" class="tab-content">
            <?php if (empty($vitals)): ?>
                <div class="empty-message">No vital signs recorded</div>
            <?php else: ?>
                <div class="vital-signs" style="margin-top: 0;">
                    <?php foreach ($vitals as $vital): ?>
                    <div class="vital-card" style="grid-column: span 1;">
                        <div class="label"><?php echo formatDateTime($vital['recorded_at']); ?></div>
                        <div class="value"><?php echo $vital['blood_pressure_systolic'] . '/' . $vital['blood_pressure_diastolic']; ?></div>
                        <div class="unit">BP (mmHg)</div>
                        <div style="margin-top: 0.5rem;">
                            Temp: <?php echo $vital['temperature']; ?>°C · 
                            Wt: <?php echo $vital['weight'] ?? '—'; ?>kg
                        </div>
                        <?php if ($vital['nurse_name']): ?>
                        <div style="margin-top: 0.3rem; color: #8a9fd1; font-size: 0.8rem;">
                            <i class="fas fa-user-nurse"></i> <?php echo htmlspecialchars($vital['nurse_name']); ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- action buttons -->
        <div class="action-buttons">
            <button class="btn-secondary" onclick="scheduleFollowUp('<?php echo $patient['patient_unique_id']; ?>')">
                <i class="fas fa-calendar-plus"></i> schedule follow-up
            </button>
            <button class="btn-secondary" onclick="referSpecialist('<?php echo $patient['patient_unique_id']; ?>')">
                <i class="fas fa-stethoscope"></i> refer to specialist
            </button>
            <button class="btn-secondary" onclick="printHistory()">
                <i class="fas fa-print"></i> print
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

        // Tab switching
        function switchTab(tab) {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            
            if (tab === 'visits') {
                document.querySelectorAll('.tab')[0].classList.add('active');
                document.getElementById('visitsTab').classList.add('active');
            } else if (tab === 'prescriptions') {
                document.querySelectorAll('.tab')[1].classList.add('active');
                document.getElementById('prescriptionsTab').classList.add('active');
            } else if (tab === 'lab') {
                document.querySelectorAll('.tab')[2].classList.add('active');
                document.getElementById('labTab').classList.add('active');
            } else if (tab === 'vitals') {
                document.querySelectorAll('.tab')[3].classList.add('active');
                document.getElementById('vitalsTab').classList.add('active');
            }
        }

        // Actions
        function scheduleFollowUp(patientId) {
            window.location.href = `book-appointment.php?patient=${patientId}`;
        }

        function referSpecialist(patientId) {
            alert('Refer to specialist - coming soon');
        }

        function printHistory() {
            window.print();
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>