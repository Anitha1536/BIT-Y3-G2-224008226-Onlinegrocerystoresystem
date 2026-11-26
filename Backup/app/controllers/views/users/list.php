<h2>Users</h2>

<?php if (empty($users)): ?>
<p>No users found.</p>
<?php else: ?>
<table class="data-table">
    <thead>
        <tr>
            <th>ID</th>
            <th>Username</th>
            <th>Email</th>
            <th>Role</th>
            <th>Created At</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <tr>
            <td><?= (int) ($u['user_id'] ?? $u['id'] ?? 0); ?></td>
            <td><?= htmlspecialchars($u['username'] ?? $u['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
            <td><?= htmlspecialchars($u['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
            <td><?= htmlspecialchars(ucfirst($u['role'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
            <td><?= htmlspecialchars($u['created_at'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>