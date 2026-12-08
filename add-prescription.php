<?php
// add-prescription.php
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
    $doctor_query = "SELECT doctor_id, first_name, last_name FROM doctors WHERE doctor_id = ?";
    $stmt = $conn->prepare($doctor_query);
    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();
    $doctor_result = $stmt->get_result();
    $doctor = $doctor_result->fetch_assoc();
    $doctor_name = 'Dr. ' . $doctor['first_name'] . ' ' . $doctor['last_name'];
} else {
    $doctor_id = $_SESSION['user_id'];
    $doctor_query = "SELECT doctor_id, first_name, last_name FROM doctors WHERE doctor_id = ?";
    $stmt = $conn->prepare($doctor_query);
    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();
    $doctor_result = $stmt->get_result();
    $doctor = $doctor_result->fetch_assoc();
    $doctor_name = 'Dr. ' . $doctor['first_name'] . ' ' . $doctor['last_name'];
}

// Get patient ID from URL
$patient_unique_id = isset($_GET['patient']) ? $_GET['patient'] : '';
$appointment_id = isset($_GET['appointment']) ? intval($_GET['appointment']) : 0;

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

// Get patient's allergies and current medications
$allergies = $patient['allergies'] ?? 'None known';
$current_meds_query = "
    SELECT medication_name, status 
    FROM prescriptions 
    WHERE patient_id = ? AND status = 'active'
    ORDER BY prescribed_date DESC
    LIMIT 5
