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

// Require authenticated user
$sessionUser = $_SESSION['user'] ?? null;
if (!is_array($sessionUser) || empty($sessionUser['user_id'])) {
    setFlash('error', 'Please sign in first to view your customer profile.');
    header('Location: ../login.php');
    exit;
}

$userId = (int)$sessionUser['user_id'];

// -----------------------------------------------------------------------------
// 3. Handle POST Actions (Update Profile, Delete Account, Logout)
// -----------------------------------------------------------------------------
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: customer_profile.php');
        exit;
    }

    if (!$pdo) {
        setFlash('error', $dbError ?? 'Database is unavailable.');
        header('Location: customer_profile.php');
        exit;
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        switch ($action) {
            case 'logout':
                $_SESSION['user'] = null;
                unset($_SESSION['user']);
                session_regenerate_id(true);
                setFlash('success', 'You have been logged out.');
                header('Location: ../login.php');
                exit;

            case 'update_profile':
                $username    = trim((string)($_POST['username'] ?? ''));
                $email       = trim((string)($_POST['email'] ?? ''));
                $newPassword = (string)($_POST['new_password'] ?? '');
                $confirmPass = (string)($_POST['confirm_password'] ?? '');

                if ($username === '' || mb_strlen($username) < 2 || mb_strlen($username) > 100) {
                    throw new InvalidArgumentException('Username must be between 2 and 100 characters.');
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
                    throw new InvalidArgumentException('Please enter a valid email address.');
                }

                // Ensure email is not used by another account
                $dupStmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
                $dupStmt->execute([$email, $userId]);
                if ($dupStmt->fetch()) {
                    throw new RuntimeException('That email address is already used by another account.');
                }

                if ($newPassword !== '') {
                    if (strlen($newPassword) < 6) {
                        throw new InvalidArgumentException('New password must be at least 6 characters long.');
                    }
                    if (!hash_equals($newPassword, $confirmPass)) {
                        throw new InvalidArgumentException('New password and confirmation do not match.');
                    }

                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updStmt = $pdo->prepare(
                        'UPDATE users SET username = ?, email = ?, password_hash = ? WHERE user_id = ?'
                    );
                    $updStmt->execute([$username, $email, $newHash, $userId]);
                } else {
                    $updStmt = $pdo->prepare(
                        'UPDATE users SET username = ?, email = ? WHERE user_id = ?'
                    );
                    $updStmt->execute([$username, $email, $userId]);
                }

                $_SESSION['user']['username'] = $username;
                $_SESSION['user']['email']    = $email;

                setFlash('success', 'Profile updated successfully.');
                header('Location: customer_profile.php');
                exit;

            case 'delete_account':
                $currentPassword = (string)($_POST['current_password'] ?? '');
                if ($currentPassword === '') {
                    throw new InvalidArgumentException('Please enter your password to delete your account.');
                }

                $authStmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ? LIMIT 1');
                $authStmt->execute([$userId]);
                $userRow = $authStmt->fetch();

                if (!$userRow || !password_verify($currentPassword, (string)$userRow['password_hash'])) {
                    throw new RuntimeException('Incorrect password. Account was not deleted.');
                }

                $pdo->beginTransaction();

                // Clean up customer orders & items safely before deleting user
                $delItemsStmt = $pdo->prepare(
                    'DELETE oi FROM order_items oi
                     INNER JOIN orders o ON oi.order_id = o.order_id
                     WHERE o.customer_id = ?'
                );
                $delItemsStmt->execute([$userId]);

                $delOrdersStmt = $pdo->prepare('DELETE FROM orders WHERE customer_id = ?');
                $delOrdersStmt->execute([$userId]);

                $delUserStmt = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
                $delUserStmt->execute([$userId]);

                $pdo->commit();

                // Destroy session after account deletion
                $_SESSION = [];
                if (ini_get('session.use_cookies')) {
                    $params = session_get_cookie_params();
                    setcookie(
                        session_name(),
                        '',
                        time() - 42000,
                        $params['path'],
                        $params['domain'],
                        (bool)$params['secure'],
                        (bool)$params['httponly']
                    );
                }
                session_destroy();

                session_start();
                setFlash('success', 'Your account has been permanently deleted.');
                header('Location: ../register.php');
                exit;

            default:
                throw new InvalidArgumentException('Unsupported profile action.');
        }
    } catch (Throwable $ex) {
        if ($pdo && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('error', $ex->getMessage());
        header('Location: customer_profile.php');
        exit;
    }
}

// -----------------------------------------------------------------------------
// 4. Load Latest Profile Record
// -----------------------------------------------------------------------------
$profile = [
    'user_id'    => $userId,
    'username'   => (string)($sessionUser['username'] ?? 'Customer'),
    'email'      => (string)($sessionUser['email'] ?? ''),
    'role'       => (string)($sessionUser['role'] ?? 'customer'),
    'created_at' => null,
];

