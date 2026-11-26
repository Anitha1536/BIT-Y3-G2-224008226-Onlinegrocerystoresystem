<?php
declare(strict_types=1);

session_start();

$rootPath = dirname(__DIR__, 2);
$appPath  = $rootPath . '/app';

// -----------------------------------------------------------------------------
// 1. Database Connection (online_glocery_store)
// -----------------------------------------------------------------------------
$dbConfig = [
    'host'    => '127.0.0.1',
    'name'    => 'online_glocery_store',
    'user'    => 'root',
    'pass'    => 'Anitha@123',
    'charset' => 'utf8mb4',
];

$pdo     = null;
$dbError = null;

try {
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        $dbConfig['host'],
        $dbConfig['name'],
        $dbConfig['charset']
    );
    $pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    $dbError = 'Unable to connect to the database. Please check MySQL and try again.';
}

// -----------------------------------------------------------------------------
// 2. Security, Session & Helper Functions
// -----------------------------------------------------------------------------
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrfToken(): string
{
    return (string)($_SESSION['csrf_token'] ?? '');
}

function verifyCsrf(): bool
{
    $token = (string)($_POST['csrf_token'] ?? '');
    return $token !== '' && hash_equals(csrfToken(), $token);
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type === 'error' ? 'error' : 'success',
        'message' => $message,
    ];
}

function getFlash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatMoney(float|int|string $amount): string
{
    return number_format((float)$amount, 2);
}

function buildManageProductsUrl(string $search, string $category, string $stockFilter, ?int $editId = null): string
{
    $params = [];
    if ($search !== '') {
        $params['q'] = $search;
    }
    if ($category !== '') {
        $params['category'] = $category;
    }
    if ($stockFilter !== '' && $stockFilter !== 'all') {
        $params['stock'] = $stockFilter;
    }
    if ($editId !== null && $editId > 0) {
        $params['edit'] = $editId;
    }
    $query = http_build_query($params);
    return 'manage_products.php' . ($query !== '' ? ('?' . $query) : '');
}

// Require logged-in admin user
$sessionUser = $_SESSION['user'] ?? null;
if (!is_array($sessionUser) || empty($sessionUser['user_id'])) {
    setFlash('error', 'Please sign in first to manage products.');
    header('Location: ../login.php');
    exit;
}

$sessionRole = (string)($sessionUser['role'] ?? 'customer');
if ($sessionRole !== 'admin') {
    setFlash('error', 'Access denied. Administrator privileges are required.');
    header('Location: customer_dashboard.php');
    exit;
}

$adminId = (int)$sessionUser['user_id'];