";
$stmt = $conn->prepare($current_meds_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$current_meds_result = $stmt->get_result();

$current_medications = [];
while ($row = $current_meds_result->fetch_assoc()) {
    $current_medications[] = $row;
}

// Get recent prescriptions for this patient
$recent_query = "
    SELECT 
        p.prescribed_date,
        p.medication_name,
        p.dosage,
        p.frequency,
        p.duration,
        p.refills,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name
    FROM prescriptions p
    JOIN doctors d ON p.doctor_id = d.doctor_id
    WHERE p.patient_id = ?
    ORDER BY p.prescribed_date DESC
    LIMIT 5
";
$stmt = $conn->prepare($recent_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$recent_result = $stmt->get_result();

$recent_prescriptions = [];
while ($row = $recent_result->fetch_assoc()) {
    $recent_prescriptions[] = $row;
}

// Handle prescription submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_prescription'])) {
    
    $medication_name = mysqli_real_escape_string($conn, $_POST['medication_name']);
    $dosage = mysqli_real_escape_string($conn, $_POST['dosage']);
    $frequency = mysqli_real_escape_string($conn, $_POST['frequency']);
    $duration = mysqli_real_escape_string($conn, $_POST['duration']);
    $refills = intval($_POST['refills'] ?? 0);
    $instructions = mysqli_real_escape_string($conn, $_POST['instructions'] ?? '');
    
    // Validate
    $errors = [];
    if (empty($medication_name)) $errors[] = "Medication name is required";
    if (empty($dosage)) $errors[] = "Dosage is required";
    if (empty($frequency)) $errors[] = "Frequency is required";
    if (empty($duration)) $errors[] = "Duration is required";
    
    if (empty($errors)) {
        // Generate unique prescription ID
        $prescription_unique_id = 'RX-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        $prescribed_date = date('Y-m-d');
        
        // Set appointment_id to NULL if not provided
        $appointment_id_val = ($appointment_id > 0) ? $appointment_id : null;
        
        $sql = "INSERT INTO prescriptions (
            prescription_unique_id, patient_id, doctor_id, appointment_id,
            medication_name, dosage, frequency, duration, refills, instructions, 
            prescribed_date, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')";
        
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            $message = "Error preparing insert: " . $conn->error;
            $message_type = "error";
        } else {
            $stmt->bind_param(
                "siiissssiss",
                $prescription_unique_id,
                $patient_id,
                $doctor_id,
                $appointment_id_val,
                $medication_name,
                $dosage,
                $frequency,
                $duration,
                $refills,
                $instructions,
                $prescribed_date
            );
            
            if ($stmt->execute()) {
                $message = "Prescription saved successfully! ID: " . $prescription_unique_id;
                $message_type = "success";
                
                // Refresh recent prescriptions after successful save
                $recent_query = "
                    SELECT 
                        p.prescribed_date,
                        p.medication_name,
                        p.dosage,
                        p.frequency,
                        p.duration,
                        p.refills,
                        CONCAT(d.first_name, ' ', d.last_name) as doctor_name
                    FROM prescriptions p
                    JOIN doctors d ON p.doctor_id = d.doctor_id
                    WHERE p.patient_id = ?
                    ORDER BY p.prescribed_date DESC
                    LIMIT 5
                ";
                $stmt = $conn->prepare($recent_query);
                $stmt->bind_param("i", $patient_id);
                $stmt->execute();
                $recent_result = $stmt->get_result();
                
                $recent_prescriptions = [];
                while ($row = $recent_result->fetch_assoc()) {
                    $recent_prescriptions[] = $row;
                }
            } else {
                $message = "Error saving prescription: " . $stmt->error;
                $message_type = "error";
            }
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "error";
    }
}

$conn->close();

// Helper function to format date
function formatDate($date) {
    return date('M j, Y', strtotime($date));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMART CARE · add prescription</title>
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

        .patient-info-bar {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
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

        .allergy-warning {
            background: rgba(255, 107, 107, 0.1);
            border: 1px solid #ff6b6b;
            border-radius: 40px;
            padding: 0.8rem 1.5rem;
            color: #ffb3b3;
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

        .prescription-form {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 3rem;
            margin-bottom: 2rem;
        }

        .form-section {
            margin-bottom: 3rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #2a3650;
        }

        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .section-title {
            font-size: 1.5rem;
            color: #d3e5ff;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
            color: #4db4ff;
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

        .form-group label i {
            margin-right: 8px;
            color: #4db4ff;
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
            border-color: #4db4ff;
            background: rgba(20, 40, 70, 0.5);
        }

        .input-wrapper input,
        .input-wrapper select,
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

        .input-wrapper select {
            cursor: pointer;
        }

        .input-wrapper select option {
            background: #0b0f1c;
            color: white;
        }

        .input-wrapper textarea {
            min-height: 100px;
            resize: vertical;
        }

        .current-meds {
            background: rgba(20, 30, 50, 0.4);
            border-radius: 30px;
            padding: 1rem;
            margin-bottom: 1rem;
        }

        .med-tag {
            display: inline-block;
            background: rgba(77, 180, 255, 0.1);
            border: 1px solid #4db4ff;
            border-radius: 30px;
            padding: 0.3rem 1rem;
            margin: 0.3rem;
            font-size: 0.9rem;
        }

        .form-actions {
            display: flex;
            gap: 1.5rem;
            margin-top: 3rem;
            flex-wrap: wrap;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b7bcf, #1f5595);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1.2rem 3rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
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
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1.2rem 3rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .btn-secondary:hover {
            border-color: #4db4ff;
            color: white;
        }

        .recent-list {
            background: rgba(20,30,50,0.3);
            border-radius: 30px;
            padding: 1rem;
        }

        .recent-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.8rem;
            border-bottom: 1px solid #2a3650;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .recent-item:last-child {
            border-bottom: none;
        }

        .recent-med {
            font-weight: 600;
            color: #86efac;
        }

        .recent-details {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        @media (max-width: 700px) {
            .prescription-form { padding: 1.5rem; }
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
                <i class="fas fa-stethoscope"></i> DOCTOR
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

        <a href="patient-history.php?patient=<?php echo urlencode($patient_unique_id); ?>" class="back-link">
            <i class="fas fa-chevron-left"></i> back to patient history
        </a>

        <div class="page-header">
            <h1>new prescription</h1>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?>">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
                <?php if ($message_type === 'success'): ?>
                    <br><a href="patient-history.php?patient=<?php echo urlencode($patient_unique_id); ?>" style="color: white; text-decoration: underline;">Return to patient history</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- patient info bar -->
        <div class="patient-info-bar">
            <div class="patient-mini">
                <div class="patient-mini-avatar">
                    <i class="fas fa-user-circle"></i>
                </div>
                <div class="patient-mini-info">
                    <h3><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></h3>
                    <p><?php echo htmlspecialchars($patient['patient_unique_id']); ?> · <?php echo $patient['age']; ?> yrs · <?php echo $patient['gender']; ?></p>
                </div>
            </div>
            <div class="allergy-warning">
                <i class="fas fa-exclamation-triangle"></i> allergies: <?php echo htmlspecialchars($allergies); ?>
            </div>
        </div>

        <!-- current medications warning -->
        <?php if (!empty($current_medications)): ?>
        <div class="current-meds">
            <p style="margin-bottom: 0.5rem;"><i class="fas fa-info-circle" style="color: #4db4ff;"></i> Current active medications:</p>
            <?php foreach ($current_medications as $med): ?>
                <span class="med-tag"><?php echo htmlspecialchars($med['medication_name']); ?></span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- prescription form with all fields -->
        <form class="prescription-form" method="POST" action="">
            <div class="form-section">
                <div class="section-title">
                    <i class="fas fa-prescription"></i>
                    <h2>prescription details</h2>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-pill"></i> medication name *</label>
                        <div class="input-wrapper">
                            <i class="fas fa-capsules"></i>
                            <input type="text" name="medication_name" placeholder="e.g., Amoxicillin, Lisinopril" required value="<?php echo isset($_POST['medication_name']) ? htmlspecialchars($_POST['medication_name']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-syringe"></i> dosage *</label>
                        <div class="input-wrapper">
                            <i class="fas fa-clock"></i>
                            <input type="text" name="dosage" placeholder="e.g., 1 tablet, 10ml, etc." required value="<?php echo isset($_POST['dosage']) ? htmlspecialchars($_POST['dosage']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-clock"></i> frequency *</label>
                        <div class="input-wrapper">
                            <i class="fas fa-hourglass"></i>
                            <select name="frequency" required>
                                <option value="">select frequency</option>
                                <option value="once daily" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'once daily') ? 'selected' : ''; ?>>once daily</option>
                                <option value="twice daily" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'twice daily') ? 'selected' : ''; ?>>twice daily</option>
                                <option value="three times daily" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'three times daily') ? 'selected' : ''; ?>>three times daily</option>
                                <option value="four times daily" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'four times daily') ? 'selected' : ''; ?>>four times daily</option>
                                <option value="every 4 hours" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'every 4 hours') ? 'selected' : ''; ?>>every 4 hours</option>
                                <option value="every 6 hours" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'every 6 hours') ? 'selected' : ''; ?>>every 6 hours</option>
                                <option value="every 8 hours" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'every 8 hours') ? 'selected' : ''; ?>>every 8 hours</option>
                                <option value="at bedtime" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'at bedtime') ? 'selected' : ''; ?>>at bedtime</option>
                                <option value="as needed" <?php echo (isset($_POST['frequency']) && $_POST['frequency'] === 'as needed') ? 'selected' : ''; ?>>as needed</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-hourglass"></i> duration *</label>
                        <div class="input-wrapper">
                            <i class="fas fa-calendar"></i>
                            <input type="text" name="duration" placeholder="e.g., 7 days, 2 weeks, 1 month" required value="<?php echo isset($_POST['duration']) ? htmlspecialchars($_POST['duration']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-redo"></i> refills</label>
                        <div class="input-wrapper">
                            <i class="fas fa-sync"></i>
                            <select name="refills">
                                <option value="0" <?php echo (isset($_POST['refills']) && $_POST['refills'] == 0) ? 'selected' : ''; ?>>0 refills</option>
                                <option value="1" <?php echo (isset($_POST['refills']) && $_POST['refills'] == 1) ? 'selected' : ''; ?>>1 refill</option>
                                <option value="2" <?php echo (isset($_POST['refills']) && $_POST['refills'] == 2) ? 'selected' : ''; ?>>2 refills</option>
                                <option value="3" <?php echo (isset($_POST['refills']) && $_POST['refills'] == 3) ? 'selected' : ''; ?>>3 refills</option>
                                <option value="4" <?php echo (isset($_POST['refills']) && $_POST['refills'] == 4) ? 'selected' : ''; ?>>4 refills</option>
                                <option value="5" <?php echo (isset($_POST['refills']) && $_POST['refills'] == 5) ? 'selected' : ''; ?>>5 refills</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-file-signature"></i> instructions</label>
                    <div class="input-wrapper">
                        <i class="fas fa-pen"></i>
                        <textarea name="instructions" placeholder="e.g., Take with food, avoid alcohol..."><?php echo isset($_POST['instructions']) ? htmlspecialchars($_POST['instructions']) : ''; ?></textarea>
                    </div>
                </div>
            </div>

            <!-- form actions -->
            <div class="form-actions">
                <button type="button" class="btn-secondary" onclick="cancelPrescription()">
                    <i class="fas fa-times"></i> cancel
                </button>
                <button type="submit" name="save_prescription" class="btn-primary">
                    <i class="fas fa-save"></i> save prescription
                </button>
            </div>
        </form>

        <!-- recent prescriptions -->
        <?php if (!empty($recent_prescriptions)): ?>
        <div style="margin-top: 2rem;">
            <h3 style="margin-bottom: 1rem;">recent prescriptions for this patient</h3>
            <div class="recent-list">
                <?php foreach ($recent_prescriptions as $pres): ?>
                <div class="recent-item">
                    <div>
                        <span class="recent-med"><?php echo htmlspecialchars($pres['medication_name']); ?></span>
                        <span class="recent-details"> - <?php echo htmlspecialchars($pres['dosage']); ?></span>
                    </div>
                    <div>
                        <span class="recent-details"><?php echo htmlspecialchars($pres['frequency']); ?> for <?php echo htmlspecialchars($pres['duration']); ?></span>
                        <?php if ($pres['refills'] > 0): ?>
                            <span class="recent-details"> (<?php echo $pres['refills']; ?> refills)</span>
                        <?php endif; ?>
                    </div>
                    <div class="recent-details">
                        <?php echo formatDate($pres['prescribed_date']); ?> · <?php echo htmlspecialchars($pres['doctor_name']); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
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

        function cancelPrescription() {
            if (confirm('Discard this prescription?')) {
                window.location.href = 'patient-history.php?patient=<?php echo urlencode($patient_unique_id); ?>';
            }
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>