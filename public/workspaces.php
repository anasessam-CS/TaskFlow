<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../views/layout.php';
require_once __DIR__ . '/../config/dashboard.php';
require_once __DIR__ . '/../views/board-labels.php';

$token = requireUser();
$selected = $_GET['board'] ?? '';
$selected = is_string($selected) && uuid($selected) ? $selected : null;
$navigation = navigationSettings($token);
$labelsEnabled = $navigation['visibility']['show_board_labels'] ?? false;
$filter = $_GET['label'] ?? '';
$filter = $labelsEnabled && is_string($filter) && uuid($filter) ? $filter : '';
$labelActions = ['create_label', 'edit_label', 'delete_label', 'attach_label', 'detach_label'];
$error = null;
$labelError = false;
$labels = [];
$assignments = [];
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
            'create_label' => ['board_id', 'name', 'color'],
            'edit_label' => ['board_id', 'label_id', 'name', 'color'],
            'delete_label' => ['board_id', 'label_id'],
            'attach_label', 'detach_label' => ['board_id', 'card_id', 'label_id'],
            default => [],
        };
        $payload = [];
        foreach ($inputs as $input) {
            $payload[$input] = trim(field($input));
        }
        if (!$inputs) {
            flash('error', 'Choose a valid action.');
            redirect(boardLocation($selected ?? '', $filter));
        }
        $isLabelAction = in_array($action, $labelActions, true);
        if ($isLabelAction && !$labelsEnabled) {
            flash('error', 'Board labels are currently hidden.');
            redirect(boardLocation($payload['board_id']));
        }
        if (in_array($action, ['create_label', 'edit_label', 'add_card', 'edit_card', 'create_workspace', 'create_board', 'add_list', 'rename_list'], true)) {
            $_SESSION['workspace_draft'] = ['action' => $action, 'fields' => $payload];
        }
        if ($action === 'delete_list') {
            [$status, $data] = supabase('POST', '/rest/v1/rpc/taskflow_delete_empty_list', [
                'target_board' => $payload['board_id'], 'target_list' => $payload['list_id'],
            ], $token);
        } else {
            [$status, $data] = supabase('POST', '/rest/v1/rpc/' . ($isLabelAction ? 'taskflow_label_action' : 'taskflow_board_action'), [
                'operation' => $action, 'payload' => $payload,
            ], $token);
        }
        if ($status >= 200 && $status < 300) {
            unset($_SESSION['workspace_draft']);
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
                'create_label' => 'Label created.',
                'edit_label' => 'Label updated.',
                'delete_label' => 'Label deleted.',
                'attach_label' => 'Label added to card.',
                'detach_label' => 'Label removed from card.',
            });
            redirect(boardLocation($destination, $action === 'add_card' ? '' : $filter));
        }
        flash('error', match ($data['code'] ?? '') {
            '42501' => 'You do not have permission to make this change.',
            'P0002' => $action === 'add_member'
                ? 'Enter the email of a confirmed TaskFlow account other than your own.'
                : 'This item is no longer available.',
            '23505' => 'A label with this name already exists on this board.',
            '23514', '23502' => 'Check the name, title, description or color.',
            '23503', '22P02' => 'Choose a valid item on this board.',
            'P0001' => 'Move the cards to another list before deleting this list.',
            'PGRST202' => $action === 'delete_list'
                ? 'Apply database migration 004_delete_empty_lists.sql to enable list deletion.'
                : 'Apply the workspace migration to enable boards.',
            default => 'Could not save the change. Please try again.',
        });
        $destination = $payload['board_id'] ?? '';
        redirect(boardLocation($destination, $filter));
    }

    [$status, $data] = supabase('POST', '/rest/v1/rpc/taskflow_workspaces', ['selected_board' => $selected], $token);
    if ($status !== 200) {
        throw new RuntimeException(($data['code'] ?? '') === 'PGRST202'
            ? 'Apply database migration 003_workspaces.sql to enable workspaces.'
            : 'Could not load your workspaces. Please try again.');
    }
    $workspaces = $data['workspaces'] ?? [];
    $board = $data['board'] ?? null;
    if ($board && $labelsEnabled) {
        try {
            [$labelStatus, $labelData] = supabase('POST', '/rest/v1/rpc/taskflow_board_labels', [
                'target_board' => $board['id'],
            ], $token);
            $labelError = $labelStatus !== 200;
            $labels = array_column($labelData['labels'] ?? [], null, 'id');
            $assignments = $labelData['assignments'] ?? [];
        } catch (RuntimeException) {
            $labelError = true;
        }
        if (!isset($labels[$filter])) {
            $filter = '';
        }
    }
    if ($selected !== null && $board === null) {
        http_response_code(404);
        $error = 'Board not found or you do not have access.';
    }
} catch (RuntimeException $exception) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        flash('error', $exception->getMessage());
        redirect(boardLocation($payload['board_id'] ?? '', $filter));
    }
    http_response_code(503);
    $error = $exception->getMessage();
}

