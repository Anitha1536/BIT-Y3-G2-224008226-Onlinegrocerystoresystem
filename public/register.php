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

// If already authenticated, go to the dashboard
if (!empty($_SESSION['user']) && !empty($_SESSION['user']['user_id'])) {
    header('Location: dashboard/customer_dashboard.php');
    exit;
}

$usernameInput = '';
$emailInput    = '';

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Invalid security token. Please refresh and try again.');
        header('Location: register.php');
        exit;
    }

    if (!$pdo) {
        setFlash('error', $dbError ?? 'Database connection failed.');
        header('Location: register.php');
        exit;
    }

    $usernameInput = trim((string)($_POST['username'] ?? ''));
    $emailInput    = trim((string)($_POST['email'] ?? ''));
    $password      = (string)($_POST['password'] ?? '');
    $confirm       = (string)($_POST['confirm_password'] ?? '');

    if ($usernameInput === '' || mb_strlen($usernameInput) < 2 || mb_strlen($usernameInput) > 100) {
        setFlash('error', 'Username must be between 2 and 100 characters.');
    } elseif (!filter_var($emailInput, FILTER_VALIDATE_EMAIL) || mb_strlen($emailInput) > 100) {
        setFlash('error', 'Please enter a valid email address.');
    } elseif (strlen($password) < 6) {
        setFlash('error', 'Password must be at least 6 characters long.');
    } elseif (!hash_equals($password, $confirm)) {
        setFlash('error', 'Passwords do not match.');
    } else {
        $check = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$emailInput]);

        if ($check->fetch()) {
            setFlash('error', 'An account with that email already exists. Please sign in.');
        } else {
            // Public registration always assigns 'customer'
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$usernameInput, $emailInput, $hash, 'customer']);

            setFlash('success', 'Account created for ' . $usernameInput . '. Please sign in to access your dashboard.');
            header('Location: login.php');
            exit;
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
    <title>Register - Online Grocery Store</title>
    <link rel="stylesheet" href="assets/css/style.css">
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
            <h1 style="font-size: 1.4rem; margin-bottom: 0.35rem;">Create Customer Account</h1>
            <p class="muted" style="font-size: 0.9rem; margin-bottom: 1.25rem;">
                Register your account first, then sign in to access your customer dashboard.
            </p>

            <form method="POST" action="register.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                <div class="form-group">
                    <label for="username">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-control"
                        value="<?= e($usernameInput) ?>"
                        placeholder="Your name or username"
                        maxlength="100"
                        required
                        autofocus
                    >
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
                        maxlength="100"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password (min 6 characters)</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        minlength="6"
                        placeholder="Create a password"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        class="form-control"
                        minlength="6"
                        placeholder="Re-enter your password"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%;">Create Account</button>
            </form>

            <hr style="border: none; border-top: 1px solid var(--border); margin: 1.25rem 0;">

            <p class="muted" style="font-size: 0.9rem; text-align: center;">
                Already have an account? <a href="login.php" style="color: var(--primary); font-weight: 600;">Sign in</a>
            </p>
        </div>
    </main>
</body>
</html>