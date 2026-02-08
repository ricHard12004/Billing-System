<?php
ob_start();

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Initialize variables
$errors = [];
$successMsg = "";
$announcements = [];

// Role check
$allowed_roles = ['admin', 'cashier', 'staff'];
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], $allowed_roles)) {
    ob_end_clean(); // Clear buffer before redirect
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

// Handle AJAX delete request
if (isset($_POST['ajax_delete'])) {
    header('Content-Type: application/json');
    ob_clean(); // Clear output buffer to prevent output before JSON

    try {
        $delID = intval($_POST['ajax_delete']);

        // Check if announcement exists
        $stmt = $conn->prepare("SELECT image_filename FROM annou_cement_s WHERE id=?");
        $stmt->execute([$delID]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            echo json_encode(['status' => 'error', 'message' => 'Announcement not found']);
            exit;
        }

        // Delete image file if exists
        if ($row['image_filename']) {
            $imgPath = 'uploads/announcements/' . $row['image_filename'];
            if (file_exists($imgPath)) {
                if (!unlink($imgPath)) {
                    error_log("Failed to delete image: " . $imgPath);
                    echo json_encode(['status' => 'error', 'message' => 'Failed to delete image file']);
                    exit;
                }
            }
        }

        // Delete from database
        $deleteStmt = $conn->prepare("DELETE FROM annou_cement_s WHERE id=?");
        $deleteStmt->execute([$delID]);
        if ($deleteStmt->rowCount() == 0) {
            error_log("Database delete failed for ID: $delID");
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete from database']);
            exit;
        }

        echo json_encode(['status' => 'success', 'message' => 'Announcement deleted successfully']);
        exit;

    } catch (PDOException $e) {
        error_log("PDOException during delete: " . $e->getMessage());
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
        exit;
    }
}

// Handle form submission (Add new announcement)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $content = trim($_POST['content'] ?? '');
    $is_active = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 0;

    // Handle image upload
    $image_filename = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = 'uploads/announcements/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $fileTmp = $_FILES['image']['tmp_name'];
        $fileName = basename($_FILES['image']['name']);
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'gif'];

        if (in_array($fileExt, $allowedExts)) {
            $newFilename = uniqid('ann_', true) . '.' . $fileExt;
            $destPath = $uploadDir . $newFilename;

            if (move_uploaded_file($fileTmp, $destPath)) {
                $image_filename = $newFilename;
            } else {
                $errors[] = "Failed to upload image.";
            }
        } else {
            $errors[] = "Invalid image type. Only JPG, JPEG, PNG, GIF are allowed.";
        }
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("INSERT INTO annou_cement_s (content, image_filename, is_active, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())");
            $stmt->execute([$content, $image_filename, $is_active]);

            $_SESSION['success_message'] = "Announcement added successfully!";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        } catch (PDOException $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }

    if (!empty($errors)) {
        $_SESSION['errors'] = $errors;
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Fetch all announcements
try {
    $stmt = $conn->prepare("SELECT * FROM annou_cement_s ORDER BY created_at DESC");
    $stmt->execute();
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $errors[] = "Error fetching announcements: " . $e->getMessage();
}

// Check for session messages
if (isset($_SESSION['success_message'])) {
    $successMsg = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['errors'])) {
    $errors = $_SESSION['errors'];
    unset($_SESSION['errors']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Manage Announcements</title>
<!-- Bootstrap 5 & Font Awesome -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />

<style>
body {
  font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
  background: #f0f2f5;
}
h2 {
  font-size: 2rem;
  margin-bottom: 1rem;
}
.header {
  background: #0b513f;
  padding: 10px 20px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  color: #fff;
}
.header h2 {
  margin: 0;
}
.header img {
  height: 50px;
}
.container {
  max-width: 1800px;
  margin: 0 auto;
  padding: 20px;
  display: flex;
  flex-wrap: wrap;
  gap: 20px;
}

/* Form panel styles */
.form-panel {
  flex: 1;
  min-width: 350px;
}
.card {
  border-radius: 10px;
  box-shadow: 0 4px 6px rgba(0,0,0,0.05);
}
.card-header {
  background: #007bff;
  color: #fff;
  padding: 12px 20px;
  border-top-left-radius: 10px;
  border-top-right-radius: 10px;
  font-weight: 600;
}
.card-body {
  padding: 20px;
}
/* Products list styles */
.products-panel {
  flex: 2;
  min-width: 600px;
}
.search-container {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 20px;
  flex-wrap: wrap;
  gap: 10px;
}
.search-box {
  flex: 1;
  min-width: 200px;
}
.count-badge {
  background: linear-gradient(135deg, #28a745, #155724);
  color: #fff;
  padding: 8px 12px;
  border-radius: 20px;
  display: flex;
  align-items: center;
  gap: 8px;
  font-weight: 600;
}
.table-responsive {
  max-height: 60vh;
  overflow-y: auto;
}
.table {
  width: 100%;
  border-collapse: collapse;
}
.table th {
  background: #007bff;
  color: #fff;
  font-size: 0.8rem;
  padding: 10px;
  text-align: left;
  text-transform: uppercase;
}
.table td {
  padding: 10px;
  border-top: 1px solid #dee2e6;
  vertical-align: middle;
}
.product-img {
  width: 50px;
  height: 50px;
  object-fit: cover;
  border-radius: 4px;
  background: #f8f9fa;
  padding: 2px;
  border: 1px solid #dee2e6;
}
.btn {
  font-size: 0.9rem;
  padding: 6px 12px;
  border-radius: 4px;
}
</style>
</head>
<body>

<header class="header mb-4">
  <h2><i class="fas fa-bullhorn me-2"></i>Manage Announcements</h2>
  <img src="https://i.imgur.com/JYXG0Wu.png" alt="Logo" />
</header>

<div class="container">
  <!-- Left: Form -->
  <div class="form-panel mb-4">
    <div class="card">
      <div class="card-header">
        <span><i class="fas fa-plus"></i> Add Announcement</span>
      </div>
      <div class="card-body">
        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger mb-3">
            <ul class="mb-0">
              <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
        
        <?php if ($successMsg): ?>
          <div class="alert alert-success mb-3">
            <?= htmlspecialchars($successMsg) ?>
          </div>
        <?php endif; ?>
        
        <form method="POST" enctype="multipart/form-data" id="announcementForm" novalidate>
          <input type="hidden" name="action" value="add" />
          
          <div class="mb-3">
            <label class="form-label"><i class="fas fa-align-left"></i> Content</label>
            <textarea class="form-control" name="content" rows="3" required></textarea>
          </div>
          
          <div class="mb-3">
            <label class="form-label"><i class="fas fa-image"></i> Upload Image (optional)</label>
            <input type="file" class="form-control" name="image" accept="image/*" />
          </div>
          
          <div class="mb-3">
            <label class="form-label"><i class="fas fa-toggle-on"></i> Status</label>
            <select class="form-select" name="is_active">
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>
          </div>
          
          <div class="text-center mt-3">
            <button class="btn btn-success" type="submit"><i class="fas fa-save"></i> Save Announcement</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  
  <!-- Right: List of Announcements -->
  <div class="products-panel flex-fill" style="min-width: 600px;">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <div class="input-group" style="max-width: 300px;">
        <span class="input-group-text"><i class="fas fa-search"></i></span>
        <input type="text" class="form-control" id="searchInput" placeholder="Search..." />
      </div>
    </div>
    
    <?php if ($announcements): ?>
    <div class="table-responsive">
      <table class="table table-hover" id="productTable">
        <thead>
          <tr>
            <th>ID</th>
            <th>Image</th>
            <th>Content</th>
            <th>Created</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($announcements as $a): ?>
          <tr data-id="<?= $a['id'] ?>">
            <td><?= $a['id'] ?></td>
            <td>
              <?php if ($a['image_filename']): ?>
                <img src="uploads/announcements/<?= htmlspecialchars($a['image_filename']) ?>" class="product-img" />
              <?php else: ?>
                <span class="text-muted">No image</span>
              <?php endif; ?>
            </td>
            <td><?= htmlspecialchars($a['content']) ?></td>
            <td><?= date('M d, Y h:i A', strtotime($a['created_at'])) ?></td>
            <td>
              <span class="badge bg-<?= $a['is_active'] ? 'success' : 'secondary' ?>">
                <?= $a['is_active'] ? 'Active' : 'Inactive' ?>
              </span>
            </td>
            <td>
              <button class="btn btn-sm btn-outline-danger delete-btn" data-id="<?= $a['id'] ?>">
                <i class="fas fa-trash"></i> Delete
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="text-center py-4">
      <i class="fas fa-info-circle fa-3x mb-3"></i>
      <h5>No announcements found</h5>
      <p class="text-muted">Use the form to add new announcements.</p>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Search filter
  document.getElementById('searchInput').addEventListener('input', function() {
    const filter = this.value.toLowerCase();
    const tbody = document.querySelector('#productTable tbody');
    if (!tbody) return;
    Array.from(tbody.rows).forEach(row => {
      const text = Array.from(row.cells).slice(0, -1).map(td => td.textContent.toLowerCase()).join(' ');
      row.style.display = text.includes(filter) ? '' : 'none';
    });
  });

  // Delegate delete button clicks
  document.querySelector('#productTable tbody').addEventListener('click', function(e) {
    if (e.target.closest('.delete-btn')) {
      const btn = e.target.closest('.delete-btn');
      const id = btn.dataset.id;
      if (!confirm('Are you sure you want to delete this announcement?')) return;

      fetch('<?php echo $_SERVER['PHP_SELF']; ?>', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'ajax_delete=' + encodeURIComponent(id)
      })
      .then(response => response.json())
      .then(data => {
        if (data.status === 'success') {
          // Remove the row
          const row = document.querySelector(`tr[data-id="${id}"]`);
          if (row) row.remove();
          showAlert('Success', data.message, 'success');
        } else {
          showAlert('Error', data.message, 'danger');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showAlert('Error', 'Failed to delete announcement. Please try again.', 'danger');
      });
    }
  });

  function showAlert(title, message, type='success') {
    const container = document.createElement('div');
    container.className = `alert alert-${type} alert-dismissible fade show position-fixed bottom-0 end-0 m-3`;
    container.style.maxWidth = '400px';
    container.style.zIndex = '1050';
    container.innerHTML = `
      <strong>${title}!</strong> ${message}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    `;
    document.body.appendChild(container);
    setTimeout(() => {
      const bsAlert = bootstrap.Alert.getOrCreateInstance(container);
      bsAlert.close();
    }, 5000);
  }
</script>
</body>
</html>