<?php
session_start();
require_once 'db_connection.php'; // Your database connection file

// Check if user is logged in (add your authentication logic here)
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get all transactions from database
$transactions = [];
$query = "SELECT * FROM transactions ORDER BY transaction_date DESC";
$result = $conn->query($query);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
}

// Get transaction items for each transaction
foreach ($transactions as &$transaction) {
    $stmt = $conn->prepare("SELECT * FROM transaction_items WHERE transaction_id = ?");
    $stmt->bind_param("i", $transaction['transaction_id']);
    $stmt->execute();
    $itemsResult = $stmt->get_result();
    $transaction['items'] = $itemsResult->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction History - FM Hardware</title>
    <link rel="stylesheet" href="css/styles.css">
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 20px; }
        h1 { color: #045625; }
        .transaction { border: 1px solid #ddd; margin-bottom: 20px; padding: 15px; border-radius: 5px; }
        .transaction-header { display: flex; justify-content: space-between; margin-bottom: 10px; }
        .transaction-id { font-weight: bold; }
        .transaction-date { color: #666; }
        .transaction-total { font-weight: bold; color: #045625; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 8px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background-color: #f2f2f2; }
        .back-btn { display: inline-block; margin-bottom: 20px; padding: 8px 15px; background: #045625; color: white; text-decoration: none; border-radius: 4px; }
    </style>
</head>
<body>
    <a href="payments_content.php" class="back-btn">&larr; Back to POS</a>
    <h1>Transaction History</h1>
    
    <?php if (empty($transactions)): ?>
        <p>No transactions found.</p>
    <?php else: ?>
        <?php foreach ($transactions as $transaction): ?>
            <div class="transaction">
                <div class="transaction-header">
                    <span class="transaction-id">Transaction #<?= $transaction['transaction_id'] ?></span>
                    <span class="transaction-date"><?= date('M d, Y h:i A', strtotime($transaction['transaction_date'])) ?></span>
                    <span class="transaction-total">Total: ₱<?= number_format($transaction['total'], 2) ?></span>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Quantity</th>
                            <th>Unit Price</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transaction['items'] as $item): ?>
                            <tr>
                                <td>
                                    <?php 
                                    // Get product name
                                    $productStmt = $conn->prepare("SELECT productName FROM product WHERE productid = ?");
                                    $productStmt->bind_param("i", $item['product_id']);
                                    $productStmt->execute();
                                    $productResult = $productStmt->get_result();
                                    $product = $productResult->fetch_assoc();
                                    echo htmlspecialchars($product['productName'] ?? 'Unknown Product');
                                    ?>
                                </td>
                                <td><?= $item['quantity'] ?></td>
                                <td>₱<?= number_format($item['unit_price'], 2) ?></td>
                                <td>₱<?= number_format($item['total_price'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>