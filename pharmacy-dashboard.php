<?php
// pharmacy-dashboard.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if pharmacist is logged in
if (!isset($_SESSION['staff_id'])) {
    header("Location: staff-login.php");
    exit();
}

$conn = getConnection();

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$staff_id = $_SESSION['staff_id'];

// Get pharmacist information
$pharmacist_query = "SELECT first_name, last_name, department_id FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($pharmacist_query);
if ($stmt === false) {
    die("Error preparing pharmacist query: " . $conn->error);
}
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$pharmacist_result = $stmt->get_result();
$pharmacist = $pharmacist_result->fetch_assoc();
$stmt->close();

// Get today's date
$today = date('Y-m-d');

// Get pending prescriptions (new prescriptions to fill)
$pending_query = "
    SELECT 
        p.*,
        pt.first_name as patient_first,
        pt.last_name as patient_last,
        pt.patient_unique_id,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
        TIMESTAMPDIFF(YEAR, pt.date_of_birth, CURDATE()) as patient_age
    FROM prescriptions p
    JOIN patients pt ON p.patient_id = pt.patient_id
    JOIN doctors d ON p.doctor_id = d.doctor_id
    WHERE p.status = 'active'
    ORDER BY p.prescribed_date DESC, p.created_at DESC
    LIMIT 20
";
$pending_result = $conn->query($pending_query);
if ($pending_result === false) {
    $pending_prescriptions = [];
} else {
    $pending_prescriptions = [];
    while ($row = $pending_result->fetch_assoc()) {
        $pending_prescriptions[] = $row;
    }
}

// Get dispensed prescriptions (already filled)
$dispensed_query = "
    SELECT 
        p.*,
        pt.first_name as patient_first,
        pt.last_name as patient_last,
        pt.patient_unique_id,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
        TIMESTAMPDIFF(YEAR, pt.date_of_birth, CURDATE()) as patient_age
    FROM prescriptions p
    JOIN patients pt ON p.patient_id = pt.patient_id
    JOIN doctors d ON p.doctor_id = d.doctor_id
    WHERE p.status = 'dispensed'
    ORDER BY p.created_at DESC
    LIMIT 15
";
$dispensed_result = $conn->query($dispensed_query);
if ($dispensed_result === false) {
    $dispensed_prescriptions = [];
} else {
    $dispensed_prescriptions = [];
    while ($row = $dispensed_result->fetch_assoc()) {
        $dispensed_prescriptions[] = $row;
    }
}

// Get inventory count safely (handles missing table gracefully)
$inventory = ['total_medications' => 0, 'low_stock' => 0];
try {
    $inventory_query = "
        SELECT 
            COUNT(*) as total_medications,
            SUM(CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END) as low_stock
        FROM inventory
    ";
    $inventory_result = $conn->query($inventory_query);
    if ($inventory_result && $inventory_result->num_rows > 0) {
        $inventory = $inventory_result->fetch_assoc();
    }
} catch (mysqli_sql_exception $e) {
    $inventory = ['total_medications' => 0, 'low_stock' => 0];
}

// Get today's dispensed count safely
$today_dispensed_query = "
    SELECT COUNT(*) as count
    FROM prescriptions
    WHERE DATE(created_at) = ? AND status = 'dispensed'
";
$stmt = $conn->prepare($today_dispensed_query);
if ($stmt === false) {
    $today_dispensed = ['count' => 0];
} else {
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $today_dispensed_result = $stmt->get_result();
    $today_dispensed = $today_dispensed_result->fetch_assoc();
    $stmt->close();
}

$conn->close();

// Helper functions
function formatDate($date) {
    if (!$date) return 'N/A';
    return date('M j, Y', strtotime($date));
}

function formatTime($time) {
    if (!$time) return 'N/A';
    return date('h:i A', strtotime($time));
}

function formatDateTime($datetime) {
    if (!$datetime) return 'N/A';
    return date('M j, Y h:i A', strtotime($datetime));
}

