<?php
session_start();

// Unset all session variables
$_SESSION = array();

// Destroy the session
session_destroy();

// Clear the remember me cookie by setting its expiration to a past time
if (isset($_COOKIE['fm_remember'])) {
    // Match the path and domain used when setting the cookie in login.php
    setcookie('fm_remember', '', time() - 3600, "/", "", true, true);
}

// Redirect to the login page
header("Location: login.php?logged_out=1");
exit();
?>