<?php

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/app/controllers/Authcontroller.php';

$page = $_GET['page'] ?? 'home';

$formError = '';
$csrfToken = generateCSRFToken();

if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (
        !is_string($submittedToken)
        || !validateCSRFToken($submittedToken)
    ) {

        $formError =
        'Your session expired. Please try again.';

    } elseif (
        !is_string($email)
        || !is_string($password)
        || trim($email) === ''
        || $password === ''
    ) {

        $formError =
        'Enter your email and password.';

    } else {

        $authController =
        new AuthController($pdo);

        $user =
        $authController->login(
            trim($email),
            $password
        );

        if ($user !== false) {

            session_regenerate_id(true);

            $_SESSION['user_id']
            = $user['user_id'];

            $_SESSION['username']
            = $user['username'];

            $_SESSION['role']
            = $user['role'];

            header('Location: index.php');

            exit;
        }

        $formError =
        'Invalid email or password.';
    }
}

if ($page === 'users') {
    require_once __DIR__ . '/app/controllers/Usercontroller.php';
    $users = (new UserController($pdo))->index();
}

require_once __DIR__ . '/app/controllers/views/layouts/header.php';
require_once __DIR__ . '/app/controllers/views/layouts/navbar.php';
?>

<?php

switch($page){

    case 'products':

        require_once __DIR__ .
        '/app/controllers/Productcontroller.php';

        $products =
        (new ProductController($pdo))
        ->index();

        require_once __DIR__ .
        '/app/controllers/views/products/list.php';

        break;

    case 'orders':

        require_once __DIR__ .
        '/app/controllers/views/orders/list.php';

        break;

    case 'add_product':

        require_once __DIR__ .
        '/app/controllers/views/orders/add_product.php';

        break;

    case 'edit_order':

        require_once __DIR__ .
        '/app/controllers/views/orders/edit_order.php';

        break;

    case 'delete_order':

        require_once __DIR__ .
        '/app/controllers/views/orders/delete_order.php';

        break;

    case 'login':

        require_once __DIR__ .
        '/app/controllers/views/auth/login.php';

        break;

    case 'register':

        require_once __DIR__ .
        '/app/controllers/views/auth/register.php';

        break;

    case 'users':

        require_once __DIR__ .
        '/app/controllers/views/users/list.php';

        break;

    default:

        echo "
        <h1>
        Welcome to Online Grocery Store
        </h1>

        <p>
        Browse products and manage orders.
        </p>
        ";
}

require_once __DIR__ .
'/app/controllers/views/layouts/footer.php';
?>