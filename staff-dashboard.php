<?php
// staff-dashboard.php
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
$staff_query = "SELECT s.*, d.department_name 
                FROM staff s
                LEFT JOIN departments d ON s.department_id = d.department_id
                WHERE s.staff_id = ?";
$stmt = $conn->prepare($staff_query);
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff_result = $stmt->get_result();
$staff = $staff_result->fetch_assoc();

// Get today's date
$today = date('Y-m-d');

// Get today's appointments count
$appointments_query = "SELECT COUNT(*) as total FROM appointments WHERE appointment_date = ?";
$stmt = $conn->prepare($appointments_query);
$stmt->bind_param("s", $today);
$stmt->execute();
$appointments_result = $stmt->get_result();
$today_appointments_count = $appointments_result->fetch_assoc()['total'];

// Get yesterday's count for comparison
$yesterday = date('Y-m-d', strtotime('-1 day'));
$stmt = $conn->prepare($appointments_query);
$stmt->bind_param("s", $yesterday);
$stmt->execute();
$yesterday_result = $stmt->get_result();
$yesterday_count = $yesterday_result->fetch_assoc()['total'];

// Calculate percentage change
$percentage_change = 0;
if ($yesterday_count > 0) {
    $percentage_change = round(($today_appointments_count - $yesterday_count) / $yesterday_count * 100);
}

// Get checked in count for today
$checked_in_query = "SELECT COUNT(*) as total FROM appointments 
                     WHERE appointment_date = ? AND status IN ('checked_in', 'waiting')";
$stmt = $conn->prepare($checked_in_query);
$stmt->bind_param("s", $today);
$stmt->execute();
$checked_in_result = $stmt->get_result();
$checked_in_count = $checked_in_result->fetch_assoc()['total'];

// Get waiting count (checked_in but not started)
$waiting_query = "SELECT COUNT(*) as total FROM appointments 
                  WHERE appointment_date = ? AND status = 'waiting'";
$stmt = $conn->prepare($waiting_query);
$stmt->bind_param("s", $today);
$stmt->execute();
$waiting_result = $stmt->get_result();
$waiting_count = $waiting_result->fetch_assoc()['total'];

// Get available doctors today
$available_doctors_query = "SELECT COUNT(*) as total FROM doctors 
                            WHERE status = 'active'";
$available_doctors = $conn->query($available_doctors_query)->fetch_assoc()['total'];

// Get doctors on leave
$onleave_doctors_query = "SELECT COUNT(*) as total FROM doctors 
                          WHERE status = 'onleave'";
$onleave_doctors = $conn->query($onleave_doctors_query)->fetch_assoc()['total'];

// Get today's appointments list
$today_appointments_list_query = "
    SELECT 
        a.*,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id,
        d.first_name as doctor_first,
        d.last_name as doctor_last,
        dept.department_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN doctors d ON a.doctor_id = d.doctor_id
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE a.appointment_date = ?
    ORDER BY a.appointment_time
    LIMIT 10
";
$stmt = $conn->prepare($today_appointments_list_query);
$stmt->bind_param("s", $today);
$stmt->execute();
$today_appointments = $stmt->get_result();

// Get department queues (simplified - count waiting patients by department)
$queue_query = "
    SELECT 
        dept.department_name,
        COUNT(a.appointment_id) as waiting_count,
        MIN(a.appointment_time) as next_appointment_time,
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
    HAVING waiting_count > 0 OR dept.department_name IN ('Cardiology', 'Neurology', 'Pediatrics', 'Orthopedics')
    ORDER BY waiting_count DESC
    LIMIT 4
";
$stmt = $conn->prepare($queue_query);
$stmt->bind_param("ss", $today, $today);
$stmt->execute();
$queues = $stmt->get_result();

$conn->close();

