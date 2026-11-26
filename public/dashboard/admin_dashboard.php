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

// Handle POST logout
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please try again.');
        header('Location: admin_dashboard.php');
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
}

// Require logged-in admin user
$sessionUser = $_SESSION['user'] ?? null;
if (!is_array($sessionUser) || empty($sessionUser['user_id'])) {
    setFlash('error', 'Please sign in first to access the admin dashboard.');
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
// 3. Load Admin Profile, Store Metrics & Recent Deliveries
// -----------------------------------------------------------------------------
$adminProfile = [
    'user_id'    => $adminId,
    'username'   => (string)($sessionUser['username'] ?? 'Admin'),
    'email'      => (string)($sessionUser['email'] ?? ''),
    'role'       => $sessionRole,
    'created_at' => null,
];

$metrics = [
    'total_products'   => 0,
    'low_stock_count'  => 0,
    'out_stock_count'  => 0,
    'active_orders'    => 0,
    'delivered_orders' => 0,
    'customer_count'   => 0,
    'total_revenue'    => 0.0,
];

$recentOrders = [];
$orderItems   = [];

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

    $prodMetrics = $pdo->query(
        'SELECT
            COUNT(*) AS total_products,
            COALESCE(SUM(CASE WHEN stock > 0 AND stock <= 5 THEN 1 ELSE 0 END), 0) AS low_stock_count,
            COALESCE(SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END), 0) AS out_stock_count
         FROM products'
    )->fetch();
    if ($prodMetrics) {
        $metrics['total_products']  = (int)$prodMetrics['total_products'];
        $metrics['low_stock_count'] = (int)$prodMetrics['low_stock_count'];
        $metrics['out_stock_count'] = (int)$prodMetrics['out_stock_count'];
    }

    $orderMetrics = $pdo->query(
        'SELECT
            COALESCE(SUM(CASE WHEN status IN ("Pending", "Processing") THEN 1 ELSE 0 END), 0) AS active_orders,
            COALESCE(SUM(CASE WHEN status = "Delivered" THEN 1 ELSE 0 END), 0) AS delivered_orders,
            COALESCE(SUM(total), 0) AS total_revenue
         FROM orders'
    )->fetch();
    if ($orderMetrics) {
        $metrics['active_orders']    = (int)$orderMetrics['active_orders'];
        $metrics['delivered_orders'] = (int)$orderMetrics['delivered_orders'];
        $metrics['total_revenue']    = (float)$orderMetrics['total_revenue'];
    }

    $custMetrics = $pdo->query(
        'SELECT COUNT(*) FROM users WHERE role = "customer"'
    )->fetchColumn();
    $metrics['customer_count'] = (int)$custMetrics;

    $ordersStmt = $pdo->query(
        'SELECT o.order_id, o.order_date, o.total, o.delivery_address, o.status,
                u.username AS customer_name, u.email AS customer_email
         FROM orders o
         LEFT JOIN users u ON o.customer_id = u.user_id
         ORDER BY o.order_date DESC, o.order_id DESC
         LIMIT 8'
    );
    $recentOrders = $ordersStmt->fetchAll();

    if (count($recentOrders) > 0) {
        $orderIds     = array_map(static fn(array $o): int => (int)$o['order_id'], $recentOrders);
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

$flash           = getFlash();
$initialChar     = strtoupper(mb_substr((string)$adminProfile['username'], 0, 1) ?: 'A');
$fallbackBackUrl = '../index.php?route=home';
$attentionStock  = $metrics['low_stock_count'] + $metrics['out_stock_count'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Online Grocery Store</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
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
            <a href="admin_dashboard.php" class="sidebar-link is-active">
                <span>Admin Overview</span>
            </a>
            <a href="manage_products.php" class="sidebar-link">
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
            <form method="POST" action="admin_dashboard.php">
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
                <a href="manage_products.php">Products</a>
                <a href="manage_deliveries.php">Deliveries</a>
                <a href="manage_customers.php">Customers</a>
                <a href="browse_groceries.php">Cart (<span id="cart-count">0</span>)</a>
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

        <?php if ($attentionStock > 0): ?>
            <div class="alert alert-error" role="status">
                Inventory alert: <strong><?= $metrics['out_stock_count'] ?></strong> out of stock and
                <strong><?= $metrics['low_stock_count'] ?></strong> low stock (5 or fewer units).
                <a href="manage_products.php" style="color: inherit; font-weight: 700; text-decoration: underline;">Review Products</a>
            </div>
        <?php endif; ?>

        <!-- Welcome & Quick Management Actions -->
        <section class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
            <div>
                <h1 style="font-size: 1.4rem;">Admin Control Center — <?= e($adminProfile['username']) ?></h1>
                <p class="muted" style="font-size: 0.9rem;">
                    Manage grocery catalog stock, track and update customer deliveries, and oversee customer accounts.
                </p>
            </div>
            <div style="display: flex; gap: 0.55rem; flex-wrap: wrap;">
                <a href="manage_products.php" class="btn btn-primary btn-sm">Manage Products</a>
                <a href="manage_deliveries.php" class="btn btn-outline btn-sm">Manage Deliveries</a>
                <a href="manage_customers.php" class="btn btn-outline btn-sm">Manage Customers</a>
            </div>
        </section>

        <!-- Key Metrics -->
        <section class="stats-grid" aria-label="Store Summary Metrics">
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Total Products</div>
                <div class="stat-value"><?= $metrics['total_products'] ?></div>
            </div>
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Low / Out of Stock</div>
                <div class="stat-value"><?= $attentionStock ?></div>
            </div>
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Active Deliveries</div>
                <div class="stat-value"><?= $metrics['active_orders'] ?></div>
            </div>
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Delivered Orders</div>
                <div class="stat-value"><?= $metrics['delivered_orders'] ?></div>
            </div>
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Customers</div>
                <div class="stat-value"><?= $metrics['customer_count'] ?></div>
            </div>
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Order Revenue</div>
                <div class="stat-value"><?= formatMoney($metrics['total_revenue']) ?></div>
            </div>
        </section>

        <!-- Recent Deliveries & Orders -->
        <section class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                <h2>Recent Orders &amp; Deliveries</h2>
                <a href="manage_deliveries.php" class="btn btn-outline btn-sm">All Deliveries</a>
            </div>

            <?php if (count($recentOrders) === 0): ?>
                <p class="muted" style="margin-top: 0.75rem;">
                    No orders have been placed yet.
                </p>
            <?php else: ?>
                <div class="table-wrap" style="margin-top: 0.85rem;">
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Items</th>
                                <th>Delivery Address</th>
                                <th>Total</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $o): ?>
                                <?php
                                $oid   = (int)$o['order_id'];
                                $st    = (string)$o['status'];
                                $items = $orderItems[$oid] ?? [];
                                $cust  = (string)($o['customer_name'] ?? 'Unknown Customer');
                                ?>
                                <tr>
                                    <td><strong>#<?= $oid ?></strong></td>
                                    <td>
                                        <div style="font-weight: 600;"><?= e($cust) ?></div>
                                        <?php if (!empty($o['customer_email'])): ?>
                                            <small class="muted"><?= e($o['customer_email']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($o['order_date']) ?></td>
                                    <td>
                                        <?php if (count($items) === 0): ?>
                                            <small class="muted">—</small>
                                        <?php else: ?>
                                            <ul style="list-style: none; font-size: 0.88rem;">
                                                <?php foreach ($items as $it): ?>
                                                    <li>
                                                        <?= e($it['name']) ?> &times; <?= (int)$it['quantity'] ?> <?= e($it['unit']) ?>
                                                        <small class="muted">(@ <?= formatMoney($it['unit_price']) ?>)</small>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($o['delivery_address']) ?></td>
                                    <td><strong><?= formatMoney($o['total']) ?></strong></td>
                                    <td><span class="badge badge-<?= e(strtolower($st)) ?>"><?= e($st) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script src="../assets/js/app.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const backBtn = document.getElementById('back-button');
            if (backBtn) {
                backBtn.addEventListener('click', (e) => {
                    const fallback = backBtn.dataset.fallback || '../index.php?route=home';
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