<?php
include '../layouts/header.php';
?>

<h2>Edit Product</h2>

<form method="POST">

<input
type="hidden"
name="product_id"
value="<?= $product['product_id']; ?>">

<label>Name</label>

<input
type="text"
name="name"
value="<?= $product['name']; ?>"
required>

<label>Category</label>

<input
type="text"
name="category"
value="<?= $product['category']; ?>">

<label>Price</label>

<input
type="number"
name="price"
value="<?= $product['price']; ?>">

<label>Stock</label>

<input
type="number"
name="stock"
value="<?= $product['stock']; ?>">

<label>Unit</label>

<input
type="text"
name="unit"
value="<?= $product['unit']; ?>">

<button type="submit">
Update Product
</button>

</form>

<?php include '../layouts/footer.php'; ?>