<?php
declare(strict_types=1);

session_start();

$dbHost = '127.0.0.1';
$dbName = 'online_glocery_store';
$dbUser = 'root';
$dbPass = 'Anitha@123';

$pdo     = null;
$dbError = null;

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    $dbError = 'Unable to connect to the database. Please check MySQL and try again.';
}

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

function redirectForRole(string $role): never
{
    if ($role === 'admin') {
        header('Location: dashboard/admin_dashboard.php');
    } else {
        header('Location: dashboard/customer_dashboard.php');
    }
    exit;
}

// If already signed in, send to the appropriate destination
if (!empty($_SESSION['user']) && !empty($_SESSION['user']['user_id'])) {
    redirectForRole((string)($_SESSION['user']['role'] ?? 'customer'));
}

$emailInput        = '';
$selectedRoleInput = 'customer';
$allowedRoles      = ['customer', 'admin'];

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: login.php');
        exit;
    }

    if (!$pdo) {
        setFlash('error', $dbError ?? 'Database connection failed.');
        header('Location: login.php');
        exit;
    }

    $emailInput        = trim((string)($_POST['email'] ?? ''));
    $password          = (string)($_POST['password'] ?? '');
    $postedRole        = (string)($_POST['role'] ?? 'customer');
    $selectedRoleInput = in_array($postedRole, $allowedRoles, true) ? $postedRole : 'customer';

    if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL) || $password === '') {
        setFlash('error', 'Please select your role and enter a valid email address and password.');
    } else {
        $stmt = $pdo->prepare(
            'SELECT user_id, username, email, password_hash, role
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([$emailInput]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            setFlash('error', 'Invalid email or password.');
        } elseif (!hash_equals($selectedRoleInput, (string)$user['role'])) {
            setFlash(
                'error',
                'This account is registered as "' . (string)$user['role'] . '", not "' . $selectedRoleInput . '".'
            );
        } else {
            session_regenerate_id(true);
            $verifiedRole = (string)$user['role'];

            $_SESSION['user'] = [
                'user_id'  => (int)$user['user_id'],
                'username' => (string)$user['username'],
                'email'    => (string)$user['email'],
                'role'     => $verifiedRole,
            ];

            setFlash('success', 'Welcome back, ' . (string)$user['username'] . '!');
            redirectForRole($verifiedRole);
        }
    }
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Online Grocery Store</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .password-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }
        .password-wrap .form-control {
            padding-right: 4.5rem;
        }
        .toggle-password-btn {
            position: absolute;
            right: 0.45rem;
            background: transparent;
            border: 1px solid var(--border, #e2e8f0);
            color: var(--text, #0f172a);
            border-radius: 5px;
            padding: 0.25rem 0.55rem;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
        }
        .toggle-password-btn:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="container">
            <a class="brand" href="index.php?route=home">Grocery Store</a>
            <nav class="nav-links" aria-label="Main Navigation">
                <a href="index.php?route=home">Home</a>
                <a href="index.php?route=products">Products</a>
                <a href="index.php?route=orders">Orders</a>
                <a href="login.php">Login</a>
                <a href="register.php" class="btn btn-primary btn-sm">Register</a>
            </nav>
        </div>
    </header>

    <main class="container" style="max-width: 480px;">
        <?php if ($dbError): ?>
            <div class="alert alert-error"><?= e($dbError) ?></div>
        <?php endif; ?>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h1 style="font-size: 1.4rem; margin-bottom: 0.35rem;">Sign In</h1>
            <p class="muted" style="font-size: 0.9rem; margin-bottom: 1.25rem;">
                Choose your account role and sign in with your email and password.
            </p>

            <form method="POST" action="login.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                <div class="form-group">
                    <label for="role">Sign In As</label>
                    <select id="role" name="role" class="form-control" required>
                        <option value="customer" <?= $selectedRoleInput === 'customer' ? 'selected' : '' ?>>
                            Customer
                        </option>
                        <option value="admin" <?= $selectedRoleInput === 'admin' ? 'selected' : '' ?>>
                            Admin
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        value="<?= e($emailInput) ?>"
                        placeholder="you@example.com"
                        required
                        autofocus
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="password-wrap">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            id="toggle-password-btn"
                            class="toggle-password-btn"
                            aria-controls="password"
                            aria-pressed="false"
                        >
                            Show
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%;">Sign In</button>
            </form>

            <hr style="border: none; border-top: 1px solid var(--border); margin: 1.25rem 0;">

            <p class="muted" style="font-size: 0.9rem; text-align: center;">
                Don't have a customer account? <a href="register.php" style="color: var(--primary); font-weight: 600;">Register here</a>
            </p>
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const passwordInput = document.getElementById('password');
            const toggleBtn = document.getElementById('toggle-password-btn');

            if (!passwordInput || !toggleBtn) return;

            toggleBtn.addEventListener('click', () => {
                const isVisible = passwordInput.type === 'text';
                passwordInput.type = isVisible ? 'password' : 'text';
                toggleBtn.textContent = isVisible ? 'Show' : 'Hide';
                toggleBtn.setAttribute('aria-pressed', isVisible ? 'false' : 'true');
            });
        });
    </script>
</body>
</html>