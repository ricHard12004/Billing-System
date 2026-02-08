<?php
// Ensure no output before session_start()
session_start();

// --- Database Configuration ---
define('DB_HOST', 'localhost');
define('DB_USER', 'admin');
define('DB_PASS', '@fmadmin1234');
define('DB_NAME', 'fm_hardware_billing');
// ------------------------------

// Initialize variables
$error = '';
$success = '';
$email = '';
$remember_me_checked = false;

// Variables for pre-filling registration form on error
$reg_name = '';
$reg_email = '';
$reg_selected_role = '';

// --- Remember Me Auto-Login Logic ---
if (isset($_COOKIE['fm_remember']) && !isset($_SESSION['logged_in'])) {
    $cookie_data = json_decode(base64_decode($_COOKIE['fm_remember']), true);

    if (isset($cookie_data['email']) && isset($cookie_data['token']) &&
        !empty($cookie_data['email']) && !empty($cookie_data['token'])) {

        $cookie_email = filter_var($cookie_data['email'], FILTER_SANITIZE_EMAIL);
        $cookie_token = $cookie_data['token'];

        try {
            $conn = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->exec("SET NAMES utf8mb4");

            // FIXED: Changed from INSERT to SELECT query
            $stmt = $conn->prepare("SELECT id, name, email, role, remember_token FROM users WHERE email = :email");
            $stmt->bindParam(':email', $cookie_email);
            $stmt->execute();

            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!empty($user['remember_token']) && hash_equals($user['remember_token'], $cookie_token)) {
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['user_role_display'] = $user['role'];
                    $_SESSION['logged_in'] = true;
                    $_SESSION['last_activity'] = time();

                    $new_token = bin2hex(random_bytes(32));
                    $new_cookie_value = base64_encode(json_encode([
                        'email' => $user['email'],
                        'token' => $new_token
                    ]));
                    setcookie('fm_remember', $new_cookie_value, time() + 86400 * 30, "/", "", true, true);

                    $update_stmt = $conn->prepare("UPDATE users SET remember_token = :token WHERE id = :id");
                    $update_stmt->bindParam(':token', $new_token);
                    $update_stmt->bindParam(':id', $user['id']);
                    $update_stmt->execute();

                    header("Location: homepage.php");
                    exit();
                } else {
                    error_log("Remember Me: Token mismatch for email: " . $cookie_email);
                    setcookie('fm_remember', '', time() - 3600, "/", "", true, true);
                    
                    if (isset($user['id'])) {
                        $clear_token_stmt = $conn->prepare("UPDATE users SET remember_token = NULL WHERE id = :id");
                        $clear_token_stmt->bindParam(':id', $user['id']);
                        $clear_token_stmt->execute();
                    } else {
                        $clear_token_stmt = $conn->prepare("UPDATE users SET remember_token = NULL WHERE email = :email");
                        $clear_token_stmt->bindParam(':email', $cookie_email);
                        $clear_token_stmt->execute();
                    }
                }
            } else {
                error_log("Remember Me: User not found or inactive for email: " . $cookie_email);
                setcookie('fm_remember', '', time() - 3600, "/", "", true, true);
            }

        } catch(PDOException $e) {
            error_log("Remember Me Database error: " . $e->getMessage());
        } finally {
            $conn = null;
        }
    } else {
        error_log("Remember Me: Invalid cookie data format.");
        setcookie('fm_remember', '', time() - 3600, "/", "", true, true);
    }
}
// --- End Remember Me Auto-Login Logic ---

// Check if remember me cookie exists to pre-fill
if (isset($_COOKIE['fm_remember'])) {
    $cookie_data = json_decode(base64_decode($_COOKIE['fm_remember']), true);
    if (isset($cookie_data['email'])) {
        $email = htmlspecialchars($cookie_data['email']);
        $remember_me_checked = true;
    }
}

// --- Handle Forgot Password Request ---
if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['forgot'])) {
    $reset_email = filter_input(INPUT_GET, 'email', FILTER_SANITIZE_EMAIL);

    if (!empty($reset_email) && filter_var($reset_email, FILTER_VALIDATE_EMAIL)) {
        $success = "If an account with that email exists, a password reset link has been sent.";
        $error = '';
    } else {
        $error = "Please enter a valid email address to reset your password.";
        $success = '';
    }
}

