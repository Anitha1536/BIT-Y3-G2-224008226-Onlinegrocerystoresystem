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

function buildBrowseUrl(int $page, string $search, string $category): string
{
    $params = ['page' => max(1, $page)];
    if ($search !== '') {
        $params['q'] = $search;
    }
    if ($category !== '') {
        $params['category'] = $category;
    }
    return 'browse_groceries.php?' . http_build_query($params);
}

// Handle POST logout if triggered from sidebar
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: browse_groceries.php');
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

// -----------------------------------------------------------------------------
// 3. Pagination & Filtering Query (8 Items Per Page)
// -----------------------------------------------------------------------------
$perPage       = 8;
$requestedPage = max(1, (int)($_GET['page'] ?? 1));
$searchQuery   = trim((string)($_GET['q'] ?? ''));
$selectedCat   = trim((string)($_GET['category'] ?? ''));

$categories    = [];
$totalItems    = 0;
$totalPages    = 1;
$currentPage   = $requestedPage;
$products      = [];
$offset        = 0;

if ($pdo) {
    $categories = $pdo->query(
        'SELECT DISTINCT category FROM products WHERE category <> "" ORDER BY category ASC'
    )->fetchAll(PDO::FETCH_COLUMN);

    if ($selectedCat !== '' && !in_array($selectedCat, $categories, true)) {
        $selectedCat = '';
    }

    $whereClauses = [];
    $params       = [];

    if ($searchQuery !== '') {
        $whereClauses[] = 'name LIKE ?';
        $params[]       = '%' . $searchQuery . '%';
    }

    if ($selectedCat !== '') {
        $whereClauses[] = 'category = ?';
        $params[]       = $selectedCat;
    }

    $whereSql = count($whereClauses) > 0 ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products {$whereSql}");
    $countStmt->execute($params);
    $totalItems = (int)$countStmt->fetchColumn();

    $totalPages  = max(1, (int)ceil($totalItems / $perPage));
    $currentPage = min($requestedPage, $totalPages);
    $offset      = ($currentPage - 1) * $perPage;

    $listSql  = "SELECT product_id, name, category, price, stock, unit
                 FROM products
                 {$whereSql}
                 ORDER BY product_id DESC
                 LIMIT ? OFFSET ?";
    $listStmt = $pdo->prepare($listSql);

    $idx = 1;
    foreach ($params as $val) {
        $listStmt->bindValue($idx++, $val, PDO::PARAM_STR);
    }
    $listStmt->bindValue($idx++, $perPage, PDO::PARAM_INT);
    $listStmt->bindValue($idx, $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $products = $listStmt->fetchAll();
}

$flash       = getFlash();
$sessionUser = $_SESSION['user'] ?? null;
$isLoggedIn  = is_array($sessionUser) && !empty($sessionUser['user_id']);
$userName    = (string)($sessionUser['username'] ?? 'Customer');
$userEmail   = (string)($sessionUser['email'] ?? '');
$userRole    = (string)($sessionUser['role'] ?? 'customer');
$initialChar = strtoupper(mb_substr($userName, 0, 1) ?: 'C');

$fallbackBackUrl = $isLoggedIn ? 'customer_dashboard.php' : '../index.php?route=home';
$showingStart    = $totalItems === 0 ? 0 : ($offset + 1);
$showingEnd      = min($offset + count($products), $totalItems);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse Groceries - Online Grocery Store</title>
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
            <span id="sidebar-title" class="brand">Grocery Menu</span>
            <button type="button" id="close-sidebar-btn" class="sidebar-close" aria-label="Close navigation menu">&times;</button>
        </div>

        <?php if ($isLoggedIn): ?>
            <div class="profile-box">
                <div class="avatar-circle" aria-hidden="true"><?= e($initialChar) ?></div>
                <div style="min-width: 0;">
                    <div style="font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                        <?= e($userName) ?>
                    </div>
                    <div style="font-size: 0.82rem; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                        <?= e($userEmail) ?>
                    </div>
                    <span class="role-pill"><?= e(ucfirst($userRole)) ?></span>
                </div>
            </div>
        <?php endif; ?>

        <nav class="sidebar-nav" aria-label="Sidebar Navigation">
            <?php if ($isLoggedIn): ?>
                <a href="customer_dashboard.php" class="sidebar-link">
                    <span>Dashboard Overview</span>
                </a>
                <a href="customer_profile.php" class="sidebar-link">
                    <span>Customer Profile</span>
                </a>
            <?php endif; ?>
            <a href="browse_groceries.php" class="sidebar-link is-active">
                <span>Browse Groceries</span>
            </a>
            <a href="my_orders_cart.php" class="sidebar-link">
                <span>My Orders &amp; Cart</span>
            </a>
            <a href="../index.php?route=home" class="sidebar-link">
                <span>Store Home</span>
            </a>
            <?php if (!$isLoggedIn): ?>
                <a href="../login.php" class="sidebar-link">
                    <span>Sign In</span>
                </a>
                <a href="../register.php" class="sidebar-link">
                    <span>Create Customer Account</span>
                </a>
            <?php endif; ?>
        </nav>

        <?php if ($isLoggedIn): ?>
            <div class="sidebar-footer">
                <form method="POST" action="browse_groceries.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-danger btn-sm" style="width: 100%;">Logout</button>
                </form>
            </div>
        <?php endif; ?>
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
                <a class="brand" href="../index.php?route=home">Grocery Store</a>
            </div>

            <nav class="nav-links" aria-label="Main Bar">
                <a href="browse_groceries.php">Groceries</a>
                <a href="my_orders_cart.php">Cart (<span id="cart-count">0</span>)</a>
                <?php if ($isLoggedIn): ?>
                    <a href="customer_dashboard.php">Dashboard</a>
                <?php else: ?>
                    <a href="../login.php">Login</a>
                    <a href="../register.php" class="btn btn-primary btn-sm">Register</a>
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

        <!-- Header & Filter Card -->
        <section class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
                <div>
                    <h1 style="font-size: 1.4rem;">Browse Groceries</h1>
                    <p class="muted" style="font-size: 0.9rem;">
                        Showing <?= $showingStart ?>&ndash;<?= $showingEnd ?> of <?= $totalItems ?> groceries (8 per page)
                    </p>
                </div>
                <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                    <?php if ($isLoggedIn): ?>
                        <a href="customer_dashboard.php" class="btn btn-outline btn-sm">Dashboard</a>
                    <?php endif; ?>
                    <a href="my_orders_cart.php" class="btn btn-primary btn-sm">
                        Go to Cart &amp; Checkout
                    </a>
                </div>
            </div>

            <form method="GET" action="browse_groceries.php" class="filter-row">
                <input
                    type="text"
                    name="q"
                    class="form-control"
                    style="max-width: 260px;"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Search grocery name..."
                    aria-label="Search groceries"
                >

                <select name="category" class="form-control" style="max-width: 210px;" aria-label="Filter by category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $selectedCat === $cat ? 'selected' : '' ?>>
                            <?= e($cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn btn-outline btn-sm">Apply Filter</button>

                <?php if ($searchQuery !== '' || $selectedCat !== ''): ?>
                    <a href="browse_groceries.php" class="btn btn-outline btn-sm">Reset</a>
                <?php endif; ?>
            </form>
        </section>

        <!-- Paginated Product Grid (Max 8 Cards Per Page) -->
        <?php if (count($products) === 0): ?>
            <section class="card">
                <p class="muted">No groceries found matching your current filter.</p>
                <div style="margin-top: 0.75rem;">
                    <a href="browse_groceries.php" class="btn btn-primary btn-sm">Show All Groceries</a>
                </div>
            </section>
        <?php else: ?>
            <section class="grid" aria-label="Grocery Items">
                <?php foreach ($products as $p): ?>
                    <?php $stock = (int)$p['stock']; ?>
                    <article class="card" style="margin-bottom: 0; display: flex; flex-direction: column; justify-content: space-between;">
                        <div>
                            <small style="color: var(--muted); font-weight: 600;"><?= e($p['category']) ?></small>
                            <h2 style="font-size: 1.05rem; margin-top: 0.2rem;"><?= e($p['name']) ?></h2>
                            <p style="margin-top: 0.45rem;">
                                <strong><?= formatMoney($p['price']) ?></strong>
                                <span class="muted">/ <?= e($p['unit']) ?></span>
                            </p>
                            <p style="margin-top: 0.35rem;">
                                <?php if ($stock > 0): ?>
                                    <span style="color: var(--primary-dark); font-size: 0.88rem; font-weight: 500;">
                                        In stock: <?= $stock ?> <?= e($p['unit']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-out">Out of stock</span>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div style="margin-top: 1rem;">
                            <button
                                type="button"
                                class="btn btn-primary btn-sm"
                                style="width: 100%;"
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
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>

            <!-- Pagination Footer: Previous / Page Numbers / Next -->
            <nav class="card pagination-bar" aria-label="Grocery Pagination">
                <div class="muted" style="font-size: 0.88rem;">
                    Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong>
                </div>

                <div class="page-numbers">
                    <?php if ($currentPage > 1): ?>
                        <a href="<?= e(buildBrowseUrl($currentPage - 1, $searchQuery, $selectedCat)) ?>" class="btn btn-outline btn-sm">
                            &laquo; Previous
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline btn-sm" disabled>&laquo; Previous</button>
                    <?php endif; ?>

                    <?php for ($pNum = 1; $pNum <= $totalPages; $pNum++): ?>
                        <a
                            href="<?= e(buildBrowseUrl($pNum, $searchQuery, $selectedCat)) ?>"
                            class="btn btn-outline btn-sm page-num <?= $pNum === $currentPage ? 'is-current' : '' ?>"
                            <?= $pNum === $currentPage ? 'aria-current="page"' : '' ?>
                        >
                            <?= $pNum ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= e(buildBrowseUrl($currentPage + 1, $searchQuery, $selectedCat)) ?>" class="btn btn-outline btn-sm">
                            Next &raquo;
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline btn-sm" disabled>Next &raquo;</button>
                    <?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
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
        });
    </script>
</body>
</html>