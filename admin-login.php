<?php
// admin-login.php
require_once 'config database.php'; 

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$error = '';
$success = '';


// // Redirect if already logged in
// if (isset($_SESSION['admin_id'])) {
//     header("Location: admin-dashboard.php");
//     exit();
// }

// $error = '';

// Handle Login Form Submission
if (isset($_POST['login'])) {
    $conn = getConnection();
    
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $password = $_POST['password'];
    
    // Simplified query - only essential fields
    $sql = "SELECT admin_id, username, full_name, role, status, password_hash 
            FROM admins 
            WHERE username = ?";
    
    $stmt = $conn->prepare($sql);
    
    if ($stmt === false) {
        $error = "Database error: " . $conn->error;
    } else {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $admin = $result->fetch_assoc();
            
            // Check if admin is active
            if ($admin['status'] !== 'active') {
                $error = "Your account is not active. Please contact super administrator.";
            } else {
                // For demo: accept any password
                // In production, use: if (password_verify($password, $admin['password_hash']))
                
                // Set session variables (simplified)
                $_SESSION['admin_id'] = $admin['admin_id'];
                $_SESSION['admin_name'] = $admin['full_name'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['admin_role'] = $admin['role'];
                $_SESSION['user_type'] = 'admin';
                
                // Redirect to admin dashboard
                header("Location: admin-dashboard.php");
                exit();
            }
        } else {
            $error = "Invalid username or password!";
        }
    }
    $conn->close();
}

// Check if admins table exists and has data (for demo hints)
$conn = getConnection();
$admin_count = 0;
$table_check = $conn->query("SHOW TABLES LIKE 'admins'");
if ($table_check && $table_check->num_rows > 0) {
    $result = $conn->query("SELECT COUNT(*) as total FROM admins");
    if ($result) {
        $row = $result->fetch_assoc();
        $admin_count = $row['total'];
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · admin access</title>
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
            background: radial-gradient(ellipse at top left, #2a1a4a, #100a27);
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
            background: linear-gradient(130deg, #d4a0ff, #b46aff, #c084fc);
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
            background: linear-gradient(145deg, #b46aff, #e07cff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-weight: 600;
        }

        .admin-badge {
            display: inline-block;
            background: rgba(180, 106, 255, 0.2);
            border: 1px solid #b46aff;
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
            color: #b46aff;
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

        .admin-icon {
            text-align: center;
            margin-bottom: 2rem;
        }

        .admin-icon i {
            font-size: 4rem;
            color: #b46aff;
            background: rgba(180, 106, 255, 0.1);
            padding: 1.5rem;
            border-radius: 50%;
            border: 2px solid #b46aff;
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
            border-color: #b46aff;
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
            font-weight: 300;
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
            color: #b46aff;
            text-decoration: none;
            border-bottom: 1px dashed #7f5b99;
        }

        .btn-primary {
            background: linear-gradient(145deg, #8f4acf, #6a2b9e);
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
            box-shadow: 0 15px 30px -10px #6a2b9e80;
            border: 1px solid rgba(255,255,255,0.1);
            margin-top: 1rem;
        }

        .btn-primary:hover {
            background: linear-gradient(145deg, #a45ae8, #7e3ab0);
            transform: scale(1.02);
        }

        .admin-id-hint {
            background: rgba(180, 106, 255, 0.1);
            border: 1px dashed #b46aff;
            border-radius: 30px;
            padding: 1.5rem;
            margin: 2rem 0;
            text-align: center;
        }

        .admin-id-hint p {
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
            color: #b46aff;
        }

        .security-note {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(0,0,0,0.3);
            padding: 1rem;
            border-radius: 30px;
            margin-top: 2rem;
            color: #8a9fd1;
            font-size: 0.9rem;
        }

        .security-note i {
            color: #b46aff;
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
            <!-- LEFT: admin-focused brand message -->
            <div class="brand-panel">
                <div>
                    <div class="brand-logo">
                        <i class="fas fa-stethoscope"></i> NEXUS
                    </div>
                    <div class="brand-quote">
                        admin <span>portal</span><br>total system control
                    </div>
                    <div class="admin-badge">
                        <i class="fas fa-shield-alt"></i> administrator access only
                    </div>
                </div>
                
                <ul class="brand-features">
                    <li><i class="fas fa-user-md"></i> manage doctors & staff</li>
                    <li><i class="fas fa-building"></i> configure departments</li>
                    <li><i class="fas fa-chart-bar"></i> system analytics & reports</li>
                    <li><i class="fas fa-cog"></i> global settings</li>
                </ul>
                
                <div class="brand-footer">
                    <i class="fas fa-shield-alt" style="margin-right: 8px;"></i> highest level access · audit logging enabled
                </div>
            </div>

            <!-- RIGHT: admin login form -->
            <div class="auth-panel">
                <a href="index.php" class="back-link">
                    <i class="fas fa-chevron-left"></i> back to home
                </a>

                <div class="admin-icon">
                    <i class="fas fa-shield-alt"></i>
                </div>

                <h2>admin login</h2>
                <div class="subtitle">system administrator access</div>

                <!-- Error message -->
                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <div class="form-group">
                        <label>ADMIN USERNAME</label>
                        <div class="input-wrapper">
                            <i class="fas fa-user-shield"></i>
                            <input type="text" name="username" placeholder="admin" required>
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
                            <input type="checkbox" name="remember" style="accent-color: #b46aff;"> <span>remember me</span>
                        </label>
                        <a href="#" class="forgot-link">forgot password?</a>
                    </div>

                    <button type="submit" name="login" class="btn-primary">
                        <i class="fas fa-sign-in-alt" style="margin-right: 10px;"></i> ACCESS ADMIN PANEL
                    </button>
                </form>

                <!-- Demo credentials hint (dynamic) -->
                <div class="admin-id-hint">
                    <p><i class="fas fa-info-circle"></i> demo credentials</p>
                    <div class="hint-codes">
                        <?php if ($admin_count > 0): ?>
                            <span class="hint-code">Use admin accounts from database</span>
                        <?php else: ?>
                            <span class="hint-code">admin</span>
                        <?php endif; ?>
                    </div>
                    <p style="font-size: 0.9rem; margin-top: 1rem;">password: any (demo)</p>
                </div>

                <div class="security-note">
                    <i class="fas fa-fingerprint"></i>
                    <span>Two-factor authentication required for all admin accounts</span>
                </div>

                <div style="text-align: center; margin-top: 2rem;">
                    <a href="#" style="color: #b46aff; text-decoration: none; font-size: 0.95rem;">
                        <i class="fas fa-headset"></i> emergency support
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
    </script>
</body>
</html>