// --- Handle Registration Request ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register'])) {
    $reg_name = filter_input(INPUT_POST, 'reg_name', FILTER_SANITIZE_STRING);
    $reg_email = filter_input(INPUT_POST, 'reg_email', FILTER_SANITIZE_EMAIL);
    $reg_password = $_POST['reg_password'];
    $reg_confirm_password = $_POST['reg_confirm_password'];
    $reg_selected_role = filter_input(INPUT_POST, 'reg_role', FILTER_SANITIZE_STRING);

    $allowed_registration_roles = ['customer', 'staff', 'cashier'];

    // Validation
    if (empty($reg_name) || empty($reg_email) || empty($reg_password) || empty($reg_confirm_password) || empty($reg_selected_role)) {
        $error = 'Please fill in all fields for registration, including selecting a role.';
    } elseif (!filter_var($reg_email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address for registration.';
    } elseif ($reg_password !== $reg_confirm_password) {
        $error = 'Passwords do not match.';
    } elseif (strlen($reg_password) < 8) {
        $error = 'Password must be at least 8 characters long.';
    } elseif (!in_array($reg_selected_role, $allowed_registration_roles)) {
        $error = 'Invalid role selected.';
        $reg_selected_role = '';
    } else {
        try {
            $conn = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->exec("SET NAMES utf8mb4");

            $stmt_check = $conn->prepare("SELECT id FROM users WHERE email = :email");
            $stmt_check->bindParam(':email', $reg_email);
            $stmt_check->execute();

            if ($stmt_check->rowCount() > 0) {
                $error = 'An account with this email already exists.';
            } else {
                $hashed_password = password_hash($reg_password, PASSWORD_DEFAULT);
                $default_status = 'active';

                $stmt_insert = $conn->prepare("INSERT INTO users (name, email, password, role, status, created_at) VALUES (:name, :email, :password, :role, :status, NOW())");
                $stmt_insert->bindParam(':name', $reg_name);
                $stmt_insert->bindParam(':email', $reg_email);
                $stmt_insert->bindParam(':password', $hashed_password);
                $stmt_insert->bindParam(':role', $reg_selected_role);
                $stmt_insert->bindParam(':status', $default_status);

                if ($stmt_insert->execute()) {
                    $success = "Registration successful as " . ucwords($reg_selected_role) . "! This registered account is for testing purposes and will be expired in 30 days. Only the Administrator has access to the overall system.<br>The main Administrator credentials are: Email: fmhardware@admin.com, Password: @fmadmin1234";
                    $reg_name = '';
                    $reg_email = '';
                    $reg_selected_role = '';
                    $email = htmlspecialchars($_POST['reg_email']);
                } else {
                    $error = 'Registration failed. Please try again.';
                    error_log("Registration Insert failed: " . print_r($stmt_insert->errorInfo(), true));
                }
            }

        } catch(PDOException $e) {
            error_log("Registration Database error: " . $e->getMessage());
            $error = 'A system error occurred during registration. Please try again later.';
        } finally {
            $conn = null;
        }
    }
}

