<?php
// my-bills.php
require_once 'config database.php';

// Check if patient is logged in
if (!isset($_SESSION['patient_id'])) {
    header("Location: patient-login.php");
    exit();
}

$conn = getConnection();
$patient_id = $_SESSION['patient_id'];

// Get patient info
$patient_query = "SELECT first_name, last_name, patient_unique_id FROM patients WHERE patient_id = ?";
$stmt = $conn->prepare($patient_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$patient_result = $stmt->get_result();
$patient = $patient_result->fetch_assoc();

// Check for specific appointment filter from URL
$highlight_appointment = isset($_GET['appointment']) ? $_GET['appointment'] : '';

// Get all bills for this patient with appointment details
$bills_query = "
    SELECT 
        b.*,
        a.appointment_unique_id,
        a.appointment_date,
        a.appointment_time,
        d.first_name as doctor_first,
        d.last_name as doctor_last,
        d.specialization,
        dept.department_name
    FROM billing b
    LEFT JOIN appointments a ON b.appointment_id = a.appointment_id
    LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    WHERE b.patient_id = ?
    ORDER BY b.invoice_date DESC
";

$stmt = $conn->prepare($bills_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$bills_result = $stmt->get_result();

$bills = [];
$totals = [
    'total_billed' => 0,
    'total_paid' => 0,
    'total_pending' => 0,
    'total_overdue' => 0,
    'count_paid' => 0,
    'count_pending' => 0,
    'count_overdue' => 0
];

while ($row = $bills_result->fetch_assoc()) {
    $bills[] = $row;
    
    // Calculate totals
    $totals['total_billed'] += $row['total_amount'];
    
    if ($row['payment_status'] === 'paid') {
        $totals['total_paid'] += $row['total_amount'];
        $totals['count_paid']++;
    } elseif ($row['payment_status'] === 'pending') {
        $totals['total_pending'] += $row['outstanding_balance'];
        $totals['count_pending']++;
    } elseif ($row['payment_status'] === 'overdue') {
        $totals['total_overdue'] += $row['outstanding_balance'];
        $totals['count_overdue']++;
    }
}

// Format currency function (XAF)
function formatXAF($amount) {
    return number_format($amount, 0) . ' XAF';
}

// Calculate paid percentage
$paid_percentage = $totals['total_billed'] > 0 
    ? round(($totals['total_paid'] / $totals['total_billed']) * 100) 
    : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · my bills</title>
    <!-- same fonts and icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Copy ALL your existing CSS here - exactly as you had it */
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
            max-width: 1300px;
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

        .bills-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 3rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .bills-header h1 {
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
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1rem 2.5rem;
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

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .summary-card {
            background: rgba(20, 30, 50, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.8rem;
            border-left: 4px solid;
        }

        .summary-card.total { border-left-color: #4d7cff; }
        .summary-card.paid { border-left-color: #4ade80; }
        .summary-card.pending { border-left-color: #ffb34d; }
        .summary-card.overdue { border-left-color: #ff6b6b; }

        .summary-label {
            color: #9aafd4;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
        }

        .summary-value {
            font-size: 2.5rem;
            font-weight: 600;
        }

        .summary-sub {
            color: #8a9fd1;
            margin-top: 0.5rem;
        }

        .filters {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .filter-btn {
            background: transparent;
            border: 1px solid #3f5590;
            color: #c5d5ff;
            padding: 0.8rem 2rem;
            border-radius: 40px;
            cursor: pointer;
            transition: 0.2s;
            font-size: 1rem;
        }

        .filter-btn.active {
            background: #2b5bcf;
            border-color: #4d7cff;
            color: white;
        }

        .filter-btn:hover {
            border-color: #6e8eff;
            color: white;
        }

        .bills-list {
            display: flex;
            flex-direction: column;
            gap: 1.2rem;
            margin-bottom: 3rem;
        }

        .bill-card {
            background: rgba(15, 25, 45, 0.6);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 30px;
            padding: 1.8rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1.5rem;
            transition: 0.2s;
            cursor: pointer;
        }

        .bill-card:hover {
            border-color: rgba(77, 124, 255, 0.3);
            background: rgba(25, 40, 65, 0.7);
            transform: translateY(-2px);
        }

        .bill-left {
            display: flex;
            gap: 2rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .bill-icon {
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

        .bill-info h3 {
            font-size: 1.4rem;
            margin-bottom: 0.3rem;
        }

        .bill-info p {
            color: #9aafd4;
            margin-bottom: 0.5rem;
        }

        .bill-meta {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .bill-meta span {
            background: #26345a;
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.9rem;
        }

        .bill-right {
            text-align: right;
        }

        .bill-amount {
            font-size: 2rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .bill-status {
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            font-size: 0.9rem;
            font-weight: 600;
            display: inline-block;
        }

        .status-paid {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .status-pending {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .status-overdue {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 1px solid #ff6b6b;
        }

        .empty-state {
            text-align: center;
            padding: 5rem 2rem;
            background: rgba(20, 30, 50, 0.3);
            border-radius: 50px;
            border: 2px dashed #2d3855;
        }

        .empty-state i {
            font-size: 4rem;
            color: #3f5590;
            margin-bottom: 1.5rem;
        }

        .empty-state h3 {
            font-size: 2rem;
            margin-bottom: 1rem;
        }

        .empty-state p {
            color: #9aafd4;
            margin-bottom: 2rem;
        }

        @media (max-width: 700px) {
            .bill-card { flex-direction: column; align-items: flex-start; }
            .bill-right { text-align: left; }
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
                <i class="fas fa-stethoscope"></i> NEXUS
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="patient-badge">
                    <i class="fas fa-user-circle"></i> 
                    <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?> · 
                    ID: <?php echo htmlspecialchars($patient['patient_unique_id']); ?>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <!-- BACK TO APPOINTMENTS -->
        <a href="my-appointments.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to appointments
        </a>

        <div class="bills-header">
            <h1>my bills</h1>
            <!-- <a href="book-appointment.php" class="btn-primary">
                <i class="fas fa-plus-circle"></i> book new
            </a> -->
        </div>

        <!-- BILLING SUMMARY CARDS with XAF currency -->
        <div class="summary-cards">
            <div class="summary-card total">
                <div class="summary-label">total billed</div>
                <div class="summary-value" id="totalBilled"><?php echo formatXAF($totals['total_billed']); ?></div>
                <div class="summary-sub">lifetime</div>
            </div>
            <div class="summary-card paid">
                <div class="summary-label">paid</div>
                <div class="summary-value" id="totalPaid"><?php echo formatXAF($totals['total_paid']); ?></div>
                <div class="summary-sub"><?php echo $paid_percentage; ?>% paid</div>
            </div>
            <div class="summary-card pending">
                <div class="summary-label">pending</div>
                <div class="summary-value" id="totalPending"><?php echo formatXAF($totals['total_pending']); ?></div>
                <div class="summary-sub"><?php echo $totals['count_pending']; ?> invoices</div>
            </div>
            <div class="summary-card overdue">
                <div class="summary-label">overdue</div>
                <div class="summary-value" id="totalOverdue"><?php echo formatXAF($totals['total_overdue']); ?></div>
                <div class="summary-sub"><?php echo $totals['count_overdue']; ?> invoices</div>
            </div>
        </div>

        <!-- FILTER BUTTONS -->
        <div class="filters">
            <button class="filter-btn active" onclick="filterBills('all')">all bills</button>
            <button class="filter-btn" onclick="filterBills('paid')">paid</button>
            <button class="filter-btn" onclick="filterBills('pending')">pending</button>
            <button class="filter-btn" onclick="filterBills('overdue')">overdue</button>
        </div>

        <!-- BILLS LIST -->
        <div class="bills-list" id="billsList">
            <?php if (empty($bills)): ?>
                <div class="empty-state">
                    <i class="fas fa-file-invoice"></i>
                    <h3>no bills found</h3>
                    <p>your billing history will appear here</p>
                    <!-- <a href="book-appointment.php" class="btn-primary">book an appointment</a> -->
                </div>
            <?php else: ?>
                <?php foreach ($bills as $bill): 
                    $dateObj = new DateTime($bill['invoice_date']);
                    $formattedDate = $dateObj->format('M j, Y');
                    
                    $doctor_name = 'Dr. ' . ($bill['doctor_first'] ?? 'N/A') . ' ' . ($bill['doctor_last'] ?? '');
                    $department = $bill['department_name'] ?? 'General';
                    
                    $statusClass = $bill['payment_status'] === 'paid' ? 'status-paid' : 
                                   ($bill['payment_status'] === 'pending' ? 'status-pending' : 'status-overdue');
                    
                    $amount = $bill['payment_status'] === 'paid' ? $bill['total_amount'] : $bill['outstanding_balance'];
                    
                    // Highlight if coming from appointment
                    $highlight = ($highlight_appointment && $bill['appointment_unique_id'] === $highlight_appointment) ? 'style="border: 2px solid #4d7cff;"' : '';
                ?>
                    <div class="bill-card" onclick="viewBillDetails('<?php echo $bill['invoice_unique_id']; ?>')" <?php echo $highlight; ?>>
                        <div class="bill-left">
                            <div class="bill-icon">
                                <i class="fas fa-file-invoice"></i>
                            </div>
                            <div class="bill-info">
                                <h3><?php echo htmlspecialchars($doctor_name); ?></h3>
                                <p><?php echo htmlspecialchars($department); ?> · <?php echo $formattedDate; ?></p>
                                <div class="bill-meta">
                                    <span><i class="far fa-calendar"></i> due: <?php echo $bill['due_date']; ?></span>
                                    <span><i class="fas fa-hashtag"></i> <?php echo htmlspecialchars($bill['invoice_unique_id']); ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="bill-right">
                            <div class="bill-amount"><?php echo formatXAF($amount); ?></div>
                            <span class="bill-status <?php echo $statusClass; ?>"><?php echo ucfirst($bill['payment_status']); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
    <script>
        // Three.js background (same as before)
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

        // Filter bills function (client-side filtering)
        function filterBills(filter) {
            document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            const cards = document.querySelectorAll('.bill-card');
            const emptyState = document.querySelector('.empty-state');
            
            let visibleCount = 0;
            
            cards.forEach(card => {
                const statusElem = card.querySelector('.bill-status');
                if (!statusElem) return;
                
                const status = statusElem.textContent.trim().toLowerCase();
                
                if (filter === 'all' || status === filter) {
                    card.style.display = 'flex';
                    visibleCount++;
                } else {
                    card.style.display = 'none';
                }
            });
            
            // Show/hide empty state message
            const billsList = document.getElementById('billsList');
            let emptyMsg = document.querySelector('.empty-state');
            
            if (visibleCount === 0 && cards.length > 0) {
                if (!emptyMsg) {
                    const msg = document.createElement('div');
                    msg.className = 'empty-state';
                    msg.innerHTML = `
                        <i class="fas fa-file-invoice"></i>
                        <h3>no ${filter} bills</h3>
                        <p>no bills match this filter</p>
                    `;
                    billsList.appendChild(msg);
                }
            } else {
                if (emptyMsg && cards.length > 0) emptyMsg.remove();
            }
        }

        // View bill details
        function viewBillDetails(invoiceId) {
            window.location.href = `invoice-details.php?id=${invoiceId}`;
        }

        // Logout
        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>