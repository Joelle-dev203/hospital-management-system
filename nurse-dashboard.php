<?php
// nurse-dashboard.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if nurse is logged in
if (!isset($_SESSION['staff_id'])) {
    header("Location: staff-login.php");
    exit();
}

$conn = getConnection();
$staff_id = $_SESSION['staff_id'];

// Get nurse information
$nurse_query = "SELECT first_name, last_name, department_id FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($nurse_query);
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$nurse_result = $stmt->get_result();
$nurse = $nurse_result->fetch_assoc();

// Get today's date
$today = date('Y-m-d');

// Get today's patients with status
$patients_query = "
    SELECT 
        a.appointment_id,
        a.appointment_time,
        a.status,
        a.reason,
        p.patient_id,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id,
        p.date_of_birth,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
        dept.department_name,
        CASE 
            WHEN v.vital_id IS NOT NULL THEN 1 
            ELSE 0 
        END as vitals_taken
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    LEFT JOIN vitals v ON a.appointment_id = v.appointment_id
    WHERE a.appointment_date = ? 
    AND a.status IN ('checked_in', 'waiting')
    ORDER BY 
        CASE 
            WHEN a.status = 'checked_in' AND v.vital_id IS NULL THEN 1  -- Ready for vitals first
            WHEN a.status = 'checked_in' AND v.vital_id IS NOT NULL THEN 2  -- Vitals taken second
            ELSE 3
        END,
        a.appointment_time
";
$stmt = $conn->prepare($patients_query);
$stmt->bind_param("s", $today);
$stmt->execute();
$patients_result = $stmt->get_result();

$today_patients = [];
$ready_for_vitals_count = 0;
$vitals_taken_count = 0;

while ($row = $patients_result->fetch_assoc()) {
    $today_patients[] = $row;
    
    // Ready for vitals = checked_in AND no vitals taken
    if ($row['status'] === 'checked_in' && $row['vitals_taken'] == 0) {
        $ready_for_vitals_count++;
    }
    
    // Vitals taken = has vitals record (regardless of status)
    if ($row['vitals_taken'] == 1) {
        $vitals_taken_count++;
    }
}

// Get department queues
$queue_query = "
    SELECT 
        dept.department_id,
        dept.department_name,
        COUNT(a.appointment_id) as waiting_count,
        (
            SELECT CONCAT(p.first_name, ' ', p.last_name)
            FROM appointments a2
            JOIN patients p ON a2.patient_id = p.patient_id
            WHERE a2.doctor_id IN (SELECT doctor_id FROM doctors WHERE department_id = dept.department_id)
            AND a2.appointment_date = ?
            AND a2.status IN ('waiting', 'checked_in')
            ORDER BY a2.appointment_time
            LIMIT 1
        ) as next_patient
    FROM departments dept
    LEFT JOIN doctors doc ON dept.department_id = doc.department_id
    LEFT JOIN appointments a ON doc.doctor_id = a.doctor_id 
        AND a.appointment_date = ? 
        AND a.status IN ('waiting', 'checked_in')
    GROUP BY dept.department_id
    HAVING waiting_count > 0 OR dept.department_name IN ('Cardiology', 'Neurology', 'Pediatrics', 'Emergency')
    ORDER BY waiting_count DESC
    LIMIT 4
";
$stmt = $conn->prepare($queue_query);
$stmt->bind_param("ss", $today, $today);
$stmt->execute();
$queue_result = $stmt->get_result();

$department_queues = [];
while ($row = $queue_result->fetch_assoc()) {
    $department_queues[] = $row;
}

// Get recent vitals (last 5)
$vitals_query = "
    SELECT 
        v.*,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id
    FROM vitals v
    JOIN patients p ON v.patient_id = p.patient_id
    ORDER BY v.recorded_at DESC
    LIMIT 5
";
$vitals_result = $conn->query($vitals_query);

$recent_vitals = [];
if ($vitals_result) {
    while ($row = $vitals_result->fetch_assoc()) {
        $recent_vitals[] = $row;
    }
}

