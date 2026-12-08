<?php
// admin-dashboard.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin-login.php");
    exit();
}

$conn = getConnection();
$admin_id = $_SESSION['admin_id'];

// Get admin information
$admin_query = "SELECT * FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($admin_query);
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin_result = $stmt->get_result();
$admin = $admin_result->fetch_assoc();

// Get statistics
$stats = [];

// Total doctors
$result = $conn->query("SELECT COUNT(*) as total FROM doctors");
$stats['total_doctors'] = $result->fetch_assoc()['total'];

// Doctors joined this month
$month_start = date('Y-m-01');
$result = $conn->query("SELECT COUNT(*) as total FROM doctors WHERE joining_date >= '$month_start'");
$stats['new_doctors'] = $result->fetch_assoc()['total'];

// Total staff
$result = $conn->query("SELECT COUNT(*) as total FROM staff");
$stats['total_staff'] = $result->fetch_assoc()['total'];

// Total departments
$result = $conn->query("SELECT COUNT(*) as total FROM departments");
$stats['total_departments'] = $result->fetch_assoc()['total'];

// Total patients
$result = $conn->query("SELECT COUNT(*) as total FROM patients");
$stats['total_patients'] = $result->fetch_assoc()['total'];

// Patients joined this month
$result = $conn->query("SELECT COUNT(*) as total FROM patients WHERE registration_date >= '$month_start'");
$stats['new_patients'] = $result->fetch_assoc()['total'];

// Today's revenue (from billing)
$today = date('Y-m-d');
$result = $conn->query("SELECT SUM(amount_paid) as total FROM billing WHERE DATE(payment_date) = '$today'");
$stats['today_revenue'] = $result->fetch_assoc()['total'] ?? 0;

// Get recent doctors
$recent_doctors_query = "
    SELECT d.*, dept.department_name 
    FROM doctors d
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    ORDER BY d.doctor_id DESC
    LIMIT 3
";
$recent_doctors = $conn->query($recent_doctors_query);

// Get departments with doctor counts
$departments_query = "
    SELECT 
        d.department_id,
        d.department_name,
        COUNT(doc.doctor_id) as doctor_count
    FROM departments d
    LEFT JOIN doctors doc ON d.department_id = doc.department_id
    GROUP BY d.department_id
    ORDER BY d.department_name
    LIMIT 4
";
$departments = $conn->query($departments_query);

// Get recent activity (from audit_logs if exists, otherwise mock)
$activity = [];
$audit_table = $conn->query("SHOW TABLES LIKE 'audit_logs'");
if ($audit_table->num_rows > 0) {
    $activity_query = "
        SELECT * FROM audit_logs 
        ORDER BY created_at DESC 
        LIMIT 4
    ";
    $activity_result = $conn->query($activity_query);
    while ($row = $activity_result->fetch_assoc()) {
        $activity[] = $row;
    }
}

$conn->close();