function getStatusBadge($status) {
    switch($status) {
        case 'active':
            return '<span class="badge badge-pending">Pending</span>';
        case 'dispensed':
            return '<span class="badge badge-dispensed">Dispensed</span>';
        case 'completed':
            return '<span class="badge badge-completed">Completed</span>';
        case 'cancelled':
            return '<span class="badge badge-cancelled">Cancelled</span>';
        default:
            return '<span class="badge">' . ucfirst($status) . '</span>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · pharmacy dashboard</title>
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

        .pharmacist-badge {
            background: rgba(77, 180, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(77, 180, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .pharmacist-badge i {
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
            border-left: 4px solid #4db4ff;
            transition: 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #4db4ff;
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
            border-color: #4db4ff;
            background: rgba(25, 40, 65, 0.8);
            transform: translateY(-4px);
        }

        .action-card i {
            font-size: 2.5rem;
            color: #4db4ff;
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

        /* prescriptions panels */
        .prescriptions-panel {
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
            color: #4db4ff;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .prescription-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }

        .prescription-card {
            background: rgba(15, 25, 45, 0.6);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            transition: 0.2s;
        }

        .prescription-card:hover {
            border-color: #4db4ff;
        }

        .prescription-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .prescription-id {
            color: #4db4ff;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .badge {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .badge-pending {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .badge-dispensed {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .badge-completed {
            background: rgba(77, 124, 255, 0.1);
            color: #9bb6ff;
            border: 1px solid #4d7cff;
        }

        .badge-cancelled {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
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

        .medication-name {
            font-size: 1.1rem;
            color: white;
            margin-bottom: 0.3rem;
        }

        .prescription-details {
            margin: 1rem 0;
            padding: 0.8rem 0;
            border-top: 1px solid #2a3650;
            border-bottom: 1px solid #2a3650;
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.8rem;
        }

        .detail-item {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .detail-item strong {
            color: white;
        }

        .prescription-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1rem;
        }

        .doctor-name {
            color: #4db4ff;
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
            border-color: #4db4ff;
            color: white;
        }

        .empty-message {
            color: #8a9fd1;
            text-align: center;
            padding: 3rem;
            font-style: italic;
        }

        /* inventory alerts */
        .alert-card {
            background: rgba(255, 179, 77, 0.1);
            border: 1px solid #ffb34d;
            border-radius: 40px;
            padding: 1.2rem 2rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .alert-card i {
            color: #ffb34d;
            font-size: 1.5rem;
        }

        @media (max-width: 700px) {
            .prescription-grid { grid-template-columns: 1fr; }
            .prescription-details { grid-template-columns: 1fr; }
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
                <i class="fas fa-stethoscope"></i> NEXUS PHARMACY
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="pharmacist-badge">
                    <i class="fas fa-user-md"></i>
                    <span><?php echo htmlspecialchars($pharmacist['first_name'] . ' ' . $pharmacist['last_name']); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <!-- dashboard header -->
        <div class="dashboard-header">
            <h1>pharmacy dashboard</h1>
            <div class="date-display">
                <i class="far fa-calendar"></i> 
                <span><?php echo date('l, F j, Y'); ?></span>
            </div>
        </div>

        <!-- stats cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="label">pending prescriptions</div>
                <div class="value"><?php echo count($pending_prescriptions); ?></div>
                <div class="sub">awaiting dispensing</div>
            </div>
            <div class="stat-card">
                <div class="label">dispensed today</div>
                <div class="value"><?php echo $today_dispensed['count'] ?? 0; ?></div>
                <div class="sub">prescriptions filled</div>
            </div>
            <div class="stat-card">
                <div class="label">in stock</div>
                <div class="value"><?php echo $inventory['total_medications'] ?? 0; ?></div>
                <div class="sub">medications</div>
            </div>
            <div class="stat-card">
                <div class="label">low stock</div>
                <div class="value"><?php echo $inventory['low_stock'] ?? 0; ?></div>
                <div class="sub">needs reorder</div>
            </div>
        </div>

        <!-- low stock alert -->
        <?php if (($inventory['low_stock'] ?? 0) > 0): ?>
        <div class="alert-card">
            <i class="fas fa-exclamation-triangle"></i>
            <span><strong><?php echo $inventory['low_stock']; ?> medications</strong> are running low. Please reorder soon.</span>
        </div>
        <?php endif; ?>

        <!-- quick actions -->
        <h2 class="section-title"><i class="fas fa-bolt"></i> quick actions</h2>
        <div class="actions-grid">
            <a href="dispense-prescription.php" class="action-card">
                <i class="fas fa-pills"></i>
                <h3>dispense medication</h3>
                <p>Fill new prescriptions</p>
            </a>
            <a href="inventory.php" class="action-card">
                <i class="fas fa-boxes"></i>
                <h3>inventory</h3>
                <p>Manage medication stock</p>
            </a>
            <a href="prescription-history.php" class="action-card">
                <i class="fas fa-history"></i>
                <h3>prescription history</h3>
                <p>View all dispensed</p>
            </a>
            <a href="medication-search.php" class="action-card">
                <i class="fas fa-search"></i>
                <h3>medication search</h3>
                <p>Find drug information</p>
            </a>
        </div>

        <!-- pending prescriptions -->
        <div class="prescriptions-panel">
            <div class="panel-header">
                <h2><i class="fas fa-clock"></i> pending prescriptions (<?php echo count($pending_prescriptions); ?>)</h2>
                <a href="pending-prescriptions.php" class="view-link">
                    view all <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <?php if (empty($pending_prescriptions)): ?>
                <div class="empty-message">No pending prescriptions</div>
            <?php else: ?>
                <div class="prescription-grid">
                    <?php foreach (array_slice($pending_prescriptions, 0, 4) as $pres): 
                        $patient_name = $pres['patient_first'] . ' ' . $pres['patient_last'];
                    ?>
                    <div class="prescription-card">
                        <div class="prescription-header">
                            <span class="prescription-id"><?php echo htmlspecialchars($pres['prescription_unique_id']); ?></span>
                            <?php echo getStatusBadge($pres['status']); ?>
                        </div>
                        <div class="patient-name"><?php echo htmlspecialchars($patient_name); ?></div>
                        <div class="patient-details">
                            <?php echo htmlspecialchars($pres['patient_unique_id']); ?> · <?php echo $pres['patient_age']; ?> yrs
                        </div>
                        <div class="medication-name"><?php echo htmlspecialchars($pres['medication_name']); ?></div>
                        <div class="prescription-details">
                            <div class="detail-item"><strong>Dosage:</strong> <?php echo htmlspecialchars($pres['dosage']); ?></div>
                            <div class="detail-item"><strong>Frequency:</strong> <?php echo htmlspecialchars($pres['frequency']); ?></div>
                            <div class="detail-item"><strong>Duration:</strong> <?php echo htmlspecialchars($pres['duration'] ?? 'N/A'); ?></div>
                            <div class="detail-item"><strong>Refills:</strong> <?php echo htmlspecialchars($pres['refills'] ?? '0'); ?></div>
                        </div>
                        <?php if ($pres['instructions']): ?>
                        <div style="color: #9aafd4; font-size: 0.9rem; margin: 0.5rem 0;">
                            <i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($pres['instructions']); ?>
                        </div>
                        <?php endif; ?>
                        <div class="prescription-footer">
                            <span class="doctor-name"><i class="fas fa-user-md"></i> <?php echo htmlspecialchars($pres['doctor_name']); ?></span>
                            <a href="dispense-prescription.php?id=<?php echo $pres['prescription_id']; ?>" class="action-btn">
                                <i class="fas fa-pills"></i> dispense
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- recently dispensed -->
        <div class="prescriptions-panel">
            <div class="panel-header">
                <h2><i class="fas fa-check-circle"></i> recently dispensed (<?php echo count($dispensed_prescriptions); ?>)</h2>
                <a href="dispensed-history.php" class="view-link">
                    view all <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <?php if (empty($dispensed_prescriptions)): ?>
                <div class="empty-message">No prescriptions dispensed yet</div>
            <?php else: ?>
                <div class="prescription-grid">
                    <?php foreach (array_slice($dispensed_prescriptions, 0, 4) as $pres): 
                        $patient_name = $pres['patient_first'] . ' ' . $pres['patient_last'];
                    ?>
                    <div class="prescription-card">
                        <div class="prescription-header">
                            <span class="prescription-id"><?php echo htmlspecialchars($pres['prescription_unique_id']); ?></span>
                            <?php echo getStatusBadge($pres['status']); ?>
                        </div>
                        <div class="patient-name"><?php echo htmlspecialchars($patient_name); ?></div>
                        <div class="patient-details">
                            <?php echo htmlspecialchars($pres['patient_unique_id']); ?> · <?php echo $pres['patient_age']; ?> yrs
                        </div>
                        <div class="medication-name"><?php echo htmlspecialchars($pres['medication_name']); ?></div>
                        <div class="prescription-details">
                            <div class="detail-item"><strong>Dosage:</strong> <?php echo htmlspecialchars($pres['dosage']); ?></div>
                            <div class="detail-item"><strong>Frequency:</strong> <?php echo htmlspecialchars($pres['frequency']); ?></div>
                            <div class="detail-item"><strong>Duration:</strong> <?php echo htmlspecialchars($pres['duration'] ?? 'N/A'); ?></div>
                            <div class="detail-item"><strong>Refills:</strong> <?php echo htmlspecialchars($pres['refills'] ?? '0'); ?></div>
                        </div>
                        <div class="prescription-footer">
                            <span class="doctor-name"><i class="fas fa-user-md"></i> <?php echo htmlspecialchars($pres['doctor_name']); ?></span>
                            <span style="color: #86efac; font-size: 0.9rem;"><?php echo isset($pres['created_at']) ? formatDate($pres['created_at']) : ''; ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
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

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>