// -----------------------------------------------------------------------------
// 3. Handle POST Actions (Logout, Create, Update, Delete Product)
// -----------------------------------------------------------------------------
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: manage_products.php');
        exit;
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'logout') {
        $_SESSION['user'] = null;
        unset($_SESSION['user']);
        session_regenerate_id(true);
        setFlash('success', 'You have been logged out.');
        header('Location: ../login.php');
        exit;
    }

    if (!$pdo) {
        setFlash('error', $dbError ?? 'Database is unavailable.');
        header('Location: manage_products.php');
        exit;
    }

    try {
        if ($action === 'create_product' || $action === 'update_product') {
            $name     = trim((string)($_POST['name'] ?? ''));
            $category = trim((string)($_POST['category'] ?? ''));
            $unit     = trim((string)($_POST['unit'] ?? ''));
            $rawPrice = trim((string)($_POST['price'] ?? ''));
            $rawStock = trim((string)($_POST['stock'] ?? ''));

            if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
                throw new InvalidArgumentException('Product name must be between 2 and 120 characters.');
            }
            if ($category === '' || mb_strlen($category) > 80) {
                throw new InvalidArgumentException('Please enter a valid category (up to 80 characters).');
            }
            if ($unit === '' || mb_strlen($unit) > 30) {
                throw new InvalidArgumentException('Please enter a valid unit (e.g., kg, g, L, pcs, pack).');
            }
            if ($rawPrice === '' || !is_numeric($rawPrice) || (float)$rawPrice < 0) {
                throw new InvalidArgumentException('Price must be a valid number greater than or equal to 0.');
            }
            if ($rawStock === '' || filter_var($rawStock, FILTER_VALIDATE_INT) === false || (int)$rawStock < 0) {
                throw new InvalidArgumentException('Stock must be a whole number greater than or equal to 0.');
            }

            $price = round((float)$rawPrice, 2);
            $stock = (int)$rawStock;

            if ($action === 'create_product') {
                $insStmt = $pdo->prepare(
                    'INSERT INTO products (name, category, price, stock, unit)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $insStmt->execute([$name, $category, $price, $stock, $unit]);
                setFlash('success', 'Product "' . $name . '" added to catalog.');
                header('Location: manage_products.php');
                exit;
            }

            $productId = (int)($_POST['product_id'] ?? 0);
            if ($productId <= 0) {
                throw new InvalidArgumentException('Invalid product selected for editing.');
            }

            $updStmt = $pdo->prepare(
                'UPDATE products
                 SET name = ?, category = ?, price = ?, stock = ?, unit = ?
                 WHERE product_id = ?'
            );
            $updStmt->execute([$name, $category, $price, $stock, $unit, $productId]);

            if ($updStmt->rowCount() === 0) {
                $chkStmt = $pdo->prepare('SELECT product_id FROM products WHERE product_id = ? LIMIT 1');
                $chkStmt->execute([$productId]);
                if (!$chkStmt->fetch()) {
                    throw new RuntimeException('Product not found.');
                }
            }

            setFlash('success', 'Product "' . $name . '" updated.');
            header('Location: manage_products.php');
            exit;
        }

        if ($action === 'delete_product') {
            $productId = (int)($_POST['product_id'] ?? 0);
            if ($productId <= 0) {
                throw new InvalidArgumentException('Invalid product selected for deletion.');
            }

            $delStmt = $pdo->prepare('DELETE FROM products WHERE product_id = ?');
            $delStmt->execute([$productId]);

            if ($delStmt->rowCount() === 0) {
                throw new RuntimeException('Product was already removed or does not exist.');
            }

            setFlash('success', 'Product deleted from catalog.');
            header('Location: manage_products.php');
            exit;
        }

        throw new InvalidArgumentException('Unsupported product action.');
    } catch (PDOException $ex) {
        if ((string)$ex->getCode() === '23000') {
            setFlash(
                'error',
                'Cannot delete this product because it is referenced in existing customer orders. Set its stock to 0 instead to mark it out of stock.'
            );
        } else {
            setFlash('error', 'Database error while saving product changes.');
        }
        header('Location: manage_products.php');
        exit;
    } catch (Throwable $ex) {
        setFlash('error', $ex->getMessage());
        header('Location: manage_products.php');
        exit;
    }
}

// -----------------------------------------------------------------------------
// 4. Load Admin Profile, Categories, Product Counts & Filtered Products
// -----------------------------------------------------------------------------
$searchQuery = trim((string)($_GET['q'] ?? ''));
$selectedCat = trim((string)($_GET['category'] ?? ''));
$stockFilter = trim((string)($_GET['stock'] ?? 'all'));
$editId      = max(0, (int)($_GET['edit'] ?? 0));

if (!in_array($stockFilter, ['all', 'in_stock', 'low_stock', 'out_of_stock'], true)) {
    $stockFilter = 'all';
}

$adminProfile = [
    'user_id'    => $adminId,
    'username'   => (string)($sessionUser['username'] ?? 'Admin'),
    'email'      => (string)($sessionUser['email'] ?? ''),
    'role'       => $sessionRole,
    'created_at' => null,
];

$categories    = [];
$summaryCounts = [
    'total'     => 0,
    'in_stock'  => 0,
    'low_stock' => 0,
    'out_stock' => 0,
];
$products      = [];
$editingProduct = null;

