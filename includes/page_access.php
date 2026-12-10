<?php
/**
 * The page-access rule, kept free of sessions and databases so it can be tested alone.
 * includes/require_page_access.inc.php gathers the facts and calls this.
 */
if (!function_exists('page_access_decision')) {

    /**
     * May this person open this page?
     *
     * @param array<int, array{p_id:int|string}> $menuRowsForScript menu rows that point at the page (usually one or none)
     * @param array<int, int|string>             $grantedIds        p_ids the person's roles are granted
     * @param bool                               $isAdmin           the person is an administrator
     *
     * An administrator always may. A page that has no menu row is open to anyone signed in.
     * Otherwise the person needs a grant on at least one of the page's menu rows.
     */
    function page_access_decision(array $menuRowsForScript, array $grantedIds, bool $isAdmin): bool
    {
        if ($isAdmin || $menuRowsForScript === []) {
            return true;
        }
        $granted = array_map('intval', $grantedIds);
        foreach ($menuRowsForScript as $row) {
            if (in_array((int) $row['p_id'], $granted, true)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('page_access_script_rel')) {

    /**
     * The page's path inside the app, read from the file on disk (never from the URL, which a
     * proxy, PATH_INFO or a double slash can reshape). 'examples/hello.php' for
     * <appRoot>/examples/hello.php; null when the script is not under the app root, is empty, or cannot be resolved on disk (eval'd code, stream wrappers).
     */
    function page_access_script_rel(string $scriptFilename, string $appRoot): ?string
    {
        if ($scriptFilename === '' || $appRoot === '') {
            return null;
        }
        $norm = static function (string $p): ?string {
            $real = realpath($p);
            return $real === false ? null : rtrim(str_replace('\\', '/', $real), '/');
        };
        $file = $norm($scriptFilename);
        $root = $norm($appRoot);
        if ($file === null || $root === null || $root === '' || strncmp($file, $root . '/', strlen($root) + 1) !== 0) {
            return null;
        }
        $rel = substr($file, strlen($root) + 1);
        return $rel === '' ? null : $rel;
    }
}
