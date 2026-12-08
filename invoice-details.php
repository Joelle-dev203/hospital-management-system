<?php
// invoice-details.php
require_once 'config database.php';

// Check if patient is logged in
if (!isset($_SESSION['patient_id'])) {
    header("Location: patient-login.php");
    exit();
}

$conn = getConnection();
$patient_id = $_SESSION['patient_id'];

// Get invoice ID from URL
$invoice_unique_id = isset($_GET['id']) ? $_GET['id'] : '';

if (empty($invoice_unique_id)) {
    header("Location: my-bills.php");
    exit();
}

// Get patient info for header
$patient_query = "SELECT first_name, last_name, patient_unique_id FROM patients WHERE patient_id = ?";
$stmt = $conn->prepare($patient_query);
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$patient_result = $stmt->get_result();
$patient = $patient_result->fetch_assoc();

// Fetch invoice details with joins
$invoice_query = "
    SELECT 
        b.*,
        a.appointment_id,
        a.appointment_unique_id,
        a.appointment_date,
        a.appointment_time,
        a.reason as appointment_reason,
        d.doctor_id,
        d.first_name as doctor_first,
        d.last_name as doctor_last,
        d.specialization,
        dept.department_name,
        p.first_name as patient_first,
        p.last_name as patient_last,
        p.patient_unique_id,
        p.email as patient_email,
        p.phone as patient_phone,
        p.address as patient_address,
        p.insurance_provider,
        p.insurance_policy_number
    FROM billing b
    LEFT JOIN appointments a ON b.appointment_id = a.appointment_id
    LEFT JOIN doctors d ON a.doctor_id = d.doctor_id
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    JOIN patients p ON b.patient_id = p.patient_id
    WHERE b.invoice_unique_id = ? AND b.patient_id = ?
";

$stmt = $conn->prepare($invoice_query);
$stmt->bind_param("si", $invoice_unique_id, $patient_id);
$stmt->execute();
$invoice_result = $stmt->get_result();

if ($invoice_result->num_rows === 0) {
    // Invoice not found or doesn't belong to this patient
    header("Location: my-bills.php");
    exit();
}

$invoice = $invoice_result->fetch_assoc();

// Fetch billing items for this invoice
$items_query = "
    SELECT * FROM billing_items 
    WHERE invoice_id = ?
    ORDER BY item_id
";

$stmt = $conn->prepare($items_query);
$stmt->bind_param("i", $invoice['invoice_id']);
$stmt->execute();
$items_result = $stmt->get_result();

$billing_items = [];
while ($row = $items_result->fetch_assoc()) {
    $billing_items[] = $row;
}

// Format currency function (XAF)
function formatXAF($amount) {
    return number_format($amount, 0) . ' XAF';
}

