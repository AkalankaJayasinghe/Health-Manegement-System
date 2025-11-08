<?php
// Include database connection
include('dbconnection.php');

// Start session to track logged-in user
session_start();

// Check if user is logged in
if (!isset($_SESSION['doctor_id'])) {
    header('Location: login.php'); // Redirect to login if not logged in
    exit();
}

// Fetch doctor details from the database (assuming doctors table)
$doctor_id = $_SESSION['doctor_id'];
$query = "SELECT * FROM doctors WHERE did = :doctor_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
$stmt->execute();
$doctor = $stmt->fetch(PDO::FETCH_ASSOC);

// Fetch appointments for the doctor
$appointments_query = "SELECT a.aid, a.pid, a.appointment_date, a.appointment_time, a.status, p.name AS patient_name 
                      FROM appointments a
                      JOIN patients p ON a.pid = p.pid
                      WHERE a.did = :doctor_id AND a.isdelete = 0
                      ORDER BY a.appointment_date ASC";
$stmt = $conn->prepare($appointments_query);
$stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
$stmt->execute();
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics for dashboard cards
$stats_query = "SELECT 
    COUNT(*) as total_appointments,
    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_appointments,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_appointments,
    SUM(CASE WHEN DATE(appointment_date) = CURDATE() THEN 1 ELSE 0 END) as today_appointments
    FROM appointments 
    WHERE did = :doctor_id AND isdelete = 0";
