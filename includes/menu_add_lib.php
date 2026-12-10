<?php
/**
 * Adding and deleting menu rows. menuAdd.php (the Menu Maintenance form) calls these;
 * a setup script that needs a menu row should call them too.
 *
 *   menu_add_row($authConn, $parentId, $title, $address, $icon, $keywords, $newTab): int
 *       the new row's p_id: the next free p_id and the last place under its parent,
 *       granted to every administrator role
 *   menu_delete_subtree($authConn, $pId): void
 *       the row, every row below it, and their role_permissions and
 *       user_menu_favorites rows
 *
 * Never insert a menu row with a p_id you picked yourself: role_permissions grants and
 * favourites hang off p_id, so a guessed id that is already taken changes who can see
 * another page.
 *
 * Both run in one transaction and expect mysqli strict error reporting (the connectors
 * in includes/ set it): a failed query throws mysqli_sql_exception and nothing is kept.
 */

require_once __DIR__ . '/menu_tree.inc.php';
require_once __DIR__ . '/icons.php';

if (!function_exists('menu_add_row')) {

    /**
     * Add a menu row under $parentId (0 = top level) and grant it to every role with
     * is_admin = 1. An empty address becomes '#' (a folder), an icon the registry does not
     * know (includes/icons.php) or an empty one becomes NULL, and so do empty keywords.
     *
     * @throws \InvalidArgumentException with menuMaintenance.php's ?error= code as the message:
     *         'emptyfields' (no title), 'toodeep' (the parent is at the deepest level or does
     *         not exist) or 'gatedparent' (the parent is a gate, see menuGatedIds())
     */
    function menu_add_row(\mysqli $authConn, int $parentId, string $title, ?string $address, ?string $icon, ?string $keywords, bool $newTab): int
    {
        $title = trim($title);
        if ($title === '') {
            throw new \InvalidArgumentException('emptyfields');
        }
        $parentId = max(0, $parentId);
        $refusal = menuParentRefusal($parentId, $parentId === 0 ? 0 : menuDepth($authConn, $parentId), menuGatedIds($authConn));
        if ($refusal !== null) {
            throw new \InvalidArgumentException($refusal);
        }

        $address = trim((string) $address);
        if ($address === '') {
            $address = '#';
        }
        $icon = trim((string) $icon);
        $icon = ($icon !== '' && in_array($icon, dsIconNames(), true)) ? $icon : null;
        $keywords = mb_substr(trim((string) $keywords), 0, 255);
        $keywords = $keywords === '' ? null : $keywords;

        mysqli_begin_transaction($authConn);
        try {
            // FOR UPDATE holds the end of the key range, so two admins adding at once
            // cannot both take the same p_id.
            $row = mysqli_fetch_assoc(mysqli_query($authConn, 'SELECT MAX(p_id) AS max_id FROM menus FOR UPDATE'));
            $newId = (int) ($row['max_id'] ?? 0) + 1;

            $stmt = mysqli_prepare($authConn, 'SELECT MAX(p_order) AS max_order FROM menus WHERE p_parent_id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $parentId);
            mysqli_stmt_execute($stmt);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            $newOrder = (int) ($row['max_order'] ?? 0) + 1;

            $newTabFlag = $newTab ? 1 : 0;
            $stmt = mysqli_prepare($authConn,
                'INSERT INTO menus (p_id, p_order, p_parent_id, p_title, p_dynamic_address, open_new_tab, icon, search_keywords)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'iiississ', $newId, $newOrder, $parentId, $title, $address, $newTabFlag, $icon, $keywords);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // Administrators see every menu; the grant keeps role_permissions telling the same story.
            $stmt = mysqli_prepare($authConn,
                'INSERT IGNORE INTO role_permissions (role_id, p_id) SELECT role_id, ? FROM roles WHERE is_admin = 1');
            mysqli_stmt_bind_param($stmt, 'i', $newId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($authConn);
        } catch (\Throwable $e) {
            mysqli_rollback($authConn);
            throw $e;
        }
        return $newId;
    }

    /**
     * Delete $pId and every row below it, with their grants and favourites.
     *
     * @throws \InvalidArgumentException for $pId <= 0 (0 is the root: its "subtree" is every menu)
     */
    function menu_delete_subtree(\mysqli $authConn, int $pId): void
    {
        if ($pId <= 0) {
            throw new \InvalidArgumentException('not a menu row');
        }
        $ids = array_values(array_unique(array_map('intval', menuSubtreeIds($authConn, $pId))));
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));

        mysqli_begin_transaction($authConn);
        try {
            foreach (['role_permissions', 'user_menu_favorites', 'menus'] as $table) {
                $stmt = mysqli_prepare($authConn, "DELETE FROM $table WHERE p_id IN ($ph)");
                mysqli_stmt_bind_param($stmt, $types, ...$ids);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            mysqli_commit($authConn);
        } catch (\Throwable $e) {
            mysqli_rollback($authConn);
            throw $e;
        }
    }
}
