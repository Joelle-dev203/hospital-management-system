<?php
// lab-dashboard.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if lab technician is logged in
if (!isset($_SESSION['staff_id'])) {
    header("Location: staff-login.php");
    exit();
}

$conn = getConnection();
$staff_id = $_SESSION['staff_id'];

// Get lab technician information
$lab_query = "SELECT first_name, last_name, department_id FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($lab_query);
if ($stmt) {
    $stmt->bind_param("i", $staff_id);
    $stmt->execute();
    $lab_result = $stmt->get_result();
    $lab = $lab_result->fetch_assoc();
    $lab_name = $lab['first_name'] . ' ' . $lab['last_name'];
} else {
    $lab_name = 'Lab Technician';
}

// Get today's date
$today = date('Y-m-d');

// Check if lab_tests table exists, if not create it with sample data
$table_check = $conn->query("SHOW TABLES LIKE 'lab_tests'");
if ($table_check->num_rows == 0) {
    // Create lab_tests table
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
    
    // Insert sample data if there are patients and doctors
    $patient_check = $conn->query("SELECT patient_id FROM patients LIMIT 1");
    $doctor_check = $conn->query("SELECT doctor_id FROM doctors LIMIT 1");
    
    if ($patient_check->num_rows > 0 && $doctor_check->num_rows > 0) {
        $sample_patient = $patient_check->fetch_assoc();
        $sample_doctor = $doctor_check->fetch_assoc();
        
        $sample_data = "
            INSERT INTO lab_tests (test_unique_id, patient_id, doctor_id, test_name, test_type, priority, status, requested_date) VALUES
            ('LAB-1001', {$sample_patient['patient_id']}, {$sample_doctor['doctor_id']}, 'Complete Blood Count', 'Hematology', 'routine', 'pending', DATE_SUB(NOW(), INTERVAL 2 DAY)),
            ('LAB-1002', {$sample_patient['patient_id']}, {$sample_doctor['doctor_id']}, 'Malaria Rapid Test', 'Parasitology', 'urgent', 'pending', DATE_SUB(NOW(), INTERVAL 1 DAY)),
            ('LAB-1003', {$sample_patient['patient_id']}, {$sample_doctor['doctor_id']}, 'Blood Glucose', 'Biochemistry', 'stat', 'in_progress', NOW()),
            ('LAB-1004', {$sample_patient['patient_id']}, {$sample_doctor['doctor_id']}, 'Urinalysis', 'Clinical Pathology', 'routine', 'completed', DATE_SUB(NOW(), INTERVAL 5 DAY)),
            ('LAB-1005', {$sample_patient['patient_id']}, {$sample_doctor['doctor_id']}, 'Lipid Profile', 'Biochemistry', 'routine', 'completed', DATE_SUB(NOW(), INTERVAL 3 DAY))
        ";
        $conn->query($sample_data);
    }
}

// Get pending lab tests (requested but not completed)
$pending_query = "
    SELECT 
        lt.*,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id,
        p.date_of_birth,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
        TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) as patient_age
    FROM lab_tests lt
    JOIN patients p ON lt.patient_id = p.patient_id
    JOIN doctors d ON lt.doctor_id = d.doctor_id
    WHERE lt.status IN ('pending', 'in_progress')
    ORDER BY 
        CASE lt.priority
            WHEN 'stat' THEN 1
            WHEN 'urgent' THEN 2
            ELSE 3
        END,
        lt.requested_date ASC
    LIMIT 20
";

$pending_result = $conn->query($pending_query);

$pending_tests = [];
if ($pending_result && $pending_result->num_rows > 0) {
    while ($row = $pending_result->fetch_assoc()) {
        $pending_tests[] = $row;
    }
}

// Get completed tests (last 10)
$completed_query = "
    SELECT 
        lt.*,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
        CONCAT(s.first_name, ' ', s.last_name) as technician_name
    FROM lab_tests lt
    JOIN patients p ON lt.patient_id = p.patient_id
    JOIN doctors d ON lt.doctor_id = d.doctor_id
    LEFT JOIN staff s ON lt.performed_by = s.staff_id
    WHERE lt.status = 'completed'
    ORDER BY lt.result_date DESC
    LIMIT 10
