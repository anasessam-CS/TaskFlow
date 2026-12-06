<?php
require_once __DIR__ . '/layout.php';
if (isset($_SESSION['auth'])) {
    redirect('dashboard.php');
}
$input = $_SESSION['auth_input'] ?? [];
unset($_SESSION['auth_input']);
pageStart($register ? 'Create account' : 'Sign in', 'auth-page');
?>
<main id="main-content" tabindex="-1" class="auth-shell">
    <div class="auth-main">
        <?php brand(); ?>
        <h1 class="auth-title"><?= $register ? 'Create your account' : 'Welcome back' ?></h1>
        <p class="muted"><?= $register ? 'Create a TaskFlow account to manage tasks and join shared boards.' : 'Sign in to your tasks and workspaces.' ?></p>
        <?php showFlash(); ?>
        <form method="post" action="api/auth.php" class="form-stack">
            <?php csrfInput(); ?>
            <input type="hidden" name="action" value="<?= $register ? 'register' : 'login' ?>">
            <?php if ($register): ?>
                <label>Full name<input name="full_name" autocomplete="name" maxlength="80" required value="<?= escape($input['full_name'] ?? '') ?>"></label>
            <?php endif; ?>
            <label>Email address<input type="email" name="email" autocomplete="username" maxlength="254" required placeholder="you@example.com" value="<?= escape($input['email'] ?? '') ?>"></label>
            <div class="password-field">
                <label>Password<input type="password" name="password" autocomplete="<?= $register ? 'new-password' : 'current-password' ?>" <?= $register ? 'minlength="8" maxlength="72" aria-describedby="password-hint"' : '' ?> required></label>
                <button type="button" class="password-toggle" data-password-toggle hidden>Show</button>
            </div>
            <?php if ($register): ?>
                <p class="field-hint" id="password-hint">Use at least 8 characters.</p>
                <label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" required></label>
            <?php endif; ?>
            <button class="button primary"><?= $register ? 'Create account' : 'Sign in' ?></button>
        </form>
        <p class="auth-switch"><?= $register ? 'Already have an account?' : 'New to TaskFlow?' ?>
            <a href="<?= $register ? 'index.php' : 'register.php' ?>"><?= $register ? 'Sign in' : 'Create an account' ?></a>
        </p>
    </div>
    <aside class="auth-panel" aria-label="TaskFlow features">
        <div class="auth-panel-content">
            <h2>Tasks and shared boards</h2>
            <ul>
                <li>Keep personal tasks and due dates in one place.</li>
                <li>Share boards with your team and move cards between lists.</li>
            </ul>
        </div>
    </aside>
</main>
<?php pageEnd(); ?>
