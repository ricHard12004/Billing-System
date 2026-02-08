<?php
// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database connection
$servername = "localhost";
$username = "admin";
$password = "@fmadmin1234";
$dbname = "fm_hardware_billing";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch pending orders
$pendingOrders = $conn->query("
    SELECT o.*, COUNT(oi.order_item_id) as item_count 
    FROM orders o
    LEFT JOIN order_items oi ON o.OrderID = oi.OrderID
    WHERE o.status != 'Completed'
    GROUP BY o.OrderID
    ORDER BY o.orderDate DESC
");

// Fetch completed orders
$completedOrders = $conn->query("
    SELECT o.*, COUNT(oi.order_item_id) as item_count 
    FROM orders o
    LEFT JOIN order_items oi ON o.OrderID = oi.OrderID
    WHERE o.status = 'Completed'
    GROUP BY o.OrderID
    ORDER BY o.orderDate DESC
    LIMIT 10
");

// Handle POST for status update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_status'])) {
        $orderId = $_POST['order_id'];
        $newStatus = $_POST['new_status'];
        // Update order status
        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE OrderID = ?");
        $stmt->bind_param("si", $newStatus, $orderId);
        $stmt->execute();
        if ($newStatus === 'Completed') {
            generateInvoice($orderId, $conn);
        }
        $_SESSION['message'] = "Order status updated successfully!";
        header("Location: invoices_content.php");
        exit();
    }
}

// Function to generate invoice PDF (unchanged)
function generateInvoice($orderId, $conn) {
    require_once('tcpdf/tcpdf.php');
    // Your existing invoice generation code...
    // For brevity, assume the code is the same as your original
}

