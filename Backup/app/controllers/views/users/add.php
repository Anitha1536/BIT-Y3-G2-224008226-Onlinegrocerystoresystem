<?php include __DIR__ . '/../layouts/header.php'; ?>
<?php include __DIR__ . '/../layouts/navbar.php'; ?>

<h2>Add New User</h2>

<?php if (!empty($formError)): ?>
<p role="alert" class="error-message">
    <?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8'); ?>
</p>
<?php endif; ?>

<form method="POST" action="index.php?page=add_user">
    <input type="hidden" name="csrf_token"
           value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

    <label for="username">Username</label>
    <input type="text" id="username" name="username" required
           value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

    <label for="email">Email</label>
    <input type="email" id="email" name="email" required
           value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

    <label for="password">Password</label>
    <input type="password" id="password" name="password" minlength="6" required>

    <label for="role">Role</label>
    <select id="role" name="role">
        <option value="customer" <?= (($_POST['role'] ?? '') === 'customer') ? 'selected' : ''; ?>>Customer</option>
        <option value="admin" <?= (($_POST['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin</option>
    </select>

    <button type="submit">Save User</button>
    <a href="index.php?page=users">Cancel</a>
</form>

<?php include __DIR__ . '/../layouts/footer.php'; ?>