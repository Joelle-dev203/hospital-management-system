<?php
// manage-departments.php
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

// Get admin information for header
$admin_query = "SELECT * FROM admins WHERE admin_id = ?";
$stmt = $conn->prepare($admin_query);
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin_result = $stmt->get_result();
$admin = $admin_result->fetch_assoc();

// Handle Add Department Form Submission
$message = '';
$message_type = '';

if (isset($_POST['add_department'])) {
    $dept_name = mysqli_real_escape_string($conn, $_POST['dept_name']);
    $dept_code = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $dept_name), 0, 4)) . rand(10, 99);
    $head_of_department = !empty($_POST['head_of_department']) ? intval($_POST['head_of_department']) : null;
    $location = mysqli_real_escape_string($conn, $_POST['location']);
    $extension = mysqli_real_escape_string($conn, $_POST['extension']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    
    $sql = "INSERT INTO departments (
        department_name, department_code, head_of_department, 
        location, extension, description, status
    ) VALUES (?, ?, ?, ?, ?, ?, 'active')";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "ssisss",
        $dept_name,
        $dept_code,
        $head_of_department,
        $location,
        $extension,
        $description
    );
    
    if ($stmt->execute()) {
        $message = "Department added successfully!";
        $message_type = "success";
    } else {
        $message = "Error adding department: " . $conn->error;
        $message_type = "error";
    }
}

// Handle Update Department
if (isset($_POST['update_department'])) {
    $dept_id = intval($_POST['dept_id']);
    $dept_name = mysqli_real_escape_string($conn, $_POST['dept_name']);
    $head_of_department = !empty($_POST['head_of_department']) ? intval($_POST['head_of_department']) : null;
    $location = mysqli_real_escape_string($conn, $_POST['location']);
    $extension = mysqli_real_escape_string($conn, $_POST['extension']);
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    
    $sql = "UPDATE departments SET 
            department_name = ?, head_of_department = ?, 
            location = ?, extension = ?, status = ?
            WHERE department_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sissi", $dept_name, $head_of_department, $location, $extension, $status, $dept_id);
    
    if ($stmt->execute()) {
        $message = "Department updated successfully!";
        $message_type = "success";
    } else {
        $message = "Error updating department: " . $conn->error;
        $message_type = "error";
    }
}

// Handle Delete Department (soft delete - set inactive)
if (isset($_POST['delete_department'])) {
    $dept_id = intval($_POST['dept_id']);
    
    $sql = "UPDATE departments SET status = 'inactive' WHERE department_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $dept_id);
    
    if ($stmt->execute()) {
        $message = "Department deactivated successfully!";
        $message_type = "success";
    } else {
        $message = "Error deactivating department: " . $conn->error;
        $message_type = "error";
    }
}

// Get all departments with doctor counts and head names
$depts_query = "
    SELECT 
        d.*,
        CONCAT(doc.first_name, ' ', doc.last_name) as head_name,
        COUNT(DISTINCT doc2.doctor_id) as doctor_count,
        COUNT(DISTINCT s.staff_id) as staff_count
    FROM departments d
    LEFT JOIN doctors doc ON d.head_of_department = doc.doctor_id
    LEFT JOIN doctors doc2 ON d.department_id = doc2.department_id
    LEFT JOIN staff s ON d.department_id = s.department_id
    GROUP BY d.department_id
    ORDER BY d.department_name
";
$departments = $conn->query($depts_query);

// Get doctors for dropdown (potential department heads)
$doctors_query = "SELECT doctor_id, first_name, last_name, specialization FROM doctors WHERE status = 'active' ORDER BY first_name";
$doctors = $conn->query($doctors_query);

// Calculate stats
$stats = [
    'total' => 0,
    'active' => 0,
    'total_doctors' => 0,
    'dept_heads' => 0
];

$depts_data = [];
while ($row = $departments->fetch_assoc()) {
    $depts_data[] = $row;
    $stats['total']++;
    if ($row['status'] === 'active') $stats['active']++;
    if ($row['head_of_department']) $stats['dept_heads']++;
}
$stats['total_doctors'] = $conn->query("SELECT COUNT(*) as total FROM doctors")->fetch_assoc()['total'];

