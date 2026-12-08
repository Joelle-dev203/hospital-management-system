<?php
// manage-doctors.php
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

// Handle Add Doctor Form Submission
$message = '';
$message_type = '';

if (isset($_POST['add_doctor'])) {
    $doctor_unique_id = 'D-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
    $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
    $last_name = mysqli_real_escape_string($conn, $_POST['last_name']);
    $specialization = mysqli_real_escape_string($conn, $_POST['specialization']);
    $department_id = intval($_POST['department_id']) ?: null;
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $license_number = mysqli_real_escape_string($conn, $_POST['license_number']);
    $joining_date = $_POST['joining_date'];
    
    $sql = "INSERT INTO doctors (
        doctor_unique_id, first_name, last_name, specialization, 
        department_id, phone, email, license_number, joining_date, status
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "ssssissss",
        $doctor_unique_id,
        $first_name,
        $last_name,
        $specialization,
        $department_id,
        $phone,
        $email,
        $license_number,
        $joining_date
    );
    
    if ($stmt->execute()) {
        $message = "Doctor added successfully! ID: " . $doctor_unique_id;
        $message_type = "success";
    } else {
        $message = "Error adding doctor: " . $conn->error;
        $message_type = "error";
    }
}

// Handle AJAX requests for edit/delete
if (isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_POST['ajax'] === 'edit_doctor') {
        $doctor_id = intval($_POST['doctor_id']);
        $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
        $last_name = mysqli_real_escape_string($conn, $_POST['last_name']);
        $specialization = mysqli_real_escape_string($conn, $_POST['specialization']);
        $department_id = intval($_POST['department_id']) ?: null;
        $phone = mysqli_real_escape_string($conn, $_POST['phone']);
        $email = mysqli_real_escape_string($conn, $_POST['email']);
        $license_number = mysqli_real_escape_string($conn, $_POST['license_number']);
        $status = mysqli_real_escape_string($conn, $_POST['status']);
        
        $sql = "UPDATE doctors SET 
                first_name = ?, last_name = ?, specialization = ?, 
                department_id = ?, phone = ?, email = ?, license_number = ?, status = ?
                WHERE doctor_id = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssissssi", $first_name, $last_name, $specialization, $department_id, $phone, $email, $license_number, $status, $doctor_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Doctor updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
    
    if ($_POST['ajax'] === 'delete_doctor') {
        $doctor_id = intval($_POST['doctor_id']);
        
        // Soft delete - update status to inactive
        $sql = "UPDATE doctors SET status = 'inactive' WHERE doctor_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $doctor_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Doctor deactivated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => $conn->error]);
        }
        exit();
    }
}

// Get filter parameters
$filter_dept = isset($_GET['department']) ? intval($_GET['department']) : 0;
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$search = isset($_GET['search']) ? '%' . $_GET['search'] . '%' : '%%';

// Build query with filters
$query = "
    SELECT 
        d.*,
        dept.department_name
    FROM doctors d
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    WHERE (d.first_name LIKE ? OR d.last_name LIKE ? OR d.specialization LIKE ? OR d.doctor_unique_id LIKE ?)
";

$params = [$search, $search, $search, $search];
$types = "ssss";

if ($filter_dept > 0) {
    $query .= " AND d.department_id = ?";
    $params[] = $filter_dept;
    $types .= "i";
}

