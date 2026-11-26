<?php include __DIR__ . '/../layouts/header.php'; ?>
<?php include __DIR__ . '/../layouts/navbar.php'; ?>

<h2>My Profile</h2>
<p>Username: <?= htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8'); ?></p>
<p>Email: <?= htmlspecialchars($_SESSION['email'], ENT_QUOTES, 'UTF-8'); ?></p>
<p>Role: <?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8'); ?></p>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
