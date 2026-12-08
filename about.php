<?php
// about.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$conn = getConnection();

// Get statistics for the about page
$stats = [];

// Total patients
$result = $conn->query("SELECT COUNT(*) as total FROM patients");
$stats['patients'] = $result->fetch_assoc()['total'] ?? 0;

// Total doctors
$result = $conn->query("SELECT COUNT(*) as total FROM doctors");
$stats['doctors'] = $result->fetch_assoc()['total'] ?? 0;

// Total staff
$result = $conn->query("SELECT COUNT(*) as total FROM staff");
$stats['staff'] = $result->fetch_assoc()['total'] ?? 0;

// Total appointments this year
$year = date('Y');
$result = $conn->query("SELECT COUNT(*) as total FROM appointments WHERE YEAR(appointment_date) = $year");
$stats['appointments'] = $result->fetch_assoc()['total'] ?? 0;

// Get departments for display
$depts_result = $conn->query("SELECT department_name, description FROM departments LIMIT 6");

$departments = [];
while ($row = $depts_result->fetch_assoc()) {
    $departments[] = $row;
}

// Get leadership team (head of departments)
$leadership_result = $conn->query("
    SELECT 
        d.first_name,
        d.last_name,
        d.specialization,
        dept.department_name
    FROM doctors d
    JOIN departments dept ON d.department_id = dept.department_id
    WHERE dept.head_of_department = d.doctor_id
    LIMIT 4
");

$leadership = [];
while ($row = $leadership_result->fetch_assoc()) {
    $leadership[] = $row;
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · about us</title>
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

        .nav-links {
            display: flex;
            gap: 2rem;
            align-items: center;
        }

        .nav-links a {
            text-decoration: none;
            color: #cbd5f0;
            font-weight: 500;
            transition: 0.2s;
            border-bottom: 2px solid transparent;
            padding-bottom: 4px;
        }

        .nav-links a:hover, .nav-links a.active {
            color: white;
            border-bottom-color: #4d7cff;
        }

        .login-btn {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            padding: 0.6rem 2rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
        }

        .login-btn:hover {
            border-color: #4d7cff;
            color: white;
            background: rgba(77, 124, 255, 0.1);
        }

        /* hero section */
        .hero-section {
            padding: 4rem 0;
            text-align: center;
        }

        .hero-title {
            font-size: 4rem;
            font-weight: 700;
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 1.5rem;
        }

        .hero-subtitle {
            font-size: 1.3rem;
            color: #9aafd4;
            max-width: 800px;
            margin: 0 auto 3rem;
        }

        /* mission section */
        .mission-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            padding: 4rem 0;
            align-items: center;
        }

        .mission-content h2 {
            font-size: 2.5rem;
            margin-bottom: 1.5rem;
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .mission-content p {
            color: #9aafd4;
            line-height: 1.8;
            margin-bottom: 1.5rem;
            font-size: 1.1rem;
        }

        .mission-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 2rem;
            margin-top: 2rem;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 700;
            color: #4d7cff;
        }

        .stat-label {
            color: #9aafd4;
            font-size: 1rem;
        }

        .mission-image {
            background: rgba(77, 124, 255, 0.1);
            border-radius: 50px;
            padding: 3rem;
            text-align: center;
            border: 1px solid rgba(77, 124, 255, 0.3);
        }

        .mission-image i {
            font-size: 8rem;
            color: #4d7cff;
            margin-bottom: 2rem;
        }

        .image-quote {
            font-size: 1.5rem;
            font-style: italic;
            color: #c5d5ff;
        }

        /* values section */
        .values-section {
            padding: 4rem 0;
        }

        .section-title {
            font-size: 2.5rem;
            text-align: center;
            margin-bottom: 3rem;
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .values-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
        }

        .value-card {
            background: rgba(20, 30, 50, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2.5rem 2rem;
            text-align: center;
            transition: 0.3s;
        }

        .value-card:hover {
            transform: translateY(-10px);
            border-color: #4d7cff;
            box-shadow: 0 20px 40px rgba(77, 124, 255, 0.1);
        }

        .value-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: rgba(77, 124, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
        }

        .value-icon i {
            font-size: 2.5rem;
            color: #4d7cff;
        }

        .value-card h3 {
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }

        .value-card p {
            color: #9aafd4;
            line-height: 1.6;
        }

        /* departments section */
        .departments-section {
            padding: 4rem 0;
        }

        .depts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-top: 2rem;
        }

        .dept-card {
            background: rgba(15, 25, 45, 0.6);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 2rem;
            transition: 0.2s;
        }

        .dept-card:hover {
            border-color: #4d7cff;
            transform: translateY(-5px);
        }

        .dept-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: rgba(77, 124, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1.5rem;
        }

        .dept-icon i {
            font-size: 1.8rem;
            color: #4d7cff;
        }

        .dept-card h3 {
            font-size: 1.3rem;
            margin-bottom: 0.5rem;
        }

        .dept-card p {
            color: #9aafd4;
            line-height: 1.6;
        }

        /* leadership section */
        .leadership-section {
            padding: 4rem 0;
        }

        .leadership-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-top: 2rem;
        }

        .leader-card {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
            text-align: center;
        }

        .leader-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
            border: 3px solid #4d7cff;
        }

        .leader-avatar i {
            font-size: 3.5rem;
            color: #adc4ff;
        }

        .leader-card h3 {
            font-size: 1.3rem;
            margin-bottom: 0.3rem;
        }

        .leader-title {
            color: #4d7cff;
            margin-bottom: 0.5rem;
        }

        .leader-dept {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        /* facilities section */
        .facilities-section {
            padding: 4rem 0;
        }

        .facilities-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
        }

        .facility-item {
            text-align: center;
        }

        .facility-icon {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: rgba(77, 124, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
        }

        .facility-icon i {
            font-size: 2rem;
            color: #4d7cff;
        }

        .facility-item h4 {
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
        }

        .facility-item p {
            color: #9aafd4;
        }

        /* cta section */
        .cta-section {
            background: rgba(77, 124, 255, 0.1);
            border: 2px solid #4d7cff;
            border-radius: 60px;
            padding: 4rem;
            text-align: center;
            margin: 4rem 0;
        }

        .cta-section h2 {
            font-size: 2.5rem;
            margin-bottom: 1rem;
        }

        .cta-section p {
            color: #9aafd4;
            font-size: 1.2rem;
            margin-bottom: 2rem;
        }

        .cta-buttons {
            display: flex;
            gap: 1.5rem;
            justify-content: center;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.1rem;
            font-weight: 600;
            padding: 1rem 3rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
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
            font-size: 1.1rem;
            font-weight: 600;
            padding: 1rem 3rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .btn-secondary:hover {
            border-color: #4d7cff;
            color: white;
        }

        /* footer */
        .footer {
            margin-top: 4rem;
            padding: 3rem 0;
            border-top: 1px solid rgba(255,255,255,0.05);
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 3rem;
        }

        .footer-col h4 {
            color: white;
            margin-bottom: 1.5rem;
            font-size: 1.2rem;
        }

        .footer-col p, .footer-col a {
            color: #8a9fd1;
            text-decoration: none;
            line-height: 2;
            display: block;
        }

        .footer-col a:hover {
            color: white;
        }

        .social-links {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
        }

        .social-links a {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255,255,255,0.05);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: 0.2s;
        }

        .social-links a:hover {
            background: #4d7cff;
        }

        .copyright {
            text-align: center;
            padding: 2rem 0 0;
            color: #6374a0;
            border-top: 1px solid rgba(255,255,255,0.05);
            margin-top: 2rem;
        }

        @media (max-width: 900px) {
            .mission-section {
                grid-template-columns: 1fr;
                gap: 2rem;
            }
            .facilities-grid {
                grid-template-columns: 1fr 1fr;
            }
            .footer {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .facilities-grid {
                grid-template-columns: 1fr;
            }
            .footer {
                grid-template-columns: 1fr;
            }
            .cta-buttons {
                flex-direction: column;
            }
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
            <div class="nav-links">
                <a href="index.php">HOME</a>
                <a href="about.php" class="active">ABOUT</a>
                <a href="doctors.php">DOCTORS</a>
                <a href="contact.php">CONTACT</a>
                <?php if (isset($_SESSION['patient_id']) || isset($_SESSION['staff_id']) || isset($_SESSION['doctor_id']) || isset($_SESSION['admin_id'])): ?>
                    <a href="dashboard-redirect.php" class="login-btn">DASHBOARD</a>
                <?php else: ?>
                    <a href="patient-login.php" class="login-btn">LOGIN</a>
                <?php endif; ?>
            </div>
        </nav>

        <!-- hero section -->
        <div class="hero-section">
            <h1 class="hero-title">about nexus hospital</h1>
            <p class="hero-subtitle">Where compassionate care meets medical excellence. We've been serving our community for over 25 years with dedication and innovation.</p>
        </div>

        <!-- mission section -->
        <div class="mission-section">
            <div class="mission-content">
                <h2>our mission</h2>
                <p>At Nexus Hospital, we are committed to providing exceptional healthcare services that are accessible, compassionate, and innovative. Our mission is to improve the health and well-being of the communities we serve by delivering patient-centered care of the highest quality.</p>
                <p>We believe in treating the whole person – not just the symptoms – and empowering our patients with the knowledge and support they need to make informed decisions about their health.</p>
                
                <div class="mission-stats">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo number_format($stats['patients']); ?>+</div>
                        <div class="stat-label">patients treated</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?php echo $stats['doctors']; ?></div>
                        <div class="stat-label">specialist doctors</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?php echo $stats['staff']; ?></div>
                        <div class="stat-label">healthcare staff</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?php echo $stats['appointments']; ?></div>
                        <div class="stat-label">appointments this year</div>
                    </div>
                </div>
            </div>
            <div class="mission-image">
                <i class="fas fa-heartbeat"></i>
                <div class="image-quote">"Your health is our priority"</div>
            </div>
        </div>

        <!-- values section -->
        <div class="values-section">
            <h2 class="section-title">our core values</h2>
            <div class="values-grid">
                <div class="value-card">
                    <div class="value-icon">
                        <i class="fas fa-heart"></i>
                    </div>
                    <h3>compassion</h3>
                    <p>We treat every patient with empathy, respect, and kindness, understanding that healthcare is personal.</p>
                </div>
                <div class="value-card">
                    <div class="value-icon">
                        <i class="fas fa-flask"></i>
                    </div>
                    <h3>innovation</h3>
                    <p>We embrace cutting-edge technology and medical advancements to provide the best possible care.</p>
                </div>
                <div class="value-card">
                    <div class="value-icon">
                        <i class="fas fa-hand-holding-heart"></i>
                    </div>
                    <h3>integrity</h3>
                    <p>We uphold the highest ethical standards in all our interactions and medical practices.</p>
                </div>
                <div class="value-card">
                    <div class="value-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <h3>excellence</h3>
                    <p>We strive for excellence in every aspect of patient care, from diagnosis to recovery.</p>
                </div>
            </div>
        </div>

        <!-- departments section -->
        <?php if (!empty($departments)): ?>
        <div class="departments-section">
            <h2 class="section-title">our departments</h2>
            <div class="depts-grid">
                <?php foreach ($departments as $dept): ?>
                <div class="dept-card">
                    <div class="dept-icon">
                        <i class="fas fa-heartbeat"></i>
                    </div>
                    <h3><?php echo htmlspecialchars($dept['department_name']); ?></h3>
                    <p><?php echo htmlspecialchars($dept['description'] ?? 'Providing specialized care with expert medical professionals.'); ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- leadership section -->
        <?php if (!empty($leadership)): ?>
        <div class="leadership-section">
            <h2 class="section-title">medical leadership</h2>
            <div class="leadership-grid">
                <?php foreach ($leadership as $leader): ?>
                <div class="leader-card">
                    <div class="leader-avatar">
                        <i class="fas fa-user-md"></i>
                    </div>
                    <h3>Dr. <?php echo htmlspecialchars($leader['first_name'] . ' ' . $leader['last_name']); ?></h3>
                    <div class="leader-title">Head of <?php echo htmlspecialchars($leader['department_name']); ?></div>
                    <div class="leader-dept"><?php echo htmlspecialchars($leader['specialization']); ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- facilities section -->
        <div class="facilities-section">
            <h2 class="section-title">our facilities</h2>
            <div class="facilities-grid">
                <div class="facility-item">
                    <div class="facility-icon">
                        <i class="fas fa-procedures"></i>
                    </div>
                    <h4>200+ Beds</h4>
                    <p>Including ICU, emergency, and private rooms</p>
                </div>
                <div class="facility-item">
                    <div class="facility-icon">
                        <i class="fas fa-microscope"></i>
                    </div>
                    <h4>Advanced Lab</h4>
                    <p>State-of-the-art diagnostic equipment</p>
                </div>
                <div class="facility-item">
                    <div class="facility-icon">
                        <i class="fas fa-ambulance"></i>
                    </div>
                    <h4>24/7 Emergency</h4>
                    <p>Round-the-clock emergency services</p>
                </div>
                <div class="facility-item">
                    <div class="facility-icon">
                        <i class="fas fa-heartbeat"></i>
                    </div>
                    <h4>Cardiac Center</h4>
                    <p>Comprehensive cardiac care</p>
                </div>
                <div class="facility-item">
                    <div class="facility-icon">
                        <i class="fas fa-brain"></i>
                    </div>
                    <h4>Neurology Unit</h4>
                    <p>Specialized neurological care</p>
                </div>
                <div class="facility-item">
                    <div class="facility-icon">
                        <i class="fas fa-baby"></i>
                    </div>
                    <h4>Pediatrics</h4>
                    <p>Child-friendly healthcare environment</p>
                </div>
            </div>
        </div>

        <!-- cta section -->
        <div class="cta-section">
            <h2>ready to experience exceptional care?</h2>
            <p>Meet our specialists today</p>
            <div class="cta-buttons">
                <!-- <?php if (isset($_SESSION['patient_id'])): ?>
                    <a href="book-appointment.php" class="btn-primary"><i class="fas fa-calendar-plus"></i> book appointment</a>
                <?php else: ?>
                    <a href="patient-login.php" class="btn-primary"><i class="fas fa-sign-in-alt"></i> patient login</a>
                    <a href="register-patient.php" class="btn-secondary"><i class="fas fa-user-plus"></i> register as patient</a>
                <?php endif; ?> -->
            </div>
        </div>

        <!-- footer -->
        <div class="footer">
            <div class="footer-col">
                <h4>Nexus Hospital</h4>
                <p><i class="fas fa-map-marker-alt"></i> Bonamousadi, Douala, Cameroon</p>
                <p><i class="fas fa-phone"></i> +237 123 456 789</p>
                <p><i class="fas fa-envelope"></i> info@nexus.cm</p>
            </div>
            <div class="footer-col">
                <h4>quick links</h4>
                <a href="about.php">about us</a>
                <a href="doctors.php">our doctors</a>
                <a href="departments.php">departments</a>
                <a href="contact.php">contact</a>
            </div>
            <div class="footer-col">
                <h4>for patients</h4>
                <a href="patient-login.php">patient portal</a>
                <a href="book-appointment.php">book appointment</a>
                <a href="faq.php">faq</a>
                <a href="insurance.php">insurance info</a>
            </div>
            <div class="footer-col">
                <h4>follow us</h4>
                <div class="social-links">
                    <a href="#"><i class="fab fa-facebook-f"></i></a>
                    <a href="#"><i class="fab fa-twitter"></i></a>
                    <a href="#"><i class="fab fa-linkedin-in"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                </div>
                <p style="margin-top: 1.5rem;">emergency: +237 999</p>
            </div>
        </div>
        <div class="copyright">
            &copy; <?php echo date('Y'); ?> Nexus Hospital. All rights reserved.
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