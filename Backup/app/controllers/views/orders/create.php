<?php
include '../layouts/header.php';
?>

<h2>Create Order</h2>

<form method="POST">

<label>Delivery Address</label>

<textarea
name="delivery_address"
required>
</textarea>

<label>Total</label>

<input
type="number"
name="total"
required>

<button type="submit">
Place Order
</button>

</form>

<?php include '../layouts/footer.php'; ?>