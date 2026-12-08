<?php
// index.php - Home page
require_once 'config database.php';

// You can add dynamic data here later
// For example, fetch stats from database
$conn = getConnection();

// Get counts for display
$patients_count = 0;
$doctors_count = 0;
$departments = [];

// Get patients count
$result = $conn->query("SELECT COUNT(*) as total FROM patients");
if ($result) {
    $row = $result->fetch_assoc();
    $patients_count = $row['total'];
}

// Get doctors count
$result = $conn->query("SELECT COUNT(*) as total FROM doctors WHERE status = 'active'");
if ($result) {
    $row = $result->fetch_assoc();
    $doctors_count = $row['total'];
}

// Get departments for display
$result = $conn->query("SELECT department_name FROM departments LIMIT 5");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $departments[] = $row['department_name'];
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus  · beyond care</title>
    <!-- Google Fonts for that wow factor -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome 6 (free) -->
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
            overflow-x: hidden;
            line-height: 1.5;
        }

        /* ===== immersive canvas background (3D particles) ===== */
        #canvas-bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            z-index: 0;
            pointer-events: none; /* so UI stays clickable */
        }

        /* ===== main content layer ===== */
        .content {
            position: relative;
            z-index: 5;
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem 4rem;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            backdrop-filter: blur(0px); /* no blur — we want sharp text over motion */
        }

        /* ===== navigation ===== */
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
            letter-spacing: -0.02em;
            background: linear-gradient(130deg, #a0e9ff, #6b8cff, #c084fc);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo i {
            font-size: 2.2rem;
            background: none;
            color: #5f9df3;
            background: radial-gradient(circle at 30% 30%, #91c9ff, #3d71c0);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .nav-links {
            display: flex;
            gap: 3rem;
            align-items: center;
        }

        .nav-links a {
            text-decoration: none;
            color: #cbd5f0;
            font-weight: 500;
            font-size: 1.1rem;
            transition: 0.2s;
            letter-spacing: -0.01em;
            border-bottom: 2px solid transparent;
            padding-bottom: 6px;
        }

        .nav-links a:hover {
            color: white;
            border-bottom-color: #5f9df3;
        }

        .emergency-badge {
            background: rgba(255, 75, 75, 0.15);
            padding: 0.6rem 1.3rem;
            border-radius: 40px;
            border: 1px solid rgba(255, 120, 120, 0.3);
            font-size: 0.9rem;
            font-weight: 600;
            backdrop-filter: blur(4px);
            color: #ffb3b3;
            cursor: pointer;
        }

        .emergency-badge i {
            margin-right: 8px;
            color: #ff5e5e;
        }

        /* ===== hero section – the real wow ===== */
        .hero {
            display: flex;
            flex: 1;
            align-items: center;
            gap: 3rem;
            margin: 1rem 0 3rem 0;
            flex-wrap: wrap;
        }

        .hero-left {
            flex: 1.2;
            min-width: 340px;
        }

        .hero-left h1 {
            font-size: 4.2rem;
            font-weight: 600;
            line-height: 1.1;
            letter-spacing: -0.02em;
            background: linear-gradient(145deg, #ffffff, #c6dcff, #a9c9ff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 1.5rem;
        }

        .hero-left .highlight {
            background: linear-gradient(145deg, #75c7ff, #b47cff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            display: inline-block;
        }

        .hero-desc {
            font-size: 1.25rem;
            color: #a2b9e6;
            max-width: 550px;
            margin-bottom: 2.5rem;
            border-left: 4px solid #3e7bff;
            padding-left: 1.8rem;
        }

        .role-cards {
            display: flex;
            gap: 1.5rem;
            flex-wrap: wrap;
            margin: 2.5rem 0 2rem;
        }

        .role-card {
            background: rgba(18, 25, 45, 0.6);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 42px;
            padding: 1rem 2rem 1rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 1.2rem;
            transition: 0.2s ease-in-out;
            cursor: pointer;
            box-shadow: 0 25px 40px -15px rgba(0, 0, 0, 0.5);
            text-decoration: none;
            color: inherit;
        }

        .role-card:hover {
            transform: translateY(-8px) scale(1.02);
            border-color: rgba(110, 175, 255, 0.5);
            background: rgba(28, 40, 65, 0.8);
            box-shadow: 0 35px 50px -15px #1d4aff40;
        }

        .role-icon {
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: linear-gradient(135deg, #204e8a, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: #b1d0ff;
        }

        .role-card span {
            font-size: 1.5rem;
            font-weight: 600;
            color: white;
            margin-right: 10px;
        }

        .role-card small {
            font-size: 0.9rem;
            color: #92abda;
            display: block;
            font-weight: 400;
        }

        .hero-right {
            flex: 1;
            min-width: 300px;
            position: relative;
        }

        .floating-visual {
            background: rgba(10, 20, 40, 0.3);
            backdrop-filter: blur(5px);
            border-radius: 40px;
            padding: 2rem 2rem;
            border: 1px solid rgba(255, 255, 255, 0.05);
            box-shadow: 0 40px 70px -10px #00000080;
            transform: rotate(1deg);
        }

        .floating-visual h3 {
            font-size: 1.8rem;
            font-weight: 400;
            color: #d3e5ff;
            margin-bottom: 1.8rem;
        }

        .stat-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        .stat-item {
            background: rgba(255,255,255,0.02);
            border-radius: 28px;
            padding: 1.2rem;
            border: 1px solid #2d3855;
        }

        .stat-number {
            font-size: 2.2rem;
            font-weight: 700;
            color: white;
        }

        .stat-label {
            color: #a1b5dc;
        }

        .badge-new {
            background: #2f6aff;
            border-radius: 50px;
            padding: 0.2rem 1rem;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 0.8rem;
            vertical-align: middle;
            text-transform: uppercase;
        }

        /* ===== quick access panels (like login tiles) ===== */
        .access-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.5rem;
            margin: 4rem 0 2rem;
        }

        .access-tile {
            background: rgba(14, 21, 40, 0.6);
            backdrop-filter: blur(8px);
            border-radius: 30px;
            padding: 1.8rem 1.5rem;
            border: 1px solid #2d374f;
            transition: 0.2s;
            cursor: pointer;
            text-align: center;
            border-bottom: 4px solid transparent;
            text-decoration: none;
            color: inherit;
            display: block;
        }

        .access-tile:hover {
            border-bottom-color: #4d7cff;
            background: rgba(28, 40, 65, 0.8);
            border-color: #4c70ba;
            transform: translateY(-4px);
        }

        .access-tile i {
            font-size: 2.6rem;
            background: linear-gradient(145deg, #90bcff, #4066c9);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 1rem;
        }

        .access-tile h4 {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 0.3rem;
        }

        .access-tile p {
            color: #93a9d4;
            font-size: 0.9rem;
        }

        /* ===== footer / cosmic touch ===== */
        .footer-note {
            margin-top: 3rem;
            padding: 1.8rem 0;
            display: flex;
            justify-content: space-between;
            color: #6374a0;
            border-top: 1px solid rgba(255,255,255,0.03);
            font-size: 0.95rem;
        }

        /* responsive quirks */
        @media (max-width: 1000px) {
            .content { padding: 2rem; }
            .hero-left h1 { font-size: 3rem; }
            .access-grid { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 700px) {
            .navbar { flex-direction: column; gap: 1rem; }
            .hero-left h1 { font-size: 2.5rem; }
            .access-grid { grid-template-columns: 1fr; }
        }

        /* glowing orbs in background (additional) */
        .glow-spot {
            position: fixed;
            width: 60vmax;
            height: 60vmax;
            border-radius: 50%;
            background: radial-gradient(circle at 30% 30%, rgba(40, 90, 210, 0.15), transparent 70%);
            top: -10vh;
            right: -10vw;
            z-index: 1;
            pointer-events: none;
        }
        .glow-spot2 {
            left: -10vw;
            bottom: -10vh;
            width: 50vmax;
            height: 50vmax;
            background: radial-gradient(circle, rgba(150, 80, 255, 0.1), transparent 70%);
            position: fixed;
            border-radius: 50%;
            z-index: 1;
        }
    </style>
</head>
<body>
    <!-- 3D particle canvas (interactive background) -->
    <canvas id="canvas-bg"></canvas>
    <!-- static glow orbs for depth -->
    <div class="glow-spot"></div>
    <div class="glow-spot2"></div>

    <div class="content">
        <nav class="navbar">
            <div class="logo">
                <i class="fas fa-stethoscope"></i> SMART CARE 
            </div>
            <div class="nav-links">
                <a href="index.php">HOME</a>
                <a href="about.php">ABOUT</a>
                <a href="#">DOCTORS</a>
                <a href="#">CONTACT</a>
                <!-- <div class="emergency-badge" onclick="window.location.href='tel:+1888999NEXUS';">
                    <i class="fas fa-exclamation-triangle"></i> 24/7 EMERGENCY
                </div> -->
            </div>
        </nav>

        <!-- hero area -->
        <div class="hero">
            <div class="hero-left">
                <h1>
                    where health<br>
                    meets <span class="highlight">intelligence</span><br>
                    & beyond.
                </h1>
                <div class="hero-desc">
                    <i class="fas fa-quote-left" style="opacity: 0.5; margin-right: 6px;"></i>
                    The first hospital with an integrated neural booking ecosystem. 
                    Seamless access for patients, staff, and doctors.
                </div>
                <!-- role selection cards with CORRECT PHP LINKS -->
                <div class="role-cards">
                    <!-- PATIENT CARD - links to patient-login.php -->
                    <a href="patients-register.php" class="role-card">
                        <div class="role-icon"><i class="fas fa-user-injured"></i></div>
                        <div>
                            <span>Patient</span>
                            <small>book · view · pay</small>
                        </div>
                    </a>
                    <!-- STAFF CARD - links to staff-login.php -->
                    <a href="staff-login.php" class="role-card">
                        <div class="role-icon"><i class="fas fa-user-md"></i></div>
                        <div>
                            <span>Staff</span>
                            <small>manage · schedule</small>
                        </div>
                    </a>
                    <!-- DOCTOR CARD - links to doctor-login.php
                    <a href="doctor-login.php" class="role-card">
                        <div class="role-icon"><i class="fas fa-stethoscope"></i></div>
                        <div>
                            <span>Doctor</span>
                            <small>patients · history</small>
                        </div>
                    </a> -->
                </div>
            </div>
            <div class="hero-right">
                <div class="floating-visual">
                    <h3><i class="fas fa-chart-line" style="color: #5f9df3;"></i> live hospital pulse</h3>
                    <div class="stat-grid">
                        <div class="stat-item">
                            <div class="stat-number"><?php echo number_format($patients_count ?: 2481); ?> <span style="font-size: 1rem;">+129</span></div>
                            <div class="stat-label">patients today</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number"><?php echo $doctors_count ?: 47; ?></div>
                            <div class="stat-label">available doctors</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number">12 <span style="font-size: 1rem;">min</span></div>
                            <div class="stat-label">avg. wait time</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number">⭐ 4.98</div>
                            <div class="stat-label">patient rating</div>
                        </div>
                    </div>
                    <p style="margin-top: 2rem; color: #9ab3ed; font-size: 0.95rem;">
                        <i class="fas fa-circle" style="color: #3eff9e; font-size: 0.6rem;"></i> 8 staff members online now
                    </p>
                </div>
            </div>
        </div>

        <!-- quick login / role tiles with CORRECT PHP LINKS -->
        <div class="access-grid">
            <!-- PATIENT TILE -->
            <a href="patients-register.php" class="access-tile">
                <i class="fas fa-procedures"></i>
                <h4>Patient</h4>
                <p>book appointment, view bills</p>
            </a>
            <!-- STAFF TILE -->
            <a href="staff-login.php" class="access-tile">
                <i class="fas fa-id-badge"></i>
                <h4>Staff</h4>
                <p>doctors, nurses, reception, lab, pharmacy</p>
            </a>
            <!-- DOCTOR TILE
            <a href="doctor-login.php" class="access-tile">
                <i class="fas fa-user-md"></i>
                <h4>Doctor</h4>
                <p>schedule & patient history</p>
            </a> -->
            <!-- ADMIN TILE -->
            <a href="admin-login.php" class="access-tile">
                <i class="fas fa-shield-alt"></i>
                <h4>Admin</h4>
                <p>manage doctors, departments</p>
            </a>
        </div>

        <!-- extra feature: department quick peek (dynamic from database) -->
        <div style="display: flex; gap: 1.2rem; flex-wrap: wrap; margin: 1.2rem 0;">
            <?php foreach ($departments as $dept): ?>
            <span style="background: #1a2542; padding: 0.5rem 1.8rem; border-radius: 40px;">
                <i class="fas fa-heartbeat" style="color: #ff7b7b;"></i> <?php echo htmlspecialchars($dept); ?>
            </span>
            <?php endforeach; ?>
            <span style="background: #253059; padding: 0.5rem 1.8rem; border-radius: 40px;">
                <i class="fas fa-plus-circle"></i> <?php echo count($departments); ?> departments
            </span>
        </div>

        <div class="footer-note">
            <span>© 2026 NEXUS HOSPITAL — infinite care, zero boundaries</span>
            <span><i class="fas fa-cloud-moon"></i> integrated with patients · doctors · billing tables</span>
        </div>
    </div>

    <!-- three.js particle system -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script>
        (function initThree() {
            const canvas = document.getElementById('canvas-bg');
            const scene = new THREE.Scene();
            scene.background = null;

            const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
            camera.position.z = 30;

            const renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true });
            renderer.setSize(window.innerWidth, window.innerHeight);
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));

            const particlesGeometry = new THREE.BufferGeometry();
            const particlesCount = 1800;
            const posArray = new Float32Array(particlesCount * 3);
            const colorArray = new Float32Array(particlesCount * 3);

            for(let i = 0; i < particlesCount * 3; i += 3) {
                posArray[i] = (Math.random() - 0.5) * 80;
                posArray[i+1] = (Math.random() - 0.5) * 50;
                posArray[i+2] = (Math.random() - 0.5) * 40;
                
                const r = 0.4 + 0.6 * Math.random(); 
                const g = 0.6 + 0.4 * Math.random();
                const b = 1.0;
                colorArray[i] = r * 0.6;
                colorArray[i+1] = g * 0.5;
                colorArray[i+2] = 1.0;
            }

            particlesGeometry.setAttribute('position', new THREE.BufferAttribute(posArray, 3));
            particlesGeometry.setAttribute('color', new THREE.BufferAttribute(colorArray, 3));

            const particlesMaterial = new THREE.PointsMaterial({
                size: 0.25,
                vertexColors: true,
                transparent: true,
                opacity: 0.7,
                blending: THREE.AdditiveBlending,
                sizeAttenuation: true
            });

            const particlesMesh = new THREE.Points(particlesGeometry, particlesMaterial);
            scene.add(particlesMesh);

            const starGeo = new THREE.BufferGeometry();
            const starPos = new Float32Array(600 * 3);
            for (let i=0; i<600*3; i+=3) {
                starPos[i] = (Math.random()-0.5)*200;
                starPos[i+1] = (Math.random()-0.5)*200;
                starPos[i+2] = (Math.random()-0.5)*200 - 50;
            }
            starGeo.setAttribute('position', new THREE.BufferAttribute(starPos, 3));
            const starMat = new THREE.PointsMaterial({color: 0xffffff, size: 0.15, transparent: true, opacity: 0.3, blending: THREE.AdditiveBlending});
            const stars = new THREE.Points(starGeo, starMat);
            scene.add(stars);

            let mouseX = 0, mouseY = 0;
            document.addEventListener('mousemove', (e) => {
                mouseX = (e.clientX / window.innerWidth) * 2 - 1;
                mouseY = -(e.clientY / window.innerHeight) * 2 + 1;
            });

            function animate() {
                requestAnimationFrame(animate);
                particlesMesh.rotation.y += 0.0002;
                particlesMesh.rotation.x += 0.0001;
                stars.rotation.y += 0.0001;
                particlesMesh.rotation.y += mouseX * 0.0002;
                particlesMesh.rotation.x += mouseY * 0.0002;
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