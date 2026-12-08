<?php
// my-appointments.php
require_once 'config database.php';

// Check if patient is logged in
if (!isset($_SESSION['patient_id'])) {
    header("Location: patient-login.php");
    exit();
}

$conn = getConnection();
$patient_id = $_SESSION['patient_id'];

// Get patient info
$patient_query = "SELECT first_name, last_name, patient_unique_id FROM patients WHERE patient_id = ?";
$stmt = $conn->prepare($patient_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$patient_result = $stmt->get_result();
$patient = $patient_result->fetch_assoc();

// Get all appointments for this patient
$appointments_query = "
    SELECT 
        a.appointment_id,
        a.appointment_unique_id,
        a.appointment_date,
        a.appointment_time,
        a.reason,
        a.status,
        a.created_at,
        d.doctor_id,
        d.first_name as doctor_first,
        d.last_name as doctor_last,
        d.specialization,
        dept.department_name
    FROM appointments a
    JOIN doctors d ON a.doctor_id = d.doctor_id
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
";

$stmt = $conn->prepare($appointments_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$appointments_result = $stmt->get_result();

// Calculate stats
$stats = [
    'upcoming' => 0,
    'completed' => 0,
    'cancelled' => 0,
    'total' => 0
];

$appointments = [];
while ($row = $appointments_result->fetch_assoc()) {
    $appointments[] = $row;
    
    // Update stats
    $status = strtolower($row['status']);
    if ($status === 'scheduled' || $status === 'confirmed' || $status === 'checked_in') {
        $stats['upcoming']++;
    } elseif ($status === 'completed') {
        $stats['completed']++;
    } elseif ($status === 'cancelled' || $status === 'no_show') {
        $stats['cancelled']++;
    }
    $stats['total']++;
}

// Handle cancel appointment via AJAX
if (isset($_POST['ajax']) && $_POST['ajax'] === 'cancel_appointment') {
    header('Content-Type: application/json');
    
    $appointment_id = intval($_POST['appointment_id']);
    $patient_id = $_SESSION['patient_id'];
    
    // Verify this appointment belongs to the patient
    $check_query = "SELECT appointment_id FROM appointments WHERE appointment_id = ? AND patient_id = ?";
    $check = $conn->prepare($check_query);
    $check->bind_param("ii", $appointment_id, $patient_id);
    $check->execute();
    $check->store_result();
    
    if ($check->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found']);
        exit();
    }
    
    // Update status to cancelled
    $update_query = "UPDATE appointments SET status = 'cancelled' WHERE appointment_id = ?";
    $update = $conn->prepare($update_query);
    $update->bind_param("i", $appointment_id);
    
    if ($update->execute()) {
        echo json_encode(['success' => true, 'message' => 'Appointment cancelled successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to cancel appointment']);
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · my appointments</title>
    <!-- same fonts and icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Copy ALL your existing CSS here - exactly as you had it */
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
            max-width: 1300px;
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

        .patient-badge {
            background: rgba(79, 131, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(110, 175, 255, 0.3);
            font-size: 0.95rem;
        }

        .patient-badge i {
            color: #5f9df3;
            margin-right: 8px;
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

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1rem 2.5rem;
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
            padding: 1.5rem;
            border-left: 4px solid #4d7cff;
        }

        .stat-card .label {
            color: #9aafd4;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .stat-card .value {
            font-size: 2.5rem;
            font-weight: 600;
            margin-top: 0.5rem;
        }

        .appt-tabs {
            display: flex;
            gap: 2rem;
            margin-bottom: 2rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            padding-bottom: 1rem;
            flex-wrap: wrap;
        }

        .appt-tab {
            font-size: 1.3rem;
            color: #8a9fd1;
            cursor: pointer;
            padding: 0.5rem 0;
            position: relative;
        }

        .appt-tab.active {
            color: white;
        }

        .appt-tab.active::after {
            content: '';
            position: absolute;
            bottom: -1.1rem;
            left: 0;
            width: 100%;
            height: 3px;
            background: #4d7cff;
            border-radius: 3px;
        }

        .appt-tab span {
            background: #2d3b60;
            padding: 0.2rem 0.8rem;
            border-radius: 30px;
            font-size: 0.9rem;
            margin-left: 0.5rem;
        }

        .appointments-list {
            display: flex;
            flex-direction: column;
            gap: 1.2rem;
            margin-bottom: 3rem;
        }

        .appt-card {
            background: rgba(15, 25, 45, 0.6);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.8rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1.5rem;
            transition: 0.2s;
            cursor: pointer;
        }

        .appt-card:hover {
            border-color: rgba(77, 124, 255, 0.5);
            background: rgba(25, 40, 65, 0.8);
            transform: translateY(-2px);
        }

        .appt-left {
            display: flex;
            gap: 2rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .appt-date {
            background: #1e2a44;
            border-radius: 25px;
            padding: 1rem 1.5rem;
            text-align: center;
            min-width: 100px;
        }

        .appt-date .day {
            font-size: 1.8rem;
            font-weight: 700;
            line-height: 1;
        }

        .appt-date .month {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .appt-details h3 {
            font-size: 1.4rem;
            margin-bottom: 0.3rem;
        }

        .appt-details p {
            color: #9aafd4;
            margin-bottom: 0.5rem;
        }

        .appt-details .time {
            display: inline-block;
            background: #26345a;
            padding: 0.3rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .appt-status {
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .status-scheduled {
            background: rgba(77, 124, 255, 0.2);
            color: #9bb6ff;
            border: 1px solid #4d7cff;
        }

        .status-confirmed {
            background: rgba(77, 124, 255, 0.2);
            color: #9bb6ff;
            border: 1px solid #4d7cff;
        }

        .status-checked_in {
            background: rgba(255, 179, 77, 0.2);
            color: #ffb34d;
            border: 1px solid #ffb34d;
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

        .status-no_show {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
        }

        .empty-state {
            text-align: center;
            padding: 5rem 2rem;
            background: rgba(20, 30, 50, 0.3);
            border-radius: 50px;
            border: 2px dashed #2d3855;
        }

        .empty-state i {
            font-size: 4rem;
            color: #3f5590;
            margin-bottom: 1.5rem;
        }

        .empty-state h3 {
            font-size: 2rem;
            margin-bottom: 1rem;
        }

        .empty-state p {
            color: #9aafd4;
            margin-bottom: 2rem;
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
        }

        .cancel-btn {
            background: transparent;
            border: 1px solid #ff6b6b;
            color: #ffb3b3;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            font-size: 0.9rem;
            margin-left: 1rem;
        }

        .cancel-btn:hover {
            background: rgba(255, 107, 107, 0.1);
            border-color: #ff8a8a;
            color: white;
        }

        @media (max-width: 700px) {
            .appt-card { flex-direction: column; align-items: flex-start; }
            .appt-left { flex-direction: column; align-items: flex-start; }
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
                <i class="fas fa-stethoscope"></i> NEXUS
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="patient-badge">
                    <i class="fas fa-user-circle"></i> 
                    <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?> · 
                    ID: <?php echo htmlspecialchars($patient['patient_unique_id']); ?>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <div class="dashboard-header">
            <h1>my appointments</h1>
            <a href="my-bills.php" class="btn-primary">
                my bills
                <!-- <i class="fas fa-plus-circle"></i> my bills -->
            </a>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="label">upcoming</div>
                <div class="value" id="statsUpcoming"><?php echo $stats['upcoming']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">completed</div>
                <div class="value" id="statsCompleted"><?php echo $stats['completed']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">cancelled</div>
                <div class="value" id="statsCancelled"><?php echo $stats['cancelled']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">total visits</div>
                <div class="value" id="statsTotal"><?php echo $stats['total']; ?></div>
            </div>
        </div>

        <div class="appt-tabs">
            <div class="appt-tab active" onclick="filterAppointments('all')">all <span id="countAll"><?php echo $stats['total']; ?></span></div>
            <div class="appt-tab" onclick="filterAppointments('upcoming')">upcoming <span id="countUpcoming"><?php echo $stats['upcoming']; ?></span></div>
            <div class="appt-tab" onclick="filterAppointments('completed')">completed <span id="countCompleted"><?php echo $stats['completed']; ?></span></div>
            <div class="appt-tab" onclick="filterAppointments('cancelled')">cancelled <span id="countCancelled"><?php echo $stats['cancelled']; ?></span></div>
        </div>

        <div class="appointments-list" id="appointmentsList">
            <?php if (empty($appointments)): ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-times"></i>
                    <h3>no appointments found</h3>
                    <p>ready for a first visit?</p>
                    <!-- <a href="book-appointment.php" class="btn-primary" style="display: inline-block;">book now</a> -->
                </div>
            <?php else: ?>
                <?php foreach ($appointments as $appt): 
                    $dateObj = new DateTime($appt['appointment_date']);
                    $day = $dateObj->format('d');
                    $month = $dateObj->format('M');
                    $time = date('h:i A', strtotime($appt['appointment_time']));
                    
                    $statusClass = '';
                    $status = strtolower($appt['status']);
                    
                    if (in_array($status, ['scheduled', 'confirmed'])) {
                        $statusClass = 'status-scheduled';
                    } elseif ($status === 'checked_in') {
                        $statusClass = 'status-checked_in';
                    } elseif ($status === 'completed') {
                        $statusClass = 'status-completed';
                    } elseif (in_array($status, ['cancelled', 'no_show'])) {
                        $statusClass = 'status-cancelled';
                    }
                    
                    $doctor_name = 'Dr. ' . $appt['doctor_first'] . ' ' . $appt['doctor_last'];
                ?>
                    <div class="appt-card" onclick="viewAppointmentDetails('<?php echo $appt['appointment_unique_id']; ?>')">
                        <div class="appt-left">
                            <div class="appt-date">
                                <div class="day"><?php echo $day; ?></div>
                                <div class="month"><?php echo $month; ?></div>
                            </div>
                            <div class="appt-details">
                                <h3><?php echo htmlspecialchars($doctor_name); ?></h3>
                                <p><?php echo htmlspecialchars($appt['department_name']); ?> · <?php echo htmlspecialchars($appt['reason']); ?></p>
                                <span class="time"><i class="far fa-clock"></i> <?php echo $time; ?></span>
                            </div>
                        </div>
                        <div style="display: flex; gap: 1.5rem; align-items: center;">
                            <span class="appt-status <?php echo $statusClass; ?>"><?php echo ucfirst($appt['status']); ?></span>
                            <?php if (in_array($status, ['scheduled', 'confirmed'])): ?>
                                <button class="cancel-btn" onclick="event.stopPropagation(); cancelAppointment(<?php echo $appt['appointment_id']; ?>)">
                                    <i class="fas fa-times"></i> cancel
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- <a href="book-appointment.php" class="back-link">
            <i class="fas fa-chevron-left"></i> book new appointment
        </a> -->
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script>
        // Three.js background (same as before)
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

        // Filter appointments (client-side filtering)
        function filterAppointments(filter) {
            document.querySelectorAll('.appt-tab').forEach(tab => tab.classList.remove('active'));
            event.target.classList.add('active');
            
            const cards = document.querySelectorAll('.appt-card');
            const emptyState = document.querySelector('.empty-state');
            
            let visibleCount = 0;
            
            cards.forEach(card => {
                const statusElem = card.querySelector('.appt-status');
                if (!statusElem) return;
                
                const status = statusElem.textContent.trim().toLowerCase();
                let shouldShow = false;
                
                if (filter === 'all') {
                    shouldShow = true;
                } else if (filter === 'upcoming') {
                    shouldShow = ['scheduled', 'confirmed', 'checked_in'].includes(status);
                } else if (filter === 'completed') {
                    shouldShow = status === 'completed';
                } else if (filter === 'cancelled') {
                    shouldShow = ['cancelled', 'no_show'].includes(status);
                }
                
                card.style.display = shouldShow ? 'flex' : 'none';
                if (shouldShow) visibleCount++;
            });
            
            // Show empty state message if no appointments visible
            const appointmentsList = document.getElementById('appointmentsList');
            let emptyMsg = document.querySelector('.empty-state');
            
            if (visibleCount === 0) {
                if (!emptyMsg) {
                    const msg = document.createElement('div');
                    msg.className = 'empty-state';
                    msg.innerHTML = `
                        <i class="fas fa-calendar-times"></i>
                        <h3>no ${filter} appointments</h3>
                        <p>ready to book your next visit?</p>
                        <a href="book-appointment.php" class="btn-primary" style="display: inline-block;">book now</a>
                    `;
                    appointmentsList.appendChild(msg);
                }
            } else {
                if (emptyMsg) emptyMsg.remove();
            }
        }

        // View appointment details
        function viewAppointmentDetails(id) {
            window.location.href = `appointment-details.php?id=${id}`;
        }

        // Cancel appointment via AJAX
        function cancelAppointment(appointmentId) {
            if (!confirm('Are you sure you want to cancel this appointment?')) {
                return;
            }
            
            fetch('my-appointments.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax=cancel_appointment&appointment_id=' + appointmentId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Appointment cancelled successfully');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error cancelling appointment');
                console.error(error);
            });
        }

        // Logout
        function logout() {
            // Clear PHP session via AJAX or redirect to logout script
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>