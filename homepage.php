<?php
session_start();

// --- Temporarily enable error reporting (Remove this in production) ---
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ---------------------------------------------------------------------

// Check if the user is logged in. If not, redirect to login page.
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// Check for session inactivity (optional but recommended)
$session_timeout = 1800; // 30 minutes (in seconds)
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $session_timeout)) {
    // Last activity was more than 30 minutes ago
    session_unset();     // Unset all session variables
    session_destroy();   // Destroy the session
    // Clear remember me cookie if it exists
    if (isset($_COOKIE['fm_remember'])) {
         setcookie('fm_remember', '', time() - 3600, "/", "", true, true);
         // You might also want to clear the token from the database here
    }
    header("Location: login.php?timeout=1"); // Redirect with a timeout message
    exit();
}

// Update last activity time
$_SESSION['last_activity'] = time();

// Get user details from session
$user_name = htmlspecialchars($_SESSION['user_name']);
// Get the actual user role from session
$user_role_actual = $_SESSION['user_role']; // 'admin', 'cashier', 'staff', 'customer', 'owner'

// Check if the user is currently viewing as a different role (set in session)
// This is the role that determines what they *see* and *can do*
$user_role_display = $_SESSION['user_role_display'] ?? $user_role_actual; // Default to actual role if no display role is set

// Determine which content to load in the main area
// This is a basic routing mechanism based on a GET parameter
$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard'; // Default to dashboard
// Define allowed pages and their corresponding include files
// Ensure all links in the sidebar have a corresponding file listed here
// Note: 'order' page is now handled by order.php, not included here
$allowed_pages = [
    'dashboard' => 'dashboard_content.php',
    'invoices' => 'invoices_content.php',
    'payments' => 'payments_content.php',
    'reports' => 'reports_content.php',
    'about' => 'about_content.php',
    'settings' => 'settings_content.php',
    'customers' => 'customers_content.php',
    'products' => 'products_content.php',
    'users' => 'users_content.php',
    'announcements' => 'manage_announcements_content.php',
    'my_orders' => 'my_orders_content.php',
    'order_product' => 'order_product.php', // <-- Notice the underscore at the end
];

// Check if the requested page is allowed and if the user has permission based on the *display* role
$is_allowed = array_key_exists($page, $allowed_pages);

// Basic permission check for specific pages based on the *display* role
$has_permission = true; // Assume true initially

// Define pages accessible by specific roles (based on display role)
$admin_only_pages_display = ['reports', 'users', 'settings']; // Pages only admin can see (in admin view)
// Pages visible to Admin, Cashier, Staff, Owner
$management_pages_display = ['invoices', 'payments', 'customers', 'products', 'announcements'];
// Pages visible to Customer
$customer_pages_display = ['my_orders', 'order']; // Added 'order' here
// Pages visible to all logged-in users (in any display role)
$all_pages_display = ['dashboard', 'about'];


// Check permissions based on the current $user_role_display
if (in_array($page, $admin_only_pages_display) && $user_role_display !== 'admin') {
    $has_permission = false;
} elseif (in_array($page, $management_pages_display) && !in_array($user_role_display, ['admin', 'cashier', 'staff', 'owner'])) {
    $has_permission = false;
} elseif (in_array($page, $customer_pages_display) && $user_role_display !== 'customer') {
     $has_permission = false;
} elseif (!in_array($page, array_merge($admin_only_pages_display, $management_pages_display, $customer_pages_display, $all_pages_display))) {
    // If the page is allowed but not listed in any specific role array, deny access (safety net)
    $has_permission = false;
}


// Determine the content file to include *only if it's not the 'order' page*
$content_file_to_include = null; // Initialize to null
$display_permission_error = false; // Flag to show error message

if (!$is_allowed) {
    // If page is invalid, show error and default to dashboard content
    $page = 'dashboard'; // Set page back to dashboard for sidebar highlighting
    $content_file_to_include = $allowed_pages['dashboard']; // Include dashboard content
    $_SESSION['temp_message'] = ['type' => 'danger', 'text' => 'Error: The requested page is invalid.'];
} elseif (!$has_permission) {
    // If page is allowed but permission is denied, show error and default to dashboard content
     $page = 'dashboard'; // Set page back to dashboard for sidebar highlighting
     $content_file_to_include = $allowed_pages['dashboard']; // Include dashboard content
     $_SESSION['temp_message'] = ['type' => 'danger', 'text' => 'Access Denied: You do not have permission to view that page.'];
} if ($page === 'order') {
    $content_file_to_include = 'order.php'; // Load the order form content here
} else {
    $content_file_to_include = $allowed_pages[$page];
}


// --- Database Configuration (needed if content files interact with DB) ---
// You could define this here or include a separate config file
define('DB_HOST', 'localhost');
define('DB_USER', 'admin');
define('DB_PASS', '@fmadmin1234');
define('DB_NAME', 'fm_hardware_billing');
// ---------------------------------------------------------------------

