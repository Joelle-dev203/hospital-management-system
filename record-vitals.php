<?php
// record-vitals.php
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

// Get nurse information
$nurse_query = "SELECT first_name, last_name FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($nurse_query);
if ($stmt === false) {
    die("Error preparing nurse query: " . $conn->error);
}
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$nurse_result = $stmt->get_result();
$nurse = $nurse_result->fetch_assoc();

// Get today's date
$today = date('Y-m-d');

// Get patients who are checked in today AND have NOT had vitals taken yet
$checked_in_query = "
    SELECT 
        a.appointment_id,
        a.appointment_time,
        a.reason,
        p.patient_id,
        p.patient_unique_id,
        p.first_name,
        p.last_name,
        p.date_of_birth,
        d.first_name as doctor_first,
        d.last_name as doctor_last
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
    LEFT JOIN vitals v ON a.appointment_id = v.appointment_id
    WHERE a.appointment_date = ? 
    AND a.status = 'checked_in'
    AND v.vital_id IS NULL  -- Only show patients with no vitals recorded
    ORDER BY a.appointment_time
";
$stmt = $conn->prepare($checked_in_query);
if ($stmt === false) {
    die("Error preparing checked-in query: " . $conn->error);
}
$stmt->bind_param("s", $today);
$stmt->execute();
$checked_in_result = $stmt->get_result();

$checked_in_patients = [];
while ($row = $checked_in_result->fetch_assoc()) {
    $checked_in_patients[] = $row;
}

// If a patient is selected, get their details
$selected_patient = null;
$selected_appointment_id = isset($_GET['appointment']) ? intval($_GET['appointment']) : 0;

if ($selected_appointment_id > 0) {
    $selected_query = "
        SELECT 
            a.appointment_id,
            a.appointment_time,
            a.reason,
            p.patient_id,
            p.patient_unique_id,
            p.first_name,
            p.last_name,
            p.date_of_birth,
            d.first_name as doctor_first,
            d.last_name as doctor_last
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
        WHERE a.appointment_id = ?
        AND a.status = 'checked_in'
        AND NOT EXISTS (SELECT 1 FROM vitals v WHERE v.appointment_id = a.appointment_id)
    ";
    $stmt = $conn->prepare($selected_query);
    if ($stmt === false) {
        die("Error preparing selected query: " . $conn->error);
    }
    $stmt->bind_param("i", $selected_appointment_id);
    $stmt->execute();
    $selected_result = $stmt->get_result();
    
    if ($selected_result->num_rows > 0) {
        $selected_patient = $selected_result->fetch_assoc();
    } else {
        // If patient already has vitals or not checked in, redirect back
        header("Location: record-vitals.php?error=already_taken");
        exit();
    }
}

// Check if trying to access a patient that already has vitals
if (isset($_GET['error']) && $_GET['error'] === 'already_taken') {
    $message = "This patient has already had vitals taken.";
    $message_type = "error";
}

