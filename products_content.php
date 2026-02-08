<?php
// Start output buffering and session
ob_start();
if (session_status() == PHP_SESSION_NONE) session_start();

// Role check
$allowed_roles = ['admin', 'cashier', 'staff'];
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], $allowed_roles)) {
    ob_end_clean();
    header("Location: unauthorized.php");
    exit;
}

// Database connection
try {
    $conn = new PDO('mysql:host=localhost;dbname=fm_hardware_billing', 'root', '');
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('DB Connection failed: ' . $e->getMessage());
}

$errors = [];
$successMsg = "";
$redirectNeeded = false;

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Delete product
    if (isset($_POST['delete'])) {
        $delID = intval($_POST['delete']);
        try {
            // Fetch current image to delete
            $stmt = $conn->prepare("SELECT productImage FROM product WHERE productID=?");
            $stmt->execute([$delID]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && $row['productImage']) {
                $imgPath = 'uploads/products/' . $row['productImage'];
                if (file_exists($imgPath)) unlink($imgPath);
            }
            // Delete record
            $stmt = $conn->prepare("DELETE FROM product WHERE productID=?");
            $stmt->execute([$delID]);
            $successMsg = "Product deleted.";
            $redirectNeeded = true;
        } catch (PDOException $e) {
            $errors[] = "Error deleting product: " . $e->getMessage();
        }
    }

    // Add or Update product
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        $productID = isset($_POST['productID']) ? intval($_POST['productID']) : null;
        $productName = trim($_POST['productName']);
        $description = trim($_POST['description']);
        $unit_price = floatval($_POST['unit_price']);

        // Validation
        if (empty($productName)) $errors[] = "Product name is required.";
        if ($unit_price <= 0) $errors[] = "Unit price must be greater than zero.";

        // Handle image upload
        $productImage = null;
        if (isset($_FILES['productImage']) && $_FILES['productImage']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = 'uploads/products/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $fileTmp = $_FILES['productImage']['tmp_name'];
            $fileName = basename($_FILES['productImage']['name']);
            $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'gif'];

            if (in_array($fileExt, $allowedExts)) {
                $newFilename = uniqid('prod_', true) . '.' . $fileExt;
                $destPath = $uploadDir . $newFilename;
                if (move_uploaded_file($fileTmp, $destPath)) {
                    $productImage = $newFilename;
                } else {
                    $errors[] = "Failed to move uploaded image.";
                }
            } else {
                $errors[] = "Invalid image type. Only JPG, JPEG, PNG, GIF are allowed.";
            }
        }

        if (empty($errors)) {
            try {
                if ($action === 'add') {
                    $stmt = $conn->prepare("INSERT INTO product (productImage, productName, description, unit_price) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$productImage, $productName, $description, $unit_price]);
                    $successMsg = "Product added.";
                    $redirectNeeded = true;
                } elseif ($action === 'update' && $productID) {
                    // Handle old image deletion if new one uploaded
                    if ($productImage) {
                        $stmt = $conn->prepare("SELECT productImage FROM product WHERE productID=?");
                        $stmt->execute([$productID]);
                        $old = $stmt->fetch(PDO::FETCH_ASSOC);
                        if ($old && $old['productImage']) {
                            $oldPath = 'uploads/products/' . $old['productImage'];
                            if (file_exists($oldPath)) unlink($oldPath);
                        }
                        $stmt = $conn->prepare("UPDATE product SET productImage=?, productName=?, description=?, unit_price=? WHERE productID=?");
                        $stmt->execute([$productImage, $productName, $description, $unit_price, $productID]);
                    } else {
                        $stmt = $conn->prepare("UPDATE product SET productName=?, description=?, unit_price=? WHERE productID=?");
                        $stmt->execute([$productName, $description, $unit_price, $productID]);
                    }
                    $successMsg = "Product updated.";
                    $redirectNeeded = true;
                }
            } catch (PDOException $e) {
                $errors[] = "Error: " . $e->getMessage();
            }
        }
    }
}

