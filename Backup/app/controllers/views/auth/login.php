<h2>Login</h2>

<?php if (!empty($formError)): ?>
<p role="alert">
<?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8'); ?>
</p>
<?php endif; ?>

<?php if (!empty($_GET['registered'])): ?>

<div class="success-message">

✅ Registration Successful!

<br><br>

Your account has been created successfully.

<br>

You can now login.

</div>

<?php endif; ?>

<form method="POST" action="index.php?page=login">

<input
type="hidden"
name="csrf_token"
value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

<label for="email">Email</label>

<input
type="email"
id="email"
name="email"
placeholder="Email"
autocomplete="email"
required>

<label for="password">Password</label>

<input
type="password"
id="password"
name="password"
placeholder="Password"
autocomplete="current-password"
required>

<button type="submit">
Login
</button>

</form>

<p>
<a class="button-link"
href="index.php?page=register">
Register
</a>
</p>