// Handle payment processing via AJAX
if (isset($_POST['ajax']) && $_POST['ajax'] === 'process_payment') {
    header('Content-Type: application/json');
    
    $payment_method = $_POST['payment_method'];
    $amount = floatval($_POST['amount']);
    
    // Verify invoice belongs to patient and is not already paid
    if ($invoice['payment_status'] === 'paid') {
        echo json_encode(['success' => false, 'message' => 'Invoice already paid']);
        exit();
    }
    
    // Update billing table
    $update_query = "UPDATE billing SET 
                     amount_paid = amount_paid + ?,
                     payment_status = CASE 
                         WHEN (amount_paid + ?) >= (total_amount - insurance_coverage) THEN 'paid'
                         ELSE 'partial'
                     END,
                     payment_method = ?,
                     payment_date = NOW()
                     WHERE invoice_id = ?";
    
    $update = $conn->prepare($update_query);
    $update->bind_param("ddsi", $amount, $amount, $payment_method, $invoice['invoice_id']);
    
    if ($update->execute()) {
        // Recalculate outstanding balance
        $new_outstanding = $invoice['total_amount'] - $invoice['insurance_coverage'] - ($invoice['amount_paid'] + $amount);
        $new_status = $new_outstanding <= 0 ? 'paid' : 'partial';
        
        echo json_encode([
            'success' => true, 
            'message' => 'Payment processed successfully',
            'new_outstanding' => $new_outstanding,
            'new_status' => $new_status
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Payment failed']);
    }
    exit();
}

// Format dates
$invoice_date = new DateTime($invoice['invoice_date']);
$formatted_invoice_date = $invoice_date->format('F j, Y');
$due_date = new DateTime($invoice['due_date']);
$formatted_due_date = $due_date->format('F j, Y');

$doctor_name = 'Dr. ' . ($invoice['doctor_first'] ?? 'N/A') . ' ' . ($invoice['doctor_last'] ?? '');
$patient_name = $invoice['patient_first'] . ' ' . $invoice['patient_last'];

// Calculate if payment section should be shown
$show_payment = in_array($invoice['payment_status'], ['pending', 'partial', 'overdue']) && $invoice['outstanding_balance'] > 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · invoice details</title>
    <!-- same fonts and icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Copy ALL your existing CSS here */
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

        .invoice-container {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 50px;
            padding: 3rem;
            box-shadow: 0 50px 100px -30px #00000080;
        }

        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 3rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .invoice-header h1 {
            font-size: 2.8rem;
            font-weight: 600;
            background: linear-gradient(145deg, #ffffff, #b0ccff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .invoice-status {
            padding: 0.8rem 2rem;
            border-radius: 60px;
            font-size: 1.2rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-paid {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 2px solid #4ade80;
        }

        .status-pending {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 2px solid #ffb34d;
        }

        .status-partial {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 2px solid #ffb34d;
        }

        .status-overdue {
            background: rgba(255, 107, 107, 0.1);
            color: #ffb3b3;
            border: 2px solid #ff6b6b;
        }

        .hospital-info {
            display: flex;
            justify-content: space-between;
            margin-bottom: 3rem;
            padding: 2rem;
            background: rgba(0, 0, 0, 0.2);
            border-radius: 30px;
            flex-wrap: wrap;
            gap: 2rem;
        }

        .hospital-details h2 {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            background: linear-gradient(145deg, #a0e9ff, #6b8cff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .hospital-details p {
            color: #9aafd4;
            margin-bottom: 0.3rem;
        }

        .invoice-meta {
            text-align: right;
        }

        .invoice-meta p {
            margin-bottom: 0.5rem;
            color: #c5d5ff;
        }

        .invoice-meta strong {
            color: white;
            margin-left: 1rem;
        }

        .patient-info {
            background: rgba(20, 30, 50, 0.4);
            border-radius: 30px;
            padding: 2rem;
            margin-bottom: 3rem;
            border: 1px solid rgba(255,255,255,0.05);
        }

        .patient-info h3 {
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            color: #d3e5ff;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
        }

        .info-item .label {
            color: #8a9fd1;
            font-size: 0.9rem;
            text-transform: uppercase;
            margin-bottom: 0.3rem;
        }

        .info-item .value {
            font-size: 1.2rem;
            font-weight: 500;
        }

        .appointment-info {
            background: rgba(20, 30, 50, 0.4);
            border-radius: 30px;
            padding: 2rem;
            margin-bottom: 3rem;
            border: 1px solid rgba(255,255,255,0.05);
            cursor: pointer;
            transition: 0.2s;
        }

        .appointment-info:hover {
            border-color: #4d7cff;
            background: rgba(30, 45, 70, 0.5);
        }

        .appointment-info h3 {
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            color: #d3e5ff;
        }

        .appointment-row {
            display: flex;
            justify-content: space-between;
            padding: 1rem 0;
            border-bottom: 1px solid #2a3650;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .appointment-row:last-child {
            border-bottom: none;
        }

        .charges-table {
            margin: 3rem 0;
        }

        .charges-table h3 {
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            color: #d3e5ff;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 1rem;
            color: #8a9fd1;
            font-weight: 500;
            border-bottom: 2px solid #2d3855;
        }

        td {
            padding: 1rem;
            border-bottom: 1px solid #2a3650;
        }

        .total-row {
            font-size: 1.3rem;
            font-weight: 600;
        }

        .total-row td {
            border-bottom: none;
            padding-top: 2rem;
        }

        .grand-total {
            color: white;
            font-size: 1.5rem;
        }

        .payment-section {
            background: rgba(77, 124, 255, 0.1);
            border: 2px solid #4d7cff;
            border-radius: 40px;
            padding: 2.5rem;
            margin: 3rem 0;
            text-align: center;
        }

        .payment-section h3 {
            font-size: 2rem;
            margin-bottom: 1rem;
        }

        .payment-section .amount {
            font-size: 3.5rem;
            font-weight: 700;
            color: white;
            margin-bottom: 2rem;
        }

        .payment-methods {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
            margin: 2rem 0;
        }

        .payment-method {
            background: rgba(255,255,255,0.05);
            border: 1px solid #3f5590;
            border-radius: 30px;
            padding: 1rem 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            cursor: pointer;
            transition: 0.2s;
        }

        .payment-method:hover {
            border-color: #4d7cff;
            background: rgba(77, 124, 255, 0.1);
        }

        .payment-method.selected {
            border-color: #4d7cff;
            background: rgba(77, 124, 255, 0.2);
        }

        .payment-method i {
            font-size: 1.5rem;
            color: #4d7cff;
        }

        .btn-pay {
            background: linear-gradient(145deg, #2b5bcf, #1f4395);
            border: none;
            color: white;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 1.8rem;
            font-weight: 600;
            padding: 1.5rem 4rem;
            border-radius: 60px;
            cursor: pointer;
            transition: 0.2s;
            width: 100%;
            max-width: 400px;
            margin: 0 auto;
        }

        .btn-pay:hover:not(.disabled) {
            background: linear-gradient(145deg, #346ae8, #2a4db0);
            transform: scale(1.02);
        }

        .btn-pay.disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }

        .action-buttons {
            display: flex;
            gap: 1.5rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        .btn-secondary {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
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
            flex: 1;
            justify-content: center;
        }

        .btn-secondary:hover {
            border-color: #6e8eff;
            color: white;
        }

        .print-btn {
            background: transparent;
            border: 2px solid #8a9fd1;
            color: #c5d5ff;
            padding: 0.8rem 2rem;
            border-radius: 40px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.2s;
        }

        .print-btn:hover {
            border-color: white;
            color: white;
        }

        .error-message {
            background: rgba(255, 107, 107, 0.1);
            border: 1px solid #ff6b6b;
            color: #ffb3b3;
            padding: 1rem;
            border-radius: 40px;
            margin-bottom: 1rem;
            text-align: center;
        }

        @media (max-width: 700px) {
            .invoice-container { padding: 1.5rem; }
            .hospital-info { flex-direction: column; }
            .invoice-meta { text-align: left; }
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

        <!-- BACK TO BILLS -->
        <a href="my-bills.php" class="back-link">
            <i class="fas fa-chevron-left"></i> back to all bills
        </a>

        <div class="invoice-container">
            <!-- INVOICE HEADER -->
            <div class="invoice-header">
                <h1>invoice details</h1>
                <div class="invoice-status status-<?php echo $invoice['payment_status']; ?>" id="invoiceStatus">
                    <?php echo ucfirst($invoice['payment_status']); ?>
                </div>
            </div>

            <!-- HOSPITAL INFO -->
            <div class="hospital-info">
                <div class="hospital-details">
                    <h2>NEXUS HOSPITAL</h2>
                    <p><i class="fas fa-map-marker-alt"></i> 123 Health Avenue, Douala, Cameroon</p>
                    <p><i class="fas fa-phone"></i> +237 123 456 789</p>
                    <p><i class="fas fa-envelope"></i> billing@nexus.cm</p>
                </div>
                <div class="invoice-meta">
                    <p>invoice #: <strong id="invoiceId"><?php echo htmlspecialchars($invoice['invoice_unique_id']); ?></strong></p>
                    <p>date: <strong id="invoiceDate"><?php echo $formatted_invoice_date; ?></strong></p>
                    <p>due date: <strong id="dueDate"><?php echo $formatted_due_date; ?></strong></p>
                </div>
            </div>

            <!-- PATIENT INFO -->
            <div class="patient-info">
                <h3><i class="fas fa-user-circle"></i> patient information</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="label">name</div>
                        <div class="value" id="patientNameInfo"><?php echo htmlspecialchars($patient_name); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">patient ID</div>
                        <div class="value" id="patientId"><?php echo htmlspecialchars($invoice['patient_unique_id']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">email</div>
                        <div class="value" id="patientEmail"><?php echo htmlspecialchars($invoice['patient_email']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">phone</div>
                        <div class="value" id="patientPhone"><?php echo htmlspecialchars($invoice['patient_phone']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="label">insurance</div>
                        <div class="value" id="patientInsurance">
                            <?php echo $invoice['insurance_policy_number'] ?: 'None'; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- APPOINTMENT INFO -->
            <?php if ($invoice['appointment_id']): ?>
            <div class="appointment-info" onclick="viewAppointment('<?php echo $invoice['appointment_unique_id']; ?>')" id="appointmentLink">
                <h3><i class="fas fa-calendar-check"></i> appointment details</h3>
                <div class="appointment-row">
                    <span>appointment ID</span>
                    <span><strong id="appointmentId"><?php echo htmlspecialchars($invoice['appointment_unique_id']); ?></strong></span>
                </div>
                <div class="appointment-row">
                    <span>doctor</span>
                    <span><strong id="doctorName"><?php echo htmlspecialchars($doctor_name); ?></strong></span>
                </div>
                <div class="appointment-row">
                    <span>department</span>
                    <span><strong id="department"><?php echo htmlspecialchars($invoice['department_name'] ?? 'N/A'); ?></strong></span>
                </div>
                <div class="appointment-row">
                    <span>date & time</span>
                    <span><strong id="appointmentDateTime">
                        <?php 
                        if ($invoice['appointment_date']) {
                            $appt_date = new DateTime($invoice['appointment_date']);
                            echo $appt_date->format('F j, Y') . ' · ' . date('h:i A', strtotime($invoice['appointment_time']));
                        } else {
                            echo 'N/A';
                        }
                        ?>
                    </strong></span>
                </div>
                <div class="appointment-row">
                    <span>reason</span>
                    <span><strong id="appointmentReason"><?php echo htmlspecialchars($invoice['appointment_reason'] ?? 'N/A'); ?></strong></span>
                </div>
            </div>
            <?php endif; ?>

            <!-- CHARGES BREAKDOWN -->
            <div class="charges-table">
                <h3><i class="fas fa-receipt"></i> charges breakdown</h3>
                <table>
                    <thead>
                        <tr>
                            <th>description</th>
                            <th>quantity</th>
                            <th>unit price</th>
                            <th>total</th>
                        </tr>
                    </thead>
                    <tbody id="chargesList">
                        <?php 
                        $subtotal = 0;
                        foreach ($billing_items as $item): 
                            $subtotal += $item['total_price'];
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['description']); ?></td>
                            <td><?php echo $item['quantity']; ?></td>
                            <td><?php echo formatXAF($item['unit_price']); ?></td>
                            <td><?php echo formatXAF($item['total_price']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (empty($billing_items)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; color: #8a9fd1;">No itemized charges</td>
                        </tr>
                        <?php endif; ?>
                        
                        <tr>
                            <td colspan="3" style="text-align: right; font-weight: 600;">subtotal</td>
                            <td><?php echo formatXAF($invoice['subtotal']); ?></td>
                        </tr>
                        <?php if ($invoice['insurance_coverage'] > 0): ?>
                        <tr>
                            <td colspan="3" style="text-align: right; color: #4ade80;">insurance coverage</td>
                            <td style="color: #4ade80;">-<?php echo formatXAF($invoice['insurance_coverage']); ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($invoice['amount_paid'] > 0): ?>
                        <tr>
                            <td colspan="3" style="text-align: right; color: #4ade80;">amount paid</td>
                            <td style="color: #4ade80;">-<?php echo formatXAF($invoice['amount_paid']); ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="total-row">
                            <td colspan="3" style="text-align: right; font-size: 1.3rem;">total due</td>
                            <td class="grand-total"><?php echo formatXAF($invoice['outstanding_balance']); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- PAYMENT SECTION -->
            <?php if ($show_payment): ?>
            <div id="paymentSection" class="payment-section">
                <h3>pay now</h3>
                <div class="amount" id="outstandingAmount"><?php echo formatXAF($invoice['outstanding_balance']); ?></div>
                
                <div class="payment-methods">
                    <div class="payment-method selected" onclick="selectPaymentMethod('card')">
                        <i class="fas fa-credit-card"></i>
                        <span>card</span>
                    </div>
                    <div class="payment-method" onclick="selectPaymentMethod('mobile_money')">
                        <i class="fas fa-mobile-alt"></i>
                        <span>mobile money</span>
                    </div>
                    <div class="payment-method" onclick="selectPaymentMethod('cash')">
                        <i class="fas fa-money-bill"></i>
                        <span>cash</span>
                    </div>
                </div>

                <button class="btn-pay" onclick="processPayment()" id="payButton">
                    <i class="fas fa-lock"></i> pay now
                </button>
                <p style="color: #8a9fd1; margin-top: 1rem;">secured by 256-bit encryption</p>
            </div>
            <?php endif; ?>

            <!-- ACTION BUTTONS -->
            <div class="action-buttons">
                <button class="btn-secondary" onclick="downloadInvoice()">
                    <i class="fas fa-download"></i> download PDF
                </button>
                <button class="btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> print
                </button>
                <a href="my-bills.php" class="btn-secondary">
                    <i class="fas fa-chevron-left"></i> back to bills
                </a>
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

        let selectedPaymentMethod = 'card';

        // Select payment method
        function selectPaymentMethod(method) {
            document.querySelectorAll('.payment-method').forEach(m => m.classList.remove('selected'));
            event.target.closest('.payment-method').classList.add('selected');
            selectedPaymentMethod = method;
        }

        // Process payment
        function processPayment() {
            const amount = <?php echo $invoice['outstanding_balance']; ?>;
            
            if (!confirm(`Pay ${formatXAF(amount)} using ${selectedPaymentMethod}?`)) {
                return;
            }
            
            fetch('invoice-details.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax=process_payment&payment_method=' + selectedPaymentMethod + '&amount=' + amount
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Payment successful!');
                    window.location.reload();
                } else {
                    alert('Payment failed: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error processing payment');
                console.error(error);
            });
        }

        // Format XAF (matches PHP function)
        function formatXAF(amount) {
            return amount.toLocaleString('en-US') + ' XAF';
        }

        // View appointment details
        function viewAppointment(appointmentId) {
            if (appointmentId) {
                window.location.href = `appointment-details.php?id=${appointmentId}`;
            }
        }

        // Download invoice (mock)
        function downloadInvoice() {
            alert('Downloading invoice PDF...');
        }

        // Logout
        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>