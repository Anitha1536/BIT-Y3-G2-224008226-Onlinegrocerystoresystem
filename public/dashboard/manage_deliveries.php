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

function buildDeliveriesUrl(string $statusFilter, string $searchQuery): string
{
    $params = [];
    if ($statusFilter !== '' && $statusFilter !== 'all') {
        $params['status'] = $statusFilter;
    }
    if ($searchQuery !== '') {
        $params['q'] = $searchQuery;
    }
    $query = http_build_query($params);
    return 'manage_deliveries.php' . ($query !== '' ? ('?' . $query) : '');
}

// Require logged-in admin user
$sessionUser = $_SESSION['user'] ?? null;
if (!is_array($sessionUser) || empty($sessionUser['user_id'])) {
    setFlash('error', 'Please sign in first to manage deliveries.');
    header('Location: ../login.php');
    exit;
}

$sessionRole = (string)($sessionUser['role'] ?? 'customer');
if ($sessionRole !== 'admin') {
    setFlash('error', 'Access denied. Administrator privileges are required.');
    header('Location: customer_dashboard.php');
    exit;
}

$adminId       = (int)$sessionUser['user_id'];
$allowedStatus = ['Pending', 'Processing', 'Delivered'];

// -----------------------------------------------------------------------------
// 3. Handle POST Actions (Logout & Update Delivery Status)
// -----------------------------------------------------------------------------
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: manage_deliveries.php');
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
        header('Location: manage_deliveries.php');
        exit;
    }

    try {
        if ($action === 'update_status') {
            $orderId   = (int)($_POST['order_id'] ?? 0);
            $newStatus = trim((string)($_POST['status'] ?? ''));

            if ($orderId <= 0) {
                throw new InvalidArgumentException('Invalid order selected.');
            }
            if (!in_array($newStatus, $allowedStatus, true)) {
                throw new InvalidArgumentException('Invalid delivery status selected.');
            }

            $chkStmt = $pdo->prepare('SELECT order_id, status FROM orders WHERE order_id = ? LIMIT 1');
            $chkStmt->execute([$orderId]);
            $existingOrder = $chkStmt->fetch();

            if (!$existingOrder) {
                throw new RuntimeException('Order #' . $orderId . ' was not found.');
            }

            $updStmt = $pdo->prepare('UPDATE orders SET status = ? WHERE order_id = ?');
            $updStmt->execute([$newStatus, $orderId]);

            setFlash('success', 'Order #' . $orderId . ' status updated to ' . $newStatus . '.');
            header('Location: manage_deliveries.php');
            exit;
        }

        throw new InvalidArgumentException('Unsupported delivery action.');
    } catch (Throwable $ex) {
        setFlash('error', $ex->getMessage());
        header('Location: manage_deliveries.php');
        exit;
    }
}

// -----------------------------------------------------------------------------
// 4. Load Admin Profile, Status Summary & Filtered Orders
// -----------------------------------------------------------------------------
$statusFilter = trim((string)($_GET['status'] ?? 'all'));
$searchQuery  = trim((string)($_GET['q'] ?? ''));

if (!in_array($statusFilter, ['all', 'Pending', 'Processing', 'Delivered'], true)) {
    $statusFilter = 'all';
}

$adminProfile = [
    'user_id'    => $adminId,
    'username'   => (string)($sessionUser['username'] ?? 'Admin'),
    'email'      => (string)($sessionUser['email'] ?? ''),
    'role'       => $sessionRole,
    'created_at' => null,
];

$statusCounts = [
    'all'        => 0,
    'Pending'    => 0,
    'Processing' => 0,
    'Delivered'  => 0,
];

$orders     = [];
$orderItems = [];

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

    $cntRow = $pdo->query(
        'SELECT
            COUNT(*) AS all_count,
            COALESCE(SUM(CASE WHEN status = "Pending" THEN 1 ELSE 0 END), 0) AS pending_count,
            COALESCE(SUM(CASE WHEN status = "Processing" THEN 1 ELSE 0 END), 0) AS processing_count,
            COALESCE(SUM(CASE WHEN status = "Delivered" THEN 1 ELSE 0 END), 0) AS delivered_count
         FROM orders'
    )->fetch();
    if ($cntRow) {
        $statusCounts = [
            'all'        => (int)$cntRow['all_count'],
            'Pending'    => (int)$cntRow['pending_count'],
            'Processing' => (int)$cntRow['processing_count'],
            'Delivered'  => (int)$cntRow['delivered_count'],
        ];
    }

    $whereClauses = [];
    $params       = [];

    if ($statusFilter !== 'all') {
        $whereClauses[] = 'o.status = ?';
        $params[]       = $statusFilter;
    }

    if ($searchQuery !== '') {
        if (ctype_digit($searchQuery)) {
            $whereClauses[] = '(o.order_id = ? OR o.delivery_address LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
            $params[]       = (int)$searchQuery;
            $like           = '%' . $searchQuery . '%';
            $params[]       = $like;
            $params[]       = $like;
            $params[]       = $like;
        } else {
            $whereClauses[] = '(o.delivery_address LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
            $like           = '%' . $searchQuery . '%';
            $params[]       = $like;
            $params[]       = $like;
            $params[]       = $like;
        }
    }

    $whereSql = count($whereClauses) > 0 ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

    $orderSql  = "SELECT o.order_id, o.customer_id, o.order_date, o.total, o.delivery_address, o.status,
                         u.username AS customer_name, u.email AS customer_email
                  FROM orders o
                  LEFT JOIN users u ON o.customer_id = u.user_id
                  {$whereSql}
                  ORDER BY o.order_date DESC, o.order_id DESC";
    $orderStmt = $pdo->prepare($orderSql);
    $orderStmt->execute($params);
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

