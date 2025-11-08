<?php
// Include database connection
include('dbconnection.php');

// Start session to track logged-in user
session_start();

// Check if user is logged in and is a patient
if (!isset($_SESSION['patient_id'])) {
    header('Location: login.php'); // Redirect to login if not logged in
    exit();
}

// Fetch patient details from the patient table
$user_id = $_SESSION['patient_id'];
$query = "SELECT * FROM patients WHERE pid = :user_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Fetch doctors with their specializations and availability
$doctor_query = "SELECT d.did, d.name, d.phone, d.email,
                 COUNT(a.aid) as total_appointments,
                 AVG(CASE WHEN a.status = 'completed' THEN 5 ELSE 0 END) as avg_rating
                 FROM doctors d 
                 LEFT JOIN appointments a ON d.did = a.did 
                 GROUP BY d.did 
                 ORDER BY d.name";
$stmt = $conn->prepare($doctor_query);
$stmt->execute();
$doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get patient's appointment statistics
$stats_query = "SELECT 
    COUNT(*) as total_appointments,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_appointments,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_appointments,
    SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_appointments,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_appointments,
    SUM(CASE WHEN DATE(appointment_date) = CURDATE() THEN 1 ELSE 0 END) as today_appointments,
    SUM(CASE WHEN appointment_date > CURDATE() THEN 1 ELSE 0 END) as upcoming_appointments
    FROM appointments 
    WHERE pid = :user_id AND isdelete = 0";
$stmt = $conn->prepare($stats_query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_GET['ajax'] == 'doctor_slots' && isset($_GET['doctor_id']) && isset($_GET['date'])) {
        $doctor_id = $_GET['doctor_id'];
        $date = $_GET['date'];
        
        // Get booked slots for the doctor on that date
        $slots_query = "SELECT appointment_time FROM appointments 
                       WHERE did = :doctor_id AND appointment_date = :date AND status != 'cancelled'";
        $stmt = $conn->prepare($slots_query);
        $stmt->bindParam(':doctor_id', $doctor_id);
        $stmt->bindParam(':date', $date);
        $stmt->execute();
        $booked_slots = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Generate available time slots (9 AM to 5 PM, 30-minute intervals)
        $available_slots = [];
        $start_time = strtotime('09:00');
        $end_time = strtotime('17:00');
        
        for ($time = $start_time; $time <= $end_time; $time += 1800) { // 30 minutes = 1800 seconds
            $slot = date('H:i', $time);
            if (!in_array($slot . ':00', $booked_slots)) {
                $available_slots[] = $slot;
            }
        }
        
        echo json_encode($available_slots);
        exit;
    }
    
    if ($_GET['ajax'] == 'appointments') {
        $appointments_query = "SELECT a.*, d.name as doctor_name 
                              FROM appointments a 
                              JOIN doctors d ON a.did = d.did 
                              WHERE a.pid = :user_id AND a.isdelete = 0 
                              ORDER BY a.appointment_date DESC, a.appointment_time DESC";
        $stmt = $conn->prepare($appointments_query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }
}