// Helper function for status badge class
function getStatusClass($status) {
    $status = strtolower($status);
    if ($status === 'checked_in') {
        return 'status-checked';
    } elseif ($status === 'waiting') {
        return 'status-waiting';
    } elseif ($status === 'scheduled' || $status === 'confirmed') {
        return 'status-scheduled';
    } elseif ($status === 'completed') {
        return 'status-completed';
    } else {
        return 'status-cancelled';
    }
}

// Helper function for time formatting
function formatTime($time) {
    return date('h:i A', strtotime($time));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · staff dashboard</title>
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

        .staff-role {
            background: #26345a;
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
            border-left: 4px solid;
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

        .stat-card .change {
            font-size: 0.9rem;
            color: #4ade80;
            margin-top: 0.5rem;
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

        /* today's appointments */
        .appointments-panel {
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
            flex-wrap: wrap;
            gap: 1rem;
        }

        .panel-header h2 {
            font-size: 1.8rem;
            color: #d3e5ff;
        }

        .view-all {
            color: #4d7cff;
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
            background: rgba(77, 124, 255, 0.1);
        }

        .appointment-row:last-child {
            border-bottom: none;
        }

        .appt-time {
            font-size: 1.2rem;
            font-weight: 600;
            min-width: 100px;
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

        .appt-doctor {
            flex: 1;
            color: #9aafd4;
        }

        .appt-status {
            padding: 0.4rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .status-waiting {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .status-checked {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-scheduled {
            background: rgba(77, 124, 255, 0.1);
            color: #9bb6ff;
            border: 1px solid #4d7cff;
        }

        .status-completed {
            background: rgba(160, 120, 255, 0.1);
            color: #b89eff;
            border: 1px solid #8b6eff;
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

        /* patient queue */
        .queue-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .queue-card {
            background: rgba(20, 30, 50, 0.4);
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

        .empty-message {
            color: #8a9fd1;
            text-align: center;
            padding: 2rem;
            font-style: italic;
        }

        @media (max-width: 800px) {
            .appointment-row { flex-direction: column; align-items: flex-start; }
            .appt-time { min-width: auto; }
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
                <i class="fas fa-stethoscope"></i> NEXUS STAFF
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="staff-badge">
                    <i class="fas fa-user-tie"></i>
                    <span><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></span>
                    <span class="staff-role"><?php echo htmlspecialchars($staff['role'] ?? 'Staff'); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <!-- dashboard header -->
        <div class="dashboard-header">
            <h1>Reception</h1>
            <div class="date-display">
                <i class="far fa-calendar"></i> 
                <span><?php echo date('l, F j, Y'); ?></span>
            </div>
        </div>

        <!-- stats cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="label">today's appointments</div>
                <div class="value"><?php echo $today_appointments_count; ?></div>
                <div class="change">
                    <i class="fas fa-arrow-<?php echo $percentage_change >= 0 ? 'up' : 'down'; ?>"></i> 
                    <?php echo abs($percentage_change); ?>% vs yesterday
                </div>
            </div>
            <div class="stat-card">
                <div class="label">checked in</div>
                <div class="value"><?php echo $checked_in_count; ?></div>
                <div class="change">waiting: <span><?php echo $waiting_count; ?></span></div>
            </div>
            <div class="stat-card">
                <div class="label">patients in queue</div>
                <div class="value"><?php echo $checked_in_count + $waiting_count; ?></div>
                <div class="change">avg wait: 14 min</div>
            </div>
            <div class="stat-card">
                <div class="label">available doctors</div>
                <div class="value"><?php echo $available_doctors; ?></div>
                <div class="change">on leave: <?php echo $onleave_doctors; ?></div>
            </div>
        </div>

        <!-- quick actions -->
        <h2 class="section-title"><i class="fas fa-bolt"></i> quick actions</h2>
        <div class="actions-grid">
            <a href="manage-appointments.php" class="action-card">
                <i class="fas fa-calendar-alt"></i>
                <h3>appointments</h3>
                <p>view, reschedule, cancel</p>
            </a>
            <a href="patient-search.php" class="action-card">
                <i class="fas fa-search"></i>
                <h3>patient search</h3>
                <p>find patient records</p>
            </a>
            <a href="register-patient.php" class="action-card">
                <i class="fas fa-user-plus"></i>
                <h3>register patient</h3>
                <p>new patient registration</p>
            </a>
            <a href="create-bill.php" class="action-card">
                <i class="fas fa-file-invoice"></i>
                <h3>create bill</h3>
                <p>generate invoice</p>
            </a>
            <a href="process-payment.php" class="action-card">
                <i class="fas fa-credit-card"></i>
                <h3>process payment</h3>
                <p>record payments</p>
            </a>
            <a href="check-in.php" class="action-card">
                <i class="fas fa-check-circle"></i>
                <h3>check-in patient</h3>
                <p>walk-in or appointment</p>
            </a>
        </div>

        <!-- today's appointments -->
        <div class="appointments-panel">
            <div class="panel-header">
                <h2><i class="fas fa-clock"></i> today's appointments</h2>
                <a href="manage-appointments.php" class="view-all">
                    view all <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <div id="todayAppointments">
                <?php if ($today_appointments->num_rows > 0): ?>
                    <?php while ($appt = $today_appointments->fetch_assoc()): 
                        $patient_name = $appt['patient_first'] . ' ' . $appt['patient_last'];
                        $doctor_name = 'Dr. ' . $appt['doctor_first'] . ' ' . $appt['doctor_last'];
                        $statusClass = getStatusClass($appt['status']);
                        $appt_time = formatTime($appt['appointment_time']);
                    ?>
                    <div class="appointment-row" onclick="viewAppointment(<?php echo $appt['appointment_id']; ?>)">
                        <div class="appt-time"><?php echo $appt_time; ?></div>
                        <div class="appt-patient">
                            <h4><?php echo htmlspecialchars($patient_name); ?></h4>
                            <p><?php echo htmlspecialchars($doctor_name); ?> · <?php echo htmlspecialchars($appt['department_name']); ?></p>
                        </div>
                        <div class="appt-doctor"></div>
                        <span class="appt-status <?php echo $statusClass; ?>"><?php echo ucfirst($appt['status']); ?></span>
                        <?php if ($appt['status'] === 'scheduled' || $appt['status'] === 'confirmed'): ?>
                            <button class="checkin-btn" onclick="event.stopPropagation(); checkIn(<?php echo $appt['appointment_id']; ?>)">
                                <i class="fas fa-check"></i> check in
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-message">No appointments scheduled for today</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- patient queue by department -->
        <h2 class="section-title"><i class="fas fa-users"></i> patient queue by department</h2>
        <div class="queue-grid" id="queueGrid">
            <?php if ($queues->num_rows > 0): ?>
                <?php while ($queue = $queues->fetch_assoc()): ?>
                <div class="queue-card">
                    <div class="queue-header">
                        <span><?php echo htmlspecialchars($queue['department_name']); ?></span>
                        <span>waiting: <?php echo $queue['waiting_count'] ?: 0; ?></span>
                    </div>
                    <div class="queue-item">
                        <span>next: <?php echo htmlspecialchars($queue['next_patient'] ?? 'None'); ?></span>
                        <span class="queue-position">1</span>
                    </div>
                    <div style="margin-top: 1rem; color: #9aafd4; font-size: 0.9rem;">
                        <i class="far fa-clock"></i> avg wait: 
                        <?php 
                        // Simple average wait time calculation
                        $wait_time = $queue['waiting_count'] * 15; // Rough estimate: 15 min per patient
                        echo $wait_time . ' min';
                        ?>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="empty-message">No patients in queue</div>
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

        // Actions
        function viewAppointment(id) {
            window.location.href = `appointment-details.php?id=${id}`;
        }

        function checkIn(appointmentId) {
            // You can implement AJAX check-in here
            if (confirm('Check in this patient?')) {
                // Redirect to check-in page or use AJAX
                window.location.href = `check-in.php?appointment=${appointmentId}`;
            }
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>