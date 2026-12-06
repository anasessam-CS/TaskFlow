<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../views/layout.php';

$token = requireUser();
$selected = $_GET['board'] ?? '';
$selected = is_string($selected) && uuid($selected) ? $selected : null;
$error = null;
$workspaces = [];
$board = null;
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requirePost();
        $action = field('operation');
        $inputs = match ($action) {
            'create_workspace' => ['name'],
            'create_board' => ['workspace_id', 'name'],
            'add_list' => ['board_id', 'name'],
            'rename_list' => ['board_id', 'list_id', 'name'],
            'delete_list' => ['board_id', 'list_id'],
            'add_card' => ['board_id', 'list_id', 'name', 'description'],
            'edit_card' => ['board_id', 'card_id', 'name', 'description'],
            'move_card' => ['board_id', 'card_id', 'list_id'],
            'delete_card' => ['board_id', 'card_id'],
            'add_member' => ['board_id', 'email'],
            'remove_member' => ['board_id', 'member_id'],
            default => [],
        };
        $payload = [];
        foreach ($inputs as $input) {
            $payload[$input] = trim(field($input));
        }
        if (!$inputs) {
            throw new RuntimeException('Choose a valid action.');
        }
        if ($action === 'delete_list') {
            [$status, $data] = supabase('POST', '/rest/v1/rpc/taskflow_delete_empty_list', [
                'target_board' => $payload['board_id'], 'target_list' => $payload['list_id'],
            ], $token);
        } else {
            [$status, $data] = supabase('POST', '/rest/v1/rpc/taskflow_board_action', [
                'operation' => $action, 'payload' => $payload,
            ], $token);
        }
        if ($status >= 200 && $status < 300) {
            $destination = $data['board_id'] ?? '';
            flash('success', match ($action) {
                'create_workspace' => 'Workspace created.',
                'create_board' => 'Board created.',
                'add_list' => 'List added.',
                'rename_list' => 'List renamed.',
                'delete_list' => 'List deleted.',
                'add_card' => 'Card added.',
                'edit_card' => 'Card updated.',
                'move_card' => 'Card moved.',
                'delete_card' => 'Card deleted.',
                'add_member' => 'Board shared.',
                'remove_member' => 'Member removed.',
            });
            redirect('workspaces.php' . (uuid($destination) ? '?board=' . $destination : ''));
        }
        flash('error', match ($data['code'] ?? '') {
            '42501' => 'You do not have permission to make this change.',
            'P0002' => $action === 'add_member'
                ? 'Enter the email of a confirmed TaskFlow account other than your own.'
                : 'This item is no longer available.',
            '23514' => 'Check the name, title or description length.',
            '23503', '22P02' => 'Choose a valid item on this board.',
            'P0001' => 'Move the cards to another list before deleting this list.',
            'PGRST202' => $action === 'delete_list'
                ? 'Apply database migration 004_delete_empty_lists.sql to enable list deletion.'
                : 'Apply the workspace migration to enable boards.',
            default => 'Could not save the change. Please try again.',
        });
        $destination = $payload['board_id'] ?? '';
        redirect('workspaces.php' . (uuid($destination) ? '?board=' . $destination : ''));
    }

    [$status, $data] = supabase('POST', '/rest/v1/rpc/taskflow_workspaces', ['selected_board' => $selected], $token);
    if ($status !== 200) {
        throw new RuntimeException(($data['code'] ?? '') === 'PGRST202'
            ? 'Apply database migration 003_workspaces.sql to enable workspaces.'
            : 'Could not load your workspaces. Please try again.');
    }
    $workspaces = $data['workspaces'] ?? [];
    $board = $data['board'] ?? null;
    if ($selected !== null && $board === null) {
        http_response_code(404);
        $error = 'Board not found or you do not have access.';
    }
} catch (RuntimeException $exception) {
    http_response_code(503);
    $error = $exception->getMessage();
}

function workspaceInputs(string $operation, array $values = []): void
{
    csrfInput();
    foreach (['operation' => $operation, ...$values] as $name => $value) {
        echo '<input type="hidden" name="' . escape($name) . '" value="' . escape($value) . '">';
    }
}

