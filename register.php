<?php
// Include the database connection file
include('dbconnection.php');

// Initialize an empty message variable
$message = "";
$success = false;

// Check if the form is submitted
if (isset($_POST['register'])) {
    // Sanitize and validate form data
    $name = trim(htmlspecialchars($_POST['name']));
    $email = trim(htmlspecialchars($_POST['email']));
    $password = $_POST['password'];
    $password_confirm = $_POST['password_confirmation'];
    $user_type = htmlspecialchars($_POST['user_type']);
    $phone = trim(htmlspecialchars($_POST['phone']));
    $address = trim(htmlspecialchars($_POST['address']));
    $dob = htmlspecialchars($_POST['dob']);
    $gender = htmlspecialchars($_POST['gender']);
    $specialization = isset($_POST['specialization']) ? trim(htmlspecialchars($_POST['specialization'])) : '';

    // Enhanced validation
    $errors = [];

    // Required field validation
    if (empty($name)) $errors[] = "Name is required";
    if (empty($email)) $errors[] = "Email is required";
    if (empty($password)) $errors[] = "Password is required";
    if (empty($password_confirm)) $errors[] = "Password confirmation is required";
    if (empty($user_type)) $errors[] = "User type is required";
    if (empty($phone)) $errors[] = "Phone number is required";
    if (empty($address)) $errors[] = "Address is required";
    if (empty($dob)) $errors[] = "Date of birth is required";
    if (empty($gender)) $errors[] = "Gender is required";

    // Email validation
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address";
    }

    // Password validation
    if (!empty($password)) {
        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters long";
        }
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/', $password)) {
            $errors[] = "Password must contain at least one uppercase letter, one lowercase letter, and one number";
        }
    }

    // Password match validation
    if ($password !== $password_confirm) {
        $errors[] = "Passwords do not match";
    }

    // User type validation
    if (!in_array($user_type, ['patient', 'doctor'])) {
        $errors[] = "Invalid user type selected";
    }

    // Date of birth validation
    if (!empty($dob)) {
        $birth_date = new DateTime($dob);
        $today = new DateTime();
        $age = $today->diff($birth_date)->y;
        
        if ($dob > date('Y-m-d')) {
            $errors[] = "Date of birth cannot be in the future";
        }
        if ($age < 16) {
            $errors[] = "You must be at least 16 years old to register";
        }
        if ($age > 120) {
            $errors[] = "Please enter a valid date of birth";
        }
    }

    // Phone validation
    if (!empty($phone) && !preg_match('/^\d{10}$/', $phone)) {
        $errors[] = "Phone number must be exactly 10 digits";
    }

    // Doctor specialization validation
    if ($user_type === 'doctor' && empty($specialization)) {
        $errors[] = "Specialization is required for doctors";
    }

    // Check if email already exists
    if (empty($errors)) {
        try {
            $check_email_query = "SELECT COUNT(*) FROM patients WHERE email = :email 
                                 UNION ALL 
                                 SELECT COUNT(*) FROM doctors WHERE email = :email";
            $stmt = $conn->prepare($check_email_query);
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            $email_counts = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (array_sum($email_counts) > 0) {
                $errors[] = "Email address already exists. Please use a different email or login instead.";
            }
        } catch (PDOException $e) {
            $errors[] = "Database error. Please try again later.";
        }
    }

    // If no errors, proceed with registration
    if (empty($errors)) {
        // Hash the password before storing it
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // Determine the table based on user type
        $table = ($user_type === 'patient') ? 'patients' : 'doctors';

        try {
            // Begin transaction
            $conn->beginTransaction();

            if ($user_type === 'patient') {
                // Prepare SQL query for patient registration
                $sql = "INSERT INTO patients (name, email, password, phone, address, dob, gender, created_at) 
                        VALUES (:name, :email, :password, :phone, :address, :dob, :gender, NOW())";
                
                $stmt = $conn->prepare($sql);
                $stmt->bindParam(':name', $name);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':password', $hashed_password);
                $stmt->bindParam(':phone', $phone);
                $stmt->bindParam(':address', $address);
                $stmt->bindParam(':dob', $dob);
                $stmt->bindParam(':gender', $gender);
            } else {
                // Prepare SQL query for doctor registration
                $sql = "INSERT INTO doctors (name, email, password, phone, address, dob, gender, specialization, created_at) 
                        VALUES (:name, :email, :password, :phone, :address, :dob, :gender, :specialization, NOW())";
                
                $stmt = $conn->prepare($sql);
                $stmt->bindParam(':name', $name);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':password', $hashed_password);
                $stmt->bindParam(':phone', $phone);
                $stmt->bindParam(':address', $address);
                $stmt->bindParam(':dob', $dob);
                $stmt->bindParam(':gender', $gender);
                $stmt->bindParam(':specialization', $specialization);
            }

            // Execute the query
            $stmt->execute();
            
            // Commit transaction
            $conn->commit();

            $success = true;
            $message = "Registration successful! You will be redirected to the login page shortly.";

        } catch (PDOException $e) {
            // Rollback transaction on error
            $conn->rollBack();
            $errors[] = "Registration failed. Please try again later.";
        }
    }

    // Format error messages
    if (!empty($errors)) {
        $message = implode('<br>', $errors);
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - HealthCare Portal</title>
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
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .register-container {
            width: 100%;
            max-width: 600px;
            margin: 0 auto;
        }

        .register-card {
            background: rgba(255, 255, 255, 0.98);
            border-radius: 25px;
            box-shadow: var(--box-shadow);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            overflow: hidden;
            animation: slideIn 0.6s ease-out;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            text-align: center;
            padding: 30px;
            position: relative;
            overflow: hidden;
        }

        .card-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: shine 3s ease-in-out infinite;
        }

        @keyframes shine {
            0%, 100% { transform: rotate(0deg); }
            50% { transform: rotate(180deg); }
        }

        .card-header h1 {
            margin: 0;
            font-size: 2rem;
            font-weight: 700;
            position: relative;
            z-index: 1;
        }

        .card-header p {
            margin: 10px 0 0 0;
            opacity: 0.9;
            font-size: 1.1rem;
            position: relative;
            z-index: 1;
        }

        .card-body {
            padding: 40px;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-label {
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 8px;
            display: block;
            font-size: 0.95rem;
        }

        .input-group {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-group-icon {
            position: absolute;
            left: 15px;
            z-index: 3;
            color: #6c757d;
            font-size: 1.1rem;
        }

        .form-control {
            width: 100%;
            padding: 15px 15px 15px 45px;
            font-size: 0.95rem;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            transition: var(--transition);
            background: white;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(76, 175, 80, 0.1);
        }

        .form-control:focus + .input-group-icon {
            color: var(--primary-color);
        }

        .form-text {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .password-strength {
            height: 4px;
            background: #e9ecef;
            border-radius: 2px;
            margin-top: 8px;
            overflow: hidden;
        }

        .password-strength-bar {
            height: 100%;
            width: 0%;
            transition: var(--transition);
            border-radius: 2px;
        }

        .strength-weak { background: var(--danger-color); width: 25%; }
        .strength-fair { background: var(--warning-color); width: 50%; }
        .strength-good { background: var(--info-color); width: 75%; }
        .strength-strong { background: var(--success-color); width: 100%; }

        .user-type-cards {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 10px;
        }

        .user-type-card {
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            background: white;
        }

        .user-type-card:hover {
            border-color: var(--primary-color);
            transform: translateY(-2px);
        }

        .user-type-card.selected {
            border-color: var(--primary-color);
            background: rgba(76, 175, 80, 0.1);
        }

        .user-type-card i {
            font-size: 2rem;
            margin-bottom: 10px;
            color: var(--primary-color);
        }

        .user-type-card h6 {
            margin: 0;
            font-weight: 600;
            color: var(--dark-color);
        }

        .user-type-card small {
            color: #6c757d;
        }

        .specialization-field {
            display: none;
            animation: fadeIn 0.3s ease-in-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .btn {
            border-radius: 25px;
            font-weight: 600;
            padding: 15px 30px;
            font-size: 1rem;
            transition: var(--transition);
            border: none;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            width: 100%;
            margin-bottom: 15px;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.4);
            color: white;
        }

        .btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .btn-link {
            background: transparent;
            color: var(--primary-color);
            border: 2px solid var(--primary-color);
            width: 100%;
        }

        .btn-link:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
        }

        .alert {
            border: none;
            border-radius: 12px;
            padding: 15px 20px;
            margin-bottom: 25px;
            font-weight: 500;
            animation: slideDown 0.3s ease-out;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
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

        .loading {
            display: none;
            margin-right: 10px;
        }

        .loading.show {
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

        /* Form validation styling */
        .form-control.is-valid {
            border-color: var(--success-color);
        }

        .form-control.is-invalid {
            border-color: var(--danger-color);
        }

        .valid-feedback {
            color: var(--success-color);
            font-size: 0.8rem;
            margin-top: 5px;
        }

        .invalid-feedback {
            color: var(--danger-color);
            font-size: 0.8rem;
            margin-top: 5px;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .register-container {
                max-width: 100%;
                margin: 10px;
            }
            
            .card-body {
                padding: 30px 20px;
            }
            
            .user-type-cards {
                grid-template-columns: 1fr;
            }
            
            .card-header h1 {
                font-size: 1.8rem;
            }
        }

        @media (max-width: 480px) {
            .card-header {
                padding: 20px;
            }
            
            .card-body {
                padding: 20px 15px;
            }
            
            .form-control {
                padding: 12px 12px 12px 40px;
            }
        }

        /* Additional styling for better UX */
        .healthcare-icon {
            display: inline-block;
            margin-right: 10px;
            animation: heartbeat 2s ease-in-out infinite;
        }

        @keyframes heartbeat {
            0% { transform: scale(1); }
            14% { transform: scale(1.1); }
            28% { transform: scale(1); }
            42% { transform: scale(1.1); }
            70% { transform: scale(1); }
        }
    </style>
</head>

<body>
    <div class="register-container">
        <div class="register-card">
            <div class="card-header">
                <h1>
                    <i class="fas fa-heartbeat healthcare-icon"></i>
                    Join HealthCare Portal
                </h1>
                <p>Create your account and start your health journey</p>
            </div>

            <div class="card-body">
                <!-- Display success or error message -->
                <?php if (!empty($message)): ?>
                    <div class="alert <?php echo $success ? 'alert-success' : 'alert-danger'; ?>">
                        <i class="fas <?php echo $success ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> me-2"></i>
                        <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" id="registrationForm" novalidate>
                    <!-- User Type Selection -->
                    <div class="form-group">
                        <label class="form-label">I want to register as:</label>
                        <div class="user-type-cards">
                            <div class="user-type-card" data-type="patient">
                                <i class="fas fa-user"></i>
                                <h6>Patient</h6>
                                <small>Book appointments & manage health</small>
                            </div>
                            <div class="user-type-card" data-type="doctor">
                                <i class="fas fa-user-md"></i>
                                <h6>Doctor</h6>
                                <small>Manage appointments & patients</small>
                            </div>
                        </div>
                        <input type="hidden" name="user_type" id="user_type" required>
                    </div>

                    <!-- Name Field -->
                    <div class="form-group">
                        <label for="name" class="form-label">Full Name</label>
                        <div class="input-group">
                            <i class="fas fa-user input-group-icon"></i>
                            <input id="name" type="text" class="form-control" name="name" 
                                   placeholder="Enter your full name" value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" required>
                        </div>
                    </div>

                    <!-- Email Field -->
                    <div class="form-group">
                        <label for="email" class="form-label">Email Address</label>
                        <div class="input-group">
                            <i class="fas fa-envelope input-group-icon"></i>
                            <input id="email" type="email" class="form-control" name="email"
                                   placeholder="Enter your email address" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" required>
                        </div>
                    </div>

                    <!-- Password Field -->
                    <div class="form-group">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <i class="fas fa-lock input-group-icon"></i>
                            <input id="password" type="password" class="form-control" name="password"
                                   placeholder="Create a strong password" required>
                        </div>
                        <div class="password-strength">
                            <div class="password-strength-bar" id="passwordStrengthBar"></div>
                        </div>
                        <small class="form-text">
                            <i class="fas fa-info-circle"></i>
                            Must contain at least 8 characters, including uppercase, lowercase, and numbers
                        </small>
                    </div>

                    <!-- Confirm Password Field -->
                    <div class="form-group">
                        <label for="password-confirm" class="form-label">Confirm Password</label>
                        <div class="input-group">
                            <i class="fas fa-check-circle input-group-icon"></i>
                            <input id="password-confirm" type="password" class="form-control"
                                   name="password_confirmation" placeholder="Re-enter your password" required>
                        </div>
                    </div>

                    <!-- Specialization Field (for doctors only) -->
                    <div class="form-group specialization-field" id="specializationField">
                        <label for="specialization" class="form-label">Medical Specialization</label>
                        <div class="input-group">
                            <i class="fas fa-stethoscope input-group-icon"></i>
                            <select id="specialization" class="form-control" name="specialization">
                                <option value="">Select your specialization</option>
                                <option value="General Medicine">General Medicine</option>
                                <option value="Cardiology">Cardiology</option>
                                <option value="Dermatology">Dermatology</option>
                                <option value="Neurology">Neurology</option>
                                <option value="Orthopedics">Orthopedics</option>
                                <option value="Pediatrics">Pediatrics</option>
                                <option value="Psychiatry">Psychiatry</option>
                                <option value="Radiology">Radiology</option>
                                <option value="Surgery">Surgery</option>
                                <option value="Gynecology">Gynecology</option>
                                <option value="Ophthalmology">Ophthalmology</option>
                                <option value="ENT">ENT (Ear, Nose, Throat)</option>
                                <option value="Anesthesiology">Anesthesiology</option>
                                <option value="Emergency Medicine">Emergency Medicine</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>

                    <!-- Phone Field -->
                    <div class="form-group">
                        <label for="phone" class="form-label">Phone Number</label>
                        <div class="input-group">
                            <i class="fas fa-phone input-group-icon"></i>
                            <input id="phone" type="tel" class="form-control" name="phone"
                                   placeholder="Enter 10-digit phone number" value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>" required>
                        </div>
                    </div>

                    <!-- Address Field -->
                    <div class="form-group">
                        <label for="address" class="form-label">Address</label>
                        <div class="input-group">
                            <i class="fas fa-home input-group-icon"></i>
                            <input id="address" type="text" class="form-control" name="address"
                                   placeholder="Enter your complete address" value="<?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?>" required>
                        </div>
                    </div>

                    <!-- Date of Birth and Gender Row -->
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="dob" class="form-label">Date of Birth</label>
                                <div class="input-group">
                                    <i class="fas fa-calendar input-group-icon"></i>
                                    <input id="dob" type="date" class="form-control" name="dob" 
                                           value="<?php echo isset($_POST['dob']) ? htmlspecialchars($_POST['dob']) : ''; ?>" required>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="gender" class="form-label">Gender</label>
                                <div class="input-group">
                                    <i class="fas fa-venus-mars input-group-icon"></i>
                                    <select id="gender" class="form-control" name="gender" required>
                                        <option value="">Select Gender</option>
                                        <option value="male" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'male') ? 'selected' : ''; ?>>Male</option>
                                        <option value="female" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'female') ? 'selected' : ''; ?>>Female</option>
                                        <option value="other" <?php echo (isset($_POST['gender']) && $_POST['gender'] == 'other') ? 'selected' : ''; ?>>Other</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Register Button -->
                    <div class="form-actions">
                        <button type="submit" name="register" class="btn btn-primary" id="registerBtn">
                            <span class="loading" id="loadingSpinner"></span>
                            <i class="fas fa-user-plus me-2"></i>
                            Create Account
                        </button>
                        <a class="btn btn-link" href="login.php">
                            <i class="fas fa-sign-in-alt me-2"></i>
                            Already have an account? Login
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.0.19/dist/sweetalert2.all.min.js"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            initializeRegistrationForm();
            
            <?php if ($success): ?>
                setTimeout(function() {
                    window.location.href = 'login.php';
                }, 3000);
            <?php endif; ?>
        });

        function initializeRegistrationForm() {
            // User type selection
            const userTypeCards = document.querySelectorAll('.user-type-card');
            const userTypeInput = document.getElementById('user_type');
            const specializationField = document.getElementById('specializationField');
            const specializationSelect = document.getElementById('specialization');

            userTypeCards.forEach(card => {
                card.addEventListener('click', function() {
                    userTypeCards.forEach(c => c.classList.remove('selected'));
                    this.classList.add('selected');
                    const type = this.dataset.type;
                    userTypeInput.value = type;
                    
                    if (type === 'doctor') {
                        specializationField.style.display = 'block';
                        specializationSelect.required = true;
                    } else {
                        specializationField.style.display = 'none';
                        specializationSelect.required = false;
                        specializationSelect.value = '';
                    }
                });
            });

            // Password strength indicator
            const passwordInput = document.getElementById('password');
            const strengthBar = document.getElementById('passwordStrengthBar');
            
            passwordInput.addEventListener('input', function() {
                const password = this.value;
                const strength = calculatePasswordStrength(password);
                updatePasswordStrengthBar(strength);
            });

            // Password confirmation validation
            const passwordConfirm = document.getElementById('password-confirm');
            passwordConfirm.addEventListener('input', function() {
                validatePasswordMatch();
            });

            // Phone number formatting
            const phoneInput = document.getElementById('phone');
            phoneInput.addEventListener('input', function() {
                this.value = this.value.replace(/\D/g, '');
                if (this.value.length > 10) {
                    this.value = this.value.slice(0, 10);
                }
            });

            // Email validation
            const emailInput = document.getElementById('email');
            emailInput.addEventListener('blur', function() {
                validateEmail(this.value);
            });

            // Form submission
            const form = document.getElementById('registrationForm');
            form.addEventListener('submit', function(e) {
                if (!validateForm()) {
                    e.preventDefault();
                } else {
                    showLoadingState();
                }
            });

            // Set max date for date of birth (must be at least 16 years old)
            const dobInput = document.getElementById('dob');
            const today = new Date();
            const maxDate = new Date(today.getFullYear() - 16, today.getMonth(), today.getDate());
            dobInput.max = maxDate.toISOString().split('T')[0];
        }

        function calculatePasswordStrength(password) {
            let strength = 0;
            
            if (password.length >= 8) strength += 1;
            if (/[a-z]/.test(password)) strength += 1;
            if (/[A-Z]/.test(password)) strength += 1;
            if (/\d/.test(password)) strength += 1;
            if (/[^A-Za-z0-9]/.test(password)) strength += 1;
            
            return strength;
        }

        function updatePasswordStrengthBar(strength) {
            const strengthBar = document.getElementById('passwordStrengthBar');
            const classes = ['strength-weak', 'strength-fair', 'strength-good', 'strength-strong'];
            
            strengthBar.className = 'password-strength-bar';
            
            if (strength >= 1) strengthBar.classList.add('strength-weak');
            if (strength >= 2) strengthBar.classList.add('strength-fair');
            if (strength >= 3) strengthBar.classList.add('strength-good');
            if (strength >= 4) strengthBar.classList.add('strength-strong');
        }

        function validatePasswordMatch() {
            const password = document.getElementById('password').value;
            const passwordConfirm = document.getElementById('password-confirm').value;
            
            if (passwordConfirm && password !== passwordConfirm) {
                document.getElementById('password-confirm').classList.add('is-invalid');
                return false;
            } else {
                document.getElementById('password-confirm').classList.remove('is-invalid');
                if (passwordConfirm) {
                    document.getElementById('password-confirm').classList.add('is-valid');
                }
                return true;
            }
        }

        function validateEmail(email) {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            const emailInput = document.getElementById('email');
            
            if (email && !emailRegex.test(email)) {
                emailInput.classList.add('is-invalid');
                return false;
            } else {
                emailInput.classList.remove('is-invalid');
                if (email) {
                    emailInput.classList.add('is-valid');
                }
                return true;
            }
        }

        function validateForm() {
            const userType = document.getElementById('user_type').value;
            const name = document.getElementById('name').value.trim();
            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;
            const passwordConfirm = document.getElementById('password-confirm').value;
            const phone = document.getElementById('phone').value;
            const address = document.getElementById('address').value.trim();
            const dob = document.getElementById('dob').value;
            const gender = document.getElementById('gender').value;
            const specialization = document.getElementById('specialization').value;

            let isValid = true;

            // Reset validation classes
            document.querySelectorAll('.form-control').forEach(input => {
                input.classList.remove('is-invalid');
            });

            // Validate required fields
            if (!userType) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Selection Required',
                    text: 'Please select whether you want to register as a Patient or Doctor.',
                    confirmButtonColor: '#4CAF50'
                });
                isValid = false;
            }

            if (!name) {
                document.getElementById('name').classList.add('is-invalid');
                isValid = false;
            }

            if (!email || !validateEmail(email)) {
                document.getElementById('email').classList.add('is-invalid');
                isValid = false;
            }

            if (!password || password.length < 8) {
                document.getElementById('password').classList.add('is-invalid');
                isValid = false;
            }

            if (!validatePasswordMatch()) {
                isValid = false;
            }

            if (!phone || !/^\d{10}$/.test(phone)) {
                document.getElementById('phone').classList.add('is-invalid');
                isValid = false;
            }

            if (userType === 'doctor' && !specialization) {
                document.getElementById('specialization').classList.add('is-invalid');
                isValid = false;
            }

            return isValid;
        }

        function showLoadingState() {
            const registerBtn = document.getElementById('registerBtn');
            const loadingSpinner = document.getElementById('loadingSpinner');
            
            registerBtn.disabled = true;
            loadingSpinner.classList.add('show');
            registerBtn.innerHTML = '<span class="loading show"></span>Creating Account...';
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                if (!alert.classList.contains('alert-success')) {
                    alert.style.opacity = '0';
                    setTimeout(() => alert.remove(), 300);
                }
            });
        }, 5000);
    </script>
</body>

</html>