<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every relative link in HANDOFF.md, README.md and docs/*.md points at a file in the repo,
 * and a #section part points at a heading in that file. Web addresses, mailto: links and
 * code blocks are ignored.
 */
final class DocsLinksTest extends TestCase
{
    private const DOC_SET = [
        'HANDOFF.md', 'README.md',
        'docs/install-windows.md', 'docs/install-linux.md', 'docs/tools.md',
        'docs/building-pages.md', 'docs/git-basics.md', 'docs/design-notes.md',
    ];

    private static function root(): string
    {
        return str_replace('\\', '/', dirname(__DIR__, 2));
    }

    /** @return list<string> repo-relative paths of the Markdown files whose links are checked */
    private static function docs(): array
    {
        $root = self::root();
        $out = ['HANDOFF.md', 'README.md'];
        foreach (glob($root . '/docs/*.md') ?: [] as $f) {
            $out[] = 'docs/' . basename($f);
        }
        return $out;
    }

    /** Markdown without fenced code blocks or inline code, where a "](" is not a link. */
    private static function prose(string $md): string
    {
        $md = (string) preg_replace('/^```.*?^```/ms', '', $md);
        return (string) preg_replace('/`[^`\n]*`/', '', $md);
    }

    /** GitHub's anchor for a heading: lower case, punctuation dropped, spaces to hyphens. */
    private static function slug(string $heading): string
    {
        $s = mb_strtolower(trim($heading));
        $s = (string) preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $s);
        return str_replace(' ', '-', $s);
    }

    /** @return list<string> the anchors of every heading in a Markdown file */
    private static function anchors(string $file): array
    {
        $md = (string) preg_replace('/^```.*?^```/ms', '', (string) file_get_contents($file));
        preg_match_all('/^#{1,6}\s+(.+?)\s*#*\s*$/m', $md, $m);
        return array_map([self::class, 'slug'], $m[1]);
    }

    public function test_the_doc_set_is_present(): void
    {
        foreach (self::DOC_SET as $rel) {
            $this->assertFileExists(self::root() . '/' . $rel);
        }
    }

    public function test_slug_matches_github(): void
    {
        $this->assertSame('optional-https-with-a-self-signed-certificate', self::slug('Optional: HTTPS with a self-signed certificate'));
        $this->assertSame('magick-or-convert', self::slug('`magick` or `convert`'));
        $this->assertSame('step-0--get-the-code', self::slug('Step 0 — Get the code'));
    }

    public function test_every_relative_link_resolves(): void
    {
        $root = self::root();
        $checked = 0;
        $broken = [];
        foreach (self::docs() as $rel) {
            $file = $root . '/' . $rel;
            $this->assertFileExists($file);
            preg_match_all('/\]\(\s*<?([^)\s>]+)>?(?:\s+"[^"]*")?\s*\)/', self::prose((string) file_get_contents($file)), $m);
            foreach ($m[1] as $target) {
                if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $target)) {
                    continue;   // http:, https:, mailto: and other schemes
                }
                [$path, $anchor] = array_pad(explode('#', $target, 2), 2, '');
                $dest = $path === '' ? $file : dirname($file) . '/' . rawurldecode($path);
                $checked++;
                if (!file_exists($dest)) {
                    $broken[] = "$rel -> $target (no such file)";
                    continue;
                }
                if ($anchor !== '' && str_ends_with(strtolower($dest), '.md')
                    && !in_array(strtolower($anchor), self::anchors($dest), true)) {
                    $broken[] = "$rel -> $target (no such heading)";
                }
            }
        }
        $this->assertGreaterThan(10, $checked, 'expected the docs to link to each other');
        $this->assertSame([], $broken, "broken links:\n" . implode("\n", $broken));
    }
}