// Insert new appointment with validation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_appointment'])) {
    $doctor_id = filter_input(INPUT_POST, 'doctor_id', FILTER_SANITIZE_NUMBER_INT);
    $appointment_date = filter_input(INPUT_POST, 'appointment_date', FILTER_SANITIZE_STRING);
    $appointment_time = filter_input(INPUT_POST, 'appointment_time', FILTER_SANITIZE_STRING);
    $notes = filter_input(INPUT_POST, 'notes', FILTER_SANITIZE_STRING);

    try {
        // Check if the time slot is already booked
        $check_query = "SELECT COUNT(*) FROM appointments 
                       WHERE did = :doctor_id AND appointment_date = :appointment_date 
                       AND appointment_time = :appointment_time AND status != 'cancelled'";
        $stmt = $conn->prepare($check_query);
        $stmt->bindParam(':doctor_id', $doctor_id);
        $stmt->bindParam(':appointment_date', $appointment_date);
        $stmt->bindParam(':appointment_time', $appointment_time);
        $stmt->execute();
        
        if ($stmt->fetchColumn() > 0) {
            $appointment_error = "This time slot is already booked. Please select another time.";
        } else {
            // Insert appointment into the database
            $insert_query = "INSERT INTO appointments (pid, did, appointment_date, appointment_time, status, notes, created_at) 
                           VALUES (:user_id, :doctor_id, :appointment_date, :appointment_time, 'pending', :notes, NOW())";
            $stmt = $conn->prepare($insert_query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':doctor_id', $doctor_id);
            $stmt->bindParam(':appointment_date', $appointment_date);
            $stmt->bindParam(':appointment_time', $appointment_time);
            $stmt->bindParam(':notes', $notes);
            
            if ($stmt->execute()) {
                $appointment_success = "Appointment successfully booked!";
            } else {
                $appointment_error = "Failed to book appointment. Please try again.";
            }
        }
    } catch (Exception $e) {
        $appointment_error = "Error booking appointment: " . $e->getMessage();
    }
}

// Cancel appointment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cancel_appointment'])) {
    $appointment_id = filter_input(INPUT_POST, 'appointment_id', FILTER_SANITIZE_NUMBER_INT);
    
    $cancel_query = "UPDATE appointments SET status = 'cancelled', updated_at = NOW() 
                    WHERE aid = :appointment_id AND pid = :user_id";
    $stmt = $conn->prepare($cancel_query);
    $stmt->bindParam(':appointment_id', $appointment_id);
    $stmt->bindParam(':user_id', $user_id);
    
    if ($stmt->execute()) {
        $cancel_success = "Appointment cancelled successfully.";
    } else {
        $cancel_error = "Failed to cancel appointment.";
    }
}

