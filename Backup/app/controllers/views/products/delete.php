<?php
include '../layouts/header.php';
?>
<h2>Delete Product</h2>
<p>
Are you sure you want to delete
<strong>
<?= $product['name']; ?>
</strong>
?
</p>
<form method="POST">
<input
type="hidden"
name="product_id"
value="<?= $product['product_id']; ?>">
<button type="submit">
Delete
</button>
</form>
<?php include '../layouts/footer.php'; ?>