$conn->close();

// Helper functions
function getStatusClass($status, $vitals_taken) {
    if ($status === 'checked_in' && $vitals_taken == 0) return 'status-checked';
    if ($status === 'checked_in' && $vitals_taken == 1) return 'status-vitals-done';
    return '';
}

function getStatusText($status, $vitals_taken) {
    if ($status === 'checked_in' && $vitals_taken == 0) return 'Ready for vitals';
    if ($status === 'checked_in' && $vitals_taken == 1) return 'Vitals taken';
    return $status;
}

function calculateAge($dob) {
    if (!$dob) return 'N/A';
    $birthDate = new DateTime($dob);
    $today = new DateTime();
    $age = $today->diff($birthDate);
    return $age->y;
}

function formatTime($time) {
    return date('h:i A', strtotime($time));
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
    <title>Nexus Hospital · nurse dashboard</title>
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

        /* navigation */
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

        .nurse-badge {
            background: rgba(79, 131, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(110, 175, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .nurse-badge i {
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

        /* dashboard header */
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

        /* stats cards */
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
            border-left: 4px solid #4d7cff;
            transition: 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #4d7cff;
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

        /* quick actions */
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
            border-color: #4d7cff;
            background: rgba(25, 40, 65, 0.8);
            transform: translateY(-4px);
        }

        .action-card i {
            font-size: 2.5rem;
            color: #4d7cff;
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

        /* today's patients */
        .patients-panel {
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

        .patient-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.2rem;
            border-bottom: 1px solid #2a3650;
            flex-wrap: wrap;
            gap: 1rem;
            transition: 0.2s;
            border-radius: 20px;
        }

        .patient-row:hover {
            background: rgba(77, 124, 255, 0.1);
        }

        .patient-row:last-child {
            border-bottom: none;
        }

        .patient-time {
            font-size: 1.2rem;
            font-weight: 600;
            min-width: 100px;
        }

        .patient-info {
            flex: 2;
        }

        .patient-info h4 {
            font-size: 1.2rem;
            margin-bottom: 0.2rem;
        }

        .patient-info p {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .patient-doctor {
            flex: 1;
            color: #9aafd4;
        }

        .patient-status {
            padding: 0.4rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .status-checked {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-vitals-done {
            background: rgba(160, 120, 255, 0.1);
            color: #b89eff;
            border: 1px solid #8b6eff;
        }

        .action-btn {
            background: #2b5bcf;
            border: none;
            color: white;
            padding: 0.6rem 1.5rem;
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

        .action-btn.disabled {
            background: #4a5568;
            cursor: not-allowed;
            opacity: 0.5;
            pointer-events: none;
        }

        /* section dividers */
        .section-divider {
            margin: 2rem 0 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #2d3855;
            color: #d3e5ff;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .section-divider .count {
            background: #26345a;
            padding: 0.2rem 1rem;
            border-radius: 30px;
            font-size: 0.9rem;
            color: #9aafd4;
        }

        /* department queues */
        .queue-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .queue-card {
            background: rgba(20, 30, 50, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
        }

        .queue-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 1rem;
            color: #9aafd4;
        }

        .queue-header h3 {
            color: #d3e5ff;
            font-size: 1.2rem;
        }

        .queue-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.8rem 0;
            border-bottom: 1px solid #2a3650;
        }

        .queue-item:last-child {
            border-bottom: none;
        }

        .queue-position {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #26345a;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        .wait-time {
            margin-top: 1rem;
            color: #9aafd4;
            font-size: 0.9rem;
        }

        /* recent vitals */
        .vitals-panel {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
            margin-bottom: 3rem;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        th {
            text-align: left;
            padding: 1rem;
            color: #8a9fd1;
            font-weight: 500;
            border-bottom: 2px solid #2d3855;
        }

        td {
            padding: 1rem;
            border-bottom: 1px solid #2a3650;
        }

        .vital-bp {
            color: #ffb34d;
            font-weight: 600;
        }

        .vital-temp {
            color: #9bb6ff;
            font-weight: 600;
        }

        .empty-message {
            color: #8a9fd1;
            text-align: center;
            padding: 2rem;
            font-style: italic;
        }

        @media (max-width: 800px) {
            .patient-row { flex-direction: column; align-items: flex-start; }
            .patient-time { min-width: auto; }
        }
    </style>
</head>
<body>
    <canvas id="canvas-bg"></canvas>
    <div class="glow-spot"></div>
    <div class="glow-spot2"></div>

    <div class="content">
        <!-- navigation -->
        <nav class="navbar">
            <div class="logo">
                <i class="fas fa-stethoscope"></i> NEXUS NURSE
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="nurse-badge">
                    <i class="fas fa-user-nurse"></i>
                    <span><?php echo htmlspecialchars($nurse['first_name'] . ' ' . $nurse['last_name']); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <!-- dashboard header -->
        <div class="dashboard-header">
            <h1>nurse dashboard</h1>
            <div class="date-display">
                <i class="far fa-calendar"></i> 
                <span><?php echo date('l, F j, Y'); ?></span>
            </div>
        </div>

        <!-- stats cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="label">ready for vitals</div>
                <div class="value"><?php echo $ready_for_vitals_count; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">vitals taken</div>
                <div class="value"><?php echo $vitals_taken_count; ?></div>
            </div>
        </div>

        <!-- quick actions -->
        <h2 class="section-title"><i class="fas fa-bolt"></i> quick actions</h2>
        <div class="actions-grid">
            <a href="record-vitals.php" class="action-card">
                <i class="fas fa-heartbeat"></i>
                <h3>record vitals</h3>
                <p>Take vital signs for checked-in patients</p>
            </a>
            <a href="patient-search.php" class="action-card">
                <i class="fas fa-search"></i>
                <h3>patient search</h3>
                <p>Find patient records</p>
            </a>
        </div>

        <!-- today's patients -->
        <div class="patients-panel">
            <div class="panel-header">
                <h2><i class="fas fa-clock"></i> today's patients</h2>
            </div>

            <?php if (empty($today_patients)): ?>
                <div class="empty-message">No patients checked in today</div>
            <?php else: ?>
                
                <!-- Ready for Vitals Section -->
                <div class="section-divider">
                    <i class="fas fa-heartbeat" style="color: #86efac;"></i> Ready for Vitals
                    <span class="count"><?php echo $ready_for_vitals_count; ?></span>
                </div>
                
                <?php 
                $ready_shown = false;
                foreach ($today_patients as $patient): 
                    if ($patient['status'] === 'checked_in' && $patient['vitals_taken'] == 0):
                        $ready_shown = true;
                        $patient_name = $patient['patient_first'] . ' ' . $patient['patient_last'];
                        $age = calculateAge($patient['date_of_birth']);
                        $appt_time = formatTime($patient['appointment_time']);
                ?>
                <div class="patient-row">
                    <div class="patient-time"><?php echo $appt_time; ?></div>
                    <div class="patient-info">
                        <h4><?php echo htmlspecialchars($patient_name); ?></h4>
                        <p><?php echo htmlspecialchars($patient['patient_unique_id']); ?> · <?php echo $age; ?> yrs · <?php echo htmlspecialchars($patient['department_name'] ?? 'General'); ?></p>
                    </div>
                    <div class="patient-doctor">
                        Dr. <?php echo htmlspecialchars($patient['doctor_name'] ?? 'Not assigned'); ?>
                    </div>
                    <span class="patient-status status-checked">
                        Ready for vitals
                    </span>
                    
                    <a href="record-vitals.php?appointment=<?php echo $patient['appointment_id']; ?>" class="action-btn">
                        <i class="fas fa-heartbeat"></i> take vitals
                    </a>
                </div>
                <?php 
                    endif;
                endforeach; 
                
                if (!$ready_shown):
                ?>
                <div class="empty-message" style="padding: 1rem;">No patients ready for vitals</div>
                <?php endif; ?>
                
                <!-- Vitals Taken Section -->
                <div class="section-divider" style="margin-top: 2rem;">
                    <i class="fas fa-check-circle" style="color: #b89eff;"></i> Vitals Taken
                    <span class="count"><?php echo $vitals_taken_count; ?></span>
                </div>
                
                <?php 
                $vitals_taken_shown = false;
                foreach ($today_patients as $patient): 
                    if ($patient['vitals_taken'] == 1):
                        $vitals_taken_shown = true;
                        $patient_name = $patient['patient_first'] . ' ' . $patient['patient_last'];
                        $age = calculateAge($patient['date_of_birth']);
                        $appt_time = formatTime($patient['appointment_time']);
                ?>
                <div class="patient-row">
                    <div class="patient-time"><?php echo $appt_time; ?></div>
                    <div class="patient-info">
                        <h4><?php echo htmlspecialchars($patient_name); ?></h4>
                        <p><?php echo htmlspecialchars($patient['patient_unique_id']); ?> · <?php echo $age; ?> yrs · <?php echo htmlspecialchars($patient['department_name'] ?? 'General'); ?></p>
                    </div>
                    <div class="patient-doctor">
                        Dr. <?php echo htmlspecialchars($patient['doctor_name'] ?? 'Not assigned'); ?>
                    </div>
                    
                    <span class="patient-status status-vitals-done">
                        <i class="fas fa-check-circle"></i> Vitals taken
                    </span>
                </div>
                <?php 
                    endif;
                endforeach; 
                
                if (!$vitals_taken_shown):
                ?>
                <div class="empty-message" style="padding: 1rem;">No patients with vitals taken</div>
                <?php endif; ?>
                
            <?php endif; ?>
        </div>

        <!-- department queues -->
        <h2 class="section-title"><i class="fas fa-users"></i> department queues</h2>
        <div class="queue-grid">
            <?php if (empty($department_queues)): ?>
                <div class="empty-message">No patients in queue</div>
            <?php else: ?>
                <?php foreach ($department_queues as $queue): ?>
                <div class="queue-card">
                    <div class="queue-header">
                        <h3><?php echo htmlspecialchars($queue['department_name']); ?></h3>
                        <span>waiting: <?php echo $queue['waiting_count'] ?: 0; ?></span>
                    </div>
                    <div class="queue-item">
                        <span>Next patient:</span>
                        <span><?php echo htmlspecialchars($queue['next_patient'] ?? 'None'); ?></span>
                    </div>
                    <div class="queue-item">
                        <span>Est. wait time:</span>
                        <span><?php 
                            $wait_time = ($queue['waiting_count'] ?? 0) * 15;
                            echo $wait_time . ' minutes';
                        ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- recent vitals -->
        <div class="vitals-panel">
            <div class="panel-header">
                <h2><i class="fas fa-chart-line"></i> recent vitals</h2>
            </div>
            
            <?php if (empty($recent_vitals)): ?>
                <div class="empty-message">No vitals recorded yet</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>time</th>
                            <th>patient</th>
                            <th>blood pressure</th>
                            <th>temperature</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_vitals as $vital): 
                            $patient_name = $vital['patient_first'] . ' ' . $vital['patient_last'];
                            $bp = $vital['blood_pressure_systolic'] . '/' . $vital['blood_pressure_diastolic'];
                        ?>
                        <tr>
                            <td><?php echo formatDateTime($vital['recorded_at']); ?></td>
                            <td><?php echo htmlspecialchars($patient_name); ?><br><small><?php echo htmlspecialchars($vital['patient_unique_id']); ?></small></td>
                            <td class="vital-bp"><?php echo $bp; ?> mmHg</td>
                            <td class="vital-temp"><?php echo $vital['temperature']; ?> °C</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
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

        // Auto-refresh the page every 30 seconds
        setTimeout(function() {
            location.reload();
        }, 30000);

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>