// Logout functionality
if (isset($_POST['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// Fetch all appointments for the user with doctor details
$appointments_query = "SELECT a.*, d.name as doctor_name, d.phone as doctor_phone
                      FROM appointments a 
                      JOIN doctors d ON a.did = d.did 
                      WHERE a.pid = :user_id AND a.isdelete = 0 
                      ORDER BY a.appointment_date DESC, a.appointment_time DESC";
$stmt = $conn->prepare($appointments_query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Appointments - HealthCare Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.0.19/dist/sweetalert2.min.css">
    
    <style>
        :root {
            --primary-color: #4CAF50;
            --primary-dark: #45a049;
            --secondary-color: #2196F3;
            --accent-color: #FF9800;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #17a2b8;
            --light-color: #f8f9fa;
            --dark-color: #2c3e50;
            --border-radius: 15px;
            --box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
        }

        /* Enhanced Sidebar */
        .sidebar {
            width: 280px;
            background: linear-gradient(145deg, #2c3e50, #34495e);
            color: white;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            box-shadow: 4px 0 20px rgba(0,0,0,0.15);
            z-index: 1000;
            transition: var(--transition);
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 30px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            background: rgba(255,255,255,0.05);
        }

        .sidebar-header h4 {
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 8px;
            font-size: 1.3rem;
        }

        .sidebar-header small {
            opacity: 0.8;
            font-size: 0.85rem;
        }

        .sidebar-nav {
            padding: 25px 0;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            color: rgba(255,255,255,0.85);
            padding: 16px 25px;
            text-decoration: none;
            margin: 6px 15px;
            border-radius: 12px;
            transition: var(--transition);
            font-weight: 500;
            font-size: 0.95rem;
            position: relative;
            overflow: hidden;
        }

        .sidebar a::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.1), transparent);
            transition: left 0.5s;
        }

        .sidebar a:hover::before {
            left: 100%;
        }

        .sidebar a:hover, .sidebar a.active {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            transform: translateX(8px);
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
        }

        .sidebar a i {
            margin-right: 15px;
            font-size: 18px;
            width: 24px;
            text-align: center;
        }

        .logout-btn {
            position: absolute;
            bottom: 25px;
            left: 20px;
            right: 20px;
            background: linear-gradient(135deg, var(--danger-color), #c0392b);
            border: none;
            color: white;
            padding: 15px;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            transition: var(--transition);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .logout-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(231, 76, 60, 0.4);
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            width: calc(100% - 280px);
            padding: 30px;
            background: rgba(255,255,255,0.05);
            backdrop-filter: blur(20px);
            min-height: 100vh;
        }

        /* Header */
        .header {
            background: rgba(255,255,255,0.98);
            padding: 30px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            margin-bottom: 30px;
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .header h2 {
            color: var(--dark-color);
            font-weight: 700;
            margin: 0;
            font-size: 1.8rem;
        }

        .header small {
            color: #6c757d;
            font-size: 0.9rem;
        }

        /* Statistics Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: rgba(255,255,255,0.98);
            padding: 25px;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            text-align: center;
            transition: var(--transition);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(0,0,0,0.15);
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 20px;
            color: white;
        }

        .stat-card:nth-child(1) .stat-icon { background: linear-gradient(135deg, var(--primary-color), var(--primary-dark)); }
        .stat-card:nth-child(2) .stat-icon { background: linear-gradient(135deg, var(--success-color), #20a137); }
        .stat-card:nth-child(3) .stat-icon { background: linear-gradient(135deg, var(--warning-color), #e0a800); }
        .stat-card:nth-child(4) .stat-icon { background: linear-gradient(135deg, var(--info-color), #138496); }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            color: var(--dark-color);
            margin-bottom: 8px;
            line-height: 1;
        }

        .stat-label {
            color: #6c757d;
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        /* Appointment Form */
        .appointment-form-card {
            background: rgba(255,255,255,0.98);
            padding: 35px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .form-title {
            color: var(--dark-color);
            font-weight: 700;
            margin-bottom: 25px;
            font-size: 1.4rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-label {
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 8px;
            display: block;
            font-size: 0.9rem;
        }

        .form-control {
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            font-size: 0.95rem;
            transition: var(--transition);
            background: white;
            width: 100%;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(76, 175, 80, 0.1);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            border: none;
            padding: 15px 30px;
            border-radius: 25px;
            color: white;
            font-weight: 600;
            transition: var(--transition);
            width: 100%;
            font-size: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.4);
            color: white;
        }

        /* Doctor Selection */
        .doctor-card {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 12px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: var(--transition);
            border: 2px solid transparent;
        }

        .doctor-card:hover {
            background: rgba(76, 175, 80, 0.1);
            border-color: var(--primary-color);
        }

        .doctor-card.selected {
            background: rgba(76, 175, 80, 0.15);
            border-color: var(--primary-color);
        }

        .doctor-name {
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 5px;
        }

        .doctor-specialization {
            color: #6c757d;
            font-size: 0.85rem;
        }

        /* Time Slots */
        .time-slots {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(80px, 1fr));
            gap: 10px;
            margin-top: 15px;
        }

        .time-slot {
            padding: 10px;
            background: #f8f9fa;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            font-size: 0.85rem;
            font-weight: 500;
        }

        .time-slot:hover {
            background: rgba(76, 175, 80, 0.1);
            border-color: var(--primary-color);
        }

        .time-slot.selected {
            background: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
        }

        .time-slot.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            background: #e9ecef;
        }

        /* Image Section */
        .image-section {
            background: rgba(255,255,255,0.98);
            padding: 35px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .appointment-image {
            max-width: 100%;
            border-radius: var(--border-radius);
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
        }

        /* Appointments List */
        .appointments-section {
            background: rgba(255,255,255,0.98);
            padding: 35px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .section-title {
            color: var(--dark-color);
            font-weight: 700;
            margin-bottom: 25px;
            font-size: 1.4rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .appointment-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 15px;
            border-left: 4px solid var(--primary-color);
            transition: var(--transition);
        }

        .appointment-card:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .appointment-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 10px;
        }

        .appointment-doctor {
            font-weight: 600;
            color: var(--dark-color);
            font-size: 1.1rem;
        }

        .appointment-status {
            padding: 5px 12px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending { background: rgba(255, 193, 7, 0.2); color: #856404; }
        .status-confirmed { background: rgba(23, 162, 184, 0.2); color: #0c5460; }
        .status-completed { background: rgba(40, 167, 69, 0.2); color: #155724; }
        .status-cancelled { background: rgba(220, 53, 69, 0.2); color: #721c24; }

        .appointment-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .detail-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #6c757d;
            font-size: 0.9rem;
        }

        .btn-cancel {
            background: linear-gradient(135deg, var(--danger-color), #c82333);
            border: none;
            padding: 8px 20px;
            border-radius: 20px;
            color: white;
            font-weight: 500;
            transition: var(--transition);
            font-size: 0.85rem;
        }

        .btn-cancel:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(220, 53, 69, 0.4);
        }

        /* Alert Styling */
        .alert {
            border: none;
            border-radius: 12px;
            padding: 15px 20px;
            margin-bottom: 20px;
            font-weight: 500;
        }

        .alert-success {
            background: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
            border-left: 4px solid var(--success-color);
        }

        .alert-danger {
            background: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
            border-left: 4px solid var(--danger-color);
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
                padding: 20px;
            }
            
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 576px) {
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .appointment-details {
                grid-template-columns: 1fr;
            }
        }

        /* Mobile Menu Button */
        .mobile-menu-btn {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1001;
            background: var(--primary-color);
            border: none;
            color: white;
            padding: 12px;
            border-radius: 8px;
            cursor: pointer;
        }

        @media (max-width: 992px) {
            .mobile-menu-btn {
                display: block;
            }
        }

        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>

<body>
    <!-- Mobile Menu Button -->
    <button class="mobile-menu-btn" id="mobileMenuBtn">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h4><i class="fas fa-heartbeat"></i> HealthCare Portal</h4>
            <small>Patient Portal</small>
        </div>
        <nav class="sidebar-nav">
            <a href="patientDashboard.php">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a href="appointmentPatient.php" class="active">
                <i class="fas fa-calendar-check"></i> Appointments
            </a>
            <a href="patientProfile.php">
                <i class="fas fa-user"></i> Profile
            </a>
        </nav>
        <form action="" method="POST">
            <button type="submit" name="logout" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </button>
        </form>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <div>
                <h2><i class="fas fa-calendar-plus me-2"></i>My Appointments</h2>
                <small class="text-muted">Book and manage your medical appointments</small>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($appointment_success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i><?php echo $appointment_success; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($appointment_error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $appointment_error; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($cancel_success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i><?php echo $cancel_success; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($cancel_error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $cancel_error; ?>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="stat-number"><?php echo $stats['total_appointments'] ?? 0; ?></div>
                <div class="stat-label">Total Appointments</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-number"><?php echo $stats['completed_appointments'] ?? 0; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-number"><?php echo $stats['pending_appointments'] ?? 0; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-day"></i>
                </div>
                <div class="stat-number"><?php echo $stats['upcoming_appointments'] ?? 0; ?></div>
                <div class="stat-label">Upcoming</div>
            </div>
        </div>

        <!-- Content Grid -->
        <div class="content-grid">
            <!-- Appointment Form -->
            <div class="appointment-form-card">
                <h3 class="form-title">
                    <i class="fas fa-plus-circle"></i>
                    Book New Appointment
                </h3>

                <form method="POST" action="" id="appointmentForm">
                    <div class="form-group">
                        <label class="form-label">Select Doctor</label>
                        <div id="doctorList">
                            <?php foreach ($doctors as $doctor): ?>
                                <div class="doctor-card" data-doctor-id="<?php echo $doctor['did']; ?>">
                                    <div class="doctor-name">Dr. <?php echo ucfirst($doctor['name']); ?></div>
                                    <div class="doctor-specialization"><?php echo $doctor['specialization'] ?? 'General Practitioner'; ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="doctor_id" id="selectedDoctorId" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Appointment Date</label>
                        <input type="date" name="appointment_date" id="appointmentDate" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Available Time Slots</label>
                        <div id="timeSlots" class="time-slots">
                            <div class="text-muted">Please select a doctor and date first</div>
                        </div>
                        <input type="hidden" name="appointment_time" id="selectedTime" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea name="notes" class="form-control" rows="3" placeholder="Any specific symptoms or concerns..."></textarea>
                    </div>

                    <button type="submit" name="add_appointment" class="btn btn-primary">
                        <i class="fas fa-calendar-plus"></i>
                        Book Appointment
                    </button>
                </form>
            </div>

            <!-- Image Section -->
            <div class="image-section">
                <img src="appointment.avif" alt="Medical Appointment" class="appointment-image">
            </div>
        </div>

        <!-- Appointments List -->
        <div class="appointments-section">
            <h3 class="section-title">
                <i class="fas fa-list"></i>
                My Appointment History
            </h3>

            <div id="appointmentsList">
                <?php if (empty($appointments)): ?>
                    <div class="text-center text-muted">
                        <i class="fas fa-calendar-times fa-3x mb-3"></i>
                        <p>No appointments found. Book your first appointment above!</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($appointments as $appointment): ?>
                        <div class="appointment-card">
                            <div class="appointment-header">
                                <div class="appointment-doctor">Dr. <?php echo ucfirst($appointment['doctor_name']); ?></div>
                                <span class="appointment-status status-<?php echo strtolower($appointment['status']); ?>">
                                    <?php echo ucfirst($appointment['status']); ?>
                                </span>
                            </div>
                            
                            <div class="appointment-details">
                                <div class="detail-item">
                                    <i class="fas fa-calendar"></i>
                                    <?php echo date('F j, Y', strtotime($appointment['appointment_date'])); ?>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-clock"></i>
                                    <?php echo date('g:i A', strtotime($appointment['appointment_time'])); ?>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-user-md"></i>
                                    <?php echo $appointment['specialization'] ?? 'General Practitioner'; ?>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-phone"></i>
                                    <?php echo $appointment['doctor_phone'] ?? 'Contact clinic'; ?>
                                </div>
                            </div>

                            <?php if (!empty($appointment['notes'])): ?>
                                <div class="detail-item mb-3">
                                    <i class="fas fa-sticky-note"></i>
                                    <strong>Notes:</strong> <?php echo htmlspecialchars($appointment['notes']); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (in_array($appointment['status'], ['pending', 'confirmed']) && strtotime($appointment['appointment_date']) > time()): ?>
                                <form method="POST" action="" class="d-inline" onsubmit="return confirm('Are you sure you want to cancel this appointment?');">
                                    <input type="hidden" name="appointment_id" value="<?php echo $appointment['aid']; ?>">
                                    <button type="submit" name="cancel_appointment" class="btn btn-cancel">
                                        <i class="fas fa-times"></i> Cancel Appointment
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.0.19/dist/sweetalert2.all.min.js"></script>
    
    <script>
        // Initialize app
        document.addEventListener('DOMContentLoaded', function() {
            initializeApp();
        });

        function initializeApp() {
            // Mobile menu functionality
            const mobileMenuBtn = document.getElementById('mobileMenuBtn');
            const sidebar = document.getElementById('sidebar');
            
            mobileMenuBtn?.addEventListener('click', function() {
                sidebar.classList.toggle('show');
            });

            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(e) {
                if (window.innerWidth <= 992 && !sidebar.contains(e.target) && !mobileMenuBtn.contains(e.target)) {
                    sidebar.classList.remove('show');
                }
            });

            // Set minimum date to today
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('appointmentDate').setAttribute('min', today);

            // Doctor selection
            const doctorCards = document.querySelectorAll('.doctor-card');
            doctorCards.forEach(card => {
                card.addEventListener('click', function() {
                    doctorCards.forEach(c => c.classList.remove('selected'));
                    this.classList.add('selected');
                    document.getElementById('selectedDoctorId').value = this.dataset.doctorId;
                    loadTimeSlots();
                });
            });

            // Date change event
            document.getElementById('appointmentDate').addEventListener('change', loadTimeSlots);

            console.log('Enhanced Patient Appointment System Loaded');
        }

        // Load available time slots
        function loadTimeSlots() {
            const doctorId = document.getElementById('selectedDoctorId').value;
            const date = document.getElementById('appointmentDate').value;
            const timeSlotsContainer = document.getElementById('timeSlots');
            
            if (!doctorId || !date) {
                timeSlotsContainer.innerHTML = '<div class="text-muted">Please select a doctor and date first</div>';
                return;
            }

            timeSlotsContainer.innerHTML = '<div class="text-center"><i class="fas fa-spinner fa-spin"></i> Loading available slots...</div>';

            fetch(`appointmentPatient.php?ajax=doctor_slots&doctor_id=${doctorId}&date=${date}`)
                .then(response => response.json())
                .then(slots => {
                    if (slots.length === 0) {
                        timeSlotsContainer.innerHTML = '<div class="text-muted">No available slots for this date. Please select another date.</div>';
                        return;
                    }

                    let slotsHTML = '';
                    slots.forEach(slot => {
                        slotsHTML += `<div class="time-slot" data-time="${slot}:00">${formatTime(slot)}</div>`;
                    });
                    
                    timeSlotsContainer.innerHTML = slotsHTML;

                    // Add click events to time slots
                    const timeSlots = document.querySelectorAll('.time-slot');
                    timeSlots.forEach(slot => {
                        slot.addEventListener('click', function() {
                            timeSlots.forEach(s => s.classList.remove('selected'));
                            this.classList.add('selected');
                            document.getElementById('selectedTime').value = this.dataset.time;
                        });
                    });
                })
                .catch(error => {
                    console.error('Error loading time slots:', error);
                    timeSlotsContainer.innerHTML = '<div class="text-danger">Error loading time slots. Please try again.</div>';
                });
        }

        // Format time for display
        function formatTime(time) {
            const [hours, minutes] = time.split(':');
            const hour = parseInt(hours);
            const ampm = hour >= 12 ? 'PM' : 'AM';
            const displayHour = hour % 12 || 12;
            return `${displayHour}:${minutes} ${ampm}`;
        }

        // Form validation
        document.getElementById('appointmentForm').addEventListener('submit', function(e) {
            const doctorId = document.getElementById('selectedDoctorId').value;
            const selectedTime = document.getElementById('selectedTime').value;
            
            if (!doctorId) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Please Select a Doctor',
                    text: 'You must select a doctor before booking an appointment.',
                    confirmButtonColor: '#4CAF50'
                });
                return;
            }
            
            if (!selectedTime) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Please Select a Time',
                    text: 'You must select an available time slot.',
                    confirmButtonColor: '#4CAF50'
                });
                return;
            }
        });

        // Show success messages with SweetAlert
        <?php if (isset($appointment_success)): ?>
            Swal.fire({
                icon: 'success',
                title: 'Appointment Booked!',
                text: '<?php echo $appointment_success; ?>',
                timer: 3000,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        <?php endif; ?>

        <?php if (isset($cancel_success)): ?>
            Swal.fire({
                icon: 'success',
                title: 'Appointment Cancelled',
                text: '<?php echo $cancel_success; ?>',
                timer: 3000,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        <?php endif; ?>
    </script>
</body>

</html>