<?php
// my-schedule.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if doctor is logged in (either from old session or new unified session)
if (!isset($_SESSION['doctor_id']) && !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'doctor') {
    header("Location: doctor-login.php");
    exit();
}

$conn = getConnection();

// Get doctor information (handle both old and new session structures)
if (isset($_SESSION['doctor_id'])) {
    $doctor_id = $_SESSION['doctor_id'];
} else {
    $doctor_id = $_SESSION['user_id'];
}

$doctor_query = "SELECT d.*, dept.department_name 
                 FROM doctors d
                 LEFT JOIN departments dept ON d.department_id = dept.department_id
                 WHERE d.doctor_id = ?";
$stmt = $conn->prepare($doctor_query);
$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$doctor_result = $stmt->get_result();
$doctor = $doctor_result->fetch_assoc();

// Get all appointments for this doctor
$appointments_query = "
    SELECT 
        a.*,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.date_of_birth,
        p.patient_unique_id,
        p.phone as patient_phone
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    WHERE a.doctor_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time
";
$stmt = $conn->prepare($appointments_query);
$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$appointments_result = $stmt->get_result();

$appointments = [];
while ($row = $appointments_result->fetch_assoc()) {
    $appointments[] = $row;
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

// Helper function to format date
function formatDate($date) {
    return date('Y-m-d', strtotime($date));
}

// Helper function to get week dates
function getWeekDates($offset = 0) {
    $today = new DateTime();
    $today->modify($offset . ' weeks');
    
    // Get Monday of current week
    $monday = clone $today;
    $monday->modify('monday this week');
    
    $weekDays = [];
    for ($i = 0; $i < 7; $i++) {
        $day = clone $monday;
        $day->modify("+$i days");
        $weekDays[] = $day;
    }
    
    return $weekDays;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · my schedule</title>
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

        .doctor-specialty {
            background: #1e3a4a;
            padding: 0.2rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            margin-left: 10px;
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

        .view-toggle {
            display: flex;
            gap: 0.5rem;
            background: rgba(20, 30, 50, 0.4);
            padding: 0.5rem;
            border-radius: 60px;
            border: 1px solid #2d3855;
        }

        .toggle-btn {
            padding: 0.8rem 2rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            background: transparent;
            border: none;
            color: #9aafd4;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
        }

        .toggle-btn.active {
            background: #2b5bcf;
            color: white;
        }

        .schedule-container {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .week-navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .week-display {
            font-size: 1.5rem;
            font-weight: 500;
            color: #d3e5ff;
        }

        .nav-btn {
            background: transparent;
            border: 1px solid #3f5590;
            color: #c5d5ff;
            padding: 0.8rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .nav-btn:hover {
            border-color: #4db4ff;
            color: white;
        }

        .day-columns {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .day-column {
            background: rgba(20, 30, 50, 0.3);
            border-radius: 30px;
            padding: 1rem;
            min-height: 500px;
        }

        .day-header {
            text-align: center;
            padding: 1rem;
            border-bottom: 1px solid #2a3650;
            margin-bottom: 1rem;
        }

        .day-name {
            font-size: 1.1rem;
            font-weight: 600;
            color: #4db4ff;
        }

        .day-date {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .appointment-card {
            background: rgba(77, 180, 255, 0.1);
            border-left: 3px solid #4db4ff;
            border-radius: 20px;
            padding: 1rem;
            margin-bottom: 1rem;
            cursor: pointer;
            transition: 0.2s;
        }

        .appointment-card:hover {
            background: rgba(77, 180, 255, 0.2);
            transform: translateX(5px);
        }

        .appt-time-small {
            font-size: 0.9rem;
            color: #4db4ff;
            font-weight: 600;
            margin-bottom: 0.3rem;
        }

        .appt-patient-small {
            font-size: 1rem;
            font-weight: 500;
            margin-bottom: 0.2rem;
        }

        .appt-reason-small {
            font-size: 0.8rem;
            color: #9aafd4;
        }

        .list-view {
            display: none;
        }

        .list-view.active {
            display: block;
        }

        .calendar-view {
            display: none;
        }

        .calendar-view.active {
            display: block;
        }

        .appointment-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.2rem;
            border-bottom: 1px solid #2a3650;
            flex-wrap: wrap;
            gap: 1rem;
            cursor: pointer;
            transition: 0.2s;
            border-radius: 20px;
        }

        .appointment-row:hover {
            background: rgba(77, 180, 255, 0.1);
        }

        .appt-date-col {
            min-width: 100px;
        }

        .appt-date-col .day {
            font-size: 1.2rem;
            font-weight: 600;
        }

        .appt-date-col .date {
            color: #9aafd4;
            font-size: 0.9rem;
        }

        .appt-time-col {
            font-size: 1.1rem;
            font-weight: 600;
            color: #4db4ff;
            min-width: 80px;
        }

        .appt-info-col {
            flex: 2;
        }

        .appt-info-col h4 {
            font-size: 1.2rem;
            margin-bottom: 0.2rem;
        }

        .appt-info-col p {
            color: #9aafd4;
        }

        .status-badge {
            padding: 0.4rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .status-scheduled {
            background: rgba(77, 180, 255, 0.1);
            color: #9bb6ff;
            border: 1px solid #4db4ff;
        }

        .status-confirmed {
            background: rgba(77, 180, 255, 0.1);
            color: #9bb6ff;
            border: 1px solid #4db4ff;
        }

        .status-checked_in {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .status-completed {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-cancelled {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
        }

        .action-btn {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            font-size: 0.9rem;
        }

        .action-btn:hover {
            border-color: #4db4ff;
            color: white;
        }

        .filter-select {
            background: rgba(0,0,0,0.3);
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.8rem 1.5rem;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1rem;
            outline: none;
        }

        .filter-select option {
            background: #0b0f1c;
        }

        .empty-message {
            text-align: center;
            padding: 3rem;
            color: #8a9fd1;
            font-style: italic;
        }

        @media (max-width: 1000px) {
            .day-columns {
                grid-template-columns: repeat(1, 1fr);
                gap: 1rem;
            }
            
            .day-column {
                min-height: auto;
            }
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
                <i class="fas fa-stethoscope"></i> NEXUS DOCTOR
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="doctor-badge">
                    <i class="fas fa-user-md"></i>
                    <span>Dr. <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></span>
                    <span class="doctor-specialty"><?php echo htmlspecialchars($doctor['specialization'] ?? 'General'); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <a href="doctor-dashboard.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header">
            <h1>my schedule</h1>
            <div class="view-toggle">
                <button class="toggle-btn active" onclick="switchView('calendar')">calendar</button>
                <button class="toggle-btn" onclick="switchView('list')">list</button>
            </div>
        </div>

        <!-- calendar view -->
        <div id="calendarView" class="schedule-container calendar-view active">
            <div class="week-navigation">
                <button class="nav-btn" onclick="previousWeek()">
                    <i class="fas fa-chevron-left"></i> previous
                </button>
                <div class="week-display" id="weekDisplay"></div>
                <button class="nav-btn" onclick="nextWeek()">
                    next <i class="fas fa-chevron-right"></i>
                </button>
            </div>

            <div class="day-columns" id="calendarDays">
                <!-- dynamic from JavaScript -->
            </div>
        </div>

        <!-- list view -->
        <div id="listView" class="schedule-container list-view">
            <div class="filters" style="display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap;">
                <select class="filter-select" id="statusFilter" onchange="filterList()">
                    <option value="all">all appointments</option>
                    <option value="scheduled">scheduled</option>
                    <option value="confirmed">confirmed</option>
                    <option value="checked_in">checked in</option>
                    <option value="completed">completed</option>
                    <option value="cancelled">cancelled</option>
                </select>
                <select class="filter-select" id="sortFilter" onchange="sortList()">
                    <option value="date_desc">date (newest first)</option>
                    <option value="date_asc">date (oldest first)</option>
                    <option value="name">patient name</option>
                </select>
            </div>

            <div id="listAppointments">
                <!-- dynamic from JavaScript -->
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

        // PHP data passed to JavaScript
        const appointments = <?php echo json_encode($appointments); ?>;
        
        // Current week offset
        let weekOffset = 0;
        let currentFilter = 'all';
        let currentSort = 'date_desc';
        let filteredAppointments = [...appointments];

        function formatDate(dateStr) {
            const date = new Date(dateStr);
            return date.toISOString().split('T')[0];
        }

        function formatDisplayDate(date) {
            return new Date(date).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        }

        function getWeekDates(offset) {
            const today = new Date();
            today.setDate(today.getDate() + (offset * 7));
            
            // Get Monday of current week
            const monday = new Date(today);
            const day = today.getDay();
            const diff = today.getDate() - day + (day === 0 ? -6 : 1);
            monday.setDate(diff);
            
            const weekDays = [];
            for (let i = 0; i < 7; i++) {
                const day = new Date(monday);
                day.setDate(monday.getDate() + i);
                weekDays.push(day);
            }
            
            return weekDays;
        }

        function updateWeekDisplay() {
            const weekDays = getWeekDates(weekOffset);
            const start = formatDisplayDate(weekDays[0]);
            const end = formatDisplayDate(weekDays[6]);
            const year = weekDays[0].getFullYear();
            document.getElementById('weekDisplay').innerText = `${start} - ${end}, ${year}`;
        }

        function renderCalendar() {
            const weekDays = getWeekDates(weekOffset);
            const container = document.getElementById('calendarDays');
            let html = '';

            weekDays.forEach(day => {
                const dateStr = formatDate(day);
                const dayName = day.toLocaleDateString('en-US', { weekday: 'short' });
                const dayDate = day.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                
                const dayAppointments = appointments.filter(a => a.appointment_date === dateStr);

                html += `
                    <div class="day-column">
                        <div class="day-header">
                            <div class="day-name">${dayName}</div>
                            <div class="day-date">${dayDate}</div>
                        </div>
                `;

                if (dayAppointments.length === 0) {
                    html += `<div class="empty-message">no appointments</div>`;
                } else {
                    dayAppointments.forEach(appt => {
                        const patientName = appt.patient_first + ' ' + appt.patient_last;
                        const time = appt.appointment_time.substring(0, 5);
                        html += `
                            <div class="appointment-card" onclick="viewAppointment(${appt.appointment_id})">
                                <div class="appt-time-small">${time}</div>
                                <div class="appt-patient-small">${patientName}</div>
                                <div class="appt-reason-small">${appt.reason || 'Checkup'}</div>
                            </div>
                        `;
                    });
                }

                html += `</div>`;
            });

            container.innerHTML = html;
            updateWeekDisplay();
        }

        function renderListView() {
            const container = document.getElementById('listAppointments');
            
            // Apply filters
            let filtered = [...appointments];
            if (currentFilter !== 'all') {
                filtered = filtered.filter(a => a.status === currentFilter);
            }
            
            // Apply sorting
            if (currentSort === 'date_desc') {
                filtered.sort((a, b) => new Date(b.appointment_date) - new Date(a.appointment_date));
            } else if (currentSort === 'date_asc') {
                filtered.sort((a, b) => new Date(a.appointment_date) - new Date(b.appointment_date));
            } else if (currentSort === 'name') {
                filtered.sort((a, b) => {
                    const nameA = (a.patient_first + ' ' + a.patient_last).toLowerCase();
                    const nameB = (b.patient_first + ' ' + b.patient_last).toLowerCase();
                    return nameA.localeCompare(nameB);
                });
            }
            
            filteredAppointments = filtered;
            
            if (filtered.length === 0) {
                container.innerHTML = '<div class="empty-message">No appointments found</div>';
                return;
            }

            let html = '';
            filtered.forEach(appt => {
                const dateObj = new Date(appt.appointment_date);
                const day = dateObj.toLocaleDateString('en-US', { weekday: 'short' });
                const date = dateObj.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                const patientName = appt.patient_first + ' ' + appt.patient_last;
                const age = appt.date_of_birth ? calculateAge(appt.date_of_birth) : 'N/A';
                const time = appt.appointment_time.substring(0, 5);
                
                const statusClass = 'status-' + appt.status;

                html += `
                    <div class="appointment-row" onclick="viewAppointment(${appt.appointment_id})">
                        <div class="appt-date-col">
                            <div class="day">${day}</div>
                            <div class="date">${date}</div>
                        </div>
                        <div class="appt-time-col">${time}</div>
                        <div class="appt-info-col">
                            <h4>${patientName}</h4>
                            <p>${age} yrs · ${appt.reason || 'Checkup'}</p>
                        </div>
                        <span class="status-badge ${statusClass}">${appt.status.replace('_', ' ')}</span>
                        ${appt.status === 'checked_in' || appt.status === 'waiting' ? 
                            `<button class="action-btn" onclick="event.stopPropagation(); startConsultation(${appt.appointment_id})">
                                start
                            </button>` : ''}
                    </div>
                `;
            });

            container.innerHTML = html;
        }

        function calculateAge(dob) {
            const birthDate = new Date(dob);
            const today = new Date();
            let age = today.getFullYear() - birthDate.getFullYear();
            const monthDiff = today.getMonth() - birthDate.getMonth();
            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
                age--;
            }
            return age;
        }

        function switchView(view) {
            document.querySelectorAll('.toggle-btn').forEach(btn => btn.classList.remove('active'));
            document.querySelectorAll('.calendar-view, .list-view').forEach(v => v.classList.remove('active'));
            
            if (view === 'calendar') {
                document.querySelectorAll('.toggle-btn')[0].classList.add('active');
                document.getElementById('calendarView').classList.add('active');
                renderCalendar();
            } else {
                document.querySelectorAll('.toggle-btn')[1].classList.add('active');
                document.getElementById('listView').classList.add('active');
                renderListView();
            }
        }

        function previousWeek() {
            weekOffset--;
            renderCalendar();
        }

        function nextWeek() {
            weekOffset++;
            renderCalendar();
        }

        function filterList() {
            currentFilter = document.getElementById('statusFilter').value;
            renderListView();
        }

        function sortList() {
            currentSort = document.getElementById('sortFilter').value;
            renderListView();
        }

        function viewAppointment(id) {
            window.location.href = `appointment-details.php?id=${id}`;
        }

        function startConsultation(id) {
            window.location.href = `consultation.php?appointment=${id}`;
        }

        function logout() {
            window.location.href = 'logout.php';
        }

        // Initialize
        renderCalendar();
    </script>
</body>
</html>