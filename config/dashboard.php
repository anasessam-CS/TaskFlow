<?php
declare(strict_types=1);

const DASHBOARD_OPTIONS = [
    'show_stats' => 'Statistics cards',
    'show_tasks' => 'Task list',
    'show_search' => 'Task search',
    'show_create' => 'New task button',
    'show_edit' => 'Edit buttons',
    'show_delete' => 'Delete buttons',
    'show_status_change' => 'Quick status selector',
    'show_description' => 'Task descriptions',
    'show_dates' => 'Due and creation dates',

    'show_workspaces' => 'Workspaces link in navigation',
    'show_board_labels' => 'Labels on boards',
];

const WORKSPACE_OPTIONS = ['show_workspaces', 'show_board_labels'];

function dashboardSettings(string $token): array
{
    [$status, $data] = supabase('GET', '/rest/v1/rpc/taskflow_dashboard', null, $token);
    // Search becomes available once its visibility setting has been migrated.
    $defaults = array_fill_keys(array_keys(DASHBOARD_OPTIONS), true);
    unset($defaults['show_search'], $defaults['show_workspaces'], $defaults['show_board_labels']);
    if ($status === 404 && ($data['code'] ?? null) === 'PGRST202') {
        // Existing installations can continue using tasks before the admin migration.
        return ['is_admin' => false, 'visibility' => $defaults];
    }
    if ($status !== 200 || !is_bool($data['is_admin'] ?? null) || !is_array($data['visibility'] ?? null)) {
        throw new RuntimeException('Dashboard settings are unavailable. Please try again.');
    }
    return ['is_admin' => $data['is_admin'], 'visibility' => array_replace($defaults, $data['visibility'])];
}

/** Keep independent pages usable if dashboard preferences cannot be loaded. */
function navigationSettings(string $token): array
{
    try {
        return dashboardSettings($token);
    } catch (RuntimeException) {
        return ['is_admin' => false, 'visibility' => []];
    }
}
