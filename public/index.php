<?php
declare(strict_types=1);

session_start();

$rootPath = dirname(__DIR__);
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
    $dbError = 'Unable to connect to database. Please verify MySQL and database configuration.';
}

// -----------------------------------------------------------------------------
// 2. Security, Session & Formatting Helpers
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

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function isAdmin(): bool
{
    return (currentUser()['role'] ?? '') === 'admin';
}

function dashboardUrl(?array $user = null): string
{
    $activeUser = $user ?? currentUser();
    if (!$activeUser) {
        return 'login.php';
    }
    return (($activeUser['role'] ?? 'customer') === 'admin')
        ? 'dashboard/admin_dashboard.php'
        : 'dashboard/customer_dashboard.php';
}

function redirect(string $route = 'home'): never
{
    header('Location: index.php?route=' . urlencode($route));
    exit;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatMoney(float|int|string $amount): string
{
    return number_format((float)$amount, 2);
}

function orderBadgeClass(string $status): string
{
    $key = strtolower(trim($status));
    return in_array($key, ['pending', 'processing', 'delivered'], true) ? 'badge-' . $key : 'badge-pending';
}

// -----------------------------------------------------------------------------
// 3. Request & Action Dispatcher (POST -> PRG)
// -----------------------------------------------------------------------------
$allowedRoutes = ['home', 'products', 'orders'];
$rawRoute      = trim((string)($_GET['route'] ?? 'home'), '/');
$route         = in_array($rawRoute, $allowedRoutes, true) ? $rawRoute : '404';
$method        = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($route === '404' && $method === 'GET') {
    http_response_code(404);
}

if ($method === 'POST') {
    $targetRoute = in_array($rawRoute, $allowedRoutes, true) ? $rawRoute : 'home';

    if (!verifyCsrf()) {
        setFlash('error', 'Your session token expired. Please try again.');
        redirect($targetRoute);
    }

    if (!$pdo) {
        setFlash('error', $dbError ?? 'Database is unavailable.');
        redirect($targetRoute);
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        switch ($action) {
            case 'logout':
                $_SESSION['user'] = null;
                unset($_SESSION['user']);
                session_regenerate_id(true);
                setFlash('success', 'You have been logged out.');
                header('Location: login.php');
                exit;

            case 'add_product':
                if (!isAdmin()) {
                    setFlash('error', 'Only administrators can add products.');
                    redirect('products');
                }

                $name     = trim((string)($_POST['name'] ?? ''));
                $category = trim((string)($_POST['category'] ?? ''));
                $price    = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
                $stock    = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
                $unit     = trim((string)($_POST['unit'] ?? ''));

                if ($name === '' || mb_strlen($name) > 150) {
                    throw new InvalidArgumentException('Product name is required (max 150 characters).');
                }
                if ($category === '' || mb_strlen($category) > 100) {
                    throw new InvalidArgumentException('Category is required (max 100 characters).');
                }
                if ($price === false || $price <= 0) {
                    throw new InvalidArgumentException('Price must be greater than 0.');
                }
                if ($stock === false || $stock < 0) {
                    throw new InvalidArgumentException('Stock cannot be negative.');
                }
                if ($unit === '' || mb_strlen($unit) > 50) {
                    throw new InvalidArgumentException('Unit is required (e.g., Kg, Litre, Piece).');
                }

                $stmt = $pdo->prepare(
                    'INSERT INTO products (name, category, price, stock, unit) VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([$name, $category, round((float)$price, 2), (int)$stock, $unit]);

                setFlash('success', 'Product "' . $name . '" has been added.');
                redirect('products');

            case 'delete_product':
                if (!isAdmin()) {
                    setFlash('error', 'Only administrators can delete products.');
                    redirect('products');
                }

                $productId = (int)($_POST['product_id'] ?? 0);
                if ($productId <= 0) {
                    throw new InvalidArgumentException('Invalid product selected.');
                }

                $stmt = $pdo->prepare('DELETE FROM products WHERE product_id = ?');
                $stmt->execute([$productId]);

                setFlash('success', 'Product has been deleted.');
                redirect('products');

            case 'place_order':
                $user = currentUser();
                if (!$user) {
                    setFlash('error', 'Please sign in before placing an order.');
                    header('Location: login.php');
                    exit;
                }

                $address  = trim((string)($_POST['delivery_address'] ?? ''));
                $cartJson = (string)($_POST['cart_items'] ?? '[]');
                $cart     = json_decode($cartJson, true, 16);

                if ($address === '' || mb_strlen($address) > 255) {
                    throw new InvalidArgumentException('Please enter a valid delivery address (up to 255 characters).');
                }
                if (!is_array($cart) || count($cart) === 0) {
                    throw new InvalidArgumentException('Your cart is empty.');
                }

                $requestedQtyByProduct = [];
                foreach ($cart as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }
                    $pid = (int)($entry['product_id'] ?? 0);
                    $qty = (int)($entry['quantity'] ?? 0);
                    if ($pid > 0 && $qty > 0) {
                        $requestedQtyByProduct[$pid] = ($requestedQtyByProduct[$pid] ?? 0) + $qty;
                    }
                }

                if (count($requestedQtyByProduct) === 0) {
                    throw new InvalidArgumentException('No valid items were found in your cart.');
                }

                $pdo->beginTransaction();

                $orderTotal    = 0.0;
                $preparedItems = [];
                $lockProduct   = $pdo->prepare(
                    'SELECT product_id, name, price, stock FROM products WHERE product_id = ? FOR UPDATE'
                );

                foreach ($requestedQtyByProduct as $pid => $qty) {
                    $lockProduct->execute([$pid]);
                    $product = $lockProduct->fetch();

                    if (!$product) {
                        throw new RuntimeException("Product #{$pid} is no longer available.");
                    }
                    if ((int)$product['stock'] < $qty) {
                        throw new RuntimeException(
                            sprintf(
                                'Insufficient stock for "%s" (available: %d, requested: %d).',
                                (string)$product['name'],
                                (int)$product['stock'],
                                $qty
                            )
                        );
                    }

                    $unitPrice = (float)$product['price'];
                    $orderTotal += $unitPrice * $qty;
                    $preparedItems[] = [
                        'product_id' => $pid,
                        'quantity'   => $qty,
                        'unit_price' => $unitPrice,
                    ];
                }

                $insertOrder = $pdo->prepare(
                    'INSERT INTO orders (customer_id, total, delivery_address, status) VALUES (?, ?, ?, ?)'
                );
                $insertOrder->execute([
                    (int)$user['user_id'],
                    round($orderTotal, 2),
                    $address,
                    'Pending',
                ]);
                $orderId = (int)$pdo->lastInsertId();

                $insertItem = $pdo->prepare(
                    'INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)'
                );
                $deductStock = $pdo->prepare(
                    'UPDATE products SET stock = stock - ? WHERE product_id = ?'
                );

                foreach ($preparedItems as $item) {
                    $insertItem->execute([
                        $orderId,
                        $item['product_id'],
                        $item['quantity'],
                        $item['unit_price'],
                    ]);
                    $deductStock->execute([
                        $item['quantity'],
                        $item['product_id'],
                    ]);
                }

                $pdo->commit();
                $_SESSION['clear_cart'] = true;
                setFlash('success', "Order #{$orderId} placed successfully.");
                redirect('orders');

            case 'update_status':
                if (!isAdmin()) {
                    setFlash('error', 'Only administrators can update order status.');
                    redirect('orders');
                }

                $orderId = (int)($_POST['order_id'] ?? 0);
                $status  = (string)($_POST['status'] ?? '');
                $allowed = ['Pending', 'Processing', 'Delivered'];

                if ($orderId <= 0 || !in_array($status, $allowed, true)) {
                    throw new InvalidArgumentException('Invalid order ID or status value.');
                }

                $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE order_id = ?');
                $stmt->execute([$status, $orderId]);

                setFlash('success', "Order #{$orderId} status updated to {$status}.");
                redirect('orders');

            case 'delete_order':
                if (!isAdmin()) {
                    setFlash('error', 'Only administrators can delete orders.');
                    redirect('orders');
                }

                $orderId = (int)($_POST['order_id'] ?? 0);
                if ($orderId <= 0) {
                    throw new InvalidArgumentException('Invalid order selected.');
                }

                $pdo->beginTransaction();

                $itemsStmt = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ?');
                $itemsStmt->execute([$orderId]);
                $items = $itemsStmt->fetchAll();

                $restoreStock = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE product_id = ?');
                foreach ($items as $item) {
                    $restoreStock->execute([(int)$item['quantity'], (int)$item['product_id']]);
                }

                $delOrder = $pdo->prepare('DELETE FROM orders WHERE order_id = ?');
                $delOrder->execute([$orderId]);

                $pdo->commit();
                setFlash('success', "Order #{$orderId} deleted and product stock restored.");
                redirect('orders');

            default:
                throw new InvalidArgumentException('Unsupported request action.');
        }
    } catch (PDOException $ex) {
        if ($pdo && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msg = ((string)$ex->getCode() === '23000')
            ? 'Cannot delete this item because it is referenced by existing records.'
            : 'Database error while processing your request.';
        setFlash('error', $msg);
        redirect($targetRoute);
    } catch (Throwable $ex) {
        if ($pdo && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('error', $ex->getMessage());
        redirect($targetRoute);
    }
}

// -----------------------------------------------------------------------------
// 4. Data Loading for Current GET View
// -----------------------------------------------------------------------------
$flash     = getFlash();
$user      = currentUser();
$dashLink  = dashboardUrl($user);
$clearCart = false;

if (!empty($_SESSION['clear_cart'])) {
    $clearCart = true;
    unset($_SESSION['clear_cart']);
}

$products   = [];
$categories = [];
$orders     = [];
$orderItems = [];

if ($pdo) {
    if ($route === 'home' || $route === 'products') {
        $products   = $pdo->query('SELECT * FROM products ORDER BY product_id DESC')->fetchAll();
        $categories = $pdo->query('SELECT DISTINCT category FROM products WHERE category <> "" ORDER BY category ASC')->fetchAll(PDO::FETCH_COLUMN);
    }

    if ($route === 'orders' && $user) {
        if (isAdmin()) {
            $orders = $pdo->query(
                'SELECT o.order_id, o.customer_id, o.order_date, o.total, o.delivery_address, o.status,
                        u.username, u.email
                 FROM orders o
                 JOIN users u ON o.customer_id = u.user_id
                 ORDER BY o.order_date DESC, o.order_id DESC'
            )->fetchAll();
        } else {
            $stmt = $pdo->prepare(
                'SELECT order_id, customer_id, order_date, total, delivery_address, status
                 FROM orders
                 WHERE customer_id = ?
                 ORDER BY order_date DESC, order_id DESC'
            );
            $stmt->execute([(int)$user['user_id']]);
            $orders = $stmt->fetchAll();
        }

        if (count($orders) > 0) {
            $orderIds     = array_map(static fn(array $o): int => (int)$o['order_id'], $orders);
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
            $itemsSql     = "SELECT oi.order_id, oi.quantity, oi.unit_price, p.name, p.unit
                             FROM order_items oi
                             JOIN products p ON oi.product_id = p.product_id
                             WHERE oi.order_id IN ({$placeholders})
                             ORDER BY oi.item_id ASC";
            $itemsStmt    = $pdo->prepare($itemsSql);
            $itemsStmt->execute($orderIds);

            foreach ($itemsStmt->fetchAll() as $row) {
                $orderItems[(int)$row['order_id']][] = $row;
            }
        }
    }
}

$pageTitle = match ($route) {
    'products' => 'Products - Online Grocery Store',
    'orders'   => 'Cart & Orders - Online Grocery Store',
    '404'      => 'Page Not Found - Online Grocery Store',
    default    => 'Online Grocery Store System',
};
$postActionRoute = $route === '404' ? 'home' : $route;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body data-clear-cart="<?= $clearCart ? '1' : '0' ?>">
    <header class="navbar">
        <div class="container">
            <a class="brand" href="?route=home">Grocery Store</a>
            <nav class="nav-links" aria-label="Primary Navigation">
                <a href="?route=home">Home</a>
                <a href="?route=products">Products</a>
                <a href="?route=orders">Orders (<span id="cart-count">0</span>)</a>
                <?php if ($user): ?>
                    <a href="<?= e($dashLink) ?>">Dashboard</a>
                    <span style="color:var(--muted);font-size:0.9rem;">
                        <?= e($user['username']) ?> (<?= e($user['role']) ?>)
                    </span>
                    <form method="POST" action="?route=<?= e($postActionRoute) ?>" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="btn btn-outline btn-sm">Logout</button>
                    </form>
                <?php else: ?>
                    <a href="login.php">Login</a>
                    <a href="register.php" class="btn btn-primary btn-sm">Register</a>
                <?php endif; ?>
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

        <?php
        switch ($route) {
            case 'home':
                ?>
                <section class="card">
                    <h1>Fresh Groceries Delivered to Your Door</h1>
                    <p style="color:var(--muted);margin-top:0.35rem;">
                        Shop everyday essentials, check live inventory, and track deliveries from one place.
                    </p>
                    <div style="margin-top:1.25rem;display:flex;gap:0.75rem;flex-wrap:wrap;">
                        <a href="?route=products" class="btn btn-primary">Browse Catalog</a>
                        <a href="?route=orders" class="btn btn-outline">Cart &amp; Orders</a>
                        <?php if ($user): ?>
                            <a href="<?= e($dashLink) ?>" class="btn btn-outline">
                                <?= isAdmin() ? 'Admin Dashboard' : 'My Dashboard' ?>
                            </a>
                        <?php else: ?>
                            <a href="login.php" class="btn btn-outline">Sign In</a>
                            <a href="register.php" class="btn btn-outline">Create Account</a>
                        <?php endif; ?>
                    </div>
                </section>

                <?php if (count($categories) > 0): ?>
                    <section class="card">
                        <h2 style="font-size:1.15rem;margin-bottom:0.75rem;">Shop by Category</h2>
                        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                            <?php foreach ($categories as $cat): ?>
                                <a href="?route=products&amp;category=<?= urlencode((string)$cat) ?>" class="btn btn-outline btn-sm">
                                    <?= e($cat) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
                <?php
                break;

            case 'products':
                $initialCategory = trim((string)($_GET['category'] ?? ''));
                ?>
                <section class="card">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
                        <div>
                            <h2>Grocery Catalog</h2>
                            <p style="color:var(--muted);font-size:0.9rem;">Search items, filter by category, or add items to your cart.</p>
                        </div>
                        <a href="?route=orders" class="btn btn-outline btn-sm">
                            Go to Cart (<span id="cart-count-bar">0</span>)
                        </a>
                    </div>

                    <div style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-top:1rem;">
                        <input
                            type="text"
                            id="product-search"
                            class="form-control"
                            style="max-width:280px;"
                            placeholder="Search by product name..."
                            aria-label="Search products"
                        >
                        <select id="product-category" class="form-control" style="max-width:220px;" aria-label="Filter by category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat) ?>" <?= $initialCategory === (string)$cat ? 'selected' : '' ?>>
                                    <?= e($cat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </section>

                <?php if (count($products) === 0): ?>
                    <div class="card"><p>No products are available right now.</p></div>
                <?php else: ?>
                    <section class="grid" id="product-grid">
                        <?php foreach ($products as $p): ?>
                            <?php $stock = (int)$p['stock']; ?>
                            <article
                                class="card"
                                data-product-card
                                data-name="<?= e($p['name']) ?>"
                                data-category="<?= e($p['category']) ?>"
                            >
                                <small style="color:var(--muted);font-weight:600;"><?= e($p['category']) ?></small>
                                <h3 style="margin-top:0.2rem;"><?= e($p['name']) ?></h3>
                                <p style="margin-top:0.35rem;">
                                    <strong><?= formatMoney($p['price']) ?></strong>
                                    <span style="color:var(--muted);">/ <?= e($p['unit']) ?></span>
                                </p>
                                <p style="margin-top:0.35rem;">
                                    <?php if ($stock > 0): ?>
                                        <span style="color:var(--primary-dark);font-size:0.9rem;">
                                            In stock: <?= $stock ?> <?= e($p['unit']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-out">Out of stock</span>
                                    <?php endif; ?>
                                </p>
                                <div style="margin-top:0.9rem;display:flex;gap:0.5rem;align-items:center;">
                                    <button
                                        type="button"
                                        class="btn btn-primary btn-sm"
                                        data-add-cart
                                        data-id="<?= (int)$p['product_id'] ?>"
                                        data-name="<?= e($p['name']) ?>"
                                        data-price="<?= e($p['price']) ?>"
                                        data-unit="<?= e($p['unit']) ?>"
                                        data-stock="<?= $stock ?>"
                                        <?= $stock <= 0 ? 'disabled' : '' ?>
                                    >
                                        Add to Cart
                                    </button>

                                    <?php if (isAdmin()): ?>
                                        <form
                                            method="POST"
                                            action="?route=products"
                                            data-confirm="Delete &quot;<?= e($p['name']) ?>&quot;?"
                                            style="display:inline;"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="delete_product">
                                            <input type="hidden" name="product_id" value="<?= (int)$p['product_id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>

                <?php if (isAdmin()): ?>
                    <section class="card">
                        <h3>Quick Add Product (Admin)</h3>
                        <form method="POST" action="?route=products" style="margin-top:0.75rem;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="action" value="add_product">
                            <div class="grid">
                                <div class="form-group">
                                    <label for="prod-name">Product Name</label>
                                    <input type="text" id="prod-name" name="name" class="form-control" maxlength="150" required>
                                </div>
                                <div class="form-group">
                                    <label for="prod-category">Category</label>
                                    <input type="text" id="prod-category" name="category" class="form-control" maxlength="100" placeholder="Food, Drinks, Bakery..." required>
                                </div>
                                <div class="form-group">
                                    <label for="prod-price">Unit Price</label>
                                    <input type="number" id="prod-price" name="price" step="0.01" min="0.01" class="form-control" required>
                                </div>
                                <div class="form-group">
                                    <label for="prod-stock">Initial Stock</label>
                                    <input type="number" id="prod-stock" name="stock" min="0" class="form-control" required>
                                </div>
                                <div class="form-group">
                                    <label for="prod-unit">Unit</label>
                                    <input type="text" id="prod-unit" name="unit" class="form-control" maxlength="50" placeholder="Kg, Litre, Piece..." required>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary">Save Product</button>
                        </form>
                    </section>
                <?php endif; ?>
                <?php
                break;

            case 'orders':
                ?>
                <section class="card">
                    <h2>Shopping Cart &amp; Checkout</h2>
                    <div id="cart-items" style="margin-top:0.5rem;"></div>
                    <p style="margin-top:0.85rem;font-size:1.05rem;">
                        <strong>Order Total: <span id="cart-total">0.00</span></strong>
                    </p>

                    <?php if ($user): ?>
                        <form id="checkout-form" method="POST" action="?route=orders" style="margin-top:1rem;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="action" value="place_order">
                            <input type="hidden" name="cart_items" id="cart-payload" value="[]">
                            <div class="form-group">
                                <label for="delivery-address">Delivery Address</label>
                                <textarea
                                    id="delivery-address"
                                    name="delivery_address"
                                    rows="2"
                                    maxlength="255"
                                    class="form-control"
                                    placeholder="Enter street, landmark, and city..."
                                    required
                                ></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Place Order</button>
                        </form>
                    <?php else: ?>
                        <div style="margin-top:1rem;display:flex;gap:0.5rem;flex-wrap:wrap;">
                            <a href="login.php" class="btn btn-primary btn-sm">Login to Checkout</a>
                            <a href="register.php" class="btn btn-outline btn-sm">Create Account</a>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="card">
                    <h2><?= isAdmin() ? 'All Customer Orders' : 'My Orders' ?></h2>
                    <?php if (!$user): ?>
                        <p style="margin-top:0.5rem;color:var(--muted);">
                            Please <a href="login.php">sign in</a> to view your order history.
                        </p>
                    <?php elseif (count($orders) === 0): ?>
                        <p style="margin-top:0.5rem;color:var(--muted);">No orders placed yet.</p>
                    <?php else: ?>
                        <div class="table-wrap" style="margin-top:0.75rem;">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Order</th>
                                        <?php if (isAdmin()): ?><th>Customer</th><?php endif; ?>
                                        <th>Date</th>
                                        <th>Items</th>
                                        <th>Delivery Address</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <?php if (isAdmin()): ?><th>Manage</th><?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orders as $o): ?>
                                        <?php
                                        $oid   = (int)$o['order_id'];
                                        $st    = (string)$o['status'];
                                        $items = $orderItems[$oid] ?? [];
                                        ?>
                                        <tr>
                                            <td><strong>#<?= $oid ?></strong></td>
                                            <?php if (isAdmin()): ?>
                                                <td>
                                                    <?= e($o['username']) ?><br>
                                                    <small style="color:var(--muted);"><?= e($o['email']) ?></small>
                                                </td>
                                            <?php endif; ?>
                                            <td><?= e($o['order_date']) ?></td>
                                            <td>
                                                <?php if (count($items) === 0): ?>
                                                    <small style="color:var(--muted);">—</small>
                                                <?php else: ?>
                                                    <ul style="list-style:none;font-size:0.88rem;">
                                                        <?php foreach ($items as $it): ?>
                                                            <li>
                                                                <?= e($it['name']) ?> &times; <?= (int)$it['quantity'] ?> <?= e($it['unit']) ?>
                                                                <small style="color:var(--muted);">(@ <?= formatMoney($it['unit_price']) ?>)</small>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e($o['delivery_address']) ?></td>
                                            <td><strong><?= formatMoney($o['total']) ?></strong></td>
                                            <td><span class="badge <?= e(orderBadgeClass($st)) ?>"><?= e($st) ?></span></td>
                                            <?php if (isAdmin()): ?>
                                                <td>
                                                    <form method="POST" action="?route=orders" style="display:inline-flex;gap:0.35rem;align-items:center;margin-bottom:0.35rem;">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                                                        <select name="status" class="form-control" style="padding:0.25rem 0.45rem;font-size:0.82rem;">
                                                            <?php foreach (['Pending', 'Processing', 'Delivered'] as $opt): ?>
                                                                <option value="<?= e($opt) ?>" <?= $st === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="btn btn-outline btn-sm">Save</button>
                                                    </form>
                                                    <form
                                                        method="POST"
                                                        action="?route=orders"
                                                        data-confirm="Delete order #<?= $oid ?> and restore item stock?"
                                                        style="display:inline;"
                                                    >
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                        <input type="hidden" name="action" value="delete_order">
                                                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                    </form>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
                <?php
                break;

            default:
                ?>
                <section class="card">
                    <h1>Page Not Found (404)</h1>
                    <p style="color:var(--muted);margin-top:0.35rem;">
                        The page you requested does not exist.
                    </p>
                    <div style="margin-top:1rem;display:flex;gap:0.5rem;flex-wrap:wrap;">
                        <a href="?route=home" class="btn btn-primary btn-sm">Store Home</a>
                        <a href="?route=products" class="btn btn-outline btn-sm">Browse Products</a>
                    </div>
                </section>
                <?php
                break;
        }
        ?>
    </main>

    <script src="assets/js/app.js"></script>
</body>
</html>