if ($pdo) {
    $adminStmt = $pdo->prepare(
        'SELECT user_id, username, email, role, created_at
         FROM users
         WHERE user_id = ?
         LIMIT 1'
    );
    $adminStmt->execute([$adminId]);
    $dbAdmin = $adminStmt->fetch();
    if ($dbAdmin) {
        $adminProfile = $dbAdmin;
        $_SESSION['user']['username'] = (string)$dbAdmin['username'];
        $_SESSION['user']['email']    = (string)$dbAdmin['email'];
        $_SESSION['user']['role']     = (string)$dbAdmin['role'];
    }

    $categories = $pdo->query(
        'SELECT DISTINCT category FROM products WHERE category <> "" ORDER BY category ASC'
    )->fetchAll(PDO::FETCH_COLUMN);

    if ($selectedCat !== '' && !in_array($selectedCat, $categories, true)) {
        $selectedCat = '';
    }

    $cntRow = $pdo->query(
        'SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN stock > 5 THEN 1 ELSE 0 END), 0) AS in_stock,
            COALESCE(SUM(CASE WHEN stock > 0 AND stock <= 5 THEN 1 ELSE 0 END), 0) AS low_stock,
            COALESCE(SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END), 0) AS out_stock
         FROM products'
    )->fetch();
    if ($cntRow) {
        $summaryCounts = [
            'total'     => (int)$cntRow['total'],
            'in_stock'  => (int)$cntRow['in_stock'],
            'low_stock' => (int)$cntRow['low_stock'],
            'out_stock' => (int)$cntRow['out_stock'],
        ];
    }

    if ($editId > 0) {
        $editStmt = $pdo->prepare(
            'SELECT product_id, name, category, price, stock, unit
             FROM products
             WHERE product_id = ?
             LIMIT 1'
        );
        $editStmt->execute([$editId]);
        $foundEdit = $editStmt->fetch();
        if ($foundEdit) {
            $editingProduct = $foundEdit;
        } else {
            $editId = 0;
        }
    }

    $whereClauses = [];
    $params       = [];

    if ($searchQuery !== '') {
        $whereClauses[] = '(name LIKE ? OR category LIKE ?)';
        $params[]       = '%' . $searchQuery . '%';
        $params[]       = '%' . $searchQuery . '%';
    }

    if ($selectedCat !== '') {
        $whereClauses[] = 'category = ?';
        $params[]       = $selectedCat;
    }

    if ($stockFilter === 'in_stock') {
        $whereClauses[] = 'stock > 5';
    } elseif ($stockFilter === 'low_stock') {
        $whereClauses[] = 'stock > 0 AND stock <= 5';
    } elseif ($stockFilter === 'out_of_stock') {
        $whereClauses[] = 'stock <= 0';
    }

    $whereSql = count($whereClauses) > 0 ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

    $listSql  = "SELECT product_id, name, category, price, stock, unit
                 FROM products
                 {$whereSql}
                 ORDER BY product_id DESC";
    $listStmt = $pdo->prepare($listSql);
    $listStmt->execute($params);
    $products = $listStmt->fetchAll();
}

$flash           = getFlash();
$initialChar     = strtoupper(mb_substr((string)$adminProfile['username'], 0, 1) ?: 'A');
$fallbackBackUrl = 'admin_dashboard.php';
$hasActiveFilter = ($searchQuery !== '' || $selectedCat !== '' || $stockFilter !== 'all');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .products-manage-layout {
            display: grid;
            grid-template-columns: minmax(295px, 360px) minmax(0, 1fr);
            gap: 1.25rem;
            align-items: start;
        }

        @media (max-width: 900px) {
            .products-manage-layout {
                grid-template-columns: 1fr;
            }
        }

        .form-row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
        }

        @media (max-width: 520px) {
            .form-row-2 {
                grid-template-columns: 1fr;
            }
        }

        .badge-low {
            background: #fef3c7;
            color: #92400e;
        }

        .badge-ok {
            background: var(--primary-soft);
            color: #166534;
        }

        .row-actions {
            display: inline-flex;
            gap: 0.4rem;
            align-items: center;
            flex-wrap: wrap;
        }
    </style>
