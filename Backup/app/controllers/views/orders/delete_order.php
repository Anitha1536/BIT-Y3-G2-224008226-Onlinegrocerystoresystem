<?php

require_once __DIR__ . '/../../../../config/database.php';

$orderId = filter_var(
    $_GET['order_id'] ?? null,
    FILTER_VALIDATE_INT
);
$order = false;
$formError = '';

if ($orderId === false || $orderId === null || $orderId < 1) {
    http_response_code(400);
    $formError = 'A valid order ID is required.';
} else {
    $stmt = $pdo->prepare(
        'SELECT order_id, total, status FROM orders WHERE order_id = ?'
    );
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        http_response_code(404);
        $formError = 'The order was not found.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submittedToken = $_POST['csrf_token'] ?? '';

        if (!is_string($submittedToken) || !validateCSRFToken($submittedToken)) {
            $formError = 'Your session expired. Please try again.';
        } else {
            $stmt = $pdo->prepare('DELETE FROM orders WHERE order_id = ?');
            $stmt->execute([$orderId]);

            if ($stmt->rowCount() > 0) {
                header('Location: index.php?page=orders');
                exit;
            }

            http_response_code(404);
            $formError = 'The order was not found.';
        }
    }
}
?>

<h1>Delete Order</h1>

<?php if ($formError !== ''): ?>
    <p role="alert"><?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8'); ?></p>
<?php elseif ($order): ?>
    <p>
        Are you sure you want to delete order
        #<?= htmlspecialchars((string) $order['order_id'], ENT_QUOTES, 'UTF-8'); ?>?
    </p>
    <p>
        Total: <?= number_format((float) $order['total'], 2); ?>
        | Status: <?= htmlspecialchars((string) $order['status'], ENT_QUOTES, 'UTF-8'); ?>
    </p>

    <form method="POST">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
        <button type="submit">Confirm Delete</button>
        <a href="index.php?page=orders">Cancel</a>
    </form>
<?php endif; ?>
