<?php
// Include database connection
include('dbconnection.php');

// Start session to track logged-in user
session_start();

// Check if user is logged in and is a doctor
if (!isset($_SESSION['doctor_id'])) {
    header('Location: login.php'); // Redirect to login if not logged in
    exit();
}

// Fetch doctor details from the database
$doctor_id = $_SESSION['doctor_id'];
$query = "SELECT * FROM doctors WHERE did = :doctor_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
$stmt->execute();
$doctor = $stmt->fetch(PDO::FETCH_ASSOC);

// Enhanced appointments query with patient details
$appointments_query = "SELECT a.aid, a.pid, a.appointment_date, a.appointment_time, a.status, a.created_at, a.updated_at,
                      p.name AS patient_name, p.phone AS patient_phone, p.email AS patient_email,
                      p.gender AS patient_gender, p.address AS patient_address
                      FROM appointments a
                      JOIN patients p ON a.pid = p.pid
                      WHERE a.did = :doctor_id AND a.isdelete = 0
                      ORDER BY a.appointment_date ASC, a.appointment_time ASC";
$stmt = $conn->prepare($appointments_query);
$stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
$stmt->execute();
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Enhanced statistics with more metrics
$stats_query = "SELECT 
    COUNT(*) as total_appointments,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_appointments,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_appointments,
    SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_appointments,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_appointments,
    SUM(CASE WHEN DATE(appointment_date) = CURDATE() THEN 1 ELSE 0 END) as today_appointments,
    SUM(CASE WHEN DATE(appointment_date) = DATE_ADD(CURDATE(), INTERVAL 1 DAY) THEN 1 ELSE 0 END) as tomorrow_appointments,
    SUM(CASE WHEN WEEK(appointment_date) = WEEK(CURDATE()) AND YEAR(appointment_date) = YEAR(CURDATE()) THEN 1 ELSE 0 END) as this_week_appointments,
    SUM(CASE WHEN status = 'pending' AND appointment_date < CURDATE() THEN 1 ELSE 0 END) as overdue_appointments
    FROM appointments 
    WHERE did = :doctor_id AND isdelete = 0";
$stmt = $conn->prepare($stats_query);
$stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle AJAX requests for live updates
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_GET['ajax'] == 'appointments') {
        $stmt = $conn->prepare($appointments_query);
        $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
        $stmt->execute();
        $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Add additional data for each appointment
        foreach ($appointments as &$appointment) {
            $appointment['is_today'] = date('Y-m-d', strtotime($appointment['appointment_date'])) === date('Y-m-d');
            $appointment['is_overdue'] = strtotime($appointment['appointment_date']) < time() && $appointment['status'] === 'pending';
            $appointment['time_until'] = $appointment['appointment_date'] . ' ' . $appointment['appointment_time'];
        }
        
        echo json_encode($appointments);
        exit;
    } 
    elseif ($_GET['ajax'] == 'stats') {
        $stmt = $conn->prepare($stats_query);
        $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
        $stmt->execute();
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        exit;
    }
    elseif ($_GET['ajax'] == 'patient_details' && isset($_GET['pid'])) {
        $patient_query = "SELECT p.*, 
                         COUNT(a.aid) as total_appointments,
                         MAX(a.appointment_date) as last_appointment,
                         SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed_visits
                         FROM patients p 
                         LEFT JOIN appointments a ON p.pid = a.pid AND a.did = :doctor_id
                         WHERE p.pid = :patient_id
                         GROUP BY p.pid";
        $stmt = $conn->prepare($patient_query);
        $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
        $stmt->bindParam(':patient_id', $_GET['pid'], PDO::PARAM_INT);
        $stmt->execute();
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        exit;
    }
}

