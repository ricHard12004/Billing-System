<?php
// Only start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if receipt data exists
if (!isset($_SESSION['last_receipt'])) {
    die("No receipt data found. Please complete a transaction first.");
}

$receipt = $_SESSION['last_receipt'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Receipt</title>
<style>
body {
    font-family: Arial, sans-serif;
    margin: 0;
    padding: 0;
}
.receipt {
    width: 80mm;
    margin: 0 auto;
    padding: 10px;
    font-size: 14px;
}
.store-info {
    text-align: center;
    margin-bottom: 10px;
}
.store-info h2 {
    margin: 5px 0;
    font-size: 18px;
}
.store-info p {
    margin: 3px 0;
    font-size: 12px;
}
.title {
    text-align: center;
    font-weight: bold;
    margin: 10px 0;
    font-size: 16px;
}
.date {
    text-align: center;
    margin-bottom: 10px;
    font-size: 12px;
}
table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 10px;
}
th, td {
    padding: 5px;
    border-bottom: 1px dashed #ccc;
    text-align: left;
}
th {
    font-weight: bold;
}
td.qty, td.price, td.total {
    text-align: right;
}
.totals {
    margin-top: 10px;
}
.totals div {
    display: flex;
    justify-content: space-between;
    padding: 3px 0;
}
.label {
    font-weight: bold;
}
footer {
    text-align: center;
    margin-top: 15px;
    font-size: 12px;
}
hr {
    border: none;
    border-top: 1px dashed #ccc;
    margin: 10px 0;
}
</style>
<script>
window.onload = function() {
    window.print();
    setTimeout(function() {
        window.close();
    }, 1000);
};
</script>
</head>
<body>
<div class="receipt">
    <!-- Store Header -->
    <div class="store-info">
        <h2>Hardware Haven</h2>
        <p>789 Tool Lane, Buildtown</p>
        <p>Phone: (555) 987-6543</p>
    </div>
    <hr />
    <!-- Receipt Title and Date -->
    <div class="title">RECEIPT</div>
    <div class="date">Date: <?php echo htmlspecialchars($receipt['datetime']); ?></div>
    
    <!-- Itemized List -->
    <table>
        <thead>
            <tr>
                <th>Item</th>
                <th class="qty">Qty</th>
                <th class="price">Price</th>
                <th class="total">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($receipt['items'] as $item): ?>
            <tr>
                <td><?php echo htmlspecialchars($item['name']); ?></td>
                <td class="qty"><?php echo $item['quantity']; ?></td>
                <td class="price"><?php echo number_format($item['unit_price'], 2); ?></td>
                <td class="total"><?php echo number_format($item['total_price'], 2); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <!-- Totals -->
    <div class="totals">
        <div>
            <span class="label">Subtotal:</span>
            <span><?php echo number_format($receipt['subtotal'], 2); ?></span>
        </div>
        <div>
            <span class="label">Discount:</span>
            <span>-<?php echo number_format($receipt['discount'], 2); ?></span>
        </div>
        <div>
            <span class="label">Total Due:</span>
            <span><?php echo number_format($receipt['total'], 2); ?></span>
        </div>
        <div>
            <span class="label">Cash:</span>
            <span><?php echo number_format($receipt['cash_received'], 2); ?></span>
        </div>
        <div>
            <span class="label">Change:</span>
            <span><?php echo number_format($receipt['change'], 2); ?></span>
        </div>
    </div>
    
    <hr />
    <!-- Thank you message -->
    <footer>
        Thank you for shopping with us!<br/>
        We appreciate your business.
    </footer>
</div>
</body>
</html>