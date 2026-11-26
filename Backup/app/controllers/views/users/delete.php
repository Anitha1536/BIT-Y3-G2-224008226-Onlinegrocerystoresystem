<?php
include '../layouts/header.php';
?>
<h2>Delete User</h2>
<form method="POST">
<input
type="hidden"
name="user_id"
value="<?= $user['user_id']; ?>">
<button type="submit">
Delete User
</button>
</form>
<?php include '../layouts/footer.php'; ?>