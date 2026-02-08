<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Connection
$host = 'localhost';
$dbname = 'Fm_hardware_billing';
$username = 'root';
$password = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Initialize user session if not set (for demo purposes)
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
    $_SESSION['user_role'] = 'admin'; // Change to 'user' for non-admin view
}

// --- Fetching Real-Time Data ---
$dashboard_data = [
    'total_sales_today' => 0,
    'pending_transactions' => 0,
    'new_customers_week' => 0,
    'low_stock_count' => 0,
    'total_products' => 0,
    'total_active_users' => 0,
    'recent_notifications' => [],
    'active_announcements' => [],
    'sales_data' => [],
    'top_products' => [],
    'recent_invoices' => []
];


try {
    // Start transaction for consistent data
    $conn->beginTransaction();

    // 1. Fetch Total Sales Today
    $stmt = $conn->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE DATE(invoice_date) = CURDATE() AND status = 'paid'");
    $stmt->execute();
    $dashboard_data['total_sales_today'] = (float)$stmt->fetchColumn();

    // 2. Fetch Pending Transactions
    $stmt = $conn->prepare("SELECT COUNT(*) FROM invoices WHERE status = 'pending'");
    $stmt->execute();
    $dashboard_data['pending_transactions'] = (int)$stmt->fetchColumn();

    // 3. Fetch New Customers This Week
    $stmt = $conn->prepare("SELECT COUNT(*) FROM customers WHERE registration_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
    $stmt->execute();
    $dashboard_data['new_customers_week'] = (int)$stmt->fetchColumn();

    // 4. Fetch Low Stock Items (admin only)
    if ($_SESSION['user_role'] === 'admin') {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM products WHERE stock <= low_stock_threshold AND is_active = 1");
        $stmt->execute();
        $dashboard_data['low_stock_count'] = (int)$stmt->fetchColumn();
    }

    // 5. Fetch Total Active Products
    $stmt = $conn->prepare("SELECT COUNT(*) FROM products WHERE is_active = 1");
    $stmt->execute();
    $dashboard_data['total_products'] = (int)$stmt->fetchColumn();

    // 6. Fetch Total Active Users (admin only)
    if ($_SESSION['user_role'] === 'admin') {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE is_active = 1");
        $stmt->execute();
        $dashboard_data['total_active_users'] = (int)$stmt->fetchColumn();
    }

    // 7. Fetch Sales Data for Charts (Last 7 days)
    $stmt = $conn->prepare("SELECT DATE(invoice_date) as day, SUM(total_amount) as total 
                          FROM invoices 
                          WHERE invoice_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                          AND status = 'paid'
                          GROUP BY DATE(invoice_date) 
                          ORDER BY day ASC");
    $stmt->execute();
    $dashboard_data['sales_data'] = $stmt->fetchAll();

    // 8. Fetch Top Selling Products
    $stmt = $conn->prepare("SELECT p.product_name, SUM(ii.quantity) as total_sold 
                          FROM invoice_items ii
                          JOIN products p ON ii.product_id = p.id
                          JOIN invoices i ON ii.invoice_id = i.id
                          WHERE i.invoice_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                          AND i.status = 'paid'
                          GROUP BY p.product_name
                          ORDER BY total_sold DESC
                          LIMIT 5");
    $stmt->execute();
    $dashboard_data['top_products'] = $stmt->fetchAll();

    // 9. Fetch Recent Notifications
    $stmt = $conn->prepare("SELECT message, type, created_at FROM notifications 
                          WHERE user_id = :user_id OR is_global = 1
                          ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([':user_id' => $_SESSION['user_id']]);
    $dashboard_data['recent_notifications'] = $stmt->fetchAll();

    // 10. Fetch Active Announcements
    // Replace this in your dashboard_content.php:
$stmt = $conn->prepare("SELECT content, image_filename FROM annou_cement_s 
WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1");

// With this improved version:
try {
$stmt = $conn->prepare("SELECT content, image_filename FROM annou_cement_s 
    WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1");
$stmt->execute();

if ($stmt->rowCount() > 0) {
$active_announcement = $stmt->fetch();
$dashboard_data['active_announcements'][] = [
'content' => $active_announcement['content'],
'image' => $active_announcement['image_filename'] ?? null
];
} else {
$dashboard_data['active_announcements'][] = [
'content' => "No current announcements",
'image' => null
];
}
} catch (PDOException $e) {
error_log("Announcement fetch error: " . $e->getMessage());
$dashboard_data['active_announcements'][] = [
'content' => "Announcements currently unavailable",
'image' => null
];
}

    // 11. Fetch Recent Invoices
    $stmt = $conn->prepare("SELECT i.id, i.invoice_number, i.total_amount, i.status, 
                           c.name as customer_name, i.created_at
                           FROM invoices i
                           LEFT JOIN customers c ON i.customer_id = c.id
                           ORDER BY i.created_at DESC LIMIT 5");
    $stmt->execute();
    $dashboard_data['recent_invoices'] = $stmt->fetchAll();

    $conn->commit();

} catch(PDOException $e) {
    $conn->rollBack();
    error_log("Dashboard data fetch error: " . $e->getMessage());
    // Set all data to safe default values
    $dashboard_data = [
        'total_sales_today' => 0,
        'pending_transactions' => 0,
        'new_customers_week' => 0,
        'low_stock_count' => 0,
        'total_products' => 0,
        'total_active_users' => 0,
        'recent_notifications' => [['message' => 'System temporarily unavailable', 'type' => 'error', 'created_at' => date('Y-m-d H:i:s')]],
        'active_announcements' => [['content' => "System temporarily unavailable", 'image' => null]],
        'sales_data' => [],
        'top_products' => [],
        'recent_invoices' => []
    ];
}

// Helper functions
function formatNotificationTime($timestamp) {
    if (!strtotime($timestamp)) return 'Invalid Date';
    
    $datetime = new DateTime($timestamp);
    $now = new DateTime();
    $interval = $now->diff($datetime);

    if ($interval->y > 0) return $interval->y . 'y ago';
    if ($interval->m > 0) return $interval->m . 'm ago';
    if ($interval->d > 0) return $interval->d . 'd ago';
    if ($interval->h > 0) return $interval->h . 'h ago';
    if ($interval->i > 0) return $interval->i . 'm ago';
    if ($interval->s > 0) return $interval->s . 's ago';
    return 'just now';
}

function getNotificationIcon($type) {
    switch ($type) {
        case 'success': return 'fas fa-check-circle text-success';
        case 'warning': return 'fas fa-exclamation-triangle text-warning';
        case 'error': return 'fas fa-times-circle text-danger';
        case 'info':
        default: return 'fas fa-info-circle text-info';
    }
}

function formatCurrency($amount) {
    if (!is_numeric($amount)) {
        return '₱ 0.00';
    }
    return '₱ ' . number_format((float)$amount, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing System Dashboard</title>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
    <style>
        :root {
  --primary-color: #2c3e50;
  --secondary-color: #3498db;
  --accent-color: #e74c3c;
  --success-color: #27ae60;
  --warning-color: #f39c12;
  --info-color: #2980b9;
  --light-color: #ecf0f1;
  --dark-color: #2c3e50;
  --white: #ffffff;
  --gray: #95a5a6;
  --animation-duration: 0.4s;
  --animation-easing: cubic-bezier(0.25, 0.1, 0.25, 1);
}

/* Base Styles with Animations */
body {
  font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
  background-color: #f8f9fa;
  color: var(--dark-color);
  line-height: 1.6;
  animation: fadeIn var(--animation-duration) var(--animation-easing);
}

@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}

/* Dashboard Header with Animation */
.dashboard-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 2rem;
  animation: slideDown 0.6s var(--animation-easing);
}

@keyframes slideDown {
  from { transform: translateY(-30px); opacity: 0; }
  to { transform: translateY(0); opacity: 1; }
}

.dashboard-header h2 {
  color: var(--primary-color);
  font-size: 2rem;
  font-weight: 700;
  margin: 0;
  text-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.datetime-box {
  background: var(--white);
  padding: 1rem 1.5rem;
  border-radius: 10px;
  box-shadow: 0 4px 6px rgba(0,0,0,0.05);
  display: flex;
  gap: 1.5rem;
  align-items: center;
  border-left: 5px solid var(--primary-color);
  transition: transform 0.3s, box-shadow 0.3s;
}

.datetime-box:hover {
  transform: translateY(-3px);
  box-shadow: 0 6px 12px rgba(0,0,0,0.1);
}

.datetime-box p {
  margin: 0;
  display: flex;
  align-items: center;
  font-size: 1rem;
  color: var(--dark-color);
}

.datetime-box i {
  margin-right: 0.5rem;
  color: var(--primary-color);
  font-size: 1.1rem;
}

/* Search and Actions Bar with Animation */
.search-actions-bar {
  display: flex;
  justify-content: space-between;
  margin-bottom: 2rem;
  animation: fadeInUp 0.6s var(--animation-easing) 0.2s both;
}

@keyframes fadeInUp {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.search-box {
  flex: 1;
  max-width: 500px;
  display: flex;
  position: relative;
}

.search-box input {
  flex: 1;
  padding: 0.75rem 1rem;
  border: 2px solid var(--light-color);
  border-radius: 8px 0 0 8px;
  font-size: 1rem;
  transition: all 0.3s;
}

.search-box input:focus {
  border-color: var(--secondary-color);
  outline: none;
  box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
}

.search-box button {
  padding: 0 1.5rem;
  background: var(--secondary-color);
  color: white;
  border: none;
  border-radius: 0 8px 8px 0;
  cursor: pointer;
  transition: all 0.3s;
}

.search-box button:hover {
  background: #2980b9;
}

.quick-actions {
  display: flex;
  gap: 0.75rem;
}

.quick-actions .btn {
  padding: 0.75rem 1.5rem;
  border-radius: 8px;
  font-weight: 600;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  transition: all 0.3s;
}

.quick-actions .btn i {
  font-size: 1rem;
}

/* Dashboard Grid with Staggered Animations */
.dashboard-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 1.5rem;
  margin-bottom: 2rem;
}

.dashboard-card {
  background: var(--white);
  padding: 1.5rem;
  border-radius: 12px;
  box-shadow: 0 4px 6px rgba(0,0,0,0.05);
  transition: all 0.3s;
  animation: fadeInUp 0.6s var(--animation-easing) both;
}

/* Stagger animations for each card */
.dashboard-card:nth-child(1) { animation-delay: 0.2s; }
.dashboard-card:nth-child(2) { animation-delay: 0.3s; }
.dashboard-card:nth-child(3) { animation-delay: 0.4s; }
.dashboard-card:nth-child(4) { animation-delay: 0.5s; }
.dashboard-card:nth-child(5) { animation-delay: 0.6s; }
.dashboard-card:nth-child(6) { animation-delay: 0.7s; }

.dashboard-card:hover {
  transform: translateY(-5px);
  box-shadow: 0 10px 20px rgba(0,0,0,0.1);
}

/* Card Border Colors */
.dashboard-card.sales { border-top: 4px solid var(--success-color); }
.dashboard-card.pending { border-top: 4px solid var(--warning-color); }
.dashboard-card.customers { border-top: 4px solid var(--info-color); }
.dashboard-card.warning { border-top: 4px solid var(--accent-color); }
.dashboard-card.info { border-top: 4px solid var(--secondary-color); }
.dashboard-card.users { border-top: 4px solid #9b59b6; }

.metric-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}

.metric-header h3 {
  margin: 0;
  font-size: 1.1rem;
  color: var(--gray);
  font-weight: 600;
}

.metric-header i {
  font-size: 1.75rem;
  opacity: 0.2;
  transition: opacity 0.3s;
}

.dashboard-card:hover .metric-header i {
  opacity: 0.4;
}

.metric-value {
  font-size: 2.25rem;
  font-weight: 700;
  margin-bottom: 0.5rem;
  color: var(--dark-color);
}

.metric-footer {
  font-size: 0.85rem;
  color: var(--gray);
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.metric-footer a {
  color: var(--primary-color);
  text-decoration: none;
  font-weight: 600;
  transition: color 0.3s;
}

.metric-footer a:hover {
  color: var(--secondary-color);
  text-decoration: underline;
}

.trend {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  font-weight: 600;
}

.trend.up { color: var(--success-color); }
.trend.down { color: var(--accent-color); }

/* Announcement Box with Animation */
.announcement-display-container {
  margin: 2rem 0;
  animation: fadeIn 0.8s var(--animation-easing) 0.4s both;
}

.announcement-display-container .card {
  border: none;
  overflow: hidden;
  transition: transform 0.3s, box-shadow 0.3s;
}

.announcement-display-container .card:hover {
  transform: translateY(-3px);
  box-shadow: 0 10px 25px rgba(0,0,0,0.1) !important;
}

.announcement-display-container h2 {
  position: relative;
  padding-bottom: 0.5rem;
}

.announcement-display-container h2::after {
  content: '';
  position: absolute;
  bottom: 0;
  left: 0;
  width: 50px;
  height: 3px;
  background: var(--primary-color);
}

/* Charts Container */
.charts-container {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
  gap: 1.5rem;
  margin-bottom: 2rem;
}

.chart-card {
  background: var(--white);
  padding: 1.5rem;
  border-radius: 12px;
  box-shadow: 0 4px 6px rgba(0,0,0,0.05);
  animation: fadeIn 0.8s var(--animation-easing) 0.6s both;
}

.chart-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.5rem;
}

.chart-header h3 {
  margin: 0;
  font-size: 1.25rem;
  color: var(--dark-color);
  font-weight: 600;
}

.chart-actions select {
  padding: 0.5rem 1rem;
  border-radius: 6px;
  border: 2px solid var(--light-color);
  font-size: 0.9rem;
  transition: all 0.3s;
}

.chart-actions select:focus {
  border-color: var(--secondary-color);
  outline: none;
  box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
}

.chart-wrapper {
  position: relative;
  height: 300px;
}

/* Activity Container */
.activity-container {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
  gap: 1.5rem;
  margin-bottom: 2rem;
}

.activity-card {
  background: var(--white);
  padding: 1.5rem;
  border-radius: 12px;
  box-shadow: 0 4px 6px rgba(0,0,0,0.05);
  animation: fadeIn 0.8s var(--animation-easing) 0.8s both;
}

.activity-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.5rem;
  padding-bottom: 1rem;
  border-bottom: 1px solid var(--light-color);
}

.activity-header h3 {
  margin: 0;
  font-size: 1.25rem;
  color: var(--dark-color);
  font-weight: 600;
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.view-all {
  font-size: 0.9rem;
  color: var(--primary-color);
  text-decoration: none;
  font-weight: 600;
  transition: color 0.3s;
}

.view-all:hover {
  color: var(--secondary-color);
  text-decoration: underline;
}

/* Notifications List with Hover Effects */
.notifications-list {
  list-style: none;
  padding: 0;
  margin: 0;
}

.notification-item {
  padding: 1rem;
  margin-bottom: 0.75rem;
  border-radius: 8px;
  background: var(--light-color);
  display: flex;
  align-items: center;
  gap: 1rem;
  transition: all 0.3s;
  cursor: pointer;
}

.notification-item:hover {
  transform: translateX(5px);
  box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.notification-item i {
  font-size: 1.25rem;
  flex-shrink: 0;
}

.notification-item span {
  flex: 1;
  font-size: 0.95rem;
  line-height: 1.5;
}

.notification-item .timestamp {
  font-size: 0.8rem;
  color: var(--gray);
  white-space: nowrap;
}

/* Status Colors */
.notification-item.success { border-left: 4px solid var(--success-color); }
.notification-item.warning { border-left: 4px solid var(--warning-color); }
.notification-item.error { border-left: 4px solid var(--accent-color); }
.notification-item.info { border-left: 4px solid var(--secondary-color); }

/* Recent Invoices */
.recent-invoices {
  min-height: 200px;
  position: relative;
}

.loading-invoices {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  color: var(--gray);
}

.invoice-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 1rem 0;
  border-bottom: 1px solid var(--light-color);
  transition: all 0.3s;
}

.invoice-item:hover {
  background: rgba(0,0,0,0.02);
}

.invoice-item:last-child {
  border-bottom: none;
}

.invoice-info {
  display: flex;
  flex-direction: column;
}

.invoice-number {
  font-weight: 600;
  color: var(--primary-color);
  text-decoration: none;
  transition: color 0.3s;
}

.invoice-number:hover {
  color: var(--secondary-color);
  text-decoration: underline;
}

.invoice-customer {
  font-size: 0.9rem;
  color: var(--gray);
}

.invoice-amount {
  font-weight: 600;
  color: var(--dark-color);
}

.invoice-status {
  padding: 0.25rem 0.75rem;
  border-radius: 20px;
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.status-paid {
  background-color: rgba(39, 174, 96, 0.1);
  color: var(--success-color);
}
.status-pending {
  background-color: rgba(243, 156, 18, 0.1);
  color: var(--warning-color);
}
.status-overdue {
  background-color: rgba(231, 76, 60, 0.1);
  color: var(--accent-color);
}

/* Modal Enhancements */
.modal {
  display: none;
  position: fixed;
  z-index: 1050;
  left: 0;
  top: 0;
  width: 100%;
  height: 100%;
  background-color: rgba(0,0,0,0.5);
  overflow: auto;
  animation: fadeIn var(--animation-duration) var(--animation-easing);
}

.modal-content {
  background-color: var(--white);
  margin: 5% auto;
  padding: 2rem;
  border-radius: 12px;
  box-shadow: 0 10px 30px rgba(0,0,0,0.2);
  width: 100%;
  max-width: 700px;
  position: relative;
  animation: slideUp 0.5s var(--animation-easing);
}

@keyframes slideUp {
  from { transform: translateY(50px); opacity: 0; }
  to { transform: translateY(0); opacity: 1; }
}

.close-button {
  position: absolute;
  top: 1rem;
  right: 1.5rem;
  font-size: 1.75rem;
  color: var(--gray);
  cursor: pointer;
  transition: color 0.3s, transform 0.3s;
}

.close-button:hover {
  color: var(--accent-color);
  transform: rotate(90deg);
}

.modal h3 {
  margin-top: 0;
  margin-bottom: 1.5rem;
  color: var(--primary-color);
  font-size: 1.5rem;
  font-weight: 700;
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.form-group {
  margin-bottom: 1.5rem;
}

.form-group label {
  display: block;
  margin-bottom: 0.5rem;
  font-weight: 600;
  color: var(--dark-color);
}

.form-group input[type="text"],
.form-group input[type="file"],
.form-group textarea,
.form-group select {
  width: 100%;
  padding: 0.75rem 1rem;
  border: 2px solid var(--light-color);
  border-radius: 8px;
  font-size: 1rem;
  transition: all 0.3s;
}

.form-group input[type="text"]:focus,
.form-group textarea:focus,
.form-group select:focus {
  border-color: var(--secondary-color);
  outline: none;
  box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
}

.form-group textarea {
  min-height: 150px;
  resize: vertical;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 1rem;
  margin-top: 2rem;
}

/* Responsive Styles */
@media (max-width: 1200px) {
  .charts-container,
  .activity-container {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 768px) {
  .dashboard-header {
    flex-direction: column;
    align-items: flex-start;
    gap: 1rem;
  }
  
  .search-actions-bar {
    flex-direction: column;
    gap: 1rem;
  }
  
  .search-box {
    width: 100%;
    max-width: 100%;
  }
  
  .quick-actions {
    width: 100%;
    justify-content: flex-start;
  }
  
  .dashboard-grid {
    grid-template-columns: 1fr;
  }
  
  .modal-content {
    margin: 1rem auto;
    padding: 1.5rem;
    width: 90%;
  }
}

@media (max-width: 576px) {
  .datetime-box {
    flex-direction: column;
    gap: 0.5rem;
    align-items: flex-start;
    width: 100%;
  }
  
  .chart-header,
  .activity-header {
    flex-direction: column;
    align-items: flex-start;
    gap: 1rem;
  }
  
  .chart-actions,
  .view-all {
    width: 100%;
  }
  
  .chart-actions select {
    width: 100%;
  }
  
  .invoice-item {
    flex-direction: column;
    align-items: flex-start;
    gap: 0.5rem;
  }
  
  .invoice-actions {
    align-self: flex-end;
  }
}

/* Special Animations */
@keyframes pulse {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.05); }
}

@keyframes float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-10px); }
}

@keyframes spin {
  to { transform: rotate(360deg); }
}

/* Loading Spinner */
.spinner {
  width: 40px;
  height: 40px;
  border: 4px solid rgba(0,0,0,0.1);
  border-radius: 50%;
  border-top-color: var(--secondary-color);
  animation: spin 1s linear infinite;
  margin: 0 auto;
}

/* Button Animations */
.btn {
  transition: all 0.3s;
  position: relative;
  overflow: hidden;
}

.btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.btn:active {
  transform: translateY(0);
}

.btn i {
  transition: transform 0.3s;
}

.btn:hover i {
  transform: translateX(3px);
}

/* Ripple Effect */
.btn::after {
  content: '';
  position: absolute;
  top: 50%;
  left: 50%;
  width: 5px;
  height: 5px;
  background: rgba(255,255,255,0.5);
  opacity: 0;
  border-radius: 100%;
  transform: scale(1, 1) translate(-50%);
  transform-origin: 50% 50%;
}

.btn:focus:not(:active)::after {
  animation: ripple 1s ease-out;
}

@keyframes ripple {
  0% {
    transform: scale(0, 0);
    opacity: 0.5;
  }
  100% {
    transform: scale(20, 20);
    opacity: 0;
  }
}

/* Tooltip Styles */
[data-tooltip] {
  position: relative;
}

[data-tooltip]::before {
  content: attr(data-tooltip);
  position: absolute;
  bottom: 100%;
  left: 50%;
  transform: translateX(-50%);
  background: var(--dark-color);
  color: white;
  padding: 0.5rem 1rem;
  border-radius: 6px;
  font-size: 0.8rem;
  white-space: nowrap;
  opacity: 0;
  visibility: hidden;
  transition: all 0.3s;
  z-index: 10;
}

[data-tooltip]::after {
  content: '';
  position: absolute;
  bottom: 100%;
  left: 50%;
  transform: translateX(-50%) translateY(5px);
  border-width: 6px;
  border-style: solid;
  border-color: var(--dark-color) transparent transparent transparent;
  opacity: 0;
  visibility: hidden;
  transition: all 0.3s;
  z-index: 10;
}

[data-tooltip]:hover::before,
[data-tooltip]:hover::after {
  opacity: 1;
  visibility: visible;
  transform: translateX(-50%) translateY(-5px);
}

[data-tooltip]:hover::after {
  transform: translateX(-50%) translateY(0);
}

/* Poster Display Container */
.poster-display-container {
  margin: 2rem 0;
  padding: 1.5rem;
  background: var(--white);
  border-radius: 12px;
  box-shadow: 0 4px 6px rgba(0,0,0,0.05);
  animation: fadeIn 0.8s var(--animation-easing);
}

.poster-display-container h3 {
  color: var(--primary-color);
  margin-bottom: 1.5rem;
  font-size: 1.5rem;
  font-weight: 600;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.poster-slots {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
  gap: 1.5rem;
}

.poster-slot {
  position: relative;
  min-height: 250px;
  border-radius: 10px;
  overflow: hidden;
  box-shadow: 0 4px 8px rgba(0,0,0,0.1);
  transition: all 0.3s;
}

.poster-slot:hover {
  transform: translateY(-5px);
  box-shadow: 0 10px 20px rgba(0,0,0,0.15);
}

.poster-image {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform 0.5s;
  cursor: pointer;
}

.poster-image:hover {
  transform: scale(1.05);
}

.delete-btn, .edit-btn {
  position: absolute;
  top: 10px;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  z-index: 2;
  font-size: 14px;
  transition: all 0.3s;
  border: none;
}

.delete-btn {
  right: 10px;
  background: var(--accent-color);
  color: white;
}

.edit-btn {
  right: 50px;
  background: var(--secondary-color);
  color: white;
}

.delete-btn:hover, .edit-btn:hover {
  transform: scale(1.1);
}

.upload-form {
  position: absolute;
  bottom: 0;
  left: 0;
  right: 0;
  background: rgba(0,0,0,0.7);
  padding: 1rem;
  transform: translateY(100%);
  transition: transform 0.3s;
}

.poster-slot:hover .upload-form {
  transform: translateY(0);
}

.file-upload-btn {
  display: inline-block;
  padding: 0.5rem 1rem;
  background: var(--secondary-color);
  color: white;
  border-radius: 6px;
  cursor: pointer;
  text-align: center;
  font-size: 0.9rem;
  transition: all 0.3s;
}

.file-upload-btn:hover {
  background: #2980b9;
}

.add-slot {
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--light-color);
  border: 2px dashed var(--gray);
  cursor: pointer;
  transition: all 0.3s;
}

.add-slot:hover {
  background: rgba(52, 152, 219, 0.1);
  border-color: var(--secondary-color);
}

.add-image-symbol {
  font-size: 2rem;
  color: var(--gray);
  transition: all 0.3s;
}

.add-slot:hover .add-image-symbol {
  color: var(--secondary-color);
  transform: scale(1.2);
}

.image-preview-modal {
  position: fixed;
  z-index: 9999;
  left: 0;
  top: 0;
  width: 100%;
  height: 100%;
  background-color: rgba(0,0,0,0.9);
  display: flex;
  justify-content: center;
  align-items: center;
  opacity: 0;
  visibility: hidden;
  transition: all 0.3s;
}

.image-preview-modal.active {
  opacity: 1;
  visibility: visible;
}

.close-preview {
  position: absolute;
  top: 30px;
  right: 30px;
  color: white;
  font-size: 2.5rem;
  cursor: pointer;
  transition: all 0.3s;
}

.close-preview:hover {
  color: var(--accent-color);
  transform: rotate(90deg);
}

#modalImage {
  max-width: 90%;
  max-height: 90%;
  object-fit: contain;
  animation: zoomIn 0.5s var(--animation-easing);
}

@keyframes zoomIn {
  from { transform: scale(0.8); opacity: 0; }
  to { transform: scale(1); opacity: 1; }
}

    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="dashboard-header">
            <h2>Billing System Dashboard</h2>
            <div class="datetime-box dashboard-card">
                <p><i class="fas fa-calendar-alt"></i> Date: <span id="current-date"></span></p>
                <p><i class="fas fa-clock"></i> Time: <span id="current-time"></span></p>
            </div>
        </div>

        <!-- Search and Quick Actions Bar -->
        <div class="search-actions-bar">
            <div class="search-box">
                <input type="text" id="dashboardSearch" placeholder="Search invoices, customers...">
                <button id="searchBtn" class="btn btn-primary"><i class="fas fa-search"></i></button>
            </div>
            <div class="quick-actions">
                <button id="refreshDashboard" class="btn btn-secondary">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
                <?php if ($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'user'): ?>
                    <a href="?page=invoices&action=create" class="btn btn-success">
                        <i class="fas fa-plus-circle"></i> New Invoice
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php
// If not already included, include your database connection here
// include 'path/to/your/db_connection.php';
?>
<!-- System Announcement Container -->
<div class="announcement-display-container my-4">
  <div class="card shadow-lg border-0 rounded-lg bg-white mx-auto" style="max-width: 900px;">
    <!-- Header with icon and title -->
    <div class="d-flex align-items-center mb-4 px-4 pt-4">
      <i class="fas fa-bullhorn fa-3x text-primary mr-4"></i>
      <h2 class="mb-0 font-weight-bold text-dark" style="font-size: 2rem;">System Announcement</h2>
    </div>
    
    <?php
    // Fetch latest active announcement
    try {
      $stmt = $conn->prepare("SELECT * FROM annou_cement_s WHERE is_active=1 ORDER BY created_at DESC LIMIT 1");
      $stmt->execute();
      $latest = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
      $latest = false;
    }
    if ($latest):
        // Prepare date and status info
        $createdDate = date("F j, Y, g:i a", strtotime($latest['created_at']));
        $statusText = ($latest['is_active']) ? "Active" : "Inactive";
        $statusClass = ($latest['is_active']) ? "text-success" : "text-secondary";
    ?>
    <div class="d-flex bg-light rounded-lg mx-4 mb-4 p-4 align-items-center" style="min-height: 200px;">
      <!-- Left: Image -->
      <div class="flex-shrink-0 text-center" style="width:40%;">
        <?php if ($latest['image_filename']): ?>
          <img src="uploads/announcements/<?php echo htmlspecialchars($latest['image_filename']); ?>" class="img-fluid rounded shadow" style="max-width: 400px; max-height: 400px;" />
        <?php else: ?>
          <div class="text-muted" style="font-size: 1.25rem;">No Image</div>
        <?php endif; ?>
      </div>
      
      <!-- Space between image and content -->
      <div style="width: 40px;"></div>
      
      <!-- Right: Content -->
      <div style="width: calc(50% - 40px);">
        <div class="mb-2" style="font-size: 1.25rem; line-height: 1.6;">
          <?php echo nl2br(htmlspecialchars($latest['content'])); ?>
        </div>
        <!-- Additional info: date and status -->
        <div class="mt-3 d-flex justify-content-between flex-wrap">
          <span class="text-muted" style="font-size: 0.9rem;">Created on: <?php echo $createdDate; ?></span>
          <span class="<?php echo $statusClass; ?>" style="font-size: 0.9rem;">Status: <?php echo $statusText; ?></span>
        </div>
      </div>
    </div>
    <?php
    else:
        echo '<p class="text-muted mb-0" style="font-size: 1.5rem; padding: 20px;">No announcements at this time.</p>';
    endif;
    ?>
  </div>
</div>
</div>
<!-- PROMOTIONAL POSTERS CONTAINER -->
<div class="poster-display-container">
    <h3><i class="fas fa-images"></i> Featured Promotions
        <!-- Plus icon as a button to add images -->
        <?php if (isset($_SESSION['user_role']) && 
            ($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'cashier')): ?>
            <button class="add-image-symbol" onclick="triggerFileInput()" title="Add Image">
                <i class="fas fa-plus"></i>
            </button>
        <?php endif; ?>
    </h3>
    
    <?php
    // Configuration
    $posterDir = 'uploads/posters/';
    $allowedTypes = ['jpg', 'jpeg', 'png'];

    // Create directory if not exists
    if (!is_dir($posterDir)) {
        mkdir($posterDir, 0755, true);
    }

    // Handle file upload
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['posterImage'])) {
        error_log('Received POST request for upload.');
        $slot = (int)$_POST['slot'];

        if (isset($_SESSION['user_role']) && 
            ($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'cashier')) {
            $file = $_FILES['posterImage'];

            if ($file['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedTypes)) {
                    // Remove existing poster(s) for this slot
                    foreach (glob($posterDir . "poster_{$slot}.*") as $oldFile) {
                        unlink($oldFile);
                    }
                    $filename = "poster_{$slot}." . $ext;
                    $destPath = $posterDir . $filename;
                    if (move_uploaded_file($file['tmp_name'], $destPath)) {
                        error_log("Uploaded file for slot {$slot}: {$filename}");
                    } else {
                        error_log("Failed to move uploaded file for slot {$slot}");
                    }
                } else {
                    error_log("Invalid file type: " . $file['name']);
                }
            } else {
                error_log("Upload error code {$file['error']} for slot {$slot}");
            }
        } else {
            error_log('User role not authorized for upload.');
        }
    }

    // Handle removal
    if (isset($_GET['remove']) && isset($_SESSION['user_role']) && 
        ($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'cashier')) {
        $filename = basename($_GET['remove']);
        if (file_exists($posterDir . $filename)) {
            unlink($posterDir . $filename);
        }
    }

    // Get all posters
    $files = glob($posterDir . "poster_*.*");
    $posts = [];
    foreach ($files as $file) {
        $posts[] = basename($file);
    }
    rsort($posts);
    ?>
    
    <!-- Modal for image preview -->
    <div id="imagePreviewModal" class="image-preview-modal" style="display:none;">
        <span class="close-preview" onclick="closeModal()">&times;</span>
        <img class="modal-content" id="modalImage" src="" alt="Image Preview">
    </div>
    
    <div class="poster-slots" id="posterSlots">
        <?php
        $index = 1;
        foreach ($posts as $poster):
            ?>
            <div class="poster-slot" data-index="<?php echo $index; ?>">
                <img src="<?php echo $posterDir . htmlspecialchars($poster); ?>"
                     class="poster-image" data-full="<?php echo $posterDir . htmlspecialchars($poster); ?>">
            
                <?php if (isset($_SESSION['user_role']) && 
                         ($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'cashier')): ?>
                    <!-- Delete button -->
                    <!-- For delete -->
<button class="delete-btn" data-file="<?php echo htmlspecialchars($poster); ?>" title="Remove poster">
    <i class="fas fa-times"></i>
</button>

<!-- For edit -->
<button class="edit-btn" data-file="<?php echo htmlspecialchars($poster); ?>" title="Edit poster">
    <i class="fas fa-edit"></i>
</button>
                    <!-- Replace image form (unchanged) -->
                    <form method="post" enctype="multipart/form-data" class="upload-form" style="margin-top:10px;">
                        <input type="hidden" name="slot" value="<?php echo $index; ?>">
                        <label class="file-upload-btn">
                            Replace
                            <input type="file" name="posterImage" accept="image/jpeg, image/png" onchange="this.form.submit()" required>
                        </label>
                    </form>
                <?php endif; ?>
            </div>
            <?php
            $index++;
            endforeach;
            ?>

        <!-- Add Image button as a symbol -->
        <?php if (isset($_SESSION['user_role']) && 
            ($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'cashier')): ?>
            <div class="poster-slot add-slot">
                <button class="add-image-symbol" onclick="triggerFileInput()" title="Add Image">
                    <i class="fas fa-plus"></i>
                </button>
                <form id="addImageForm" method="post" enctype="multipart/form-data" style="display:none;">
                    <input type="file" id="addImageInput" name="posterImage" accept="image/jpeg, image/png" onchange="submitAddImage()" required>
                    <input type="hidden" name="slot" id="addSlotNumber" value="">
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
/* Your existing styles, with adjustments for the plus icon */
.poster-display-container {
    margin: 30px 0;
    padding: 20px;
    background: #fff;
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}
h3 {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
h3 i {
    margin-right: 8px;
}
h3 button.add-image-symbol {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: #555;
    padding: 0;
}
.poster-slots {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 10px;
}
.poster-slot {
    position: relative;
    min-height: 200px;
    border: 2px dashed #ddd;
    border-radius: 5px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: #fafafa;
}
.poster-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    cursor: pointer;
}
.empty-poster {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #ddd;
    font-size: 50px;
}
.upload-form {
    padding: 10px;
    background: #f5f5f5;
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.file-upload-btn {
    position: relative;
    display: inline-block;
    padding: 8px 12px;
    background: #4a6baf;
    color: white;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
}
.file-upload-btn input[type="file"] {
    position: absolute;
    left: 0;
    top: 0;
    opacity: 0;
    width: 100%;
    height: 100%;
    cursor: pointer;
}
.remove-btn {
    position: absolute;
    top: 10px;
    right: 10px;
    width: 30px;
    height: 30px;
    background: #ff4444;
    color: white;
    border: none;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 2;
    font-size: 14px;
    line-height: 30px;
}
.add-slot {
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px dashed #bbb;
    border-radius: 5px;
    min-height: 200px;
    cursor: pointer;
    background: #f0f0f0;
}
.add-image-symbol {
    font-size: 24px;
    background: none;
    border: none;
    cursor: pointer;
    color: #555;
}
.image-preview-modal {
    position: fixed;
    z-index: 9999;
    padding-top: 60px;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0, 0, 0, 0.8);
    display: flex;
    flex-direction: column;
    align-items: center;
}
.close-preview {
    position: absolute;
    top: 20px;
    right: 35px;
    color: #fff;
    font-size: 40px;
    font-weight: bold;
    cursor: pointer;
    z-index: 10000;
    user-select: none;
}
#modalImage {
    max-width: 90%;
    max-height: 80%;
    margin: auto;
}
</style>

<script>
function triggerFileInput() {
    // Set slot for new image
    const posters = <?php echo json_encode($posts); ?>;
    let slot = posters.length + 1; // next slot
    document.getElementById('addSlotNumber').value = slot;
    document.getElementById('addImageInput').click();
}

function submitAddImage() {
    document.getElementById('addImageForm').submit();
}

function closeModal() {
    document.getElementById('imagePreviewModal').style.display = 'none';
}

document.querySelectorAll('.delete-btn').forEach(btn => {
      btn.addEventListener('click', e => {
          e.preventDefault(); // prevent default behavior
          if (confirm('Are you sure you want to delete this poster?')) {
              const filename = btn.dataset.file;
              window.location.href = `?remove=${encodeURIComponent(filename)}`;
          }
      });
  });

  // Handle edit button
  document.querySelectorAll('.edit-btn').forEach(btn => {
      btn.addEventListener('click', e => {
          e.preventDefault();
          const filename = btn.dataset.file;
          // For example, open an edit modal, or navigate
          // Here, just redirect for simplicity
          window.location.href = `?edit=${encodeURIComponent(filename)}`;
      });
  });
</script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const images = document.querySelectorAll('.poster-image');
        const modal = document.getElementById('imagePreviewModal');
        const modalImg = document.getElementById('modalImage');
        const closeBtn = document.querySelector('.close-preview');

        images.forEach(img => {
            img.addEventListener('click', () => {
                modal.style.display = 'flex';
                modalImg.src = img.dataset.full || img.src;
                modalImg.style.maxWidth = '90%';
                modalImg.style.maxHeight = '80%';
                modalImg.style.transform = 'none'; // Reset any zoom
            });
        });

        closeBtn.onclick = () => {
            modal.style.display = 'none';
        };

        // Optional: close modal when clicking outside the image
        modal.onclick = (e) => {
            if (e.target === modal) {
                modal.style.display = 'none';
      }
        };
    });
