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

$sessionUser = $_SESSION['user'] ?? null;
$isLoggedIn  = is_array($sessionUser) && !empty($sessionUser['user_id']);
$userId      = $isLoggedIn ? (int)$sessionUser['user_id'] : 0;

$clearCartAfterOrder = false;

// -----------------------------------------------------------------------------
// 3. Handle POST Actions (Logout & Checkout Order)
// -----------------------------------------------------------------------------
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: my_orders_cart.php');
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

    if ($action === 'place_order') {
        if (!$isLoggedIn) {
            setFlash('error', 'Please sign in first to place an order.');
            header('Location: ../login.php');
            exit;
        }

        if (!$pdo) {
            setFlash('error', $dbError ?? 'Database is unavailable.');
            header('Location: my_orders_cart.php');
            exit;
        }

        $deliveryAddress = trim((string)($_POST['delivery_address'] ?? ''));
        $rawCart         = (string)($_POST['cart_payload'] ?? '[]');
        $decodedCart     = json_decode($rawCart, true);

        if ($deliveryAddress === '' || mb_strlen($deliveryAddress) < 4) {
            setFlash('error', 'Please enter a valid delivery address.');
            header('Location: my_orders_cart.php');
            exit;
        }

        if (!is_array($decodedCart) || count($decodedCart) === 0) {
            setFlash('error', 'Your cart is empty. Add groceries before placing an order.');
            header('Location: my_orders_cart.php');
            exit;
        }

        // Consolidate quantities by product_id
        $requestedQtyByProduct = [];
        foreach ($decodedCart as $entry) {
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
            setFlash('error', 'No valid items found in your cart.');
            header('Location: my_orders_cart.php');
            exit;
        }

        try {
            $pdo->beginTransaction();

            $ids          = array_keys($requestedQtyByProduct);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $prodStmt     = $pdo->prepare(
                "SELECT product_id, name, price, stock, unit
                 FROM products
                 WHERE product_id IN ({$placeholders})
                 FOR UPDATE"
            );
            $prodStmt->execute($ids);
            $dbProducts = [];
            foreach ($prodStmt->fetchAll() as $pRow) {
                $dbProducts[(int)$pRow['product_id']] = $pRow;
            }

            $orderTotal = 0.0;
            $lineItems  = [];

            foreach ($requestedQtyByProduct as $pid => $reqQty) {
                if (!isset($dbProducts[$pid])) {
                    throw new RuntimeException('One of the items in your cart no longer exists.');
                }
                $prod      = $dbProducts[$pid];
                $available = (int)$prod['stock'];
                if ($reqQty > $available) {
                    throw new RuntimeException(
                        sprintf(
                            'Only %d %s of "%s" is currently available in stock.',
                            $available,
                            (string)$prod['unit'],
                            (string)$prod['name']
                        )
                    );
                }

                $unitPrice   = (float)$prod['price'];
                $lineTotal   = $unitPrice * $reqQty;
                $orderTotal += $lineTotal;

                $lineItems[] = [
                    'product_id' => $pid,
                    'quantity'   => $reqQty,
                    'unit_price' => $unitPrice,
                ];
            }

            $insertOrder = $pdo->prepare(
                'INSERT INTO orders (customer_id, total, delivery_address, status)
                 VALUES (?, ?, ?, ?)'
            );
            $insertOrder->execute([$userId, $orderTotal, $deliveryAddress, 'Pending']);
            $newOrderId = (int)$pdo->lastInsertId();

            $insertItem = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, quantity, unit_price)
                 VALUES (?, ?, ?, ?)'
            );
            $updateStock = $pdo->prepare(
                'UPDATE products SET stock = stock - ? WHERE product_id = ?'
            );

            foreach ($lineItems as $item) {
                $insertItem->execute([
                    $newOrderId,
                    $item['product_id'],
                    $item['quantity'],
                    $item['unit_price'],
                ]);
                $updateStock->execute([
                    $item['quantity'],
                    $item['product_id'],
                ]);
            }

            $pdo->commit();
            $_SESSION['clear_cart_after_order'] = true;
            setFlash('success', 'Order #' . $newOrderId . ' has been placed with status Pending.');
            header('Location: my_orders_cart.php');
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', $ex->getMessage());
            header('Location: my_orders_cart.php');
            exit;
        }
    }
}

if (!empty($_SESSION['clear_cart_after_order'])) {
    $clearCartAfterOrder = true;
    unset($_SESSION['clear_cart_after_order']);
}

