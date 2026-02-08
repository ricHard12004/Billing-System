<?php
session_start();

// IMPORTANT: Include configuration file from outside the webroot
// *** YOU MUST UPDATE THIS PATH TO MATCH WHERE YOU SAVED app_config.php ***
$config_path = 'C:/CC115-project/config/app_config.php'; // <--- Your path here

// --- TEMP DEBUGGING LINE ---
echo "Attempting to load config from: " . htmlspecialchars($config_path) . "<br>";
// --- END TEMP DEBUGGING LINE ---

// Check if the config file exists before attempting to include it
if (!file_exists($config_path)) {
    // ... rest of the error handling ...
    die("System configuration error. Please contact the administrator.");
}

require_once $config_path;

// ... rest of your code ...
?>