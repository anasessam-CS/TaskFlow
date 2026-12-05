<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../views/layout.php';
require_once __DIR__ . '/../config/dashboard.php';
$token = requireUser();
$tasks = [];
$error = null;
$isAdmin = false;
$visibility = array_fill_keys(array_keys(DASHBOARD_OPTIONS), false);

try {
    $settings = dashboardSettings($token);
    $isAdmin = $settings['is_admin'];
    $visibility = $settings['visibility'];
    if ($visibility['show_tasks'] || $visibility['show_stats']) {
        // Supabase can cap each response. Advance by the number of rows actually returned.
        $offset = 0;
        do {
            $page = taskRequest('GET', 'order=created_at.desc,id.desc&limit=100&offset=' . $offset, null, $token);
            array_push($tasks, ...$page);
            $offset += count($page);
        } while ($page);
    }
} catch (RuntimeException $exception) {
    $error = $exception->getMessage();
    http_response_code(503);
}
$counts = array_fill_keys(STATUSES, 0);
foreach ($tasks as $task) {
    $counts[$task['status']]++;
}
$searchEnabled = $visibility['show_tasks'] && ($visibility['show_search'] ?? false);
$query = $searchEnabled && is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (!preg_match('/^.{0,120}$/usD', $query)) {
    $query = '';
}
$visibleTasks = $tasks;
if ($query !== '') {
    $pattern = '/' . preg_quote($query, '/') . '/iu';
    $visibleTasks = array_filter($tasks, static function (array $task) use ($pattern, $visibility): bool {
        return preg_match($pattern, $task['title']) === 1
            || ($visibility['show_description'] && preg_match($pattern, $task['description']) === 1);
    });
}
$name = $_SESSION['auth']['name'];
pageStart('Dashboard');
?>
<header class="topbar">
    <div class="container topbar-inner">
        <a href="dashboard.php" class="brand-link"><?php brand(); ?></a>
        <div class="topbar-actions">
        <a class="button secondary" href="workspaces.php">Workspaces</a>
        <?php if ($isAdmin): ?><a class="button secondary" href="admin.php">Admin dashboard</a><?php endif; ?>
        <form action="logout.php" method="post">
            <?php csrfInput(); ?>
            <button class="button secondary">Sign out</button>
        </form>
        </div>
    </div>
</header>
<main class="container dashboard">
    <div class="page-heading">
        <div>
            <h1><?= $name === '' ? 'Your dashboard' : 'Welcome, ' . escape($name) ?></h1>
            <p class="muted">Track your work and see what needs your attention.</p>
        </div>
        <?php if ($visibility['show_create']): ?>
            <a class="button primary" href="task.php"><span aria-hidden="true">＋</span> New task</a>
        <?php endif; ?>
    </div>
    <?php showFlash(); ?>
    <?php if ($error): ?>
        <p class="notice error" role="alert"><?= escape($error) ?></p>
    <?php else: ?>
    <?php if ($visibility['show_stats']): ?>
    <section class="stats" aria-label="Task statistics">
        <?php foreach (['Total tasks' => count($tasks), ...$counts] as $label => $count): ?>
            <article class="stat"><p><?= escape($label) ?></p><strong data-stat="<?= escape($label) ?>"><?= $count ?></strong></article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
    <?php if ($visibility['show_tasks']): ?>
    <section class="tasks" aria-labelledby="tasks-title">
        <div class="tasks-heading">
            <h2 id="tasks-title">Your tasks</h2>
            <?php if ($searchEnabled): ?>
                <form class="task-search" method="get" action="dashboard.php" role="search" aria-label="Task search">
                    <label class="task-search-field">
                        Search tasks
                        <input type="search" name="q" maxlength="120" value="<?= escape($query) ?>" placeholder="<?= $visibility['show_description'] ? 'Title or description' : 'Title' ?>">
                    </label>
                    <button class="button secondary">Search</button>
                    <?php if ($query !== ''): ?><a class="button secondary" href="dashboard.php">Clear</a><?php endif; ?>
                </form>
                <?php if ($query !== ''): ?>
                    <p class="muted"><?= count($visibleTasks) ?> matching <?= count($visibleTasks) === 1 ? 'task' : 'tasks' ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ($query !== '' && !$visibleTasks): ?>
            <div class="empty"><h3>No matching tasks</h3><p class="muted">Try a different search term.</p></div>
        <?php elseif (!$tasks): ?>
            <div class="empty"><span class="brand-mark" aria-hidden="true">✓</span><h3>No tasks yet</h3><?php if ($visibility['show_create']): ?><p class="muted">Add your first task to get started.</p><?php endif; ?></div>
        <?php else: ?>
            <ul class="task-list">
            <?php foreach ($visibleTasks as $task): ?>
                <li class="task-row" data-task-id="<?= escape($task['id']) ?>">
                    <div class="task-info">
                        <h3><?= escape($task['title']) ?></h3>
                        <?php if ($visibility['show_description'] && $task['description'] !== ''): ?><p class="description"><?= escape($task['description']) ?></p><?php endif; ?>
                        <?php if ($visibility['show_dates']): ?>
                        <p class="task-dates">
                            <?= $task['due_date'] ? 'Due ' . escape($task['due_date']) : 'No due date' ?>
                            <span aria-hidden="true">·</span> Added <?= escape(substr($task['created_at'], 0, 10)) ?>
                        </p>
                        <?php endif; ?>
                    </div>
                    <div class="task-actions">
                        <?php if ($visibility['show_status_change']): ?>
                        <form method="post" action="api/tasks.php" data-status-form>
                            <?php csrfInput(); ?>
                            <input type="hidden" name="action" value="status">
                            <input type="hidden" name="id" value="<?= escape($task['id']) ?>">
                            <select name="status" class="status status-<?= strtolower(str_replace(' ', '-', $task['status'])) ?>" aria-label="Status for <?= escape($task['title']) ?>">
                                <?php foreach (STATUSES as $status): ?>
                                    <option <?= $status === $task['status'] ? 'selected' : '' ?>><?= escape($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="button secondary status-save">Save status</button>
                        </form>
                        <?php else: ?>
                            <span class="status status-label status-<?= strtolower(str_replace(' ', '-', $task['status'])) ?>"><?= escape($task['status']) ?></span>
                        <?php endif; ?>
                        <?php if ($visibility['show_edit']): ?>
                        <a class="button secondary" href="task.php?id=<?= escape($task['id']) ?>" aria-label="Edit <?= escape($task['title']) ?>">Edit</a>
                        <?php endif; ?>
                        <?php if ($visibility['show_delete']): ?>
                        <form method="post" action="api/tasks.php" data-confirm-delete>
                            <?php csrfInput(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= escape($task['id']) ?>">
                            <button class="button danger" aria-label="Delete <?= escape($task['title']) ?>">Delete</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php endif; ?>
</main>
<?php pageEnd(); ?>
