<div class="register-container">

    <h2>Create Account</h2>
    <?php if (!empty($formError)): ?>
        <p role="alert"><?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>
    <?php if(!empty($successMessage)): ?>

<div class="success-message">

<?= $successMessage; ?>

<br><br>

<a href="index.php?page=login">
    Login Now
</a>

</div>

<?php endif; ?>

    <form method="POST">

        <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <label>Username</label>

        <input
        type="text"
        name="username"
        placeholder="Enter Username"
        required>

        <label>Email</label>

        <input
        type="email"
        name="email"
        placeholder="Enter Email"
        required>

        <label>Password</label>

        <input
        type="password"
        name="password"
        placeholder="Enter Password"
        required>

        <label>Confirm Password</label>

        <input
        type="password"
        name="confirm_password"
        placeholder="Confirm Password"
        required>

        <button type="submit">
            Register
        </button>

    </form>

    <p class="login-link">

        Already have an account?

        <a href="index.php?page=login">

            Login Here

        </a>

    </p>

</div>