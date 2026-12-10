<?php
/**
 * The publisher's identity words for bin/gate.php: the names of the organisation this
 * copy came from, its hosts, its database account and its systems, which must never
 * appear in published code.
 *
 * Copy this file to bin/gate.local.php (gitignored, so it never ships) and replace the
 * placeholder words with the real ones, on the publishing machine only. The
 * HUB_GATE_WORDS environment variable (comma-separated) adds more words the same way.
 * Words are matched whole and in any case: 'examplecorp' flags ExampleCorp and
 * examplecorp_logo, not examplecorporate.
 */
return ['words' => ['examplecorp', 'oldhost']];
