<?php
// pharmacy-dispense.php
require_once 'config database.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if pharmacist is logged in
if (!isset($_SESSION['staff_id'])) {
    header("Location: staff-login.php");
    exit();
}

$conn = getConnection();

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$staff_id = $_SESSION['staff_id'];

// Get pharmacist information
$pharmacist_query = "SELECT first_name, last_name FROM staff WHERE staff_id = ?";
$stmt = $conn->prepare($pharmacist_query);
if ($stmt === false) {
    die("Error preparing pharmacist query: " . $conn->error);
}
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$pharmacist_result = $stmt->get_result();
$pharmacist = $pharmacist_result->fetch_assoc();
$pharmacist_name = $pharmacist['first_name'] . ' ' . $pharmacist['last_name'];

// Get prescription ID from URL
$prescription_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Handle AJAX request for searching prescriptions
if (isset($_POST['ajax']) && $_POST['ajax'] === 'search_prescriptions') {
    header('Content-Type: application/json');
    
    $search = mysqli_real_escape_string($conn, $_POST['search']);
    
    $query = "
        SELECT 
            p.*,
            pt.first_name as patient_first,
            pt.last_name as patient_last,
            pt.patient_unique_id,
            CONCAT(d.first_name, ' ', d.last_name) as doctor_name
        FROM prescriptions p
        JOIN patients pt ON p.patient_id = pt.patient_id
        JOIN doctors d ON p.doctor_id = d.doctor_id
        WHERE (p.prescription_unique_id LIKE ? 
            OR pt.first_name LIKE ? 
            OR pt.last_name LIKE ?
            OR p.medication_name LIKE ?)
        AND p.status = 'active'
        ORDER BY p.prescribed_date DESC
        LIMIT 10
    ";
    
    $search_param = "%$search%";
    $stmt = $conn->prepare($query);
    if ($stmt === false) {
        echo json_encode(['success' => false, 'message' => 'Database error']);
        exit();
    }
    $stmt->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $prescriptions = [];
    while ($row = $result->fetch_assoc()) {
        $prescriptions[] = [
            'id' => $row['prescription_id'],
            'unique_id' => $row['prescription_unique_id'],
            'patient_name' => $row['patient_first'] . ' ' . $row['patient_last'],
            'patient_id' => $row['patient_unique_id'],
            'medication' => $row['medication_name'],
            'dosage' => $row['dosage'],
            'doctor' => $row['doctor_name'],
            'date' => date('M j, Y', strtotime($row['prescribed_date']))
        ];
    }
    
    echo json_encode(['success' => true, 'prescriptions' => $prescriptions]);
    exit();
}

// Handle dispense action
$message = '';
$message_type = '';
$bill_number = '';
$dispensed_data = null;

