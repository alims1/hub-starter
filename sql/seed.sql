-- Starter rows. Run once on a fresh database. Re-running is harmless only while rows 1–7 still exist.

INSERT IGNORE INTO roles (role_name, role_description, is_admin)
VALUES ('Administrators', 'Full access to everything', 1);

INSERT IGNORE INTO menus (p_id, p_order, p_parent_id, p_title, icon, search_keywords, p_dynamic_address, open_new_tab) VALUES
(1, 1, 0, 'Home',             'dashboard',    'home start dashboard',      'index.php',             0),
(2, 2, 0, 'Administration',   'gear',         'admin settings',            '#',                     0),
(3, 1, 2, 'Users',            'people',       'users accounts people',     'userManagement.php',    0),
(4, 2, 2, 'Roles',            'shield-check', 'roles groups',              'rolesMaintenance.php',  0),
(5, 3, 2, 'Role Permissions', 'lock',         'permissions access grants', 'rolePermissions.php',   0),
(6, 4, 2, 'Menus',            'list',         'menus navigation',          'menuMaintenance.php',   0),
(7, 5, 2, 'My Profile',       'person',       'profile password account',  'profile.php',           0);

INSERT IGNORE INTO role_permissions (role_id, p_id)
SELECT r.role_id, m.p_id FROM roles r JOIN menus m WHERE r.role_name = 'Administrators';