// End PHP, start HTML
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>FM Hardware - Invoices</title>
<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css"/>
<style>
  /* Reset and basic styles */
  * {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: 'Arial', sans-serif;
  }
  body {
    background-color: #f5f5f5;
  }

  /* Container for the two side-by-side sections */
  .landscape-container {
    display: flex;
    flex-direction: row; /* landscape layout */
    gap: 20px;
    padding: 20px;
  }

  /* Each container styles */
  .table-section {
    flex: 1;
    display: flex;
    flex-direction: column;
    background-color: #fff;
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    padding: 15px;
    overflow: hidden; /* prevent scrollbars inside container */
  }

  /* Header styles inside each section */
  .section-header {
    margin-bottom: 10px;
    font-size: 1.2rem;
    font-weight: bold;
    color: #045625;
    display: flex;
    align-items: center;
    gap: 8px;
  }

  /* Table styles */
  table {
    width: 100%;
    border-collapse: collapse;
  }
  th, td {
    padding: 12px 15px;
    border-bottom: 1px solid #ddd;
    text-align: left;
  }
  th {
    background-color: #f8f9fa;
    font-weight: bold;
  }
  tr:hover {
    background-color: #f9f9f9;
  }

  /* Status labels */
  .status-pending { color: #e67e22; font-weight: bold; }
  .status-processing { color: #3498db; font-weight: bold; }
  .status-completed { color: #2ecc71; font-weight: bold; }
  .status-cancelled { color: #e74c3c; font-weight: bold; }

  /* Buttons style */
  .btn {
    padding: 8px 12px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 0.9rem;
    margin-right: 5px;
  }
  .btn-primary { background-color: #045625; color: #fff; }
  .btn-primary:hover { background-color: #0b6b2b; }
  .btn-secondary { background-color: #6c757d; color: #fff; }
  .btn-secondary:hover { background-color: #5a6268; }
  .btn-sm { padding: 5px 8px; font-size: 0.8rem; }

  /* Message styles */
  .message {
    padding: 10px 15px;
    margin-bottom: 15px;
    border-radius: 4px;
  }
  .message-success { background-color: #d4edda; color: #155724; }
  .message-error { background-color: #f8d7da; color: #721c24; }

  /* Modal styles (your existing modal code) */
  /* ... (keep your modal styles here if any) ... */
</style>
</head>
<body>

<!-- Optional: display session message -->
<?php if (isset($_SESSION['message'])): ?>
  <div class="message message-success"><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></div>
<?php endif; ?>

<!-- Main layout with two containers -->
<div class="landscape-container">
  <!-- Pending Orders -->
  <div class="table-section" id="pending-orders-section">
    <div class="section-header">
      <i class="fas fa-clock"></i> Pending Orders
    </div>
    <?php if ($pendingOrders && $pendingOrders->num_rows > 0): ?>
      <table>
        <thead>
          <tr>
            <th>Order ID</th>
            <th>Customer</th>
            <th>Date</th>
            <th>Items</th>
            <th>Total</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php while ($order = $pendingOrders->fetch_assoc()): ?>
          <tr>
            <td>#<?php echo $order['OrderID']; ?></td>
            <td><?php echo htmlspecialchars($order['customerFullName']); ?></td>
            <td><?php echo date('M j, Y', strtotime($order['orderDate'])); ?></td>
            <td><?php echo $order['item_count']; ?></td>
            <td>₱<?php echo number_format($order['totalPrice'], 2); ?></td>
            <td>
              <span class="status-<?php echo strtolower($order['status']); ?>">
                <?php echo $order['status']; ?>
              </span>
            </td>
            <td>
              <button class="btn btn-primary btn-sm" onclick="showStatusModal(<?php echo $order['OrderID']; ?>, '<?php echo $order['status']; ?>')">
                <i class="fas fa-edit"></i> Update
              </button>
              <a href="order_details.php?id=<?php echo $order['OrderID']; ?>" class="btn btn-secondary btn-sm">
                <i class="fas fa-eye"></i> View
              </a>
            </td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p>No pending orders found.</p>
    <?php endif; ?>
  </div>

  <!-- Completed Orders -->
  <div class="table-section" id="completed-orders-section">
    <div class="section-header">
      <i class="fas fa-check-circle"></i> Completed Orders & Invoices
    </div>
    <?php if ($completedOrders && $completedOrders->num_rows > 0): ?>
      <table>
        <thead>
          <tr>
            <th>Invoice #</th>
            <th>Customer</th>
            <th>Date</th>
            <th>Items</th>
            <th>Total</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php while ($order = $completedOrders->fetch_assoc()): ?>
          <tr>
            <td>#<?php echo $order['OrderID']; ?></td>
            <td><?php echo htmlspecialchars($order['customerFullName']); ?></td>
            <td><?php echo date('M j, Y', strtotime($order['orderDate'])); ?></td>
            <td><?php echo $order['item_count']; ?></td>
            <td>₱<?php echo number_format($order['totalPrice'], 2); ?></td>
            <td>
              <span class="status-completed"><?php echo $order['status']; ?></span>
            </td>
            <td>
              <?php if (!empty($order['invoice_path'])): ?>
                <a href="<?php echo $order['invoice_path']; ?>" class="btn btn-primary btn-sm" target="_blank">
                  <i class="fas fa-file-pdf"></i> View Invoice
                </a>
              <?php else: ?>
                <span class="badge badge-info">Processing</span>
              <?php endif; ?>
              <a href="order_details.php?id=<?php echo $order['OrderID']; ?>" class="btn btn-secondary btn-sm">
                <i class="fas fa-eye"></i> View
              </a>
            </td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p>No completed orders found.</p>
    <?php endif; ?>
  </div>
</div>

        <!-- Completed Orders Section -->
        <div class="card">
            <h2><i class="fas fa-check-circle"></i> Completed Orders & Invoices</h2>
            <?php if ($completedOrders->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Customer</th>
                            <th>Date</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($order = $completedOrders->fetch_assoc()): ?>
                            <tr>
                                <td>#<?php echo $order['OrderID']; ?></td>
                                <td><?php echo htmlspecialchars($order['customerFullName']); ?></td>
                                <td><?php echo date('M j, Y', strtotime($order['orderDate'])); ?></td>
                                <td><?php echo $order['item_count']; ?></td>
                                <td>₱<?php echo number_format($order['totalPrice'], 2); ?></td>
                                <td>
                                    <span class="status-completed">
                                        <?php echo $order['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($order['invoice_path'])): ?>
                                        <a href="<?php echo $order['invoice_path']; ?>" class="btn btn-primary btn-sm" target="_blank">
                                            <i class="fas fa-file-pdf"></i> View Invoice
                                        </a>
                                    <?php else: ?>
                                        <span class="badge badge-info">Processing</span>
                                    <?php endif; ?>
                                    <a href="order_details.php?id=<?php echo $order['OrderID']; ?>" class="btn btn-secondary btn-sm">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No completed orders found.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status Update Modal -->
    <div id="statusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">Update Order Status</div>
                <span class="close-modal" onclick="hideStatusModal()">&times;</span>
            </div>
            <form method="post" id="statusForm">
                <input type="hidden" name="order_id" id="modalOrderId">
                <div class="form-group">
                    <label for="new_status">New Status</label>
                    <select name="new_status" id="new_status" class="form-control" required>
                        <option value="Pending">Pending</option>
                        <option value="Processing">Processing</option>
                        <option value="Completed">Completed</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="hideStatusModal()">Cancel</button>
                    <button type="submit" name="update_status" class="btn btn-primary">Update Status</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Invoice Details Modal -->
    <div id="invoiceModal" class="modal">
        <div class="modal-content" style="max-width: 800px;">
            <div class="modal-header">
                <div class="modal-title">Invoice Details</div>
                <span class="close-modal" onclick="hideInvoiceModal()">&times;</span>
            </div>
            <div id="invoiceModalContent">
                <!-- Content will be loaded via AJAX -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="hideInvoiceModal()">Close</button>
                <button type="button" id="printInvoiceBtn" class="btn btn-primary" onclick="printInvoice()">
                    <i class="fas fa-print"></i> Print Invoice
                </button>
                <button type="button" id="emailInvoiceBtn" class="btn btn-primary" onclick="emailInvoice()">
                    <i class="fas fa-envelope"></i> Email to Customer
                </button>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // Show status modal
        function showStatusModal(orderId, currentStatus) {
            document.getElementById('modalOrderId').value = orderId;
            document.getElementById('new_status').value = currentStatus;
            document.getElementById('statusModal').style.display = 'flex';
        }
        
        // Hide status modal
        function hideStatusModal() {
            document.getElementById('statusModal').style.display = 'none';
        }
        
        // Show invoice modal and load content via AJAX
        function showInvoiceModal(orderId) {
            $.ajax({
                url: 'get_order_details.php',
                type: 'GET',
                data: { order_id: orderId },
                success: function(response) {
                    $('#invoiceModalContent').html(response);
                    $('#invoiceModal').css('display', 'flex');
                },
                error: function() {
                    alert('Error loading order details');
                }
            });
        }
        
        // Hide invoice modal
        function hideInvoiceModal() {
            document.getElementById('invoiceModal').style.display = 'none';
        }
        
        // Print invoice
        function printInvoice() {
            const orderId = $('#invoiceModalContent').data('order-id');
            window.open('print_invoice.php?order_id=' + orderId, '_blank');
        }
        
        // Email invoice
        function emailInvoice() {
            const orderId = $('#invoiceModalContent').data('order-id');
            $.ajax({
                url: 'email_invoice.php',
                type: 'POST',
                data: { order_id: orderId },
                success: function(response) {
                    alert('Invoice has been sent to the customer!');
                },
                error: function() {
                    alert('Error sending email');
                }
            });
        }
        
        // Close modal when clicking outside
        window.addEventListener('click', function(event) {
            if (event.target.className === 'modal') {
                hideStatusModal();
                hideInvoiceModal();
            }
        });
        
        // Auto-refresh the page every 60 seconds to check for new orders
        setTimeout(function() {
            location.reload();
        }, 60000);
    </script>
</body>
</html>