// --- Handle Login Request ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['register'])) {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];
    $remember_me_checked = isset($_POST['remember']);

    // Hardcoded admin credentials
    $test_admin_email = 'fmhardware@admin.com';
    $test_admin_password = '@fmadmin1234';

    if ($email === $test_admin_email && $password === $test_admin_password) {
        $conn = null;
        $user = null;
        try {
            $conn = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->exec("SET NAMES utf8mb4");

            $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = :email AND status = 'active'");
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                error_log("Hardcoded Admin Login: User '{$email}' not found or inactive in DB. Using default ID/Name.");
                $user = ['id' => 0, 'name' => 'Administrator'];
            }

        } catch(PDOException $e) {
            error_log("Hardcoded Admin Login DB error: " . $e->getMessage());
            $user = ['id' => 0, 'name' => 'Administrator'];
        } finally {
            $conn = null;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_email'] = $email;
        $_SESSION['user_role'] = 'admin';
        $_SESSION['user_role_display'] = 'admin';
        $_SESSION['logged_in'] = true;
        $_SESSION['last_activity'] = time();

        if ($remember_me_checked && isset($user['id']) && $user['id'] > 0) {
            try {
                $conn = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
                $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $conn->exec("SET NAMES utf8mb4");

                $token = bin2hex(random_bytes(32));
                $cookie_value = base64_encode(json_encode([
                    'email' => $email,
                    'token' => $token
                ]));
                setcookie('fm_remember', $cookie_value, time() + 86400 * 30, "/", "", true, true);

                $update_stmt = $conn->prepare("UPDATE users SET remember_token = :token WHERE id = :id");
                $update_stmt->bindParam(':token', $token);
                $update_stmt->bindParam(':id', $user['id']);
                $update_stmt->execute();
            } catch(PDOException $e) {
                error_log("Hardcoded Admin Login Remember Me DB error: " . $e->getMessage());
            } finally {
                $conn = null;
            }
        } else {
            if (isset($_COOKIE['fm_remember'])) {
                setcookie('fm_remember', '', time() - 3600, "/", "", true, true);
                if (isset($user['id']) && $user['id'] > 0) {
                    try {
                        $conn = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
                        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                        $conn->exec("SET NAMES utf8mb4");
                        $clear_token_stmt = $conn->prepare("UPDATE users SET remember_token = NULL WHERE id = :id");
                        $clear_token_stmt->bindParam(':id', $user['id']);
                        $clear_token_stmt->execute();
                    } catch(PDOException $e) {
                        error_log("Hardcoded Admin Login Clear Token DB error: " . $e->getMessage());
                    } finally {
                        $conn = null;
                    }
                }
            }
        }

        header("Location: homepage.php");
        exit();
    }

    // Standard login for non-admin users
    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } else {
        try {
            $conn = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->exec("SET NAMES utf8mb4");

            $stmt = $conn->prepare("SELECT id, name, email, password, role FROM users WHERE email = :email AND status = 'active'");
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            if ($stmt->rowCount() == 1) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (password_verify($password, $user['password'])) {
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['user_role_display'] = $user['role'];
                    $_SESSION['logged_in'] = true;
                    $_SESSION['last_activity'] = time();

                    if ($remember_me_checked) {
                        $token = bin2hex(random_bytes(32));
                        $cookie_value = base64_encode(json_encode([
                            'email' => $email,
                            'token' => $token
                        ]));
                        setcookie('fm_remember', $cookie_value, time() + 86400 * 30, "/", "", true, true);

                        $update_stmt = $conn->prepare("UPDATE users SET remember_token = :token WHERE id = :id");
                        $update_stmt->bindParam(':token', $token);
                        $update_stmt->bindParam(':id', $user['id']);
                        $update_stmt->execute();
                    } else {
                        if (isset($_COOKIE['fm_remember'])) {
                            setcookie('fm_remember', '', time() - 3600, "/", "", true, true);
                            $clear_token_stmt = $conn->prepare("UPDATE users SET remember_token = NULL WHERE id = :id");
                            $clear_token_stmt->bindParam(':id', $user['id']);
                            $clear_token_stmt->execute();
                        }
                    }

                    header("Location: homepage.php");
                    exit();
                } else {
                    error_log("Login attempt failed for user: " . $email . " - Incorrect password.");
                    $error = 'Invalid email or password';
                }
            } else {
                error_log("Login attempt failed for user: " . $email . " - User not found or inactive.");
                $error = 'Invalid email or password';
            }

        } catch(PDOException $e) {
            error_log("Login Database error: " . $e->getMessage());
            $error = 'A system error occurred during login. Please try again later.';
        } finally {
            $conn = null;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>FM Hardware & Construction - Billing System Login</title>
   <style>
    /* Updated Color Scheme with Animation Variables */
    :root {
        --primary-dark-green: #1a5f4a;
        --secondary-blue: #4a90e2;
        --accent-red: #e74c3c;
        --success-green: #27ae60;
        --light-gray: #f5f5f5;
        --medium-gray: #ecf0ef;
        --dark-gray: #7f8c8d;
        --text-color: #333;
        --white: #ffffff;
        
        /* Animation Variables */
        --animation-duration: 0.5s;
        --animation-easing: cubic-bezier(0.25, 0.1, 0.25, 1);
    }

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    body {
        background-color: var(--light-gray);
        height: 100vh;
        width: 100vw;
        display: flex;
        justify-content: center;
        align-items: center;
        background-image: url('https://i.imgur.com/qr2cUuL.png');
        background-size: cover;
        background-position: center;
        position: relative;
        overflow-x: hidden;
    }

    body::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.5);
        z-index: 0;
        animation: fadeIn 1s ease-in-out;
    }

    .login-container {
        width: 90vw;
        max-width: 1000px;
        height: 85vh;
        min-height: 550px;
        background-color: var(--white);
        border-radius: 10px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        display: flex;
        overflow: hidden;
        position: relative;
        z-index: 1;
        animation: 
            fadeIn var(--animation-duration) var(--animation-easing),
            slideUp 0.8s var(--animation-easing);
    }

    /* Parallax Scrolling Effect */
    @media (min-width: 769px) {
        .login-container {
            transform-style: preserve-3d;
        }
        .login-banner {
            transform: translateZ(-5px) scale(1.05);
        }
        .login-form-container {
            transform: translateZ(5px);
        }
    }

    .login-banner {
        flex: 1;
        background: linear-gradient(rgba(0, 0, 0, 0.6), rgba(0, 0, 0, 0.6)),
                    url('https://i.imgur.com/GMOXXdr.png') no-repeat center center;
        background-size: cover;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 40px;
        color: var(--white);
        position: relative;
        animation: fadeIn 1.2s ease-in-out;
    }

    .image-box {
        position: absolute;
        top: 40px;
        right: 40px;
        width: 200px;
        height: 140px;
        background-image: url('https://i.imgur.com/GMOXXdr.png');
        background-size: cover;
        background-position: center;
        border-radius: 5px;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        z-index: 10;
        animation: 
            zoomIn 0.8s var(--animation-easing),
            float 6s ease-in-out infinite alternate;
    }

    .login-banner .logo {
        width: 180px;
        animation: bounceIn 1s var(--animation-easing);
    }

    .banner-content h1 {
        font-size: 2.2rem;
        margin-bottom: 15px;
        line-height: 1.3;
        animation: slideInLeft 0.8s var(--animation-easing);
    }

    .banner-content p {
        font-size: 1rem;
        line-height: 1.6;
        opacity: 0.9;
        animation: slideInLeft 1s var(--animation-easing);
    }

    .login-form-container {
        flex: 1;
        padding: 50px;
        display: flex;
        flex-direction: column;
        justify-content: center;
        position: relative;
        animation: fadeInRight 0.8s var(--animation-easing);
    }

    .landscape-logo {
        display: block;
        margin: 0 auto 30px;
        max-width: 250px;
        height: auto;
        animation: 
            rotateIn 1s var(--animation-easing),
            pulse 2s 2s ease-in-out infinite;
    }

    .login-header {
        margin-bottom: 30px;
        text-align: center;
        margin-top: 0;
        animation: fadeIn 1.2s var(--animation-easing);
    }

    .login-header h2 {
        color: var(--primary-dark-green);
        font-size: 1.8rem;
        margin-bottom: 10px;
        animation: textGlow 2s ease-in-out infinite alternate;
    }

    .login-header p {
        color: var(--dark-gray);
        font-size: 0.95rem;
    }

    .error-message {
        background-color: #fdecea;
        color: var(--accent-red);
        padding: 12px;
        border-radius: 5px;
        margin-bottom: 20px;
        text-align: center;
        font-weight: 500;
        font-size: 0.9rem;
        display: <?php echo !empty($error) ? 'block' : 'none'; ?>;
        animation: 
            shake 0.5s var(--animation-easing),
            strobeRed 0.1s 3 alternate;
    }

    .success-message {
        background-color: #e8f5e9;
        color: var(--success-green);
        padding: 12px;
        border-radius: 5px;
        margin-bottom: 20px;
        text-align: center;
        font-weight: 500;
        font-size: 0.9rem;
        display: <?php echo !empty($success) ? 'block' : 'none'; ?>;
        animation: 
            fadeIn 0.5s var(--animation-easing),
            pulseGreen 2s ease-in-out infinite;
    }

    .login-form {
        width: 100%;
        animation: fadeInUp 0.8s var(--animation-easing);
    }

    .form-group {
        margin-bottom: 20px;
        position: relative;
    }

    .form-group label {
        display: block;
        margin-bottom: 8px;
        color: var(--primary-dark-green);
        font-weight: 600;
        font-size: 0.9rem;
        animation: fadeIn 0.5s var(--animation-easing);
    }

    .form-group input,
    .form-group select {
        width: 100%;
        padding: 12px 15px;
        border: 1px solid var(--medium-gray);
        border-radius: 5px;
        font-size: 0.95rem;
        transition: all 0.3s ease;
        padding-left: 15px;
        background-color: var(--white);
        animation: fadeIn 0.6s var(--animation-easing);
    }

    .form-group select {
        -webkit-appearance: none;
        -moz-appearance: none;
        appearance: none;
        background-image: url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22292.4%22%20height%3D%22292.4%22%3E%3Cpath%20fill%3D%22%23000000%22%20d%3D%22M287%2C114.7L159.2%2C256.8c-4.7%2C4.6-11.7%2C4.6-16.4%2C0L5.4%2C114.7c-4.7-4.6-4.7-12.3%2C0-16.9l22.7-22.7c4.7-4.7%2C12.3-4.7%2C17%2C0l109.2%2C108.1L244.9%2C75.1c4.7-4.7%2C12.3-4.7%2C17%2C0l22.7%2C22.7C291.7%2C102.4%2C291.7%2C110.1%2C287%2C114.7z%22%2F%3E%3C%2Fsvg%3E');
        background-repeat: no-repeat;
        background-position: right 10px top 50%;
        background-size: 12px auto;
        padding-right: 30px;
    }

    .form-group input:focus,
    .form-group select:focus {
        border-color: var(--secondary-blue);
        outline: none;
        box-shadow: 0 0 0 3px rgba(74, 144, 226, 0.2);
        animation: inputPulse 1.5s infinite;
    }

    .form-options {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 25px;
        font-size: 0.9rem;
        animation: fadeIn 0.7s var(--animation-easing);
    }

    .remember-me {
        display: flex;
        align-items: center;
    }

    .remember-me input {
        padding-left: 0;
        margin-right: 8px;
        accent-color: var(--secondary-blue);
        animation: wiggle 2s infinite;
    }

    .forgot-password a {
        color: var(--secondary-blue);
        text-decoration: none;
        font-weight: 500;
        transition: color 0.3s;
    }

    .forgot-password a:hover {
        color: var(--primary-dark-green);
        text-decoration: underline;
        animation: bounce 0.5s;
    }

    .login-button {
        width: 100%;
        padding: 12px;
        background-color: var(--primary-dark-green);
        color: var(--white);
        border: none;
        border-radius: 5px;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.3s ease;
        animation: 
            fadeInUp 0.8s var(--animation-easing),
            pulseShadow 2s infinite;
    }

    .login-button:hover {
        background-color: #134b3c;
        animation: bounce 0.5s;
    }

    .login-footer {
        margin-top: 30px;
        text-align: center;
        font-size: 0.85rem;
        color: var(--dark-gray);
        animation: fadeIn 1s var(--animation-easing);
    }

    /* Modal Styles with Animations */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.7);
        z-index: 100;
        justify-content: center;
        align-items: center;
    }

    .modal-content {
        background-color: var(--white);
        padding: 30px;
        border-radius: 8px;
        width: 90%;
        max-width: 500px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
        position: relative;
        max-height: 90vh;
        overflow-y: auto;
        animation: 
            zoomIn 0.3s var(--animation-easing),
            morph 5s infinite alternate;
    }

    .close-modal {
        position: absolute;
        top: 15px;
        right: 15px;
        font-size: 1.5rem;
        cursor: pointer;
        color: var(--dark-gray);
        animation: spin 4s linear infinite;
    }

    .close-modal:hover {
        animation: spinFast 0.5s linear infinite;
    }

    .modal h3 {
        color: var(--primary-dark-green);
        margin-bottom: 20px;
        text-align: center;
        animation: flyIn 0.5s var(--animation-easing);
    }

    .modal-form-group {
        margin-bottom: 20px;
        position: relative;
        animation: fadeInUp 0.5s var(--animation-easing);
    }

    .register-link {
        margin-top: 20px;
        text-align: center;
        font-size: 0.9rem;
        color: var(--dark-gray);
        animation: fadeIn 1s var(--animation-easing);
    }

    .register-link a {
        color: var(--secondary-blue);
        text-decoration: none;
        font-weight: 500;
        transition: color 0.3s;
        animation: colorChange 3s infinite alternate;
    }

    /* Loading Animation */
    .loading-circle {
        display: none;
        width: 50px;
        height: 50px;
        margin: 20px auto;
        border: 5px solid rgba(74, 144, 226, 0.2);
        border-radius: 50%;
        border-top-color: var(--secondary-blue);
        animation: spin 1s linear infinite;
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .login-container {
            flex-direction: column;
            height: 100vh;
            width: 100vw;
            border-radius: 0;
            min-height: auto;
            animation: fadeIn var(--animation-duration) var(--animation-easing);
        }

        .login-banner {
            display: none;
        }
        
        .image-box {
            display: none;
        }

        .login-form-container {
            padding: 30px;
            padding-top: 30px;
        }

        .landscape-logo {
            max-width: 200px;
            margin-bottom: 20px;
        }
    }

    /* Animation Keyframes */
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    @keyframes fadeOut {
        from { opacity: 1; }
        to { opacity: 0; }
    }

    @keyframes slideUp {
        from { transform: translateY(50px); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }

    @keyframes slideInLeft {
        from { transform: translateX(-50px); opacity: 0; }
        to { transform: translateX(0); opacity: 1; }
    }

    @keyframes fadeInRight {
        from { transform: translateX(50px); opacity: 0; }
        to { transform: translateX(0); opacity: 1; }
    }

    @keyframes fadeInUp {
        from { transform: translateY(20px); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }

    @keyframes zoomIn {
        from { transform: scale(0.5); opacity: 0; }
        to { transform: scale(1); opacity: 1; }
    }

    @keyframes zoomOut {
        from { transform: scale(1); opacity: 1; }
        to { transform: scale(0.5); opacity: 0; }
    }

    @keyframes rotateIn {
        from { transform: rotate(-180deg); opacity: 0; }
        to { transform: rotate(0); opacity: 1; }
    }

    @keyframes spin {
        to { transform: rotate(360deg); }
    }

    @keyframes spinFast {
        to { transform: rotate(720deg); }
    }

    @keyframes flyIn {
        from { transform: translateY(-100px) scale(0.5); opacity: 0; }
        to { transform: translateY(0) scale(1); opacity: 1; }
    }

    @keyframes flyOut {
        from { transform: translateY(0) scale(1); opacity: 1; }
        to { transform: translateY(100px) scale(0.5); opacity: 0; }
    }

    @keyframes bounce {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-10px); }
    }

    @keyframes wiggle {
        0%, 100% { transform: rotate(0deg); }
        25% { transform: rotate(5deg); }
        75% { transform: rotate(-5deg); }
    }

    @keyframes float {
        0% { transform: translateY(0); }
        100% { transform: translateY(-10px); }
    }

    @keyframes morph {
        0% { border-radius: 8px; }
        50% { border-radius: 15px; }
        100% { border-radius: 8px; }
    }

    @keyframes strobeRed {
        from { background-color: #fdecea; }
        to { background-color: #ffcccc; }
    }

    @keyframes pulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.05); }
    }

    @keyframes pulseGreen {
        0%, 100% { box-shadow: 0 0 0 0 rgba(39, 174, 96, 0.4); }
        50% { box-shadow: 0 0 0 10px rgba(39, 174, 96, 0); }
    }

    @keyframes pulseShadow {
        0%, 100% { box-shadow: 0 0 0 0 rgba(26, 95, 74, 0.4); }
        50% { box-shadow: 0 0 0 8px rgba(26, 95, 74, 0); }
    }

    @keyframes shake {
        0%, 100% { transform: translateX(0); }
        10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
        20%, 40%, 60%, 80% { transform: translateX(5px); }
    }

    @keyframes inputPulse {
        0%, 100% { box-shadow: 0 0 0 0 rgba(74, 144, 226, 0.2); }
        50% { box-shadow: 0 0 0 5px rgba(74, 144, 226, 0.2); }
    }

    @keyframes textGlow {
        from { text-shadow: 0 0 5px rgba(26, 95, 74, 0.5); }
        to { text-shadow: 0 0 15px rgba(26, 95, 74, 0.8); }
    }

    @keyframes colorChange {
        0% { color: var(--secondary-blue); }
        50% { color: var(--primary-dark-green); }
        100% { color: var(--accent-red); }
    }

    /* Loading Bar Animation */
    @keyframes loadingBar {
        0% { width: 0%; }
        100% { width: 100%; }
    }

    /* Registration Modal Specific Styles */