</script>
<!-- Modal Popup for Adding Announcement -->
<?php if ($_SESSION['user_role'] === 'admin'): ?>
<div id="announcement-modal" class="modal">
    <div class="modal-content">
        <span class="close-button">&times;</span>
        <h3><i class="fas fa-plus"></i> Post New Announcement</h3>
        <form id="announcement-form" enctype="multipart/form-data">
            <div class="form-group">
                <label for="content">Content</label>
                <textarea name="content" id="content" required></textarea>
            </div>
            <div class="form-group">
                <label for="image">Image (optional)</label>
                <input type="file" name="image" id="image" accept="image/*">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-success">
                    <span class="submit-text">Post Announcement</span>
                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
    <!-- Dashboard Metrics Grid (Admin Only) -->
    <div class="dashboard-grid">
        <!-- Sales Card -->
        <div class="dashboard-card sales">
            <div class="metric-header">
                <h3>Today's Sales</h3>
                <i class="fas fa-shopping-cart"></i>
            </div>
            <div class="metric-value"><?php echo isset($dashboard_data['total_sales_today']) ? formatCurrency($dashboard_data['total_sales_today']) : formatCurrency(0); ?></div>
            <div class="metric-footer">
                <span class="trend up"><i class="fas fa-arrow-up"></i> 5% from yesterday</span>
            </div>
        </div>

        <!-- Pending Transactions Card -->
        <div class="dashboard-card pending">
            <div class="metric-header">
                <h3>Pending Transactions</h3>
                <i class="fas fa-clock"></i>
            </div>
            <div class="metric-value"><?php echo isset($dashboard_data['pending_transactions']) ? $dashboard_data['pending_transactions'] : 0; ?></div>
            <div class="metric-footer">
                <a href="?page=invoices&status=pending">View all pending</a>
            </div>
        </div>
    </div>
