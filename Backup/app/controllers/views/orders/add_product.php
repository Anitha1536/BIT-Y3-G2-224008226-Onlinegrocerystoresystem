<?php

require_once __DIR__ . '/../../../../config/database.php';

$products = $pdo->query(
    "SELECT * FROM products"
)->fetchAll(PDO::FETCH_ASSOC);

?>

<h1>Add Product To Order</h1>

<form method="POST">
    <input
        type="hidden"
        name="order_id"
        value="<?= $_GET['order_id']; ?>">

    <label>Product</label>

    <select name="product_id">
        <?php foreach ($products as $product): ?>
            <option value="<?= $product['product_id']; ?>">
                <?= $product['name']; ?>
            </option>
        <?php endforeach; ?>
    </select>

    <br><br>

    <label>Quantity</label>
    <input
        type="number"
        name="quantity"
        required>

    <br><br>

    <button type="submit">
        Save
    </button>
</form>