// Fetch product for editing if needed
$editProduct = null;
if (isset($_POST['edit'])) {
    $editID = intval($_POST['edit']);
    $stmt = $conn->prepare("SELECT * FROM product WHERE productID=?");
    $stmt->execute([$editID]);
    $editProduct = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Fetch all products once
try {
    $stmt = $conn->prepare("SELECT * FROM product ORDER BY productID DESC");
    $stmt->execute();
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $errors[] = "Error fetching products: " . $e->getMessage();
    $products = [];
}
$total_products = count($products);

// Redirect after add/update/delete
if ($redirectNeeded && !headers_sent()) {
    ob_end_clean();
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Product Management</title>
<!-- Bootstrap CSS & Font Awesome -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />

<style>
:root {
    --primary-color: #0b513f;
    --secondary-color: #007bff;
    --success-color: #28a745;
    --danger-color: #dc3545;
    --light-color: #f8f9fa;
    --dark-color: #343a40;
}

/* Body and layout */
body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background-color: #f5f7fa;
    display: flex;
    flex-direction: column;
    min-height: 100vh;
    margin: 0;
    color: #333;
}

/* Header styles */
.header {
    background-color: var(--primary-color);
    padding: 15px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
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

/* Main container layout */
.main-container {
    display: flex;
    flex: 1;
    padding: 20px;
    gap: 20px;
    max-width: 1800px;
    margin: 0 auto;
    width: 100%;
}

/* Responsive adjustments */
@media (max-width: 992px) {
    .main-container {
        flex-direction: column;
    }
    .header {
        flex-direction: column;
        align-items: center;
        text-align: center;
    }
    .header-left {
        justify-content: center;
        margin-bottom: 10px;
    }
}

/* Form panel styles */
.form-panel {
    flex: 1;
    min-width: 350px;
    max-width: 450px;
}

/* Card styling */
.form-card {
    height: 100%;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
    border: none;
}

/* Card header */
.card-header {
    background-color: var(--secondary-color);
    color: #fff;
    border-top-left-radius: 10px !important;
    border-top-right-radius: 10px !important;
    padding: 15px 20px;
    font-weight: 600;
}

/* Card body */
.card-body {
    padding: 25px;
    overflow-y: auto;
}

/* Products panel styles, make container smaller and wider */
.products-panel {
    flex: 2;
    display: flex;
    flex-direction: column;
    min-width: 0;
    /* To make the side smaller and wider */
    max-width: 100%; /* ensure it doesn't grow too much */
}

/* Search container styles */
.search-container {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    gap: 15px;
    flex-wrap: wrap;
}

/* Search box styles */
.search-box {
    flex: 1;
    min-width: 250px;
    max-width: 400px;
}

/* Search input group styles */
.search-box .input-group-text {
    background-color: var(--secondary-color);
    border-color: var(--secondary-color);
}

/* Count badge styles */
.count-badge {
    background: linear-gradient(135deg, var(--success-color), #155724);
    color: #fff;
    padding: 8px 15px;
    border-radius: 25px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
    white-space: nowrap;
}

/* Products table container, make it smaller and wider */
.products-table-container {
    flex: 1;
    background-color: #fff;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    /* Reduce width for smaller side panel, but ensure full width inside container */
    /* You can control width via flex-basis if needed, but flex:1 is fine */
}

/* Table responsiveness */
.table-responsive {
    flex: 1;
    overflow: auto;
}

/* Table styles */
.table {
    margin-bottom: 0;
}

.table th {
    background-color: var(--secondary-color);
    color: #fff;
    font-weight: 500;
    padding: 12px 15px;
    text-transform: uppercase;
    font-size: 0.8em;
    letter-spacing: 0.5px;
}

.table td {
    padding: 12px 15px;
    vertical-align: middle;
}

.table tr:hover {
    background-color: rgba(0, 123, 255, 0.05);
}

/* Product image styles */
.product-img {
    width: 50px;
    height: 50px;
    object-fit: contain;
    border-radius: 5px;
    background-color: #f8f9fa;
    padding: 2px;
    border: 1px solid #dee2e6;
}

/* Form labels and controls */
.form-label {
    font-weight: 500;
    margin-bottom: 5px;
    color: #495057;
}

.form-control, .form-select {
    border-radius: 5px;
    padding: 10px 15px;
    border: 1px solid #ced4da;
    transition: all 0.3s;
}

.form-control:focus, .form-select:focus {
    border-color: var(--secondary-color);
    box-shadow: 0 0 0 0.25rem rgba(0, 123, 255, 0.25);
}

/* Buttons styles */
.btn {
    border-radius: 5px;
    padding: 10px 20px;
    font-weight: 500;
    transition: all 0.3s;
}

/* Primary button */
.btn-primary {
    background-color: var(--secondary-color);
    border-color: var(--secondary-color);
}
.btn-primary:hover {
    background-color: #0069d9;
    border-color: #0062cc;
}

/* Outline success button */
.btn-outline-success {
    color: var(--success-color);
    border-color: var(--success-color);
}
.btn-outline-success:hover {
    background-color: var(--success-color);
    color: #fff;
}

/* Outline danger button */
.btn-outline-danger {
    color: var(--danger-color);
    border-color: var(--danger-color);
}
.btn-outline-danger:hover {
    background-color: var(--danger-color);
    color: #fff;
}

/* Action buttons container */
.action-buttons {
    display: flex;
    gap: 8px;
}

/* Alerts styling */
.alert {
    position: fixed;
    bottom: 20px;
    right: 20px;
    z-index: 1050;
    min-width: 300px;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

/* Empty state styling */
.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    color: #6c757d;
}
.empty-state i {
    font-size: 3rem;
    margin-bottom: 15px;
    opacity: 0.5;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .card-body {
        padding: 15px;
    }
    .table th, .table td {
        padding: 8px 10px;
    }
    .product-img {
        width: 40px;
        height: 40px;
    }
}
</style>
</head>
<body>

<!-- HEADER -->
<header class="header">
  <div class="header-left">
    <i class="fas fa-boxes fa-2x"></i>
    <h2>Product Management</h2>
  </div>
  <div class="header-logo">
    <img src="https://i.imgur.com/JYXG0Wu.png" alt="Company Logo" />
  </div>
</header>

<!-- Main Content -->
<div class="main-container">

  <!-- Left Panel: Form -->
  <div class="form-panel">
    <div class="card form-card">
      <div class="card-header">
        <h4 class="mb-0"><i class="fas fa-<?= $editProduct ? 'edit' : 'plus' ?> me-2"></i> <?= $editProduct ? 'Edit' : 'Add' ?> Product</h4>
      </div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data" class="d-flex flex-column gap-3">
          <input type="hidden" name="action" value="<?= $editProduct ? 'update' : 'add' ?>">
          <?php if ($editProduct): ?>
            <input type="hidden" name="productID" value="<?= $editProduct['productID'] ?>">
          <?php endif; ?>
          
          <div class="form-group">
            <label class="form-label">Product Name</label>
            <input type="text" class="form-control" name="productName" required 
                   value="<?= htmlspecialchars($editProduct['productName'] ?? '') ?>">
          </div>
          
          <div class="form-group">
            <label class="form-label">Description</label>
            <textarea class="form-control" name="description" rows="3"><?= htmlspecialchars($editProduct['description'] ?? '') ?></textarea>
          </div>
          
          <div class="form-group">
            <label class="form-label">Unit Price</label>
            <div class="input-group">
              <span class="input-group-text">₱</span>
              <input type="number" step="0.01" min="0.01" class="form-control" name="unit_price" required 
                     value="<?= htmlspecialchars($editProduct['unit_price'] ?? '') ?>">
            </div>
          </div>
          
          <div class="form-group">
            <label class="form-label">Product Image</label>
            <input type="file" class="form-control" name="productImage" accept="image/*" />
            <?php if ($editProduct && $editProduct['productImage']): ?>
              <div class="mt-3">
                <small class="text-muted">Current Image:</small>
                <div class="mt-2">
                  <img src="uploads/products/<?= htmlspecialchars($editProduct['productImage']) ?>" 
                       class="product-img img-thumbnail" />
                </div>
              </div>
            <?php endif; ?>
          </div>
          
          <button type="submit" class="btn btn-primary mt-3">
            <i class="fas fa-save me-2"></i> <?= $editProduct ? 'Update' : 'Add' ?> Product
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- Right Panel: Products List -->
  <div class="products-panel">
    <!-- Search & Count -->
    <div class="search-container">
      <div class="input-group search-box">
        <span class="input-group-text">
          <i class="fas fa-search"></i>
        </span>
        <input type="text" id="searchInput" class="form-control" placeholder="Search products..." />
      </div>
      
      <div class="count-badge">
        <i class="fas fa-box-open"></i>
        <span id="totalCount"><?= $total_products ?></span>
        <span>Products</span>
      </div>
    </div>

    <!-- Products Table -->
    <div class="products-table-container">
      <?php if ($products): ?>
        <div class="table-responsive">
          <table class="table table-hover" id="productTable">
            <thead>
              <tr>
                <th>ID</th>
                <th>Image</th>
                <th>Name</th>
                <th>Price</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($products as $product): ?>
              <tr>
                <td><?= $product['productID'] ?></td>
                <td>
                  <?php if ($product['productImage']): ?>
                    <img src="uploads/products/<?= htmlspecialchars($product['productImage']) ?>" class="product-img" />
                  <?php else: ?>
                    <span class="text-muted">No image</span>
                  <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($product['productName']) ?></td>
                <td>₱<?= number_format($product['unit_price'], 2) ?></td>
                <td>
                  <div class="action-buttons">
                    <form method="POST" class="d-inline">
                      <input type="hidden" name="edit" value="<?= $product['productID'] ?>">
                      <button class="btn btn-sm btn-outline-success" title="Edit" type="submit">
                        <i class="fas fa-edit"></i>
                      </button>
                    </form>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this product?');">
                      <input type="hidden" name="delete" value="<?= $product['productID'] ?>">
                      <button class="btn btn-sm btn-outline-danger" title="Delete" type="submit">
                        <i class="fas fa-trash"></i>
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <i class="fas fa-box-open fa-3x"></i>
          <h5>No products found</h5>
          <p class="text-muted">Add your first product using the form</p>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Flash Messages -->
<?php if ($errors): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
  <strong>Error!</strong>
  <ul class="mb-0">
    <?php foreach ($errors as $error): ?>
      <li><?= htmlspecialchars($error) ?></li>
    <?php endforeach; ?>
  </ul>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<?php if ($successMsg): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
  <strong>Success!</strong> <?= htmlspecialchars($successMsg) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Live search filtering
  document.getElementById('searchInput').addEventListener('input', function() {
    const filter = this.value.toLowerCase();
    const tbody = document.querySelector('#productTable tbody');
    if (!tbody) return;
    
    const rows = Array.from(tbody.rows);
    let visibleCount = 0;
    
    rows.forEach(row => {
      const text = Array.from(row.cells)
        .slice(0, -1) // Exclude actions column
        .map(td => td.textContent.toLowerCase())
        .join(' ');
      
      if (text.includes(filter)) {
        row.style.display = '';
        visibleCount++;
      } else {
        row.style.display = 'none';
      }
    });
    
    document.getElementById('totalCount').textContent = visibleCount;
  });
  
  // Auto-dismiss alerts after 5 seconds
  setTimeout(() => {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
      const bsAlert = new bootstrap.Alert(alert);
      bsAlert.close();
    });
  }, 5000);
</script>
</body>
</html>