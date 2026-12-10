<?php
/**
 * v2 icon registry — single source of truth for the rail marks AND the
 * Menu Maintenance icon picker. Single-color line icons (stroke=currentColor).
 *
 *   dsIconSvg($name)        -> '<svg ...>...</svg>' for a known name, else null
 *   dsIconNames()           -> list of names (for the picker grid)
 *   dsIconNameForTitle($t)  -> keyword heuristic: a name for a menu title, else null
 */

$GLOBALS['DS_ICONS'] = [
    'truck'         => '<path d="M3 7h11v8H3z"/><path d="M14 10h4l3 3v2h-7z"/><circle cx="7" cy="17" r="1.6"/><circle cx="17" cy="17" r="1.6"/>',
    'boxes'         => '<path d="M3 8l9-5 9 5-9 5z"/><path d="M3 8v8l9 5 9-5V8"/>',
    'grid'          => '<rect x="4" y="4" width="16" height="16" rx="1"/><path d="M4 12h16M12 4v16"/>',
    'target'        => '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="2"/>',
    'bars'          => '<path d="M4 19h16M6 19V9M11 19V5M16 19v-7"/>',
    'cube'          => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M12 3v18M4 7.5l8 4.5 8-4.5"/>',
    'layers'        => '<path d="M3 6l9-3 9 3-9 3z"/><path d="M3 6v12l9 3 9-3V6"/>',
    'invoice'       => '<rect x="4" y="4" width="16" height="16" rx="1"/><path d="M8 9h8M8 13h8M8 17h5"/>',
    'printer'       => '<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="1"/><path d="M7 14h10v7H7z"/>',
    'cart'          => '<path d="M5 7h15l-1.5 9h-12z"/><path d="M5 7L4 3H2"/><circle cx="9" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/>',
    'coin'          => '<circle cx="12" cy="12" r="9"/><path d="M12 7v10M9.5 9.7a2.4 2 0 015 0c0 1.5-5 1-5 3a2.4 2 0 005 0"/>',
    'tag'           => '<path d="M3 12l9-9 9 9-9 9z"/><circle cx="8.5" cy="8.5" r="1.4"/>',
    'book'          => '<path d="M5 4h13a1 1 0 011 1v15l-7-3-7 3V5a1 1 0 011-1z"/>',
    'calendar'      => '<rect x="3" y="5" width="18" height="16" rx="1"/><path d="M3 9h18M8 3v4M16 3v4"/>',
    'route'         => '<path d="M4 17V5h11v12"/><path d="M15 9h4l2 3v5h-6"/><circle cx="8" cy="18" r="1.6"/><circle cx="18" cy="18" r="1.6"/>',
    'clock'         => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'list'          => '<path d="M4 6h16M4 12h16M4 18h10"/>',
    'shield-check'  => '<path d="M12 3l7 3v6c0 4-3 7-7 9-4-2-7-5-7-9V6z"/><path d="M9 12l2 2 4-4"/>',
    'monitor'       => '<rect x="3" y="4" width="18" height="13" rx="1.5"/><path d="M8 21h8M12 17v4"/>',
    'person'        => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c0-3.5 3-6 7-6s7 2.5 7 6"/>',
    'lock'          => '<rect x="5" y="11" width="14" height="9" rx="1"/><path d="M8 11V8a4 4 0 018 0v3"/>',
    'people'        => '<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.2"/><path d="M3 19c0-3 2.7-5 6-5s6 2 6 5M15 19c0-2 1.5-3.5 3.5-3.5S21 17 21 19"/>',
    'wrench'        => '<path d="M14 7a4 4 0 00-5 5l-6 6 2 2 6-6a4 4 0 005-5l-2 2-2-2 2-2z"/>',
    'checklist'     => '<path d="M4 6h11M4 12h11M4 18h7"/><path d="M18 6l2 2 3-3"/>',
    'check-square'  => '<rect x="4" y="4" width="16" height="16" rx="1"/><path d="M8 12l2.5 2.5L16 9"/>',
    'search'        => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4"/>',
    'external-link' => '<path d="M14 4h6v6M20 4l-9 9M19 13v6a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1h6"/>',
    'chat'          => '<path d="M4 5h16v11H9l-5 4z"/>',
    'mail'          => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 7l8.5 6 8.5-6"/>',
    'picture'       => '<rect x="3" y="5" width="18" height="14" rx="1.5"/><circle cx="8" cy="10" r="1.5"/><path d="M21 16l-5-5-9 8"/>',
    'undo'          => '<path d="M9 14l-4-4 4-4"/><path d="M5 10h9a5 5 0 010 10h-3"/>',
    'gear'          => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2"/>',
    'dashboard'     => '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="5" rx="1"/><rect x="13" y="10" width="8" height="11" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/>',
    'dot'           => '<circle cx="12" cy="12" r="6"/>',
];

if (!function_exists('dsIconSvg')) {
    function dsIconSvg($name) {
        if (!$name || !isset($GLOBALS['DS_ICONS'][$name])) return null;
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">'
            . $GLOBALS['DS_ICONS'][$name] . '</svg>';
    }
    function dsIconNames() {
        return array_keys($GLOBALS['DS_ICONS']);
    }
    /** Keyword heuristic (ordered specific-first) -> icon name, or null. */
    function dsIconNameForTitle($title) {
        $t = strtolower($title);
        $map = [
            'cart' => 'boxes', 'product' => 'cube', 'inventory' => 'layers',
            'permission' => 'lock', 'role' => 'lock', 'user' => 'person', 'profile' => 'person',
            'customer' => 'people', 'maintenance' => 'wrench', 'menu' => 'list', 'task' => 'checklist',
            'todo' => 'check-square', 'search' => 'search', 'external' => 'external-link',
            'report' => 'bars', 'message' => 'chat', 'image' => 'picture', 'calendar' => 'calendar',
            'admin' => 'gear', 'setting' => 'gear', 'dashboard' => 'dashboard', 'overview' => 'dashboard',
            'home' => 'dashboard', 'mail' => 'mail',
        ];
        foreach ($map as $kw => $name) {
            if (strpos($t, $kw) !== false) return $name;
        }
        return null;
    }
}
?>