// -----------------------------------------------------------------------------
// 4. Load Customer Orders & Order Items
// -----------------------------------------------------------------------------
$orders     = [];
$orderItems = [];

if ($pdo && $isLoggedIn) {
    $orderStmt = $pdo->prepare(
        'SELECT order_id, order_date, total, delivery_address, status
         FROM orders
         WHERE customer_id = ?
         ORDER BY order_date DESC, order_id DESC'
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

$flash           = getFlash();
$userName        = (string)($sessionUser['username'] ?? 'Customer');
$userEmail       = (string)($sessionUser['email'] ?? '');
$userRole        = (string)($sessionUser['role'] ?? 'customer');
$initialChar     = strtoupper(mb_substr($userName, 0, 1) ?: 'C');
$fallbackBackUrl = $isLoggedIn ? 'customer_dashboard.php' : 'browse_groceries.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders &amp; Cart - Online Grocery Store</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .orders-cart-layout {
            display: grid;
            grid-template-columns: minmax(290px, 380px) minmax(0, 1fr);
            gap: 1.25rem;
            align-items: start;
        }

        @media (max-width: 860px) {
            .orders-cart-layout {
                grid-template-columns: 1fr;
            }
        }

        .cart-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
            padding: 0.65rem 0;
            border-bottom: 1px solid var(--border);
        }

        .cart-qty-controls {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }

        .cart-total-box {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.85rem 0;
            margin-bottom: 0.75rem;
            font-size: 1.05rem;
        }
    </style>