<?php endif; ?>
    <!-- JavaScript for Dashboard Functionality -->
    <script>
    // Real-time Date and Time
    function updateDateTime() {
        const now = new Date();
        
        // Format Date
        const dateOptions = { year: 'numeric', month: 'short', day: 'numeric', weekday: 'short' };
        document.getElementById('current-date').textContent = now.toLocaleDateString(undefined, dateOptions);
        
        // Format Time
        const timeOptions = { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true };
        document.getElementById('current-time').textContent = now.toLocaleTimeString(undefined, timeOptions);
    }

    // Initialize and update every second
    updateDateTime();
    setInterval(updateDateTime, 1000);

    // Dashboard Refresh
    document.getElementById('refreshDashboard').addEventListener('click', function() {
        const btn = this;
        const icon = btn.querySelector('i');
        
        // Show loading state
        btn.disabled = true;
        icon.classList.replace('fa-sync-alt', 'fa-spinner');
        icon.classList.add('fa-spin');
        
        // Reload the page after a short delay
        setTimeout(() => {
            window.location.reload();
        }, 500);
    });

    // Initialize Sales Chart
    function initSalesChart(salesData) {
        const ctx = document.getElementById('salesChart').getContext('2d');
        
        // Prepare labels and data
        const labels = salesData.map(item => item.day);
        const data = salesData.map(item => parseFloat(item.total) || 0);
        
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Daily Sales',
                    data: data,
                    backgroundColor: 'rgba(75, 192, 192, 0.2)',
                    borderColor: 'rgba(75, 192, 192, 1)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return '₱ ' + context.raw.toFixed(2);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '₱ ' + value;
                            }
                        }
                    }
                }
            }
        });
    }

    // Initialize Products Chart
    function initProductsChart(productsData) {
        const ctx = document.getElementById('productsChart').getContext('2d');
        
        // Prepare labels and data
        const labels = productsData.map(item => item.product_name);
        const data = productsData.map(item => parseInt(item.total_sold) || 0);
        
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Units Sold',
                    data: data,
                    backgroundColor: 'rgba(54, 162, 235, 0.7)',
                    borderColor: 'rgba(54, 162, 235, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                }
            }
        });
    }

    // Document Ready
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize charts with PHP data
        <?php if (!empty($dashboard_data['sales_data'])): ?>
        initSalesChart(<?php echo json_encode($dashboard_data['sales_data']); ?>);
        <?php endif; ?>
        
        <?php if (!empty($dashboard_data['top_products'])): ?>
        initProductsChart(<?php echo json_encode($dashboard_data['top_products']); ?>);
        <?php endif; ?>
        
        // Announcement Modal (Admin Only)
        <?php if ($_SESSION['user_role'] === 'admin'): ?>
        const modal = document.getElementById('announcement-modal');
        const btn = document.getElementById('add-announcement-btn');
        const span = document.querySelector('.close-button');
        const closeModalBtn = document.querySelector('.close-modal');
        
        if (btn) btn.onclick = () => modal.style.display = 'block';
        if (span) span.onclick = () => modal.style.display = 'none';
        if (closeModalBtn) closeModalBtn.onclick = () => modal.style.display = 'none';
        
        window.onclick = function(event) {
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
        
        // Handle announcement form submission
        const announcementForm = document.getElementById('announcement-form');
        if (announcementForm) {
            announcementForm.addEventListener('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                const submitBtn = this.querySelector('button[type="submit"]');
                const submitText = submitBtn.querySelector('.submit-text');
                const spinner = submitBtn.querySelector('.spinner-border');
                
                // Show loading state
                submitBtn.disabled = true;
                submitText.textContent = 'Posting...';
                spinner.classList.remove('d-none');
                
                fetch('ajax/post_announcement.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Announcement posted successfully!');
                        modal.style.display = 'none';
                        this.reset();
                        window.location.reload();
                    } else {
                        alert('Error: ' + (data.message || 'Failed to post announcement'));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while posting the announcement');
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitText.textContent = 'Post Announcement';
                    spinner.classList.add('d-none');
                });
            });
        }
        <?php endif; ?>
        
        // Chart Range Selector
        document.getElementById('salesChartRange').addEventListener('change', function() {
            const days = this.value;
            fetch(`ajax/get_sales_data.php?days=${days}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Destroy old chart
                        const chart = Chart.getChart('salesChart');
                        if (chart) chart.destroy();
                        
                        // Create new chart with updated data
                        initSalesChart(data.sales_data);
                    }
                });
        });
        
        document.getElementById('productsChartRange').addEventListener('change', function() {
            const days = this.value;
            fetch(`ajax/get_top_products.php?days=${days}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Destroy old chart
                        const chart = Chart.getChart('productsChart');
                        if (chart) chart.destroy();
                        
                        // Create new chart with updated data
                        initProductsChart(data.products_data);
                    }
                });
        });
        
        // Dashboard Search
        document.getElementById('searchBtn').addEventListener('click', function() {
            const query = document.getElementById('dashboardSearch').value.trim();
            if (query.length > 2) {
                window.location.href = `?page=search&q=${encodeURIComponent(query)}`;
            } else {
                alert('Please enter at least 3 characters to search');
            }
        });
        
        // Enable search on Enter key
        document.getElementById('dashboardSearch').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                document.getElementById('searchBtn').click();
            }
        });
    });
    </script>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

