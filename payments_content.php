<?php
// Only start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database connection with error handling
$servername = "localhost";
$username = "admin";
$password = "@fmadmin1234";
$dbname = "fm_hardware_billing";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize current transaction in session if not exists
if (!isset($_SESSION['current_transaction'])) {
    $_SESSION['current_transaction'] = [
        'items' => [],
        'subtotal' => 0,
        'discount' => 0,
        'total' => 0,
        'cash_received' => 0,
        'change' => 0
    ];
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_product'])) {
        // Add product to transaction
        $productId = $_POST['product_id'];
        $quantity = floatval($_POST['quantity']);
        
        // Get product details
        $stmt = $conn->prepare("SELECT productid, productName, description, unit_price FROM product WHERE productid = ?");
        $stmt->bind_param("i", $productId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $product = $result->fetch_assoc();
            $totalPrice = $quantity * $product['unit_price'];
            
            $_SESSION['current_transaction']['items'][] = [
                'product_id' => $product['productid'],
                'name' => $product['productName'],
                'description' => $product['description'],
                'unit' => 'pieces', // Default unit, can be modified
                'quantity' => $quantity,
                'unit_price' => $product['unit_price'],
                'total_price' => $totalPrice
            ];
            
            $_SESSION['current_transaction']['subtotal'] += $totalPrice;
            $_SESSION['current_transaction']['total'] = $_SESSION['current_transaction']['subtotal'] - $_SESSION['current_transaction']['discount'];
        }
    } elseif (isset($_POST['remove_item'])) {
        // Remove item from transaction
        $index = $_POST['item_index'];
        if (isset($_SESSION['current_transaction']['items'][$index])) {
            $removedItem = $_SESSION['current_transaction']['items'][$index];
            $_SESSION['current_transaction']['subtotal'] -= $removedItem['total_price'];
            $_SESSION['current_transaction']['total'] = $_SESSION['current_transaction']['subtotal'] - $_SESSION['current_transaction']['discount'];
            array_splice($_SESSION['current_transaction']['items'], $index, 1);
        }
    } elseif (isset($_POST['apply_discount'])) {
        // Apply discount
        $discountPercent = floatval($_POST['discount_percent']);
        if ($discountPercent >= 0 && $discountPercent <= 100) {
            $_SESSION['current_transaction']['discount'] = ($discountPercent / 100) * $_SESSION['current_transaction']['subtotal'];
            $_SESSION['current_transaction']['total'] = $_SESSION['current_transaction']['subtotal'] - $_SESSION['current_transaction']['discount'];
        }
    } elseif (isset($_POST['process_payment'])) {
        // Process payment and save transaction
        $cashReceived = floatval($_POST['cash_received'] ?? 0);
        $change = $cashReceived - $_SESSION['current_transaction']['total'];
        
        if ($change >= 0) {
            // Save transaction to database
            $conn->begin_transaction();
            
            try {
                // Insert transaction header
                $stmt = $conn->prepare("INSERT INTO transactions (transaction_date, subtotal, discount, total, cash_received, change_amount) 
                                      VALUES (NOW(), ?, ?, ?, ?, ?)");
                $stmt->bind_param("ddddd", 
                    $_SESSION['current_transaction']['subtotal'],
                    $_SESSION['current_transaction']['discount'],
                    $_SESSION['current_transaction']['total'],
                    $cashReceived,
                    $change
                );
                $stmt->execute();
                $transactionId = $conn->insert_id;
                
                // Insert transaction items
                foreach ($_SESSION['current_transaction']['items'] as $item) {
                    $stmt = $conn->prepare("INSERT INTO transaction_items 
                                          (transaction_id, product_id, quantity, unit_price, total_price) 
                                          VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("iiddd", $transactionId, $item['product_id'], $item['quantity'], 
                                     $item['unit_price'], $item['total_price']);
                    $stmt->execute();
                    
                    // Update product stock (if you have inventory management)
                    $stmt = $conn->prepare("UPDATE product SET stock = stock - ? WHERE productid = ?");
                    $stmt->bind_param("di", $item['quantity'], $item['product_id']);
                    $stmt->execute();
                }
                
                $conn->commit();
                
                // Prepare receipt data
                $receipt = [
                    'transaction_id' => $transactionId,
                    'datetime' => date('Y-m-d H:i:s'),
                    'items' => $_SESSION['current_transaction']['items'],
                    'subtotal' => $_SESSION['current_transaction']['subtotal'],
                    'discount' => $_SESSION['current_transaction']['discount'],
                    'total' => $_SESSION['current_transaction']['total'],
                    'cash_received' => $cashReceived,
                    'change' => $change
                ];
                
                // Store receipt in session for printing
                $_SESSION['last_receipt'] = $receipt;
                
                // Reset current transaction
                $_SESSION['current_transaction'] = [
                    'items' => [],
                    'subtotal' => 0,
                    'discount' => 0,
                    'total' => 0,
                    'cash_received' => 0,
                    'change' => 0
                ];
                
                // Redirect to receipt page
                header("Location: receipt.php");
                exit();
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Transaction failed: " . $e->getMessage();
            }
        } else {
            $error = "Insufficient payment!";
        }
    } elseif (isset($_POST['new_transaction'])) {
        // Start new transaction
        $_SESSION['current_transaction'] = [
            'items' => [],
            'subtotal' => 0,
            'discount' => 0,
            'total' => 0,
            'cash_received' => 0,
            'change' => 0
        ];
    }
}

// Fetch products from database
$products = [];
$result = $conn->query("SELECT productid, productImage, productName, description, unit_price FROM product ORDER BY productName");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

// Calculate today's total sales
$todaySales = 0;
$result = $conn->query("SELECT SUM(total) as total_sales FROM transactions WHERE DATE(transaction_date) = CURDATE()");
if ($result && $row = $result->fetch_assoc()) {
    $todaySales = $row['total_sales'] ?? 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Point of Sale System</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
/* Reset & Basic Styles */
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Arial', sans-serif; background-color: #e4f0f6; display: flex; flex-direction: column; height: 100vh; }
.container { display: flex; flex: 1; overflow: hidden; }
#transaction-input { width: 33%; background: #fff; padding: 20px; overflow-y: auto; border-right: 1px solid #ddd; }
#product-preview { width: 33%; background: #fff; padding: 20px; border-right: 1px solid #ddd; }
#transaction-summary { width: 34%; background: #fff; padding: 20px; overflow-y: auto; }
h3 { margin-bottom: 15px; font-size: 1.2rem; color: #045625; border-bottom: 2px solid #045625; padding-bottom: 8px; }
.form-group { margin-bottom: 15px; }
label { display: block; margin-bottom: 6px; font-size: 0.95rem; color: #333; font-weight: 600; }
input[type="text"], input[type="number"], select { 
    width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; 
    font-size: 0.95rem; background: #f9f9f9; transition: border 0.3s;
}
input[type="text"]:focus, input[type="number"]:focus, select:focus { 
    border-color: #045625; outline: none; box-shadow: 0 0 5px rgba(4, 86, 37, 0.2);
}
.buttons { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 15px; }
button { 
    font-size: 0.9rem; padding: 8px 15px; border: none; border-radius: 4px; 
    cursor: pointer; background-color: #045625; color: #fff; 
    transition: background 0.3s; flex: 1; min-width: 100px;
}
button:hover { background-color: #0b6b2b; }
button.secondary { background-color: #6c757d; }
button.secondary:hover { background-color: #5a6268; }
button.danger { background-color: #dc3545; }
button.danger:hover { background-color: #c82333; }
button.success { background-color: #28a745; }
button.success:hover { background-color: #218838; }

/* Transaction Summary */
#transaction-list { width: 100%; border-collapse: collapse; margin-top: 10px; }
#transaction-list th, #transaction-list td { 
    padding: 8px; text-align: left; border-bottom: 1px solid #ddd; 
    font-size: 0.85rem;
}
#transaction-list th { background-color: #f2f2f2; color: #333; }
#transaction-list tr:hover { background-color: #f9f9f9; }

/* Totals Display */
.totals-display {
    margin-top: 20px;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 6px;
    border: 1px solid #ddd;
}
.totals-display div {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 0.95rem;
}
.totals-display .total-line {
    font-weight: bold;
    font-size: 1.1rem;
    border-top: 1px solid #ddd;
    padding-top: 8px;
    margin-top: 8px;
}

/* Product Preview */
#preview-container {
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 15px;
    background: #fff;
    box-shadow: 0 2px 5px rgba(0,0,0,0.05);
}
#preview-image {
    max-width: 100%;
    height: 150px;
    object-fit: contain;
    border-radius: 4px;
    border: 1px solid #eee;
    background: #f9f9f9;
    padding: 5px;
}
#preview-name {
    margin: 10px 0 5px;
    font-size: 1.1rem;
    color: #045625;
    text-align: center;
}
#preview-description {
    color: #666;
    font-size: 0.9rem;
    text-align: center;
    margin-bottom: 10px;
}
.price-display {
    text-align: center;
    font-size: 1.2rem;
    font-weight: bold;
    color: #045625;
}

/* Receipt Modal */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
    z-index: 1000;
    justify-content: center;
    align-items: center;
}
.modal-content {
    background: white;
    padding: 20px;
    border-radius: 8px;
    width: 80%;
    max-width: 500px;
    max-height: 80vh;
    overflow-y: auto;
}
.close-modal {
    float: right;
    font-size: 1.5rem;
    cursor: pointer;
}

/* Error message */
.error-message {
    color: #dc3545;
    background-color: #f8d7da;
    border: 1px solid #f5c6cb;
    padding: 10px;
    border-radius: 4px;
    margin-bottom: 15px;
    display: none;
}

/* Success message */
.success-message {
    color: #28a745;
    background-color: #d4edda;
    border: 1px solid #c3e6cb;
    padding: 10px;
    border-radius: 4px;
    margin-bottom: 15px;
    display: none;
}

/* Navigation */
.navbar {
    background-color: #045625;
    color: white;
    padding: 10px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.nav-links {
    display: flex;
    gap: 15px;
}
.nav-links a {
    color: white;
    text-decoration: none;
    font-weight: bold;
}
.nav-links a:hover {
    text-decoration: underline;
}
.logo {
    font-weight: bold;
    font-size: 1.2rem;
}

/* Pagination for transaction items */
.pagination {
    display: flex;
    justify-content: center;
    margin: 10px 0;
}
.pagination button {
    padding: 5px 10px;
    min-width: auto;
}

#preview-image {
    max-width: 100%;
    height: auto;
    max-height: 150px;
    object-fit: contain;
    border-radius: 4px;
    border: 1px solid #eee;
}
</style>
</head>
<body>


<!-- Error/Success Messages -->
<?php if (isset($error)): ?>
    <div class="error-message" style="display: block;">
        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
    </div>
<?php endif; ?>

<div class="container">
  <!-- Transaction Input -->
  <div id="transaction-input">
    <h3>Transaction Input</h3>
    <form id="transaction-form" method="post">
      <div class="form-group">
        <label for="product-search">Search Product</label>
        <input type="text" id="product-search" placeholder="Type to search products..." autocomplete="off">
        <div id="search-results" style="position: absolute; background: white; border: 1px solid #ddd; max-height: 200px; overflow-y: auto; width: calc(33% - 40px); z-index: 100; display: none;"></div>
      </div>
      
      <div class="form-group">
        <label for="selected-product">Selected Product</label>
        <input type="text" id="selected-product" readonly style="background: #f5f5f5;">
        <input type="hidden" id="product-id">
      </div>
      
      <div style="display: flex; gap: 15px;">
        <div class="form-group" style="flex: 1;">
          <label for="quantity">Quantity</label>
          <input type="number" id="quantity" name="quantity" value="1" min="1" step="0.01">
        </div>
        <div class="form-group" style="flex: 1;">
          <label for="unit-price">Unit Price (₱)</label>
          <input type="number" id="unit-price" readonly style="background: #f5f5f5;">
        </div>
      </div>
      
      <div class="form-group">
        <label for="total-price">Line Total</label>
        <input type="text" id="total-price" readonly value="₱0.00" style="background: #e9f5ee; font-weight: bold;">
      </div>
      
      <div class="buttons">
        <button type="button" id="add-product-btn" class="success"><i class="fas fa-plus-circle"></i> Add Product</button>
        <button type="button" class="secondary" onclick="clearInputFields()"><i class="fas fa-broom"></i> Clear Fields</button>
      </div>
      
      <div class="buttons" style="margin-top: 10px;">
        <button type="submit" name="process_payment" id="process-payment-btn" class="success"><i class="fas fa-cash-register"></i> Complete Sale</button>
        <button type="button" onclick="printReceipt()" class="secondary"><i class="fas fa-receipt"></i> Print Receipt</button>
      </div>
      
      <div class="buttons" style="margin-top: 10px;">
        <button type="submit" name="new_transaction" class="danger"><i class="fas fa-redo"></i> New Transaction</button>
      </div>
    </form>
  </div>

  <!-- Product Preview -->
  <div id="product-preview">
    <h3>Product Preview</h3>
    <div id="preview-container">
      <div style="text-align:center;">
        <img id="preview-image" src="https://via.placeholder.com/150?text=No+Image" alt="Product Image"/>
      </div>
      <h4 id="preview-name">No product selected</h4>
      <p id="preview-description">Select a product to view details</p>
      <div class="price-display">₱<span id="preview-price">0.00</span></div>
    </div>
    
    <!-- Transaction Summary -->
    <div class="totals-display" style="margin-top: 20px;">
      <h4 style="margin-bottom: 15px; text-align: center;">Transaction Summary</h4>
      <div>
        <span>Subtotal:</span>
        <span id="subtotal-display">₱0.00</span>
      </div>
      <div>
        <span>Discount:</span>
        <span id="discount-display">₱0.00</span>
      </div>
      <div class="total-line">
        <span>Total:</span>
        <span id="total-display">₱0.00</span>
      </div>
      <div style="margin-top: 15px;">
        <span>Total Sales Today:</span>
        <span id="total-sales" style="font-weight: bold;">₱<?php echo number_format($todaySales, 2); ?></span>
      </div>
    </div>
  </div>

  <!-- Transaction Summary -->
  <div id="transaction-summary">
    <h3>Current Transaction</h3>
    <div style="max-height: 300px; overflow-y: auto;">
      <table id="transaction-list">
        <thead>
          <tr>
            <th>Product</th>
            <th>Qty</th>
            <th>Price</th>
            <th>Total</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($_SESSION['current_transaction']['items'])): ?>
            <tr>
              <td colspan="5" style="text-align:center; padding:20px; color:#666;">No products added yet</td>
            </tr>
          <?php else: ?>
            <?php 
            $itemsPerPage = 4;
            $currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
            $totalItems = count($_SESSION['current_transaction']['items']);
            $totalPages = ceil($totalItems / $itemsPerPage);
            $startIndex = ($currentPage - 1) * $itemsPerPage;
            $displayItems = array_slice($_SESSION['current_transaction']['items'], $startIndex, $itemsPerPage);
            
            foreach ($displayItems as $index => $item): 
              $actualIndex = $startIndex + $index;
            ?>
              <tr>
                <td><?php echo htmlspecialchars($item['name']); ?></td>
                <td><?php echo $item['quantity']; ?></td>
                <td>₱<?php echo number_format($item['unit_price'], 2); ?></td>
                <td>₱<?php echo number_format($item['total_price'], 2); ?></td>
                <td>
                  <form method="post" style="display:inline;">
                    <input type="hidden" name="item_index" value="<?php echo $actualIndex; ?>">
                    <button type="submit" name="remove_item" style="padding:3px 8px; font-size:0.8rem;"><i class="fas fa-trash-alt"></i></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    
    <?php
// Calculate total items and pages before pagination check
$totalItems = isset($_SESSION['current_transaction']['items']) ? count($_SESSION['current_transaction']['items']) : 0;
$itemsPerPage = 4;
$currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$totalPages = ceil($totalItems / $itemsPerPage);
?>
<!-- Pagination controls -->
<?php if ($totalPages > 1): ?>
<div class="pagination">
    <!-- pagination buttons -->
</div>
<?php endif; ?>
    
    <div style="margin-top: 20px;">
      <button type="button" onclick="showDiscountModal()" style="width: 100%; margin-bottom: 10px;"><i class="fas fa-percentage"></i> Apply Discount</button>
      <button type="submit" name="process_payment" form="transaction-form" style="width: 100%;" class="success"><i class="fas fa-money-bill-wave"></i> Process Payment</button>
    </div>
    
    <div style="margin-top: 30px;">
      <h3>Recent Transactions</h3>
      <div style="background: #f8f9fa; padding: 15px; border-radius: 6px; max-height: 200px; overflow-y: auto;">
        <?php
        $recentTransactions = $conn->query("SELECT transaction_id, transaction_date, total FROM transactions ORDER BY transaction_date DESC LIMIT 5");
        if ($recentTransactions && $recentTransactions->num_rows > 0): ?>
          <table style="width:100%;">
            <thead>
              <tr>
                <th style="text-align:left;">ID</th>
                <th style="text-align:left;">Date</th>
                <th style="text-align:right;">Amount</th>
              </tr>
            </thead>
            <tbody>
              <?php while ($transaction = $recentTransactions->fetch_assoc()): ?>
                <tr>
                  <td><?php echo $transaction['transaction_id']; ?></td>
                  <td><?php echo date('H:i', strtotime($transaction['transaction_date'])); ?></td>
                  <td style="text-align:right;">₱<?php echo number_format($transaction['total'], 2); ?></td>
                </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        <?php else: ?>
          <p style="text-align: center; color: #666;">No recent transactions</p>
        <?php endif; ?>
      </div>
      <button onclick="window.location.href='view_history.php'" style="width: 100%; margin-top: 15px;">
        <i class="fas fa-history"></i> View Full History
      </button>
    </div>
  </div>
</div>

<!-- Discount Modal -->
<div id="discount-modal" class="modal">
  <div class="modal-content">
    <span class="close-modal" onclick="hideDiscountModal()">&times;</span>
    <h3>Apply Discount</h3>
    <form method="post" id="discount-form">
      <div class="form-group">
        <label for="discount-percent">Discount Percentage (0-100%)</label>
        <input type="number" id="discount-percent" name="discount_percent" min="0" max="100" step="0.1" value="0">
      </div>
      <div class="buttons">
        <button type="submit" name="apply_discount" class="success">Apply Discount</button>
        <button type="button" class="secondary" onclick="hideDiscountModal()">Cancel</button>
      </div>
    </form>
  </div>
</div>

<!-- Payment Modal -->
<div id="payment-modal" class="modal">
  <div class="modal-content">
    <span class="close-modal" onclick="hidePaymentModal()">&times;</span>
    <h3>Process Payment</h3>
    <form method="post" id="payment-form">
      <div class="form-group">
        <label for="total-amount">Total Amount Due</label>
        <input type="text" id="total-amount" readonly style="font-weight: bold; font-size: 1.2rem;">
      </div>
      <div class="form-group">
        <label for="cash-received">Cash Received</label>
        <input type="number" id="cash-received" name="cash_received" min="0" step="0.01" required>
      </div>
      <div class="form-group">
        <label for="change-amount">Change</label>
        <input type="text" id="change-amount" readonly style="font-weight: bold;">
      </div>
      <div class="buttons">
        <button type="submit" name="process_payment" class="success">Complete Payment</button>
        <button type="button" class="secondary" onclick="hidePaymentModal()">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
// Available products from PHP
const availableProducts = <?php echo json_encode($products); ?>;
let selectedProduct = null;

// Format currency
function formatCurrency(amount) {
    return '₱' + parseFloat(amount).toFixed(2);
}

// Search products
document.getElementById('product-search').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const resultsContainer = document.getElementById('search-results');
    
    if (searchTerm.length < 2) {
        resultsContainer.style.display = 'none';
        return;
    }
    
    const matches = availableProducts.filter(product => 
        product.productName.toLowerCase().includes(searchTerm) ||
        product.description.toLowerCase().includes(searchTerm)
    ).slice(0, 10);
    
    if (matches.length > 0) {
        let html = '';
        matches.forEach(product => {
            html += `
                <div style="padding: 8px; border-bottom: 1px solid #eee; cursor: pointer;"
                     onclick="selectProduct(${product.productid}, '${product.productName.replace(/'/g, "\\'")}', ${product.unit_price}, '${product.productImage || ''}', '${product.description || ''}')">
                    <div style="font-weight: bold;">${product.productName}</div>
                    <div style="font-size: 0.8rem; color: #666;">${product.description || ''}</div>
                    <div style="font-weight: bold; color: #045625;">${formatCurrency(product.unit_price)}</div>
                </div>
            `;
        });
        resultsContainer.innerHTML = html;
        resultsContainer.style.display = 'block';
    } else {
        resultsContainer.innerHTML = '<div style="padding: 8px;">No products found</div>';
        resultsContainer.style.display = 'block';
    }
});

// Select product from search results
function selectProduct(id, name, price, image, description) {
    selectedProduct = { id, name, price, image, description };
    
    document.getElementById('product-id').value = id;
    document.getElementById('selected-product').value = name;
    document.getElementById('product-search').value = '';
    document.getElementById('search-results').style.display = 'none';
    document.getElementById('unit-price').value = price;
    document.getElementById('quantity').value = 1;
    calculateTotalPrice();

    // Handle image display:
    const imgEl = document.getElementById('preview-image');

    // If your images are stored as filenames or relative paths:
    if (image && image.trim() !== '') {
        imgEl.src = 'images/' + image; // Change 'images/' to your correct folder
    } else {
        imgEl.src = 'https://via.placeholder.com/150?text=No+Image';
    }

    // Update other details
    document.getElementById('preview-name').textContent = name;
    document.getElementById('preview-description').textContent = description || 'No description available';
    document.getElementById('preview-price').textContent = parseFloat(price).toFixed(2);
}
// Calculate line total
function calculateTotalPrice() {
    const quantity = parseFloat(document.getElementById('quantity').value) || 0;
    const unitPrice = parseFloat(document.getElementById('unit-price').value) || 0;
    const total = quantity * unitPrice;
    document.getElementById('total-price').value = formatCurrency(total);
}

// Clear input fields
function clearInputFields() {
    document.getElementById('product-search').value = '';
    document.getElementById('selected-product').value = '';
    document.getElementById('product-id').value = '';
    document.getElementById('unit-price').value = '';
    document.getElementById('quantity').value = 1;
    document.getElementById('total-price').value = '₱0.00';
    document.getElementById('search-results').style.display = 'none';
    selectedProduct = null;
    
    // Reset preview
    document.getElementById('preview-image').src = 'https://via.placeholder.com/150?text=No+Image';
    document.getElementById('preview-name').textContent = 'No product selected';
    document.getElementById('preview-description').textContent = 'Select a product to view details';
    document.getElementById('preview-price').textContent = '0.00';
    
    document.getElementById('product-search').focus();
}

// Add product to transaction
document.getElementById('add-product-btn').addEventListener('click', function() {
    if (!selectedProduct) {
        alert('Please select a product first');
        return;
    }
    
    const quantity = parseFloat(document.getElementById('quantity').value);
    if (!quantity || quantity <= 0) {
        alert('Please enter a valid quantity');
        return;
    }
    
    // Create a form and submit it to add the product
    const form = document.createElement('form');
    form.method = 'post';
    form.style.display = 'none';
    
    const productIdInput = document.createElement('input');
    productIdInput.type = 'hidden';
    productIdInput.name = 'product_id';
    productIdInput.value = selectedProduct.id;
    form.appendChild(productIdInput);
    
    const quantityInput = document.createElement('input');
    quantityInput.type = 'hidden';
    quantityInput.name = 'quantity';
    quantityInput.value = quantity;
    form.appendChild(quantityInput);
    
    const addProductInput = document.createElement('input');
    addProductInput.type = 'hidden';
    addProductInput.name = 'add_product';
    addProductInput.value = '1';
    form.appendChild(addProductInput);
    
    document.body.appendChild(form);
    form.submit();
});

// Show discount modal
function showDiscountModal() {
    if (<?php echo empty($_SESSION['current_transaction']['items']) ? 'true' : 'false'; ?>) {
        alert('No products in transaction to apply discount');
        return;
    }
    
    document.getElementById('discount-modal').style.display = 'flex';
    document.getElementById('discount-percent').focus();
}

// Hide discount modal
function hideDiscountModal() {
    document.getElementById('discount-modal').style.display = 'none';
}

// Show payment modal
document.querySelector('button[name="process_payment"]').addEventListener('click', function(e) {
    if (<?php echo empty($_SESSION['current_transaction']['items']) ? 'true' : 'false'; ?>) {
        alert('No products in transaction');
        e.preventDefault();
        return;
    }
    
    // Show modal instead of submitting directly
    e.preventDefault();
    document.getElementById('total-amount').value = formatCurrency(<?php echo $_SESSION['current_transaction']['total'] ?? 0; ?>);
    document.getElementById('payment-modal').style.display = 'flex';
    document.getElementById('cash-received').focus();
});

// Hide payment modal
function hidePaymentModal() {
    document.getElementById('payment-modal').style.display = 'none';
}

// Calculate change in payment modal
document.getElementById('cash-received').addEventListener('input', function() {
    const cashReceived = parseFloat(this.value) || 0;
    const totalAmount = <?php echo $_SESSION['current_transaction']['total'] ?? 0; ?>;
    const change = cashReceived - totalAmount;
    
    document.getElementById('change-amount').value = formatCurrency(change);
    
    if (change < 0) {
        document.getElementById('change-amount').style.color = '#dc3545';
    } else {
        document.getElementById('change-amount').style.color = '#28a745';
    }
});

// Print receipt
function printReceipt() {
    window.open('receipt.php', '_blank');
}

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('quantity').addEventListener('input', calculateTotalPrice);
    document.getElementById('product-search').focus();
    
    // Update transaction totals from PHP session
    document.getElementById('subtotal-display').textContent = formatCurrency(<?php echo $_SESSION['current_transaction']['subtotal'] ?? 0; ?>);
    document.getElementById('discount-display').textContent = formatCurrency(<?php echo $_SESSION['current_transaction']['discount'] ?? 0; ?>);
    document.getElementById('total-display').textContent = formatCurrency(<?php echo $_SESSION['current_transaction']['total'] ?? 0; ?>);
});

// Close modals when clicking outside
window.addEventListener('click', function(event) {
    if (event.target.className === 'modal') {
        event.target.style.display = 'none';
    }
});
</script>
</body>
</html>