</head>
<body>
    <!-- Backdrop & Left Sidebar Modal -->
    <div id="sidebar-backdrop" class="sidebar-backdrop" aria-hidden="true"></div>

    <aside
        id="left-sidebar-modal"
        class="sidebar-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="sidebar-title"
        aria-hidden="true"
    >
        <div class="sidebar-top">
            <span id="sidebar-title" class="brand">Admin Menu</span>
            <button type="button" id="close-sidebar-btn" class="sidebar-close" aria-label="Close navigation menu">&times;</button>
        </div>

        <div class="profile-box">
            <div class="avatar-circle" aria-hidden="true"><?= e($initialChar) ?></div>
            <div style="min-width: 0;">
                <div style="font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    <?= e($adminProfile['username']) ?>
                </div>
                <div style="font-size: 0.82rem; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    <?= e($adminProfile['email']) ?>
                </div>
                <span class="role-pill"><?= e(ucfirst((string)$adminProfile['role'])) ?></span>
            </div>
        </div>

        <nav class="sidebar-nav" aria-label="Admin Dashboard Navigation">
            <a href="admin_dashboard.php" class="sidebar-link">
                <span>Admin Overview</span>
            </a>
            <a href="manage_products.php" class="sidebar-link is-active">
                <span>Manage Products</span>
            </a>
            <a href="manage_deliveries.php" class="sidebar-link">
                <span>Manage Deliveries</span>
            </a>
            <a href="manage_customers.php" class="sidebar-link">
                <span>Manage Customers</span>
            </a>
            <a href="browse_groceries.php" class="sidebar-link">
                <span>Browse Groceries</span>
            </a>
            <a href="../index.php?route=home" class="sidebar-link">
                <span>Store Home</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <?php if (!empty($adminProfile['created_at'])): ?>
                <p style="font-size: 0.78rem; color: var(--muted); margin-bottom: 0.65rem;">
                    Admin since: <strong><?= e(substr((string)$adminProfile['created_at'], 0, 10)) ?></strong>
                </p>
            <?php endif; ?>
            <form method="POST" action="manage_products.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="btn btn-danger btn-sm" style="width: 100%;">Logout</button>
            </form>
        </div>
    </aside>

    <!-- Top Header -->
    <header class="navbar">
        <div class="container">
            <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                <button type="button" id="open-sidebar-btn" class="btn btn-outline btn-sm" aria-controls="left-sidebar-modal" aria-expanded="false">
                    &#9776; Menu
                </button>
                <a
                    id="back-button"
                    href="<?= e($fallbackBackUrl) ?>"
                    data-fallback="<?= e($fallbackBackUrl) ?>"
                    class="btn btn-outline btn-sm"
                >
                    &larr; Back
                </a>
                <a class="brand" href="admin_dashboard.php">Admin Dashboard</a>
            </div>

            <nav class="nav-links" aria-label="Main Bar">
                <a href="admin_dashboard.php">Overview</a>
                <a href="manage_deliveries.php">Deliveries</a>
                <a href="manage_customers.php">Customers</a>
                <a href="browse_groceries.php">Storefront</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <?php if ($dbError): ?>
            <div class="alert alert-error"><?= e($dbError) ?></div>
        <?php endif; ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <!-- Page Header & Quick Inventory Counters -->
        <section class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
            <div>
                <h1 style="font-size: 1.4rem;">Manage Products</h1>
                <p class="muted" style="font-size: 0.9rem;">
                    Catalog: <strong><?= $summaryCounts['total'] ?></strong> total &middot;
                    <strong><?= $summaryCounts['in_stock'] ?></strong> in stock &middot;
                    <strong><?= $summaryCounts['low_stock'] ?></strong> low stock &middot;
                    <strong><?= $summaryCounts['out_stock'] ?></strong> out of stock
                </p>
            </div>
            <div style="display: flex; gap: 0.55rem; flex-wrap: wrap;">
                <a href="browse_groceries.php" class="btn btn-outline btn-sm">Preview Storefront</a>
                <a href="manage_deliveries.php" class="btn btn-primary btn-sm">Manage Deliveries</a>
            </div>
        </section>

        <div class="products-manage-layout">
            <!-- Left Column: Add or Edit Product Form -->
            <section class="card" id="product-form-card">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; margin-bottom: 0.35rem;">
                    <h2 style="font-size: 1.15rem;">
                        <?= $editingProduct ? ('Edit Product #' . (int)$editingProduct['product_id']) : 'Add New Grocery' ?>
                    </h2>
                    <?php if ($editingProduct): ?>
                        <a href="<?= e(buildManageProductsUrl($searchQuery, $selectedCat, $stockFilter)) ?>" class="btn btn-outline btn-sm">
                            Cancel
                        </a>
                    <?php endif; ?>
                </div>
                <p class="muted" style="font-size: 0.86rem; margin-bottom: 1rem;">
                    <?= $editingProduct
                        ? 'Update pricing, stock quantity, or unit details for this item.'
                        : 'Add a grocery item so customers can browse and add it to their cart.' ?>
                </p>

                <form method="POST" action="manage_products.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input
                        type="hidden"
                        name="action"
                        value="<?= $editingProduct ? 'update_product' : 'create_product' ?>"
                    >
                    <?php if ($editingProduct): ?>
                        <input type="hidden" name="product_id" value="<?= (int)$editingProduct['product_id'] ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="prod-name">Product Name</label>
                        <input
                            type="text"
                            id="prod-name"
                            name="name"
                            class="form-control"
                            maxlength="120"
                            placeholder="e.g., Fresh Whole Milk"
                            value="<?= e($editingProduct['name'] ?? '') ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="prod-category">Category</label>
                        <input
                            type="text"
                            id="prod-category"
                            name="category"
                            list="category-suggestions"
                            class="form-control"
                            maxlength="80"
                            placeholder="e.g., Dairy, Vegetables, Fruits"
                            value="<?= e($editingProduct['category'] ?? $selectedCat) ?>"
                            required
                        >
                        <datalist id="category-suggestions">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="prod-price">Price</label>
                            <input
                                type="number"
                                id="prod-price"
                                name="price"
                                class="form-control"
                                step="0.01"
                                min="0"
                                placeholder="0.00"
                                value="<?= e($editingProduct['price'] ?? '') ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="prod-stock">Stock Qty</label>
                            <input
                                type="number"
                                id="prod-stock"
                                name="stock"
                                class="form-control"
                                step="1"
                                min="0"
                                placeholder="0"
                                value="<?= e($editingProduct['stock'] ?? '0') ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="prod-unit">Unit</label>
                        <input
                            type="text"
                            id="prod-unit"
                            name="unit"
                            list="unit-suggestions"
                            class="form-control"
                            maxlength="30"
                            placeholder="e.g., kg, L, pcs, pack"
                            value="<?= e($editingProduct['unit'] ?? 'pcs') ?>"
                            required
                        >
                        <datalist id="unit-suggestions">
                            <option value="kg"></option>
                            <option value="g"></option>
                            <option value="L"></option>
                            <option value="ml"></option>
                            <option value="pcs"></option>
                            <option value="pack"></option>
                            <option value="bunch"></option>
                        </datalist>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%;">
                        <?= $editingProduct ? 'Save Product Changes' : 'Add Grocery Item' ?>
                    </button>
                </form>
            </section>

            <!-- Right Column: Filter Bar & Products Table -->
            <div>
                <section class="card">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.75rem;">
                        <h2 style="font-size: 1.15rem;">Grocery Catalog</h2>
                        <span class="muted" style="font-size: 0.88rem;">
                            Showing <strong><?= count($products) ?></strong> item(s)
                        </span>
                    </div>

                    <form method="GET" action="manage_products.php" class="filter-row" style="margin-top: 0;">
                        <?php if ($editId > 0): ?>
                            <input type="hidden" name="edit" value="<?= $editId ?>">
                        <?php endif; ?>

                        <input
                            type="text"
                            name="q"
                            class="form-control"
                            style="max-width: 220px;"
                            value="<?= e($searchQuery) ?>"
                            placeholder="Search name or category..."
                            aria-label="Search products"
                        >

                        <select name="category" class="form-control" style="max-width: 185px;" aria-label="Filter by category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat) ?>" <?= $selectedCat === $cat ? 'selected' : '' ?>>
                                    <?= e($cat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <select name="stock" class="form-control" style="max-width: 175px;" aria-label="Filter by stock status">
                            <option value="all" <?= $stockFilter === 'all' ? 'selected' : '' ?>>All Stock</option>
                            <option value="in_stock" <?= $stockFilter === 'in_stock' ? 'selected' : '' ?>>In Stock (&gt; 5)</option>
                            <option value="low_stock" <?= $stockFilter === 'low_stock' ? 'selected' : '' ?>>Low Stock (1–5)</option>
                            <option value="out_of_stock" <?= $stockFilter === 'out_of_stock' ? 'selected' : '' ?>>Out of Stock (0)</option>
                        </select>

                        <button type="submit" class="btn btn-outline btn-sm">Filter</button>

                        <?php if ($hasActiveFilter): ?>
                            <a href="manage_products.php" class="btn btn-outline btn-sm">Reset</a>
                        <?php endif; ?>
                    </form>

                    <?php if (count($products) === 0): ?>
                        <p class="muted" style="margin-top: 0.85rem;">
                            No products match your current filter.
                        </p>
                    <?php else: ?>
                        <div class="table-wrap" style="margin-top: 0.85rem;">
                            <table>
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Product</th>
                                        <th>Category</th>
                                        <th>Price</th>
                                        <th>Stock Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($products as $p): ?>
                                        <?php
                                        $pid   = (int)$p['product_id'];
                                        $stock = (int)$p['stock'];
                                        $unit  = (string)$p['unit'];

                                        if ($stock <= 0) {
                                            $badgeClass = 'badge-out';
                                            $badgeText  = 'Out of Stock';
                                        } elseif ($stock <= 5) {
                                            $badgeClass = 'badge-low';
                                            $badgeText  = 'Low Stock';
                                        } else {
                                            $badgeClass = 'badge-ok';
                                            $badgeText  = 'In Stock';
                                        }

                                        $editUrl = buildManageProductsUrl($searchQuery, $selectedCat, $stockFilter, $pid);
                                        ?>
                                        <tr>
                                            <td><strong>#<?= $pid ?></strong></td>
                                            <td>
                                                <div style="font-weight: 600;"><?= e($p['name']) ?></div>
                                                <small class="muted">Unit: <?= e($unit) ?></small>
                                            </td>
                                            <td><?= e($p['category']) ?></td>
                                            <td>
                                                <strong><?= formatMoney($p['price']) ?></strong>
                                                <small class="muted">/ <?= e($unit) ?></small>
                                            </td>
                                            <td>
                                                <span class="badge <?= e($badgeClass) ?>"><?= e($badgeText) ?></span>
                                                <div style="font-size: 0.84rem; margin-top: 0.2rem;">
                                                    <?= $stock ?> <?= e($unit) ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="row-actions">
                                                    <a href="<?= e($editUrl) ?>" class="btn btn-outline btn-sm">Edit</a>
                                                    <form
                                                        method="POST"
                                                        action="manage_products.php"
                                                        data-confirm="Delete &quot;<?= e($p['name']) ?>&quot; from the catalog?"
                                                    >
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                        <input type="hidden" name="action" value="delete_product">
                                                        <input type="hidden" name="product_id" value="<?= $pid ?>">
                                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </main>

    <script src="../assets/js/app.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const backBtn = document.getElementById('back-button');
            if (backBtn) {
                backBtn.addEventListener('click', (e) => {
                    const fallback = backBtn.dataset.fallback || 'admin_dashboard.php';
                    if (window.history.length > 1) {
                        const ref = document.referrer || '';
                        if (!ref || ref.includes(window.location.host)) {
                            e.preventDefault();
                            window.history.back();
                            return;
                        }
                    }
                    backBtn.setAttribute('href', fallback);
                });
            }

            const openBtn  = document.getElementById('open-sidebar-btn');
            const closeBtn = document.getElementById('close-sidebar-btn');
            const sidebar  = document.getElementById('left-sidebar-modal');
            const backdrop = document.getElementById('sidebar-backdrop');

            if (openBtn && closeBtn && sidebar && backdrop && !openBtn.dataset.bound) {
                openBtn.dataset.bound = '1';
                const setOpen = (open) => {
                    sidebar.classList.toggle('is-open', open);
                    backdrop.classList.toggle('is-open', open);
                    sidebar.setAttribute('aria-hidden', open ? 'false' : 'true');
                    backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
                    openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
                    (open ? closeBtn : openBtn).focus();
                };
                openBtn.addEventListener('click', () => setOpen(true));
                closeBtn.addEventListener('click', () => setOpen(false));
                backdrop.addEventListener('click', () => setOpen(false));
                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' && sidebar.classList.contains('is-open')) {
                        setOpen(false);
                    }
                });
            }
        });
    </script>
</body>
</html>