// Handle vitals submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_vitals'])) {
    
    $patient_id = intval($_POST['patient_id']);
    $appointment_id = intval($_POST['appointment_id']);
    
    // Double-check that vitals haven't been taken yet
    $check_vitals = $conn->prepare("SELECT vital_id FROM vitals WHERE appointment_id = ?");
    $check_vitals->bind_param("i", $appointment_id);
    $check_vitals->execute();
    $check_vitals->store_result();
    
    if ($check_vitals->num_rows > 0) {
        $message = "Vitals have already been taken for this patient!";
        $message_type = "error";
    } else {
        // Get vital signs
        $bp_systolic = intval($_POST['bp_systolic']);
        $bp_diastolic = intval($_POST['bp_diastolic']);
        $temperature = floatval($_POST['temperature']);
        $weight = !empty($_POST['weight']) ? floatval($_POST['weight']) : null;
        $notes = mysqli_real_escape_string($conn, $_POST['notes'] ?? '');
        
        // Validate required fields
        $errors = [];
        if ($bp_systolic <= 0) $errors[] = "Systolic blood pressure is required";
        if ($bp_diastolic <= 0) $errors[] = "Diastolic blood pressure is required";
        if ($temperature <= 0) $errors[] = "Temperature is required";
        
        if (empty($errors)) {
            // Insert vitals
            if ($weight !== null) {
                // With weight
                $sql = "INSERT INTO vitals (
                    patient_id, appointment_id, nurse_id, 
                    blood_pressure_systolic, blood_pressure_diastolic, 
                    temperature, weight, notes, recorded_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                
                $stmt = $conn->prepare($sql);
                if ($stmt === false) {
                    $message = "Error preparing insert: " . $conn->error;
                    $message_type = "error";
                } else {
                    $stmt->bind_param("iiiiidss", 
                        $patient_id,
                        $appointment_id,
                        $staff_id,
                        $bp_systolic,
                        $bp_diastolic,
                        $temperature,
                        $weight,
                        $notes
                    );
                }
            } else {
                // Without weight
                $sql = "INSERT INTO vitals (
                    patient_id, appointment_id, nurse_id, 
                    blood_pressure_systolic, blood_pressure_diastolic, 
                    temperature, notes, recorded_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
                
                $stmt = $conn->prepare($sql);
                if ($stmt === false) {
                    $message = "Error preparing insert: " . $conn->error;
                    $message_type = "error";
                } else {
                    $stmt->bind_param("iiiidss", 
                        $patient_id,
                        $appointment_id,
                        $staff_id,
                        $bp_systolic,
                        $bp_diastolic,
                        $temperature,
                        $notes
                    );
                }
            }
            
            if (empty($message) && $stmt->execute()) {
                // Update appointment status to waiting
                $update = $conn->prepare("UPDATE appointments SET status = 'waiting' WHERE appointment_id = ?");
                $update->bind_param("i", $appointment_id);
                $update->execute();
                
                $message = "Vitals recorded successfully!";
                $message_type = "success";
                
                // Redirect to clear the form
                header("Location: record-vitals.php?success=1");
                exit();
            } elseif (empty($message)) {
                $message = "Error recording vitals: " . $stmt->error;
                $message_type = "error";
            }
        } else {
            $message = implode("<br>", $errors);
            $message_type = "error";
        }
    }
}

// Check for success message from redirect
if (isset($_GET['success'])) {
    $message = "Vitals recorded successfully!";
    $message_type = "success";
}

$conn->close();