#registrationModal {
    animation: fadeIn 0.4s ease-out;
}

#registrationModal .modal-content {
    animation: 
        zoomIn 0.3s var(--animation-easing),
        morph 5s infinite alternate;
}

#registrationModal h3 {
    color: var(--primary-dark-green);
    margin-bottom: 20px;
    text-align: center;
    animation: 
        flyIn 0.5s var(--animation-easing),
        textGlow 3s ease-in-out infinite alternate;
}

#registrationModal .modal-form-group {
    margin-bottom: 20px;
    animation: 
        fadeInUp 0.5s var(--animation-easing),
        slideInLeft 0.5s var(--animation-easing);
    animation-fill-mode: both;
}

/* Stagger the form group animations */
#registrationModal .modal-form-group:nth-child(1) { animation-delay: 0.1s; }
#registrationModal .modal-form-group:nth-child(2) { animation-delay: 0.2s; }
#registrationModal .modal-form-group:nth-child(3) { animation-delay: 0.3s; }
#registrationModal .modal-form-group:nth-child(4) { animation-delay: 0.4s; }
#registrationModal .modal-form-group:nth-child(5) { animation-delay: 0.5s; }

#registrationModal label {
    display: block;
    margin-bottom: 8px;
    color: var(--primary-dark-green);
    font-weight: 600;
    animation: fadeIn 0.5s var(--animation-easing);
}