$flash           = getFlash();
$initialChar     = strtoupper(mb_substr((string)$adminProfile['username'], 0, 1) ?: 'A');
$fallbackBackUrl = 'admin_dashboard.php';
$hasActiveFilter = ($statusFilter !== 'all' || $searchQuery !== '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Deliveries - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .status-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
            margin-bottom: 0.9rem;
        }

        .status-tab {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.38rem 0.75rem;
            border-radius: 999px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .status-tab:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .status-tab.is-active {
            background: var(--primary-soft);
            border-color: var(--primary);
            color: #166534;
        }

        .status-update-form {
            display: flex;
            gap: 0.4rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .status-select {
            padding: 0.34rem 0.55rem;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--surface);
            color: var(--text);
            font-size: 0.84rem;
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
            <a href="manage_products.php" class="sidebar-link">
                <span>Manage Products</span>
            </a>
            <a href="manage_deliveries.php" class="sidebar-link is-active">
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
            <form method="POST" action="manage_deliveries.php">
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
                <a href="manage_products.php">Products</a>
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

        <!-- Page Header -->
        <section class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
            <div>
                <h1 style="font-size: 1.4rem;">Manage Deliveries</h1>
                <p class="muted" style="font-size: 0.9rem;">
                    Review customer orders, inspect delivery addresses and items, and update fulfillment status.
                </p>
            </div>
            <div style="display: flex; gap: 0.55rem; flex-wrap: wrap;">
                <a href="manage_products.php" class="btn btn-outline btn-sm">Manage Products</a>
                <a href="manage_customers.php" class="btn btn-outline btn-sm">Manage Customers</a>
            </div>
        </section>

        <!-- Filter Tabs, Search & Orders Table -->
        <section class="card">
            <div class="status-tabs" role="navigation" aria-label="Filter Orders by Delivery Status">
                <a
                    href="<?= e(buildDeliveriesUrl('all', $searchQuery)) ?>"
                    class="status-tab <?= $statusFilter === 'all' ? 'is-active' : '' ?>"
                >
                    All Orders (<?= $statusCounts['all'] ?>)
                </a>
                <a
                    href="<?= e(buildDeliveriesUrl('Pending', $searchQuery)) ?>"
                    class="status-tab <?= $statusFilter === 'Pending' ? 'is-active' : '' ?>"
                >
                    Pending (<?= $statusCounts['Pending'] ?>)
                </a>
                <a
                    href="<?= e(buildDeliveriesUrl('Processing', $searchQuery)) ?>"
                    class="status-tab <?= $statusFilter === 'Processing' ? 'is-active' : '' ?>"
                >
                    Processing (<?= $statusCounts['Processing'] ?>)
                </a>
                <a
                    href="<?= e(buildDeliveriesUrl('Delivered', $searchQuery)) ?>"
                    class="status-tab <?= $statusFilter === 'Delivered' ? 'is-active' : '' ?>"
                >
                    Delivered (<?= $statusCounts['Delivered'] ?>)
                </a>
            </div>

            <form method="GET" action="manage_deliveries.php" class="filter-row" style="margin-top: 0;">
                <?php if ($statusFilter !== 'all'): ?>
                    <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                <?php endif; ?>

                <input
                    type="text"
                    name="q"
                    class="form-control"
                    style="max-width: 290px;"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Search order #, customer, or address..."
                    aria-label="Search deliveries"
                >

                <button type="submit" class="btn btn-outline btn-sm">Search</button>

                <?php if ($hasActiveFilter): ?>
                    <a href="manage_deliveries.php" class="btn btn-outline btn-sm">Reset</a>
                <?php endif; ?>
            </form>

            <?php if (count($orders) === 0): ?>
                <p class="muted" style="margin-top: 0.85rem;">
                    No orders found matching your current filter.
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
                                <th>Status &amp; Update</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $o): ?>
                                <?php
                                $oid    = (int)$o['order_id'];
                                $st     = (string)$o['status'];
                                $badge  = in_array(strtolower($st), ['pending', 'processing', 'delivered'], true) ? strtolower($st) : 'pending';
                                $items  = $orderItems[$oid] ?? [];
                                $cust   = (string)($o['customer_name'] ?? 'Customer #' . (int)$o['customer_id']);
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
                                    <td>
                                        <div style="margin-bottom: 0.45rem;">
                                            <span class="badge badge-<?= e($badge) ?>"><?= e($st) ?></span>
                                        </div>
                                        <form method="POST" action="manage_deliveries.php" class="status-update-form">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="order_id" value="<?= $oid ?>">
                                            <select name="status" class="status-select" aria-label="Delivery status for order #<?= $oid ?>">
                                                <?php foreach ($allowedStatus as $optStatus): ?>
                                                    <option value="<?= e($optStatus) ?>" <?= $st === $optStatus ? 'selected' : '' ?>>
                                                        <?= e($optStatus) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-primary btn-sm">Update</button>
                                        </form>
                                    </td>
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