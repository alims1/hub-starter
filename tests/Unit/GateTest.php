<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../bin/gate_lib.php';

/**
 * The publisher's real words are never written here: the identity rules are exercised
 * with made-up words, and the plain patterns with strings built in pieces so this file
 * does not trip the gate it tests.
 */
final class GateTest extends TestCase
{
    private string $tmp;
    /** @var list<string> */
    private array $fakeWords = ['acmecorp', 'ZZinternal'];

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/gate_' . uniqid();
        mkdir($this->tmp . '/docs', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tmp . '/{,docs/,bin/,vendor/}*', GLOB_BRACE) ?: [] as $f) {
            is_file($f) && unlink($f);
        }
        @rmdir($this->tmp . '/docs');
        @rmdir($this->tmp . '/bin');
        @rmdir($this->tmp . '/vendor');
        @rmdir($this->tmp);
    }

    private function scan(): array
    {
        return gate_scan($this->tmp, GATE_EXEMPT, $this->fakeWords);
    }

    public function test_flags_banned_token_case_insensitively(): void
    {
        file_put_contents($this->tmp . '/a.php', "<?php\n// built for AcmeCorp\n");
        $hits = $this->scan();
        $this->assertCount(1, $hits);
        $this->assertSame(['file' => 'a.php', 'line' => 2, 'match' => 'AcmeCorp'], $hits[0]);
    }

    public function test_separators_split_tokens(): void
    {
        file_put_contents($this->tmp . '/b.js', "var a = 'zzinternal-abc'; var b = acmecorp_logo; var c = '/acmecorp/x';\n");
        $this->assertSame(['zzinternal', 'acmecorp', 'acmecorp'], array_column($this->scan(), 'match'));
    }

    public function test_near_misses_are_not_tokens(): void
    {
        file_put_contents($this->tmp . '/c.css', "/* acmecorporate zzinternals xacmecorp */\n");
        $this->assertSame([], $this->scan());
    }

    public function test_plain_patterns_still_flag(): void
    {
        $ip = '10.0.0' . '.5';
        $cdn = 'cd' . 'n.example.com';
        file_put_contents($this->tmp . '/d.php', "<?php \$h = '$ip'; \$u = 'https://$cdn/x.js';\n");
        $hits = $this->scan();
        $this->assertCount(2, $hits);
        $this->assertSame([1, 1], array_column($hits, 'line'));
    }

    public function test_private_address_ranges_flag_but_not_the_example_range(): void
    {
        $example = '192.168' . '.1.20';
        $b = '172.16' . '.0.1';
        $c = '172.31' . '.255.1';
        $notPrivate = '172.32' . '.0.1';
        file_put_contents($this->tmp . '/e.js', "var hosts = ['$example', '$b', '$c', '$notPrivate'];\n");
        $this->assertSame(['172.16' . '.', '172.31' . '.'], array_column($this->scan(), 'match'));
    }

    public function test_markdown_is_scanned_for_identity_words(): void
    {
        file_put_contents($this->tmp . '/docs/guide.md', "# Guide\n\nBuilt for AcmeCorp.\n");
        $this->assertSame([['file' => 'docs/guide.md', 'line' => 3, 'match' => 'AcmeCorp']], $this->scan());
    }

    public function test_readme_is_scanned_and_license_is_not(): void
    {
        file_put_contents($this->tmp . '/README.md', "Built for AcmeCorp.\n");
        file_put_contents($this->tmp . '/LICENSE', "Copyright AcmeCorp\n");
        $this->assertSame(['README.md'], array_column($this->scan(), 'file'));
    }

    public function test_markdown_may_show_the_example_range_and_a_cdn_sentence(): void
    {
        $ip = '192.168' . '.1.50';
        $sentence = 'No page loads anything from a CD' . 'N.';
        $source = 'https://cd' . 'n.example.com/lib.js';
        file_put_contents($this->tmp . '/docs/guide.md', "Open http://$ip/ from another computer.\n$sentence\nDownloaded from $source\n");
        $this->assertSame([], $this->scan());
    }

    public function test_a_cdn_host_still_fails_in_code(): void
    {
        $source = 'https://cd' . 'n.example.com/lib.js';
        file_put_contents($this->tmp . '/x.php', "<?php \$u = '$source';\n");
        file_put_contents($this->tmp . '/x.md', "Downloaded from $source\n");
        $this->assertSame(['x.php'], array_column($this->scan(), 'file'));
    }

    public function test_exempt_prefixes_and_other_extensions_are_skipped(): void
    {
        mkdir($this->tmp . '/vendor');
        file_put_contents($this->tmp . '/vendor/x.php', "<?php // acmecorp\n");
        file_put_contents($this->tmp . '/notes.txt', "acmecorp\n");
        $this->assertSame([], $this->scan());
    }

    public function test_code_under_docs_is_scanned(): void
    {
        file_put_contents($this->tmp . '/docs/x.php', "<?php // acmecorp\n");
        $this->assertSame(['docs/x.php'], array_column($this->scan(), 'file'));
    }

    public function test_the_local_words_file_is_never_scanned(): void
    {
        mkdir($this->tmp . '/bin');
        file_put_contents($this->tmp . '/bin/gate.local.php', "<?php return ['words' => ['acmecorp']];\n");
        $this->assertSame([], $this->scan());
    }

    public function test_words_come_from_the_environment_value_and_the_local_file(): void
    {
        mkdir($this->tmp . '/bin');
        $local = $this->tmp . '/bin/gate.local.php';
        file_put_contents($local, "<?php return ['words' => ['Acmecorp', ' oldbox ', '']];\n");
        $this->assertSame(['zzinternal', 'acmecorp', 'oldbox'], gate_words(' ZZinternal, ,acmecorp', $local));
        $this->assertSame(['oldbox2'], gate_words('oldbox2', $this->tmp . '/bin/missing.php'));
        $this->assertSame([], gate_words('', $this->tmp . '/bin/missing.php'));
    }

    public function test_no_words_means_only_the_patterns_run(): void
    {
        file_put_contents($this->tmp . '/f.php', "<?php // built for acmecorp\n");
        $this->assertSame([], gate_scan($this->tmp, GATE_EXEMPT, []));
    }

    public function test_the_shipped_gate_names_no_identity_word(): void
    {
        $this->assertFalse(defined('GATE_BANNED_HASHES'), 'no identity hashes ship with the kit');
        $example = include __DIR__ . '/../../bin/gate.local.example.php';
        $this->assertSame(['examplecorp', 'oldhost'], $example['words']);
        $this->assertContains('bin/gate.local.php', array_map('trim', file(__DIR__ . '/../../.gitignore')));
    }
}
