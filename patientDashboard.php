<?php
// Include database connection
include('dbconnection.php');

// Start session to track logged-in user
session_start();

// Check if user is logged in
if (!isset($_SESSION['patient_id'])) {
    header('Location: login.php'); // Redirect to login if not logged in
    exit();
}

// Fetch patient details from the database
$user_id = $_SESSION['patient_id'];
$query = "SELECT * FROM patients WHERE pid = :user_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Get comprehensive patient statistics
$stats_query = "SELECT 
    COUNT(*) as total_appointments,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_appointments,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_appointments,
    SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_appointments,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_appointments,
    SUM(CASE WHEN DATE(appointment_date) = CURDATE() THEN 1 ELSE 0 END) as today_appointments,
    SUM(CASE WHEN appointment_date > CURDATE() THEN 1 ELSE 0 END) as upcoming_appointments,
    MIN(appointment_date) as first_appointment,
    MAX(appointment_date) as last_appointment,
    COUNT(DISTINCT did) as unique_doctors
    FROM appointments 
    WHERE pid = :user_id AND isdelete = 0";
$stmt = $conn->prepare($stats_query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get recent appointments with doctor details
$recent_appointments_query = "SELECT a.*, d.name as doctor_name
                             FROM appointments a 
                             JOIN doctors d ON a.did = d.did 
                             WHERE a.pid = :user_id AND a.isdelete = 0 
                             ORDER BY a.appointment_date DESC, a.appointment_time DESC 
                             LIMIT 5";
$stmt = $conn->prepare($recent_appointments_query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$recent_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming appointments
$upcoming_appointments_query = "SELECT a.*, d.name as doctor_name, d.phone as doctor_phone
                               FROM appointments a 
                               JOIN doctors d ON a.did = d.did 
                               WHERE a.pid = :user_id AND a.isdelete = 0 
                               AND a.appointment_date >= CURDATE() 
                               AND a.status IN ('pending', 'confirmed')
                               ORDER BY a.appointment_date ASC, a.appointment_time ASC 
                               LIMIT 3";
$stmt = $conn->prepare($upcoming_appointments_query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$upcoming_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle AJAX requests for live updates
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_GET['ajax'] == 'stats') {
        $stmt = $conn->prepare($stats_query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        exit;
    }
    
    if ($_GET['ajax'] == 'upcoming') {
        $stmt = $conn->prepare($upcoming_appointments_query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($appointments as &$appointment) {
            $appointment['formatted_date'] = date('M j, Y', strtotime($appointment['appointment_date']));
            $appointment['formatted_time'] = date('g:i A', strtotime($appointment['appointment_time']));
            $appointment['is_today'] = date('Y-m-d', strtotime($appointment['appointment_date'])) === date('Y-m-d');
            $appointment['is_tomorrow'] = date('Y-m-d', strtotime($appointment['appointment_date'])) === date('Y-m-d', strtotime('+1 day'));
        }
        
        echo json_encode($appointments);
        exit;
    }
}

// Handle appointment deletion
if (isset($_POST['deletebtn'])) {
    $appointment_id = filter_input(INPUT_POST, 'aid', FILTER_SANITIZE_NUMBER_INT);
    
    try {
        $query = "UPDATE appointments SET isdelete = 1, updated_at = NOW() WHERE aid = :aid AND pid = :user_id";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':aid', $appointment_id, PDO::PARAM_INT);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        
        if ($stmt->execute()) {
            $appointment_success = "Appointment successfully removed!";
        } else {
            $appointment_error = "Failed to remove appointment.";
        }
    } catch (Exception $e) {
        $appointment_error = "Error removing appointment: " . $e->getMessage();
    }
}

// Handle logout
if (isset($_POST['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// Fetch all appointments for the user with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$appointments_query = "SELECT a.*, d.name as doctor_name, d.phone as doctor_phone
                      FROM appointments a 
                      JOIN doctors d ON a.did = d.did 
                      WHERE a.pid = :user_id AND a.isdelete = 0 
                      ORDER BY a.appointment_date DESC, a.appointment_time DESC 
                      LIMIT :limit OFFSET :offset";
$stmt = $conn->prepare($appointments_query);
$stmt->bindParam(':user_id', $user_id);
$stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
$stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get total count for pagination
$count_query = "SELECT COUNT(*) FROM appointments WHERE pid = :user_id AND isdelete = 0";
$stmt = $conn->prepare($count_query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$total_appointments = $stmt->fetchColumn();
$total_pages = ceil($total_appointments / $limit);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard - HealthCare Portal</title>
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

        .live-indicator {
            display: inline-flex;
            align-items: center;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            padding: 10px 18px;
            border-radius: 25px;
            font-size: 13px;
            font-weight: 600;
            box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
        }

        .live-dot {
            width: 10px;
            height: 10px;
            background: white;
            border-radius: 50%;
            margin-right: 10px;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.7; transform: scale(1.1); }
        }

        /* Statistics Grid */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 25px;
            margin-bottom: 35px;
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
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 15px 40px rgba(0,0,0,0.15);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 24px;
            color: white;
            position: relative;
        }

        .stat-card:nth-child(1) .stat-icon { background: linear-gradient(135deg, var(--primary-color), var(--primary-dark)); }
        .stat-card:nth-child(2) .stat-icon { background: linear-gradient(135deg, var(--success-color), #20a137); }
        .stat-card:nth-child(3) .stat-icon { background: linear-gradient(135deg, var(--warning-color), #e0a800); }
        .stat-card:nth-child(4) .stat-icon { background: linear-gradient(135deg, var(--info-color), #138496); }
        .stat-card:nth-child(5) .stat-icon { background: linear-gradient(135deg, var(--secondary-color), #1976d2); }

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

        /* Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        /* Quick Actions */
        .quick-actions {
            background: rgba(255,255,255,0.98);
            padding: 30px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .section-title {
            color: var(--dark-color);
            font-weight: 700;
            margin-bottom: 20px;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .action-btn {
            display: block;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            padding: 15px 20px;
            border-radius: 12px;
            text-decoration: none;
            margin-bottom: 15px;
            transition: var(--transition);
            font-weight: 600;
            text-align: center;
        }

        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.4);
            color: white;
        }

        .action-btn i {
            margin-right: 10px;
        }

        /* Upcoming Appointments */
        .upcoming-section {
            background: rgba(255,255,255,0.98);
            padding: 30px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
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

        .appointment-card.today {
            border-left-color: var(--warning-color);
            background: rgba(255, 193, 7, 0.1);
        }

        .appointment-card.tomorrow {
            border-left-color: var(--info-color);
            background: rgba(23, 162, 184, 0.1);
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
            font-size: 1rem;
        }

        .appointment-time {
            font-size: 0.9rem;
            color: #6c757d;
        }

        .appointment-status {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending { background: rgba(255, 193, 7, 0.2); color: #856404; }
        .status-confirmed { background: rgba(23, 162, 184, 0.2); color: #0c5460; }
        .status-completed { background: rgba(40, 167, 69, 0.2); color: #155724; }
        .status-cancelled { background: rgba(220, 53, 69, 0.2); color: #721c24; }

        /* Appointments Table */
        .appointments-section {
            background: rgba(255,255,255,0.98);
            padding: 35px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .table-wrapper {
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            border: 1px solid #e9ecef;
        }

        .table {
            margin-bottom: 0;
            background: white;
        }

        .table thead th {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            border: none;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 1px;
            padding: 20px 15px;
            text-align: center;
        }

        .table tbody tr {
            transition: var(--transition);
            border-bottom: 1px solid #f8f9fa;
        }

        .table tbody tr:hover {
            background-color: rgba(76, 175, 80, 0.05);
            transform: scale(1.001);
        }

        .table tbody td {
            padding: 20px 15px;
            vertical-align: middle;
            text-align: center;
            border-color: #f8f9fa;
        }

        .btn {
            border-radius: 20px;
            font-weight: 600;
            padding: 8px 20px;
            font-size: 0.85rem;
            transition: var(--transition);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            border: none;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
        }

        .btn-danger {
            background: linear-gradient(135deg, var(--danger-color), #c82333);
            border: none;
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 53, 69, 0.4);
        }

        .btn-disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* Pagination */
        .pagination {
            justify-content: center;
            margin-top: 30px;
        }

        .page-link {
            border: none;
            border-radius: 8px;
            margin: 0 3px;
            color: var(--primary-color);
            font-weight: 600;
        }

        .page-link:hover {
            background-color: var(--primary-color);
            color: white;
        }

        .page-item.active .page-link {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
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
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-container {
                grid-template-columns: repeat(3, 1fr);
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

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 20px;
            opacity: 0.5;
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
            <small>Patient Dashboard</small>
        </div>
        <nav class="sidebar-nav">
            <a href="patientDashboard.php" class="active">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a href="appointmentPatient.php">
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
        <div class="header d-flex justify-content-between align-items-center">
            <div>
                <h2><i class="fas fa-user-circle me-2"></i>Welcome back, <?php echo ucfirst($user['name']); ?>!</h2>
                <small class="text-muted">Here's your health dashboard overview</small>
            </div>
            <div class="live-indicator">
                <div class="live-dot"></div>
                Live Updates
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

        <!-- Statistics Cards -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="stat-number" id="total-appointments"><?php echo $stats['total_appointments'] ?? 0; ?></div>
                <div class="stat-label">Total Appointments</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-number" id="completed-appointments"><?php echo $stats['completed_appointments'] ?? 0; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-number" id="pending-appointments"><?php echo $stats['pending_appointments'] ?? 0; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-day"></i>
                </div>
                <div class="stat-number" id="upcoming-appointments"><?php echo $stats['upcoming_appointments'] ?? 0; ?></div>
                <div class="stat-label">Upcoming</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-user-md"></i>
                </div>
                <div class="stat-number" id="unique-doctors"><?php echo $stats['unique_doctors'] ?? 0; ?></div>
                <div class="stat-label">Doctors Visited</div>
            </div>
        </div>

        <!-- Dashboard Grid -->
        <div class="dashboard-grid">
            <!-- Upcoming Appointments -->
            <div class="upcoming-section">
                <h3 class="section-title">
                    <i class="fas fa-calendar-plus"></i>
                    Upcoming Appointments
                </h3>

                <div id="upcoming-appointments">
                    <?php if (empty($upcoming_appointments)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-times"></i>
                            <p>No upcoming appointments scheduled.</p>
                            <a href="appointmentPatient.php" class="btn btn-primary mt-3">
                                <i class="fas fa-plus"></i> Book Appointment
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($upcoming_appointments as $appointment): ?>
                            <?php
                            $is_today = date('Y-m-d', strtotime($appointment['appointment_date'])) === date('Y-m-d');
                            $is_tomorrow = date('Y-m-d', strtotime($appointment['appointment_date'])) === date('Y-m-d', strtotime('+1 day'));
                            $card_class = $is_today ? 'today' : ($is_tomorrow ? 'tomorrow' : '');
                            ?>
                            <div class="appointment-card <?php echo $card_class; ?>">
                                <div class="appointment-header">
                                    <div>
                                        <div class="appointment-doctor">Dr. <?php echo ucfirst($appointment['doctor_name']); ?></div>
                                        <div class="appointment-time">
                                            <i class="fas fa-calendar me-1"></i>
                                            <?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?>
                                            <i class="fas fa-clock ms-2 me-1"></i>
                                            <?php echo date('g:i A', strtotime($appointment['appointment_time'])); ?>
                                            <?php if ($is_today): ?>
                                                <span class="badge bg-warning ms-2">Today</span>
                                            <?php elseif ($is_tomorrow): ?>
                                                <span class="badge bg-info ms-2">Tomorrow</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <span class="appointment-status status-<?php echo strtolower($appointment['status']); ?>">
                                        <?php echo ucfirst($appointment['status']); ?>
                                    </span>
                                </div>
                                
                                <div class="mt-2">
                                    <small class="text-muted">
                                        <i class="fas fa-stethoscope me-1"></i>
                                        General Practitioner
                                    </small>
                                    <?php if (!empty($appointment['doctor_phone'])): ?>
                                        <small class="text-muted ms-3">
                                            <i class="fas fa-phone me-1"></i>
                                            <?php echo $appointment['doctor_phone']; ?>
                                        </small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="quick-actions">
                <h3 class="section-title">
                    <i class="fas fa-bolt"></i>
                    Quick Actions
                </h3>

                <a href="appointmentPatient.php" class="action-btn">
                    <i class="fas fa-calendar-plus"></i>
                    Book New Appointment
                </a>

                <a href="patientProfile.php" class="action-btn">
                    <i class="fas fa-user-edit"></i>
                    Update Profile
                </a>

                <a href="#appointments-section" class="action-btn">
                    <i class="fas fa-list"></i>
                    View All Appointments
                </a>

                <a href="mailto:support@healthcare.com" class="action-btn">
                    <i class="fas fa-envelope"></i>
                    Contact Support
                </a>

                <!-- Health Tip -->
                <div class="mt-4 p-3" style="background: rgba(76, 175, 80, 0.1); border-radius: 12px; border-left: 4px solid var(--primary-color);">
                    <h6 class="text-primary mb-2">
                        <i class="fas fa-lightbulb me-2"></i>Health Tip
                    </h6>
                    <small class="text-muted">
                        Remember to drink at least 8 glasses of water daily and maintain a balanced diet for optimal health.
                    </small>
                </div>
            </div>
        </div>

        <!-- All Appointments Section -->
        <div class="appointments-section" id="appointments-section">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="section-title mb-0">
                    <i class="fas fa-history"></i>
                    All Appointments
                </h3>
                <span class="badge bg-primary"><?php echo $total_appointments; ?> Total</span>
            </div>

            <?php if (empty($appointments)): ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-times"></i>
                    <p>No appointments found.</p>
                    <a href="appointmentPatient.php" class="btn btn-primary mt-3">
                        <i class="fas fa-plus"></i> Book Your First Appointment
                    </a>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><i class="fas fa-user-md me-1"></i>Doctor</th>
                                <th><i class="fas fa-calendar me-1"></i>Date</th>
                                <th><i class="fas fa-clock me-1"></i>Time</th>
                                <th><i class="fas fa-info-circle me-1"></i>Status</th>
                                <th><i class="fas fa-cogs me-1"></i>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $appointment): ?>
                                <tr>
                                    <td>
                                        <div>
                                            <strong>Dr. <?php echo ucfirst($appointment['doctor_name']); ?></strong>
                                            <br>
                                            <small class="text-muted">General Practitioner</small>
                                        </div>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?></td>
                                    <td><?php echo date('g:i A', strtotime($appointment['appointment_time'])); ?></td>
                                    <td>
                                        <span class="appointment-status status-<?php echo strtolower($appointment['status']); ?>">
                                            <?php echo ucfirst($appointment['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-2 justify-content-center">
                                            <?php if (in_array($appointment['status'], ['cancelled', 'completed', 'confirmed'])): ?>
                                                <button class="btn btn-secondary btn-sm btn-disabled" disabled>
                                                    <i class="fas fa-edit me-1"></i>Update
                                                </button>
                                                <button class="btn btn-secondary btn-sm btn-disabled" disabled>
                                                    <i class="fas fa-trash me-1"></i>Delete
                                                </button>
                                            <?php else: ?>
                                                <form action="appointmentUpdateP.php" method="GET" class="d-inline">
                                                    <input type="hidden" name="aid" value="<?php echo $appointment['aid']; ?>">
                                                    <button type="submit" class="btn btn-primary btn-sm">
                                                        <i class="fas fa-edit me-1"></i>Update
                                                    </button>
                                                </form>
                                                <form action="" method="POST" class="d-inline" onsubmit="return confirmDelete();">
                                                    <input type="hidden" name="aid" value="<?php echo $appointment['aid']; ?>">
                                                    <button type="submit" name="deletebtn" class="btn btn-danger btn-sm">
                                                        <i class="fas fa-trash me-1"></i>Delete
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <nav aria-label="Appointments pagination">
                        <ul class="pagination">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>">Previous</a>
                                </li>
                            <?php endif; ?>
                            
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>">Next</a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.0.19/dist/sweetalert2.all.min.js"></script>
    
    <script>
        // Initialize app
        document.addEventListener('DOMContentLoaded', function() {
            initializeApp();
            startAutoRefresh();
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

            console.log('Enhanced Patient Dashboard Loaded');
        }

        // Auto-refresh functionality
        function startAutoRefresh() {
            setInterval(() => {
                updateStats();
                updateUpcomingAppointments();
            }, 30000); // Refresh every 30 seconds
        }

        // Update statistics
        function updateStats() {
            fetch('patientDashboard.php?ajax=stats')
                .then(response => response.json())
                .then(data => {
                    document.getElementById('total-appointments').textContent = data.total_appointments || 0;
                    document.getElementById('completed-appointments').textContent = data.completed_appointments || 0;
                    document.getElementById('pending-appointments').textContent = data.pending_appointments || 0;
                    document.getElementById('upcoming-appointments').textContent = data.upcoming_appointments || 0;
                    document.getElementById('unique-doctors').textContent = data.unique_doctors || 0;
                })
                .catch(error => console.error('Error updating stats:', error));
        }

        // Update upcoming appointments
        function updateUpcomingAppointments() {
            fetch('patientDashboard.php?ajax=upcoming')
                .then(response => response.json())
                .then(appointments => {
                    const container = document.getElementById('upcoming-appointments');
                    
                    if (appointments.length === 0) {
                        container.innerHTML = `
                            <div class="empty-state">
                                <i class="fas fa-calendar-times"></i>
                                <p>No upcoming appointments scheduled.</p>
                                <a href="appointmentPatient.php" class="btn btn-primary mt-3">
                                    <i class="fas fa-plus"></i> Book Appointment
                                </a>
                            </div>
                        `;
                        return;
                    }

                    let html = '';
                    appointments.forEach(appointment => {
                        const cardClass = appointment.is_today ? 'today' : (appointment.is_tomorrow ? 'tomorrow' : '');
                        const todayBadge = appointment.is_today ? '<span class="badge bg-warning ms-2">Today</span>' : '';
                        const tomorrowBadge = appointment.is_tomorrow ? '<span class="badge bg-info ms-2">Tomorrow</span>' : '';
                        
                        html += `
                            <div class="appointment-card ${cardClass}">
                                <div class="appointment-header">
                                    <div>
                                        <div class="appointment-doctor">Dr. ${appointment.doctor_name}</div>
                                        <div class="appointment-time">
                                            <i class="fas fa-calendar me-1"></i>
                                            ${appointment.formatted_date}
                                            <i class="fas fa-clock ms-2 me-1"></i>
                                            ${appointment.formatted_time}
                                            ${todayBadge}${tomorrowBadge}
                                        </div>
                                    </div>
                                    <span class="appointment-status status-${appointment.status.toLowerCase()}">
                                        ${appointment.status}
                                    </span>
                                </div>
                                
                                <div class="mt-2">
                                    <small class="text-muted">
                                        <i class="fas fa-stethoscope me-1"></i>
                                        ${appointment.specialization || 'General Practitioner'}
                                    </small>
                                    ${appointment.doctor_phone ? `
                                        <small class="text-muted ms-3">
                                            <i class="fas fa-phone me-1"></i>
                                            ${appointment.doctor_phone}
                                        </small>
                                    ` : ''}
                                </div>
                            </div>
                        `;
                    });
                    
                    container.innerHTML = html;
                })
                .catch(error => console.error('Error updating upcoming appointments:', error));
        }

        // Confirmation dialog for delete
        function confirmDelete() {
            return Swal.fire({
                title: 'Are you sure?',
                text: "You won't be able to revert this action!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, delete it!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                return result.isConfirmed;
            });
        }

        // Show success messages with SweetAlert
        <?php if (isset($appointment_success)): ?>
            Swal.fire({
                icon: 'success',
                title: 'Success!',
                text: '<?php echo $appointment_success; ?>',
                timer: 3000,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        <?php endif; ?>

        // Page visibility API - pause updates when tab is not active
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) {
                updateStats();
                updateUpcomingAppointments();
            }
        });
    </script>
</body>

</html>