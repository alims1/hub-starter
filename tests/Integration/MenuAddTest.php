<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * includes/menu_add_lib.php against a real database: a new menu row takes the next p_id
 * and the next place under its parent and is granted to every admin role; deleting a
 * row takes its whole subtree with it, grants and favourites included.
 */
final class MenuAddTest extends TestCase
{
    private const DB = 'hub_test_menus';
    private ?mysqli $root = null;

    protected function setUp(): void
    {
        $raw = getenv('HUB_TEST_DSN');
        if ($raw === false || $raw === '') {
            $this->markTestSkipped('HUB_TEST_DSN (host:port:user:pass) not set');
        }
        require_once __DIR__ . '/../../includes/menu_add_lib.php';
        $p = explode(':', $raw, 4);
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->root = new mysqli($p[0], $p[2] ?? 'root', $p[3] ?? '', '', (int) ($p[1] ?? 3306));
        $this->root->set_charset('utf8mb4');
        $this->root->query('DROP DATABASE IF EXISTS ' . self::DB);
        $this->root->query('CREATE DATABASE ' . self::DB . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->root->select_db(self::DB);
        foreach (['schema.sql', 'seed.sql'] as $file) {
            $this->root->multi_query((string) file_get_contents(__DIR__ . '/../../sql/' . $file));
            do {
                if ($r = $this->root->store_result()) {
                    $r->free();
                }
            } while ($this->root->more_results() && $this->root->next_result());
        }
        $this->root->query("INSERT INTO roles (role_name, role_description, is_admin) VALUES ('Staff', 'Everyone else', 0)");
    }

    protected function tearDown(): void
    {
        if ($this->root) {
            $this->root->query('DROP DATABASE IF EXISTS ' . self::DB);
            $this->root->close();
        }
    }

    /** @return list<int> */
    private function ids(string $sql): array
    {
        return array_map('intval', array_column($this->root->query($sql)->fetch_all(), 0));
    }

    private function row(int $pId): ?array
    {
        return $this->root->query("SELECT * FROM menus WHERE p_id = $pId")->fetch_assoc();
    }

    public function test_new_rows_take_the_next_id_and_order_and_go_to_the_admin_roles(): void
    {
        $a = menu_add_row($this->root, 2, 'A', 'a.php', 'list', 'alpha first', true);
        $b = menu_add_row($this->root, 2, 'B', null, 'not-an-icon', '', false);

        $this->assertSame(8, $a);
        $this->assertSame(9, $b);
        $rowA = $this->row(8);
        $rowB = $this->row(9);
        $this->assertSame(['6', '2', 'A', 'a.php', 'list', 'alpha first', '1'],
            [$rowA['p_order'], $rowA['p_parent_id'], $rowA['p_title'], $rowA['p_dynamic_address'], $rowA['icon'], $rowA['search_keywords'], $rowA['open_new_tab']]);
        $this->assertSame(['7', '2', 'B', '#', null, null, '0'],
            [$rowB['p_order'], $rowB['p_parent_id'], $rowB['p_title'], $rowB['p_dynamic_address'], $rowB['icon'], $rowB['search_keywords'], $rowB['open_new_tab']]);

        $this->assertSame([8, 9], $this->ids(
            "SELECT rp.p_id FROM role_permissions rp JOIN roles r ON r.role_id = rp.role_id
             WHERE r.role_name = 'Administrators' AND rp.p_id > 7 ORDER BY rp.p_id"));
        $this->assertSame([], $this->ids(
            "SELECT rp.p_id FROM role_permissions rp JOIN roles r ON r.role_id = rp.role_id WHERE r.role_name = 'Staff'"));

        $top = menu_add_row($this->root, 0, 'Top', 'top.php', null, null, false);
        $this->assertSame(10, $top);
        $this->assertSame('3', $this->row(10)['p_order'], 'after Home and Administration');
    }

    public function test_deleting_a_row_takes_its_subtree_grants_and_favourites(): void
    {
        menu_add_row($this->root, 2, 'A', 'a.php', null, null, false);
        menu_add_row($this->root, 2, 'B', 'b.php', null, null, false);
        $this->root->query("INSERT INTO role_permissions (role_id, p_id) SELECT role_id, 3 FROM roles WHERE role_name = 'Staff'");
        $this->root->query('INSERT INTO user_menu_favorites (user_id, p_id, sort_order) VALUES (1, 8, 1), (1, 1, 2)');

        menu_delete_subtree($this->root, 2);

        $this->assertSame([1], $this->ids('SELECT p_id FROM menus ORDER BY p_id'));
        $this->assertSame([], $this->ids('SELECT p_id FROM role_permissions WHERE p_id BETWEEN 2 AND 9'));
        $this->assertSame([1], $this->ids('SELECT p_id FROM role_permissions'), 'Home stays granted');
        $this->assertSame([1], $this->ids('SELECT p_id FROM user_menu_favorites'));
    }

    public function test_the_root_is_not_a_row_to_delete(): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            menu_delete_subtree($this->root, 0);
        } finally {
            $this->assertSame(7, count($this->ids('SELECT p_id FROM menus')));
        }
    }

    public function test_a_row_at_the_deepest_level_takes_no_child(): void
    {
        // Administration (depth 0) -> L1 -> L2 ... down to depth MENU_MAX_DEPTH - 1.
        $parent = 2;
        for ($depth = 1; $depth <= MENU_MAX_DEPTH - 1; $depth++) {
            $parent = menu_add_row($this->root, $parent, "Level $depth", '#', null, null, false);
        }
        $before = $this->ids('SELECT p_id FROM menus');
        try {
            menu_add_row($this->root, $parent, 'Too deep', 'x.php', null, null, false);
            $this->fail('a row was added below the deepest level');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('toodeep', $e->getMessage());
        }
        $this->assertSame($before, $this->ids('SELECT p_id FROM menus'));

        $this->expectException(InvalidArgumentException::class);
        menu_add_row($this->root, 999, 'No such parent', 'x.php', null, null, false);
    }

    public function test_a_title_is_required(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('emptyfields');
        menu_add_row($this->root, 2, '   ', 'x.php', null, null, false);
    }
}