</head>
<body data-clear-cart="<?= $clearCartAfterOrder ? '1' : '0' ?>">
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
            <a href="browse_groceries.php" class="sidebar-link">
                <span>Browse Groceries</span>
            </a>
            <a href="my_orders_cart.php" class="sidebar-link is-active">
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
                <form method="POST" action="my_orders_cart.php">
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

        <div class="orders-cart-layout">
            <!-- Left Column: Cart & Checkout -->
            <section class="card">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; margin-bottom: 0.75rem;">
                    <h1 style="font-size: 1.25rem;">Shopping Cart</h1>
                    <a href="browse_groceries.php" class="btn btn-outline btn-sm">+ Add Groceries</a>
                </div>

                <div id="cart-items">
                    <p class="muted">Your cart is empty.</p>
                </div>

                <div class="cart-total-box">
                    <strong>Total</strong>
                    <strong><span id="cart-total">0.00</span></strong>
                </div>

                <?php if ($isLoggedIn): ?>
                    <form id="checkout-form" method="POST" action="my_orders_cart.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="place_order">
                        <input type="hidden" id="cart-payload" name="cart_payload" value="[]">

                        <div class="form-group">
                            <label for="delivery_address">Delivery Address</label>
                            <textarea
                                id="delivery_address"
                                name="delivery_address"
                                class="form-control"
                                rows="3"
                                placeholder="Street, sector/district, landmark..."
                                required
                            ></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary" style="width: 100%;">Place Order</button>
                    </form>
                <?php else: ?>
                    <div class="alert alert-error" style="margin-bottom: 0.75rem;">
                        Please sign in first to place an order with your cart items.
                    </div>
                    <a href="../login.php" class="btn btn-primary" style="width: 100%;">Sign In to Checkout</a>
                <?php endif; ?>
            </section>

            <!-- Right Column: Customer Order History -->
            <section class="card">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 0.85rem;">
                    <h2 style="font-size: 1.25rem;">My Orders</h2>
                    <?php if ($isLoggedIn): ?>
                        <span class="muted" style="font-size: 0.88rem;"><?= count($orders) ?> order(s)</span>
                    <?php endif; ?>
                </div>

                <?php if (!$isLoggedIn): ?>
                    <p class="muted">
                        Sign in to view your past orders and item details. <a href="../login.php" style="color: var(--primary); font-weight: 600;">Go to Login</a>
                    </p>
                <?php elseif (count($orders) === 0): ?>
                    <p class="muted">
                        You haven't placed any orders yet. Add items to your cart and enter a delivery address to place your first order.
                    </p>
                <?php else: ?>
                    <div class="table-wrap">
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
        </div>
    </main>

    <script src="../assets/js/app.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const CART_KEY = 'grocery_cart_v1';

            if (document.body.dataset.clearCart === '1') {
                localStorage.removeItem(CART_KEY);
            }

            const getCart = () => {
                try {
                    const parsed = JSON.parse(localStorage.getItem(CART_KEY));
                    return Array.isArray(parsed) ? parsed : [];
                } catch {
                    return [];
                }
            };

            const saveCart = (cart) => {
                localStorage.setItem(CART_KEY, JSON.stringify(cart));
                renderCart();
            };

            const escapeHtml = (str) => String(str).replace(/[&<>"']/g, (m) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            }[m]));

            function renderCart() {
                const countEl = document.getElementById('cart-count');
                const listEl  = document.getElementById('cart-items');
                const totalEl = document.getElementById('cart-total');
                const inputEl = document.getElementById('cart-payload');
                const cart    = getCart();

                if (countEl) {
                    countEl.textContent = String(cart.reduce((sum, i) => sum + (parseInt(i.quantity, 10) || 0), 0));
                }

                if (inputEl) {
                    inputEl.value = JSON.stringify(cart);
                }

                if (!listEl || !totalEl) {
                    return;
                }

                if (cart.length === 0) {
                    listEl.innerHTML = '<p class="muted">Your cart is empty.</p>';
                    totalEl.textContent = '0.00';
                    return;
                }

                let total = 0;
                listEl.innerHTML = cart.map((item, idx) => {
                    const qty   = Math.max(1, parseInt(item.quantity, 10) || 1);
                    const price = parseFloat(item.price) || 0;
                    const sub   = qty * price;
                    total += sub;

                    return `
                        <div class="cart-row">
                            <div style="min-width: 0;">
                                <div style="font-weight: 600;">${escapeHtml(item.name || 'Item')}</div>
                                <small class="muted">${price.toFixed(2)} / ${escapeHtml(item.unit || 'unit')} &times; ${qty} = <strong>${sub.toFixed(2)}</strong></small>
                            </div>
                            <div class="cart-qty-controls">
                                <button type="button" class="btn btn-outline btn-sm" data-cart-dec="${idx}" aria-label="Decrease quantity">&minus;</button>
                                <button type="button" class="btn btn-outline btn-sm" data-cart-inc="${idx}" aria-label="Increase quantity">&plus;</button>
                                <button type="button" class="btn btn-danger btn-sm" data-cart-rem="${idx}" aria-label="Remove item">&times;</button>
                            </div>
                        </div>
                    `;
                }).join('');

                totalEl.textContent = total.toFixed(2);
            }

            document.addEventListener('click', (e) => {
                const decBtn = e.target.closest('[data-cart-dec]');
                const incBtn = e.target.closest('[data-cart-inc]');
                const remBtn = e.target.closest('[data-cart-rem]');

                if (decBtn) {
                    const idx  = parseInt(decBtn.dataset.cartDec, 10);
                    const cart = getCart();
                    if (cart[idx]) {
                        const nextQty = (parseInt(cart[idx].quantity, 10) || 1) - 1;
                        if (nextQty <= 0) {
                            cart.splice(idx, 1);
                        } else {
                            cart[idx].quantity = nextQty;
                        }
                        saveCart(cart);
                    }
                } else if (incBtn) {
                    const idx  = parseInt(incBtn.dataset.cartInc, 10);
                    const cart = getCart();
                    if (cart[idx]) {
                        const maxStock = parseInt(cart[idx].stock, 10);
                        const currQty  = parseInt(cart[idx].quantity, 10) || 1;
                        if (!Number.isNaN(maxStock) && maxStock > 0 && currQty >= maxStock) {
                            return;
                        }
                        cart[idx].quantity = currQty + 1;
                        saveCart(cart);
                    }
                } else if (remBtn) {
                    const idx  = parseInt(remBtn.dataset.cartRem, 10);
                    const cart = getCart();
                    if (cart[idx]) {
                        cart.splice(idx, 1);
                        saveCart(cart);
                    }
                }
            });

            const checkoutForm = document.getElementById('checkout-form');
            if (checkoutForm) {
                checkoutForm.addEventListener('submit', (e) => {
                    const cart = getCart();
                    const inputEl = document.getElementById('cart-payload');
                    if (inputEl) {
                        inputEl.value = JSON.stringify(cart);
                    }
                    if (!Array.isArray(cart) || cart.length === 0) {
                        e.preventDefault();
                        alert('Your cart is empty. Add groceries before placing an order.');
                    }
                });
            }

            const backBtn = document.getElementById('back-button');
            if (backBtn) {
                backBtn.addEventListener('click', (e) => {
                    const fallback = backBtn.dataset.fallback || 'browse_groceries.php';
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

            renderCart();
        });
    </script>
</body>
</html>