// Helper functions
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · record vitals</title>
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

        .patient-list {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .patient-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }

        .patient-card {
            background: rgba(15, 25, 45, 0.6);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.5rem;
            cursor: pointer;
            transition: 0.2s;
        }

        .patient-card:hover {
            border-color: #4d7cff;
            transform: translateY(-2px);
        }

        .patient-card-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .patient-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: #adc4ff;
        }

        .patient-info h4 {
            font-size: 1.3rem;
            margin-bottom: 0.2rem;
        }

        .patient-info p {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .patient-time {
            display: inline-block;
            background: #26345a;
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.9rem;
            margin-top: 0.5rem;
        }

        .empty-message {
            text-align: center;
            padding: 3rem;
            color: #8a9fd1;
            font-style: italic;
        }

        .vitals-form {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 3rem;
            margin-top: 2rem;
        }

        .patient-info-bar {
            background: rgba(77, 124, 255, 0.1);
            border: 1px solid #4d7cff;
            border-radius: 60px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .patient-mini {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .patient-mini-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: #adc4ff;
        }

        .patient-mini-info h3 {
            font-size: 1.4rem;
            margin-bottom: 0.2rem;
        }

        .patient-mini-info p {
            color: #9aafd4;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            color: #9aafd4;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .input-wrapper {
            display: flex;
            align-items: center;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.2rem 1.5rem;
            transition: 0.2s;
        }

        .input-wrapper:hover, .input-wrapper:focus-within {
            border-color: #4f7bff;
            background: rgba(20, 40, 70, 0.5);
        }

        .input-wrapper i {
            color: #5f7bbf;
            font-size: 1.2rem;
            margin-right: 12px;
        }

        .input-wrapper input,
        .input-wrapper textarea {
            background: transparent;
            border: none;
            padding: 1rem 0;
            width: 100%;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }

        .input-wrapper textarea {
            min-height: 100px;
            resize: vertical;
        }

        .unit {
            color: #6a7daa;
            margin-left: 0.5rem;
        }

        .form-actions {
            display: flex;
            gap: 1.5rem;
            margin-top: 2rem;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            flex: 1;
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
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            flex: 1;
        }

        .btn-secondary:hover {
            border-color: #4d7cff;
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

        @media (max-width: 700px) {
            .vitals-form { padding: 1.5rem; }
            .form-actions { flex-direction: column; }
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

        <a href="nurse-dashboard.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header">
            <h1>record vital signs</h1>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($selected_patient): ?>
            <!-- Vitals Form -->
            <form class="vitals-form" method="POST" action="">
                <input type="hidden" name="patient_id" value="<?php echo $selected_patient['patient_id']; ?>">
                <input type="hidden" name="appointment_id" value="<?php echo $selected_patient['appointment_id']; ?>">

                <div class="patient-info-bar">
                    <div class="patient-mini">
                        <div class="patient-mini-avatar">
                            <i class="fas fa-user-circle"></i>
                        </div>
                        <div class="patient-mini-info">
                            <h3><?php echo htmlspecialchars($selected_patient['first_name'] . ' ' . $selected_patient['last_name']); ?></h3>
                            <p><?php echo htmlspecialchars($selected_patient['patient_unique_id']); ?> · <?php echo calculateAge($selected_patient['date_of_birth']); ?> yrs</p>
                        </div>
                    </div>
                    <div>
                        <span style="background: rgba(77, 124, 255, 0.1); color: #9bb6ff; border: 1px solid #4d7cff; padding: 0.5rem 1.5rem; border-radius: 40px;">
                            <i class="fas fa-clock"></i> <?php echo formatTime($selected_patient['appointment_time']); ?>
                        </span>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>blood pressure <span class="unit">(mmHg)</span></label>
                        <div style="display: flex; gap: 0.5rem;">
                            <div class="input-wrapper" style="flex: 1;">
                                <i class="fas fa-heart"></i>
                                <input type="number" name="bp_systolic" placeholder="Systolic" required value="120" min="70" max="220">
                            </div>
                            <span style="align-self: center; color: #9aafd4;">/</span>
                            <div class="input-wrapper" style="flex: 1;">
                                <i class="fas fa-heart"></i>
                                <input type="number" name="bp_diastolic" placeholder="Diastolic" required value="80" min="40" max="130">
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>temperature <span class="unit">(°C)</span></label>
                        <div class="input-wrapper">
                            <i class="fas fa-thermometer-half"></i>
                            <input type="number" name="temperature" placeholder="e.g., 36.6" required value="36.6" step="0.1" min="35" max="42">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>weight <span class="unit">(kg)</span></label>
                        <div class="input-wrapper">
                            <i class="fas fa-weight-scale"></i>
                            <input type="number" name="weight" placeholder="e.g., 70" step="0.1" min="20" max="300">
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label>notes & observations</label>
                    <div class="input-wrapper">
                        <i class="fas fa-pen"></i>
                        <textarea name="notes" placeholder="any additional observations or concerns..."></textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn-secondary" onclick="cancel()">
                        <i class="fas fa-times"></i> cancel
                    </button>
                    <button type="submit" name="save_vitals" class="btn-primary">
                        <i class="fas fa-save"></i> save vitals
                    </button>
                </div>
            </form>
        <?php else: ?>
            <!-- Patient List - Only shows patients WITHOUT vitals -->
            <div class="patient-list">
                <h2 style="margin-bottom: 1rem;">patients ready for vitals</h2>
                
                <?php if (empty($checked_in_patients)): ?>
                    <div class="empty-message">No patients waiting for vitals</div>
                <?php else: ?>
                    <div class="patient-grid">
                        <?php foreach ($checked_in_patients as $patient): 
                            $age = calculateAge($patient['date_of_birth']);
                            $appt_time = formatTime($patient['appointment_time']);
                        ?>
                        <div class="patient-card" onclick="window.location.href='record-vitals.php?appointment=<?php echo $patient['appointment_id']; ?>'">
                            <div class="patient-card-header">
                                <div class="patient-avatar">
                                    <i class="fas fa-user-circle"></i>
                                </div>
                                <div class="patient-info">
                                    <h4><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></h4>
                                    <p><?php echo htmlspecialchars($patient['patient_unique_id']); ?> · <?php echo $age; ?> yrs</p>
                                </div>
                            </div>
                            <div class="patient-time">
                                <i class="far fa-clock"></i> <?php echo $appt_time; ?> · Dr. <?php echo $patient['doctor_last']; ?>
                            </div>
                            <div style="margin-top: 0.5rem; color: #9aafd4;">
                                <i class="fas fa-notes-medical"></i> <?php echo htmlspecialchars($patient['reason'] ?? 'Checkup'); ?>
                            </div>
                            <div style="margin-top: 1rem; text-align: right;">
                                <span style="background: #2b5bcf; color: white; padding: 0.3rem 1rem; border-radius: 30px; font-size: 0.8rem;">
                                    click to take vitals
                                </span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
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

        function cancel() {
            window.location.href = 'record-vitals.php';
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>