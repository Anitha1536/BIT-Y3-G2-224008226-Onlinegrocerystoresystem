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

function buildCustomersUrl(string $roleFilter, string $searchQuery): string
{
    $params = [];
    if ($roleFilter !== '' && $roleFilter !== 'all') {
        $params['role'] = $roleFilter;
    }
    if ($searchQuery !== '') {
        $params['q'] = $searchQuery;
    }
    $query = http_build_query($params);
    return 'manage_customers.php' . ($query !== '' ? ('?' . $query) : '');
}

// Require logged-in admin user
$sessionUser = $_SESSION['user'] ?? null;
if (!is_array($sessionUser) || empty($sessionUser['user_id'])) {
    setFlash('error', 'Please sign in first to manage customers.');
    header('Location: ../login.php');
    exit;
}

$sessionRole = (string)($sessionUser['role'] ?? 'customer');
if ($sessionRole !== 'admin') {
    setFlash('error', 'Access denied. Administrator privileges are required.');
    header('Location: customer_dashboard.php');
    exit;
}

$adminId      = (int)$sessionUser['user_id'];
$allowedRoles = ['customer', 'admin'];

// -----------------------------------------------------------------------------
// 3. Handle POST Actions (Logout, Update Role, Delete Account)
// -----------------------------------------------------------------------------
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: manage_customers.php');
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
        header('Location: manage_customers.php');
        exit;
    }

    try {
        if ($action === 'update_role') {
            $targetUserId = (int)($_POST['user_id'] ?? 0);
            $newRole      = trim((string)($_POST['role'] ?? ''));

            if ($targetUserId <= 0) {
                throw new InvalidArgumentException('Invalid account selected.');
            }
            if (!in_array($newRole, $allowedRoles, true)) {
                throw new InvalidArgumentException('Invalid role selected.');
            }
            if ($targetUserId === $adminId) {
                throw new RuntimeException('You cannot change your own role while signed in.');
            }

            $chkStmt = $pdo->prepare('SELECT user_id, username, role FROM users WHERE user_id = ? LIMIT 1');
            $chkStmt->execute([$targetUserId]);
            $targetUser = $chkStmt->fetch();
            if (!$targetUser) {
                throw new RuntimeException('Account #' . $targetUserId . ' was not found.');
            }

            $updStmt = $pdo->prepare('UPDATE users SET role = ? WHERE user_id = ?');
            $updStmt->execute([$newRole, $targetUserId]);

            setFlash(
                'success',
                'Updated role for "' . (string)$targetUser['username'] . '" to ' . $newRole . '.'
            );
            header('Location: manage_customers.php');
            exit;
        }

        if ($action === 'delete_user') {
            $targetUserId = (int)($_POST['user_id'] ?? 0);
            if ($targetUserId <= 0) {
                throw new InvalidArgumentException('Invalid account selected for deletion.');
            }
            if ($targetUserId === $adminId) {
                throw new RuntimeException('You cannot delete your own currently signed-in admin account.');
            }

            $chkStmt = $pdo->prepare('SELECT user_id, username FROM users WHERE user_id = ? LIMIT 1');
            $chkStmt->execute([$targetUserId]);
            $targetUser = $chkStmt->fetch();
            if (!$targetUser) {
                throw new RuntimeException('Account was already deleted or does not exist.');
            }

            $pdo->beginTransaction();

            $delItemsStmt = $pdo->prepare(
                'DELETE oi FROM order_items oi
                 INNER JOIN orders o ON oi.order_id = o.order_id
                 WHERE o.customer_id = ?'
            );
            $delItemsStmt->execute([$targetUserId]);

            $delOrdersStmt = $pdo->prepare('DELETE FROM orders WHERE customer_id = ?');
            $delOrdersStmt->execute([$targetUserId]);

            $delUserStmt = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
            $delUserStmt->execute([$targetUserId]);

            $pdo->commit();

            setFlash('success', 'Account "' . (string)$targetUser['username'] . '" and its orders were removed.');
            header('Location: manage_customers.php');
            exit;
        }

        throw new InvalidArgumentException('Unsupported customer action.');
    } catch (Throwable $ex) {
        if ($pdo && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('error', $ex->getMessage());
        header('Location: manage_customers.php');
        exit;
    }
}

// -----------------------------------------------------------------------------
// 4. Load Admin Profile, Account Counts & Filtered Customers
// -----------------------------------------------------------------------------
$roleFilter  = trim((string)($_GET['role'] ?? 'all'));
$searchQuery = trim((string)($_GET['q'] ?? ''));

