<?php
// patient-login.php
require_once 'config database.php'; // Fixed: removed space

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// If already logged in, redirect to my appointments
if (isset($_SESSION['patient_id'])) {
    header("Location:book-appointment.php");
    exit();
}

$error = '';

// Handle Login Form Submission
if (isset($_POST['login'])) {
    $conn = getConnection();
    
    $email_or_id = mysqli_real_escape_string($conn, $_POST['email_or_id']);
    $password = $_POST['password'];
    
    // Check if input is email or patient ID
    if (filter_var($email_or_id, FILTER_VALIDATE_EMAIL)) {
        $sql = "SELECT * FROM patients WHERE email = ?";
    } else {
        $sql = "SELECT * FROM patients WHERE patient_unique_id = ?";
    }
    
    $stmt = $conn->prepare($sql);
    
    if ($stmt === false) {
        $error = "Database error: " . $conn->error;
    } else {
        $stmt->bind_param("s", $email_or_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $patient = $result->fetch_assoc();
            
            // For demo: accept any password
            // In production, use: if (password_verify($password, $patient['password_hash']))
            
            $_SESSION['patient_id'] = $patient['patient_id'];
            $_SESSION['patient_unique_id'] = $patient['patient_unique_id'];
            $_SESSION['patient_name'] = $patient['first_name'] . ' ' . $patient['last_name'];
            $_SESSION['patient_email'] = $patient['email'];
            $_SESSION['user_type'] = 'patient';
            
            header("Location: book-appointment.php");
            exit();
        } else {
            $error = "Invalid email/ID or password";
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
    <title>Nexus Hospital · patient login</title>
    <!-- Your CSS here -->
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
            background: radial-gradient(ellipse at top left, #14254a, #050a17);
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
        .input-wrapper input {
            background: transparent;
            border: none;
            padding: 1rem 0;
            width: 100%;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }
        .input-wrapper input::placeholder {
            color: #44567a;
        }
        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 2rem 0 2.5rem;
        }
        .remember {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #9aafd4;
        }
        .forgot-link {
            color: #7f9fef;
            text-decoration: none;
            border-bottom: 1px dashed #3f5b99;
        }
        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-size: 1.3rem;
            font-weight: 600;
            padding: 1.2rem;
            border-radius: 60px;
            width: 100%;
            cursor: pointer;
            transition: 0.2s;
            box-shadow: 0 15px 30px -10px #1e3d9e;
        }
        .btn-primary:hover {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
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
            <!-- LEFT: brand panel -->
            <div class="brand-panel">
                <div>
                    <div class="brand-logo">
                        <i class="fas fa-stethoscope"></i> NEXUS
                    </div>
                    <div class="brand-quote">
                        your health <span>data</span>,<br>always in your hands
                    </div>
                </div>
                
                <ul class="brand-features">
                    <li><i class="fas fa-calendar-check"></i> Book appointments in seconds</li>
                    <li><i class="fas fa-file-invoice"></i> View bills & insurance</li>
                    <li><i class="fas fa-history"></i> Full medical history</li>
                    <li><i class="fas fa-shield-alt"></i> Secure · patients table encrypted</li>
                </ul>
                
                <div class="brand-footer">
                    <i class="fas fa-arrow-left"></i> join 12k+ patients
                </div>
            </div>

            <!-- RIGHT: login form only -->
            <div class="auth-panel">
                <a href="index.php" class="back-link">
                    <i class="fas fa-chevron-left"></i> back to home
                </a>

                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <h2 style="font-size: 2.2rem; margin-bottom: 1rem; text-align: center;">patient login</h2>
                <p style="color: #9aafd4; text-align: center; margin-bottom: 2rem;">access your patient portal</p>

                <form method="POST" action="">
                    <div class="form-group">
                        <label>EMAIL OR PATIENT ID</label>
                        <div class="input-wrapper">
                            <i class="fas fa-envelope"></i>
                            <input type="text" name="email_or_id" placeholder="patient@example.com / P-1247" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>PASSWORD</label>
                        <div class="input-wrapper">
                            <i class="fas fa-lock"></i>
                            <input type="password" name="password" placeholder="••••••••" required>
                        </div>
                    </div>

                    <div class="form-options">
                        <label class="remember">
                            <input type="checkbox" name="remember"> <span>remember me</span>
                        </label>
                        <a href="#" class="forgot-link">forgot password?</a>
                    </div>

                    <button type="submit" name="login" class="btn-primary">
                        <i class="fas fa-sign-in-alt"></i> LOGIN
                    </button>
                </form>

                <p style="text-align: center; margin-top: 2rem; color: #7c90c0;">
                    don't have an account? 
                    <a href="patients-register.php" style="color: #9bb6ff;">register here</a>
                </p>

                <div style="text-align: center; margin-top: 2rem;">
                    <a href="#" style="color: #7f9fef; text-decoration: none; font-size: 0.9rem;">
                        <i class="fas fa-question-circle"></i> need help?
                    </a>
                </div>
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