if (isset($_POST['process_dispense'])) {
    $prescription_id = intval($_POST['prescription_id']);
    $pharmacist_notes = mysqli_real_escape_string($conn, $_POST['pharmacist_notes'] ?? '');
    $total_amount = floatval($_POST['total_amount'] ?? 0);
    
    // Get medications data for receipt
    $medications = $_POST['medications'] ?? [];
    $quantities = $_POST['quantities'] ?? [];
    $prices = $_POST['prices'] ?? [];
    
    $medications_data = [];
    for ($i = 0; $i < count($medications); $i++) {
        if (!empty($medications[$i])) {
            $medications_data[] = [
                'name' => $medications[$i],
                'qty' => $quantities[$i] ?? 1,
                'price' => $prices[$i] ?? 0,
                'subtotal' => ($quantities[$i] ?? 1) * ($prices[$i] ?? 0)
            ];
        }
    }
    
    // Check what status values are allowed
    $status_check = $conn->query("SHOW COLUMNS FROM prescriptions LIKE 'status'");
    $status_column = $status_check->fetch_assoc();
    
    // Default to 'completed' if 'dispensed' is not available
    $new_status = 'completed';
    
    // If it's an ENUM, check if 'dispensed' is allowed
    if (strpos($status_column['Type'], 'enum') !== false) {
        if (strpos($status_column['Type'], 'dispensed') !== false) {
            $new_status = 'dispensed';
        }
    }
    
    // Update prescription
    $update_query = "UPDATE prescriptions SET status = ? WHERE prescription_id = ?";
    $stmt = $conn->prepare($update_query);
    
    if ($stmt === false) {
        $message = "Error: " . $conn->error;
        $message_type = "error";
    } else {
        $stmt->bind_param("si", $new_status, $prescription_id);
        
        if ($stmt->execute()) {
            $bill_number = 'RXB-' . date('Ymd') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
            
            // Get patient and prescription details for receipt
            $info_query = "
                SELECT 
                    p.*,
                    pt.first_name as patient_first,
                    pt.last_name as patient_last,
                    pt.patient_unique_id,
                    CONCAT(d.first_name, ' ', d.last_name) as doctor_name
                FROM prescriptions p
                JOIN patients pt ON p.patient_id = pt.patient_id
                JOIN doctors d ON p.doctor_id = d.doctor_id
                WHERE p.prescription_id = ?
            ";
            $stmt2 = $conn->prepare($info_query);
            $stmt2->bind_param("i", $prescription_id);
            $stmt2->execute();
            $result = $stmt2->get_result();
            $pres_info = $result->fetch_assoc();
            
            $dispensed_data = [
                'bill_number' => $bill_number,
                'date' => date('Y-m-d H:i:s'),
                'patient_name' => $pres_info['patient_first'] . ' ' . $pres_info['patient_last'],
                'patient_id' => $pres_info['patient_unique_id'],
                'doctor_name' => $pres_info['doctor_name'],
                'pharmacist' => $pharmacist_name,
                'medications' => $medications_data,
                'total' => $total_amount,
                'notes' => $pharmacist_notes
            ];
            
            $message = "Prescription marked as " . $new_status . " successfully! Bill #: " . $bill_number;
            $message_type = "success";
        } else {
            $message = "Error: " . $stmt->error;
            $message_type = "error";
        }
    }
}

// Get prescription details if ID provided
$selected_prescription = null;
if ($prescription_id > 0 && !isset($_POST['process_dispense'])) {
    $query = "
        SELECT 
            p.*,
            pt.first_name as patient_first,
            pt.last_name as patient_last,
            pt.patient_unique_id,
            pt.date_of_birth,
            pt.phone as patient_phone,
            CONCAT(d.first_name, ' ', d.last_name) as doctor_name,
            TIMESTAMPDIFF(YEAR, pt.date_of_birth, CURDATE()) as patient_age
        FROM prescriptions p
        JOIN patients pt ON p.patient_id = pt.patient_id
        JOIN doctors d ON p.doctor_id = d.doctor_id
        WHERE p.prescription_id = ? AND p.status = 'active'
    ";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $prescription_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $selected_prescription = $result->fetch_assoc();
        }
    }
}

// Get recent active prescriptions
$recent_query = "
    SELECT 
        p.*,
        pt.first_name as patient_first,
        pt.last_name as patient_last,
        pt.patient_unique_id,
        CONCAT(d.first_name, ' ', d.last_name) as doctor_name
    FROM prescriptions p
    JOIN patients pt ON p.patient_id = pt.patient_id
    JOIN doctors d ON p.doctor_id = d.doctor_id
    WHERE p.status = 'active'
    ORDER BY p.prescribed_date DESC
    LIMIT 10
";
$recent_result = $conn->query($recent_query);

$recent_prescriptions = [];
if ($recent_result && $recent_result->num_rows > 0) {
    while ($row = $recent_result->fetch_assoc()) {
        $recent_prescriptions[] = $row;
    }
}

$conn->close();

// Helper function
function formatDate($date) {
    if (!$date) return 'N/A';
    return date('M j, Y', strtotime($date));
}

