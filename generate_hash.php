<?php
// IMPORTANT: Change "your_desired_password_here" to your actual password!
$plain_password = "@fmadmin1234";
$hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);
echo "Plain Password: " . htmlspecialchars($plain_password) . "<br>";
echo "Hashed Password: " . htmlspecialchars($hashed_password) . "<br>";
?>