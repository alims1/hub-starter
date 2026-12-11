# hub-starter

A starter kit for a small company's internal web app ("hub"): sign-in, users, roles,
menus, a left rail with search (Ctrl+K) and favourites, a blank dashboard in your own
colours, and an example page to copy. Plain PHP, MariaDB/MySQL and vanilla JavaScript; no
framework, no build step, nothing loaded from the internet.

**Who it is for:** a company owner who is not a developer and has Claude Code. Claude does
the installing and the typing; you answer a few questions and check the results in your
browser.

**How to start:** make your own private copy with **Use this template**, open Claude Code,
and paste in [HANDOFF.md](HANDOFF.md). It walks Claude through installing, connecting the
database, your first administrator, your logo and colours, and your first page.

**Internal networks only.** The hub is meant for an office network or one computer. It is
not hardened for the public internet (there is no login rate limiting, for one).

**Apache is the tested web server.** The kit's `.htaccess` (which hides `tests/`, `vendor/`,
`sql/` and the git folder) works on Apache only; on nginx, add the equivalent `location`
blocks given in [docs/install-linux.md](docs/install-linux.md#nginx-instead-of-apache).

## Documentation

- [HANDOFF.md](HANDOFF.md) — the step-by-step setup, written for your Claude session
- [docs/install-windows.md](docs/install-windows.md) — Apache, PHP and MariaDB on Windows
- [docs/install-linux.md](docs/install-linux.md) — the same on Ubuntu 24.04
- [docs/building-pages.md](docs/building-pages.md) — making pages, menus, grants, connecting your data
- [docs/erp-connections.md](docs/erp-connections.md) — reading from your ERP: questions for IT, read-only access, starting tables per system
- [docs/tools.md](docs/tools.md) — free PDF, OCR, image and Office tools, called from PHP
- [docs/git-basics.md](docs/git-basics.md) — GitHub and git in plain words
- [docs/design-notes.md](docs/design-notes.md) — why the kit is built this way

## Tests

The tests need PHPUnit, installed with [Composer](https://getcomposer.org) (only needed
for testing, not to run the hub):

```
composer install
php vendor/bin/phpunit
```

Without settings, the integration tests are skipped. To run them, point `HUB_TEST_DSN` at a
MariaDB/MySQL account allowed to create databases, as `host:port:user:password`; they
create and then delete scratch databases whose names start with `hub_test`:

```
HUB_TEST_DSN=127.0.0.1:3306:root:yourpassword php vendor/bin/phpunit
```

`php bin/gate.php` checks the code and the docs for private network addresses, and the code
for CDN links (exit 0 means clean). Whoever publishes a copy can add words that must never appear (their company
and host names) in `bin/gate.local.php`, which git ignores; see `bin/gate.local.example.php`.

## Licence

MIT; see [LICENSE](LICENSE). Bundled third-party files keep their own licences (see
`assets/lib/SOURCES.md` and `PHPMailer/README.md`).