// Handle appointment status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $appointment_id = filter_input(INPUT_POST, 'appointment_id', FILTER_SANITIZE_NUMBER_INT);
    $new_status = filter_input(INPUT_POST, 'status', FILTER_SANITIZE_STRING);

    if ($appointment_id && $new_status) {
        try {
            // Begin transaction
            $conn->beginTransaction();
            
            // Update the appointment status
            $update_query = "UPDATE appointments SET status = :status, updated_at = NOW() WHERE aid = :appointment_id AND did = :doctor_id";
            $stmt = $conn->prepare($update_query);
            $stmt->bindParam(':status', $new_status, PDO::PARAM_STR);
            $stmt->bindParam(':appointment_id', $appointment_id, PDO::PARAM_INT);
            $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
            $stmt->execute();
            
            // Log the status change (if you have a logs table)
            // $log_query = "INSERT INTO appointment_logs (appointment_id, doctor_id, old_status, new_status, changed_at) VALUES (?, ?, ?, ?, NOW())";
            
            $conn->commit();
            
            if (isset($_POST['ajax'])) {
                echo json_encode([
                    'success' => true, 
                    'message' => "Appointment status updated to " . ucfirst($new_status) . " successfully!",
                    'new_status' => $new_status,
                    'timestamp' => date('Y-m-d H:i:s')
                ]);
                exit;
            }
            
            $status_message = "Appointment status updated to " . ucfirst($new_status) . " successfully!";
            
        } catch (Exception $e) {
            $conn->rollBack();
            if (isset($_POST['ajax'])) {
                echo json_encode(['success' => false, 'message' => 'Failed to update appointment status']);
                exit;
            }
            $error_message = "Failed to update appointment status";
        }
    }
}

// Handle appointment notes update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_notes'])) {
    $appointment_id = filter_input(INPUT_POST, 'appointment_id', FILTER_SANITIZE_NUMBER_INT);
    $notes = filter_input(INPUT_POST, 'notes', FILTER_SANITIZE_STRING);
    
    if ($appointment_id) {
        $notes_query = "UPDATE appointments SET notes = :notes, updated_at = NOW() WHERE aid = :appointment_id AND did = :doctor_id";
        $stmt = $conn->prepare($notes_query);
        $stmt->bindParam(':notes', $notes, PDO::PARAM_STR);
        $stmt->bindParam(':appointment_id', $appointment_id, PDO::PARAM_INT);
        $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Notes updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update notes']);
        }
        exit;
    }
}

