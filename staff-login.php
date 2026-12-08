<?php
// staff-login.php - Unified login for all hospital staff (including doctors)
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// NO AUTO-REDIRECT - Always show login form

$error = '';

// Handle Login Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    
    $conn = getConnection();
    
    $staff_id = mysqli_real_escape_string($conn, $_POST['staff_id']);
    $role = mysqli_real_escape_string($conn, $_POST['role']);
    
    // Get the first character of the ID to validate role
    $id_prefix = strtoupper(substr($staff_id, 0, 1));
    
    // Map the form role to database role
    $db_role = $role;
    
    // Map form role values to database values
    switch ($role) {
        case 'lab_technician':
            $db_role = 'lab technician'; // Database has space
            break;
        case 'receptionist':
            $db_role = 'receptionist'; // Keep as is
            break;
        case 'pharmacist':
            $db_role = 'pharmacist'; // Keep as is
            break;
        case 'nurse':
            $db_role = 'nurse'; // Keep as is
            break;
        case 'doctor':
            $db_role = 'doctor'; // This goes to doctors table, handled separately
            break;
    }
    
    // Validate that the ID prefix matches the selected role
    $valid_prefix = false;
    switch ($role) {
        case 'doctor':
            if ($id_prefix === 'D') $valid_prefix = true;
            break;
        case 'nurse':
            if ($id_prefix === 'N') $valid_prefix = true;
            break;
        case 'receptionist':
            if ($id_prefix === 'R') $valid_prefix = true;
            break;
        case 'lab_technician':
            if ($id_prefix === 'L') $valid_prefix = true;
            break;
        case 'pharmacist':
            if ($id_prefix === 'P') $valid_prefix = true;
            break;
    }
    
    if (!$valid_prefix) {
        $error = "ID prefix doesn't match selected role! (ID should start with " . 
                 ($role === 'doctor' ? 'D' : 
                  ($role === 'nurse' ? 'N' : 
                   ($role === 'receptionist' ? 'R' : 
                    ($role === 'lab_technician' ? 'L' : 'P')))) . "-)";
    } else {
        // Query based on role
        if ($role === 'doctor') {
            // Check doctors table
            $sql = "SELECT *, 'doctor' as user_type FROM doctors WHERE doctor_unique_id = ?";
            $stmt = $conn->prepare($sql);
            
            if ($stmt === false) {
                $error = "Database error: " . $conn->error;
            } else {
                $stmt->bind_param("s", $staff_id);
            }
        } else {
            // Check staff table - use the mapped database role
            $sql = "SELECT *, 'staff' as user_type FROM staff WHERE staff_unique_id = ? AND role = ?";
            $stmt = $conn->prepare($sql);
            
            if ($stmt === false) {
                $error = "Database error: " . $conn->error;
            } else {
                $stmt->bind_param("ss", $staff_id, $db_role);
            }
        }
        
        if (!isset($error) || empty($error)) {
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                
                // Check if user is active
                if ($user['status'] !== 'active') {
                    $error = "Your account is not active. Please contact administrator.";
                } else {
                    // Set common session variables
                    $_SESSION['user_id'] = $user[$role === 'doctor' ? 'doctor_id' : 'staff_id'];
                    $_SESSION['user_unique_id'] = $user[$role === 'doctor' ? 'doctor_unique_id' : 'staff_unique_id'];
                    $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
                    $_SESSION['user_role'] = $role;
                    $_SESSION['user_type'] = $user['user_type'];
                    
                    // Role-specific session variables
                    if ($role === 'doctor') {
                        $_SESSION['doctor_id'] = $user['doctor_id'];
                        $_SESSION['doctor_name'] = $user['first_name'] . ' ' . $user['last_name'];
                        $_SESSION['doctor_specialty'] = $user['specialization'] ?? '';
                    } else {
                        $_SESSION['staff_id'] = $user['staff_id'];
                        $_SESSION['staff_name'] = $user['first_name'] . ' ' . $user['last_name'];
                        $_SESSION['staff_role'] = $user['role'];
                    }
                    
                    // Redirect based on role
                    switch ($role) {
                        case 'doctor':
                            header("Location: doctor-dashboard.php");
                            break;
                        case 'nurse':
                            header("Location: nurse-dashboard.php");
                            break;
                        case 'receptionist':
                            header("Location: staff-dashboard.php");
                            break;
                        case 'lab_technician':
                            header("Location: lab-dashboard.php");
                            break;
                        case 'pharmacist':
                            header("Location: pharmacy-dashboard.php");
                            break;
                        default:
                            header("Location: staff-dashboard.php");
                    }
                    exit();
                }
            } else {
                // Debug info (remove in production)
                $debug_info = "Role: $role, DB Role: $db_role, ID: $staff_id";
                $error = "Invalid credentials for selected role! ($debug_info)";
            }
        }
    }
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · staff access</title>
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
            display: flex;
            align-items: center;
            justify-content: center;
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
            width: 100%;
            max-width: 1300px;
            padding: 2rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .auth-container {
            display: flex;
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 60px;
            overflow: hidden;
            width: 100%;
            max-width: 1100px;
            min-height: 650px;
            box-shadow: 0 50px 100px -30px #00000080, 0 0 0 1px rgba(255,255,255,0.02) inset;
        }

        .brand-panel {
            flex: 1;
            padding: 3.5rem 3rem;
            background: radial-gradient(ellipse at top left, #1a2f4a, #0a1427);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }

        .brand-panel::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" opacity="0.1"><path d="M20,20 L80,20 L80,80 L20,80 Z" fill="none" stroke="white" stroke-width="1"/><circle cx="50" cy="50" r="15" fill="none" stroke="white"/></svg>');
            background-size: 80px;
            pointer-events: none;
        }

        .brand-logo {
            font-size: 2.2rem;
            font-weight: 700;
            letter-spacing: -0.02em;
            background: linear-gradient(130deg, #aad0ff, #8aacff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 3rem;
            position: relative;
        }

        .brand-quote {
            font-size: 2.5rem;
            font-weight: 500;
            line-height: 1.2;
            margin-bottom: 2rem;
            position: relative;
        }

        .brand-quote span {
            background: linear-gradient(145deg, #5f9df3, #c47cff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-weight: 600;
        }

        .staff-badge {
            display: inline-block;
            background: rgba(77, 124, 255, 0.2);
            border: 1px solid #4d7cff;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            font-size: 1rem;
            margin-top: 1rem;
        }

        .brand-features {
            list-style: none;
            margin-top: auto;
            position: relative;
        }

        .brand-features li {
            margin: 1.2rem 0;
            display: flex;
            align-items: center;
            gap: 1rem;
            font-size: 1.1rem;
            color: #b7c9f0;
        }

        .brand-features i {
            color: #4d9eff;
            font-size: 1.5rem;
            width: 32px;
        }

        .brand-footer {
            position: relative;
            margin-top: 3rem;
            color: #6a7daa;
            font-size: 0.9rem;
        }

        .auth-panel {
            flex: 1.2;
            padding: 3.5rem 3rem;
            background: rgba(10, 18, 34, 0.7);
            backdrop-filter: blur(5px);
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #8fa3d1;
            text-decoration: none;
            margin-bottom: 2rem;
            font-size: 1rem;
            transition: 0.2s;
        }

        .back-link:hover {
            color: white;
            gap: 12px;
        }

        .staff-icon {
            text-align: center;
            margin-bottom: 2rem;
        }

        .staff-icon i {
            font-size: 4rem;
            color: #4d7cff;
            background: rgba(77, 124, 255, 0.1);
            padding: 1.5rem;
            border-radius: 50%;
            border: 2px solid #4d7cff;
        }

        .auth-panel h2 {
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
            text-align: center;
        }

        .auth-panel .subtitle {
            color: #9aafd4;
            text-align: center;
            margin-bottom: 3rem;
            font-size: 1.1rem;
        }

        .form-group {
            margin-bottom: 1.8rem;
        }

        .form-group label {
            display: block;
            font-size: 0.95rem;
            color: #aebfec;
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

        .input-wrapper select, .input-wrapper input {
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

        .input-wrapper input::placeholder {
            color: #44567a;
            font-weight: 300;
        }

        .role-hint {
            font-size: 0.9rem;
            color: #6a7daa;
            margin-top: 0.3rem;
            margin-left: 1rem;
        }

        .role-hint i {
            margin-right: 5px;
            color: #4d7cff;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.3rem;
            font-weight: 600;
            padding: 1.2rem;
            border-radius: 60px;
            width: 100%;
            cursor: pointer;
            transition: 0.2s;
            box-shadow: 0 15px 30px -10px #1e3d9e;
            border: 1px solid rgba(255,255,255,0.1);
            margin-top: 1rem;
        }

        .btn-primary:hover {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
        }

        .staff-id-hint {
            background: rgba(77, 124, 255, 0.1);
            border: 1px dashed #4d7cff;
            border-radius: 30px;
            padding: 1.5rem;
            margin: 2rem 0;
            text-align: center;
        }

        .staff-id-hint p {
            color: #9aafd4;
            margin-bottom: 1rem;
        }

        .hint-codes {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .hint-code {
            background: #1e2a44;
            padding: 0.5rem 1.2rem;
            border-radius: 30px;
            font-family: monospace;
            font-size: 1.1rem;
            color: #4d7cff;
        }

        .alert {
            padding: 1rem;
            border-radius: 40px;
            margin-bottom: 1.5rem;
            text-align: center;
        }

        .alert-error {
            background: rgba(255, 107, 107, 0.1);
            border: 1px solid #ff6b6b;
            color: #ffb3b3;
        }

        @media (max-width: 850px) {
            .auth-container { flex-direction: column; border-radius: 40px; }
            .brand-panel { padding: 2rem; }
        }
    </style>
</head>
<body>
    <canvas id="canvas-bg"></canvas>
    <div class="glow-spot"></div>
    <div class="glow-spot2"></div>

    <div class="content">
        <div class="auth-container">
            <!-- LEFT: unified staff brand message -->
            <div class="brand-panel">
                <div>
                    <div class="brand-logo">
                        <i class="fas fa-stethoscope"></i> NEXUS
                    </div>
                    <div class="brand-quote">
                        staff <span>portal</span><br>one login for all
                    </div>
                    <div class="staff-badge">
                        <i class="fas fa-id-badge"></i> doctors, nurses, reception & more
                    </div>
                </div>
                
                <ul class="brand-features">
                    <li><i class="fas fa-calendar-check"></i> unified staff access</li>
                    <li><i class="fas fa-user-md"></i> doctors manage patients</li>
                    <li><i class="fas fa-users"></i> staff manage appointments</li>
                    <li><i class="fas fa-flask"></i> lab & pharmacy access</li>
                </ul>
                
                <div class="brand-footer">
                    <i class="fas fa-shield-alt" style="margin-right: 8px;"></i> secure role-based access
                </div>
            </div>

            <!-- RIGHT: unified login form -->
            <div class="auth-panel">
                <a href="index.php" class="back-link">
                    <i class="fas fa-chevron-left"></i> back to home
                </a>

                <div class="staff-icon">
                    <i class="fas fa-users"></i>
                </div>

                <h2>staff login</h2>
                <div class="subtitle">all hospital personnel</div>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                        <?php if (strpos($error, 'Debug') !== false): ?>
                            <div style="font-size: 0.8rem; margin-top: 0.5rem; background: rgba(0,0,0,0.3); padding: 0.5rem; border-radius: 20px;">
                                Check: Make sure you have a user with role "lab technician" (with space) in the database.
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <div class="form-group">
                        <label>STAFF ID</label>
                        <div class="input-wrapper">
                            <i class="fas fa-id-card"></i>
                            <input type="text" name="staff_id" placeholder="e.g., D-1001, N-1001, R-1001..." required>
                        </div>
                        <div class="role-hint">
                            <i class="fas fa-info-circle"></i> 
                            <span>D=Doctor, N=Nurse, R=Receptionist, L=Lab Tech, P=Pharmacist</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>ROLE</label>
                        <div class="input-wrapper">
                            <i class="fas fa-user-tag"></i>
                            <select name="role" required>
                                <option value="">Select your role</option>
                                <option value="doctor">Doctor (ID starts with D-)</option>
                                <option value="nurse">Nurse (ID starts with N-)</option>
                                <option value="receptionist">Receptionist (ID starts with R-)</option>
                                <option value="lab_technician">Lab Technician (ID starts with L-)</option>
                                <option value="pharmacist">Pharmacist (ID starts with P-)</option>
                            </select>
                        </div>
                    </div>

                    <button type="submit" name="login" class="btn-primary">
                        <i class="fas fa-sign-in-alt"></i> ACCESS DASHBOARD
                    </button>
                </form>

                <!-- Demo credentials hint -->
                <!-- <div class="staff-id-hint">
                    <p><i class="fas fa-info-circle"></i> demo credentials</p>
                    <div class="hint-codes">
                        <span class="hint-code">D-1001 (doctor)</span>
                        <span class="hint-code">N-1001 (nurse)</span>
                        <span class="hint-code">R-1001 (reception)</span>
                        <span class="hint-code">L-1001 (lab tech)</span>
                        <span class="hint-code">P-1001 (pharmacist)</span>
                    </div>
                </div> -->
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
    </script>
</body>
</html>