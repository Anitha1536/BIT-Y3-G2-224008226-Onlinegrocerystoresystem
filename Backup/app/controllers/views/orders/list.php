<?php

require_once __DIR__ . '/../../../../config/database.php';

$sql = "

SELECT

o.order_id,
p.name AS product_name,
oi.quantity,
oi.unit_price,
o.status

FROM orders o

INNER JOIN order_items oi
ON o.order_id = oi.order_id

INNER JOIN products p
ON oi.product_id = p.product_id

ORDER BY o.order_id DESC

";

$stmt = $pdo->query($sql);

$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<h1 class="products-title">
    Orders List
</h1>

<div class="products-container">

<table class="products-table">

<tr>
    <th>Order ID</th>
    <th>Product</th>
    <th>Quantity</th>
    <th>Price</th>
    <th>Status</th>
    <th>Actions</th>
</tr>

<?php foreach($orders as $order): ?>

<tr>

<td><?= $order['order_id']; ?></td>

<td><?= $order['product_name']; ?></td>

<td><?= $order['quantity']; ?></td>

<td><?= number_format($order['unit_price']); ?> RWF</td>

<td><?= $order['status']; ?></td>

<td class="action-buttons">

<a class="btn btn-add"
href="index.php?page=add_product&order_id=<?= $order['order_id']; ?>">
Add
</a>

<a class="btn btn-edit"
href="index.php?page=edit_order&order_id=<?= $order['order_id']; ?>">
Edit
</a>

<a class="btn btn-delete"
href="index.php?page=delete_order&order_id=<?= $order['order_id']; ?>">
Delete
</a>

</td>

</tr>

<?php endforeach; ?>

</table>

</div>