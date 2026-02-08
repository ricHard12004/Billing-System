<?php
$servername = "localhost";
$username = "admin";
$password = "@fmadmin1234";
$dbname = "fm_hardware_billing";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>