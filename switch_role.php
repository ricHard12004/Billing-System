<?php
// switch_role.php
session_start();

// Check if the user is logged in and is an Admin
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || $_SESSION['user_role'] !== 'admin') {
    // If not logged in or not an admin, send an error response
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

// Check if the 'role' parameter is set in the POST request
if (!isset($_POST['role'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Target role not specified.']);
    exit();
}

$target_role = $_POST['role'];

// Validate the target role (must be either 'admin' or 'user')
if ($target_role !== 'admin' && $target_role !== 'user') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid target role.']);
    exit();
}

// Admins can switch between 'admin' and 'user' view
// A regular user cannot change their display role via this script (checked by the initial check)

// Set the display role in the session
$_SESSION['user_role_display'] = $target_role;

// Send a success response
header('Content-Type: application/json');
echo json_encode(['success' => true, 'message' => 'Role switched to ' . $target_role]);

exit();
?>