#registrationModal input,
#registrationModal select {
    width: 100%;
    padding: 12px 15px;
    border: 1px solid var(--medium-gray);
    border-radius: 5px;
    font-size: 0.95rem;
    transition: all 0.3s ease;
    animation: fadeIn 0.6s var(--animation-easing);
}

#registrationModal input:focus,
#registrationModal select:focus {
    border-color: var(--secondary-blue);
    outline: none;
    box-shadow: 0 0 0 3px rgba(74, 144, 226, 0.2);
    animation: inputPulse 1.5s infinite;
}

#registrationModal select {
    -webkit-appearance: none;
    -moz-appearance: none;
    appearance: none;
    background-image: url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22292.4%22%20height%3D%22292.4%22%3E%3Cpath%20fill%3D%22%23000000%22%20d%3D%22M287%2C114.7L159.2%2C256.8c-4.7%2C4.6-11.7%2C4.6-16.4%2C0L5.4%2C114.7c-4.7-4.6-4.7-12.3%2C0-16.9l22.7-22.7c4.7-4.7%2C12.3-4.7%2C17%2C0l109.2%2C108.1L244.9%2C75.1c4.7-4.7%2C12.3-4.7%2C17%2C0l22.7%2C22.7C291.7%2C102.4%2C291.7%2C110.1%2C287%2C114.7z%22%2F%3E%3C%2Fsvg%3E');
    background-repeat: no-repeat;
    background-position: right 10px top 50%;
    background-size: 12px auto;
    padding-right: 30px;
    animation: wiggle 3s infinite;
}

