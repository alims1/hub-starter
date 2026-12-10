<?php
// Test fixture: the gate included from inside a function, which hides the database handle from it.
function load_gate(): void
{
    require_once __DIR__ . '/../../includes/require_page_access.inc.php';
}
load_gate();
echo 'LEAKED';
