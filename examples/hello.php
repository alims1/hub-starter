<?php
require_once __DIR__ . '/../includes/require_page_access.inc.php';
require __DIR__ . '/../header.php';
require_once __DIR__ . '/../includes/hub_grid.php';

$roles = $authConn->query('SELECT role_name, is_admin FROM roles ORDER BY role_name')->fetch_all(MYSQLI_ASSOC);
?>
<p>Give this page a menu row and grant it to a role, and it is gated; without a row any signed-in user may open it. Copy it to start your own.</p>
<?php
hub_grid([
    'id'      => 'hello-roles',
    'rows'    => $roles,
    'columns' => [
        ['key' => 'role_name', 'label' => 'Role'],
        ['key' => 'is_admin', 'label' => 'Admin', 'sort_as' => 'number'],
    ],
]);
require __DIR__ . '/../footer.php';