#registrationModal .modal-button {
    width: 100%;
    padding: 12px;
    background-color: var(--success-green);
    color: var(--white);
    border: none;
    border-radius: 5px;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    animation: 
        fadeInUp 0.8s var(--animation-easing),
        pulse 2s infinite;
}

#registrationModal .modal-button:hover {
    background-color: #219653;
    transform: translateY(-2px);
    animation: bounce 0.5s;
}

/* Password strength indicator animation */
#registrationModal .password-strength {
    height: 4px;
    background: #eee;
    margin-top: 5px;
    border-radius: 2px;
    overflow: hidden;
}

#registrationModal .password-strength-bar {
    height: 100%;
    width: 0;
    background: var(--accent-red);
    transition: width 0.3s, background 0.3s;
    animation: loadingBar 1.5s infinite alternate;
}

/* Additional Animations for Registration Modal */
@keyframes formFieldPulse {
    0%, 100% { transform: scale(1); box-shadow: none; }
    50% { transform: scale(1.02); box-shadow: 0 0 10px rgba(74, 144, 226, 0.3); }
}

@keyframes dropdownOpen {
    from { transform: translateY(-10px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

/* When registration fails, shake the modal */
.registration-error #registrationModal .modal-content {
    animation: shake 0.5s var(--animation-easing);
}

/* Loading state for registration */
.registration-loading #registrationModal .modal-button {
    position: relative;
    color: transparent;
}

.registration-loading #registrationModal .modal-button::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 20px;
    height: 20px;
    border: 3px solid rgba(255,255,255,0.3);
    border-radius: 50%;
    border-top-color: var(--white);
    animation: spin 1s linear infinite;
}
/* Forgot Password Modal Specific Styles */
#forgotPasswordModal {
    animation: fadeIn 0.3s ease-out;
}

#forgotPasswordModal .modal-content {
    animation: 
        zoomIn 0.4s var(--animation-easing),
        float 6s ease-in-out infinite alternate;
    transform-origin: center;
}

#forgotPasswordModal h3 {
    color: var(--accent-red);
    margin-bottom: 15px;
    text-align: center;
    animation: 
        flyIn 0.6s var(--animation-easing),
        pulse 2s 1s infinite;
}

#forgotPasswordModal p {
    color: var(--dark-gray);
    margin-bottom: 25px;
    text-align: center;
    animation: fadeIn 1s var(--animation-easing);
}

#forgotPasswordModal .modal-form-group {
    margin-bottom: 25px;
    animation: slideInRight 0.5s var(--animation-easing);
}

#forgotPasswordModal label {
    display: block;
    margin-bottom: 8px;
    color: var(--primary-dark-green);
    font-weight: 600;
    animation: fadeIn 0.7s var(--animation-easing);
}

#forgotPasswordModal input {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid var(--medium-gray);
    border-radius: 5px;
    font-size: 0.95rem;
    transition: all 0.4s ease;
    animation: fadeInUp 0.8s var(--animation-easing);
}

#forgotPasswordModal input:focus {
    border-color: var(--secondary-blue);
    outline: none;
    box-shadow: 
        0 0 0 3px rgba(74, 144, 226, 0.2),
        0 0 15px rgba(74, 144, 226, 0.3);
    animation: inputPulse 1.2s infinite;
}

#forgotPasswordModal .modal-button {
    width: 100%;
    padding: 12px;
    background: linear-gradient(135deg, var(--accent-red), #c0392b);
    color: var(--white);
    border: none;
    border-radius: 5px;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    animation: 
        fadeInUp 1s var(--animation-easing),
        pulseShadowRed 1.5s infinite;
}

#forgotPasswordModal .modal-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(231, 76, 60, 0.4);
    animation: bounce 0.5s;
}

#forgotPasswordModal .modal-button::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
    animation: shimmer 2s infinite;
}

/* Special Animations for Forgot Password Modal */
@keyframes pulseShadowRed {
    0%, 100% { box-shadow: 0 0 0 0 rgba(231, 76, 60, 0.4); }
    50% { box-shadow: 0 0 0 10px rgba(231, 76, 60, 0); }
}

@keyframes shimmer {
    100% { left: 100%; }
}

@keyframes envelopeFly {
    0% { transform: translateY(0) rotate(0deg); }
    50% { transform: translateY(-20px) rotate(5deg); }
    100% { transform: translateY(0) rotate(0deg); }
}

/* Loading State */
.forgot-password-loading #forgotPasswordModal .modal-button {
    color: transparent;
}

.forgot-password-loading #forgotPasswordModal .modal-button::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 20px;
    height: 20px;
    border: 3px solid rgba(255,255,255,0.3);
    border-radius: 50%;
    border-top-color: var(--white);
    animation: spin 0.8s linear infinite;
}

/* Success State */
.forgot-password-success #forgotPasswordModal .modal-content {
    animation: 
        bounce 0.5s,
        pulseGreen 2s infinite;
}

