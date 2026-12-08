<?php
// appointment-details.php
require_once 'config database.php';

// Check if patient is logged in
if (!isset($_SESSION['patient_id'])) {
    header("Location: patient-login.php");
    exit();
}

$conn = getConnection();
$patient_id = $_SESSION['patient_id'];

// Get appointment ID from URL
$appointment_unique_id = isset($_GET['id']) ? $_GET['id'] : '';
$error = '';

if (empty($appointment_unique_id)) {
    header("Location: my-appointments.php");
    exit();
}

// Fetch appointment details with joins
$query = "
    SELECT 
        a.*,
        d.doctor_id,
        d.first_name as doctor_first,
        d.last_name as doctor_last,
        d.specialization,
        d.experience_years,
        d.phone as doctor_phone,
        d.email as doctor_email,
        d.consultation_fee,
        dept.department_name,
        dept.department_id,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id,
        p.phone as patient_phone,
        p.email as patient_email,
        p.date_of_birth,
        p.insurance_provider,
        p.insurance_policy_number
    FROM appointments a
    JOIN doctors d ON a.doctor_id = d.doctor_id
    JOIN departments dept ON d.department_id = dept.department_id
    JOIN patients p ON a.patient_id = p.patient_id
    WHERE a.appointment_unique_id = ? AND a.patient_id = ?
";

$stmt = $conn->prepare($query);
$stmt->bind_param("si", $appointment_unique_id, $patient_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // Appointment not found or doesn't belong to this patient
    header("Location: my-appointments.php");
    exit();
}

$appointment = $result->fetch_assoc();

// Get billing information for this appointment
$billing_query = "
    SELECT 
        b.*,
        bi.item_id,
        bi.description as item_description,
        bi.quantity,
        bi.unit_price,
        bi.total_price as item_total
    FROM billing b
    LEFT JOIN billing_items bi ON b.invoice_id = bi.invoice_id
    WHERE b.appointment_id = ?
";

$billing_stmt = $conn->prepare($billing_query);
$billing_stmt->bind_param("i", $appointment['appointment_id']);
$billing_stmt->execute();
$billing_result = $billing_stmt->get_result();

$billing = [];
$billing_items = [];
if ($billing_result->num_rows > 0) {
    while ($row = $billing_result->fetch_assoc()) {
        if (!isset($billing['invoice_id'])) {
            $billing = [
                'invoice_id' => $row['invoice_id'],
                'invoice_unique_id' => $row['invoice_unique_id'],
                'total_amount' => $row['total_amount'],
                'insurance_coverage' => $row['insurance_coverage'],
                'amount_paid' => $row['amount_paid'],
                'outstanding_balance' => $row['outstanding_balance'],
                'payment_status' => $row['payment_status']
            ];
        }
        if ($row['item_id']) {
            $billing_items[] = [
                'description' => $row['item_description'],
                'quantity' => $row['quantity'],
                'unit_price' => $row['unit_price'],
                'total' => $row['item_total']
            ];
        }
    }
}

// Handle cancel appointment via AJAX
if (isset($_POST['ajax']) && $_POST['ajax'] === 'cancel_appointment') {
    header('Content-Type: application/json');
    
    $appointment_id = $appointment['appointment_id'];
    
    // Check if appointment can be cancelled (not completed, not already cancelled)
    if (!in_array($appointment['status'], ['scheduled', 'confirmed'])) {
        echo json_encode(['success' => false, 'message' => 'This appointment cannot be cancelled']);
        exit();
    }
    
    $update_query = "UPDATE appointments SET status = 'cancelled' WHERE appointment_id = ?";
    $update = $conn->prepare($update_query);
    $update->bind_param("i", $appointment_id);
    
    if ($update->execute()) {
        // Add to timeline (you could insert into a timeline table if you have one)
        echo json_encode(['success' => true, 'message' => 'Appointment cancelled successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to cancel appointment']);
    }
    exit();
}

// Format data
$appointment_date = new DateTime($appointment['appointment_date']);
$formatted_date = $appointment_date->format('l, F j, Y');
$appointment_time = date('h:i A', strtotime($appointment['appointment_time']));

