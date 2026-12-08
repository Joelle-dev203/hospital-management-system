<?php
// patient-search.php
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

// Get staff information for header
$staff_query = "SELECT first_name, last_name, role FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($staff_query);
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff_result = $stmt->get_result();
$staff = $staff_result->fetch_assoc();

// Handle AJAX search requests
if (isset($_GET['ajax']) && $_GET['ajax'] === 'search') {
    header('Content-Type: application/json');
    
    $search = isset($_GET['q']) ? '%' . $_GET['q'] . '%' : '%%';
    $age_range = $_GET['age_range'] ?? 'all';
    $gender = $_GET['gender'] ?? 'all';
    $insurance = $_GET['insurance'] ?? 'all';
    $last_visit = $_GET['last_visit'] ?? 'all';
    
    $query = "SELECT 
                patient_id,
                patient_unique_id,
                first_name,
                last_name,
                date_of_birth,
                gender,
                phone,
                email,
                insurance_policy_number,
                (SELECT COUNT(*) FROM appointments WHERE patient_id = p.patient_id) as total_visits,
                (SELECT MAX(appointment_date) FROM appointments WHERE patient_id = p.patient_id) as last_visit_date
              FROM patients p
              WHERE (first_name LIKE ? OR last_name LIKE ? OR CONCAT(first_name, ' ', last_name) LIKE ? 
                     OR patient_unique_id LIKE ? OR phone LIKE ? OR email LIKE ?)";
    
    $params = [$search, $search, $search, $search, $search, $search];
    $types = "ssssss";
    
    // Add age filter
    if ($age_range !== 'all') {
        $today = date('Y-m-d');
        switch ($age_range) {
            case '0-18':
                $query .= " AND TIMESTAMPDIFF(YEAR, date_of_birth, '$today') BETWEEN 0 AND 18";
                break;
            case '19-35':
                $query .= " AND TIMESTAMPDIFF(YEAR, date_of_birth, '$today') BETWEEN 19 AND 35";
                break;
            case '36-50':
                $query .= " AND TIMESTAMPDIFF(YEAR, date_of_birth, '$today') BETWEEN 36 AND 50";
                break;
            case '51+':
                $query .= " AND TIMESTAMPDIFF(YEAR, date_of_birth, '$today') >= 51";
                break;
        }
    }
    
    // Add gender filter
    if ($gender !== 'all') {
        $query .= " AND gender = ?";
        $params[] = $gender;
        $types .= "s";
    }
    
    // Add insurance filter
    if ($insurance !== 'all') {
        if ($insurance === 'yes') {
            $query .= " AND insurance_policy_number IS NOT NULL AND insurance_policy_number != ''";
        } else {
            $query .= " AND (insurance_policy_number IS NULL OR insurance_policy_number = '')";
        }
    }
    
    // Add last visit filter
    if ($last_visit !== 'all') {
        $days = intval($last_visit);
        $query .= " AND patient_id IN (
                    SELECT DISTINCT patient_id 
                    FROM appointments 
                    WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                  )";
        $params[] = $days;
        $types .= "i";
    }
    
    $query .= " ORDER BY first_name, last_name LIMIT 50";
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $patients = [];
    while ($row = $result->fetch_assoc()) {
        $age = $row['date_of_birth'] ? date_diff(date_create($row['date_of_birth']), date_create('today'))->y : 'N/A';
        $patients[] = [
            'id' => $row['patient_unique_id'],
            'patient_id' => $row['patient_id'],
            'name' => $row['first_name'] . ' ' . $row['last_name'],
            'age' => $age,
            'gender' => $row['gender'],
            'phone' => $row['phone'],
            'email' => $row['email'],
            'insurance' => $row['insurance_policy_number'],
            'totalVisits' => $row['total_visits'] ?? 0,
            'lastVisit' => $row['last_visit_date']
        ];
    }
    
    echo json_encode($patients);
    exit();
}