pageStart($board['name'] ?? 'Workspaces');
?>
<?php appHeader('workspaces'); ?>
<main id="main-content" tabindex="-1" class="container dashboard workspace-page">
    <?php showFlash(); ?>
    <?php if ($error): ?><p class="notice error" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <?php if (!$board): ?>
        <h1>Workspaces</h1>
        <form method="post" class="workspace-inline editor-card">
            <?php workspaceInputs('create_workspace'); ?>
            <label>Workspace name<input required maxlength="80" name="name" placeholder="e.g. University projects"></label>
            <button class="button primary">Create workspace</button>
        </form>
        <?php foreach ($workspaces as $workspace): ?>
            <section class="editor-card workspace-group">
                <h2><?= escape($workspace['name']) ?></h2>
                <?php if (!$workspace['owned']): ?><p class="muted">Shared with you</p><?php endif; ?>
                <div class="workspace-boards">
                    <?php foreach ($workspace['boards'] as $item): ?>
                        <a class="workspace-board-link" href="?board=<?= escape($item['id']) ?>"><?= escape($item['name']) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($workspace['owned']): ?>
                    <form method="post" class="workspace-inline">
                        <?php workspaceInputs('create_board', ['workspace_id' => $workspace['id']]); ?>
                        <label>Board name<input required maxlength="80" name="name"></label>
                        <button class="button secondary">Create board</button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    <?php else: ?>
        <?php $boardId = $board['id']; ?>
        <p class="board-context"><a href="workspaces.php">Workspaces</a><span aria-hidden="true">/</span><?= escape($board['workspace']) ?></p>
        <h1><?= escape($board['name']) ?></h1>
        <?php if ($board['owned']): ?>
            <details class="editor-card workspace-group">
                <summary>Share board<?= $board['members'] ? ' · ' . count($board['members']) : '' ?></summary>
                <form method="post" class="workspace-inline">
                    <?php workspaceInputs('add_member', ['board_id' => $boardId]); ?>
                    <label>Member email<input type="email" name="email" required maxlength="254"></label>
                    <button class="button secondary">Add member</button>
                </form>
                <?php foreach ($board['members'] as $member): ?>
                    <form method="post" class="workspace-member">
                        <?php workspaceInputs('remove_member', ['board_id' => $boardId, 'member_id' => $member['id']]); ?>
                        <span><?= escape($member['email'] ?? '') ?></span>
                        <button class="button secondary">Remove</button>
                    </form>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
        <div class="workspace-columns" tabindex="0" role="region" aria-label="Board lists">
            <?php foreach ($board['lists'] as $list): ?>
                <section class="workspace-list" data-board-list="<?= escape($list['id']) ?>">
                    <div class="list-heading">
                        <h2><?= escape($list['name']) ?></h2>
                        <span aria-label="<?= count($list['cards']) ?> cards"><?= count($list['cards']) ?></span>
                    </div>
                    <details>
                        <summary>List settings</summary>
                        <form method="post" class="form-stack">
                            <?php workspaceInputs('rename_list', ['board_id' => $boardId, 'list_id' => $list['id']]); ?>
                            <label>List name<input required maxlength="80" name="name" value="<?= escape($list['name']) ?>"></label>
                            <button class="button secondary">Save name</button>
                        </form>
                        <?php if ($list['cards']): ?>
                            <p class="muted">Move the cards to another list before deleting this list.</p>
                        <?php else: ?>
                            <form method="post" class="workspace-delete" data-confirm-delete="Delete this empty list?">
                                <?php workspaceInputs('delete_list', ['board_id' => $boardId, 'list_id' => $list['id']]); ?>
                                <button class="button danger">Delete list</button>
                            </form>
                        <?php endif; ?>
                    </details>
                    <?php foreach ($list['cards'] as $card): ?>
                        <?php $cardIds = ['board_id' => $boardId, 'card_id' => $card['id']]; ?>
                        <article class="workspace-card" data-board-card>
                            <div class="workspace-card-heading">
                                <h3><?= escape($card['title']) ?></h3>
                                <span class="workspace-drag-handle" data-drag-handle aria-hidden="true" title="Drag to another list">⠿</span>
                            </div>
                            <?php if ($card['description'] !== ''): ?><p class="workspace-description"><?= escape($card['description']) ?></p><?php endif; ?>
                            <details>
                                <summary>Edit card</summary>
                                <form method="post" class="form-stack">
                                    <?php workspaceInputs('edit_card', $cardIds); ?>
                                    <label>Title<input required maxlength="120" name="name" value="<?= escape($card['title']) ?>"></label>
                                    <label>Description<textarea name="description" maxlength="2000"><?= escape($card['description']) ?></textarea></label>
                                    <button class="button secondary">Save card</button>
                                </form>
                                <form method="post" class="workspace-delete" data-confirm-delete>
                                    <?php workspaceInputs('delete_card', $cardIds); ?>
                                    <button class="button danger">Delete card</button>
                                </form>
                                <form method="post" class="workspace-move" data-move-card>
                                    <?php workspaceInputs('move_card', $cardIds); ?>
                                    <label>Move to
                                        <select name="list_id" required>
                                            <option value="">Choose a list</option>
                                            <?php foreach ($board['lists'] as $destination): ?>
                                                <?php if ($destination['id'] !== $list['id']): ?>
                                                    <option value="<?= escape($destination['id']) ?>"><?= escape($destination['name']) ?></option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <button class="button secondary">Move</button>
                                </form>
                            </details>
                        </article>
                    <?php endforeach; ?>
                    <details class="workspace-add-card">
                        <summary>Add card</summary>
                        <form method="post" class="form-stack">
                            <?php workspaceInputs('add_card', ['board_id' => $boardId, 'list_id' => $list['id']]); ?>
                            <label>Title<input required maxlength="120" name="name"></label>
                            <label>Description<textarea maxlength="2000" name="description"></textarea></label>
                            <button class="button primary">Add card</button>
                        </form>
                    </details>
                </section>
            <?php endforeach; ?>
            <section class="workspace-list workspace-new-list">
                <h2>Add a list</h2>
                <form method="post" class="form-stack">
                    <?php workspaceInputs('add_list', ['board_id' => $boardId]); ?>
                    <label>List name<input required maxlength="80" name="name"></label>
                    <button class="button secondary">Add list</button>
                </form>
            </section>
        </div>
    <?php endif; ?>
</main>
<?php pageEnd(); ?>
