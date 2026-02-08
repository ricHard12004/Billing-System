<?php
// Start output buffering and session
ob_start();
if (session_status() == PHP_SESSION_NONE) session_start();

// Role check: only logged-in customers
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'customer') {
    ob_end_clean();
    header("Location: login.php");
    exit;
}

// Database connection with PDO
try {
    $pdo = new PDO('mysql:host=localhost;dbname=fm_hardware_billing', 'root', '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('DB Connection failed: ' . $e->getMessage());
}

// Get current customer ID and details
$customerID = $_SESSION['user_id'] ?? 0;
$customerDetails = [];
if ($customerID) {
    // Fixed: Initialize $stmt properly before using it
    $stmt = $pdo->prepare("SELECT * FROM product");
    $stmt->execute();
    
    $customerDetails = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Handle customer details update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_details'])) {
    $firstName = trim($_POST['firstName']);
    $lastName = trim($_POST['lastName']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $email = trim($_POST['email']);
    
    // Basic validation
    if (!empty($firstName) && !empty($lastName) && !empty($email)) {
        $stmt = $pdo->prepare("UPDATE customers SET firstName=?, lastName=?, phone=?, address=?, email=? WHERE customerID=?");
        $stmt->execute([$firstName, $lastName, $phone, $address, $email, $customerID]);
        
        $_SESSION['update_success'] = "Customer details updated successfully!";
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    } else {
        $_SESSION['update_error'] = "Please fill in all required fields (First Name, Last Name, Email)";
    }
}

$searchTerm = '';
$products = [];

if (isset($_GET['search'])) {
    $searchTerm = $_GET['search'];
    $searchParam = "%$searchTerm%";

    $stmt = $pdo->prepare("SELECT * FROM product WHERE product_title LIKE ? OR description LIKE ?");
    $stmt->execute([$searchParam, $searchParam]);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    $productID = $_POST['product_id'];
    $quantity = (int)$_POST['quantity'];
    
    // Get product details
    $stmt = $pdo->prepare("SELECT * FROM product WHERE productID = ?");
    $stmt->execute([$productID]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($product && $quantity > 0) {
        $totalPrice = $product['price'] * $quantity;
        
        // Create order
        $stmt = $pdo->prepare("INSERT INTO orders (customerID, totalPrice, status, orderDate) VALUES (?, ?, 'Pending', NOW())");
        $stmt->execute([$customerID, $totalPrice]);
        $orderID = $pdo->lastInsertId();
        
        // Add order items
        $stmt = $pdo->prepare("INSERT INTO order_items (orderID, productID, quantity, price) VALUES (?, ?, ?, ?)");
        $stmt->execute([$orderID, $productID, $quantity, $product['price']]);
        
        $_SESSION['order_success'] = "Order placed successfully! Order ID: $orderID";
        header("Location: ".$_SERVER['PHP_SELF']);
        exit;
    }
}

// Handle order cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    $orderID = $_POST['cancel_order'];
    $stmt = $pdo->prepare("UPDATE orders SET status = 'Cancelled' WHERE orderID = ? AND customerID = ?");
    $stmt->execute([$orderID, $customerID]);
    
    $_SESSION['order_cancel'] = "Order #$orderID has been cancelled.";
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// Fetch all orders for this customer with item details
$stmt = $pdo->prepare("
    SELECT o.*, 
           (SELECT COUNT(*) FROM order_items WHERE orderID = o.orderID) as item_count,
           (SELECT GROUP_CONCAT(p.productID SEPARATOR ', ') 
            FROM order_items oi 
            JOIN product p ON oi.productID = p.productID 
            WHERE oi.orderID = o.orderID) as product_names
    FROM `orders` o 
    WHERE customerID = ? 
    ORDER BY orderDate DESC
");
$stmt->execute([$customerID]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total_orders = count($orders);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Order Products - FM Hardware</title>
<!-- Bootstrap & Font Awesome -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
<!-- DataTables for enhanced tables -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" />
<style>
:root {
    --primary-color: #0b513f;
    --secondary-color: #007bff;
    --success-color: #28a745;
    --danger-color: #dc3545;
    --light-color: #f8f9fa;
    --dark-color: #343a40;
}
body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background-color: #f5f7fa;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    margin: 0;
    color: #333;
}
.header {
    background-color: var(--primary-color);
    padding: 15px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}
.header-left {
    display: flex;
    align-items: center;
    gap: 15px;
}
.header-left h2 {
    font-size: 1.8em;
    font-weight: 600;
    margin: 0;
    color: #fff;
    display: flex;
    align-items: center;
    gap: 10px;
}
.header-logo img {
    max-height: 50px;
    object-fit: contain;
}
.main-container {
    display: flex;
    flex-direction: column;
    padding: 20px;
    max-width: 1800px;
    margin: 0 auto;
    gap: 20px;
}
.order-container, .product-container, .customer-container {
    background-color: #fff;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0,0,0,0.05);
    padding: 20px;
}
.container-title {
    color: var(--primary-color);
    border-bottom: 2px solid #eee;
    padding-bottom: 10px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.product-card {
    border: 1px solid #eee;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
    transition: transform 0.2s;
}
.product-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}
.product-img {
    max-width: 100%;
    height: 150px;
    object-fit: contain;
    margin-bottom: 10px;
}
.product-price {
    font-weight: bold;
    color: var(--primary-color);
    font-size: 1.2em;
}
.order-card {
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0,0,0,0.05);
    border: none;
    margin-bottom: 15px;
}
.order-header {
    background-color: var(--secondary-color);
    color: #fff;
    padding: 15px 20px;
    border-top-left-radius: 10px !important;
    border-top-right-radius: 10px !important;
    font-weight: 600;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.order-body {
    padding: 20px;
}
.status-Pending {
    color: orange;
}
.status-Shipped {
    color: blue;
}
.status-Delivered {
    color: green;
}
.status-Cancelled {
    color: red;
}
.btn {
    border-radius: 5px;
    padding: 8px 12px;
    font-weight: 500;
    transition: all 0.3s;
}
.btn-primary {
    background-color: var(--primary-color);
    border-color: var(--primary-color);
}
.btn-primary:hover {
    background-color: #0a4536;
    border-color: #0a4536;
}
.btn-outline-success {
    color: var(--success-color);
    border-color: var(--success-color);
}
.btn-outline-success:hover {
    background-color: var(--success-color);
    color: #fff;
}
.btn-outline-danger {
    color: var(--danger-color);
    border-color: var(--danger-color);
}
.btn-outline-danger:hover {
    background-color: var(--danger-color);
    color: #fff;
}
.quantity-input {
    width: 70px;
    text-align: center;
}
.search-form {
    margin-bottom: 20px;
}
.customer-details-form .form-group {
    margin-bottom: 15px;
}
.table-responsive {
    overflow-x: auto;
}
.landscape-table {
    width: 100%;
    min-width: 800px;
}
.order-items-table {
    width: 100%;
    margin-top: 15px;
}
.order-items-table th {
    background-color: #f8f9fa;
}
</style>
</head>
<body>

<!-- HEADER -->
<header class="header">
  <div class="header-left">
    <i class="fas fa-tools fa-2x"></i>
    <h2>FM Hardware Store</h2>
  </div>
  <div class="header-logo">
    <img src="https://i.imgur.com/JYXG0Wu.png" alt="Company Logo" />
  </div>
</header>

<div class="main-container">
    <!-- Customer Details Section -->
    <div class="customer-container">
        <h3 class="container-title"><i class="fas fa-user"></i> My Account Details</h3>
        
        <?php if (isset($_SESSION['update_success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= $_SESSION['update_success'] ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['update_success']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['update_error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?= $_SESSION['update_error'] ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['update_error']); ?>
        <?php endif; ?>
        
        <form class="customer-details-form" method="POST">
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="firstName">First Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="firstName" name="firstName" 
                               value="<?= htmlspecialchars($customerDetails['firstName'] ?? '') ?>" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="lastName">Last Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="lastName" name="lastName" 
                               value="<?= htmlspecialchars($customerDetails['lastName'] ?? '') ?>" required>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="email">Email <span class="text-danger">*</span></label>
                        <input type="email" class="form-control" id="email" name="email" 
                               value="<?= htmlspecialchars($customerDetails['email'] ?? '') ?>" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="phone">Phone</label>
                        <input type="tel" class="form-control" id="phone" name="phone" 
                               value="<?= htmlspecialchars($customerDetails['phone'] ?? '') ?>">
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label for="address">Address</label>
                <textarea class="form-control" id="address" name="address" rows="2"><?= htmlspecialchars($customerDetails['address'] ?? '') ?></textarea>
            </div>
            <button type="submit" name="update_details" class="btn btn-primary">
                <i class="fas fa-save"></i> Update Details
            </button>
        </form>
    </div>
    
    <!-- Product Search and Order Container -->
    <div class="product-container">
        <h3 class="container-title"><i class="fas fa-search"></i> Search & Order Products</h3>
        
        <?php if (isset($_SESSION['order_success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= $_SESSION['order_success'] ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['order_success']); ?>
        <?php endif; ?>
        
        <form class="search-form" method="GET">
            <div class="input-group mb-3">
                <input type="text" class="form-control" name="search" placeholder="Search products..." value="<?= htmlspecialchars($searchTerm) ?>">
                <button class="btn btn-primary" type="submit"><i class="fas fa-search"></i> Search</button>
            </div>
        </form>
        
        <?php if ($searchTerm !== ''): ?>
            <?php if (!empty($products)): ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover landscape-table">
                        <thead class="table-primary">
                            <tr>
                                <th>Image</th>
                                <th>Product Name</th>
                                <th>Description</th>
                                <th>Unit Price</th>
                                <th>Quantity</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($products as $product): ?>
                                <tr>
                                <img src="<?= $product['image'] ?? 'https://via.placeholder.com/150' ?>" 
     alt="<?= htmlspecialchars($product['name']) ?>" 
     style="max-height: 80px; max-width: 80px;">

<td><?= htmlspecialchars($product['name']) ?></td>
                                    <td><?= htmlspecialchars($product['product_title']) ?></td>
                                    <td><?= htmlspecialchars($product['description']) ?></td>
                                    <td class="text-end">₱<?= number_format($product['price'], 2) ?></td>
                                    <td>
                                        <form method="POST" class="d-flex align-items-center gap-2">
                                            <input type="hidden" name="product_id" value="<?= $product['productID'] ?>">
                                            <input type="number" name="quantity" min="1" value="1" 
                                                   class="form-control quantity-input">
                                    </td>
                                    <td>
                                            <button type="submit" name="place_order" class="btn btn-primary btn-sm">
                                                <i class="fas fa-cart-plus"></i> Order
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">
                    No products found matching your search.
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="alert alert-info">
                Search for products above to place an order.
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Order History Container -->
    <div class="order-container">
        <h3 class="container-title"><i class="fas fa-history"></i> Your Order History (<?= $total_orders ?>)</h3>
        
        <?php if (isset($_SESSION['order_cancel'])): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <?= $_SESSION['order_cancel'] ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['order_cancel']); ?>
        <?php endif; ?>
        
        <?php if ($orders): ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover landscape-table" id="ordersTable">
                    <thead class="table-primary">
                        <tr>
                            <th>Order ID</th>
                            <th>Date</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($orders as $order): ?>
                            <tr>
                                <td><?= $order['orderID'] ?></td>
                                <td><?= date('M d, Y h:i A', strtotime($order['orderDate'])) ?></td>
                                <td>
                                    <?= $order['item_count'] ?> item(s) - 
                                    <?= htmlspecialchars(substr($order['product_names'], 0, 50)) ?>
                                    <?= strlen($order['product_names']) > 50 ? '...' : '' ?>
                                </td>
                                <td class="text-end">₱<?= number_format($order['totalPrice'], 2) ?></td>
                                <td>
                                    <?php if ($order['status'] === 'Delivered'): ?>
                                        <span class="badge bg-success">Delivered</span>
                                    <?php elseif ($order['status'] === 'Shipped'): ?>
                                        <span class="badge bg-info text-dark">Shipped</span>
                                    <?php elseif ($order['status'] === 'Pending'): ?>
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    <?php elseif ($order['status'] === 'Cancelled'): ?>
                                        <span class="badge bg-danger">Cancelled</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <a href="order_details.php?orderID=<?= $order['orderID'] ?>" 
                                           class="btn btn-outline-success btn-sm" title="View Details">
                                            <i class="fas fa-info-circle"></i> Details
                                        </a>
                                        <?php if ($order['status'] === 'Pending'): ?>
                                        <form method="POST" onsubmit="return confirm('Cancel this order?');">
                                            <input type="hidden" name="cancel_order" value="<?= $order['orderID'] ?>">
                                            <button class="btn btn-outline-danger btn-sm" title="Cancel Order" type="submit">
                                                <i class="fas fa-times"></i> Cancel
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center my-4 text-muted">
                <i class="fas fa-box-open fa-3x mb-3"></i>
                <h5>No Orders Found</h5>
                <p>You haven't placed any orders yet.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- jQuery and DataTables -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
$(document).ready(function() {
    // Initialize DataTable for orders
    $('#ordersTable').DataTable({
        responsive: true,
        order: [[0, 'desc']],
        language: {
            search: "_INPUT_",
            searchPlaceholder: "Search orders...",
        }
    });
    
    // Real-time quantity validation
    $('.quantity-input').on('change', function() {
        let value = parseInt($(this).val());
        if (isNaN(value) || value < 1) {
            $(this).val(1);
        }
    });
});
</script>
</body>
</html>
<?php ob_end_flush(); ?>