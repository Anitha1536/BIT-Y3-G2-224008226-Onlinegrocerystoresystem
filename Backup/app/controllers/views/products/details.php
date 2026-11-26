<?php
include '../layouts/header.php';
?>
<h2>
<?= htmlspecialchars($product['name']); ?>
</h2>
<p>
Category:
<?= $product['category']; ?>
</p>
<p>
Price:
<?= $product['price']; ?>
</p>
<p>
Stock:
<?= $product['stock']; ?>
</p>
<?php include '../layouts/footer.php'; ?>