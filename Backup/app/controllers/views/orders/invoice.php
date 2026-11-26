<?php
include '../layouts/header.php';
?>

<h2>Invoice</h2>

<p>
Invoice Number:
<?= $order['order_id']; ?>
</p>

<p>
Date:
<?= $order['order_date']; ?>
</p>

<p>
Amount:
<?= $order['total']; ?>
</p>

<button onclick="window.print()">
Print Invoice
</button>

<?php include '../layouts/footer.php'; ?>