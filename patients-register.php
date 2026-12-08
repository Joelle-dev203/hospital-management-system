<?php
// register-patient.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// If already logged in, redirect
if (isset($_SESSION['patient_id'])) {
    header("Location: book-appointment.php");
    exit();
}

$errors = [];
$success = '';

// Handle Registration Form Submission
if (isset($_POST['register'])) {
    $conn = getConnection();
    
    // Get and sanitize inputs
    $first_name = mysqli_real_escape_string($conn, trim($_POST['first_name']));
    $last_name = mysqli_real_escape_string($conn, trim($_POST['last_name']));
    $date_of_birth = mysqli_real_escape_string($conn, $_POST['date_of_birth']);
    $gender = mysqli_real_escape_string($conn, $_POST['gender']);
    $email = mysqli_real_escape_string($conn, trim($_POST['email']));
    $phone = mysqli_real_escape_string($conn, trim($_POST['phone']));
    $address = mysqli_real_escape_string($conn, trim($_POST['address']));
    $occupation = mysqli_real_escape_string($conn, trim($_POST['occupation']));
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validation
    if (empty($first_name)) {
        $errors[] = "First name is required";
    }
    
    if (empty($last_name)) {
        $errors[] = "Last name is required";
    }
    
    // Date of Birth validation
    if (empty($date_of_birth)) {
        $errors[] = "Date of birth is required";
    } else {
        $dob_timestamp = strtotime($date_of_birth);
        if ($dob_timestamp === false) {
            $errors[] = "Invalid date format";
        } else {
            // Check if patient is at least 1 year old (adjust as needed)
            $min_age = strtotime('-1 year');
            if ($dob_timestamp > $min_age) {
                $errors[] = "Date of birth seems incorrect";
            }
        }
    }
    
    if (empty($gender)) {
        $errors[] = "Gender is required";
    }
    
    // Email validation
    if (empty($email)) {
        $errors[] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    } else {
        // Check if email already exists
        $check_email = $conn->prepare("SELECT patient_id FROM patients WHERE email = ?");
        $check_email->bind_param("s", $email);
        $check_email->execute();
        $result = $check_email->get_result();
        if ($result->num_rows > 0) {
            $errors[] = "Email already registered";
        }
        $check_email->close();
    }
    
    // Phone validation (9 digits)
    if (empty($phone)) {
        $errors[] = "Phone number is required";
    } elseif (!preg_match('/^[0-9]{9}$/', $phone)) {
        $errors[] = "Phone number must be exactly 9 digits";
    } else {
        // Check if phone already exists
        $check_phone = $conn->prepare("SELECT patient_id FROM patients WHERE phone = ?");
        $check_phone->bind_param("s", $phone);
        $check_phone->execute();
        $result = $check_phone->get_result();
        if ($result->num_rows > 0) {
            $errors[] = "Phone number already registered";
        }
        $check_phone->close();
    }
    
    if (empty($address)) {
        $errors[] = "Address is required";
    }
    
    if (empty($occupation)) {
        $errors[] = "Occupation is required";
    }
    
    // Password validation
    if (empty($password)) {
        $errors[] = "Password is required";
    } elseif (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters";
    }
    
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match";
    }
    
    // If no errors, insert into database
    if (empty($errors)) {
        // Generate unique patient ID (format: P-XXXXX)
        $patient_unique_id = 'P-' . strtoupper(uniqid());
        
        // Hash the password
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        // Prepare insert statement - ADDED date_of_birth
        $sql = "INSERT INTO patients (patient_unique_id, first_name, last_name, date_of_birth, gender, email, phone, address, occupation, password_hash, registration_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssssssss", 
            $patient_unique_id,
            $first_name,
            $last_name,
            $date_of_birth,
            $gender,
            $email,
            $phone,
            $address,
            $occupation,
            $password_hash
        );
        
        if ($stmt->execute()) {
            $patient_id = $stmt->insert_id;
            $success = "Registration successful! Your Patient ID is: " . $patient_unique_id;
            
            // Auto-login after registration
            $_SESSION['patient_id'] = $patient_id;
            $_SESSION['patient_unique_id'] = $patient_unique_id;
            $_SESSION['patient_name'] = $first_name . ' ' . $last_name;
            $_SESSION['patient_email'] = $email;
            $_SESSION['user_type'] = 'patient';
            
            // Redirect to book appointment after 3 seconds
            header("refresh:3;url=book-appointment.php");
        } else {
            $errors[] = "Registration failed: " . $conn->error;
        }
        
        $stmt->close();
    }
    
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · patient registration</title>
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
            max-width: 1400px;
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
            max-width: 1200px;
            min-height: 750px;
            box-shadow: 0 50px 100px -30px #00000080;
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
            flex: 1.5;
            padding: 3rem;
            background: rgba(10, 18, 34, 0.7);
            backdrop-filter: blur(5px);
            overflow-y: auto;
            max-height: 750px;
        }
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #8fa3d1;
            text-decoration: none;
            margin-bottom: 1.5rem;
            font-size: 1rem;
            transition: 0.2s;
        }
        .back-link:hover {
            color: white;
            gap: 12px;
        }
        h2 {
            font-size: 2.2rem;
            margin-bottom: 0.5rem;
            text-align: center;
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        .subtitle {
            color: #9aafd4;
            text-align: center;
            margin-bottom: 2rem;
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
        }
        .form-group {
            margin-bottom: 1.2rem;
        }
        .form-group.full-width {
            grid-column: span 2;
        }
        .form-group label {
            display: block;
            font-size: 0.9rem;
            color: #aebfec;
            margin-bottom: 0.4rem;
        }
        .input-wrapper {
            display: flex;
            align-items: center;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 30px;
            padding: 0.1rem 1.2rem;
            transition: 0.2s;
        }
        .input-wrapper:hover, .input-wrapper:focus-within {
            border-color: #4f7bff;
            background: rgba(20, 40, 70, 0.5);
        }
        .input-wrapper i {
            color: #5f7bbf;
            font-size: 1rem;
            margin-right: 10px;
        }
        .input-wrapper input, .input-wrapper select, .input-wrapper textarea {
            background: transparent;
            border: none;
            padding: 0.8rem 0;
            width: 100%;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 0.95rem;
            outline: none;
        }
        .input-wrapper textarea {
            min-height: 60px;
            resize: vertical;
        }
        .input-wrapper select {
            cursor: pointer;
        }
        .input-wrapper select option {
            background: #0b1425;
            color: white;
        }
        .input-wrapper input::placeholder, .input-wrapper textarea::placeholder {
            color: #44567a;
        }
        .phone-hint {
            font-size: 0.8rem;
            color: #6a7daa;
            margin-top: 0.2rem;
            margin-left: 1rem;
        }
        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1rem;
            border-radius: 60px;
            width: 100%;
            cursor: pointer;
            transition: 0.2s;
            margin-top: 1rem;
        }
        .btn-primary:hover {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
        }
        .alert {
            padding: 1rem;
            border-radius: 40px;
            margin-bottom: 1.5rem;
        }
        .alert-success {
            background: rgba(0, 184, 148, 0.1);
            border: 1px solid #00b894;
            color: #6cffd6;
        }
        .alert-error {
            background: rgba(255, 107, 107, 0.1);
            border: 1px solid #ff6b6b;
            color: #ffb3b3;
        }
        .alert ul {
            margin-left: 1.5rem;
        }
        .login-link {
            text-align: center;
            margin-top: 1.5rem;
            color: #7c90c0;
        }
        .login-link a {
            color: #9bb6ff;
            text-decoration: none;
        }
        .login-link a:hover {
            text-decoration: underline;
        }
        .dob-hint {
            font-size: 0.8rem;
            color: #6a7daa;
            margin-top: 0.2rem;
            margin-left: 1rem;
        }
        ::-webkit-scrollbar {
            width: 8px;
        }
        ::-webkit-scrollbar-track {
            background: rgba(10, 18, 34, 0.5);
        }
        ::-webkit-scrollbar-thumb {
            background: #2f4a9e;
            border-radius: 10px;
        }
        @media (max-width: 900px) {
            .auth-container { flex-direction: column; }
            .form-grid { grid-template-columns: 1fr; }
            .form-group.full-width { grid-column: span 1; }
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
                        join <span>12k+</span><br>patients today
                    </div>
                </div>
                
                <ul class="brand-features">
                    <li><i class="fas fa-clock"></i> Instant registration</li>
                    <li><i class="fas fa-shield-alt"></i> Secure password hashing</li>
                    <li><i class="fas fa-id-card"></i> Get your unique Patient ID</li>
                    <li><i class="fas fa-calendar-check"></i> Book appointments immediately</li>
                </ul>
                
                <div class="brand-footer">
                    <i class="fas fa-lock"></i> passwords are bcrypt hashed
                </div>
            </div>

            <!-- RIGHT: registration form -->
            <div class="auth-panel">
                <a href="index.php" class="back-link">
                    <i class="fas fa-chevron-left"></i> back to home
                </a>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> Please fix the following:
                        <ul style="margin-top: 0.5rem;">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                        <p style="margin-top: 0.5rem;">Redirecting to book appointment...</p>
                    </div>
                <?php endif; ?>

                <h2>create account</h2>
                <p class="subtitle">fill in your details to register</p>

                <form method="POST" action="" onsubmit="return validateForm()">
                    <div class="form-grid">
                        <!-- First Name -->
                        <div class="form-group">
                            <label>FIRST NAME *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-user"></i>
                                <input type="text" name="first_name" placeholder="TCHOFFO" 
                                       value="<?php echo isset($_POST['first_name']) ? htmlspecialchars($_POST['first_name']) : ''; ?>" required>
                            </div>
                        </div>

                        <!-- Last Name -->
                        <div class="form-group">
                            <label>LAST NAME *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-user"></i>
                                <input type="text" name="last_name" placeholder="joelle" 
                                       value="<?php echo isset($_POST['last_name']) ? htmlspecialchars($_POST['last_name']) : ''; ?>" required>
                            </div>
                        </div>

                        <!-- Date of Birth (NEW) -->
                        <div class="form-group">
                            <label>DATE OF BIRTH *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-calendar-alt"></i>
                                <input type="date" name="date_of_birth" 
                                       value="<?php echo isset($_POST['date_of_birth']) ? htmlspecialchars($_POST['date_of_birth']) : ''; ?>" 
                                       max="<?php echo date('Y-m-d', strtotime('-1 year')); ?>" required>
                            </div>
                            <div class="dob-hint"><i class="fas fa-info-circle"></i> must be at least 1 year old</div>
                        </div>

                        <!-- Gender -->
                        <div class="form-group">
                            <label>GENDER *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-venus-mars"></i>
                                <select name="gender" required>
                                    <option value="">-- select gender --</option>
                                    <option value="M" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'M') ? 'selected' : ''; ?>>Male</option>
                                    <option value="F" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'F') ? 'selected' : ''; ?>>Female</option>
                                    <option value="O" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'O') ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                        </div>

                        <!-- Email -->
                        <div class="form-group">
                            <label>EMAIL *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-envelope"></i>
                                <input type="email" name="email" placeholder="joelle@example.com" 
                                       value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" required>
                            </div>
                        </div>

                        <!-- Phone (9 digits) -->
                        <div class="form-group">
                            <label>PHONE NUMBER *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-phone-alt"></i>
                                <input type="tel" name="phone" placeholder="123456789" 
                                       value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>" 
                                       pattern="[0-9]{9}" maxlength="9" required>
                            </div>
                            <div class="phone-hint"><i class="fas fa-info-circle"></i> exactly 9 digits, no spaces</div>
                        </div>

                        <!-- Occupation -->
                        <div class="form-group">
                            <label>OCCUPATION *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-briefcase"></i>
                                <input type="text" name="occupation" placeholder="e.g. Teacher, Engineer" 
                                       value="<?php echo isset($_POST['occupation']) ? htmlspecialchars($_POST['occupation']) : ''; ?>" required>
                            </div>
                        </div>

                        <!-- Address (full width) -->
                        <div class="form-group full-width">
                            <label>ADDRESS *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-map-marker-alt"></i>
                                <textarea name="address" placeholder="Street, City, Postal code" required><?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?></textarea>
                            </div>
                        </div>

                        <!-- Password -->
                        <div class="form-group">
                            <label>PASSWORD *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-lock"></i>
                                <input type="password" name="password" placeholder="min. 8 characters" 
                                       minlength="8" required>
                            </div>
                        </div>

                        <!-- Confirm Password -->
                        <div class="form-group">
                            <label>CONFIRM PASSWORD *</label>
                            <div class="input-wrapper">
                                <i class="fas fa-lock"></i>
                                <input type="password" name="confirm_password" placeholder="re-enter password" 
                                       minlength="8" required>
                            </div>
                        </div>
                    </div>

                    <div style="margin: 1rem 0;">
                        <label style="display: flex; align-items: center; gap: 0.5rem; color: #b0c1e3;">
                            <input type="checkbox" name="terms" required style="accent-color: #4d9eff;">
                            I accept the terms and privacy policy *
                        </label>
                    </div>

                    <button type="submit" name="register" class="btn-primary">
                        <i class="fas fa-user-plus"></i> REGISTER
                    </button>
                </form>

                <div class="login-link">
                    already have an account? <a href="patient-login.php">login here</a>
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

        // Client-side validation
        function validateForm() {
            const phone = document.querySelector('input[name="phone"]').value;
            const password = document.querySelector('input[name="password"]').value;
            const confirm = document.querySelector('input[name="confirm_password"]').value;
            const dob = document.querySelector('input[name="date_of_birth"]').value;
            
            // Phone validation
            if (!/^\d{9}$/.test(phone)) {
                alert('Phone number must be exactly 9 digits');
                return false;
            }
            
            // Password match
            if (password !== confirm) {
                alert('Passwords do not match');
                return false;
            }
            
            // Date of birth validation
            if (!dob) {
                alert('Date of birth is required');
                return false;
            }
            
            return true;
        }

        // Auto-format phone to only digits
        document.querySelector('input[name="phone"]').addEventListener('input', function(e) {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 9);
        });
    </script>
</body>
</html>