// --- Database Connection ---
$conn = null; // Initialize connection variable
$db_error = null; // Initialize database error message
try {
    $conn = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->exec("SET NAMES utf8mb4");
} catch(PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    // Handle connection error gracefully (e.g., show maintenance message)
    $db_error = "Could not connect to the database: " . $e->getMessage();
    // Note: The $conn variable will be null if connection fails
    // You might want to redirect to a maintenance page here in a real app
    // header("Location: maintenance.php"); exit;
}
// --- End Database Connection ---

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FM Hardware - <?php echo ucwords(str_replace('_', ' ', $page)); ?></title>
    <!-- Include Font Awesome for icons (using the free version from CDN) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Re-use and adapt CSS variables from login.php */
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
            --sidebar-width: 250px; /* Width of the sidebar */
            --header-height: 50px;  /* Height of the header */
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: var(--light-gray);
            color: var(--text-color);
            line-height: 1.6;
        }

        .layout-container {
            display: flex;
            min-height: 100vh; /* Make container fill viewport height */
        }

        /* --- Header --- */
        .header {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: var(--header-height);
            background-color: var(--primary-dark-green);
            color: var(--white);
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 20px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
            z-index: 50; /* Ensure header is above other content */
        }

        .header .logo {
            height: 50px; /* Adjust logo size */
            margin-right: 15px;
        }

         .header .site-title {
             font-size: 1.4rem;
             font-weight: 600;
             display: flex;
             align-items: center;
         }

        .header .user-info {
            display: flex;
            align-items: center;
            font-size: 0.95rem;
        }

        .header .user-info span {
            margin-right: 15px;
        }

        .header .user-info a {
            color: var(--white);
            text-decoration: none;
            font-weight: 500;
            padding: 5px 10px;
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-radius: 4px;
            transition: background-color 0.3s ease, border-color 0.3s ease;
        }

        .header .user-info a:hover {
            background-color: rgba(255, 255, 255, 0.1);
            border-color: var(--white);
        }

        /* --- Sidebar --- */
        .sidebar {
            width: var(--sidebar-width);
            background-color: var(--primary-dark-green); /* Same dark green as header */
            color: var(--white);
            padding-top: var(--header-height); /* Push content below header */
            position: fixed; /* Fixed sidebar */
            top: 0;
            left: 0;
            bottom: 0;
            overflow-y: auto; /* Enable scrolling if menu is long */
            box-shadow: 2px 0 5px   rgba(0, 0, 0, 0.2);
            z-index: 40; /* Below header */
            display: flex; /* Use flexbox for internal layout */
            flex-direction: column; /* Stack items vertically */
        }

        /* Sidebar Logo Area */
        .sidebar-logo-area {
            padding: 20px 0;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1); /* Subtle separator */
            margin-bottom: 10px;
        }

        .sidebar-logo-area img {
            width: 150px; /* Adjust size of circle logo */
            height: 150px;
            border-radius: 60%; /* Make it circular */
            border: 3px solid var(--secondary-blue); /* Add a border */
            object-fit: cover; /* Ensure image covers the circle */
            margin-bottom: 5px;
        }

         .sidebar-logo-area h4 {
             font-size: 1.1rem;
             margin-bottom: 1px;
             color: var(--white);
         }

        /* Container for the role display and switch element */
        /* Use a div for better click target */
        .role-display-area {
             display: flex; /* Use flexbox to align icon and text */
             align-items: center;
             justify-content: center; /* Center the content */
             font-size: 0.8rem; /* Match the paragraph text size */
             opacity: 0.8;
             color: var(--light-gray); /* Default non-clickable state */
             padding: 5px 0; /* Add a little padding */
        }

        /* Style for the static role icon */
        .role-icon {
             margin-right: 5px; /* Space between icon and text */
             font-size: 0.9rem; /* Slightly smaller than text */
             color: var(--secondary-blue); /* Color the icon */
        }

        /* Style for the clickable role display for Admins */
        .role-display-area.clickable {
             cursor: pointer; /* Change cursor to pointer */
             color: var(--white); /* Make text/icon slightly brighter when clickable */
             opacity: 1; /* Full opacity when clickable */
             transition: color 0.2s ease, opacity 0.2s ease;
        }

        .role-display-area.clickable:hover {
             color: var(--secondary-blue); /* Hover color */
        }


        /* Style for the role switch button (if still used, but now integrated) */
        /* The button is now part of the clickable container */
        .role-switch-btn {
            background: none;
            border: none;
            color: inherit; /* Inherit color from parent */
            font-size: 0.8rem; /* Match parent font size */
            margin-left: 5px; /* Space from text */
            cursor: pointer; /* Inherit cursor */
            padding: 0 3px;
            border-radius: 3px;
            transition: color 0.2s ease, background-color 0.2s ease; /* Keep transitions */
        }

        .role-switch-btn i {
             margin: 0; /* Remove margin from icon within button */
             vertical-align: middle; /* Align icon vertically */
        }

        /* Adjust styles for the clickable button within the container */
         .role-display-area.clickable .role-switch-btn {
             color: inherit; /* Ensure button color changes with container */
         }


        .sidebar ul {
            list-style: none;
            padding: 0; /* Reset padding */
            flex-grow: 1; /* Allow menu to take up available space */
        }

        .sidebar ul li {
            margin-bottom: 5px;
        }

        .sidebar ul li a {
            display: flex; /* Use flexbox for icon and text alignment */
            align-items: center;
            color: var(--white);
            text-decoration: none;
            padding: 12px 20px;
            transition: background-color 0.3s ease, padding-left 0.3s ease;
            font-size: 1rem;
        }

        .sidebar ul li a i {
            margin-right: 10px; /* Space between icon and text */
            width: 20px; /* Give icon a fixed width for alignment */
            text-align: center;
            font-size: 1.1rem; /* Adjust icon size */
        }


        .sidebar ul li a:hover {
            background-color: rgba(255, 255, 255, 0.1);
            padding-left: 25px;
        }
         .sidebar ul li a:hover i {
             /* Optional: add a small animation to icons on hover */
             transform: scale(1.1);
         }


        /* Active sidebar link style */
        .sidebar ul li a.active {
            background-color: rgba(255, 255, 255, 0.2);
            border-left: 4px solid var(--secondary-blue);
            padding-left: 21px;
            font-weight: 600;
        }
         .sidebar ul li a.active i {
             color: var(--secondary-blue); /* Color the active icon */
         }


         /* Sidebar Social Links */
         .sidebar-social {
             padding: 20px 0;
             text-align: center;
             border-top: 1px solid rgba(255, 255, 255, 0.1); /* Subtle separator */
             margin-top: auto; /* Push to the bottom of the sidebar */
         }

         .sidebar-social a {
             color: var(--white); /* Plain white icons */
             font-size: 1.4rem; /* Adjust icon size */
             margin: 0 8px; /* Space between icons */
             text-decoration: none;
             transition: color 0.3s ease, transform 0.2s ease;
         }

         .sidebar-social a:hover {
             color: var(--secondary-blue); /* Hover color */
             transform: scale(1.2); /* Slight scale effect on hover */
         }


        /* --- Main Content Area --- */
        .main-content {
            flex-grow: 1;
            padding: calc(var(--header-height) + 20px) 20px 80px calc(var(--sidebar-width) + 20px);
            position: relative;
        }

        .content-area {
             background-color: var(--white);
             padding: 20px;
             border-radius: 8px;
             box-shadow: 0 2px 10px rgba(89, 241, 0, 0.1);
             min-height: calc(100vh - var(--header-height) - 100px - 10px);
             /* Added margin-bottom to space before footer */
             margin-bottom: 20px;
        }

         .content-area h2 {
             color: var(--primary-dark-green);
             margin-bottom: 20px;
             border-bottom: 2px solid var(--medium-gray);
             padding-bottom: 10px;
         }

         /* Dashboard Specific Styles */
         .dashboard-box {
              margin-bottom: 30px;
              padding-bottom: 20px;
              border-bottom: 1px solid var(--medium-gray);
         }
         .dashboard-box:last-child {
              border-bottom: none;
              padding-bottom: 0;
         }

         .dashboard-box h3 {
             color: var(--primary-dark-green);
             margin-bottom: 15px;
         }


         .dashboard-grid {
             display: grid;
             grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
             gap: 20px;
             margin-bottom: 20px; /* Space below grid */
         }

         .dashboard-card {
             background-color: var(--light-gray);
             padding: 20px;
             border-radius: 5px;
             box-shadow: 0 1px 5px rgba(0, 0, 0, 0.08);
             text-align: center;
             border-left: 5px solid var(--secondary-blue);
         }
         .dashboard-card.sales { border-left-color: var(--success-green); }
         .dashboard-card.pending { border-left-color: var(--accent-red); }
         .dashboard-card.info { border-left-color: var(--secondary-blue); } /* Style for info cards */


         .dashboard-card h3 {
             color: var(--dark-gray);
             font-size: 1rem;
             margin-bottom: 10px;
         }

         .dashboard-card p {
             font-size: 1.8rem;
             font-weight: 700;
             color: var(--text-color);
         }
         .dashboard-card p small { /* Style for smaller text within cards */
             font-size: 0.8rem;
             font-weight: normal;
             display: block; /* Place on new line */
             margin-top: 5px;
             color: var(--dark-gray);
         }


         .quick-links {
             /* margin-top: 30px; */ /* Removed margin-top, handled by dashboard-box */
         }

         .quick-links h3 {
             color: var(--primary-dark-green);
             margin-bottom: 15px;
             /* border-bottom: 1px solid var(--medium-gray); */ /* Removed border-bottom, handled by dashboard-box */
             /* padding-bottom: 8px; */ /* Removed padding-bottom, handled by dashboard-box */
         }

         .quick-links-grid {
             display: grid;
             grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
             gap: 15px;
         }

         .quick-link-btn {
             display: block;
             background-color: var(--secondary-blue);
             color: var(--white);
             padding: 15px;
             border-radius: 5px;
             text-align: center;
             text-decoration: none;
             font-weight: 600;
             transition: background-color 0.3s ease, transform 0.2s ease;
             border: none; /* Make button look like a link */
             cursor: pointer;
             font-size: 1rem;
         }

         .quick-link-btn i {
              margin-right: 8px; /* Space between icon and text */
         }


         .quick-link-btn:hover {
             background-color: #3a7acb;
             transform: translateY(-2px);
         }

        /* Graphs Section */
        .graphs-section, .notifications-section, .about-section, .settings-section { /* Added settings */
            margin-bottom: 30px;
            padding-top: 20px; /* Space above section heading */
            border-top: 1px solid var(--medium-gray); /* Separator line */
        }
         .graphs-section:first-child, .notifications-section:first-child, .about-section:first-child, .settings-section:first-child { /* Added settings */
             border-top: none; /* No border for the first section */
             padding-top: 0;
         }

        .graphs-section h3, .notifications-section h3, .about-section h3, .settings-section h3 { /* Added settings */
            color: var(--primary-dark-green);
            margin-bottom: 15px;
        }

        .graph-placeholder {
            width: 100%;
            height: 300px; /* Fixed height for placeholder */
            background-color: var(--medium-gray);
            border-radius: 5px;
            display: flex;
            justify-content: center;
            align-items: center;
            color: var(--dark-gray);
            font-style: italic;
            font-size: 1.2rem;
            /* Optional: Add a background image to simulate a graph */
            background-image: url('https://via.placeholder.com/800x300/ecf0ef/7f8c8d?text=Graph+Placeholder'); /* Placeholder image */
            background-size: cover;
            background-position: center;
             /* Hide text if using background image */
            text-indent: -9999px;
            overflow: hidden;
        }

        /* Notifications Section */
        .notifications-list {
            list-style: none;
            padding: 0;
        }

        .notification-item {
            background-color: var(--light-gray);
            border: 1px solid var(--medium-gray);
            border-radius: 5px;
            padding: 12px 15px;
            margin-bottom: 10px;
            font-size: 0.95rem;
            color: var(--text-color);
            display: flex;
            align-items: center;
        }

        .notification-item i {
            margin-right: 10px;
            color: var(--secondary-blue); /* Default notification icon color */
        }
         .notification-item.info i { color: var(--secondary-blue); }
         .notification-item.success i { color: var(--success-green); }
         .notification-item.warning i { color: orange; }
         .notification-item.error i { color: var(--accent-red); }


        .notification-item span {
            flex-grow: 1; /* Allow message to take space */
        }

        .notification-item .timestamp {
            font-size: 0.8rem;
            color: var(--dark-gray);
            margin-left: 15px;
            flex-shrink: 0; /* Prevent timestamp from shrinking */
        }

        /* About Section */
        .about-section p, .settings-section p { /* Added settings */
            margin-bottom: 15px;
            color: var(--text-color);
        }
         .about-section strong, .settings-section strong { /* Added settings */
             color: var(--primary-dark-green);
         }

        /* Placeholder Content Styling (General) */
         .placeholder-content {
             padding: 20px;
             background-color: var(--medium-gray);
             border-radius: 5px;
             color: var(--dark-gray);
             text-align: center;
             font-style: italic;
             margin-top: 20px;
         }

        /* Alert/Message Box Styling */
         .alert {
             padding: 15px;
             margin-bottom: 20px;
             border: 1px solid transparent;
             border-radius: 4px;
         }

         .alert-success {
             color: #155724;
             background-color: #d4edda;
             border-color: #c3e6cb;
         }

         .alert-danger {
             color: #721c24;
             background-color: #f8d7da;
             border-color: #f5c6cb;
         }

         .alert-warning {
             color: #856404;
             background-color: #fff3cd;
             border-color: #ffeeba;
         }

         .alert-info {
             color: #0c5460;
             background-color: #d1ecf1;
             border-color: #bee5eb;
         }


        /* --- Footer --- */
        .footer {
            position: fixed;
            bottom: 0;
            left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            height: 20x;
            background-color: var(--primary-dark-green);
            color: var(--light-gray);
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 0.85rem;
            z-index: 45;
        }

        /* Basic Modal Styling */
         .modal {
             display: none; /* Hidden by default */
             position: fixed; /* Stay in place */
             z-index: 100; /* Sit on top */
             left: 0;
             top: 0;
             width: 100%; /* Full width */
             height: 100%; /* Full height */
             overflow: auto; /* Enable scroll if needed */
             background-color: rgba(0,0,0,0.4); /* Black w/ opacity */
             padding-top: 60px; /* Location of the box */
         }

         .modal-content {
             background-color: #fefefe;
             margin: 5% auto; /* 15% from the top and centered */
             padding: 20px;
             border: 1px solid #888;
             width: 80%; /* Could be more or less, depending on screen size */
             max-width: 600px; /* Max width for larger screens */
             border-radius: 8px;
             position: relative; /* Needed for the close button positioning */
             box-shadow: 0 5px 15px rgba(0,0,0,0.3);
         }

         .close-button {
             color: #aaa;
             position: absolute;
             top: 10px;
             right: 15px;
             font-size: 28px;
             font-weight: bold;
             cursor: pointer;
         }

         .close-button:hover,
         .close-button:focus {
             color: #000;
             text-decoration: none;
         }

         .modal-content h3 {
             margin-top: 0;
             color: var(--primary-dark-green);
             border-bottom: 1px solid var(--medium-gray);
             padding-bottom: 10px;
             margin-bottom: 20px;
         }

         .modal-content label {
             display: block;
             margin-bottom: 8px;
             font-weight: bold;
             color: var(--dark-gray);
         }

         .modal-content input[type="text"],
         .modal-content textarea,
         .modal-content input[type="file"],
         .modal-content input[type="email"], /* Added email type */
         .modal-content input[type="password"] /* Added password type */
          {
             width: 100%;
             padding: 10px;
             margin-bottom: 15px;
             border: 1px solid var(--medium-gray);
             border-radius: 4px;
             font-size: 1rem;
         }

         .modal-content textarea {
             resize: vertical; /* Allow vertical resizing */
         }

         .modal-content button[type="submit"] {
             display: inline-block;
             background-color: var(--primary-dark-green);
             color: var(--white);
             padding: 10px 20px;
             border: none;
             border-radius: 4px;
             cursor: pointer;
             font-size: 1rem;
             transition: background-color 0.3s ease;
         }

         .modal-content button[type="submit"]:hover {
             background-color: #144a3a;
         }


        /* Styles for Dashboard Announcements Display */
        .announcement-item {
            background-color: var(--light-gray);
            border: 1px solid var(--medium-gray);
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 15px;
        }

        .announcement-item:last-child {
            margin-bottom: 0; /* No margin after the last announcement */
        }

        .announcement-item p {
            margin-bottom: 10px;
            white-space: pre-wrap; /* Preserve line breaks from nl2br */
        }

        .announcement-item img {
            max-width: 100%; /* Make image responsive */
            height: auto;
            display: block;
            margin-top: 10px;
            border-radius: 4px;
            border: 1px solid var(--medium-gray);
        }

        .announcement-item small {
            display: block; /* Ensure timestamp is on its own line */
            color: var(--dark-gray);
            font-size: 0.85rem;
            margin-top: 10px;
        }


        /* Responsive adjustments */
        @media (max-width: 768px) {
            .layout-container {
                flex-direction: column;
            }

            .header {
                 height: 50px;
            }

            .header .logo {
                height: 30px;
            }
             .header .site-title {
                 font-size: 1.2rem;
             }
             .header .user-info {
                 font-size: 0.85rem;
             }
             .header .user-info span {
                 margin-right: 10px;
             }
             .header .user-info a {
                 padding: 3px 8px;
             }


            .sidebar {
                width: 100%;
                height: auto;
                position: static;
                padding-top: 0;
                box-shadow: none;
                z-index: auto;
                flex-direction: row; /* Horizontal layout for sidebar items */
                overflow-x: auto; /* Enable horizontal scrolling */
                -webkit-overflow-scrolling: touch; /* Smooth scrolling on iOS */
                justify-content: flex-start; /* Align items to the start */
                border-bottom: 1px solid rgba(255, 255, 255, 0.1); /* Add bottom border */
            }

             .sidebar-logo-area img, .sidebar-social {
                 display: none; /* Hide logo image and social on mobile */
             }

             .sidebar-logo-area { /* Adjust logo area on mobile */
                 padding: 10px 0;
                 border-bottom: none;
                 margin-bottom: 0;
             }
              .sidebar-logo-area h4 {
                  display: none; /* Hide user name on mobile sidebar */
              }


             .sidebar ul {
                 display: flex; /* Horizontal menu */
                 padding: 10px 0;
                 white-space: nowrap; /* Prevent wrapping */
                 flex-grow: 0; /* Don't grow */
             }

             .sidebar ul li {
                 margin-bottom: 0;
                 flex: 0 0 auto; /* Prevent shrinking */
             }

             .sidebar ul li a {
                 padding: 8px 15px; /* Smaller padding for horizontal items */
                 font-size: 0.9rem;
                 flex-direction: column; /* Stack icon and text vertically */
                 text-align: center;
                 justify-content: center;
             }
              .sidebar ul li a i {
                  margin-right: 0; /* Remove margin between icon and text */
                  margin-bottom: 5px; /* Add space below icon */
                  width: auto; /* Auto width */
              }

              .sidebar ul li a:hover {
                 padding-left: 15px; /* No indent on hover for horizontal menu */
             }

             .sidebar ul li a.active {
                 border-left: none; /* No left border */
                 border-bottom: 3px solid var(--secondary-blue); /* Bottom border for active */
                 padding-left: 15px; /* Reset padding */
                 padding-bottom: 5px; /* Add padding for border */
             }

             .role-display-area {
                 justify-content: center; /* Center text and button on mobile */
                 padding: 5px 10px; /* Add some padding */
                 font-size: 0.9rem; /* Slightly larger font size */
             }
             .role-display-area .role-icon {
                 font-size: 1rem; /* Larger icon */
             }


            .main-content {
                padding: 70px 15px 80px 15px; /* Adjust padding for mobile */
            }

             .content-area {
                  min-height: calc(100vh - 70px - 80px - 30px); /* Adjust min-height */
                  padding: 15px;
             }

            .footer {
                width: 100%;
                left: 0;
                 height: 50px;
                 font-size: 0.8rem;
                 padding: 0 15px;
            }

            .dashboard-grid {
                gap: 15px;
            }
             .dashboard-card {
                 padding: 15px;
             }
             .dashboard-card p {
                 font-size: 1.5rem;
             }

             .quick-links-grid {
                 grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
                 gap: 10px;
             }
             .quick-link-btn {
                 padding: 12px;
                 font-size: 0.9rem;
             }

            .graph-placeholder {
                height: 200px; /* Smaller graph placeholder on mobile */
            }

            .notification-item {
                flex-direction: column; /* Stack elements in notification item */
                align-items: flex-start; /* Align items to the start */
            }
             .notification-item i {
                 margin-bottom: 5px;
                 margin-right: 0;
             }
             .notification-item .timestamp {
                 margin-left: 0;
                 margin-top: 5px;
             }

             .modal-content {
                 width: 95%; /* Make modal wider on smaller screens */
                 margin: 20px auto; /* Adjust margin */
                 padding: 15px;
             }


        }
    </style>
