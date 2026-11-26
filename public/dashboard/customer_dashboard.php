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
    $dbError = 'Unable to connect to database. Please check MySQL and configuration.';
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
        header('Location: customer_dashboard.php');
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

// Require logged-in user
$sessionUser = $_SESSION['user'] ?? null;
if (!$sessionUser || empty($sessionUser['user_id'])) {
    setFlash('error', 'Please sign in first to access your customer dashboard.');
    header('Location: ../login.php');
    exit;
}

$userId = (int)$sessionUser['user_id'];

// -----------------------------------------------------------------------------
// 3. Load Customer Profile, Order Metrics & Recent Orders
// -----------------------------------------------------------------------------
$profile = [
    'user_id'    => $userId,
    'username'   => (string)($sessionUser['username'] ?? 'Customer'),
    'email'      => (string)($sessionUser['email'] ?? ''),
    'role'       => (string)($sessionUser['role'] ?? 'customer'),
    'created_at' => null,
];

$stats = [
    'total_orders' => 0,
    'total_spent'  => 0.0,
    'pending'      => 0,
    'processing'   => 0,
    'delivered'    => 0,
];

$orders     = [];
$orderItems = [];

if ($pdo) {
    $userStmt = $pdo->prepare(
        'SELECT user_id, username, email, role, created_at
         FROM users
         WHERE user_id = ?
         LIMIT 1'
    );
    $userStmt->execute([$userId]);
    $dbUser = $userStmt->fetch();

    if ($dbUser) {
        $profile = $dbUser;
        $_SESSION['user']['username'] = (string)$dbUser['username'];
        $_SESSION['user']['email']    = (string)$dbUser['email'];
        $_SESSION['user']['role']     = (string)$dbUser['role'];
    }

    $statStmt = $pdo->prepare(
        'SELECT
            COUNT(*) AS total_orders,
            COALESCE(SUM(total), 0) AS total_spent,
            COALESCE(SUM(CASE WHEN status = "Pending" THEN 1 ELSE 0 END), 0) AS pending,
            COALESCE(SUM(CASE WHEN status = "Processing" THEN 1 ELSE 0 END), 0) AS processing,
            COALESCE(SUM(CASE WHEN status = "Delivered" THEN 1 ELSE 0 END), 0) AS delivered
         FROM orders
         WHERE customer_id = ?'
    );
    $statStmt->execute([$userId]);
    $statRow = $statStmt->fetch();
    if ($statRow) {
        $stats = [
            'total_orders' => (int)$statRow['total_orders'],
            'total_spent'  => (float)$statRow['total_spent'],
            'pending'      => (int)$statRow['pending'],
            'processing'   => (int)$statRow['processing'],
            'delivered'    => (int)$statRow['delivered'],
        ];
    }

    $orderStmt = $pdo->prepare(
        'SELECT order_id, order_date, total, delivery_address, status
         FROM orders
         WHERE customer_id = ?
         ORDER BY order_date DESC
         LIMIT 10'
    );
    $orderStmt->execute([$userId]);
    $orders = $orderStmt->fetchAll();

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

$flash       = getFlash();
$initialChar = strtoupper(mb_substr((string)$profile['username'], 0, 1) ?: 'C');
$isAdminUser = ((string)$profile['role'] === 'admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard - Online Grocery Store</title>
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
            <span id="sidebar-title" class="brand">Customer Menu</span>
            <button type="button" id="close-sidebar-btn" class="sidebar-close" aria-label="Close navigation menu">&times;</button>
        </div>

        <div class="profile-box">
            <div class="avatar-circle" aria-hidden="true"><?= e($initialChar) ?></div>
            <div style="min-width: 0;">
                <div style="font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    <?= e($profile['username']) ?>
                </div>
                <div style="font-size: 0.82rem; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    <?= e($profile['email']) ?>
                </div>
                <span class="role-pill"><?= e(ucfirst((string)$profile['role'])) ?></span>
            </div>
        </div>

        <nav class="sidebar-nav" aria-label="Customer Dashboard Navigation">
            <a href="customer_dashboard.php" class="sidebar-link is-active">
                <span>Dashboard Overview</span>
            </a>
            <a href="customer_profile.php" class="sidebar-link">
                <span>Customer Profile</span>
            </a>
            <a href="browse_groceries.php" class="sidebar-link">
                <span>Browse Groceries</span>
            </a>
            <a href="my_orders_cart.php" class="sidebar-link">
                <span>My Orders &amp; Cart</span>
            </a>
            <a href="../index.php?route=home" class="sidebar-link">
                <span>Store Home</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <?php if (!empty($profile['created_at'])): ?>
                <p style="font-size: 0.78rem; color: var(--muted); margin-bottom: 0.65rem;">
                    Member since: <strong><?= e(substr((string)$profile['created_at'], 0, 10)) ?></strong>
                </p>
            <?php endif; ?>
            <form method="POST" action="customer_dashboard.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="btn btn-danger btn-sm" style="width: 100%;">Logout</button>
            </form>
        </div>
    </aside>

    <!-- Top Header -->
    <header class="navbar">
        <div class="container">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <button type="button" id="open-sidebar-btn" class="btn btn-outline btn-sm" aria-controls="left-sidebar-modal" aria-expanded="false">
                    &#9776; Menu
                </button>
                <a class="brand" href="customer_dashboard.php">Customer Dashboard</a>
            </div>

            <nav class="nav-links" aria-label="Main Bar">
                <a href="browse_groceries.php">Browse Groceries</a>
                <a href="my_orders_cart.php">Cart (<span id="cart-count">0</span>)</a>
                <a href="customer_profile.php"><?= e($profile['username']) ?></a>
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

        <?php if ($isAdminUser): ?>
            <div class="alert alert-success">
                You are signed in with an <strong>admin</strong> account. This view shows customer-level data for your session.
            </div>
        <?php endif; ?>

        <section class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
            <div>
                <h1 style="font-size: 1.4rem;">Welcome back, <?= e($profile['username']) ?></h1>
                <p class="muted" style="font-size: 0.9rem;">
                    Track your grocery orders, check delivery status, and start a new basket.
                </p>
            </div>
            <div style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
                <a href="browse_groceries.php" class="btn btn-primary">Browse Groceries</a>
                <a href="my_orders_cart.php" class="btn btn-outline">My Orders &amp; Cart</a>
            </div>
        </section>

        <section class="stats-grid" aria-label="Order Summary">
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Total Orders</div>
                <div class="stat-value"><?= $stats['total_orders'] ?></div>
            </div>
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Total Spent</div>
                <div class="stat-value"><?= formatMoney($stats['total_spent']) ?></div>
            </div>
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Pending / Processing</div>
                <div class="stat-value"><?= $stats['pending'] + $stats['processing'] ?></div>
            </div>
            <div class="card" style="margin-bottom: 0;">
                <div class="stat-label">Delivered</div>
                <div class="stat-value"><?= $stats['delivered'] ?></div>
            </div>
        </section>

        <section class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                <h2>Recent Orders</h2>
                <a href="my_orders_cart.php" class="btn btn-outline btn-sm">Full Order History</a>
            </div>

            <?php if (count($orders) === 0): ?>
                <p class="muted" style="margin-top: 0.75rem;">
                    You haven't placed any orders yet. <a href="browse_groceries.php" style="color: var(--primary); font-weight: 600;">Browse groceries</a> to get started.
                </p>
            <?php else: ?>
                <div class="table-wrap" style="margin-top: 0.85rem;">
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Date</th>
                                <th>Items</th>
                                <th>Delivery Address</th>
                                <th>Total</th>
                                <th>Status</th>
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
</body>
</html>