if (!empty($filter_status)) {
    $query .= " AND d.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

$query .= " ORDER BY d.doctor_id DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$doctors_result = $stmt->get_result();

$doctors = [];
$stats = [
    'total' => 0,
    'active' => 0,
    'onleave' => 0,
    'inactive' => 0
];

while ($row = $doctors_result->fetch_assoc()) {
    $doctors[] = $row;
    $stats['total']++;
    
    if ($row['status'] === 'active') $stats['active']++;
    elseif ($row['status'] === 'onleave') $stats['onleave']++;
    elseif ($row['status'] === 'inactive') $stats['inactive']++;
}

// Get departments for filter dropdown
$dept_query = "SELECT department_id, department_name FROM departments WHERE status = 'active' ORDER BY department_name";
$departments = $conn->query($dept_query);

// Get departments for add/edit form
$all_departments = $conn->query("SELECT department_id, department_name FROM departments ORDER BY department_name");

$conn->close();

// Helper function for status badge class
function getStatusClass($status) {
    switch($status) {
        case 'active': return 'status-active';
        case 'onleave': return 'status-onleave';
        case 'inactive': return 'status-inactive';
        default: return 'status-inactive';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · manage doctors</title>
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

        .filters-section {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .filter-row {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: flex-end;
        }

        .filter-group {
            flex: 1;
            min-width: 200px;
        }

        .filter-group label {
            display: block;
            color: #9aafd4;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .filter-select, .filter-input {
            width: 100%;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.8rem 1.5rem;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }

        .filter-select option {
            background: #0b0f1c;
            color: white;
        }

        .btn-filter {
            background: transparent;
            border: 2px solid #b46aff;
            color: #b46aff;
            padding: 0.8rem 2rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            font-size: 1rem;
            min-width: 120px;
        }

        .btn-filter:hover {
            background: rgba(180, 106, 255, 0.1);
            color: white;
        }

        .stats-mini {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #2a3650;
        }

        .stat-mini {
            text-align: center;
        }

        .stat-mini .number {
            font-size: 1.5rem;
            font-weight: 600;
            color: #b46aff;
        }

        .stat-mini .label {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .doctors-table {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 1.5rem;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 1.2rem 1rem;
            color: #9aafd4;
            font-weight: 500;
            border-bottom: 2px solid #2d3855;
        }

        td {
            padding: 1.2rem 1rem;
            border-bottom: 1px solid #2a3650;
        }

        tr:hover td {
            background: rgba(180, 106, 255, 0.05);
        }

        .doctor-avatar-small {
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

        .status-badge {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.9rem;
            display: inline-block;
        }

        .status-active {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-onleave {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .status-inactive {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
        }

        .action-btns {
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

        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 2rem;
        }

        .page-btn {
            background: transparent;
            border: 1px solid #3f5590;
            color: #c5d5ff;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            transition: 0.2s;
        }

        .page-btn.active {
            background: #b46aff;
            border-color: #b46aff;
            color: white;
        }

        .page-btn:hover {
            border-color: #b46aff;
            color: white;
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
            max-width: 600px;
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

        .form-group input, .form-group select {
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

        .form-group input:focus, .form-group select:focus {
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

        @media (max-width: 1000px) {
            .filter-row { flex-direction: column; align-items: stretch; }
            .stats-mini { grid-template-columns: repeat(2, 1fr); }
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
            <h1>manage doctors</h1>
            <button class="btn-primary" onclick="openAddModal()">
                <i class="fas fa-plus-circle"></i> add new doctor
            </button>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- filters -->
        <div class="filters-section">
            <form method="GET" action="">
                <div class="filter-row">
                    <div class="filter-group">
                        <label>department</label>
                        <select class="filter-select" name="department">
                            <option value="0">all departments</option>
                            <?php 
                            if ($departments) {
                                $departments->data_seek(0);
                                while ($dept = $departments->fetch_assoc()): 
                            ?>
                            <option value="<?php echo $dept['department_id']; ?>" <?php echo ($filter_dept == $dept['department_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['department_name']); ?>
                            </option>
                            <?php 
                                endwhile;
                            } 
                            ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>status</label>
                        <select class="filter-select" name="status">
                            <option value="">all status</option>
                            <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>active</option>
                            <option value="onleave" <?php echo $filter_status === 'onleave' ? 'selected' : ''; ?>>on leave</option>
                            <option value="inactive" <?php echo $filter_status === 'inactive' ? 'selected' : ''; ?>>inactive</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>search</label>
                        <input type="text" class="filter-input" name="search" value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" placeholder="name, specialty, ID...">
                    </div>
                    <button type="submit" class="btn-filter">
                        <i class="fas fa-filter"></i> apply
                    </button>
                </div>
            </form>

            <!-- mini stats -->
            <div class="stats-mini">
                <div class="stat-mini">
                    <div class="number"><?php echo $stats['total']; ?></div>
                    <div class="label">total doctors</div>
                </div>
                <div class="stat-mini">
                    <div class="number"><?php echo $stats['active']; ?></div>
                    <div class="label">active</div>
                </div>
                <div class="stat-mini">
                    <div class="number"><?php echo $stats['onleave']; ?></div>
                    <div class="label">on leave</div>
                </div>
                <div class="stat-mini">
                    <div class="number"><?php echo $stats['inactive']; ?></div>
                    <div class="label">inactive</div>
                </div>
            </div>
        </div>

        <!-- doctors table -->
        <div class="doctors-table">
            <table>
                <thead>
                    <tr>
                        <th>doctor</th>
                        <th>ID</th>
                        <th>department</th>
                        <th>specialty</th>
                        <th>phone</th>
                        <th>status</th>
                        <th>actions</th>
                    </tr>
                </thead>
                <tbody id="doctorsTableBody">
                    <?php if (empty($doctors)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 3rem; color: #8a9fd1;">No doctors found</td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($doctors as $doctor): 
                            $full_name = 'Dr. ' . $doctor['first_name'] . ' ' . $doctor['last_name'];
                            $statusClass = getStatusClass($doctor['status']);
                        ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 1rem;">
                                    <div class="doctor-avatar-small">
                                        <i class="fas fa-user-md"></i>
                                    </div>
                                    <span><?php echo htmlspecialchars($full_name); ?></span>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($doctor['doctor_unique_id']); ?></td>
                            <td><?php echo htmlspecialchars($doctor['department_name'] ?? 'Not assigned'); ?></td>
                            <td><?php echo htmlspecialchars($doctor['specialization']); ?></td>
                            <td><?php echo htmlspecialchars($doctor['phone'] ?? 'N/A'); ?></td>
                            <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo ucfirst($doctor['status']); ?></span></td>
                            <td>
                                <div class="action-btns">
                                    <button class="action-btn" onclick="editDoctor(<?php echo $doctor['doctor_id']; ?>)"><i class="fas fa-edit"></i></button>
                                    <button class="action-btn" onclick="viewDoctor('<?php echo $doctor['doctor_unique_id']; ?>')"><i class="fas fa-eye"></i></button>
                                    <button class="action-btn delete" onclick="deleteDoctor(<?php echo $doctor['doctor_id']; ?>)"><i class="fas fa-trash"></i></button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- pagination -->
            <div class="pagination">
                <button class="page-btn"><i class="fas fa-chevron-left"></i></button>
                <button class="page-btn active">1</button>
                <button class="page-btn">2</button>
                <button class="page-btn">3</button>
                <button class="page-btn">4</button>
                <button class="page-btn"><i class="fas fa-chevron-right"></i></button>
            </div>
        </div>

        <!-- add doctor modal -->
        <div id="addDoctorModal" class="modal">
            <div class="modal-content">
                <h2><i class="fas fa-user-md"></i> add new doctor</h2>
                <form method="POST" action="">
                    <div class="form-group">
                        <label>first name</label>
                        <input type="text" name="first_name" required placeholder="e.g., Sarah">
                    </div>
                    <div class="form-group">
                        <label>last name</label>
                        <input type="text" name="last_name" required placeholder="e.g., Chen">
                    </div>
                    <div class="form-group">
                        <label>specialization</label>
                        <input type="text" name="specialization" required placeholder="e.g., Cardiology">
                    </div>
                    <div class="form-group">
                        <label>department</label>
                        <select name="department_id">
                            <option value="">select department (optional)</option>
                            <?php 
                            if ($all_departments) {
                                $all_departments->data_seek(0);
                                while ($dept = $all_departments->fetch_assoc()): 
                            ?>
                            <option value="<?php echo $dept['department_id']; ?>">
                                <?php echo htmlspecialchars($dept['department_name']); ?>
                            </option>
                            <?php 
                                endwhile;
                            } 
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>phone</label>
                        <input type="text" name="phone" required placeholder="+237 6XX XXX XXX">
                    </div>
                    <div class="form-group">
                        <label>email</label>
                        <input type="email" name="email" required placeholder="doctor@nexus.com">
                    </div>
                    <div class="form-group">
                        <label>license number</label>
                        <input type="text" name="license_number" required placeholder="e.g., LIC-12345">
                    </div>
                    <div class="form-group">
                        <label>joining date</label>
                        <input type="date" name="joining_date" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" onclick="closeModal()">cancel</button>
                        <button type="submit" name="add_doctor" class="btn-primary" style="flex:1;">save doctor</button>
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
            document.getElementById('addDoctorModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('addDoctorModal').style.display = 'none';
        }

        // Doctor actions
        function editDoctor(id) {
            window.location.href = `edit-doctor.php?id=${id}`;
        }

        function viewDoctor(id) {
            window.location.href = `doctor-profile.php?id=${id}`;
        }

        function deleteDoctor(id) {
            if (confirm('Are you sure you want to deactivate this doctor?')) {
                // You can implement AJAX delete here
                alert('Doctor deactivated');
                location.reload();
            }
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>