$doctor_name = 'Dr. ' . $appointment['doctor_first'] . ' ' . $appointment['doctor_last'];
$patient_name = $appointment['patient_first'] . ' ' . $appointment['patient_last'];

// Calculate patient age
$dob = new DateTime($appointment['date_of_birth']);
$today = new DateTime();
$age = $today->diff($dob)->y;

// Format currency (XAF)
function formatXAF($amount) {
    return number_format($amount, 0) . ' XAF';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · appointment details</title>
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

        .details-container {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 50px;
            padding: 3rem;
            box-shadow: 0 50px 100px -30px #00000080;
        }

        .details-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 3rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .details-header h1 {
            font-size: 2.8rem;
            font-weight: 600;
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .status-badge {
            padding: 0.8rem 2rem;
            border-radius: 60px;
            font-size: 1.2rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .status-scheduled, .status-confirmed {
            background: rgba(77, 124, 255, 0.2);
            color: #9bb6ff;
            border: 2px solid #4d7cff;
        }

        .status-checked_in {
            background: rgba(255, 179, 77, 0.2);
            color: #ffb34d;
            border: 2px solid #ffb34d;
        }

        .status-completed {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 2px solid #4ade80;
        }

        .status-cancelled, .status-no_show {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 2px solid #ff6b6b;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .info-card {
            background: rgba(20, 30, 50, 0.4);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 40px;
            padding: 2rem;
        }

        .info-card.full-width {
            grid-column: span 2;
        }

        .info-label {
            color: #8a9fd1;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-label i {
            color: #4d7cff;
        }

        .info-value {
            font-size: 1.8rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .info-sub {
            color: #9aafd4;
            font-size: 1rem;
        }

        .doctor-profile {
            display: flex;
            gap: 2rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .doctor-avatar-large {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2f4d9e, #121f3f);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: #adc4ff;
        }

        .doctor-details h2 {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .doctor-details p {
            color: #9aafd4;
            font-size: 1.1rem;
            margin-bottom: 1rem;
        }

        .specialty-tag {
            background: #26345a;
            padding: 0.4rem 1.5rem;
            border-radius: 40px;
            display: inline-block;
        }

        .timeline {
            margin: 3rem 0;
            position: relative;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 20px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, #4d7cff, #2d3855);
        }

        .timeline-item {
            display: flex;
            gap: 2rem;
            margin-bottom: 2rem;
            position: relative;
        }

        .timeline-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #1e2a44;
            border: 2px solid #4d7cff;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1;
        }

        .timeline-icon i {
            color: #4d7cff;
        }

        .timeline-content {
            flex: 1;
            background: rgba(20, 30, 50, 0.3);
            border-radius: 30px;
            padding: 1.5rem;
        }

        .timeline-content .time {
            color: #8a9fd1;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }

        .timeline-content h4 {
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
        }

        .action-buttons {
            display: flex;
            gap: 1.5rem;
            margin-top: 3rem;
            flex-wrap: wrap;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1.2rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            flex: 1;
            justify-content: center;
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
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1.2rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            flex: 1;
            justify-content: center;
        }

        .btn-secondary:hover {
            border-color: #6e8eff;
            color: white;
        }

        .btn-danger {
            background: transparent;
            border: 2px solid #ff6b6b;
            color: #ffb3b3;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.2rem;
            font-weight: 600;
            padding: 1.2rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            flex: 1;
            justify-content: center;
        }

        .btn-danger:hover {
            background: rgba(255, 107, 107, 0.1);
            border-color: #ff8a8a;
            color: white;
        }

        .bill-summary {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 30px;
            padding: 1.5rem;
            margin-top: 1rem;
            border: 1px solid #3e507a;
        }

        .bill-row {
            display: flex;
            justify-content: space-between;
            padding: 0.8rem 0;
            border-bottom: 1px solid #2a3650;
        }

        .bill-row:last-child {
            border-bottom: none;
        }

        .bill-total {
            font-size: 1.3rem;
            color: white;
            font-weight: 600;
        }

        .no-data {
            color: #8a9fd1;
            font-style: italic;
            padding: 1rem 0;
        }

        @media (max-width: 800px) {
            .info-grid { grid-template-columns: 1fr; }
            .info-card.full-width { grid-column: span 1; }
            .doctor-profile { flex-direction: column; text-align: center; }
            .action-buttons { flex-direction: column; }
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
                    <?php echo htmlspecialchars($patient_name); ?> · 
                    ID: <?php echo htmlspecialchars($appointment['patient_unique_id']); ?>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <!-- BACK TO MY APPOINTMENTS -->
        <a href="my-appointments.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to my appointments
        </a>

        <div class="details-container">
            <div class="details-header">
                <h1>appointment details</h1>
                <div class="status-badge status-<?php echo strtolower($appointment['status']); ?>" id="statusBadge">
                    <?php echo ucfirst($appointment['status']); ?>
                </div>
            </div>

            <div class="info-grid">
                <div class="info-card">
                    <div class="info-label">
                        <i class="far fa-calendar"></i> date & time
                    </div>
                    <div class="info-value" id="apptDateTime"><?php echo $formatted_date; ?></div>
                    <div class="info-sub" id="apptTime"><?php echo $appointment_time; ?></div>
                </div>

                <div class="info-card">
                    <div class="info-label">
                        <i class="fas fa-hashtag"></i> appointment ID
                    </div>
                    <div class="info-value" id="apptId"><?php echo htmlspecialchars($appointment['appointment_unique_id']); ?></div>
                    <div class="info-sub">patient: <span id="apptPatientId"><?php echo htmlspecialchars($appointment['patient_unique_id']); ?></span></div>
                </div>

                <div class="info-card full-width">
                    <div class="info-label">
                        <i class="fas fa-user-md"></i> doctor
                    </div>
                    <div class="doctor-profile">
                        <div class="doctor-avatar-large">
                            <i class="fas fa-user-md"></i>
                        </div>
                        <div class="doctor-details">
                            <h2 id="doctorName"><?php echo htmlspecialchars($doctor_name); ?></h2>
                            <p id="doctorSpecialty"><?php echo htmlspecialchars($appointment['specialization']); ?> · <?php echo $appointment['experience_years']; ?> years experience</p>
                            <span class="specialty-tag" id="doctorDept">Department: <?php echo htmlspecialchars($appointment['department_name']); ?></span>
                        </div>
                    </div>
                </div>

                <div class="info-card full-width">
                    <div class="info-label">
                        <i class="fas fa-pen"></i> reason for visit
                    </div>
                    <div class="info-value" id="apptReason" style="font-size: 1.4rem;"><?php echo htmlspecialchars($appointment['reason']); ?></div>
                </div>

                <div class="info-card full-width">
                    <div class="info-label">
                        <i class="fas fa-file-invoice"></i> billing summary
                    </div>
                    <div class="bill-summary" id="billingInfo">
                        <?php if (empty($billing)): ?>
                            <div class="no-data">No billing information available</div>
                        <?php else: ?>
                            <?php foreach ($billing_items as $item): ?>
                                <div class="bill-row">
                                    <span><?php echo htmlspecialchars($item['description']); ?> (x<?php echo $item['quantity']; ?>)</span>
                                    <span><?php echo formatXAF($item['total']); ?></span>
                                </div>
                            <?php endforeach; ?>
                            <div class="bill-row">
                                <span>subtotal</span>
                                <span><?php echo formatXAF($billing['total_amount']); ?></span>
                            </div>
                            <?php if ($billing['insurance_coverage'] > 0): ?>
                                <div class="bill-row">
                                    <span>insurance coverage</span>
                                    <span>-<?php echo formatXAF($billing['insurance_coverage']); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ($billing['amount_paid'] > 0): ?>
                                <div class="bill-row">
                                    <span>amount paid</span>
                                    <span>-<?php echo formatXAF($billing['amount_paid']); ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="bill-row bill-total">
                                <span>outstanding balance</span>
                                <span><?php echo formatXAF($billing['outstanding_balance']); ?></span>
                            </div>
                            <div class="bill-row">
                                <span>status</span>
                                <span style="color: <?php echo $billing['payment_status'] === 'paid' ? '#4ade80' : '#ffb34d'; ?>;">
                                    <?php echo ucfirst($billing['payment_status']); ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="info-card full-width">
                    <div class="info-label">
                        <i class="fas fa-history"></i> appointment timeline
                    </div>
                    <div class="timeline" id="timeline">
                        <div class="timeline-item">
                            <div class="timeline-icon">
                                <i class="fas fa-check"></i>
                            </div>
                            <div class="timeline-content">
                                <div class="time"><?php echo date('M j, Y H:i', strtotime($appointment['created_at'])); ?></div>
                                <h4>Appointment Booked</h4>
                                <p>Patient booked via online portal</p>
                            </div>
                        </div>
                        
                        <?php if ($appointment['status'] === 'confirmed'): ?>
                        <div class="timeline-item">
                            <div class="timeline-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="timeline-content">
                                <div class="time">Confirmed</div>
                                <h4>Appointment Confirmed</h4>
                                <p>Confirmed by staff</p>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($appointment['status'] === 'checked_in'): ?>
                        <div class="timeline-item">
                            <div class="timeline-icon">
                                <i class="fas fa-sign-in-alt"></i>
                            </div>
                            <div class="timeline-content">
                                <div class="time">Checked In</div>
                                <h4>Patient Checked In</h4>
                                <p>Patient arrived at hospital</p>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($appointment['status'] === 'completed'): ?>
                        <div class="timeline-item">
                            <div class="timeline-icon">
                                <i class="fas fa-check-double"></i>
                            </div>
                            <div class="timeline-content">
                                <div class="time">Completed</div>
                                <h4>Appointment Completed</h4>
                                <p>Consultation finished</p>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($appointment['status'] === 'cancelled'): ?>
                        <div class="timeline-item">
                            <div class="timeline-icon">
                                <i class="fas fa-times"></i>
                            </div>
                            <div class="timeline-content">
                                <div class="time">Cancelled</div>
                                <h4>Appointment Cancelled</h4>
                                <p><?php echo $appointment['cancellation_reason'] ?: 'Cancelled by patient'; ?></p>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ACTION BUTTONS -->
            <div class="action-buttons" id="actionButtons">
                <?php if (in_array($appointment['status'], ['scheduled', 'confirmed'])): ?>
                    <a href="book-appointment.php?reschedule=<?php echo $appointment['appointment_unique_id']; ?>" class="btn-secondary">
                        <i class="fas fa-calendar"></i> reschedule
                    </a>
                    
                    <button class="btn-danger" onclick="cancelAppointment(<?php echo $appointment['appointment_id']; ?>)">
                        <i class="fas fa-times"></i> cancel appointment
                    </button>
                    
                    <?php if (!empty($billing)): ?>
                        <a href="my-bills.php?appointment=<?php echo $appointment['appointment_unique_id']; ?>" class="btn-primary">
                            <i class="fas fa-file-invoice"></i> view bill
                        </a>
                    <?php endif; ?>
                    
                    <a href="my-appointments.php" class="btn-secondary">
                        <i class="fas fa-chevron-left"></i> back to list
                    </a>
                    
                <?php elseif ($appointment['status'] === 'completed'): ?>
                    
                    <?php if (!empty($billing)): ?>
                        <a href="my-bills.php?appointment=<?php echo $appointment['appointment_unique_id']; ?>" class="btn-primary">
                            <i class="fas fa-file-invoice"></i> view bill
                        </a>
                    <?php endif; ?>
                    
                    <a href="book-appointment.php" class="btn-secondary">
                        <i class="fas fa-plus-circle"></i> book new
                    </a>
                    
                    <a href="my-appointments.php" class="btn-secondary">
                        <i class="fas fa-chevron-left"></i> back to list
                    </a>
                    
                <?php else: ?>
                    
                    <a href="book-appointment.php" class="btn-primary">
                        <i class="fas fa-plus-circle"></i> book new appointment
                    </a>
                    
                    <a href="my-appointments.php" class="btn-secondary">
                        <i class="fas fa-chevron-left"></i> back to list
                    </a>
                    
                <?php endif; ?>
            </div>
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

        // Cancel appointment function
        function cancelAppointment(appointmentId) {
            if (!confirm('Are you sure you want to cancel this appointment?')) {
                return;
            }
            
            fetch('appointment-details.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax=cancel_appointment&appointment_id=' + appointmentId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Appointment cancelled successfully');
                    window.location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error cancelling appointment');
                console.error(error);
            });
        }

        // Logout function
        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>