if (!in_array($roleFilter, ['all', 'customer', 'admin'], true)) {
    $roleFilter = 'all';
}

$adminProfile = [
    'user_id'    => $adminId,
    'username'   => (string)($sessionUser['username'] ?? 'Admin'),
    'email'      => (string)($sessionUser['email'] ?? ''),
    'role'       => $sessionRole,
    'created_at' => null,
];

$accountCounts = [
    'all'      => 0,
    'customer' => 0,
    'admin'    => 0,
];

$accounts = [];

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
            COALESCE(SUM(CASE WHEN role = "customer" THEN 1 ELSE 0 END), 0) AS customer_count,
            COALESCE(SUM(CASE WHEN role = "admin" THEN 1 ELSE 0 END), 0) AS admin_count
         FROM users'
    )->fetch();
    if ($cntRow) {
        $accountCounts = [
            'all'      => (int)$cntRow['all_count'],
            'customer' => (int)$cntRow['customer_count'],
            'admin'    => (int)$cntRow['admin_count'],
        ];
    }

    $whereClauses = [];
    $params       = [];

    if ($roleFilter !== 'all') {
        $whereClauses[] = 'u.role = ?';
        $params[]       = $roleFilter;
    }

    if ($searchQuery !== '') {
        if (ctype_digit($searchQuery)) {
            $whereClauses[] = '(u.user_id = ? OR u.username LIKE ? OR u.email LIKE ?)';
            $params[]       = (int)$searchQuery;
            $like           = '%' . $searchQuery . '%';
            $params[]       = $like;
            $params[]       = $like;
        } else {
            $whereClauses[] = '(u.username LIKE ? OR u.email LIKE ?)';
            $like           = '%' . $searchQuery . '%';
            $params[]       = $like;
            $params[]       = $like;
        }
    }

    $whereSql = count($whereClauses) > 0 ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

    $listSql  = "SELECT u.user_id, u.username, u.email, u.role, u.created_at,
                        COUNT(o.order_id) AS order_count,
                        COALESCE(SUM(o.total), 0) AS total_spent,
                        MAX(o.order_date) AS last_order_date
                 FROM users u
                 LEFT JOIN orders o ON o.customer_id = u.user_id
                 {$whereSql}
                 GROUP BY u.user_id, u.username, u.email, u.role, u.created_at
                 ORDER BY u.user_id DESC";
    $listStmt = $pdo->prepare($listSql);
    $listStmt->execute($params);
    $accounts = $listStmt->fetchAll();
}