// Reset pointer for display loop
$departments = $conn->query($depts_query);

$conn->close();

// Icon mapping
function getDeptIcon($name) {
    $icons = [
        'cardio' => 'fa-heartbeat',
        'heart' => 'fa-heartbeat',
        'neuro' => 'fa-brain',
        'brain' => 'fa-brain',
        'pedia' => 'fa-baby',
        'baby' => 'fa-baby',
        'ortho' => 'fa-bone',
        'bone' => 'fa-bone',
        'radio' => 'fa-x-ray',
        'x-ray' => 'fa-x-ray',
        'emergency' => 'fa-ambulance',
        'derma' => 'fa-allergies',
        'eye' => 'fa-eye',
        'ophtha' => 'fa-eye',
        'general' => 'fa-hospital'
    ];
    
    $name_lower = strtolower($name);
    foreach ($icons as $key => $icon) {
        if (strpos($name_lower, $key) !== false) {
            return $icon;
        }
    }
    return 'fa-building';
}

// Color mapping
function getDeptColor($name) {
    $colors = [
        'cardio' => '#ff7b7b',
        'heart' => '#ff7b7b',
        'neuro' => '#b47cff',
        'brain' => '#b47cff',
        'pedia' => '#7cd9ff',
        'baby' => '#7cd9ff',
        'ortho' => '#c3a37c',
        'bone' => '#c3a37c',
        'radio' => '#8a9fd1',
        'emergency' => '#ff6b6b',
        'derma' => '#ffb34d',
        'eye' => '#4db4ff',
        'ophtha' => '#4db4ff'
    ];
    
    $name_lower = strtolower($name);
    foreach ($colors as $key => $color) {
        if (strpos($name_lower, $key) !== false) {
            return $color;
        }
    }
    return '#b46aff';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · manage departments</title>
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
            background: linear-gradient(145deg, #ffffff, #e0b0ff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .btn-primary {
            background: linear-gradient(145deg, #8f4acf, #6a2b9e);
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
            background: linear-gradient(145deg, #a45ae8, #7e3ab0);
            transform: scale(1.02);
        }

        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: rgba(20, 30, 50, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            border-left: 4px solid #b46aff;
        }

        .stat-card .label {
            color: #9aafd4;
            font-size: 0.9rem;
            text-transform: uppercase;
        }

        .stat-card .value {
            font-size: 2rem;
            font-weight: 600;
            margin-top: 0.5rem;
        }

        .departments-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .dept-card {
            background: rgba(15, 25, 45, 0.6);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
            transition: 0.2s;
            position: relative;
            overflow: hidden;
        }

        .dept-card:hover {
            border-color: #b46aff;
            transform: translateY(-2px);
        }

        .dept-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: #b46aff;
        }

        .dept-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .dept-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: rgba(180, 106, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: #b46aff;
        }

        .dept-status {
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

        .dept-name {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .dept-head {
            color: #9aafd4;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .dept-stats {
            display: flex;
            gap: 2rem;
            margin: 1.5rem 0;
            padding: 1rem 0;
            border-top: 1px solid #2a3650;
            border-bottom: 1px solid #2a3650;
        }

        .dept-stat {
            text-align: center;
        }

        .dept-stat .number {
            font-size: 1.3rem;
            font-weight: 600;
            color: #b46aff;
        }

        .dept-stat .label {
            color: #8a9fd1;
            font-size: 0.8rem;
        }

        .dept-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1.5rem;
        }

        .dept-location {
            color: #8a9fd1;
            font-size: 0.9rem;
        }

        .dept-actions {
            display: flex;
            gap: 0.5rem;
        }

        .action-btn {
            background: transparent;
            border: 1px solid #3f5590;
            color: #c5d5ff;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .action-btn:hover {
            border-color: #b46aff;
            color: white;
        }

        .action-btn.delete:hover {
            border-color: #ff6b6b;
            color: #ff6b6b;
        }

        .add-dept-card {
            background: rgba(15, 25, 45, 0.3);
            border: 2px dashed #3f5590;
            border-radius: 40px;
            padding: 2rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: 0.2s;
            min-height: 300px;
        }

        .add-dept-card:hover {
            border-color: #b46aff;
            background: rgba(180, 106, 255, 0.05);
        }

        .add-dept-card i {
            font-size: 3rem;
            color: #b46aff;
            margin-bottom: 1rem;
        }

        .add-dept-card h3 {
            font-size: 1.3rem;
            margin-bottom: 0.5rem;
        }

        .add-dept-card p {
            color: #9aafd4;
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

        /* modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: #1a2542;
            border-radius: 50px;
            padding: 3rem;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal h2 {
            margin-bottom: 2rem;
            color: #d3e5ff;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            color: #9aafd4;
            margin-bottom: 0.5rem;
        }

        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            background: #0b0f1c;
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 1rem 1.5rem;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }

        .form-group textarea {
            border-radius: 30px;
            resize: vertical;
            min-height: 100px;
        }

        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: #b46aff;
        }

        .modal-actions {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        .btn-secondary {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            flex: 1;
        }

        .btn-secondary:hover {
            border-color: #b46aff;
            color: white;
        }

        @media (max-width: 700px) {
            .departments-grid { grid-template-columns: 1fr; }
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
                    <span><?php echo htmlspecialchars($admin['full_name'] ?? 'Admin'); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <a href="admin-dashboard.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header">
            <h1>manage departments</h1>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- stats cards -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="label">total departments</div>
                <div class="value"><?php echo $stats['total']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">total doctors</div>
                <div class="value"><?php echo $stats['total_doctors']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">active departments</div>
                <div class="value"><?php echo $stats['active']; ?></div>
            </div>
            <div class="stat-card">
                <div class="label">dept heads</div>
                <div class="value"><?php echo $stats['dept_heads']; ?></div>
            </div>
        </div>

        <!-- departments grid -->
        <div class="departments-grid">
            <?php foreach ($depts_data as $dept): 
                $icon = getDeptIcon($dept['department_name']);
                $color = getDeptColor($dept['department_name']);
                $head_name = $dept['head_name'] ?? 'Not assigned';
                $status_class = $dept['status'] === 'active' ? 'status-active' : 'status-inactive';
            ?>
            <div class="dept-card">
                <div class="dept-header">
                    <div class="dept-icon" style="color: <?php echo $color; ?>; background: <?php echo $color; ?>20;">
                        <i class="fas <?php echo $icon; ?>"></i>
                    </div>
                    <span class="dept-status <?php echo $status_class; ?>"><?php echo ucfirst($dept['status']); ?></span>
                </div>
                <div class="dept-name"><?php echo htmlspecialchars($dept['department_name']); ?></div>
                <div class="dept-head">
                    <i class="fas fa-user-md"></i> <?php echo htmlspecialchars($head_name); ?>
                </div>
                <div class="dept-stats">
                    <div class="dept-stat">
                        <div class="number"><?php echo $dept['doctor_count'] ?? 0; ?></div>
                        <div class="label">doctors</div>
                    </div>
                    <div class="dept-stat">
                        <div class="number"><?php echo $dept['staff_count'] ?? 0; ?></div>
                        <div class="label">staff</div>
                    </div>
                    <div class="dept-stat">
                        <div class="number"><?php echo $dept['total_beds'] ?? 0; ?></div>
                        <div class="label">beds</div>
                    </div>
                </div>
                <div class="dept-footer">
                    <div class="dept-location">
                        <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($dept['location'] ?? 'Not set'); ?>
                        <?php if ($dept['extension']): ?>
                        <br><small>ext. <?php echo htmlspecialchars($dept['extension']); ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="dept-actions">
                        <button class="action-btn" onclick="editDepartment(<?php echo $dept['department_id']; ?>)"><i class="fas fa-edit"></i></button>
                        <button class="action-btn" onclick="viewDepartment(<?php echo $dept['department_id']; ?>)"><i class="fas fa-eye"></i></button>
                        <?php if ($dept['status'] === 'active'): ?>
                        <button class="action-btn delete" onclick="deleteDepartment(<?php echo $dept['department_id']; ?>)"><i class="fas fa-trash"></i></button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Add "Add Department" card -->
            <div class="add-dept-card" onclick="openAddModal()">
                <i class="fas fa-plus-circle"></i>
                <h3>add new department</h3>
                <p>create a new hospital department</p>
            </div>
        </div>

        <!-- add department modal -->
        <div id="addDeptModal" class="modal">
            <div class="modal-content">
                <h2><i class="fas fa-plus-circle"></i> add new department</h2>
                <form method="POST" action="">
                    <div class="form-group">
                        <label>department name</label>
                        <input type="text" name="dept_name" required placeholder="e.g., Cardiology">
                    </div>
                    <div class="form-group">
                        <label>department head</label>
                        <select name="head_of_department">
                            <option value="">select head of department (optional)</option>
                            <?php 
                            if ($doctors) {
                                $doctors->data_seek(0);
                                while ($doc = $doctors->fetch_assoc()): 
                            ?>
                            <option value="<?php echo $doc['doctor_id']; ?>">
                                Dr. <?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?> (<?php echo htmlspecialchars($doc['specialization']); ?>)
                            </option>
                            <?php 
                                endwhile;
                            } 
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>location</label>
                        <input type="text" name="location" required placeholder="e.g., 3rd Floor, West Wing">
                    </div>
                    <div class="form-group">
                        <label>extension</label>
                        <input type="text" name="extension" placeholder="e.g., 1234">
                    </div>
                    <div class="form-group">
                        <label>description</label>
                        <textarea name="description" placeholder="department description..."></textarea>
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" onclick="closeModal()">cancel</button>
                        <button type="submit" name="add_department" class="btn-primary" style="flex:1;">save department</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- edit department modal -->
        <div id="editDeptModal" class="modal">
            <div class="modal-content">
                <h2><i class="fas fa-edit"></i> edit department</h2>
                <form method="POST" action="" id="editDeptForm">
                    <input type="hidden" name="dept_id" id="editDeptId">
                    <div class="form-group">
                        <label>department name</label>
                        <input type="text" name="dept_name" id="editDeptName" required>
                    </div>
                    <div class="form-group">
                        <label>department head</label>
                        <select name="head_of_department" id="editDeptHead">
                            <option value="">select head of department (optional)</option>
                            <?php 
                            if ($doctors) {
                                $doctors->data_seek(0);
                                while ($doc = $doctors->fetch_assoc()): 
                            ?>
                            <option value="<?php echo $doc['doctor_id']; ?>">
                                Dr. <?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?>
                            </option>
                            <?php 
                                endwhile;
                            } 
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>location</label>
                        <input type="text" name="location" id="editDeptLocation" required>
                    </div>
                    <div class="form-group">
                        <label>extension</label>
                        <input type="text" name="extension" id="editDeptExtension">
                    </div>
                    <div class="form-group">
                        <label>status</label>
                        <select name="status" id="editDeptStatus">
                            <option value="active">active</option>
                            <option value="inactive">inactive</option>
                        </select>
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" onclick="closeEditModal()">cancel</button>
                        <button type="submit" name="update_department" class="btn-primary" style="flex:1;">update department</button>
                    </div>
                </form>
            </div>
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

        // Modal functions
        function openAddModal() {
            document.getElementById('addDeptModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('addDeptModal').style.display = 'none';
        }

        function closeEditModal() {
            document.getElementById('editDeptModal').style.display = 'none';
        }

        // Edit department - populate form with data
        function editDepartment(id) {
            // You can either reload the page with GET parameter or use AJAX
            // For simplicity, we'll redirect to edit page
            window.location.href = `edit-department.php?id=${id}`;
        }

        function viewDepartment(id) {
            window.location.href = `department-profile.php?id=${id}`;
        }

        function deleteDepartment(id) {
            if (confirm('Are you sure you want to deactivate this department?')) {
                // Create a form and submit it
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '';
                
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'delete_department';
                input.value = '1';
                
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = 'dept_id';
                idInput.value = id;
                
                form.appendChild(input);
                form.appendChild(idInput);
                document.body.appendChild(form);
                form.submit();
            }
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>