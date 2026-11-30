<?php

require_once '../config/bootstrap.php';
requireAdmin();

$message = '';
$error = '';

$showProductForm = isset($_GET['add']) || isset($_GET['edit']);

$categories = [
    'Building Toys',
    'Educational Toys',
    'Remote Control Toys',
    'Dolls & Accessories',
    'Board Games',
    'Outdoor Toys',
    'Art & Creativity'
];

$ageGroups = [
    '0-2 years',
    '2-5 years',
    '3-8 years',
    '5-10 years',
    '6-12 years',
    '12+ years'
];

// Safely upload a product image.
function uploadProductImage($file): string
{
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Image upload failed.');
    }

    if ($file['size'] > 3 * 1024 * 1024) {
        throw new Exception('Image must be smaller than 3 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        throw new Exception('Only JPG, PNG and WEBP images are allowed.');
    }

    $folder = dirname(__DIR__) . '/uploads/products/';

    if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
        throw new Exception('Unable to create image folder.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];

    if (!move_uploaded_file($file['tmp_name'], $folder . $filename)) {
        throw new Exception('Unable to save product image.');
    }

    return 'uploads/products/' . $filename;
}

// Delete only files belonging to our product upload folder.
function deleteProductImage($path): void
{
    if (strpos($path, 'uploads/products/') !== 0) {
        return;
    }

    $base = realpath(dirname(__DIR__) . '/uploads/products');
    $file = realpath(dirname(__DIR__) . '/' . $path);

    if (
        $base !== false &&
        $file !== false &&
        strpos($file, $base . DIRECTORY_SEPARATOR) === 0 &&
        is_file($file)
    ) {
        unlink($file);
    }
}

function productImageSrc($path): string
{
    if (strpos($path, 'uploads/products/') === 0) {
        return '../' . $path;
    }

    return $path;
}
// Handle product actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $action = $_POST['action'] ?? '';
    if (in_array($action, ['add', 'update'], true)) {
    $showProductForm = true;
}

    try {

        // ADD PRODUCT
        if ($action === 'add' || $action === 'update') {

            $id = (int)($_POST['product_id'] ?? 0);

            $name = trim($_POST['name'] ?? '');
            $category = $_POST['category'] ?? '';
            $ageGroup = $_POST['age_group'] ?? '';
            $description = trim($_POST['description'] ?? '');
            $price = $_POST['price'] ?? '';
            $points = $_POST['points_per_product'] ?? '';
            $safetyInfo = trim($_POST['safety_info'] ?? '');
            $imageUrl = trim($_POST['image_url'] ?? '');

            if ($name === '' || strlen($name) > 150) {
                throw new Exception('Please enter a valid product name.');
            }

            if (!in_array($category, $categories, true)) {
                throw new Exception('Please select a valid category.');
            }

            if (!in_array($ageGroup, $ageGroups, true)) {
                throw new Exception('Please select an age group.');
            }

            if (
                !is_numeric($price) ||
                (float)$price < 0 ||
                (float)$price > 99999999
            ) {
                throw new Exception('Please enter a valid product price.');
            }

            if (
                filter_var($points, FILTER_VALIDATE_INT) === false ||
                (int)$points < 0
            ) {
                throw new Exception('Please enter valid reward points.');
            }

            if ($imageUrl !== '') {

                $urlParts = parse_url($imageUrl);

                if (
                    !filter_var($imageUrl, FILTER_VALIDATE_URL) ||
                    !isset($urlParts['scheme']) ||
                    strtolower($urlParts['scheme']) !== 'https' ||
                    empty($urlParts['host']) ||
                    !empty($urlParts['user']) ||
                    !empty($urlParts['pass'])
                ) {
                    throw new Exception('Please enter a valid HTTPS image URL.');
                }
            }

            // For updates, retain the existing image if no new image is provided.
            $oldImage = '';

            if ($action === 'update') {

                $check = $pdo->prepare(
                    "SELECT image FROM products WHERE id = ?"
                );

                $check->execute([$id]);
                $existing = $check->fetch();

                if (!$existing) {
                    throw new Exception('Product not found.');
                }

                $oldImage = $existing['image'] ?? '';
            }

            $newImage = '';

            // Uploaded image takes priority over an image URL.
            if (
                isset($_FILES['product_image']) &&
                $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                $newImage = uploadProductImage($_FILES['product_image']);

            } elseif ($imageUrl !== '') {

                $newImage = $imageUrl;

            }

            $finalImage = $newImage !== '' ? $newImage : $oldImage;

            if ($action === 'add') {

                $stmt = $pdo->prepare(
                    "INSERT INTO products
                    (name, category, age_group, description,
                     price, points_per_product, image, safety_info)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->execute([
                    $name,
                    $category,
                    $ageGroup,
                    $description,
                    $price,
                    $points,
                    $finalImage,
                    $safetyInfo
                ]);

                $message = 'Product added successfully!';

            } else {

                $stmt = $pdo->prepare(
                    "UPDATE products SET
                    name = ?,
                    category = ?,
                    age_group = ?,
                    description = ?,
                    price = ?,
                    points_per_product = ?,
                    image = ?,
                    safety_info = ?
                    WHERE id = ?"
                );

                $stmt->execute([
                    $name,
                    $category,
                    $ageGroup,
                    $description,
                    $price,
                    $points,
                    $finalImage,
                    $safetyInfo,
                    $id
                ]);

                if ($newImage !== '' && $oldImage !== $newImage) {
                    deleteProductImage($oldImage);
                }

                $message = 'Product updated successfully!';
            }

        }

        // DELETE PRODUCT
        elseif ($action === 'delete') {

            $id = (int)($_POST['product_id'] ?? 0);

            $stmt = $pdo->prepare(
                "SELECT image FROM products WHERE id = ?"
            );

            $stmt->execute([$id]);
            $product = $stmt->fetch();

            if (!$product) {
                throw new Exception('Product not found.');
            }

            $stmt = $pdo->prepare(
                "DELETE FROM products WHERE id = ?"
            );

            $stmt->execute([$id]);

            deleteProductImage($product['image'] ?? '');

            $message = 'Product deleted successfully!';
        }

        // ACTIVATE / DEACTIVATE
        elseif ($action === 'toggle') {

            $id = (int)($_POST['product_id'] ?? 0);

            $stmt = $pdo->prepare(
                "UPDATE products
                 SET is_active = IF(is_active = 1, 0, 1)
                 WHERE id = ?"
            );

            $stmt->execute([$id]);

            $message = 'Product status updated!';
        }

        else {
            throw new Exception('Invalid action.');
        }

    } catch (PDOException $e) {

        error_log('Product database error: ' . $e->getMessage());

        if ($e->getCode() === '23000') {
            $error = 'This product has QR codes linked to it, so it cannot be deleted. Use Deactivate instead to hide it.';
        } else {
            $error = 'Database operation failed. Please try again.';
        }

    } catch (Throwable $e) {

        $error = $e->getMessage();

    }
}

// Edit mode.
$editingProduct = null;

if (isset($_GET['edit'])) {

    $stmt = $pdo->prepare(
        "SELECT * FROM products WHERE id = ?"
    );

    $stmt->execute([(int)$_GET['edit']]);

    $editingProduct = $stmt->fetch();

}

// Search and category filter.
$search = trim($_GET['search'] ?? '');
$filterCategory = $_GET['category'] ?? '';
$view = $_GET['view'] ?? 'table';

if (!in_array($view, ['table', 'grid'], true)) {
    $view = 'table';
}

$sql = "SELECT * FROM products WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= " AND (name LIKE ? OR description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (in_array($filterCategory, $categories, true)) {
    $sql .= " AND category = ?";
    $params[] = $filterCategory;
}

$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$products = $stmt->fetchAll();

// Statistics.
$totalProducts = (int)$pdo->query(
    "SELECT COUNT(*) FROM products"
)->fetchColumn();

$activeProducts = (int)$pdo->query(
    "SELECT COUNT(*) FROM products WHERE is_active = 1"
)->fetchColumn();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Products | KiddoRewards</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/products.css">

</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->

    <?php require_once '../includes/admin-sidebar.php'; ?>


    <!-- MAIN CONTENT -->

    <main class="admin-main">

        <header class="admin-topbar">

            <div>
                <h4>Product Management</h4>
                <p>Manage your KiddoRewards toy catalogue.</p>
            </div>

            <div class="admin-profile">
                <div class="admin-avatar">A</div>
                <div>
                    <strong><?= escape($_SESSION['user']['name']) ?></strong>
                    <small>Administrator</small>
                </div>
            </div>

        </header>


        <section class="dashboard-content">

            <div class="product-page-heading">

                <div>
                    <h3>Products</h3>
                    <p>Manage your toys, categories and reward points.</p>
                </div>

                <a href="products.php?add=1#productForm"
   class="add-product-btn">
    + Add New Product
</a>

            </div>


            <?php if ($message): ?>
                <div class="alert alert-success">
                    <?= escape($message) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?= escape($error) ?>
                </div>
            <?php endif; ?>


            <!-- STATISTICS -->

            <div class="product-stats">

                <div class="product-stat">
                    <span>Total Products</span>
                    <h2><?= $totalProducts ?></h2>
                </div>

                <div class="product-stat">
                    <span>Active Products</span>
                    <h2><?= $activeProducts ?></h2>
                </div>

                <div class="product-stat">
                    <span>Inactive Products</span>
                    <h2><?= $totalProducts - $activeProducts ?></h2>
                </div>

            </div>


            <!-- ADD / EDIT FORM -->
        <?php if ($showProductForm): ?>
            <div class="product-form-card" id="productForm">

                <div class="section-heading">
                    <h4>
                        <?= $editingProduct ? 'Edit Product' : 'Add New Product' ?>
                    </h4>
                    <p>Enter the details of your toy product.</p>
                </div>

                <form method="POST"
                      enctype="multipart/form-data"
                      class="row g-3">

                    <input type="hidden" name="csrf_token"
                           value="<?= escape(csrf_token()) ?>">

                    <input type="hidden" name="action"
                           value="<?= $editingProduct ? 'update' : 'add' ?>">

                    <?php if ($editingProduct): ?>
                        <input type="hidden" name="product_id"
                               value="<?= (int)$editingProduct['id'] ?>">
                    <?php endif; ?>


                    <div class="col-md-6">

                        <label class="form-label">Product Name *</label>

                        <input type="text"
                               name="name"
                               class="form-control"
                               maxlength="150"
                               value="<?= escape($editingProduct['name'] ?? '') ?>"
                               placeholder="Example: Building Blocks Set"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Category *</label>

                        <select name="category" class="form-select" required>

                            <option value="">Select Category</option>

                            <?php foreach ($categories as $category): ?>

                                <option value="<?= escape($category) ?>"
                                    <?= ($editingProduct['category'] ?? '') === $category ? 'selected' : '' ?>>

                                    <?= escape($category) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Recommended Age *</label>

                        <select name="age_group" class="form-select" required>

                            <option value="">Select Age Group</option>

                            <?php foreach ($ageGroups as $age): ?>

                                <option value="<?= escape($age) ?>"
                                    <?= ($editingProduct['age_group'] ?? '') === $age ? 'selected' : '' ?>>

                                    <?= escape($age) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">Price (₹) *</label>

                        <input type="number"
                               name="price"
                               class="form-control"
                               min="0"
                               max="99999999"
                               step="0.01"
                               value="<?= escape($editingProduct['price'] ?? '') ?>"
                               placeholder="499"
                               required>

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">Reward Points *</label>

                        <input type="number"
                               name="points_per_product"
                               class="form-control"
                               min="0"
                               step="1"
                               value="<?= escape($editingProduct['points_per_product'] ?? '10') ?>"
                               required>

                    </div>


                    <div class="col-12">

                        <label class="form-label">Product Description</label>

                        <textarea name="description"
                                  class="form-control"
                                  rows="3"
                                  placeholder="Describe the toy and its features..."><?= escape($editingProduct['description'] ?? '') ?></textarea>

                    </div>


                    <div class="col-12">

                        <label class="form-label">Toy Safety Information</label>

                        <textarea name="safety_info"
                                  class="form-control"
                                  rows="2"
                                  placeholder="Add age suitability and safety instructions..."><?= escape($editingProduct['safety_info'] ?? '') ?></textarea>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Upload Product Image
                        </label>

                        <input type="file"
                               name="product_image"
                               class="form-control"
                               accept="image/jpeg,image/png,image/webp">

                        <small class="text-muted">
                            JPG, PNG or WEBP. Maximum 3 MB.
                        </small>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Or Enter Image URL
                        </label>

                        <input type="url"
                               name="image_url"
                               class="form-control"
                               placeholder="https://example.com/toy.jpg">

                        <small class="text-muted">
                            HTTPS image URLs only. Uploaded file takes priority.
                        </small>

                    </div>


                    <?php if (!empty($editingProduct['image'])): ?>

                        <div class="col-12">

                            <label class="form-label">Current Image</label>

                            <img
                                src="<?= escape(productImageSrc($editingProduct['image'])) ?>"
                                class="current-product-image"
                                alt="Current product image"
                            >

                        </div>

                    <?php endif; ?>


                    <div class="col-12 d-flex gap-2">

                        <button type="submit" class="add-product-btn">
                            <?= $editingProduct ? 'Update Product' : 'Save Product' ?>
                        </button>

                        <?php if ($editingProduct): ?>

                            <a href="products.php" class="cancel-btn">
                                Cancel
                            </a>

                        <?php endif; ?>

                    </div>

                </form>

            </div>

<?php endif; ?>
            <!-- PRODUCT LIST -->

            <div class="product-list-card">

                <div class="product-list-header">

                    <div>
                        <h4>All Products</h4>
                        <p><?= count($products) ?> products found</p>
                    </div>

                    <div class="view-switch">

                        <a href="?view=table"
                           class="<?= $view === 'table' ? 'selected' : '' ?>">
                            ☷ Table
                        </a>

                        <a href="?view=grid"
                           class="<?= $view === 'grid' ? 'selected' : '' ?>">
                            ▦ Grid
                        </a>

                    </div>

                </div>


                <!-- SEARCH -->

                <form method="GET" class="product-filters">

                    <input type="hidden" name="view"
                           value="<?= escape($view) ?>">

                    <input type="text"
                           name="search"
                           class="form-control"
                           value="<?= escape($search) ?>"
                           placeholder="Search products...">

                    <select name="category" class="form-select">

                        <option value="">All Categories</option>

                        <?php foreach ($categories as $category): ?>

                            <option value="<?= escape($category) ?>"
                                <?= $filterCategory === $category ? 'selected' : '' ?>>

                                <?= escape($category) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button class="filter-btn">Search</button>

                    <a href="products.php?view=<?= escape($view) ?>"
                       class="cancel-btn">
                        Reset
                    </a>

                </form>


                <?php if (count($products) === 0): ?>

                    <div class="empty-products">
                        <div>🧸</div>
                        <h5>No products found</h5>
                        <p>Add your first toy product to get started.</p>
                    </div>

                <?php elseif ($view === 'table'): ?>


                    <!-- TABLE VIEW -->

                    <div class="table-responsive">

                        <table class="table product-table align-middle">

                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>Age Group</th>
                                    <th>Price</th>
                                    <th>Points</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php foreach ($products as $product): ?>

                                <tr>

                                    <td>

                                        <div class="product-info">

                                            <?php if ($product['image']): ?>

                                                <img src="<?= escape(productImageSrc($product['image'])) ?>"
                                                     alt="<?= escape($product['name']) ?>"
                                                     onerror="this.style.display='none'">

                                            <?php else: ?>

                                                <div class="no-image">🧸</div>

                                            <?php endif; ?>

                                            <strong>
                                                <?= escape($product['name']) ?>
                                            </strong>

                                        </div>

                                    </td>

                                    <td><?= escape($product['category']) ?></td>

                                    <td><?= escape($product['age_group']) ?></td>

                                    <td>₹<?= number_format((float)$product['price'], 2) ?></td>

                                    <td>
                                        <span class="points-badge">
                                            ★ <?= (int)$product['points_per_product'] ?>
                                        </span>
                                    </td>

                                    <td>

                                        <span class="<?= $product['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                            <?= $product['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>

                                    </td>

                                    <td>

                                        <div class="product-actions">

                                            <a href="?edit=<?= (int)$product['id'] ?>#productForm"
                                               class="edit-btn">
                                                Edit
                                            </a>

                                            <form method="POST">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?= escape(csrf_token()) ?>">

                                                <input type="hidden"
                                                       name="action"
                                                       value="toggle">

                                                <input type="hidden"
                                                       name="product_id"
                                                       value="<?= (int)$product['id'] ?>">

                                                <button class="status-btn">
                                                    <?= $product['is_active'] ? 'Deactivate' : 'Activate' ?>
                                                </button>

                                            </form>

                                            <form method="POST"
                                                  onsubmit="return confirm('Are you sure you want to delete this product?')">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?= escape(csrf_token()) ?>">

                                                <input type="hidden"
                                                       name="action"
                                                       value="delete">

                                                <input type="hidden"
                                                       name="product_id"
                                                       value="<?= (int)$product['id'] ?>">

                                                <button class="delete-btn">
                                                    Delete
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


                    <!-- GRID VIEW -->

                    <div class="product-grid">

                        <?php foreach ($products as $product): ?>

                            <div class="toy-card">

                                <div class="toy-image">

                                    <?php if ($product['image']): ?>

                                        <img src="<?= escape(productImageSrc($product['image'])) ?>"
                                             alt="<?= escape($product['name']) ?>"
                                             onerror="this.style.display='none'">

                                    <?php endif; ?>

                                    <span class="<?= $product['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                        <?= $product['is_active'] ? 'Active' : 'Inactive' ?>
                                    </span>

                                </div>

                                <div class="toy-details">

                                    <span class="toy-category">
                                        <?= escape($product['category']) ?>
                                    </span>

                                    <h5><?= escape($product['name']) ?></h5>

                                    <p><?= escape($product['age_group']) ?></p>

                                    <div class="toy-price-row">

                                        <strong>
                                            ₹<?= number_format((float)$product['price'], 2) ?>
                                        </strong>

                                        <span class="points-badge">
                                            ★ <?= (int)$product['points_per_product'] ?> points
                                        </span>

                                    </div>

                                    <div class="toy-actions">

                                        <a href="?edit=<?= (int)$product['id'] ?>#productForm"
                                           class="edit-btn">
                                            Edit
                                        </a>

                                        <form method="POST">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= escape(csrf_token()) ?>">

                                            <input type="hidden" name="action"
                                                   value="toggle">

                                            <input type="hidden" name="product_id"
                                                   value="<?= (int)$product['id'] ?>">

                                            <button class="status-btn">
                                                <?= $product['is_active'] ? 'Deactivate' : 'Activate' ?>
                                            </button>

                                        </form>

                                        <form method="POST"
                                              onsubmit="return confirm('Delete this product?')">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= escape(csrf_token()) ?>">

                                            <input type="hidden" name="action"
                                                   value="delete">

                                            <input type="hidden" name="product_id"
                                                   value="<?= (int)$product['id'] ?>">

                                            <button class="delete-btn">Delete</button>

                                        </form>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

<script src="../assets/js/admin.js"></script>

</body>
</html>
