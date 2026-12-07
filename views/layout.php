<?php
function pageStart(string $title, string $class = ''): void
{
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escape($title) ?> · TaskFlow</title>
    <link rel="stylesheet" href="css/style.css">
    <script src="js/script.js" defer></script>
</head>
<body class="<?= escape($class) ?>">
<a class="skip-link" href="#main-content">Skip to content</a>
<?php
}

function brand(): void
{
    echo '<span class="brand"><span class="brand-mark" aria-hidden="true"></span>TaskFlow</span>';
}

function appHeader(string $current, bool $isAdmin = false, bool $showWorkspaces = true): void
{
    ?>
<header class="topbar">
    <div class="container topbar-inner">
        <a href="dashboard.php" class="brand-link"><?php brand(); ?></a>
        <nav class="app-nav" aria-label="Main navigation">
            <a href="dashboard.php" <?= $current === 'tasks' ? 'aria-current="page"' : '' ?>>My tasks</a>
            <?php if ($showWorkspaces): ?>
            <a href="workspaces.php" <?= $current === 'workspaces' ? 'aria-current="page"' : '' ?>>Workspaces</a>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <a href="admin.php" <?= $current === 'admin' ? 'aria-current="page"' : '' ?>>Admin dashboard</a>
            <?php endif; ?>
        </nav>
        <form action="logout.php" method="post" class="sign-out">
            <?php csrfInput(); ?>
            <button class="button secondary">Sign out</button>
        </form>
    </div>
</header>
    <?php
}

function pageEnd(): void
{
    echo '</body></html>';
}
