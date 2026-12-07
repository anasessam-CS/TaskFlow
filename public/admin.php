<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/dashboard.php';
require_once __DIR__ . '/../views/layout.php';

$token = requireUser();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) {
    requirePost();
}

try {
    $settings = dashboardSettings($token);
    if (!$settings['is_admin']) {
        http_response_code(403);
        exit('Administrator access required.');
    }
    $options = array_intersect_key(DASHBOARD_OPTIONS, $settings['visibility']);
    if ($isPost) {
        $visibility = [];
        foreach (array_keys($options) as $option) {
            $visibility[$option] = field($option) === '1';
        }
        [$status, $result] = supabase('POST', '/rest/v1/rpc/taskflow_save_dashboard', [
            'visibility' => $visibility,
        ], $token);
        if ($status === 403) {
            http_response_code(403);
            exit('Administrator access required.');
        }
        if ($status !== 200 || ($result['saved'] ?? false) !== true) {
            throw new RuntimeException('Could not save dashboard settings. Please try again.');
        }
        flash('success', 'Dashboard settings saved.');
        redirect('admin.php');
    }
} catch (RuntimeException $exception) {
    http_response_code(503);
    exit(escape($exception->getMessage()));
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 40000000]]) ?: 1;
$accounts = [];
$accountsError = false;
try {
    [$status, $accounts] = supabase('POST', '/rest/v1/rpc/taskflow_accounts', [
        'page_offset' => ($page - 1) * 50,
    ], $token);
    if ($status === 403) {
        http_response_code(403);
        exit('Administrator access required.');
    }
    $accountsError = $status !== 200;
} catch (RuntimeException) {
    $accountsError = true;
}

pageStart('Admin dashboard');
?>
<?php appHeader('admin', true, $settings['visibility']['show_workspaces'] ?? true); ?>
<main id="main-content" tabindex="-1" class="container dashboard">
    <h1>Admin dashboard</h1>
    <?php showFlash(); ?>
    <section class="editor-card admin-section" aria-labelledby="visibility-title">
        <h2 id="visibility-title">Dashboard visibility</h2>
        <p class="muted">Manage the controls users see in TaskFlow.</p>
        <form method="post" action="admin.php" class="form-stack">
            <?php csrfInput(); ?>
            <?php foreach (['Personal tasks' => array_diff(array_keys($options), WORKSPACE_OPTIONS),
                             'Workspaces' => array_intersect(WORKSPACE_OPTIONS, array_keys($options))] as $group => $keys): ?>
                <?php if (!$keys) { continue; } ?>
                <fieldset class="admin-fieldset">
                    <legend><?= escape($group) ?></legend>
                    <?php if ($group === 'Workspaces'): ?>
                        <p class="field-note">These switches control visibility. Board access is managed by the board owner.</p>
                    <?php endif; ?>
                    <div class="admin-options">
                        <?php foreach ($keys as $option): ?>
                            <label class="admin-option">
                                <input type="checkbox" name="<?= escape($option) ?>" value="1" <?= $settings['visibility'][$option] ? 'checked' : '' ?>>
                                <?= escape($options[$option]) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>
            <div class="form-actions"><button class="button primary">Save changes</button></div>
        </form>
    </section>
    <section class="tasks admin-section" aria-labelledby="accounts-title">
        <div class="tasks-heading"><h2 id="accounts-title">Registered accounts</h2></div>
        <?php if ($accountsError): ?>
            <p class="admin-message" role="alert">Could not load the account list. Reload the page to try again.</p>
        <?php elseif (!$accounts): ?>
            <p class="admin-message">No accounts on this page.</p>
        <?php else: ?>
            <div class="account-table-wrap" tabindex="0" role="region" aria-label="Registered account details">
                <table class="account-table">
                    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Email status</th><th scope="col">Joined</th></tr></thead>
                    <tbody>
                        <?php foreach (array_slice($accounts, 0, 50) as $account): ?>
                            <tr>
                                <td><?= escape($account['full_name'] ?: '—') ?></td>
                                <td><?= escape($account['email'] ?: '—') ?></td>
                                <td><?= $account['is_admin'] ? 'Admin' : 'User' ?></td>
                                <td><?= $account['confirmed'] ? 'Confirmed' : 'Unconfirmed' ?></td>
                                <td><?= escape(substr($account['registered_at'] ?? '', 0, 10)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($page > 1 || (!$accountsError && count($accounts) > 50)): ?>
            <nav class="admin-pagination" aria-label="Account pages">
                <?php if ($page > 1): ?><a class="button secondary" href="?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
                <?php if (!$accountsError && count($accounts) > 50): ?><a class="button secondary" href="?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</main>
<?php pageEnd(); ?>