</head>
<body>
    <div class="layout-container">

        <!-- Header -->
        <header class="header">
            <div class="site-title">
                <!-- Replace with your actual logo path -->
                <img src="https://i.imgur.com/HACXEK0.png" alt="FM Hardware Logo" class="logo">
                FM Hardware Billing System
            </div>
            <div class="user-info">
                <span>Welcome, <?php echo $user_name; ?>! (<?php echo ucwords($user_role_actual); ?>)</span>
                <a href="logout.php">Logout</a> <!-- Link to a logout script -->
            </div>
        </header>

        <!-- Sidebar -->
        <nav class="sidebar">
    <div class="sidebar-logo-area">
        <img src="https://i.imgur.com/HACXEK0.png" alt="FM Hardware Circle Logo" />
        <h4><?php echo $user_name; ?></h4>
        <div class="role-display-area <?php echo ($user_role_actual === 'admin') ? 'clickable' : ''; ?>"
             id="roleSwitchArea"
             data-actual-role="<?php echo $user_role_actual; ?>"
             data-display-role="<?php echo $user_role_display; ?>"
             title="<?php echo ($user_role_actual === 'admin') ? 'Click to switch view' : ''; ?>">
            <i class="fas fa-user role-icon"></i>
            <?php echo ucwords($user_role_display); ?>
            <?php if ($user_role_actual === 'admin'): ?>
                <i class="fas <?php echo ($user_role_display === 'admin') ? 'fa-toggle-off' : 'fa-toggle-on'; ?> role-switch-btn"></i>
            <?php endif; ?>
        </div>
    </div>

    <ul>
        <li>
            <a href="?page=dashboard" class="<?php echo ($page === 'dashboard') ? 'active' : ''; ?>">
                <i class="fas fa-chart-line"></i> Dashboard
            </a>
        </li>

        <?php if (in_array($user_role_display, ['admin', 'cashier', 'staff', 'owner'])): ?>
            <li>
                <a href="?page=invoices" class="<?php echo ($page === 'invoices') ? 'active' : ''; ?>">
                    <i class="fas fa-file-invoice"></i> Invoice Management
                </a>
            </li>
            <li>
                <a href="?page=payments" class="<?php echo ($page === 'payments') ? 'active' : ''; ?>">
                    <i class="fas fa-credit-card"></i> Payment Processing
                </a>
            </li>
            <li>
                <a href="?page=customers" class="<?php echo ($page === 'customers') ? 'active' : ''; ?>">
                    <i class="fas fa-users"></i> Customer Management
                </a>
            </li>
            <li>
                <a href="?page=products" class="<?php echo ($page === 'products') ? 'active' : ''; ?>">
                    <i class="fas fa-box-open"></i> Product Listing
                </a>
            </li>
            <li>
                <a href="?page=announcements" class="<?php echo ($page === 'announcements') ? 'active' : ''; ?>">
                    <i class="fas fa-bullhorn"></i> Announcement Management
                </a>
            </li>
            <li>
                <a href="?page=reports" class="<?php echo ($page === 'reports') ? 'active' : ''; ?>">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
            </li>
        <?php endif; ?>



        <?php if ($user_role_display === 'admin'): ?>
            <li>
                <a href="?page=users" class="<?php echo ($page === 'users') ? 'active' : ''; ?>">
                    <i class="fas fa-user-cog"></i> User Management
                </a>
            </li>
            <li>
                <a href="?page=settings" class="<?php echo ($page === 'settings') ? 'active' : ''; ?>">
                    <i class="fas fa-cogs"></i> Settings
                </a>
            </li>
        <?php endif; ?>

        <?php if ($user_role_display === 'customer'): ?>
            
            <li>
                <a href="?page=my_orders" class="<?php echo ($page === 'orders') ? 'active' : ''; ?>">
                    <i class="fas fa-history"></i> My Orders
                </a>
            </li>
        <?php endif; ?>

    </ul>
    

            <!-- Social Links -->
            <div class="sidebar-social">
                <a href="https://facebook.com/FMHardware" target="_blank" title="Follow us on Facebook"><i class="fab fa-facebook-f"></i></a>
                <a href="https://twitter.com/yourhandle" target="_blank" title="Follow us on X (Twitter)"><i class="fab fa-twitter"></i></a>
                <a href="https://instagram.com/yourhandle" target="_blank" title="Follow us on Instagram"><i class="fab fa-instagram"></i></a>
                <a href="https://linkedin.com/company/yourcompany" target="_blank" title="Find us on LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                <a href="mailto:info@fmhardware.com" title="Email us"><i class="fas fa-envelope"></i></a>
            </div>
        </nav>

        <!-- Main Content Area -->

        
        <main class="main-content">
    <div class="content-area">
        <?php if (isset($db_error)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($db_error); ?></div>
        <?php endif; ?>

        <?php if (isset($_SESSION['temp_message'])): ?>
            <div class="alert alert-<?php echo htmlspecialchars($_SESSION['temp_message']['type']); ?>">
                <?php echo htmlspecialchars($_SESSION['temp_message']['text']); ?>
            </div>
            <?php unset($_SESSION['temp_message']); ?>
        <?php endif; ?>

        <?php
        if ($is_allowed && isset($content_file_to_include)) {
            if ($page !== 'order') {
                if (file_exists($content_file_to_include)) {
                    include $content_file_to_include;
                } else {
                    echo '<h2>Error</h2>';
                    echo '<p class="placeholder-content">Content file missing.</p>';
                }
            } elseif ($page === 'order') {
                // Redirect to order.php
                header('Location: order.php');
                exit();
            }
        }
        ?>
    </div>
</main>

<footer class="footer">
    <p>© <?php echo date('Y'); ?> FM Hardware & Construction Supplies. All rights reserved.</p>
</footer>


    </div> <!-- Close layout-container -->

    <!-- Role Switch Modal -->
    <div id="switchRoleModal" class="modal">
      <div class="modal-content">
        <span class="close-button" onclick="closeModal('switchRoleModal')">×</span>
        <h3>Switch to User View</h3>
        <p>Please confirm your Admin credentials to switch to User view.</p>
        <form id="switchRoleForm">
          <div class="form-group">
            <label for="admin_email">Admin Email:</label>
            <input type="email" id="admin_email" name="admin_email" required>
          </div>
          <div class="form-group">
            <label for="admin_password">Admin Password:</label>
            <input type="password" id="admin_password" name="admin_password" required>
          </div>
          <button type="submit">Switch View</button>
           <p id="switchRoleError" style="color: var(--accent-red); margin-top: 10px;"></p>
        </form>
      </div>
    </div>


    <script>
        // Basic script to highlight the active link in the sidebar
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            // Get the 'page' parameter from the URL, default to 'dashboard' if not present
            const currentPage = urlParams.get('page') || 'dashboard';

            const sidebarLinks = document.querySelectorAll('.sidebar ul li a');

            sidebarLinks.forEach(link => {
                 const linkHref = link.getAttribute('href');
                 if (linkHref) {
                     // Handle links pointing to other PHP files (like order.php)
                     // Check if the link's href is a standalone file name
                     const linkFileName = linkHref.split('/').pop().split('?')[0]; // Get just the filename

                     let linkPageIdentifier;
                     if (linkFileName === 'order.php') {
                         linkPageIdentifier = 'order'; // Use a custom identifier for order.php
                     } else {
                         // For links pointing to homepage.php?page=X
                         const linkUrl = new URL(linkHref, window.location.origin + window.location.pathname);
                         const linkUrlParams = new URLSearchParams(linkUrl.search);
                         linkPageIdentifier = linkUrlParams.get('page') || 'dashboard'; // Get the 'page' parameter
                     }

                     // Check if the link's identifier matches the current page identifier
                     // Need to also check if the current URL is specifically order.php
                     const currentUrlFileName = window.location.pathname.split('/').pop();
                     const currentPageIdentifier = (currentUrlFileName === 'order.php') ? 'order' : currentPage;


                     if (linkPageIdentifier === currentPageIdentifier) {
                         // Remove active class from any previously active link
                         const activeLink = document.querySelector('.sidebar ul li a.active');
                         if (activeLink) {
                             activeLink.classList.remove('active');
                         }
                         // Add the active class to the current link
                         link.classList.add('active');
                     }
                 }
            });

            // --- Role Switching Logic ---
            const roleSwitchArea = document.getElementById('roleSwitchArea'); // Get the clickable div
            const switchRoleForm = document.getElementById('switchRoleForm');
            const switchRoleError = document.getElementById('switchRoleError');

            // Add click listener to the role display area if it's clickable
            if (roleSwitchArea && roleSwitchArea.classList.contains('clickable')) {
                roleSwitchArea.addEventListener('click', function() {
                    const actualRole = this.dataset.actualRole; // Get actual role from data attribute
                    const displayRole = this.dataset.displayRole; // Get display role from data attribute

                    if (actualRole === 'admin') {
                        if (displayRole === 'admin') {
                            // Admin in Admin View -> Open modal to switch to User view
                            openModal('switchRoleModal');
                        } else {
                            // Admin in User View -> Switch back to Admin view directly
                            switchRole('admin');
                        }
                    }
                    // Regular users are not clickable, so no action needed here
                });
            }


            if (switchRoleForm) {
                switchRoleForm.addEventListener('submit', function(event) {
                    event.preventDefault(); // Prevent default form submission

                    const emailInput = document.getElementById('admin_email');
                    const passwordInput = document.getElementById('admin_password');

                    const email = emailInput.value.trim();
                    const password = passwordInput.value.trim();

                    // **SECURITY WARNING:** Hardcoding credentials in client-side JS is NOT secure.
                    // This is for demonstration based on your request.
                    // In a real application, send these credentials to a server-side script
                    // for validation against your database.
                    const correctAdminEmail = 'fmhardware@admin.com'; // Use your actual admin email
                    const correctAdminPassword = '@fmadmin1234'; // Use your actual admin password

                    if (email === correctAdminEmail && password === correctAdminPassword) {
                        // Credentials match, switch to 'user' view
                        switchRole('customer'); // Call the function to switch role to customer!
                        // The switchRole function reloads the page on success, so no need to close modal here
                    } else {
                        // Credentials do not match, show error
                        switchRoleError.textContent = 'Invalid Admin credentials.';
                    }
                });
            }

        }); // End DOMContentLoaded

         // Basic Modal JavaScript (Needed for the announcement management page and role switch)
         function openModal(modalId) {
           const modal = document.getElementById(modalId);
           if (modal) {
               modal.style.display = "block";
                // Clear any previous error messages when opening
               if (modalId === 'switchRoleModal') {
                   document.getElementById('switchRoleError').textContent = '';
                   document.getElementById('switchRoleForm').reset(); // Reset form on open
               }
           }
         }

         function closeModal(modalId) {
           const modal = document.getElementById(modalId);
            if (modal) {
               modal.style.display = "none";
               // Optional: Reset the form inside the modal when closing
               const form = modal.querySelector('form');
               if (form) {
                  form.reset();
               }
               // Clear any error messages when closing
               if (modalId === 'switchRoleModal') {
                   document.getElementById('switchRoleError').textContent = '';
               }
            }
         }

         // Close the modal if the user clicks outside of it
         window.onclick = function(event) {
           var modals = document.querySelectorAll('.modal'); // Get all elements with class 'modal'
           modals.forEach(function(modal) {
               // Check if the clicked element is the modal itself (not a child)
               if (event.target === modal) {
                 closeModal(modal.id); // Close the modal using its ID
               }
           });
         }

         // Close modal using the close button (element with class 'close-button' inside a modal)
         document.querySelectorAll('.modal .close-button').forEach(button => {
             button.onclick = function() {
                 const modal = this.closest('.modal'); // Find the parent modal element
                 if (modal) {
                     closeModal(modal.id); // Close the modal using its ID
                 }
             }
         });

         // --- Function to handle role switching ---
         // This function will make an AJAX call to a backend script
         function switchRole(targetRole) {
             // Use Fetch API for a modern AJAX request
             fetch('switch_role.php', {
                 method: 'POST',
                 headers: {
                     'Content-Type': 'application/x-www-form-urlencoded',
                 },
                 body: 'role=' + encodeURIComponent(targetRole)
             })
             .then(response => response.json()) // Assume the server responds with JSON
             .then(data => {
                 if (data.success) {
                     // Role switched successfully, reload the page to apply changes
                     window.location.reload();
                 } else {
                     // Handle error (e.g., show a message)
                     console.error('Role switch failed:', data.message);
                     // If it's the modal submission that failed, show the error in the modal
                     if (document.getElementById('switchRoleModal').style.display === 'block') {
                         document.getElementById('switchRoleError').textContent = 'Error: ' + data.message;
                     } else {
                         // Otherwise, use a simple alert
                         alert('Error switching role: ' + data.message);
                     }
                 }
             })
             .catch((error) => {
                 console.error('Error during role switch fetch:', error);
                 // If it's the modal submission that failed, show the error in the modal
                 if (document.getElementById('switchRoleModal').style.display === 'block') {
                      document.getElementById('switchRoleError').textContent = 'An error occurred while trying to switch roles.';
                 } else {
                      alert('An error occurred while trying to switch roles.'); // Generic error
                 }
             });
         }


         // Note: Any page-specific JavaScript (like the AJAX calls in manage_announcements_content.php)
         // should ideally be in separate <script> blocks within their respective content files,
         // or in separate .js files included conditionally. When `homepage.php` includes
         // `manage_announcements_content.php`, the <script> block within it will be executed.

    </script>


</body>
</html>