$draft = $_SESSION['workspace_draft'] ?? [];
unset($_SESSION['workspace_draft']);

function boardLocation(string $boardId, string $label = ''): string
{
    return 'workspaces.php' . (uuid($boardId)
        ? '?board=' . $boardId . ($label !== '' ? '&label=' . $label : '')
        : '');
}

function formDraft(array $draft, string $action, array $ids = []): array
{
    if (($draft['action'] ?? '') !== $action) {
        return [];
    }
    $fields = $draft['fields'];
    foreach ($ids as $key => $id) {
        if (($fields[$key] ?? null) !== $id) {
            return [];
        }
    }
    return $fields;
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
<?php appHeader('workspaces', $navigation['is_admin'], $navigation['visibility']['show_workspaces'] ?? true); ?>
<main id="main-content" tabindex="-1" class="container dashboard workspace-page">
    <?php showFlash(); ?>
    <?php if ($error): ?><p class="notice error" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <?php if (!$board): ?>
        <div class="workspace-heading">
            <h1>Workspaces</h1>
            <p class="muted">Your boards and boards shared with you.</p>
        </div>
        <?php $workspaceDraft = formDraft($draft, 'create_workspace'); ?>
        <form method="post" class="workspace-inline editor-card">
            <?php workspaceInputs('create_workspace'); ?>
            <label>Workspace name<input required maxlength="80" name="name" placeholder="e.g. University projects" value="<?= escape($workspaceDraft['name'] ?? '') ?>"></label>
            <button class="button primary">Create workspace</button>
        </form>
        <?php if (!$workspaces && !$error): ?>
            <p class="workspace-empty muted">Create a workspace above to set up your first board.</p>
        <?php endif; ?>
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
                    <?php $boardDraft = formDraft($draft, 'create_board', ['workspace_id' => $workspace['id']]); ?>
                    <form method="post" class="workspace-inline">
                        <?php workspaceInputs('create_board', ['workspace_id' => $workspace['id']]); ?>
                        <label>Board name<input required maxlength="80" name="name" value="<?= escape($boardDraft['name'] ?? '') ?>"></label>
                        <button class="button secondary">Create board</button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    <?php else: ?>
        <?php $boardId = $board['id']; ?>
        <p class="board-context"><a href="workspaces.php">Workspaces</a><span aria-hidden="true">/</span><?= escape($board['workspace']) ?></p>
        <h1><?= escape($board['name']) ?></h1>
        <div class="board-tools">
        <?php if ($board['owned']): ?>
            <details class="editor-card workspace-group">
                <summary>Share board<?= $board['members'] ? ' · ' . count($board['members']) : '' ?></summary>
                <form method="post" class="workspace-inline">
                    <?php workspaceInputs('add_member', ['board_id' => $boardId]); ?>
                    <label>Member email<input type="email" name="email" required maxlength="254"></label>
                    <button class="button secondary">Add member</button>
                </form>
                <?php foreach ($board['members'] as $member): ?>
                    <form method="post" class="workspace-member" data-confirm-delete="Remove this member’s access to the board?">
                        <?php workspaceInputs('remove_member', ['board_id' => $boardId, 'member_id' => $member['id']]); ?>
                        <span><?= escape($member['email'] ?? '') ?></span>
                        <button class="button secondary">Remove</button>
                    </form>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
        <?php if ($labelsEnabled && !$labelError): ?>
            <?php if ($board['owned']): ?>
                <?php $newLabel = formDraft($draft, 'create_label', ['board_id' => $boardId]); ?>
                <details class="editor-card board-label-panel" <?= $newLabel || ($draft['action'] ?? '') === 'edit_label' ? 'open' : '' ?>>
                    <summary>Manage labels</summary>
                    <form method="post" class="workspace-inline">
                        <?php workspaceInputs('create_label', ['board_id' => $boardId]); ?>
                        <?php labelFields($newLabel['name'] ?? '', $newLabel['color'] ?? 'plum'); ?>
                        <button class="button primary">Create label</button>
                    </form>
                    <?php foreach ($labels as $label): ?>
                        <?php $labelIds = ['board_id' => $boardId, 'label_id' => $label['id']]; ?>
                        <?php $labelDraft = formDraft($draft, 'edit_label', $labelIds); ?>
                        <details class="board-label-row" <?= $labelDraft ? 'open' : '' ?>>
                            <summary><?php labelChip($label); ?></summary>
                            <form method="post" class="workspace-inline">
                                <?php workspaceInputs('edit_label', $labelIds); ?>
                                <?php labelFields($labelDraft['name'] ?? $label['name'], $labelDraft['color'] ?? $label['color']); ?>
                                <button class="button secondary">Save label</button>
                            </form>
                            <form method="post" class="workspace-delete" data-confirm-delete="Delete this label from the board and its cards?">
                                <?php workspaceInputs('delete_label', $labelIds); ?>
                                <button class="button danger">Delete label</button>
                            </form>
                        </details>
                    <?php endforeach; ?>
                </details>
            <?php endif; ?>
            <?php if ($labels): ?>
                <form method="get" class="board-filter workspace-inline">
                    <input type="hidden" name="board" value="<?= escape($boardId) ?>">
                    <label>Filter by label
                        <select name="label">
                            <option value="">All labels</option>
                            <?php foreach ($labels as $label): ?>
                                <option value="<?= escape($label['id']) ?>" <?= $filter === $label['id'] ? 'selected' : '' ?>><?= escape($label['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button class="button secondary">Filter</button>
                    <?php if ($filter !== ''): ?><a class="button secondary" href="<?= escape(boardLocation($boardId)) ?>">Clear</a><?php endif; ?>
                </form>
            <?php endif; ?>
        <?php elseif ($labelError): ?>
            <p class="notice error" role="alert">Labels are unavailable. You can still work with cards and lists.</p>
        <?php endif; ?>
        </div>
        <div class="workspace-columns" tabindex="0" role="region" aria-label="Board lists">
            <?php foreach ($board['lists'] as $list): ?>
                <?php
                $listIds = ['board_id' => $boardId, 'list_id' => $list['id']];
                $listDraft = formDraft($draft, 'rename_list', $listIds);
                $cardDraft = formDraft($draft, 'add_card', $listIds);
                $visibleCards = $filter === '' ? $list['cards'] : array_filter(
                    $list['cards'], static fn (array $card): bool => in_array($filter, $assignments[$card['id']] ?? [], true)
                );
                ?>
                <section class="workspace-list" data-board-list="<?= escape($list['id']) ?>">
                    <div class="list-heading">
                        <h2><?= escape($list['name']) ?></h2>
                        <span><?= count($visibleCards) ?><span class="visually-hidden"> cards<?= $filter !== '' ? ' matching the label' : '' ?></span></span>
                    </div>
                    <details <?= $listDraft ? 'open' : '' ?>>
                        <summary>List settings</summary>
                        <form method="post" class="form-stack">
                            <?php workspaceInputs('rename_list', ['board_id' => $boardId, 'list_id' => $list['id']]); ?>
                            <label>List name<input required maxlength="80" name="name" value="<?= escape($listDraft['name'] ?? $list['name']) ?>"></label>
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
                    <?php if (!$visibleCards && $filter !== ''): ?><p class="field-note">No cards with this label.</p><?php endif; ?>
                    <?php foreach ($visibleCards as $card): ?>
                        <?php
                        $cardIds = ['board_id' => $boardId, 'card_id' => $card['id']];
                        $editDraft = formDraft($draft, 'edit_card', $cardIds);
                        $assigned = array_intersect_key($labels, array_fill_keys($assignments[$card['id']] ?? [], true));
                        $available = array_diff_key($labels, $assigned);
                        ?>
                        <article class="workspace-card" data-board-card>
                            <div class="workspace-card-heading">
                                <h3><?= escape($card['title']) ?></h3>
                                <span class="workspace-drag-handle" data-drag-handle aria-hidden="true" title="Drag to another list"><span></span></span>
                            </div>
                            <?php if ($assigned): ?>
                                <div class="card-labels" aria-label="Card labels" role="group">
                                    <?php foreach ($assigned as $label) { labelChip($label); } ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($card['description'] !== ''): ?><p class="workspace-description"><?= escape($card['description']) ?></p><?php endif; ?>
                            <details <?= $editDraft ? 'open' : '' ?>>
                                <summary>Edit card</summary>
                                <form method="post" class="form-stack">
                                    <?php workspaceInputs('edit_card', $cardIds); ?>
                                    <label>Title<input required maxlength="120" name="name" value="<?= escape($editDraft['name'] ?? $card['title']) ?>"></label>
                                    <label>Description<textarea name="description" maxlength="2000"><?= escape($editDraft['description'] ?? $card['description']) ?></textarea></label>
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
                            <?php if ($labels): ?>
                                <details class="card-label-controls">
                                    <summary>Labels</summary>
                                    <?php foreach ($assigned as $label): ?>
                                        <form method="post" class="card-label-assignment">
                                            <?php workspaceInputs('detach_label', $cardIds + ['label_id' => $label['id']]); ?>
                                            <?php labelChip($label); ?>
                                            <button class="button secondary" aria-label="Remove label <?= escape($label['name']) ?>">Remove</button>
                                        </form>
                                    <?php endforeach; ?>
                                    <?php if ($available): ?>
                                        <form method="post" class="form-stack">
                                            <?php workspaceInputs('attach_label', $cardIds); ?>
                                            <label>Add a label
                                                <select name="label_id" required>
                                                    <option value="">Choose a label</option>
                                                    <?php foreach ($available as $label): ?>
                                                        <option value="<?= escape($label['id']) ?>"><?= escape($label['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <button class="button secondary">Add label</button>
                                        </form>
                                    <?php endif; ?>
                                </details>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    <details class="workspace-add-card" <?= $cardDraft ? 'open' : '' ?>>
                        <summary>Add card</summary>
                        <form method="post" class="form-stack">
                            <?php workspaceInputs('add_card', ['board_id' => $boardId, 'list_id' => $list['id']]); ?>
                            <label>Title<input required maxlength="120" name="name" value="<?= escape($cardDraft['name'] ?? '') ?>"></label>
                            <label>Description<textarea maxlength="2000" name="description"><?= escape($cardDraft['description'] ?? '') ?></textarea></label>
                            <button class="button primary">Add card</button>
                        </form>
                    </details>
                </section>
            <?php endforeach; ?>
            <?php $newList = formDraft($draft, 'add_list', ['board_id' => $boardId]); ?>
            <section class="workspace-list workspace-new-list">
                <h2>Add a list</h2>
                <form method="post" class="form-stack">
                    <?php workspaceInputs('add_list', ['board_id' => $boardId]); ?>
                    <label>List name<input required maxlength="80" name="name" value="<?= escape($newList['name'] ?? '') ?>"></label>
                    <button class="button secondary">Add list</button>
                </form>
            </section>
        </div>
    <?php endif; ?>
</main>
<?php pageEnd(); ?>
