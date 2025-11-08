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
$patient_id = $_SESSION['patient_id'];
$query = "SELECT * FROM patients WHERE pid = :patient_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':patient_id', $patient_id);
$stmt->execute();
$patient = $stmt->fetch(PDO::FETCH_ASSOC);

// Get patient's appointment statistics
$stats_query = "SELECT 
    COUNT(*) as total_appointments,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_appointments,
    MIN(appointment_date) as first_appointment,
    MAX(appointment_date) as last_appointment,
    COUNT(DISTINCT did) as unique_doctors,
    SUM(CASE WHEN appointment_date > CURDATE() THEN 1 ELSE 0 END) as upcoming_appointments
    FROM appointments 
    WHERE pid = :patient_id AND isdelete = 0";
$stmt = $conn->prepare($stats_query);
$stmt->bindParam(':patient_id', $patient_id);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = filter_input(INPUT_POST, 'name', FILTER_SANITIZE_STRING);
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $phone = filter_input(INPUT_POST, 'phone', FILTER_SANITIZE_STRING);
    $address = filter_input(INPUT_POST, 'address', FILTER_SANITIZE_STRING);
    $dob = filter_input(INPUT_POST, 'dob', FILTER_SANITIZE_STRING);
    $gender = filter_input(INPUT_POST, 'gender', FILTER_SANITIZE_STRING);
    $emergency_contact = filter_input(INPUT_POST, 'emergency_contact', FILTER_SANITIZE_STRING);
    $emergency_phone = filter_input(INPUT_POST, 'emergency_phone', FILTER_SANITIZE_STRING);
    $medical_conditions = filter_input(INPUT_POST, 'medical_conditions', FILTER_SANITIZE_STRING);
    $allergies = filter_input(INPUT_POST, 'allergies', FILTER_SANITIZE_STRING);

    try {
        $update_query = "UPDATE patients SET 
            name = :name, 
            email = :email, 
            phone = :phone, 
            address = :address, 
            dob = :dob, 
            gender = :gender,
            emergency_contact = :emergency_contact,
            emergency_phone = :emergency_phone,
            medical_conditions = :medical_conditions,
            allergies = :allergies,
            updated_at = NOW()
            WHERE pid = :patient_id";
        
        $stmt = $conn->prepare($update_query);
        $stmt->bindParam(':name', $name);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':phone', $phone);
        $stmt->bindParam(':address', $address);
        $stmt->bindParam(':dob', $dob);
        $stmt->bindParam(':gender', $gender);
        $stmt->bindParam(':emergency_contact', $emergency_contact);
        $stmt->bindParam(':emergency_phone', $emergency_phone);
        $stmt->bindParam(':medical_conditions', $medical_conditions);
        $stmt->bindParam(':allergies', $allergies);
        $stmt->bindParam(':patient_id', $patient_id);
        
        if ($stmt->execute()) {
            $success_message = "Profile updated successfully!";
            // Refresh patient data
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':patient_id', $patient_id);
            $stmt->execute();
            $patient = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $error_message = "Failed to update profile.";
        }
    } catch (Exception $e) {
        $error_message = "Error updating profile: " . $e->getMessage();
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if ($new_password === $confirm_password) {
        // Verify current password (assuming passwords are hashed)
        if (password_verify($current_password, $patient['password']) || $current_password === $patient['password']) {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            $password_query = "UPDATE patients SET password = :password, updated_at = NOW() WHERE pid = :patient_id";
            $stmt = $conn->prepare($password_query);
            $stmt->bindParam(':password', $hashed_password);
            $stmt->bindParam(':patient_id', $patient_id);
            
            if ($stmt->execute()) {
                $password_success = "Password changed successfully!";
            } else {
                $password_error = "Failed to change password.";
            }
        } else {
            $password_error = "Current password is incorrect.";
        }
    } else {
        $password_error = "New passwords do not match.";
    }
}

// Handle profile picture upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_picture'])) {
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === 0) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $file_type = $_FILES['profile_picture']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            $upload_dir = 'uploads/profile_pictures/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_extension = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
            $new_filename = 'patient_' . $patient_id . '_' . time() . '.' . $file_extension;
            $upload_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $upload_path)) {
                // Update database with new profile picture path
                $picture_query = "UPDATE patients SET profile_picture = :picture_path WHERE pid = :patient_id";
                $stmt = $conn->prepare($picture_query);
                $stmt->bindParam(':picture_path', $upload_path);
                $stmt->bindParam(':patient_id', $patient_id);
                
                if ($stmt->execute()) {
                    $picture_success = "Profile picture updated successfully!";
                    $patient['profile_picture'] = $upload_path;
                }
            }
        } else {
            $picture_error = "Please upload a valid image file (JPEG, PNG, or GIF).";
        }
    }
}

