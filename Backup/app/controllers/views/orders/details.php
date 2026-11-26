<?php
include '../layouts/header.php';
?>

<h2>Order Details</h2>

<p>
Order Number:
<?= $order['order_id']; ?>
</p>

<p>
Customer:
<?= $order['customer_id']; ?>
</p>

<p>
Status:
<?= $order['status']; ?>
</p>

<?php include '../layouts/footer.php'; ?>