<?php include __DIR__ . '/../layouts/header.php'; ?>
<?php include __DIR__ . '/../layouts/navbar.php'; ?>

<h2>Add Product</h2>
<?php if (!empty($formError)): ?>
<p role="alert"><?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8'); ?></p>
<?php endif; ?>

<form method="POST" action="index.php?page=product_create">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

    <label for="name">Name</label>
    <input id="name" type="text" name="name" required>

    <label for="category">Category</label>
    <input id="category" type="text" name="category" required>

    <label for="price">Price</label>
    <input id="price" type="number" name="price" min="0" step="0.01" required>

    <label for="stock">Stock</label>
    <input id="stock" type="number" name="stock" min="0" step="1" required>

    <label for="unit">Unit</label>
    <input id="unit" type="text" name="unit" required>

    <button type="submit">Save Product</button>
</form>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