function formatCurrency($amount) {
    return number_format($amount, 0) . ' XAF';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Hospital · pharmacy dispensing</title>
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

        .pharmacist-badge {
            background: rgba(77, 180, 255, 0.15);
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            border: 1px solid rgba(77, 180, 255, 0.3);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .pharmacist-badge i {
            color: #4db4ff;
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

        .search-section {
            background: rgba(8, 15, 30, 0.4);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 50px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .search-box {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .input-wrapper {
            display: flex;
            align-items: center;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 40px;
            padding: 0.2rem 1.5rem;
            transition: 0.2s;
            flex: 1;
        }

        .input-wrapper:hover, .input-wrapper:focus-within {
            border-color: #4db4ff;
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

        .search-results {
            margin-top: 1rem;
            background: rgba(15, 25, 45, 0.8);
            border-radius: 30px;
            padding: 1rem;
            max-height: 300px;
            overflow-y: auto;
        }

        .search-item {
            padding: 1rem;
            border-bottom: 1px solid #2a3650;
            cursor: pointer;
            transition: 0.2s;
        }

        .search-item:hover {
            background: rgba(77, 180, 255, 0.1);
        }

        .search-item:last-child {
            border-bottom: none;
        }

        .badge {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .badge-pending {
            background: rgba(255, 179, 77, 0.1);
            color: #ffb34d;
            border: 1px solid #ffb34d;
        }

        .badge-dispensed {
            background: rgba(74, 222, 128, 0.1);
            color: #86efac;
            border: 1px solid #4ade80;
        }

        .prescription-card {
            background: rgba(8, 15, 30, 0.6);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .patient-info {
            background: rgba(77, 180, 255, 0.1);
            border: 1px solid #4db4ff;
            border-radius: 60px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .patient-avatar {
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

        .patient-details h2 {
            font-size: 1.5rem;
            margin-bottom: 0.2rem;
        }

        .patient-details p {
            color: #9aafd4;
        }

        .prescription-details {
            background: rgba(20, 30, 50, 0.4);
            border-radius: 30px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .detail-row {
            display: flex;
            padding: 0.5rem 0;
            border-bottom: 1px solid #2a3650;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .detail-label {
            width: 120px;
            color: #9aafd4;
        }

        .detail-value {
            flex: 1;
            font-weight: 500;
        }

        .billing-section {
            background: rgba(20, 30, 50, 0.4);
            border-radius: 30px;
            padding: 1.5rem;
            margin: 2rem 0;
        }

        .billing-table {
            width: 100%;
            border-collapse: collapse;
            margin: 1rem 0;
        }

        .billing-table th {
            text-align: left;
            padding: 0.8rem;
            color: #9aafd4;
            border-bottom: 2px solid #2d3855;
        }

        .billing-table td {
            padding: 0.8rem;
            border-bottom: 1px solid #2a3650;
        }

        .billing-table input {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 30px;
            padding: 0.5rem 1rem;
            color: white;
            width: 100%;
        }

        .billing-table input:focus {
            border-color: #4db4ff;
            outline: none;
        }

        .add-row-btn {
            background: transparent;
            border: 2px solid #4db4ff;
            color: #4db4ff;
            padding: 0.5rem 1.5rem;
            border-radius: 40px;
            cursor: pointer;
            margin-top: 1rem;
        }

        .add-row-btn:hover {
            background: rgba(77, 180, 255, 0.1);
        }

        .remove-btn {
            background: transparent;
            border: none;
            color: #ff6b6b;
            cursor: pointer;
            font-size: 1.2rem;
        }

        .grand-total {
            font-size: 1.5rem;
            color: #4db4ff;
            text-align: right;
            margin-top: 1rem;
            padding: 1rem;
            border-top: 2px solid #4db4ff;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            color: #9aafd4;
            margin-bottom: 0.5rem;
        }

        .form-group textarea {
            width: 100%;
            padding: 1rem;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #2a3650;
            border-radius: 30px;
            color: white;
            min-height: 100px;
        }

        .form-group textarea:focus {
            border-color: #4db4ff;
            outline: none;
        }

        .form-actions {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        .btn-primary {
            background: linear-gradient(145deg, #2b7bcf, #1f5595);
            border: none;
            color: white;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            flex: 1;
            font-size: 1.1rem;
        }

        .btn-primary:hover {
            background: linear-gradient(145deg, #348ae8, #2a65b0);
        }

        .btn-secondary {
            background: transparent;
            border: 2px solid #3f5590;
            color: #c5d5ff;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            flex: 1;
            text-decoration: none;
            text-align: center;
            font-size: 1.1rem;
        }

        .btn-secondary:hover {
            border-color: #4db4ff;
            color: white;
        }

        .btn-preview {
            background: #4db4ff;
            border: none;
            color: white;
            padding: 1rem 2rem;
            border-radius: 60px;
            cursor: pointer;
            flex: 1;
            font-size: 1.1rem;
        }

        .btn-preview:hover {
            background: #2a7bcf;
        }

        .recent-list {
            background: rgba(8, 15, 30, 0.4);
            border-radius: 40px;
            padding: 1.5rem;
        }

        .recent-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid #2a3650;
            cursor: pointer;
        }

        .recent-item:hover {
            background: rgba(77, 180, 255, 0.1);
        }

        .recent-item:last-child {
            border-bottom: none;
        }

        .empty-message {
            text-align: center;
            padding: 2rem;
            color: #8a9fd1;
            font-style: italic;
        }

        /* Message styles */
        .message {
            padding: 1rem 2rem;
            border-radius: 40px;
            margin-bottom: 2rem;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .message-success {
            background: rgba(74, 222, 128, 0.1);
            border: 1px solid #4ade80;
            color: #86efac;
        }

        .message-error {
            background: rgba(255, 107, 107, 0.1);
            border: 1px solid #ff6b6b;
            color: #ffb3b3;
        }

        .btn-print {
            background: #4ade80;
            color: #0b0f1c;
            padding: 0.5rem 1.5rem;
            border: none;
            border-radius: 40px;
            cursor: pointer;
            font-size: 1rem;
        }

        .btn-print:hover {
            background: #22c55e;
        }

        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            color: black;
            border-radius: 40px;
            padding: 2rem;
            max-width: 800px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .modal-header h2 {
            color: #0b0f1c;
        }

        .close-btn {
            background: transparent;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
        }

        .receipt {
            font-family: 'Courier New', monospace;
        }

        .receipt-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .receipt-header h2 {
            color: #0b0f1c;
            margin-bottom: 0.5rem;
        }

        .receipt-details {
            margin-bottom: 1.5rem;
            padding: 1rem 0;
            border-top: 1px dashed #ccc;
            border-bottom: 1px dashed #ccc;
        }

        .receipt-table {
            width: 100%;
            border-collapse: collapse;
            margin: 1rem 0;
        }

        .receipt-table th {
            text-align: left;
            padding: 0.5rem;
            border-bottom: 1px solid #000;
        }

        .receipt-table td {
            padding: 0.5rem;
            border-bottom: 1px solid #eee;
        }

        .receipt-table tr:last-child td {
            border-bottom: none;
        }

        .receipt-total {
            text-align: right;
            font-size: 1.2rem;
            font-weight: bold;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 2px solid #000;
        }

        .receipt-footer {
            text-align: center;
            margin-top: 2rem;
            font-size: 0.9rem;
            color: #666;
        }

        .modal-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        @media print {
            body * {
                visibility: hidden;
            }
            .modal-content, .modal-content * {
                visibility: visible;
            }
            .modal-content {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                background: white;
            }
            .modal-header, .modal-buttons {
                display: none;
            }
        }
    </style>
</head>
<body>
    <canvas id="canvas-bg"></canvas>
    <div class="glow-spot"></div>
    <div class="glow-spot2"></div>

    <!-- Receipt Preview Modal -->
    <div class="modal" id="receiptModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>receipt preview</h2>
                <button class="close-btn" onclick="closeModal()">&times;</button>
            </div>
            <div id="receiptContent" class="receipt"></div>
            <div class="modal-buttons">
                <button class="btn-secondary" onclick="closeModal()">close</button>
                <button class="btn-primary" onclick="printReceipt()">print receipt</button>
            </div>
        </div>
    </div>

    <div class="content">
        <!-- navigation -->
        <nav class="navbar no-print">
            <div class="logo">
                <i class="fas fa-stethoscope"></i> NEXUS PHARMACY
            </div>
            <div style="display: flex; gap: 1rem; align-items: center;">
                <div class="pharmacist-badge">
                    <i class="fas fa-user-md"></i>
                    <span><?php echo htmlspecialchars($pharmacist_name); ?></span>
                </div>
                <div class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> logout
                </div>
            </div>
        </nav>

        <a href="pharmacy-dashboard.php" class="back-link no-print">
            <i class="fas fa-chevron-left"></i> back to dashboard
        </a>

        <div class="page-header no-print">
            <h1>pharmacy dispensing</h1>
        </div>

        <!-- Search Section -->
        <div class="search-section no-print">
            <h3 style="margin-bottom: 1rem;">search prescriptions</h3>
            <div class="search-box">
                <div class="input-wrapper">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search by prescription ID, patient name, or medication..." onkeyup="searchPrescriptions()">
                </div>
            </div>
            <div id="searchResults" class="search-results" style="display: none;"></div>
        </div>

        <?php if ($message): ?>
            <div class="message message-<?php echo $message_type; ?> no-print">
                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
                <?php if ($message_type === 'success' && $dispensed_data): ?>
                    <button class="btn-print" onclick="showReceipt(<?php echo htmlspecialchars(json_encode($dispensed_data)); ?>)">
                        <i class="fas fa-eye"></i> view receipt
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($selected_prescription): ?>
            <!-- Main Form -->
            <form class="prescription-card no-print" method="POST" action="" id="dispenseForm">
                <input type="hidden" name="prescription_id" value="<?php echo $selected_prescription['prescription_id']; ?>">
                <input type="hidden" name="total_amount" id="totalAmount" value="0">

                <div class="patient-info">
                    <div class="patient-avatar">
                        <i class="fas fa-user-circle"></i>
                    </div>
                    <div class="patient-details">
                        <h2><?php echo htmlspecialchars($selected_prescription['patient_first'] . ' ' . $selected_prescription['patient_last']); ?></h2>
                        <p><?php echo htmlspecialchars($selected_prescription['patient_unique_id']); ?> · <?php echo $selected_prescription['patient_age']; ?> yrs · <?php echo htmlspecialchars($selected_prescription['patient_phone']); ?></p>
                    </div>
                </div>

                <div class="prescription-details">
                    <div class="detail-row">
                        <span class="detail-label">Medication:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($selected_prescription['medication_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Dosage:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($selected_prescription['dosage']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Frequency:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($selected_prescription['frequency']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Doctor:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($selected_prescription['doctor_name']); ?></span>
                    </div>
                    <?php if ($selected_prescription['instructions']): ?>
                    <div class="detail-row">
                        <span class="detail-label">Instructions:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($selected_prescription['instructions']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Billing Table -->
                <div class="billing-section">
                    <h3 style="margin-bottom: 1rem; color: #4db4ff;">medications & pricing</h3>
                    
                    <table class="billing-table">
                        <thead>
                            <tr>
                                <th>medication</th>
                                <th>qty</th>
                                <th>price (XAF)</th>
                                <th>subtotal</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="billingBody">
                            <tr class="item-row">
                                <td><input type="text" name="medications[]" value="<?php echo htmlspecialchars($selected_prescription['medication_name']); ?>" required></td>
                                <td><input type="number" name="quantities[]" value="1" min="1" onchange="calculateRow(this)" required></td>
                                <td><input type="number" name="prices[]" value="0" min="0" step="100" onchange="calculateRow(this)" placeholder="enter price" required></td>
                                <td class="subtotal">0</td>
                                <td><button type="button" class="remove-btn" onclick="removeRow(this)"><i class="fas fa-times"></i></button></td>
                            </tr>
                        </tbody>
                    </table>

                    <button type="button" class="add-row-btn" onclick="addRow()">
                        <i class="fas fa-plus"></i> add medication
                    </button>

                    <div class="grand-total" id="grandTotal">
                        TOTAL: 0 XAF
                    </div>
                </div>

                <div class="form-group">
                    <label>pharmacist notes</label>
                    <textarea name="pharmacist_notes" placeholder="Optional notes..."></textarea>
                </div>

                <div class="form-actions">
                    <a href="pharmacy-dispense.php" class="btn-secondary">cancel</a>
                    <button type="button" class="btn-preview" onclick="previewReceipt()">
                        <i class="fas fa-eye"></i> preview
                    </button>
                    <button type="submit" name="process_dispense" class="btn-primary" onclick="return confirm('Dispense this medication?')">
                        <i class="fas fa-check-circle"></i> dispense
                    </button>
                </div>
            </form>

        <?php elseif (!$message): ?>
            <!-- Recent Prescriptions -->
            <div class="recent-list no-print">
                <h3 style="margin-bottom: 1rem;">pending prescriptions</h3>
                <?php if (empty($recent_prescriptions)): ?>
                    <div class="empty-message">No pending prescriptions</div>
                <?php else: ?>
                    <?php foreach ($recent_prescriptions as $pres): ?>
                    <div class="recent-item" onclick="window.location.href='pharmacy-dispense.php?id=<?php echo $pres['prescription_id']; ?>'">
                        <div>
                            <strong><?php echo htmlspecialchars($pres['patient_first'] . ' ' . $pres['patient_last']); ?></strong>
                            <div style="color: #9aafd4;"><?php echo htmlspecialchars($pres['medication_name']); ?> · <?php echo htmlspecialchars($pres['dosage']); ?></div>
                        </div>
                        <span class="badge badge-pending">pending</span>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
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

        // Calculate functions
        function calculateRow(element) {
            const row = element.closest('tr');
            const qty = parseFloat(row.querySelector('input[name="quantities[]"]').value) || 0;
            const price = parseFloat(row.querySelector('input[name="prices[]"]').value) || 0;
            const subtotal = qty * price;
            
            row.querySelector('.subtotal').textContent = subtotal.toLocaleString();
            calculateTotal();
        }

        function calculateTotal() {
            let total = 0;
            document.querySelectorAll('.item-row').forEach(row => {
                const qty = parseFloat(row.querySelector('input[name="quantities[]"]').value) || 0;
                const price = parseFloat(row.querySelector('input[name="prices[]"]').value) || 0;
                total += qty * price;
            });
            
            document.getElementById('grandTotal').innerHTML = 'TOTAL: ' + total.toLocaleString() + ' XAF';
            document.getElementById('totalAmount').value = total;
        }

        function addRow() {
            const tbody = document.getElementById('billingBody');
            const newRow = document.createElement('tr');
            newRow.className = 'item-row';
            newRow.innerHTML = `
                <td><input type="text" name="medications[]" placeholder="medication name" required></td>
                <td><input type="number" name="quantities[]" value="1" min="1" onchange="calculateRow(this)" required></td>
                <td><input type="number" name="prices[]" value="0" min="0" step="100" onchange="calculateRow(this)" placeholder="enter price" required></td>
                <td class="subtotal">0</td>
                <td><button type="button" class="remove-btn" onclick="removeRow(this)"><i class="fas fa-times"></i></button></td>
            `;
            tbody.appendChild(newRow);
        }

        function removeRow(button) {
            if (document.querySelectorAll('.item-row').length > 1) {
                button.closest('tr').remove();
                calculateTotal();
            }
        }

        // Preview receipt
        function previewReceipt() {
            const form = document.getElementById('dispenseForm');
            const medications = [];
            let total = 0;
            
            document.querySelectorAll('.item-row').forEach(row => {
                const med = row.querySelector('input[name="medications[]"]').value;
                const qty = parseFloat(row.querySelector('input[name="quantities[]"]').value) || 0;
                const price = parseFloat(row.querySelector('input[name="prices[]"]').value) || 0;
                const subtotal = qty * price;
                total += subtotal;
                
                if (med) {
                    medications.push({
                        name: med,
                        qty: qty,
                        price: price,
                        subtotal: subtotal
                    });
                }
            });
            
            const patientName = document.querySelector('.patient-details h2').innerText;
            const patientInfo = document.querySelector('.patient-details p').innerText;
            const doctorInfo = document.querySelector('.detail-value:contains("Dr.")')?.innerText || 'N/A';
            
            const receiptData = {
                bill_number: 'PREVIEW-' + new Date().getTime().toString().slice(-8),
                date: new Date().toLocaleString(),
                patient_name: patientName,
                patient_info: patientInfo,
                doctor: doctorInfo,
                pharmacist: '<?php echo $pharmacist_name; ?>',
                medications: medications,
                total: total,
                notes: document.querySelector('textarea[name="pharmacist_notes"]').value
            };
            
            showReceipt(receiptData);
        }

        // Show receipt in modal
        function showReceipt(data) {
            let medsHtml = '';
            data.medications.forEach(med => {
                medsHtml += `
                    <tr>
                        <td>${med.name}</td>
                        <td style="text-align: center">${med.qty}</td>
                        <td style="text-align: right">${med.price.toLocaleString()} XAF</td>
                        <td style="text-align: right">${med.subtotal.toLocaleString()} XAF</td>
                    </tr>
                `;
            });
            
            const receiptHtml = `
                <div class="receipt">
                    <div class="receipt-header">
                        <h2>NEXUS HOSPITAL PHARMACY</h2>
                        <p>123 Health Avenue, Douala · Tel: +237 123 456 789</p>
                    </div>
                    
                    <div class="receipt-details">
                        <p><strong>Bill #:</strong> ${data.bill_number}</p>
                        <p><strong>Date:</strong> ${data.date}</p>
                        <p><strong>Pharmacist:</strong> ${data.pharmacist}</p>
                    </div>
                    
                    <div style="margin-bottom: 1rem;">
                        <p><strong>Patient:</strong> ${data.patient_name}</p>
                        <p><strong>${data.patient_info}</strong></p>
                        <p><strong>Doctor:</strong> ${data.doctor}</p>
                    </div>
                    
                    <table class="receipt-table">
                        <thead>
                            <tr>
                                <th>Medication</th>
                                <th>Qty</th>
                                <th>Price</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${medsHtml}
                        </tbody>
                    </table>
                    
                    <div class="receipt-total">
                        TOTAL: ${data.total.toLocaleString()} XAF
                    </div>
                    
                    ${data.notes ? `<p style="margin-top: 1rem;"><strong>Notes:</strong> ${data.notes}</p>` : ''}
                    
                    <div class="receipt-footer">
                        <p>Thank you for your purchase!</p>
                        <p style="font-size: 0.8rem;">This is a computer generated receipt</p>
                    </div>
                </div>
            `;
            
            document.getElementById('receiptContent').innerHTML = receiptHtml;
            document.getElementById('receiptModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('receiptModal').classList.remove('active');
        }

        function printReceipt() {
            window.print();
        }

        // Search functionality
        let searchTimeout;
        function searchPrescriptions() {
            clearTimeout(searchTimeout);
            const search = document.getElementById('searchInput').value;
            
            if (search.length < 2) {
                document.getElementById('searchResults').style.display = 'none';
                return;
            }

            searchTimeout = setTimeout(() => {
                fetch('pharmacy-dispense.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'ajax=search_prescriptions&search=' + encodeURIComponent(search)
                })
                .then(response => response.json())
                .then(data => {
                    const resultsDiv = document.getElementById('searchResults');
                    if (data.success && data.prescriptions.length > 0) {
                        let html = '';
                        data.prescriptions.forEach(p => {
                            html += `
                                <div class="search-item" onclick="window.location.href='pharmacy-dispense.php?id=${p.id}'">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span style="color: #4db4ff;">${p.unique_id}</span>
                                            <div><strong>${p.patient_name}</strong> · ${p.medication} · ${p.dosage}</div>
                                            <div style="color: #9aafd4; font-size: 0.9rem;">Dr. ${p.doctor} · ${p.date}</div>
                                        </div>
                                        <span class="badge badge-pending">pending</span>
                                    </div>
                                </div>
                            `;
                        });
                        resultsDiv.innerHTML = html;
                        resultsDiv.style.display = 'block';
                    } else {
                        resultsDiv.innerHTML = '<div style="padding: 1rem; color: #9aafd4;">No prescriptions found</div>';
                        resultsDiv.style.display = 'block';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                });
            }, 300);
        }

        // Initialize
        window.onload = function() {
            document.querySelectorAll('.item-row').forEach(row => {
                calculateRow(row.querySelector('input[name="quantities[]"]'));
            });
        };

        function logout() {
            window.location.href = 'logout.php';
        }
    </script>
</body>
</html>