";
$completed_result = $conn->query($completed_query);

$completed_tests = [];
if ($completed_result && $completed_result->num_rows > 0) {
    while ($row = $completed_result->fetch_assoc()) {
        $completed_tests[] = $row;
    }
}

// Get urgent tests count
$urgent_query = "SELECT COUNT(*) as count FROM lab_tests WHERE priority IN ('urgent', 'stat') AND status IN ('pending', 'in_progress')";
$urgent_result = $conn->query($urgent_query);
$urgent_count = $urgent_result ? $urgent_result->fetch_assoc()['count'] : 0;

// Get today's tests count
$today_query = "SELECT COUNT(*) as count FROM lab_tests WHERE DATE(requested_date) = ?";
$stmt = $conn->prepare($today_query);
if ($stmt) {
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $today_result = $stmt->get_result();
    $today_count = $today_result->fetch_assoc()['count'];
} else {
    $today_count = 0;
}

$conn->close();

// Helper functions
function formatDate($date) {
    if (!$date) return 'N/A';
    return date('M j, Y', strtotime($date));
}

function formatDateTime($datetime) {
    if (!$datetime) return 'N/A';
    return date('M j, Y h:i A', strtotime($datetime));
}

function getPriorityClass($priority) {
    switch($priority) {
        case 'stat':
            return 'priority-stat';
        case 'urgent':
            return 'priority-urgent';
        default:
            return 'priority-routine';
    }
}

function getPriorityText($priority) {
    switch($priority) {
        case 'stat':
            return 'STAT';
        case 'urgent':
            return 'URGENT';
        default:
            return 'Routine';
    }
}

