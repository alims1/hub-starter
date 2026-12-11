<?php
declare(strict_types=1);

/**
 * The publish gate: no trace of the app this kit was carved out of may appear in code or docs.
 *
 * Three kinds of rule:
 *  - Identity words (names of the original organisation, its hosts, its database user and
 *    its systems). They are never written in this repository: they come from the
 *    HUB_GATE_WORDS environment variable (comma-separated) and from bin/gate.local.php
 *    (gitignored; see bin/gate.local.example.php), on the publisher's machine only.
 *    Each line is split into [a-z0-9]+ runs (lowercased) and a run that equals a word is
 *    a hit. Matching is by whole run: 'name_logo' and 'name-host' are hits (the separators
 *    split runs), 'namex' is not. With no words configured, only the patterns run.
 *    Identity words apply to every scanned file, Markdown included.
 *  - GATE_PLAIN_PATTERNS: generic patterns that are fine to write down, checked in every
 *    scanned file: two private address ranges and a public font host. The 192.168 range
 *    is not among them: it is the usual example range, and the docs use it on purpose.
 *  - GATE_CODE_PATTERNS: checked in code and configuration only, not in Markdown: any CDN
 *    host. assets/lib/SOURCES.md records where the vendored files came from, and prose
 *    may put the word CDN at the end of a sentence.
 */
// The [a] keeps this file from matching its own pattern.
const GATE_PLAIN_PATTERNS = [
    '/10\.0\.0\./',
    '/172\.(1[6-9]|2\d|3[01])\./',
    '/\bgoogle[a]pis\b/i',
];
const GATE_CODE_PATTERNS = [
    '/cdn\./i',
];
// Code and configuration (plus .htaccess); Markdown is scanned too, without the code patterns.
const GATE_CODE_EXTENSIONS = ['php', 'js', 'css', 'sql', 'json'];
const GATE_EXTENSIONS = ['php', 'js', 'css', 'sql', 'json', 'md'];
// PHPMailer/ is upstream code kept unmodified (its hashes are in assets/lib/SOURCES.md).
const GATE_EXEMPT = ['LICENSE', 'vendor/', 'PHPMailer/', 'tests/fixtures/', '.superpowers/', '.phpunit.cache/', 'uploads/', 'bin/gate.local.php'];

/**
 * The identity words to ban: HUB_GATE_WORDS plus the 'words' list of bin/gate.local.php,
 * lowercased, trimmed, without blanks or repeats.
 *
 * @param string|null $envValue  null = read the HUB_GATE_WORDS environment variable
 * @param string|null $localFile null = bin/gate.local.php next to this file
 * @return list<string>
 */
function gate_words(?string $envValue = null, ?string $localFile = null): array
{
    if ($envValue === null) {
        $env = getenv('HUB_GATE_WORDS');
        $envValue = $env === false ? '' : $env;
    }
    $words = explode(',', $envValue);
    $localFile ??= __DIR__ . '/gate.local.php';
    if (is_file($localFile)) {
        $local = (static fn () => include $localFile)();
        if (is_array($local) && is_array($local['words'] ?? null)) {
            $words = array_merge($words, $local['words']);
        }
    }
    $out = [];
    foreach ($words as $w) {
        $w = strtolower(trim((string) $w));
        if ($w !== '') {
            $out[$w] = true;
        }
    }
    return array_keys($out);
}

/**
 * The matched text of every hit on one line, in the order found.
 *
 * @param array<string, true> $wordSet  banned lowercase words as keys
 * @param list<string>        $patterns plain regexes
 * @return list<string>
 */
function gate_line_hits(string $line, array $wordSet, array $patterns): array
{
    $out = [];
    if ($wordSet !== [] && preg_match_all('/[a-z0-9]+/', strtolower($line), $m, PREG_OFFSET_CAPTURE)) {
        foreach ($m[0] as [$token, $offset]) {
            if (isset($wordSet[$token])) {
                $out[] = substr($line, $offset, strlen($token));
            }
        }
    }
    foreach ($patterns as $re) {
        if (preg_match_all($re, $line, $pm)) {
            foreach ($pm[0] as $match) {
                $out[] = $match;
            }
        }
    }
    return $out;
}

/**
 * Scan $root for banned names/hosts. Returns [['file'=>rel path, 'line'=>int, 'match'=>string], ...].
 *
 * @param list<string>|null $bannedWords   words to ban (any case); null = gate_words()
 * @param list<string>|null $plainPatterns regexes for every scanned file; null = GATE_PLAIN_PATTERNS
 * @param list<string>|null $codePatterns  regexes for code and configuration only; null = GATE_CODE_PATTERNS
 */
function gate_scan(string $root, array $exemptPrefixes = GATE_EXEMPT, ?array $bannedWords = null, ?array $plainPatterns = null, ?array $codePatterns = null): array
{
    $wordSet = [];
    foreach ($bannedWords ?? gate_words() as $w) {
        $w = strtolower(trim((string) $w));
        if ($w !== '') {
            $wordSet[$w] = true;
        }
    }
    $patterns = $plainPatterns ?? GATE_PLAIN_PATTERNS;
    $codeOnly = $codePatterns ?? GATE_CODE_PATTERNS;
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $hits = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $fi) {
        if (!$fi->isFile()) {
            continue;
        }
        $path = str_replace('\\', '/', $fi->getPathname());
        $rel = ltrim(substr($path, strlen($root)), '/');
        if (str_starts_with($rel, '.git/')) {
            continue;
        }
        foreach ($exemptPrefixes as $p) {
            if (str_starts_with($rel, $p)) {
                continue 2;
            }
        }
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        $isHtaccess = basename($rel) === '.htaccess';
        if (!in_array($ext, GATE_EXTENSIONS, true) && !$isHtaccess) {
            continue;
        }
        $isCode = $isHtaccess || in_array($ext, GATE_CODE_EXTENSIONS, true);
        $filePatterns = $isCode ? array_merge($patterns, $codeOnly) : $patterns;
        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];
        foreach ($lines as $i => $line) {
            foreach (gate_line_hits($line, $wordSet, $filePatterns) as $match) {
                $hits[] = ['file' => $rel, 'line' => $i + 1, 'match' => $match];
            }
        }
    }
    return $hits;
}
