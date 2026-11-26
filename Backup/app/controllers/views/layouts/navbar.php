<nav>
    <a href="index.php">Home</a>
    <a href="index.php?page=products">Products</a>
    <a href="index.php?page=orders">Orders</a>
    <a href="index.php?page=login">Login</a>
    <a href="index.php?page=register">Register</a>
    <?php if (isLoggedIn() && isAdmin()): ?>
        <a href="index.php?page=users">Users</a>
    <?php endif; ?>
</nav>