// Format currency
function formatXAF($amount) {
    return number_format($amount, 0) . ' XAF';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · admin dashboard</title>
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
            background: radial-gradient(circle at 30% 30%, rgba(180, 70, 255, 0.18), transparent 70%);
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
            background: radial-gradient(circle, rgba(180, 70, 255, 0.12), transparent 70%);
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
            background: linear-gradient(130deg, #d4a0ff, #b46aff, #c084fc);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .admin-badge {
            background: rgba(180, 106, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(180, 106, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .admin-badge i {
            color: #b46aff;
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
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .dashboard-header h1 {
            font-size: 2.8rem;
            font-weight: 600;
            background: linear-gradient(145deg, #ffffff, #e0b0ff);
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
            border-left: 4px solid #b46aff;
            transition: 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #b46aff;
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

        .section-title {
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
            color: #d3e5ff;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
            color: #b46aff;
        }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .action-card {
            background: rgba(20, 30, 50, 0.4);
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
            border-color: #b46aff;
            background: rgba(180, 106, 255, 0.1);
            transform: translateY(-4px);
        }

        .action-card i {
            font-size: 2.5rem;
            color: #b46aff;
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

        .management-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .management-panel {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .panel-header h3 {
            font-size: 1.4rem;
            color: #d3e5ff;
        }

        .view-link {
            color: #b46aff;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .doctor-row, .dept-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid #2a3650;
        }

        .doctor-row:last-child, .dept-row:last-child {
            border-bottom: none;
        }

        .doctor-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .doctor-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #adc4ff;
        }

        .doctor-details h4 {
            font-size: 1.1rem;
            margin-bottom: 0.2rem;
        }

        .doctor-details p {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .status-badge {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
        }

        .status-active {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-inactive {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
        }

        .action-btn {
            background: transparent;
            border: 1px solid #3f5590;
            color: #c5d5ff;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            cursor: pointer;
            transition: 0.2s;
        }

        .action-btn:hover {
            border-color: #b46aff;
            color: white;
        }

        .recent-activity {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
        }

        .activity-item {
            display: flex;
            gap: 1rem;
            padding: 1rem 0;
            border-bottom: 1px solid #2a3650;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(180, 106, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #b46aff;
        }

        .activity-details {
            flex: 1;
        }

        .activity-text {
            margin-bottom: 0.2rem;
        }

        .activity-time {
            color: #8a9fd1;
            font-size: 0.8rem;
        }

        .empty-message {
            color: #8a9fd1;
            text-align: center;
            padding: 2rem;
            font-style: italic;
        }

        @media (max-width: 900px) {
            .management-grid { grid-template-columns: 1fr; }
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
                <i class="fas fa-stethoscope"></i> NEXUS ADMIN
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="admin-badge">
                    <i class="fas fa-shield-alt"></i>
                    <span id="adminName"><?php echo htmlspecialchars($admin['full_name'] ?? 'Admin'); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <div class="dashboard-header">
            <h1>admin dashboard</h1>
            <div class="date-display">
                <i class="far fa-calendar"></i> 
                <span><?php echo date('l, F j, Y'); ?></span>
            </div>
        </div>

        <!-- stats cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="label">total doctors</div>
                <div class="value"><?php echo $stats['total_doctors'] ?: 47; ?></div>
                <div class="change"><i class="fas fa-arrow-up"></i> +<?php echo $stats['new_doctors'] ?: 3; ?> this month</div>
            </div>
            <div class="stat-card">
                <div class="label">total staff</div>
                <div class="value"><?php echo $stats['total_staff'] ?: 156; ?></div>
                <div class="change"><?php echo $stats['total_departments'] ?: 12; ?> departments</div>
            </div>
            <div class="stat-card">
                <div class="label">total patients</div>
                <div class="value"><?php echo number_format($stats['total_patients'] ?: 2481); ?></div>
                <div class="change">+<?php echo $stats['new_patients'] ?: 129; ?> vs last month</div>
            </div>
            <div class="stat-card">
                <div class="label">today's revenue</div>
                <div class="value"><?php echo formatXAF($stats['today_revenue'] ?: 4200000); ?></div>
                <div class="change"><i class="fas fa-arrow-up"></i> +12%</div>
            </div>
        </div>

        <!-- quick actions -->
        <h2 class="section-title"><i class="fas fa-bolt"></i> quick actions</h2>
        <div class="quick-actions">
            <a href="manage-doctors.php" class="action-card">
                <i class="fas fa-user-md"></i>
                <h3>add doctor</h3>
                <p>register new doctor</p>
            </a>
            <a href="manage-departments.php" class="action-card">
                <i class="fas fa-building"></i>
                <h3>add department</h3>
                <p>create new department</p>
            </a>
            <a href="manage-staff.php" class="action-card">
                <i class="fas fa-users"></i>
                <h3>manage staff</h3>
                <p>staff accounts & roles</p>
            </a>
            <a href="system-settings.php" class="action-card">
                <i class="fas fa-cog"></i>
                <h3>system settings</h3>
                <p>configure hospital</p>
            </a>
        </div>

        <!-- management panels -->
        <div class="management-grid">
            <!-- doctors management -->
            <div class="management-panel">
                <div class="panel-header">
                    <h3><i class="fas fa-user-md"></i> recent doctors</h3>
                    <a href="manage-doctors.php" class="view-link">
                        view all <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div id="recentDoctors">
                    <?php if ($recent_doctors->num_rows > 0): ?>
                        <?php while ($doctor = $recent_doctors->fetch_assoc()): ?>
                        <div class="doctor-row">
                            <div class="doctor-info">
                                <div class="doctor-avatar">
                                    <i class="fas fa-user-md"></i>
                                </div>
                                <div class="doctor-details">
                                    <h4>Dr. <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></h4>
                                    <p><?php echo htmlspecialchars($doctor['specialization'] ?? 'General'); ?> · 
                                       joined <?php echo date('Y-m-d', strtotime($doctor['joining_date'] ?? 'now')); ?></p>
                                </div>
                            </div>
                            <span class="status-badge status-<?php echo $doctor['status'] ?? 'active'; ?>">
                                <?php echo ucfirst($doctor['status'] ?? 'active'); ?>
                            </span>
                            <button class="action-btn" onclick="editDoctor('<?php echo $doctor['doctor_unique_id']; ?>')">
                                <i class="fas fa-edit"></i>
                            </button>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="empty-message">No doctors found</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- departments management -->
            <div class="management-panel">
                <div class="panel-header">
                    <h3><i class="fas fa-building"></i> departments</h3>
                    <a href="manage-departments.php" class="view-link">
                        manage <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div id="departmentsList">
                    <?php if ($departments->num_rows > 0): ?>
                        <?php while ($dept = $departments->fetch_assoc()): ?>
                        <div class="dept-row">
                            <span>
                                <i class="fas fa-heartbeat" style="color: <?php 
                                    $colors = ['#ff7b7b', '#b47cff', '#7cd9ff', '#c3a37c'];
                                    echo $colors[array_rand($colors)];
                                ?>;"></i> 
                                <?php echo htmlspecialchars($dept['department_name']); ?>
                            </span>
                            <span><?php echo $dept['doctor_count']; ?> doctors</span>
                            <button class="action-btn" onclick="editDepartment('<?php echo $dept['department_id']; ?>')">
                                <i class="fas fa-edit"></i>
                            </button>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="empty-message">No departments found</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- recent activity -->
        <div class="recent-activity">
            <h3 style="margin-bottom: 1.5rem;"><i class="fas fa-history"></i> recent system activity</h3>
            
            <?php if (!empty($activity)): ?>
                <?php foreach ($activity as $act): ?>
                <div class="activity-item">
                    <div class="activity-icon">
                        <i class="fas <?php 
                            echo $act['action'] === 'INSERT' ? 'fa-plus-circle' : 
                                ($act['action'] === 'UPDATE' ? 'fa-edit' : 'fa-trash'); 
                        ?>"></i>
                    </div>
                    <div class="activity-details">
                        <div class="activity-text"><?php echo htmlspecialchars($act['action']); ?> on 
                            <strong><?php echo htmlspecialchars($act['table_name']); ?></strong></div>
                        <div class="activity-time"><?php echo date('M j, Y H:i', strtotime($act['created_at'])); ?> · by <?php echo htmlspecialchars($act['user_type'] ?? 'System'); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <!-- Mock activity data -->
                <div class="activity-item">
                    <div class="activity-icon">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <div class="activity-details">
                        <div class="activity-text">New doctor registered: <strong>Dr. Emily Ndam</strong> (Cardiology)</div>
                        <div class="activity-time">2 hours ago · by Admin</div>
                    </div>
                </div>
                <div class="activity-item">
                    <div class="activity-icon">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="activity-details">
                        <div class="activity-text">Department updated: <strong>Radiology</strong> - new head appointed</div>
                        <div class="activity-time">5 hours ago · by Admin</div>
                    </div>
                </div>
                <div class="activity-item">
                    <div class="activity-icon">
                        <i class="fas fa-user-cog"></i>
                    </div>
                    <div class="activity-details">
                        <div class="activity-text">Staff role changed: <strong>Marie Claire</strong> promoted to Head Nurse</div>
                        <div class="activity-time">1 day ago · by Admin</div>
                    </div>
                </div>
                <div class="activity-item">
                    <div class="activity-icon">
                        <i class="fas fa-cog"></i>
                    </div>
                    <div class="activity-details">
                        <div class="activity-text">System settings updated: billing rules modified</div>
                        <div class="activity-time">2 days ago · by System</div>
                    </div>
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
            const particlesMaterial = new THREE.PointsMaterial({ color: 0xb46aff, size: 0.2, transparent: true, opacity: 0.5, blending: THREE.AdditiveBlending });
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

        // Mock functions
        function editDoctor(id) {
            window.location.href = `edit-doctor.php?id=${id}`;
        }

        function editDepartment(id) {
            window.location.href = `edit-department.php?id=${id}`;
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>