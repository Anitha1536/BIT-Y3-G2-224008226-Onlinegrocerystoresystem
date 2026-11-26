<?php include __DIR__ . '/../layouts/header.php'; ?>
<?php include __DIR__ . '/../layouts/navbar.php'; ?>

<h2>Edit User</h2>

<?php if (!empty($formError)): ?>
<p role="alert" class="error-message">
    <?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8'); ?>
</p>
<?php endif; ?>

<form method="POST" action="index.php?page=edit_user&id=<?= (int) $user['user_id']; ?>">
    <input type="hidden" name="csrf_token"
           value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

    <label for="username">Username</label>
    <input type="text" id="username" name="username" required
           value="<?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?>">

    <label for="email">Email</label>
    <input type="email" id="email" name="email" required
           value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>">

    <label for="password">New Password (leave empty to keep the current one)</label>
    <input type="password" id="password" name="password" minlength="6">

    <label for="role">Role</label>
    <select id="role" name="role">
        <option value="customer" <?= strtolower($user['role']) === 'customer' ? 'selected' : ''; ?>>Customer</option>
        <option value="admin" <?= strtolower($user['role']) === 'admin' ? 'selected' : ''; ?>>Admin</option>
    </select>

    <button type="submit">Update User</button>
    <a href="index.php?page=users">Cancel</a>
</form>

<?php include __DIR__ . '/../layouts/footer.php'; ?>