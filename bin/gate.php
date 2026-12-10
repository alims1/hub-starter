<?php
// Command line only: from a browser this answers 404 and does nothing.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/gate_lib.php';
if (gate_words() === []) {
    fwrite(STDERR, "note: no identity words set (HUB_GATE_WORDS or bin/gate.local.php); only the generic patterns were checked.\n");
}
$hits = gate_scan(dirname(__DIR__));
foreach ($hits as $h) { echo "{$h['file']}:{$h['line']}: {$h['match']}\n"; }
exit($hits ? 1 : 0);