$flash           = getFlash();
$initialChar     = strtoupper(mb_substr((string)$adminProfile['username'], 0, 1) ?: 'A');
$fallbackBackUrl = 'admin_dashboard.php';
$hasActiveFilter = ($roleFilter !== 'all' || $searchQuery !== '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customers - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .filter-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
            margin-bottom: 0.9rem;
        }

        .filter-tab {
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

        .filter-tab:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .filter-tab.is-active {
            background: var(--primary-soft);
            border-color: var(--primary);
            color: #166534;
        }

        .role-form {
            display: inline-flex;
            gap: 0.35rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .role-select {
            padding: 0.34rem 0.55rem;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--surface);
            color: var(--text);
            font-size: 0.84rem;
        }

        .account-actions {
            display: flex;
            gap: 0.45rem;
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
            <a href="manage_products.php" class="sidebar-link">
                <span>Manage Products</span>
            </a>
            <a href="manage_deliveries.php" class="sidebar-link">
                <span>Manage Deliveries</span>
            </a>
            <a href="manage_customers.php" class="sidebar-link is-active">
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
            <form method="POST" action="manage_customers.php">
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
                <a href="manage_deliveries.php">Deliveries</a>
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
                <h1 style="font-size: 1.4rem;">Manage Customers</h1>
                <p class="muted" style="font-size: 0.9rem;">
                    View registered customers and staff accounts, inspect order totals, update roles, or remove accounts.
                </p>
            </div>
            <div style="display: flex; gap: 0.55rem; flex-wrap: wrap;">
                <a href="manage_deliveries.php" class="btn btn-outline btn-sm">View Deliveries</a>
                <a href="admin_dashboard.php" class="btn btn-primary btn-sm">Admin Overview</a>
            </div>
        </section>

        <!-- Role Tabs, Search & Accounts Table -->
        <section class="card">
            <div class="filter-tabs" role="navigation" aria-label="Filter Accounts by Role">
                <a
                    href="<?= e(buildCustomersUrl('all', $searchQuery)) ?>"
                    class="filter-tab <?= $roleFilter === 'all' ? 'is-active' : '' ?>"
                >
                    All Accounts (<?= $accountCounts['all'] ?>)
                </a>
                <a
                    href="<?= e(buildCustomersUrl('customer', $searchQuery)) ?>"
                    class="filter-tab <?= $roleFilter === 'customer' ? 'is-active' : '' ?>"
                >
                    Customers (<?= $accountCounts['customer'] ?>)
                </a>
                <a
                    href="<?= e(buildCustomersUrl('admin', $searchQuery)) ?>"
                    class="filter-tab <?= $roleFilter === 'admin' ? 'is-active' : '' ?>"
                >
                    Admins (<?= $accountCounts['admin'] ?>)
                </a>
            </div>

            <form method="GET" action="manage_customers.php" class="filter-row" style="margin-top: 0;">
                <?php if ($roleFilter !== 'all'): ?>
                    <input type="hidden" name="role" value="<?= e($roleFilter) ?>">
                <?php endif; ?>

                <input
                    type="text"
                    name="q"
                    class="form-control"
                    style="max-width: 280px;"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Search ID, username, or email..."
                    aria-label="Search accounts"
                >

                <button type="submit" class="btn btn-outline btn-sm">Search</button>

                <?php if ($hasActiveFilter): ?>
                    <a href="manage_customers.php" class="btn btn-outline btn-sm">Reset</a>
                <?php endif; ?>
            </form>

            <?php if (count($accounts) === 0): ?>
                <p class="muted" style="margin-top: 0.85rem;">
                    No accounts match your current filter.
                </p>
            <?php else: ?>
                <div class="table-wrap" style="margin-top: 0.85rem;">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Account</th>
                                <th>Role</th>
                                <th>Orders &amp; Spend</th>
                                <th>Joined</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($accounts as $acc): ?>
                                <?php
                                $accId     = (int)$acc['user_id'];
                                $accRole   = (string)$acc['role'];
                                $ordCount  = (int)$acc['order_count'];
                                $spent     = (float)$acc['total_spent'];
                                $isSelf    = ($accId === $adminId);
                                $joinedRaw = (string)($acc['created_at'] ?? '');
                                $joinedTxt = $joinedRaw !== '' ? substr($joinedRaw, 0, 10) : 'N/A';
                                ?>
                                <tr>
                                    <td><strong>#<?= $accId ?></strong></td>
                                    <td>
                                        <div style="font-weight: 600;">
                                            <?= e($acc['username']) ?>
                                            <?php if ($isSelf): ?>
                                                <small class="muted">(You)</small>
                                            <?php endif; ?>
                                        </div>
                                        <small class="muted"><?= e($acc['email']) ?></small>
                                    </td>
                                    <td>
                                        <span class="role-pill" style="margin-top: 0;"><?= e(ucfirst($accRole)) ?></span>
                                    </td>
                                    <td>
                                        <div>
                                            <strong><?= $ordCount ?></strong> order(s) &middot;
                                            <strong><?= formatMoney($spent) ?></strong>
                                        </div>
                                        <small class="muted">
                                            Last order: <?= e(!empty($acc['last_order_date']) ? substr((string)$acc['last_order_date'], 0, 10) : 'None') ?>
                                        </small>
                                    </td>
                                    <td><?= e($joinedTxt) ?></td>
                                    <td>
                                        <?php if ($isSelf): ?>
                                            <small class="muted">Current session</small>
                                        <?php else: ?>
                                            <div class="account-actions">
                                                <form method="POST" action="manage_customers.php" class="role-form">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="update_role">
                                                    <input type="hidden" name="user_id" value="<?= $accId ?>">
                                                    <select name="role" class="role-select" aria-label="Role for <?= e($acc['username']) ?>">
                                                        <?php foreach ($allowedRoles as $rOpt): ?>
                                                            <option value="<?= e($rOpt) ?>" <?= $accRole === $rOpt ? 'selected' : '' ?>>
                                                                <?= e(ucfirst($rOpt)) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="submit" class="btn btn-outline btn-sm">Update</button>
                                                </form>

                                                <form
                                                    method="POST"
                                                    action="manage_customers.php"
                                                    data-confirm="Delete account &quot;<?= e($acc['username']) ?>&quot; and all its order history?"
                                                >
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?= $accId ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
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