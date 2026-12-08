<?php
// book-appointment.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if patient is logged in
if (!isset($_SESSION['patient_id'])) {
    header("Location: patient-login.php");
    exit();
}

$conn = getConnection();
$patient_id = $_SESSION['patient_id'];
$success = '';
$error = '';

// Get patient info for display
$patient_query = "SELECT first_name, last_name, patient_unique_id FROM patients WHERE patient_id = ?";
$stmt = $conn->prepare($patient_query);
if ($stmt === false) {
    die("Error preparing patient query: " . $conn->error);
}
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$patient_result = $stmt->get_result();
$patient = $patient_result->fetch_assoc();

// Get all active departments for dropdown
$dept_query = "SELECT department_id, department_name FROM departments WHERE status = 'active' ORDER BY department_name";
$dept_result = $conn->query($dept_query);

// Handle appointment booking
if (isset($_POST['book_appointment'])) {
    $department_id = intval($_POST['department_id']);
    $appointment_date = $_POST['appointment_date'];
    $appointment_time = $_POST['appointment_time'];
    $reason = mysqli_real_escape_string($conn, $_POST['reason']);
    
    // Validate date (cannot be in past)
    $today = date('Y-m-d');
    if ($appointment_date < $today) {
        $error = "Appointment date cannot be in the past!";
    } else {
        // Generate unique appointment ID
        $appointment_unique_id = 'A-' . date('Ymd') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // FIXED: Try different status values based on common ENUM definitions
        $status = 'pending';
        
        // Option 1: If status is ENUM with different values
        // $status = 'Pending'; // Try with capital P
        // $status = 'booked';   // Try if your system uses 'booked'
        // $status = 'scheduled'; // Try if your system uses 'scheduled' as default
        
        $sql = "INSERT INTO appointments (
                    appointment_unique_id, patient_id, appointment_date, 
                    appointment_time, reason, status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())";
        
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            die("Error preparing insert: " . $conn->error . "<br>SQL: " . $sql);
        }
        
        $stmt->bind_param("sissss", $appointment_unique_id, $patient_id, $appointment_date, $appointment_time, $reason, $status);
        
        if ($stmt->execute()) {
            $success = "Appointment request submitted successfully! Your appointment ID is: " . $appointment_unique_id . ". Receptionist will assign a doctor shortly.";
        } else {
            $error = "Booking failed: " . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · book appointment</title>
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
            max-width: 800px;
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

        .booking-container {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 50px;
            padding: 3rem;
            margin-top: 1rem;
            box-shadow: 0 50px 100px -30px #00000080;
        }

        .booking-header {
            margin-bottom: 2.5rem;
            text-align: center;
        }

        .booking-header h1 {
            font-size: 2.8rem;
            font-weight: 600;
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 0.5rem;
        }

        .booking-header p {
            color: #9aafd4;
        }

        .form-group {
            margin-bottom: 2rem;
        }

        .form-group label {
            display: block;
            color: #9aafd4;
            font-size: 1rem;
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

        .input-wrapper select, .input-wrapper input, .input-wrapper textarea {
            background: transparent;
            border: none;
            padding: 1rem 0;
            width: 100%;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }

        .input-wrapper select option {
            background: #0b0f1c;
            color: white;
        }

        .input-wrapper textarea {
            min-height: 100px;
            resize: vertical;
        }

        .time-slots {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin: 1.5rem 0;
        }

        .time-slot {
            background: rgba(255,255,255,0.02);
            border: 1px solid #2f3b5a;
            border-radius: 40px;
            padding: 0.8rem 2rem;
            cursor: pointer;
            transition: 0.2s;
            flex: 1 0 calc(33.333% - 1rem);
            text-align: center;
        }

        .time-slot:hover {
            border-color: #4d7cff;
            background: rgba(77, 124, 255, 0.1);
        }

        .time-slot.selected {
            background: #2b5bcf;
            border-color: #7ba2ff;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.5rem;
            font-weight: 600;
            padding: 1.5rem;
            border-radius: 60px;
            width: 100%;
            cursor: pointer;
            transition: 0.2s;
            margin-top: 2rem;
        }

        .btn-primary:hover {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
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

        .alert {
            padding: 1rem 2rem;
            border-radius: 40px;
            margin-bottom: 2rem;
            text-align: center;
        }

        .alert-success {
            background: rgba(74, 222, 128, 0.1);
            border: 1px solid #4ade80;
            color: #86efac;
        }

        .alert-error {
            background: rgba(255, 107, 107, 0.1);
            border: 1px solid #ff6b6b;
            color: #ffb3b3;
        }

        .info-note {
            background: rgba(77, 124, 255, 0.1);
            border: 1px dashed #4d7cff;
            border-radius: 30px;
            padding: 1rem;
            margin-bottom: 2rem;
            text-align: center;
            color: #b0ccff;
        }

        @media (max-width: 700px) {
            .booking-container { padding: 1.5rem; }
            .booking-header h1 { font-size: 2rem; }
            .time-slot { flex: 1 0 100%; }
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
                <i class="fas fa-stethoscope"></i> NEXUS
            </div>
            <div class="patient-badge">
                <i class="fas fa-user-circle"></i> 
                <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?>
            </div>
        </nav>

        <!-- back link -->
        <a href="my-appointments.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to my appointments
        </a>

        <!-- main booking card -->
        <div class="booking-container">
            <div class="booking-header">
                <h1>request appointment</h1>
                <p>fill in the details below. receptionist will assign a doctor.</p>
            </div>

            <!-- info note -->
            <div class="info-note">
                <i class="fas fa-info-circle"></i> 
                Your request will be reviewed by our reception team. A doctor will be assigned based on availability.
            </div>

            <!-- alert messages -->
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <!-- booking form -->
            <form method="POST" action="" id="bookingForm">
                <!-- Department -->
                <div class="form-group">
                    <label><i class="fas fa-building" style="margin-right: 8px;"></i> SELECT DEPARTMENT *</label>
                    <div class="input-wrapper">
                        <i class="fas fa-hospital"></i>
                        <select name="department_id" required>
                            <option value="">Choose department</option>
                            <?php while($dept = $dept_result->fetch_assoc()): ?>
                                <option value="<?php echo $dept['department_id']; ?>">
                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>

                <!-- Date -->
                <div class="form-group">
                    <label><i class="fas fa-calendar-alt" style="margin-right: 8px;"></i> SELECT DATE *</label>
                    <div class="input-wrapper">
                        <i class="fas fa-calendar"></i>
                        <input type="date" name="appointment_date" 
                               min="<?php echo date('Y-m-d'); ?>" 
                               max="<?php echo date('Y-m-d', strtotime('+3 months')); ?>" 
                               required>
                    </div>
                </div>

                <!-- Time Slots -->
                <div class="form-group">
                    <label><i class="fas fa-clock" style="margin-right: 8px;"></i> SELECT TIME *</label>
                    <div class="time-slots" id="timeSlots">
                        <?php
                        $times = ['09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
                        foreach ($times as $time):
                        ?>
                        <div class="time-slot" onclick="selectTime(this, '<?php echo $time; ?>')">
                            <?php echo date('h:i A', strtotime($time)); ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="appointment_time" id="selected_time" required>
                </div>

                <!-- Reason -->
                <div class="form-group">
                    <label><i class="fas fa-pen" style="margin-right: 8px;"></i> REASON FOR VISIT *</label>
                    <div class="input-wrapper">
                        <i class="fas fa-notes-medical"></i>
                        <textarea name="reason" placeholder="e.g., fever, checkup, follow-up..." required></textarea>
                    </div>
                </div>

                <button type="submit" name="book_appointment" class="btn-primary">
                    <i class="fas fa-calendar-check"></i> SUBMIT REQUEST
                </button>
            </form>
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

        // Time slot selection
        function selectTime(element, time) {
            document.querySelectorAll('.time-slot').forEach(el => el.classList.remove('selected'));
            element.classList.add('selected');
            document.getElementById('selected_time').value = time;
        }

        // Form validation
        document.getElementById('bookingForm').addEventListener('submit', function(e) {
            if (!document.getElementById('selected_time').value) {
                e.preventDefault();
                alert('Please select a time slot');
            }
        });
    </script>
</body>
</html>