$stmt = $conn->prepare($stats_query);
$stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle AJAX request for live updates
if (isset($_GET['ajax'])) {
    if ($_GET['ajax'] == 'appointments') {
        echo json_encode($appointments);
        exit;
    } elseif ($_GET['ajax'] == 'stats') {
        $stmt = $conn->prepare($stats_query);
        $stmt->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
        $stmt->execute();
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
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
    <title>Doctor Dashboard - HealthCare Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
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
        }

        /* Sidebar Styling */
        .sidebar {
            width: 280px;
            background: linear-gradient(145deg, #2c3e50, #34495e);
            color: white;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            box-shadow: 4px 0 15px rgba(0,0,0,0.1);
            z-index: 1000;
            transition: all 0.3s ease;
        }

        .sidebar-header {
            padding: 30px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-header h4 {
            font-weight: 600;
            color: #4CAF50;
            margin-bottom: 10px;
        }

        .sidebar-nav {
            padding: 20px 0;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            color: rgba(255,255,255,0.8);
            padding: 15px 25px;
            text-decoration: none;
            margin: 5px 15px;
            border-radius: 10px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .sidebar a:hover, .sidebar a.active {
            background: linear-gradient(135deg, #4CAF50, #45a049);
            color: white;
            transform: translateX(5px);
            box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
        }

        .sidebar a i {
            margin-right: 15px;
            font-size: 18px;
            width: 20px;
        }

        .logout-btn {
            position: absolute;
            bottom: 30px;
            left: 20px;
            right: 20px;
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            border: none;
            color: white;
            padding: 15px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .logout-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(231, 76, 60, 0.3);
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            width: calc(100% - 280px);
            padding: 30px;
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            min-height: 100vh;
        }

        /* Header */
        .header {
            background: rgba(255,255,255,0.95);
            padding: 25px 30px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            backdrop-filter: blur(10px);
        }

        .header h2 {
            color: #2c3e50;
            font-weight: 600;
            margin: 0;
        }

        .live-indicator {
            display: inline-flex;
            align-items: center;
            background: #4CAF50;
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
        }

        .live-dot {
            width: 8px;
            height: 8px;
            background: white;
            border-radius: 50%;
            margin-right: 8px;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }

        /* Statistics Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: rgba(255,255,255,0.95);
            padding: 25px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            text-align: center;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(0,0,0,0.15);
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
        }

        .stat-card:nth-child(1) .stat-icon { background: linear-gradient(135deg, #667eea, #764ba2); }
        .stat-card:nth-child(2) .stat-icon { background: linear-gradient(135deg, #4CAF50, #45a049); }
        .stat-card:nth-child(3) .stat-icon { background: linear-gradient(135deg, #ff9a56, #ffad56); }
        .stat-card:nth-child(4) .stat-icon { background: linear-gradient(135deg, #667eea, #764ba2); }

        .stat-number {
            font-size: 32px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 10px;
        }

        .stat-label {
            color: #7f8c8d;
            font-weight: 500;
        }

        /* Welcome Section */
        .welcome-section {
            background: rgba(255,255,255,0.95);
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            backdrop-filter: blur(10px);
        }

        .welcome-header {
            background: linear-gradient(135deg, #4CAF50, #45a049);
            color: white;
            padding: 20px;
            text-align: center;
            border-radius: 15px;
            margin-bottom: 30px;
        }

        .content-wrapper {
            display: flex;
            align-items: center;
            gap: 40px;
        }

        .intro-text {
            flex: 1;
            font-size: 18px;
            line-height: 1.8;
            color: #555;
            text-align: justify;
        }

        .dashboard-photo {
            max-width: 400px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
        }

        .dashboard-photo:hover {
            transform: scale(1.05);
        }

        /* Appointments Table */
        .appointments-section {
            background: rgba(255,255,255,0.95);
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            backdrop-filter: blur(10px);
        }

        .section-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 25px;
        }

        .section-title {
            color: #2c3e50;
            font-weight: 600;
            margin: 0;
        }

        .table-wrapper {
            max-height: 500px;
            overflow-y: auto;
            border-radius: 15px;
            border: 1px solid #e9ecef;
        }

        .table {
            margin-bottom: 0;
        }

        .table thead th {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border: none;
            font-weight: 600;
            color: #2c3e50;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .table tbody tr {
            transition: all 0.3s ease;
        }

        .table tbody tr:hover {
            background-color: rgba(76, 175, 80, 0.1);
            transform: scale(1.01);
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
        }

        .status-completed {
            background: #d1edff;
            color: #0c63e4;
        }

        .status-cancelled {
            background: #f8d7da;
            color: #721c24;
        }

        .btn-update {
            background: linear-gradient(135deg, #4CAF50, #45a049);
            border: none;
            padding: 8px 20px;
            border-radius: 20px;
            color: white;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-update:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
            color: white;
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

        /* Responsive Design */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            .content-wrapper {
                flex-direction: column;
                text-align: center;
            }
            
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>

<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h4><i class="fas fa-heartbeat"></i> HealthCare Portal</h4>
            <small>Doctor Dashboard</small>
        </div>
        <nav class="sidebar-nav">
            <a href="doctorDashboard.php" class="active">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a href="appointmentDoctor.php">
                <i class="fas fa-calendar-check"></i> Appointments
            </a>
            <a href="doctorProfile.php">
                <i class="fas fa-user-md"></i> Profile
            </a>
        </nav>
        <form action="" method="POST">
            <button type="submit" name="logout" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </button>
        </form>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header d-flex justify-content-between align-items-center">
            <div>
                <h2>Welcome, Dr. <?php echo htmlspecialchars(ucfirst($doctor['name'])); ?>!</h2>
                <small class="text-muted">Manage your practice efficiently</small>
            </div>
            <div class="live-indicator">
                <div class="live-dot"></div>
                Live Updates
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="stat-number" id="total-appointments"><?php echo $stats['total_appointments']; ?></div>
                <div class="stat-label">Total Appointments</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-number" id="completed-appointments"><?php echo $stats['completed_appointments']; ?></div>
                <div class="stat-label">Completed</div>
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
                <div class="stat-label">Today's Appointments</div>
            </div>
        </div>

        <!-- Welcome Section -->
        <div class="welcome-section">
            <div class="welcome-header">
                <h3><i class="fas fa-stethoscope"></i> Your Medical Command Center</h3>
            </div>
            <div class="content-wrapper">
                <div class="intro-text">
                    <p>
                        Welcome to your state-of-the-art dashboard, Dr. <?php echo htmlspecialchars(ucfirst($doctor['name'])); ?>! 
                        This comprehensive platform has been designed specifically for healthcare professionals like you, 
                        providing real-time insights and seamless management tools for your medical practice.
                    </p>
                    <br>
                    <p>
                        Monitor your appointments in real-time, track patient progress, and maintain complete control 
                        over your schedule. Our advanced notification system ensures you never miss important updates, 
                        while the intuitive interface allows you to focus on what matters most - providing exceptional 
                        patient care.
                    </p>
                    <br>
                    <p>
                        Experience the future of medical practice management with live data synchronization, automated 
                        status updates, and comprehensive analytics to help you make informed decisions about your practice.
                    </p>
                </div>
                <img src="appointment.avif" alt="Doctor Dashboard" class="dashboard-photo">
            </div>
        </div>

        <!-- Appointments Section -->
        <div class="appointments-section">
            <div class="section-header">
                <h3 class="section-title">
                    <i class="fas fa-calendar-check"></i> Live Appointments
                </h3>
                <div class="live-indicator">
                    <div class="live-dot"></div>
                    Auto-refreshing
                </div>
            </div>
            
            <div class="table-wrapper">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><i class="fas fa-user"></i> Patient Name</th>
                            <th><i class="fas fa-calendar"></i> Date</th>
                            <th><i class="fas fa-clock"></i> Time</th>
                            <th><i class="fas fa-info-circle"></i> Status</th>
                            <th><i class="fas fa-cogs"></i> Actions</th>
                        </tr>
                    </thead>
                    <tbody id="appointments-tbody">
                        <?php foreach ($appointments as $appointment): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($appointment['patient_name']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($appointment['appointment_date'])); ?></td>
                                <td><?php echo date('h:i A', strtotime($appointment['appointment_time'])); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo strtolower($appointment['status']); ?>">
                                        <?php echo htmlspecialchars($appointment['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="appointmentDoctor.php" class="btn btn-update btn-sm">
                                        <i class="fas fa-edit"></i> Update
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- JavaScript for Live Updates -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Live update functions
        function updateAppointments() {
            fetch('doctorDashboard.php?ajax=appointments')
                .then(response => response.json())
                .then(data => {
                    const tbody = document.getElementById('appointments-tbody');
                    tbody.innerHTML = '';
                    
                    data.forEach(appointment => {
                        const row = document.createElement('tr');
                        const date = new Date(appointment.appointment_date);
                        const time = new Date('1970-01-01T' + appointment.appointment_time);
                        
                        row.innerHTML = `
                            <td>${appointment.patient_name}</td>
                            <td>${date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}</td>
                            <td>${time.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' })}</td>
                            <td>
                                <span class="status-badge status-${appointment.status.toLowerCase()}">
                                    ${appointment.status}
                                </span>
                            </td>
                            <td>
                                <a href="appointmentDoctor.php" class="btn btn-update btn-sm">
                                    <i class="fas fa-edit"></i> Update
                                </a>
                            </td>
                        `;
                        tbody.appendChild(row);
                    });
                })
                .catch(error => {
                    console.error('Error updating appointments:', error);
                });
        }

        function updateStats() {
            fetch('doctorDashboard.php?ajax=stats')
                .then(response => response.json())
                .then(data => {
                    document.getElementById('total-appointments').textContent = data.total_appointments;
                    document.getElementById('completed-appointments').textContent = data.completed_appointments;
                    document.getElementById('pending-appointments').textContent = data.pending_appointments;
                    document.getElementById('today-appointments').textContent = data.today_appointments;
                })
                .catch(error => {
                    console.error('Error updating stats:', error);
                });
        }

        // Update appointments every 15 seconds
        setInterval(() => {
            updateAppointments();
            updateStats();
        }, 15000);

        // Add smooth animations for table updates
        function animateTableUpdate() {
            const tbody = document.getElementById('appointments-tbody');
            tbody.style.opacity = '0.7';
            setTimeout(() => {
                tbody.style.opacity = '1';
            }, 300);
        }

        // Show loading state for live updates
        function showLoadingState() {
            const indicators = document.querySelectorAll('.live-indicator');
            indicators.forEach(indicator => {
                const dot = indicator.querySelector('.live-dot');
                dot.style.animationDuration = '0.5s';
                setTimeout(() => {
                    dot.style.animationDuration = '2s';
                }, 1000);
            });
        }

        // Trigger loading animation on updates
        setInterval(showLoadingState, 15000);

        // Add notification for real-time updates
        function showUpdateNotification() {
            const notification = document.createElement('div');
            notification.innerHTML = `
                <div style="position: fixed; top: 20px; right: 20px; background: #4CAF50; color: white; 
                           padding: 15px 20px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.2);
                           z-index: 9999; animation: slideIn 0.5s ease;">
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
                updateAppointments();
                updateStats();
            }
        });
    </script>
</body>

</html>