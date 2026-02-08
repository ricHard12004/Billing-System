<?php
require_once 'db_connection.php';

$orderId = $_GET['order_id'];

// Get order details
$order = $conn->query("SELECT * FROM orders WHERE OrderID = $orderId")->fetch_assoc();

// Get order items
$items = $conn->query("
    SELECT oi.*, p.productName, p.description 
    FROM order_item oi 
    JOIN product p ON oi.productID = p.productid 
    WHERE oi.OrderID = $orderId
");

// Calculate subtotal
$subtotal = $order['totalPrice'];
$taxRate = 0.12; // 12% tax
$taxAmount = $subtotal * $taxRate;
$totalAmount = $subtotal + $taxAmount;
?>

<div data-order-id="<?php echo $orderId; ?>">
    <div style="display: flex; justify-content: space-between; margin-bottom: 20px;">
        <div>
            <h3>Order #<?php echo $orderId; ?></h3>
            <p><strong>Date:</strong> <?php echo date('F j, Y', strtotime($order['orderDate'])); ?></p>
            <p><strong>Status:</strong> <span class="status-<?php echo strtolower($order['status']); ?>">
                <?php echo $order['status']; ?>
            </span></p>
        </div>
        <div>
            <h3>Customer Information</h3>
            <p><strong>Name:</strong> <?php echo htmlspecialchars($order['customerFullName']); ?></p>
            <p><strong>Contact:</strong> <?php echo htmlspecialchars($order['contactNumber'] ?? 'N/A'); ?></p>
            <p><strong>Email:</strong> <?php echo htmlspecialchars($order['email'] ?? 'N/A'); ?></p>
        </div>
    </div>

    <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px;">
        <thead>
            <tr style="background-color: #f8f9fa;">
                <th style="padding: 10px; text-align: left; border-bottom: 1px solid #ddd;">Product</th>
                <th style="padding: 10px; text-align: center; border-bottom: 1px solid #ddd;">Qty</th>
                <th style="padding: 10px; text-align: right; border-bottom: 1px solid #ddd;">Unit Price</th>
                <th style="padding: 10px; text-align: right; border-bottom: 1px solid #ddd;">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($item = $items->fetch_assoc()): ?>
                <tr>
                    <td style="padding: 10px; border-bottom: 1px solid #ddd;">
                        <strong><?php echo htmlspecialchars($item['productName']); ?></strong><br>
                        <small><?php echo htmlspecialchars($item['description']); ?></small>
                    </td>
                    <td style="padding: 10px; text-align: center; border-bottom: 1px solid #ddd;"><?php echo $item['quantity']; ?></td>
                    <td style="padding: 10px; text-align: right; border-bottom: 1px solid #ddd;">₱<?php echo number_format($item['unit_price'], 2); ?></td>
                    <td style="padding: 10px; text-align: right; border-bottom: 1px solid #ddd;">₱<?php echo number_format($item['quantity'] * $item['unit_price'], 2); ?></td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <div style="margin-left: auto; width: 300px;">
        <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
            <span>Subtotal:</span>
            <span>₱<?php echo number_format($subtotal, 2); ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; margin-bottom: 5px;">
            <span>Tax (12%):</span>
            <span>₱<?php echo number_format($taxAmount, 2); ?></span>
        </div>
        <div style="display: flex; justify-content: space-between; font-weight: bold; font-size: 1.1em; border-top: 1px solid #ddd; padding-top: 10px; margin-top: 10px;">
            <span>Total Amount:</span>
            <span>₱<?php echo number_format($totalAmount, 2); ?></span>
        </div>
    </div>

    <?php if (!empty($order['notes'])): ?>
        <div style="margin-top: 20px; padding: 10px; background-color: #f8f9fa; border-radius: 4px;">
            <h4>Order Notes</h4>
            <p><?php echo htmlspecialchars($order['notes']); ?></p>
        </div>
    <?php endif; ?>
</div>