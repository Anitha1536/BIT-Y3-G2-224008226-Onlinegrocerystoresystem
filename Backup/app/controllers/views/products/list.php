<h1 class="products-title">
Products List
</h1>
 
<div class="products-container">
 
<table class="products-table">
 
<tr>
<th>ID</th>
<th>Name</th>
<th>Category</th>
<th>Price</th>
<th>Stock</th>
<th>Unit</th>
</tr>
 
<?php foreach($products as $product): ?>
 
<tr>
 
<td><?= $product['product_id']; ?></td>
 
<td><?= $product['name']; ?></td>
 
<td><?= $product['category']; ?></td>
 
<td class="price">
<?= number_format($product['price']); ?> RWF
</td>
 
<td class="stock">
<?= $product['stock']; ?>
</td>
 
<td><?= $product['unit']; ?></td>
 
</tr>
 
<?php endforeach; ?>
 
</table>
 
</div>