.forgot-password-success #forgotPasswordModal h3 {
    color: var(--success-green);
    animation: none;
}
</style>
</head>
<body>
    <div class="login-container">
        <div class="login-banner">
            <!-- Static logo image - removed the link -->
            <img src="https://i.imgur.com/HACXEK0.png" alt="FM Hardware Logo" class="logo">

            <!-- The new image box -->
            <div class="image-box"></div>

            <div class="banner-content">
                <h1>FM Hardware & Construction Supplies</h1>
                <p>Professional billing system for your construction supply business. Manage invoices, inventory, and customers with ease.</p>
            </div>
        </div>

        <div class="login-form-container">
            <!-- Landscape Logo at the top of the form container -->
            <img src="https://i.imgur.com/tgMprPd.png" alt="FM Hardware Landscape Logo" class="landscape-logo"> <!-- Replace with your landscape logo URL -->

            <div class="login-header">
                <h2>Billing System Login</h2>
                <p>Enter your credentials to access the dashboard</p>
            </div>

            <!-- Display error message using PHP variable -->
            <div class="error-message" id="errorMessage"><?php echo htmlspecialchars($error); ?></div>
             <!-- Display success message using PHP variable -->
            <div class="success-message" id="successMessage"><?php echo $success; ?></div> <!-- Allowed HTML in success message -->

            <!-- Form action points to the current file -->
            <form class="login-form" method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <!-- Pre-fill email input -->
                    <input type="email" id="email" name="email" placeholder="your@email.com" required
                           value="<?php echo htmlspecialchars($email); ?>">
                     <!-- Removed icon span -->
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="••••••••" required>
                     <!-- Removed icon span -->
                </div>

                <div class="form-options">
                    <div class="remember-me">
                        <!-- Set checked state based on PHP variable -->
                        <input type="checkbox" id="remember" name="remember" <?php echo $remember_me_checked ? 'checked' : ''; ?>>
                        <label for="remember">Remember me</label>
                    </div>
                    <div class="forgot-password">
                        <a href="#" id="forgotPasswordLink">Forgot password?</a>
                    </div>
                </div>

                <button type="submit" class="login-button">Login</button>
            </form>

            <!-- New "Don't have an account?" area -->
             <div class="register-link">
                 Don't have an account? <a href="#" id="registerLink">Register</a>
             </div>


            <div class="login-footer">
                <p>© <?php echo date('Y'); ?> FM Hardware & Construction Supplies. All rights reserved.</p>
            </div>
        </div>
    </div>

    <!-- Forgot Password Modal -->
    <div class="modal" id="forgotPasswordModal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeModal('forgotPasswordModal')">×</span>
            <h3>Reset Your Password</h3>
            <p>Enter your email address and we'll send you a link to reset your password.</p>
            <!-- Form action for forgot password - points to the current file with a GET parameter -->
            <form id="forgotPasswordForm" method="GET" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                <input type="hidden" name="forgot" value="1"> <!-- Hidden input to trigger forgot password logic -->
                <div class="modal-form-group">
                    <label for="reset-email">Email Address</label>
                    <input type="email" id="reset-email" name="email" placeholder="your@email.com" required>
                     <!-- Removed icon span -->
                </div>
                <button type="submit" class="modal-button">Send Reset Link</button>
            </form>
        </div>
    </div>

     <!-- Registration Modal -->
    <div class="modal" id="registrationModal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeModal('registrationModal')">×</span>
            <h3>Register New Account</h3>
            <!-- Registration Form -->
            <form id="registrationForm" method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                 <input type="hidden" name="register" value="1"> <!-- Hidden input to trigger registration logic -->
                 <div class="modal-form-group">
                     <label for="reg-name">Full Name</label>
                     <input type="text" id="reg-name" name="reg_name" placeholder="Your Name" required
                            value="<?php echo htmlspecialchars($reg_name); ?>"> <!-- Pre-fill on error -->
                 </div>
                <div class="modal-form-group">
                    <label for="reg-email">Email Address</label>
                    <input type="email" id="reg-email" name="reg_email" placeholder="your@email.com" required
                            value="<?php echo htmlspecialchars($reg_email); ?>"> <!-- Pre-fill on error -->
                </div>

                 <!-- Role Selection Dropdown -->
                <div class="modal-form-group">
                    <label for="reg-role">Account Type</label>
                    <select id="reg-role" name="reg_role" required>
                        <option value="">-- Select Role --</option>
                        <!-- Only list roles allowed for self-registration -->
                        <!-- IMPORTANT: Adjust these options based on $allowed_registration_roles in PHP -->
                        <option value="customer" <?php echo ($reg_selected_role === 'customer') ? 'selected' : ''; ?>>Customer</option>
                        <option value="staff" <?php echo ($reg_selected_role === 'staff') ? 'selected' : ''; ?>>Staff</option>
                        <option value="cashier" <?php echo ($reg_selected_role === 'cashier') ? 'selected' : ''; ?>>Cashier</option>
                         <!-- Do NOT include 'admin' or 'owner' here unless you understand the SECURITY implications -->
                        <!-- <option value="admin">Admin</option> -->
                        <!-- <option value="owner">Business Owner</option> -->
                    </select>
                </div>

                <div class="modal-form-group">
                    <label for="reg-password">Password</label>
                    <input type="password" id="reg-password" name="reg_password" placeholder="Create a password" required>
                </div>
                 <div class="modal-form-group">
                     <label for="reg-confirm-password">Confirm Password</label>
                     <input type="password" id="reg-confirm-password" name="reg_confirm_password" placeholder="Confirm your password" required>
                 </div>
                <button type="submit" class="modal-button">Register</button>
            </form>
        </div>
    </div>

    


    <script>
        // DOM Elements
        const errorMessageDiv = document.getElementById('errorMessage');
        const successMessageDiv = document.getElementById('successMessage');

        // Forgot Password Modal Elements
        const forgotPasswordLink = document.getElementById('forgotPasswordLink');
        const forgotPasswordModal = document.getElementById('forgotPasswordModal');
        // const closeModal = document.getElementById('closeModal'); // Replaced by generic closeModal function
        const forgotPasswordForm = document.getElementById('forgotPasswordForm');
        const resetEmailInput = document.getElementById('reset-email');

        // Registration Modal Elements
        const registerLink = document.getElementById('registerLink');
        const registrationModal = document.getElementById('registrationModal');
        // const closeRegistrationModal = document.getElementById('closeRegistrationModal'); // Replaced by generic closeModal function
        const registrationForm = document.getElementById('registrationForm');
        const regNameInput = document.getElementById('reg-name');
        const regEmailInput = document.getElementById('reg-email');
        const regPasswordInput = document.getElementById('reg-password');
        const regConfirmPasswordInput = document.getElementById('reg-confirm-password');
        const regRoleSelect = document.getElementById('reg-role'); // Get the role select element


        const loginForm = document.querySelector('.login-form');
        const rememberCheckbox = document.getElementById('remember');
        const emailInput = document.getElementById('email');

        // Function to show registration modal
        function showRegistrationModal() {
             registrationModal.style.display = 'flex';
             // Hide other modals if open
             forgotPasswordModal.style.display = 'none';
        }

        // Generic function to open a modal by ID
        function openModal(modalId) {
             const modal = document.getElementById(modalId);
             if (modal) {
                 modal.style.display = 'flex'; // Use flex to center
             }
         }

         // Generic function to close a modal by ID
         function closeModal(modalId) {
             const modal = document.getElementById(modalId);
             if (modal) {
                 modal.style.display = 'none';
                 // Optional: Reset the form inside the modal when closing
                const form = modal.querySelector('form');
                if (form) {
                   form.reset();
                }
                 // Clear any error messages if they were shown within the modal
                 // (You might need to add specific error message elements inside modals)
             }
         }


        // Show forgot password modal when forgot password link is clicked
        forgotPasswordLink.addEventListener('click', function(e) {
            e.preventDefault();
            openModal('forgotPasswordModal'); // Use generic openModal
            // Pre-fill reset email input with login email input value
            resetEmailInput.value = emailInput.value;
        });

        // Close forgot password modal when X is clicked (handled by generic closeModal)
        // closeModal.addEventListener('click', function() { closeModal('forgotPasswordModal'); });

        // Show registration modal when register link is clicked
        registerLink.addEventListener('click', function(e) {
            e.preventDefault();
            openModal('registrationModal'); // Use generic openModal
            // Optionally pre-fill registration email with login email
            regEmailInput.value = emailInput.value;
        });

        // Close registration modal when X is clicked (handled by generic closeModal)
        // closeRegistrationModal.addEventListener('click', function() { closeModal('registrationModal'); });


        // Close any modal when clicking outside
        window.addEventListener('click', function(e) {
             // Check if the clicked element is a modal background (not a child)
             if (e.target.classList.contains('modal')) {
                 closeModal(e.target.id); // Close the modal using its ID
             }
        });

        // Handle forgot password form submission
        forgotPasswordForm.addEventListener('submit', function(e) {
             const email = resetEmailInput.value.trim();

             if (!email) {
                 alert('Please enter your email address'); // Basic client-side check
                 e.preventDefault(); // Prevent form submission if email is empty
             }
             // Server-side validation is also crucial
        });

        // Handle registration form submission (basic client-side validation)
        registrationForm.addEventListener('submit', function(e) {
             const name = regNameInput.value.trim();
             const email = regEmailInput.value.trim();
             const password = regPasswordInput.value.trim();
             const confirmPassword = regConfirmPasswordInput.value.trim();
             const selectedRole = regRoleSelect.value; // Get the selected role

             if (!name || !email || !password || !confirmPassword || !selectedRole) {
                 alert('Please fill in all registration fields, including selecting an account type.');
                 e.preventDefault();
                 return; // Stop further checks
             }

             if (password !== confirmPassword) {
                 alert('Passwords do not match.');
                 e.preventDefault();
                 return;
             }

             if (password.length < 8) { // Matches server-side check
                 alert('Password must be at least 8 characters long.');
                 e.preventDefault();
                 return;
             }

             // Server-side validation is still the primary defense
        });


        // Client-side validation for login form
        loginForm.addEventListener('submit', function(e) {
            // Only run login validation if the 'register' hidden input is NOT present
            // This prevents login validation from interfering with registration submission
            if (!e.target.querySelector('input[name="register"]')) {
                const email = emailInput.value.trim();
                const password = document.getElementById('password').value.trim();

                 // **Do NOT perform client-side validation for the specific admin credentials**
                 // This allows the server-side hardcoded check to handle it.
                 // If you add validation here, it will prevent the admin credentials from being sent.

                if (!email || !password) {
                    e.preventDefault(); // Prevent form submission
                    errorMessageDiv.textContent = 'Please fill in all fields';
                    errorMessageDiv.style.display = 'block';
                    successMessageDiv.style.display = 'none'; // Hide success message
                }
                // No 'else' block here, let the form submit for server-side handling
            }
        });

        // Remember me functionality (client-side) - Primarily for visual feedback
        rememberCheckbox.addEventListener('change', function() {
            console.log('Remember me checkbox state:', this.checked);
            // Actual 'remember me' logic is handled server-side on form submission
        });

        // Optional: Hide messages after a few seconds if they are displayed on page load
        window.addEventListener('load', function() {
            // Only hide messages if they are currently displayed
            if (errorMessageDiv.style.display === 'block') {
                setTimeout(() => {
                    errorMessageDiv.style.display = 'none';
                }, 7000); // Hide after 7 seconds
            }
            if (successMessageDiv.style.display === 'block') {
                 setTimeout(() => {
                     successMessageDiv.style.display = 'none';
                 }, 10000); // Hide after 10 seconds (longer for the detailed message)
             }
        });

        // Keep registration modal open if there was a registration error on load
        // This script is injected by PHP if $_POST['register'] is set and there's an error
        <?php if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register']) && !empty($error)) { ?>
             window.addEventListener('load', function() {
                 openModal('registrationModal'); // Use generic openModal
             });
        <?php } ?>


    </script>
</body>
</html>