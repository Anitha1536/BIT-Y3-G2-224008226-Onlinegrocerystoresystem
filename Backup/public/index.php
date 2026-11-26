<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/controllers/Authcontroller.php';

$page = $_GET['page'] ?? 'home';
$formError = '';
$successMessage = '';
$csrfToken = generateCSRFToken();

if ($page === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php?page=login');
    exit;
}

if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!is_string($submittedToken) || !validateCSRFToken($submittedToken)) {
        $formError = 'Your session expired. Please try again.';
    } elseif (!is_string($email) || !is_string($password) || trim($email) === '' || $password === '') {
        $formError = 'Enter your email and password.';
    } else {
        $user = (new AuthController($pdo))->login(trim($email), $password);

        if ($user !== false) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            header('Location: index.php');
            exit;
        }

        $formError = 'Invalid email or password.';
    }
}

if ($page === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $username = $_POST['username'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!is_string($submittedToken) || !validateCSRFToken($submittedToken)) {
        $formError = 'Your session expired. Please try again.';
    } elseif (
        !is_string($username)
        || !is_string($email)
        || !is_string($password)
        || !is_string($confirmPassword)
        || trim($username) === ''
        || trim($email) === ''
        || $password === ''
    ) {
        $formError = 'Complete all fields.';
    } elseif ($password !== $confirmPassword) {
        $formError = 'Passwords do not match.';
    } else {
        (new AuthController($pdo))->register(trim($username), trim($email), $password);
        $successMessage = 'Account created successfully. You can now log in.';
    }
}

if ($page === 'users') {
    require_once __DIR__ . '/../app/controllers/Usercontroller.php';
    $users = (new UserController($pdo))->index();
}

require_once __DIR__ . '/../app/controllers/views/layouts/header.php';
require_once __DIR__ . '/../app/controllers/views/layouts/navbar.php';

switch ($page) {
    case 'login':
        require __DIR__ . '/../app/controllers/views/auth/login.php';
        break;

    case 'register':
        require __DIR__ . '/../app/controllers/views/auth/register.php';
        break;

    case 'products':
        require_once __DIR__ . '/../app/controllers/Productcontroller.php';
        $products = (new ProductController($pdo))->index();
        require __DIR__ . '/../app/controllers/views/products/list.php';
        break;

    case 'orders':
        require __DIR__ . '/../app/controllers/views/orders/list.php';
        break;

    case 'add_product':
        require __DIR__ . '/../app/controllers/views/orders/add_product.php';
        break;

    case 'edit_order':
        require __DIR__ . '/../app/controllers/views/orders/edit_order.php';
        break;

    case 'delete_order':
        require __DIR__ . '/../app/controllers/views/orders/delete_order.php';
        break;

    case 'users':
        require __DIR__ . '/../app/controllers/views/users/list.php';
        break;

    default:
        echo '<h1>Welcome to Online Grocery Store</h1>';
        echo '<p>Browse products and manage orders.</p>';
        break;
}

require_once __DIR__ . '/../app/controllers/views/layouts/footer.php';