if ($pdo) {
    $stmt = $pdo->prepare(
        'SELECT user_id, username, email, role, created_at
         FROM users
         WHERE user_id = ?
         LIMIT 1'
    );
    $stmt->execute([$userId]);
    $dbUser = $stmt->fetch();

    if ($dbUser) {
        $profile = $dbUser;
        $_SESSION['user']['username'] = (string)$dbUser['username'];
        $_SESSION['user']['email']    = (string)$dbUser['email'];
        $_SESSION['user']['role']     = (string)$dbUser['role'];
    }
}

$flash           = getFlash();
$initialChar     = strtoupper(mb_substr((string)$profile['username'], 0, 1) ?: 'C');
$fallbackBackUrl = 'customer_dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Profile - Online Grocery Store</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .profile-layout {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.25rem;
            align-items: start;
        }
        .danger-zone {
            border-color: #fca5a5;
            background: #fffafa;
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

        <nav class="sidebar-nav" aria-label="Customer Navigation">
            <a href="customer_dashboard.php" class="sidebar-link">
                <span>Dashboard Overview</span>
            </a>
            <a href="customer_profile.php" class="sidebar-link is-active">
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
            <form method="POST" action="customer_profile.php">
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
                <a class="brand" href="customer_dashboard.php">Customer Profile</a>
            </div>

            <nav class="nav-links" aria-label="Main Bar">
                <a href="customer_dashboard.php">Dashboard</a>
                <a href="browse_groceries.php">Browse Groceries</a>
                <a href="my_orders_cart.php">Cart (<span id="cart-count">0</span>)</a>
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

        <!-- Profile Summary Header Card -->
        <section class="card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div style="display: flex; align-items: center; gap: 1rem;">
                <div class="avatar-circle" style="width: 56px; height: 56px; font-size: 1.3rem;">
                    <?= e($initialChar) ?>
                </div>
                <div>
                    <h1 style="font-size: 1.35rem;"><?= e($profile['username']) ?></h1>
                    <p class="muted" style="font-size: 0.9rem;"><?= e($profile['email']) ?></p>
                    <span class="role-pill"><?= e(ucfirst((string)$profile['role'])) ?></span>
                </div>
            </div>
            <a href="customer_dashboard.php" class="btn btn-outline btn-sm">Back to Dashboard</a>
        </section>

        <div class="profile-layout">
            <!-- Edit Profile Form (No password prompt required to edit) -->
            <section class="card">
                <h2 style="font-size: 1.15rem; margin-bottom: 0.25rem;">Edit Profile Details</h2>
                <p class="muted" style="font-size: 0.88rem; margin-bottom: 1rem;">
                    Update your username or email directly. Leave password fields blank unless setting a new password.
                </p>

                <form method="POST" action="customer_profile.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="form-group">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="form-control"
                            value="<?= e($profile['username']) ?>"
                            maxlength="100"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            value="<?= e($profile['email']) ?>"
                            maxlength="100"
                            required
                        >
                    </div>

                    <hr style="border: none; border-top: 1px solid var(--border); margin: 1.1rem 0;">

                    <div class="form-group">
                        <label for="new_password">New Password (Optional, min 6 chars)</label>
                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            class="form-control"
                            minlength="6"
                            placeholder="Leave blank to keep current password"
                        >
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            class="form-control"
                            minlength="6"
                            placeholder="Re-enter new password"
                        >
                    </div>

                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </form>
            </section>

            <!-- Account Info & Delete Account (Password Required) -->
            <div>
                <section class="card">
                    <h2 style="font-size: 1.15rem; margin-bottom: 0.75rem;">Account Information</h2>
                    <div class="table-wrap">
                        <table>
                            <tbody>
                                <tr>
                                    <th style="width: 140px;">Account ID</th>
                                    <td>#<?= (int)$profile['user_id'] ?></td>
                                </tr>
                                <tr>
                                    <th>Role</th>
                                    <td><?= e($profile['role']) ?></td>
                                </tr>
                                <tr>
                                    <th>Member Since</th>
                                    <td><?= e($profile['created_at'] ?? 'N/A') ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card danger-zone">
                    <h2 style="font-size: 1.15rem; color: var(--danger); margin-bottom: 0.25rem;">Delete Account</h2>
                    <p class="muted" style="font-size: 0.88rem; margin-bottom: 1rem;">
                        Deleting your account is permanent and removes your profile and order records. Enter your current password to confirm.
                    </p>

                    <form
                        method="POST"
                        action="customer_profile.php"
                        data-confirm="Are you sure you want to permanently delete your customer account?"
                    >
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="delete_account">

                        <div class="form-group">
                            <label for="current_password">Enter Password to Confirm Deletion</label>
                            <input
                                type="password"
                                id="current_password"
                                name="current_password"
                                class="form-control"
                                placeholder="Enter your current password"
                                required
                            >
                        </div>

                        <button type="submit" class="btn btn-danger">Delete My Account</button>
                    </form>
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
                    const fallback = backBtn.dataset.fallback || 'customer_dashboard.php';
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