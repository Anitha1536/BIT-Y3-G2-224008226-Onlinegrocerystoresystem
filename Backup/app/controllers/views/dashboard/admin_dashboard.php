<?php
include __DIR__ . '/../layouts/header.php';
include __DIR__ . '/../layouts/navbar.php';
?>

<h1>
Admin Dashboard
</h1>

<div class="card">

<h3>Total Products</h3>

<p><?= (int) $dashboardStats['products']; ?></p>

</div>

<div class="card">

<h3>Total Orders</h3>

<p><?= (int) $dashboardStats['orders']; ?></p>

</div>

<div class="card">

<h3>Total Users</h3>

<p><?= (int) $dashboardStats['users']; ?></p>

</div>

<?php
include __DIR__ . '/../layouts/footer.php';
?>