// Handle logout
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
    <title>My Profile - HealthCare Portal</title>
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

        /* Profile Container */
        .profile-container {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        /* Profile Card */
        .profile-card {
            background: rgba(255,255,255,0.98);
            padding: 35px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
            text-align: center;
            height: fit-content;
        }

        .profile-picture-container {
            position: relative;
            display: inline-block;
            margin-bottom: 25px;
        }

        .profile-picture {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 5px solid var(--primary-color);
            box-shadow: 0 8px 30px rgba(0,0,0,0.2);
            transition: var(--transition);
        }

        .profile-picture:hover {
            transform: scale(1.05);
        }

        .profile-picture-default {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: white;
            font-weight: 700;
            border: 5px solid var(--primary-color);
            box-shadow: 0 8px 30px rgba(0,0,0,0.2);
        }

        .upload-btn {
            position: absolute;
            bottom: 10px;
            right: 10px;
            background: var(--primary-color);
            color: white;
            border: none;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: var(--transition);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }

        .upload-btn:hover {
            background: var(--primary-dark);
            transform: scale(1.1);
        }

        .profile-name {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark-color);
            margin-bottom: 8px;
        }

        .profile-title {
            color: var(--primary-color);
            font-weight: 600;
            margin-bottom: 20px;
            font-size: 1.1rem;
        }

        .profile-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 25px;
        }

        .stat-item {
            background: rgba(76, 175, 80, 0.1);
            padding: 15px;
            border-radius: 12px;
            text-align: center;
        }

        .stat-number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
            display: block;
        }

        .stat-label {
            font-size: 0.8rem;
            color: #6c757d;
            font-weight: 500;
        }

        /* Profile Details */
        .profile-details {
            background: rgba(255,255,255,0.98);
            padding: 35px;
            border-radius: 20px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.2);
        }

        .section-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f8f9fa;
        }

        .section-title {
            color: var(--dark-color);
            font-weight: 700;
            margin: 0;
            font-size: 1.3rem;
        }

        .edit-btn {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 25px;
            cursor: pointer;
            transition: var(--transition);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .edit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.4);
        }

        /* Form Styling */
        .form-group {
            margin-bottom: 25px;
        }

        .form-label {
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 8px;
            display: block;
        }

        .form-control {
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            font-size: 0.95rem;
            transition: var(--transition);
            background: white;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(76, 175, 80, 0.1);
        }

        .form-control[readonly] {
            background: #f8f9fa;
            border-color: #e9ecef;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            border: none;
            padding: 12px 30px;
            border-radius: 25px;
            color: white;
            font-weight: 600;
            transition: var(--transition);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.4);
            color: white;
        }

        .btn-secondary {
            background: #6c757d;
            border: none;
            padding: 12px 30px;
            border-radius: 25px;
            color: white;
            font-weight: 600;
            transition: var(--transition);
        }

        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }

        /* Tabs */
        .nav-tabs {
            border: none;
            margin-bottom: 30px;
        }

        .nav-tabs .nav-link {
            border: none;
            background: rgba(108, 117, 125, 0.1);
            color: #6c757d;
            padding: 12px 25px;
            border-radius: 25px;
            margin-right: 10px;
            font-weight: 600;
            transition: var(--transition);
        }

        .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
        }

        /* Medical Information Section */
        .medical-info {
            background: rgba(255, 245, 157, 0.1);
            border-left: 4px solid var(--warning-color);
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
        }

        .medical-info h6 {
            color: var(--warning-color);
            font-weight: 700;
            margin-bottom: 15px;
        }

        /* Emergency Contact Section */
        .emergency-contact {
            background: rgba(220, 53, 69, 0.1);
            border-left: 4px solid var(--danger-color);
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
        }

        .emergency-contact h6 {
            color: var(--danger-color);
            font-weight: 700;
            margin-bottom: 15px;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .profile-container {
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
            
            .profile-stats {
                grid-template-columns: repeat(4, 1fr);
            }
        }

        @media (max-width: 576px) {
            .profile-stats {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .profile-picture, .profile-picture-default {
                width: 120px;
                height: 120px;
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

        /* Health Score */
        .health-score {
            background: linear-gradient(135deg, var(--success-color), #20a137);
            color: white;
            padding: 20px;
            border-radius: 12px;
            text-align: center;
            margin-top: 20px;
        }

        .health-score h5 {
            margin-bottom: 10px;
            font-weight: 700;
        }

        .score-value {
            font-size: 2rem;
            font-weight: 800;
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
            <small>Patient Profile</small>
        </div>
        <nav class="sidebar-nav">
            <a href="patientDashboard.php">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a href="appointmentPatient.php">
                <i class="fas fa-calendar-check"></i> Appointments
            </a>
            <a href="patientProfile.php" class="active">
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
                <h2><i class="fas fa-user-circle me-2"></i>My Health Profile</h2>
                <small class="text-muted">Manage your personal information and medical details</small>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($password_success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i><?php echo $password_success; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($password_error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $password_error; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($picture_success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i><?php echo $picture_success; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($picture_error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $picture_error; ?>
            </div>
        <?php endif; ?>

        <!-- Profile Container -->
        <div class="profile-container">
            <!-- Profile Card -->
            <div class="profile-card">
                <div class="profile-picture-container">
                    <?php if (!empty($patient['profile_picture']) && file_exists($patient['profile_picture'])): ?>
                        <img src="<?php echo $patient['profile_picture']; ?>" alt="Profile Picture" class="profile-picture">
                    <?php else: ?>
                        <div class="profile-picture-default">
                            <?php echo strtoupper(substr($patient['name'], 0, 1)); ?>
                        </div>
                    <?php endif; ?>
                    
                    <form action="" method="POST" enctype="multipart/form-data" style="display: none;" id="pictureForm">
                        <input type="file" name="profile_picture" id="profilePictureInput" accept="image/*" onchange="this.form.submit();">
                        <input type="hidden" name="upload_picture" value="1">
                    </form>
                    
                    <button class="upload-btn" onclick="document.getElementById('profilePictureInput').click();" title="Change Profile Picture">
                        <i class="fas fa-camera"></i>
                    </button>
                </div>

                <div class="profile-name"><?php echo ucwords($patient['name']); ?></div>
                <div class="profile-title">Patient ID: #<?php echo str_pad($patient['pid'], 6, '0', STR_PAD_LEFT); ?></div>
                
                <div class="profile-stats">
                    <div class="stat-item">
                        <span class="stat-number"><?php echo $stats['total_appointments'] ?? 0; ?></span>
                        <span class="stat-label">Total Visits</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number"><?php echo $stats['completed_appointments'] ?? 0; ?></span>
                        <span class="stat-label">Completed</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number"><?php echo $stats['unique_doctors'] ?? 0; ?></span>
                        <span class="stat-label">Doctors</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number"><?php echo $stats['upcoming_appointments'] ?? 0; ?></span>
                        <span class="stat-label">Upcoming</span>
                    </div>
                </div>

                <!-- Health Score -->
                <div class="health-score">
                    <h5><i class="fas fa-heart-pulse me-2"></i>Health Score</h5>
                    <div class="score-value">
                        <?php 
                        $health_score = min(100, max(0, 85 + ($stats['completed_appointments'] * 2) - ($stats['total_appointments'] - $stats['completed_appointments'])));
                        echo $health_score;
                        ?>%
                    </div>
                    <small>Based on appointment history</small>
                </div>
            </div>

            <!-- Profile Details -->
            <div class="profile-details">
                <!-- Navigation Tabs -->
                <ul class="nav nav-tabs" id="profileTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="personal-tab" data-bs-toggle="tab" data-bs-target="#personal-content" type="button" role="tab">
                            <i class="fas fa-user me-2"></i>Personal Info
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="medical-tab" data-bs-toggle="tab" data-bs-target="#medical-content" type="button" role="tab">
                            <i class="fas fa-notes-medical me-2"></i>Medical Info
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="security-tab" data-bs-toggle="tab" data-bs-target="#security-content" type="button" role="tab">
                            <i class="fas fa-lock me-2"></i>Security
                        </button>
                    </li>
                </ul>

                <!-- Tab Content -->
                <div class="tab-content" id="profileTabContent">
                    <!-- Personal Information Tab -->
                    <div class="tab-pane fade show active" id="personal-content" role="tabpanel">
                        <div class="section-header">
                            <h3 class="section-title">Personal Information</h3>
                            <button class="edit-btn" onclick="toggleEdit()">
                                <i class="fas fa-edit"></i>
                                <span id="editBtnText">Edit Profile</span>
                            </button>
                        </div>

                        <form action="" method="POST" id="profileForm">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label">Full Name</label>
                                        <input type="text" name="name" class="form-control profile-input" value="<?php echo ucwords($patient['name']); ?>" readonly>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Email Address</label>
                                        <input type="email" name="email" class="form-control profile-input" value="<?php echo $patient['email']; ?>" readonly>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Phone Number</label>
                                        <input type="tel" name="phone" class="form-control profile-input" value="<?php echo $patient['phone']; ?>" readonly>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Gender</label>
                                        <select name="gender" class="form-control profile-input" disabled>
                                            <option value="male" <?php echo ($patient['gender'] == 'male') ? 'selected' : ''; ?>>Male</option>
                                            <option value="female" <?php echo ($patient['gender'] == 'female') ? 'selected' : ''; ?>>Female</option>
                                            <option value="other" <?php echo ($patient['gender'] == 'other') ? 'selected' : ''; ?>>Other</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label">Date of Birth</label>
                                        <input type="date" name="dob" class="form-control profile-input" value="<?php echo $patient['dob']; ?>" readonly>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Address</label>
                                        <textarea name="address" class="form-control profile-input" rows="3" readonly><?php echo $patient['address']; ?></textarea>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Age</label>
                                        <input type="text" class="form-control" value="<?php echo date('Y') - date('Y', strtotime($patient['dob'])); ?> years old" readonly>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-actions" style="display: none;">
                                <button type="submit" name="update_profile" class="btn btn-primary me-3">
                                    <i class="fas fa-save me-2"></i>Save Changes
                                </button>
                                <button type="button" class="btn btn-secondary" onclick="cancelEdit()">
                                    <i class="fas fa-times me-2"></i>Cancel
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Medical Information Tab -->
                    <div class="tab-pane fade" id="medical-content" role="tabpanel">
                        <div class="section-header">
                            <h3 class="section-title">Medical Information</h3>
                        </div>

                        <form action="" method="POST" id="medicalForm">
                            <!-- Emergency Contact -->
                            <div class="emergency-contact">
                                <h6><i class="fas fa-phone-alt me-2"></i>Emergency Contact</h6>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Contact Name</label>
                                            <input type="text" name="emergency_contact" class="form-control medical-input" value="<?php echo $patient['emergency_contact'] ?? ''; ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label">Contact Phone</label>
                                            <input type="tel" name="emergency_phone" class="form-control medical-input" value="<?php echo $patient['emergency_phone'] ?? ''; ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Medical Conditions -->
                            <div class="medical-info">
                                <h6><i class="fas fa-notes-medical me-2"></i>Medical Information</h6>
                                <div class="form-group">
                                    <label class="form-label">Medical Conditions</label>
                                    <textarea name="medical_conditions" class="form-control medical-input" rows="3" placeholder="List any chronic conditions, medications, or ongoing treatments..." readonly><?php echo $patient['medical_conditions'] ?? ''; ?></textarea>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Allergies</label>
                                    <textarea name="allergies" class="form-control medical-input" rows="3" placeholder="List any known allergies to medications, foods, or other substances..." readonly><?php echo $patient['allergies'] ?? ''; ?></textarea>
                                </div>
                            </div>

                            <div class="form-actions-medical" style="display: none;">
                                <button type="submit" name="update_profile" class="btn btn-primary me-3">
                                    <i class="fas fa-save me-2"></i>Update Medical Info
                                </button>
                                <button type="button" class="btn btn-secondary" onclick="cancelMedicalEdit()">
                                    <i class="fas fa-times me-2"></i>Cancel
                                </button>
                            </div>
                        </form>

                        <button class="btn btn-primary" onclick="toggleMedicalEdit()">
                            <i class="fas fa-edit me-2"></i>Edit Medical Information
                        </button>
                    </div>

                    <!-- Security Tab -->
                    <div class="tab-pane fade" id="security-content" role="tabpanel">
                        <div class="section-header">
                            <h3 class="section-title">Change Password</h3>
                        </div>

                        <form action="" method="POST" id="passwordForm">
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label class="form-label">Current Password</label>
                                        <input type="password" name="current_password" class="form-control" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">New Password</label>
                                        <input type="password" name="new_password" class="form-control" required minlength="6">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Confirm New Password</label>
                                        <input type="password" name="confirm_password" class="form-control" required minlength="6">
                                    </div>
                                </div>
                            </div>
                            
                            <button type="submit" name="change_password" class="btn btn-primary">
                                <i class="fas fa-key me-2"></i>Change Password
                            </button>
                        </form>
                    </div>
                </div>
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

            // Password confirmation validation
            const passwordForm = document.getElementById('passwordForm');
            if (passwordForm) {
                passwordForm.addEventListener('submit', function(e) {
                    const newPassword = this.querySelector('input[name="new_password"]').value;
                    const confirmPassword = this.querySelector('input[name="confirm_password"]').value;
                    
                    if (newPassword !== confirmPassword) {
                        e.preventDefault();
                        Swal.fire({
                            icon: 'error',
                            title: 'Password Mismatch',
                            text: 'New passwords do not match!',
                            timer: 3000,
                            showConfirmButton: false
                        });
                    }
                });
            }

            console.log('Enhanced Patient Profile System Loaded');
        }

        // Toggle edit mode for personal info
        function toggleEdit() {
            const inputs = document.querySelectorAll('.profile-input');
            const formActions = document.querySelector('.form-actions');
            const editBtn = document.querySelector('#editBtnText');
            
            const isReadonly = inputs[0].hasAttribute('readonly');
            
            inputs.forEach(input => {
                if (isReadonly) {
                    input.removeAttribute('readonly');
                    input.removeAttribute('disabled');
                } else {
                    input.setAttribute('readonly', 'readonly');
                    if (input.tagName === 'SELECT') {
                        input.setAttribute('disabled', 'disabled');
                    }
                }
            });
            
            if (isReadonly) {
                formActions.style.display = 'block';
                editBtn.textContent = 'Cancel Edit';
                editBtn.parentElement.innerHTML = '<i class="fas fa-times"></i><span id="editBtnText">Cancel Edit</span>';
            } else {
                formActions.style.display = 'none';
                editBtn.textContent = 'Edit Profile';
                editBtn.parentElement.innerHTML = '<i class="fas fa-edit"></i><span id="editBtnText">Edit Profile</span>';
            }
        }

        // Toggle edit mode for medical info
        function toggleMedicalEdit() {
            const inputs = document.querySelectorAll('.medical-input');
            const formActions = document.querySelector('.form-actions-medical');
            
            inputs.forEach(input => {
                input.removeAttribute('readonly');
            });
            
            formActions.style.display = 'block';
            event.target.style.display = 'none';
        }

        // Cancel medical edit mode
        function cancelMedicalEdit() {
            const inputs = document.querySelectorAll('.medical-input');
            const formActions = document.querySelector('.form-actions-medical');
            
            inputs.forEach(input => {
                input.setAttribute('readonly', 'readonly');
            });
            
            formActions.style.display = 'none';
            document.querySelector('button[onclick="toggleMedicalEdit()"]').style.display = 'block';
            
            // Reset form values
            window.location.reload();
        }

        // Cancel edit mode
        function cancelEdit() {
            // Reload the page to reset form values
            window.location.reload();
        }

        // Profile picture preview
        document.getElementById('profilePictureInput')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const img = document.querySelector('.profile-picture') || document.querySelector('.profile-picture-default');
                    if (img.tagName === 'IMG') {
                        img.src = e.target.result;
                    } else {
                        // Replace default avatar with image
                        img.outerHTML = `<img src="${e.target.result}" alt="Profile Picture" class="profile-picture">`;
                    }
                };
                reader.readAsDataURL(file);
            }
        });

        // Show success messages with SweetAlert
        <?php if (isset($success_message)): ?>
            Swal.fire({
                icon: 'success',
                title: 'Success!',
                text: '<?php echo $success_message; ?>',
                timer: 3000,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        <?php endif; ?>

        <?php if (isset($password_success)): ?>
            Swal.fire({
                icon: 'success',
                title: 'Password Changed!',
                text: '<?php echo $password_success; ?>',
                timer: 3000,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        <?php endif; ?>

        <?php if (isset($picture_success)): ?>
            Swal.fire({
                icon: 'success',
                title: 'Picture Updated!',
                text: '<?php echo $picture_success; ?>',
                timer: 3000,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        <?php endif; ?>
    </script>
</body>

</html>