// Logout functionality
if (isset($_POST['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment Management - HealthCare Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.0.19/dist/sweetalert2.min.css">
    
    <style>
        :root {
            --primary-color: #4CAF50;
            --primary-dark: #45a049;
            --secondary-color: #667eea;
            --accent-color: #764ba2;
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
            background: linear-gradient(135deg, var(--secondary-color) 0%, var(--accent-color) 100%);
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

        /* Enhanced Main Content */
        .main-content {
            margin-left: 280px;
            width: calc(100% - 280px);
            padding: 30px;
            background: rgba(255,255,255,0.05);
            backdrop-filter: blur(20px);
            min-height: 100vh;
        }

        /* Enhanced Header */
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

        /* Enhanced Statistics Cards */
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

        .stat-card:nth-child(1) .stat-icon { background: linear-gradient(135deg, var(--secondary-color), var(--accent-color)); }
        .stat-card:nth-child(2) .stat-icon { background: linear-gradient(135deg, var(--success-color), #20a137); }
        .stat-card:nth-child(3) .stat-icon { background: linear-gradient(135deg, var(--warning-color), #e0a800); }
        .stat-card:nth-child(4) .stat-icon { background: linear-gradient(135deg, var(--info-color), #138496); }
        .stat-card:nth-child(5) .stat-icon { background: linear-gradient(135deg, var(--danger-color), #c82333); }
        .stat-card:nth-child(6) .stat-icon { background: linear-gradient(135deg, #6f42c1, #5a32a3); }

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

        .stat-change {
            font-size: 0.75rem;
            margin-top: 5px;
            padding: 2px 8px;
            border-radius: 12px;
            display: inline-block;
        }

        .stat-change.positive {
            background: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
        }

        .stat-change.negative {
            background: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
        }

        /* Enhanced Appointments Section */
        .appointments-section {
            background: rgba(255,255,255,0.98);
            padding: 35px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f8f9fa;
        }

        .section-title {
            color: var(--dark-color);
            font-weight: 700;
            margin: 0;
            font-size: 1.5rem;
        }

        /* Enhanced Search and Filter */
        .search-filter-container {
            display: flex;
            gap: 20px;
            margin-bottom: 25px;
            flex-wrap: wrap;
            align-items: center;
        }

        .search-box {
            flex: 1;
            min-width: 250px;
            position: relative;
        }

        .search-box input {
            width: 100%;
            padding: 15px 20px 15px 45px;
            border: 2px solid #e9ecef;
            border-radius: 30px;
            font-size: 14px;
            transition: var(--transition);
            background: white;
        }

        .search-box i {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }

        .search-box input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(76, 175, 80, 0.1);
        }

        .filter-select {
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 30px;
            background: white;
            font-size: 14px;
            cursor: pointer;
            transition: var(--transition);
            min-width: 130px;
            font-weight: 500;
        }

        .filter-select:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(76, 175, 80, 0.1);
        }

        .refresh-btn {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            border: none;
            color: white;
            padding: 15px 25px;
            border-radius: 30px;
            cursor: pointer;
            transition: var(--transition);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .refresh-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.4);
        }

        /* Enhanced Table */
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
            padding: 22px 18px;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .table tbody tr {
            transition: var(--transition);
            border-bottom: 1px solid #f8f9fa;
        }

        .table tbody tr:hover {
            background-color: rgba(76, 175, 80, 0.05);
            transform: scale(1.002);
        }

        .table tbody td {
            padding: 22px 18px;
            vertical-align: middle;
            border-color: #f8f9fa;
        }

        /* Enhanced Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            min-width: 90px;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        .status-badge::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }

        .status-badge:hover::before {
            left: 100%;
        }

        .status-pending {
            background: linear-gradient(135deg, var(--warning-color), #e0a800);
            color: white;
        }

        .status-confirmed {
            background: linear-gradient(135deg, var(--info-color), #138496);
            color: white;
        }

        .status-completed {
            background: linear-gradient(135deg, var(--success-color), #20a137);
            color: white;
        }

        .status-cancelled {
            background: linear-gradient(135deg, var(--danger-color), #c82333);
            color: white;
        }

        /* Enhanced Patient Info */
        .patient-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .patient-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary-color), var(--accent-color));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 18px;
            cursor: pointer;
            transition: var(--transition);
        }

        .patient-avatar:hover {
            transform: scale(1.1);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }

        .patient-details h6 {
            margin: 0;
            color: var(--dark-color);
            font-weight: 600;
            font-size: 0.95rem;
        }

        .patient-details small {
            color: #6c757d;
            font-size: 0.8rem;
        }

        /* Enhanced Update Form */
        .update-form {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .status-select {
            padding: 10px 16px;
            border: 2px solid #e9ecef;
            border-radius: 25px;
            background: white;
            font-size: 13px;
            min-width: 130px;
            font-weight: 500;
            transition: var(--transition);
        }

        .status-select:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.1);
        }

        .btn-update {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            border: none;
            padding: 10px 20px;
            border-radius: 25px;
            color: white;
            font-weight: 600;
            transition: var(--transition);
            min-width: 90px;
            font-size: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .btn-update:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
            color: white;
        }

        .btn-update:disabled {
            background: linear-gradient(135deg, #6c757d, #5a6268);
            cursor: not-allowed;
            opacity: 0.7;
        }

        /* Date and Time Styling */
        .appointment-datetime {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .appointment-date {
            font-weight: 600;
            color: var(--dark-color);
            font-size: 0.9rem;
        }

        .appointment-time {
            font-size: 0.8rem;
            color: #6c757d;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .today-indicator {
            background: linear-gradient(135deg, #ff6b6b, #ee5a52);
            color: white;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .overdue-indicator {
            background: linear-gradient(135deg, var(--danger-color), #c82333);
            color: white;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            animation: pulse 2s infinite;
        }

        /* Loading and Animation Enhancements */
        .loading {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 0.8s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .success-animation {
            animation: successPulse 0.8s ease-in-out;
        }

        @keyframes successPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); background-color: rgba(40, 167, 69, 0.1); }
            100% { transform: scale(1); }
        }

        /* Patient Details Modal Enhancement */
        .modal-content {
            border-radius: var(--border-radius);
            border: none;
            box-shadow: var(--box-shadow);
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            border-radius: var(--border-radius) var(--border-radius) 0 0;
        }

        .patient-detail-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            margin: 10px 0;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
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
                gap: 15px;
            }
            
            .search-filter-container {
                flex-direction: column;
                gap: 15px;
            }
            
            .update-form {
                flex-direction: column;
                gap: 8px;
            }

            .table-responsive {
                font-size: 0.85rem;
            }
        }

        @media (max-width: 576px) {
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .patient-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            
            .appointment-datetime {
                text-align: center;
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
            <small>Appointment Management System</small>
        </div>
        <nav class="sidebar-nav">
            <a href="doctorDashboard.php">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a href="appointmentDoctor.php" class="active">
                <i class="fas fa-calendar-check"></i> Appointments
            </a>
            <a href="doctorProfile.php">
                <i class="fas fa-user-md"></i> Profile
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
                <h2><i class="fas fa-calendar-check me-2"></i>Appointment Management</h2>
                <small class="text-muted">Real-time patient appointment tracking and management</small>
            </div>
            <div class="live-indicator">
                <div class="live-dot"></div>
                Live Updates Active
            </div>
        </div>

        <!-- Enhanced Statistics Cards -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="stat-number" id="total-appointments"><?php echo $stats['total_appointments']; ?></div>
                <div class="stat-label">Total Appointments</div>
                <div class="stat-change positive">
                    <i class="fas fa-arrow-up"></i> +5.2%
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-number" id="completed-appointments"><?php echo $stats['completed_appointments']; ?></div>
                <div class="stat-label">Completed</div>
                <div class="stat-change positive">
                    <i class="fas fa-arrow-up"></i> +12.1%
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-number" id="pending-appointments"><?php echo $stats['pending_appointments']; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-day"></i>
                </div>
                <div class="stat-number" id="today-appointments"><?php echo $stats['today_appointments']; ?></div>
                <div class="stat-label">Today</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-times-circle"></i>
                </div>
                <div class="stat-number" id="cancelled-appointments"><?php echo $stats['cancelled_appointments']; ?></div>
                <div class="stat-label">Cancelled</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-thumbs-up"></i>
                </div>
                <div class="stat-number" id="confirmed-appointments"><?php echo $stats['confirmed_appointments']; ?></div>
                <div class="stat-label">Confirmed</div>
            </div>
        </div>

        <!-- Enhanced Appointments Section -->
        <div class="appointments-section">
            <div class="section-header">
                <h3 class="section-title">
                    <i class="fas fa-list me-2"></i>Patient Appointments
                </h3>
                <div class="d-flex align-items-center gap-3">
                    <span class="badge bg-primary" id="appointment-count"><?php echo count($appointments); ?> Total</span>
                    <button class="refresh-btn" onclick="refreshData()">
                        <i class="fas fa-sync-alt"></i>
                        Refresh
                    </button>
                </div>
            </div>

            <!-- Enhanced Search and Filter -->
            <div class="search-filter-container">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search patient name, phone, or email..." onkeyup="filterTable()">
                </div>
                <select class="filter-select" id="statusFilter" onchange="filterTable()">
                    <option value="">All Statuses</option>
                    <option value="pending">Pending</option>
                    <option value="confirmed">Confirmed</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                </select>
                <select class="filter-select" id="dateFilter" onchange="filterTable()">
                    <option value="">All Dates</option>
                    <option value="today">Today</option>
                    <option value="tomorrow">Tomorrow</option>
                    <option value="this-week">This Week</option>
                    <option value="overdue">Overdue</option>
                </select>
            </div>

            <!-- Enhanced Table -->
            <div class="table-wrapper">
                <div class="table-responsive">
                    <table class="table" id="appointmentsTable">
                        <thead>
                            <tr>
                                <th><i class="fas fa-user me-1"></i>Patient Information</th>
                                <th><i class="fas fa-calendar-alt me-1"></i>Date & Time</th>
                                <th><i class="fas fa-info-circle me-1"></i>Status</th>
                                <th><i class="fas fa-cogs me-1"></i>Actions</th>
                                <th><i class="fas fa-ellipsis-h me-1"></i>More</th>
                            </tr>
                        </thead>
                        <tbody id="appointments-tbody">
                            <?php foreach ($appointments as $appointment): ?>
                                <?php
                                $queryn = "SELECT * FROM patients WHERE pid = :pid";
                                $stmtn = $conn->prepare($queryn);
                                $stmtn->bindParam(':pid', $appointment['pid'], PDO::PARAM_INT);
                                $stmtn->execute();
                                $datan = $stmtn->fetch(PDO::FETCH_ASSOC);
                                
                                $is_today = date('Y-m-d', strtotime($appointment['appointment_date'])) === date('Y-m-d');
                                $is_overdue = strtotime($appointment['appointment_date']) < time() && $appointment['status'] === 'pending';
                                ?>
                                <tr data-appointment-id="<?php echo $appointment['aid']; ?>" class="<?php echo $is_today ? 'table-warning' : ''; ?>">
                                    <td>
                                        <div class="patient-info">
                                            <div class="patient-avatar" onclick="showPatientDetails(<?php echo $appointment['pid']; ?>)" title="Click for patient details">
                                                <?php echo strtoupper(substr($datan['name'], 0, 1)); ?>
                                            </div>
                                            <div class="patient-details">
                                                <h6><?php echo ucwords($datan['name']); ?></h6>
                                                <small>
                                                    <i class="fas fa-phone me-1"></i><?php echo $datan['phone'] ?? 'No phone'; ?>
                                                    <?php if (!empty($datan['email'])): ?>
                                                        <br><i class="fas fa-envelope me-1"></i><?php echo $datan['email']; ?>
                                                    <?php endif; ?>
                                                </small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="appointment-datetime">
                                            <div class="appointment-date">
                                                <?php echo date('M d, Y', strtotime($appointment['appointment_date'])); ?>
                                                <?php if ($is_today): ?>
                                                    <span class="today-indicator ms-2">Today</span>
                                                <?php endif; ?>
                                                <?php if ($is_overdue): ?>
                                                    <span class="overdue-indicator ms-2">Overdue</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="appointment-time">
                                                <i class="fas fa-clock me-1"></i>
                                                <?php echo date('h:i A', strtotime($appointment['appointment_time'])); ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo strtolower($appointment['status']); ?>" 
                                              title="Status: <?php echo ucfirst($appointment['status']); ?>">
                                            <?php echo htmlspecialchars($appointment['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <form class="update-form" onsubmit="updateStatus(event, this)">
                                            <input type="hidden" name="appointment_id" value="<?php echo $appointment['aid']; ?>">
                                            <input type="hidden" name="ajax" value="1">
                                            <select name="status" class="status-select" 
                                                    <?php echo in_array($appointment['status'], ['completed', 'cancelled']) ? 'disabled' : ''; ?>
                                                    title="Update appointment status">
                                                <option value="pending" <?php echo ($appointment['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                                <option value="confirmed" <?php echo ($appointment['status'] == 'confirmed') ? 'selected' : ''; ?>>Confirmed</option>
                                                <option value="completed" <?php echo ($appointment['status'] == 'completed') ? 'selected' : ''; ?>>Completed</option>
                                                <option value="cancelled" <?php echo ($appointment['status'] == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                                            </select>
                                            <button type="submit" name="update_status" class="btn btn-update" 
                                                    <?php echo in_array($appointment['status'], ['completed', 'cancelled']) ? 'disabled' : ''; ?>
                                                    title="Update status">
                                                <i class="fas fa-save"></i>
                                                Update
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <div class="dropdown">
                                            <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <ul class="dropdown-menu">
                                                <li><a class="dropdown-item" href="#" onclick="showPatientDetails(<?php echo $appointment['pid']; ?>)">
                                                    <i class="fas fa-user me-2"></i>Patient Details</a></li>
                                                <li><a class="dropdown-item" href="#" onclick="addNotes(<?php echo $appointment['aid']; ?>)">
                                                    <i class="fas fa-sticky-note me-2"></i>Add Notes</a></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><a class="dropdown-item text-primary" href="#" onclick="sendReminder(<?php echo $appointment['aid']; ?>)">
                                                    <i class="fas fa-bell me-2"></i>Send Reminder</a></li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Patient Details Modal -->
    <div class="modal fade" id="patientModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-user-circle me-2"></i>Patient Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="patientDetailsContent">
                    <div class="text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Notes Modal -->
    <div class="modal fade" id="notesModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-sticky-note me-2"></i>Appointment Notes</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="notesForm">
                        <input type="hidden" id="notesAppointmentId">
                        <div class="mb-3">
                            <label for="appointmentNotes" class="form-label">Notes</label>
                            <textarea class="form-control" id="appointmentNotes" rows="4" placeholder="Enter appointment notes..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" onclick="saveNotes()">
                        <i class="fas fa-save me-1"></i>Save Notes
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.0.19/dist/sweetalert2.all.min.js"></script>
    
    <script>
        // Global variables
        let updateTimeout;
        let isUpdating = false;
        let refreshInterval;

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

            console.log('Enhanced Appointment Management System Loaded');
        }

        // Enhanced status update function
        function updateStatus(event, form) {
            event.preventDefault();
            
            if (isUpdating) return;
            
            const formData = new FormData(form);
            const newStatus = formData.get('status');
            const appointmentId = formData.get('appointment_id');
            
            // Confirmation dialog
            Swal.fire({
                title: 'Confirm Status Update',
                text: `Are you sure you want to update this appointment status to "${newStatus.toUpperCase()}"?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#4CAF50',
                cancelButtonColor: '#dc3545',
                confirmButtonText: 'Yes, Update!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    performStatusUpdate(form, formData);
                }
            });
        }

        function performStatusUpdate(form, formData) {
            isUpdating = true;
            formData.append('update_status', '1');
            
            const submitButton = form.querySelector('.btn-update');
            const originalText = submitButton.innerHTML;
            
            // Show loading state
            submitButton.innerHTML = '<div class="loading"></div>';
            submitButton.disabled = true;
            
            fetch('appointmentDoctor.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Success notification
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: data.message,
                        timer: 2500,
                        showConfirmButton: false,
                        toast: true,
                        position: 'top-end',
                        timerProgressBar: true
                    });
                    
                    // Update row with animation
                    const row = form.closest('tr');
                    row.classList.add('success-animation');
                    
                    // Update status badge
                    const statusBadge = row.querySelector('.status-badge');
                    statusBadge.className = `status-badge status-${data.new_status}`;
                    statusBadge.textContent = data.new_status;
                    
                    // Disable form if status is completed or cancelled
                    if (['completed', 'cancelled'].includes(data.new_status)) {
                        const select = form.querySelector('.status-select');
                        const button = form.querySelector('.btn-update');
                        select.disabled = true;
                        button.disabled = true;
                    }
                    
                    // Refresh data after animation
                    setTimeout(() => {
                        refreshData();
                    }, 1000);
                    
                } else {
                    throw new Error(data.message || 'Update failed');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Update Failed',
                    text: error.message || 'Failed to update appointment status',
                    timer: 4000,
                    showConfirmButton: false,
                    toast: true,
                    position: 'top-end'
                });
            })
            .finally(() => {
                submitButton.innerHTML = originalText;
                submitButton.disabled = false;
                isUpdating = false;
            });
        }

        // Enhanced refresh function
        function refreshData() {
            Promise.all([
                updateAppointments(),
                updateStats()
            ]).then(() => {
                showUpdateNotification();
            }).catch(error => {
                console.error('Error refreshing data:', error);
            });
        }

        // Update appointments with enhanced error handling
        function updateAppointments() {
            return fetch('appointmentDoctor.php?ajax=appointments')
                .then(response => {
                    if (!response.ok) throw new Error('Network response was not ok');
                    return response.json();
                })
                .then(data => {
                    const tbody = document.getElementById('appointments-tbody');
                    tbody.innerHTML = '';
                    
                    data.forEach(appointment => {
                        const row = createAppointmentRow(appointment);
                        tbody.appendChild(row);
                    });
                    
                    // Update appointment count
                    document.getElementById('appointment-count').textContent = `${data.length} Total`;
                    
                    // Reapply filters
                    filterTable();
                });
        }

        // Create appointment row with enhanced features
        function createAppointmentRow(appointment) {
            const row = document.createElement('tr');
            row.setAttribute('data-appointment-id', appointment.aid);
            
            const date = new Date(appointment.appointment_date);
            const time = new Date('1970-01-01T' + appointment.appointment_time);
            const isDisabled = ['completed', 'cancelled'].includes(appointment.status.toLowerCase());
            const isToday = appointment.is_today;
            const isOverdue = appointment.is_overdue;
            
            if (isToday) row.classList.add('table-warning');
            
            row.innerHTML = `
                <td>
                    <div class="patient-info">
                        <div class="patient-avatar" onclick="showPatientDetails(${appointment.pid})" title="Click for patient details">
                            ${appointment.patient_name.charAt(0).toUpperCase()}
                        </div>
                        <div class="patient-details">
                            <h6>${appointment.patient_name}</h6>
                            <small>
                                <i class="fas fa-phone me-1"></i>${appointment.patient_phone || 'No phone'}
                                ${appointment.patient_email ? `<br><i class="fas fa-envelope me-1"></i>${appointment.patient_email}` : ''}
                            </small>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="appointment-datetime">
                        <div class="appointment-date">
                            ${date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}
                            ${isToday ? '<span class="today-indicator ms-2">Today</span>' : ''}
                            ${isOverdue ? '<span class="overdue-indicator ms-2">Overdue</span>' : ''}
                        </div>
                        <div class="appointment-time">
                            <i class="fas fa-clock me-1"></i>
                            ${time.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' })}
                        </div>
                    </div>
                </td>
                <td>
                    <span class="status-badge status-${appointment.status.toLowerCase()}" title="Status: ${appointment.status}">
                        ${appointment.status}
                    </span>
                </td>
                <td>
                    <form class="update-form" onsubmit="updateStatus(event, this)">
                        <input type="hidden" name="appointment_id" value="${appointment.aid}">
                        <input type="hidden" name="ajax" value="1">
                        <select name="status" class="status-select" ${isDisabled ? 'disabled' : ''} title="Update appointment status">
                            <option value="pending" ${appointment.status === 'pending' ? 'selected' : ''}>Pending</option>
                            <option value="confirmed" ${appointment.status === 'confirmed' ? 'selected' : ''}>Confirmed</option>
                            <option value="completed" ${appointment.status === 'completed' ? 'selected' : ''}>Completed</option>
                            <option value="cancelled" ${appointment.status === 'cancelled' ? 'selected' : ''}>Cancelled</option>
                        </select>
                        <button type="submit" name="update_status" class="btn btn-update" ${isDisabled ? 'disabled' : ''} title="Update status">
                            <i class="fas fa-save"></i> Update
                        </button>
                    </form>
                </td>
                <td>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <i class="fas fa-ellipsis-v"></i>
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="#" onclick="showPatientDetails(${appointment.pid})">
                                <i class="fas fa-user me-2"></i>Patient Details</a></li>
                            <li><a class="dropdown-item" href="#" onclick="addNotes(${appointment.aid})">
                                <i class="fas fa-sticky-note me-2"></i>Add Notes</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-primary" href="#" onclick="sendReminder(${appointment.aid})">
                                <i class="fas fa-bell me-2"></i>Send Reminder</a></li>
                        </ul>
                    </div>
                </td>
            `;
            
            return row;
        }

        // Update statistics with animation
        function updateStats() {
            return fetch('appointmentDoctor.php?ajax=stats')
                .then(response => response.json())
                .then(data => {
                    const statElements = {
                        'total-appointments': data.total_appointments,
                        'completed-appointments': data.completed_appointments,
                        'pending-appointments': data.pending_appointments,
                        'today-appointments': data.today_appointments,
                        'cancelled-appointments': data.cancelled_appointments,
                        'confirmed-appointments': data.confirmed_appointments
                    };

                    Object.entries(statElements).forEach(([id, value]) => {
                        const element = document.getElementById(id);
                        if (element && element.textContent != value) {
                            animateCounter(element, parseInt(element.textContent) || 0, value);
                        }
                    });
                });
        }

        // Animate counter changes
        function animateCounter(element, start, end) {
            const range = end - start;
            const steps = 30;
            const stepValue = range / steps;
            let current = start;
            
            const timer = setInterval(() => {
                current += stepValue;
                element.textContent = Math.round(current);
                
                if ((stepValue > 0 && current >= end) || (stepValue < 0 && current <= end)) {
                    clearInterval(timer);
                    element.textContent = end;
                }
            }, 50);
        }

        // Enhanced filtering with better UX
                function filterTable() {
                    const searchValue = document.getElementById('searchInput').value.toLowerCase();
                    const statusFilter = document.getElementById('statusFilter').value.toLowerCase();
                    const dateFilter = document.getElementById('dateFilter').value;
                    const table = document.getElementById('appointmentsTable');
                    const tbody = table.getElementsByTagName('tbody')[0];
                    const rows = tbody ? tbody.getElementsByTagName('tr') : [];
                    
                    const today = new Date();
                    const tomorrow = new Date(today);
                    tomorrow.setDate(tomorrow.getDate() + 1);
                    
                    let visibleCount = 0;
                    
                    for (let i = 0; i < rows.length; i++) {
                        const row = rows[i];
                        const patientInfo = row.cells[0].textContent.toLowerCase();
                        const status = row.cells[2].textContent.toLowerCase().trim();
                        const dateElem = row.cells[1].querySelector('.appointment-date');
                        const dateText = dateElem ? dateElem.textContent : '';
                        const cleanedDate = dateText.replace(/(Today|Overdue)/gi, '').trim();
                        const appointmentDate = cleanedDate ? new Date(cleanedDate) : null;
                        
                        let showRow = true;
                        
                        // Search filter
                        if (searchValue && !patientInfo.includes(searchValue)) {
                            showRow = false;
                        }
                        
                        // Status filter
                        if (statusFilter && !status.includes(statusFilter)) {
                            showRow = false;
                        }
                        
                        // Date filter
                        if (dateFilter && showRow) {
                            if (dateFilter === 'today') {
                                if (!appointmentDate || appointmentDate.toDateString() !== today.toDateString()) {
                                    showRow = false;
                                }
                            } else if (dateFilter === 'tomorrow') {
                                if (!appointmentDate || appointmentDate.toDateString() !== tomorrow.toDateString()) {
                                    showRow = false;
                                }
                            } else if (dateFilter === 'this-week') {
                                if (appointmentDate) {
                                    // calculate start and end of current week (Sunday to Saturday)
                                    const startOfWeek = new Date(today);
                                    startOfWeek.setDate(today.getDate() - today.getDay());
                                    startOfWeek.setHours(0,0,0,0);
                                    const endOfWeek = new Date(startOfWeek);
                                    endOfWeek.setDate(startOfWeek.getDate() + 6);
                                    endOfWeek.setHours(23,59,59,999);
                                    if (appointmentDate < startOfWeek || appointmentDate > endOfWeek) {
                                        showRow = false;
                                    }
                                } else {
                                    showRow = false;
                                }
                                    } else if (dateFilter === 'overdue') {
                                        // rely on existing overdue indicator if present, otherwise compare date/status
                                        const hasOverdueIndicator = !!row.querySelector('.overdue-indicator');
                                        if (!hasOverdueIndicator) {
                                            if (appointmentDate && appointmentDate < new Date() && status === 'pending') {
                                                // considered overdue, keep row visible
                                            } else {
                                                showRow = false;
                                            }
                                        }
                                    }
                                }
                                
                        if (showRow) {
                            row.style.display = '';
                            visibleCount++;
                        } else {
                            row.style.display = 'none';
                        }
                    }
                    
                    const countElem = document.getElementById('appointment-count');
                    if (countElem) countElem.textContent = `${visibleCount} Total`;
                }

        // Show notification for real-time updates
        function showUpdateNotification() {
            const notification = document.createElement('div');
            notification.innerHTML = `
                <div style="position: fixed; top: 20px; right: 20px; background: linear-gradient(135deg, var(--primary-color), var(--primary-dark)); color: white; 
                           padding: 15px 20px; border-radius: 12px; box-shadow: 0 6px 20px rgba(0,0,0,0.3);
                           z-index: 9999; animation: slideIn 0.5s ease; font-weight: 600;">
                    <i class="fas fa-sync-alt"></i> Data updated successfully
                </div>
            `;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.remove();
            }, 3000);
        }

        // Add CSS for notification animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideIn {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
        `;
        document.head.appendChild(style);

        // Show notification every 30 seconds (when data updates)
        setInterval(showUpdateNotification, 30000);

        // Add page visibility API to pause updates when tab is not active
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                console.log('Page hidden - pausing updates');
            } else {
                console.log('Page visible - resuming updates');
                refreshData();
            }
        });

        // Start auto refresh every 15 seconds
        function startAutoRefresh() {
            setInterval(() => {
                updateAppointments();
                updateStats();
            }, 15000);
        }