function getStatusBadge($status) {
    switch($status) {
        case 'pending':
            return '<span class="status-badge status-pending">Pending</span>';
        case 'in_progress':
            return '<span class="status-badge status-progress">In Progress</span>';
        case 'completed':
            return '<span class="status-badge status-completed">Completed</span>';
        case 'cancelled':
            return '<span class="status-badge status-cancelled">Cancelled</span>';
        default:
            return '<span class="status-badge">' . ucfirst($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · laboratory dashboard</title>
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

        .lab-badge {
            background: rgba(79, 131, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(110, 175, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .lab-badge i {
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
            border-left: 4px solid #5f9df3;
            transition: 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #5f9df3;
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

        .priority-stat {
            background: rgba(255, 71, 71, 0.1);
            color: #ff6b6b;
            border: 1px solid #ff6b6b;
        }

        .priority-urgent {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .priority-routine {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-badge {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .status-pending {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .status-progress {
            background: rgba(77, 124, 255, 0.1);
            color: #9bb6ff;
            border: 1px solid #4d7cff;
        }

        .status-completed {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-cancelled {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
        }

        .section-title {
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
            color: #d3e5ff;
        }

        .actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .action-card {
            background: rgba(15, 25, 45, 0.6);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 2rem;
            text-align: center;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            color: inherit;
        }

        .action-card:hover {
            border-color: #5f9df3;
            background: rgba(25, 40, 65, 0.8);
            transform: translateY(-4px);
        }

        .action-card i {
            font-size: 2.5rem;
            color: #5f9df3;
            margin-bottom: 1rem;
        }

        .action-card h3 {
            font-size: 1.4rem;
            margin-bottom: 0.5rem;
        }

        .action-card p {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .tests-panel {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
            margin-bottom: 3rem;
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .panel-header h2 {
            font-size: 1.8rem;
            color: #d3e5ff;
        }

        .view-link {
            color: #5f9df3;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tests-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
        }

        .test-card {
            background: rgba(15, 25, 45, 0.6);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            transition: 0.2s;
        }

        .test-card:hover {
            border-color: #5f9df3;
        }

        .test-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .test-id {
            color: #5f9df3;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .priority-badge {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .patient-name {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 0.3rem;
        }

        .patient-details {
            color: #9aafd4;
            font-size: 0.9rem;
            margin-bottom: 0.8rem;
        }

        .test-name {
            font-size: 1.1rem;
            color: white;
            margin-bottom: 0.5rem;
        }

        .test-info {
            margin: 1rem 0;
            padding: 0.8rem 0;
            border-top: 1px solid #2a3650;
            border-bottom: 1px solid #2a3650;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 0.3rem 0;
        }

        .info-label {
            color: #9aafd4;
        }

        .info-value {
            font-weight: 600;
        }

        .test-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1rem;
        }

        .doctor-name {
            color: #5f9df3;
            font-size: 0.9rem;
        }

        .action-btn {
            background: #2b5bcf;
            border: none;
            color: white;
            padding: 0.5rem 1.2rem;
            border-radius: 30px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .action-btn:hover {
            background: #346ae8;
        }

        .action-btn.secondary {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
        }

        .action-btn.secondary:hover {
            border-color: #5f9df3;
            color: white;
        }

        .empty-message {
            color: #8a9fd1;
            text-align: center;
            padding: 3rem;
            font-style: italic;
        }

        @media (max-width: 700px) {
            .tests-grid { grid-template-columns: 1fr; }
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
                <i class="fas fa-stethoscope"></i> NEXUS LABORATORY
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="lab-badge">
                    <i class="fas fa-flask"></i>
                    <span><?php echo htmlspecialchars($lab_name); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <div class="dashboard-header">
            <h1>laboratory dashboard</h1>
            <div class="date-display">
                <i class="far fa-calendar"></i> 
                <span><?php echo date('l, F j, Y'); ?></span>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="label">pending tests</div>
                <div class="value"><?php echo count($pending_tests); ?></div>
                <div class="sub">awaiting processing</div>
            </div>
            <div class="stat-card">
                <div class="label">urgent / stat</div>
                <div class="value"><?php echo $urgent_count; ?></div>
                <div class="sub">priority cases</div>
            </div>
            <div class="stat-card">
                <div class="label">today's tests</div>
                <div class="value"><?php echo $today_count; ?></div>
                <div class="sub">requested today</div>
            </div>
            <div class="stat-card">
                <div class="label">completed</div>
                <div class="value"><?php echo count($completed_tests); ?></div>
                <div class="sub">recent results</div>
            </div>
        </div>

        <h2 class="section-title"><i class="fas fa-bolt"></i> quick actions</h2>
        <div class="actions-grid">
            <a href="record-test-result.php" class="action-card">
                <i class="fas fa-flask"></i>
                <h3>record test result</h3>
                <p>Enter lab results for pending tests</p>
            </a>
            <a href="collect-sample.php" class="action-card">
                <i class="fas fa-syringe"></i>
                <h3>collect sample</h3>
                <p>Mark samples as collected</p>
            </a>
            <a href="test-history.php" class="action-card">
                <i class="fas fa-history"></i>
                <h3>test history</h3>
                <p>View all completed tests</p>
            </a>
            <a href="patient-search.php" class="action-card">
                <i class="fas fa-search"></i>
                <h3>patient search</h3>
                <p>Find patient records</p>
            </a>
        </div>

        <!-- Pending Tests -->
        <div class="tests-panel">
            <div class="panel-header">
                <h2><i class="fas fa-clock"></i> pending tests (<?php echo count($pending_tests); ?>)</h2>
                <a href="pending-tests.php" class="view-link">
                    view all <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <?php if (empty($pending_tests)): ?>
                <div class="empty-message">No pending tests at the moment</div>
            <?php else: ?>
                <div class="tests-grid">
                    <?php foreach (array_slice($pending_tests, 0, 6) as $test): 
                        $patient_name = $test['patient_first'] . ' ' . $test['patient_last'];
                        $priorityClass = getPriorityClass($test['priority']);
                        $priorityText = getPriorityText($test['priority']);
                    ?>
                    <div class="test-card">
                        <div class="test-header">
                            <span class="test-id"><?php echo htmlspecialchars($test['test_unique_id'] ?? 'LAB-' . str_pad($test['test_id'], 4, '0', STR_PAD_LEFT)); ?></span>
                            <span class="priority-badge <?php echo $priorityClass; ?>"><?php echo $priorityText; ?></span>
                        </div>
                        <div class="patient-name"><?php echo htmlspecialchars($patient_name); ?></div>
                        <div class="patient-details">
                            <?php echo htmlspecialchars($test['patient_unique_id']); ?> · <?php echo $test['patient_age'] ?? 'N/A'; ?> yrs
                        </div>
                        <div class="test-name"><?php echo htmlspecialchars($test['test_name']); ?></div>
                        <div class="test-info">
                            <div class="info-row">
                                <span class="info-label">Requested:</span>
                                <span class="info-value"><?php echo formatDateTime($test['requested_date']); ?></span>
                            </div>
                            <?php if ($test['test_type']): ?>
                            <div class="info-row">
                                <span class="info-label">Type:</span>
                                <span class="info-value"><?php echo htmlspecialchars($test['test_type']); ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="info-row">
                                <span class="info-label">Status:</span>
                                <span class="info-value"><?php echo getStatusBadge($test['status']); ?></span>
                            </div>
                        </div>
                        <div class="test-footer">
                            <span class="doctor-name"><i class="fas fa-user-md"></i> <?php echo htmlspecialchars($test['doctor_name']); ?></span>
                            <a href="record-test-result.php?test_id=<?php echo $test['test_id']; ?>" class="action-btn">
                                <i class="fas fa-pen"></i> record
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Completed Tests -->
        <?php if (!empty($completed_tests)): ?>
        <div class="tests-panel">
            <div class="panel-header">
                <h2><i class="fas fa-check-circle"></i> recently completed</h2>
                <a href="completed-tests.php" class="view-link">
                    view all <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <div class="tests-grid">
                <?php foreach (array_slice($completed_tests, 0, 4) as $test): 
                    $patient_name = $test['patient_first'] . ' ' . $test['patient_last'];
                ?>
                <div class="test-card">
                    <div class="test-header">
                        <span class="test-id"><?php echo htmlspecialchars($test['test_unique_id'] ?? 'LAB-' . str_pad($test['test_id'], 4, '0', STR_PAD_LEFT)); ?></span>
                        <span class="status-badge status-completed">completed</span>
                    </div>
                    <div class="patient-name"><?php echo htmlspecialchars($patient_name); ?></div>
                    <div class="patient-details">
                        <?php echo htmlspecialchars($test['patient_unique_id']); ?>
                    </div>
                    <div class="test-name"><?php echo htmlspecialchars($test['test_name']); ?></div>
                    <div class="test-info">
                        <div class="info-row">
                            <span class="info-label">Result:</span>
                            <span class="info-value"><?php echo htmlspecialchars($test['result_value'] ?? 'N/A'); ?> <?php echo $test['units'] ?? ''; ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Normal range:</span>
                            <span class="info-value"><?php echo htmlspecialchars($test['normal_range'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Completed:</span>
                            <span class="info-value"><?php echo formatDateTime($test['result_date']); ?></span>
                        </div>
                    </div>
                    <div class="test-footer">
                        <span class="doctor-name"><i class="fas fa-user-md"></i> <?php echo htmlspecialchars($test['doctor_name']); ?></span>
                        <span style="color: #9aafd4; font-size: 0.9rem;">
                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($test['technician_name'] ?? 'N/A'); ?>
                        </span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- If no tests at all, show welcome message -->
        <?php if (empty($pending_tests) && empty($completed_tests)): ?>
        <div class="tests-panel" style="text-align: center; padding: 4rem;">
            <i class="fas fa-flask" style="font-size: 4rem; color: #5f9df3; margin-bottom: 1rem;"></i>
            <h2 style="margin-bottom: 1rem;">Welcome to the Laboratory</h2>
            <p style="color: #9aafd4; margin-bottom: 2rem;">No test requests yet. Check back later or add a new test.</p>
            <a href="order-lab-test.php" class="action-btn" style="padding: 1rem 2rem; font-size: 1.1rem;">
                <i class="fas fa-plus-circle"></i> order new test
            </a>
        </div>
        <?php endif; ?>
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
            const particlesMaterial = new THREE.PointsMaterial({ color: 0x5f9df3, size: 0.2, transparent: true, opacity: 0.5, blending: THREE.AdditiveBlending });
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

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>