// Handle sorting request
if (isset($_GET['ajax']) && $_GET['ajax'] === 'sort') {
    header('Content-Type: application/json');
    
    $criteria = $_GET['criteria'] ?? 'name';
    $patients_json = $_GET['patients'] ?? '[]';
    $patients = json_decode($patients_json, true);
    
    if ($criteria === 'name') {
        usort($patients, function($a, $b) {
            return strcmp($a['name'], $b['name']);
        });
    } elseif ($criteria === 'recent') {
        usort($patients, function($a, $b) {
            return strtotime($b['lastVisit'] ?? '1970-01-01') - strtotime($a['lastVisit'] ?? '1970-01-01');
        });
    } elseif ($criteria === 'oldest') {
        usort($patients, function($a, $b) {
            return strtotime($a['lastVisit'] ?? '1970-01-01') - strtotime($b['lastVisit'] ?? '1970-01-01');
        });
    }
    
    echo json_encode($patients);
    exit();
}

$conn->close();

// Helper function to calculate age
function calculateAge($dob) {
    if (!$dob) return 'N/A';
    $birthDate = new DateTime($dob);
    $today = new DateTime();
    $age = $today->diff($birthDate);
    return $age->y;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · patient search</title>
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

        .staff-badge {
            background: rgba(79, 131, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(110, 175, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .staff-badge i {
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

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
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
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
        }

        .search-section {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 50px;
            padding: 2.5rem;
            margin-bottom: 3rem;
        }

        .search-box {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .search-input-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 60px;
            padding: 0.2rem 1.5rem;
            transition: 0.2s;
            min-width: 300px;
        }

        .search-input-wrapper:hover, .search-input-wrapper:focus-within {
            border-color: #4f7bff;
            background: rgba(20, 40, 70, 0.5);
        }

        .search-input-wrapper i {
            color: #5f7bbf;
            font-size: 1.2rem;
            margin-right: 12px;
        }

        .search-input-wrapper input {
            background: transparent;
            border: none;
            padding: 1.2rem 0;
            width: 100%;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.1rem;
            outline: none;
        }

        .search-input-wrapper input::placeholder {
            color: #44567a;
        }

        .btn-search {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.1rem;
            font-weight: 600;
            padding: 0 3rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-search:hover {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
        }

        .advanced-filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #2a3650;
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

        .results-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .results-count {
            color: #9aafd4;
            font-size: 1.1rem;
        }

        .patient-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .patient-card {
            background: rgba(15, 25, 45, 0.6);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 1.8rem;
            transition: 0.2s;
            cursor: pointer;
        }

        .patient-card:hover {
            border-color: #4d7cff;
            background: rgba(25, 40, 65, 0.8);
            transform: translateY(-2px);
        }

        .patient-header {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .patient-avatar {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #adc4ff;
        }

        .patient-name h3 {
            font-size: 1.4rem;
            margin-bottom: 0.3rem;
        }

        .patient-id {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .patient-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding: 1rem 0;
            border-top: 1px solid #2a3650;
            border-bottom: 1px solid #2a3650;
        }

        .detail-item .label {
            color: #8a9fd1;
            font-size: 0.8rem;
            text-transform: uppercase;
        }

        .detail-item .value {
            font-size: 1rem;
            font-weight: 500;
        }

        .patient-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .last-visit {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .view-btn {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            font-size: 0.9rem;
        }

        .view-btn:hover {
            border-color: #4d7cff;
            color: white;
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
            background: #2b5bcf;
            border-color: #4d7cff;
            color: white;
        }

        .page-btn:hover {
            border-color: #4d7cff;
            color: white;
        }

        .no-results {
            text-align: center;
            padding: 5rem 2rem;
            background: rgba(20, 30, 50, 0.3);
            border-radius: 50px;
            border: 2px dashed #2d3855;
            grid-column: 1 / -1;
        }

        .no-results i {
            font-size: 4rem;
            color: #3f5590;
            margin-bottom: 1.5rem;
        }

        .no-results h3 {
            font-size: 2rem;
            margin-bottom: 1rem;
        }

        .no-results p {
            color: #9aafd4;
            margin-bottom: 2rem;
        }

        .loading-spinner {
            text-align: center;
            padding: 3rem;
            grid-column: 1 / -1;
        }

        .loading-spinner i {
            font-size: 3rem;
            color: #4d7cff;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        @media (max-width: 700px) {
            .search-box { flex-direction: column; }
            .btn-search { padding: 1rem; }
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
                <i class="fas fa-stethoscope"></i> NEXUS STAFF
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="staff-badge">
                    <i class="fas fa-user-tie"></i>
                    <span><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <a href="staff-dashboard.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header">
            <h1>patient search</h1>
            <a href="register-patient.php" class="btn-primary">
                <i class="fas fa-user-plus"></i> register new
            </a>
        </div>

        <!-- search section -->
        <div class="search-section">
            <div class="search-box">
                <div class="search-input-wrapper">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="search by name, ID, phone, or email..." onkeyup="if(event.key === 'Enter') searchPatients()">
                </div>
                <button class="btn-search" onclick="searchPatients()">search</button>
            </div>

            <div class="advanced-filters">
                <div class="filter-group">
                    <label>age range</label>
                    <select class="filter-select" id="filterAge">
                        <option value="all">all ages</option>
                        <option value="0-18">0-18 years</option>
                        <option value="19-35">19-35 years</option>
                        <option value="36-50">36-50 years</option>
                        <option value="51+">51+ years</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>gender</label>
                    <select class="filter-select" id="filterGender">
                        <option value="all">all</option>
                        <option value="M">male</option>
                        <option value="F">female</option>
                        <option value="O">other</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>insurance</label>
                    <select class="filter-select" id="filterInsurance">
                        <option value="all">all</option>
                        <option value="yes">insured</option>
                        <option value="no">uninsured</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>last visit</label>
                    <select class="filter-select" id="filterLastVisit">
                        <option value="all">any time</option>
                        <option value="7">last 7 days</option>
                        <option value="30">last 30 days</option>
                        <option value="90">last 90 days</option>
                        <option value="365">last year</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- results -->
        <div class="results-header">
            <div class="results-count" id="resultsCount">Loading patients...</div>
            <select class="filter-select" style="width: auto;" id="sortSelect" onchange="sortResults(this.value)">
                <option value="name">sort by name</option>
                <option value="recent">most recent</option>
                <option value="oldest">oldest first</option>
            </select>
        </div>

        <div class="patient-grid" id="patientGrid">
            <div class="loading-spinner">
                <i class="fas fa-circle-notch"></i>
                <p style="margin-top: 1rem;">Loading patients...</p>
            </div>
        </div>

        <!-- pagination (simplified - can be enhanced later) -->
        <div class="pagination">
            <button class="page-btn"><i class="fas fa-chevron-left"></i></button>
            <button class="page-btn active">1</button>
            <button class="page-btn">2</button>
            <button class="page-btn">3</button>
            <button class="page-btn"><i class="fas fa-chevron-right"></i></button>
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

        let currentPatients = [];

        // Initial load
        document.addEventListener('DOMContentLoaded', function() {
            searchPatients();
        });

        function searchPatients() {
            const searchTerm = document.getElementById('searchInput').value;
            const ageRange = document.getElementById('filterAge').value;
            const gender = document.getElementById('filterGender').value;
            const insurance = document.getElementById('filterInsurance').value;
            const lastVisit = document.getElementById('filterLastVisit').value;
            
            document.getElementById('patientGrid').innerHTML = `
                <div class="loading-spinner">
                    <i class="fas fa-circle-notch"></i>
                    <p style="margin-top: 1rem;">Searching...</p>
                </div>
            `;
            
            const url = `patient-search.php?ajax=search&q=${encodeURIComponent(searchTerm)}&age_range=${ageRange}&gender=${gender}&insurance=${insurance}&last_visit=${lastVisit}`;
            
            fetch(url)
                .then(response => response.json())
                .then(patients => {
                    currentPatients = patients;
                    displayPatients(patients);
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('patientGrid').innerHTML = `
                        <div class="no-results">
                            <i class="fas fa-exclamation-circle"></i>
                            <h3>error loading patients</h3>
                            <p>please try again</p>
                        </div>
                    `;
                });
        }

        function displayPatients(patients) {
            const grid = document.getElementById('patientGrid');
            document.getElementById('resultsCount').innerText = `${patients.length} patients found`;
            
            if (patients.length === 0) {
                grid.innerHTML = `
                    <div class="no-results">
                        <i class="fas fa-user-slash"></i>
                        <h3>no patients found</h3>
                        <p>try adjusting your search criteria</p>
                        <button class="btn-primary" onclick="clearSearch()">clear filters</button>
                    </div>
                `;
                return;
            }

            let html = '';
            patients.forEach(patient => {
                const lastVisitDate = patient.lastVisit ? new Date(patient.lastVisit).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'No visits';
                
                html += `
                    <div class="patient-card" onclick="viewPatient('${patient.id}')">
                        <div class="patient-header">
                            <div class="patient-avatar">
                                <i class="fas fa-user-circle"></i>
                            </div>
                            <div class="patient-name">
                                <h3>${patient.name}</h3>
                                <div class="patient-id">${patient.id}</div>
                            </div>
                        </div>
                        <div class="patient-details">
                            <div class="detail-item">
                                <div class="label">age/gender</div>
                                <div class="value">${patient.age} / ${patient.gender}</div>
                            </div>
                            <div class="detail-item">
                                <div class="label">phone</div>
                                <div class="value">${patient.phone || 'N/A'}</div>
                            </div>
                            <div class="detail-item">
                                <div class="label">insurance</div>
                                <div class="value">${patient.insurance || 'none'}</div>
                            </div>
                            <div class="detail-item">
                                <div class="label">visits</div>
                                <div class="value">${patient.totalVisits}</div>
                            </div>
                        </div>
                        <div class="patient-footer">
                            <div class="last-visit">
                                <i class="far fa-calendar"></i> last: ${lastVisitDate}
                            </div>
                            <button class="view-btn" onclick="event.stopPropagation(); viewPatient('${patient.id}')">
                                view profile
                            </button>
                        </div>
                    </div>
                `;
            });
            
            grid.innerHTML = html;
        }

        function clearSearch() {
            document.getElementById('searchInput').value = '';
            document.getElementById('filterAge').value = 'all';
            document.getElementById('filterGender').value = 'all';
            document.getElementById('filterInsurance').value = 'all';
            document.getElementById('filterLastVisit').value = 'all';
            searchPatients();
        }

        function sortResults(criteria) {
            if (currentPatients.length === 0) return;
            
            const sorted = [...currentPatients];
            if (criteria === 'name') {
                sorted.sort((a, b) => a.name.localeCompare(b.name));
            } else if (criteria === 'recent') {
                sorted.sort((a, b) => {
                    if (!a.lastVisit) return 1;
                    if (!b.lastVisit) return -1;
                    return new Date(b.lastVisit) - new Date(a.lastVisit);
                });
            } else if (criteria === 'oldest') {
                sorted.sort((a, b) => {
                    if (!a.lastVisit) return 1;
                    if (!b.lastVisit) return -1;
                    return new Date(a.lastVisit) - new Date(b.lastVisit);
                });
            }
            
            displayPatients(sorted);
        }

        function viewPatient(patientId) {
            window.location.href = `patient-profile.php?id=${patientId}`;
        }

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>