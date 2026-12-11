# Hub Starter Kit — design notes

These are the design notes the kit was built from, trimmed for the people who use it.
Where they and the code differ, the code and the other files in `docs/` are right.

## Intent

Give small companies (or individuals) a self-contained package that their own Claude Code
session can use to install Apache + PHP + MariaDB and stand up a hub **shell**: sign-in,
users, roles, menus, the left rail, Ctrl+K search, a blank branded dashboard, and a worked
"add your first page" example. From that screen they build their own dashboards and
programs against their own data.

Why: people asked for a working internal app as a starting point and did not know where
to begin. The app this kit was carved from cannot be shared (private, full of business
logic, coupled to an ERP, credentials in its configuration). A description alone makes
every copy diverge and re-invent bugs that were already fixed. A carved-out kit does not.

## Goals

- A standalone git repository, `hub-starter`, that works on Windows (Apache + PHP +
  MariaDB, dev box or small server) and on Linux (Apache, or nginx + php-fpm).
- Distributed as a public **GitHub template repository**. A recipient clicks "Use this
  template", gets their own repository (private if they like, with no fork link back),
  clones it to their machine, and from then on their own GitHub is their backup. The
  recipients are not git users: the kit carries `docs/git-basics.md`, and `HANDOFF.md`
  tells their Claude to drive git for them and to commit and push after every milestone.
- `HANDOFF.md` at the repository root is what a recipient pastes into their Claude
  session: it drives install, database creation, seeding, branding and the first-page
  walkthrough, with checkpoints the recipient can see in a browser.
- Plain username/password sign-in (bcrypt), an administrator role, soft-delete, forced
  password change on temporary passwords. No Entra ID, no SSO.
- The shell keeps the original's look: the v2 "instrument" rail theme, light/dark, mobile
  drawer, Favourites, Ctrl+K search, menu maintenance with drag/move, roles and
  role-to-menu grants, user management, profile, and "View as" for administrators.
- A branding step: the handoff tells Claude to ask for the **company name and website
  address**, fetch the logo and brand colours from the site (or accept an uploaded image),
  write them into `img/` and the `includes/theme.css` variables, and set the title, the
  app manifest and the icons. With no website, a text wordmark.
- Works with the internet down after install: Tailwind and the fonts are vendored, and no
  page loads anything from a CDN. The kit ships the in-browser Tailwind build as
  `assets/lib/tailwindcss/3.4.17/tailwind.js`, so any class a recipient's new page uses
  just works with no build step. (A prebuilt CSS file would need a rebuild step the
  recipients would forget.)

## Non-goals

- Any business module from the original app (ERP integration, timekeeping, EDI, payables).
- Entra ID / Microsoft SSO (a possible later step, not shipped).
- Document tooling (PDF merge, OCR, image conversion). `docs/tools.md` lists the free
  Windows/Linux programs and how to call them from PHP, nothing more.
- A one-shot installer that downloads Apache/PHP/MariaDB. The recipient's Claude performs
  those steps interactively; download addresses and installers change.
- Keeping the kit in step with the original app. It is a fork-and-forget snapshot with its
  own history.

## Anti-goals (would make it a failure even if it "works")

- Any credential, host name, address, token or employee data from the original in the kit.
- A kit that only runs in one fixed folder. The base path is configurable (`HUB_BASE`);
  the web root `/` is the default.
- A recipient getting a white page with no diagnosis. Every shell page degrades with a
  readable message when the database is unreachable or a table is missing (the schema is
  applied in one file, so "table missing" means "step 3 was skipped").

## Constraints

- PHP 8.1+ (8.4 tested), MariaDB 10.11 or MySQL 8.x, Apache 2.4. Extensions: mysqli,
  mbstring, fileinfo, openssl, json (gd for the icon generator, curl for web services).
  No Composer dependency at runtime: PHPMailer is vendored in-tree as plain PHP for the
  optional reset and welcome e-mails. Composer is only needed to run the tests.
- Case-sensitive file systems on Linux: file names and includes must match case.
- Windows ships its own `convert.exe` (a disk tool), so ImageMagick must be called as
  `magick` there.

## Approaches considered

1. **Handoff document only.** The recipient's Claude rebuilds the shell from a schema and
   a description. Cheapest to produce. Rejected: each copy is a fresh reimplementation, and
   the original's fixes (menu depth cap, menu `p_id` handling, soft-delete at sign-in,
   "View as" guards, CSRF) get lost.
2. **Starter kit repository + HANDOFF.md.** Carve the shell files out of the original,
   strip the business coupling, ship the schema and a seed script, vendor the CSS and
   fonts, write the handoff. **Chosen.**
3. **Kit + scripted installer (PowerShell/bash).** Rejected for now: download addresses
   rot, antivirus and administrator prompts break unattended runs, and the recipient's
   Claude does the same steps better interactively. The handoff can grow a script later.

## The design

### Repository layout

```
hub-starter/
  HANDOFF.md                 what a recipient's Claude reads first
  README.md                  one-screen summary
  LICENSE                    MIT
  .htaccess                  no folder listings; 404 for tests/, vendor/, sql/, .git and PHP
                             in uploads/; refuses backup copies (Apache only: needs
                             AllowOverride All and mod_rewrite)
  index.php                  sign-in page when signed out; blank branded dashboard when in
  header.php  footer.php     the shell; every path built from HUB_BASE
  profile.php  change-password.php  reset-password.php  create-new-password.php
  userManagement.php  rolesMaintenance.php  rolePermissions.php
  menuMaintenance.php  menuAdd.php  menuUpdate_AJAX.php
  fav_toggle.php  fav_reorder.php
  examples/hello.php         the first page the walkthrough adds to the menu
  includes/
    config.php  secrets.example.php    settings from secrets.php (gitignored) or env vars
    dbh.inc.php  MySqlConnector.php  AuthConnector.php
                             one database by default; two connectors, so the auth
                             tables can move to their own database later
    require_login.inc.php  require_login_recheck.php  require_admin.inc.php
    require_page_access.inc.php  page_access.php       the page gate (see Access model)
    csrf.php  csrf_head.php  csrf-shim.js
    login.inc.php  logout.inc.php  reset-request.inc.php  reset-password.inc.php
    password_policy.php
    menu_tree.inc.php  menu_add_lib.php  menu_permission.php  menu_search.php
    rail.php  icons.php
    smtp_config.php          optional; reset and welcome mail stay off until SMTP is set
    lang/common.en.php  lang/common.es.php
    theme.css  ui.css  ui-v2.css  ui.js  hub-grid.css  hub-grid.js  hub_grid.php
  assets/lib/                vendored in-browser Tailwind, SortableJS and fonts (SOURCES.md)
  PHPMailer/                 PHPMailer core files (LGPL) for the optional e-mails
  img/                       placeholder logo, mark and app icons the branding step replaces
  sql/schema.sql             users, roles, user_roles, menus, role_permissions,
                             user_menu_favorites, pwdReset
  sql/seed.sql               Administrators role (is_admin=1), granted every starting menu:
                             Home, Administration > Users / Roles / Role Permissions /
                             Menus / My Profile
  bin/seed_admin.php         CLI: create or reset the first administrator; idempotent
  bin/doctor.php             CLI + web (admin only): PHP version, extensions, database,
                             tables, uploads/ writable, HUB_BASE matches the request
  bin/make_icons.php         CLI only: the app icons from a colour and a letter
  bin/gate.php               CLI only: the publish gate (see Anonymity)
  manifest.json  sw.js       installable-app manifest; a service worker that caches icons only
  tests/                     PHPUnit: unit tests, plus integration tests against a scratch database
  docs/                      install guides, tools, building pages, ERP connections, git basics, these notes
```

### HANDOFF.md (the contract with the recipient's Claude)

In order, each step with a checkpoint the recipient can see:

0. Get the code: GitHub account → "Use this template" → private repository → clone to
   this machine (per `docs/git-basics.md`). From here on, after every numbered step,
   Claude commits and pushes with a one-line message, so the recipient's GitHub is a backup.
1. Ask four things up front: the operating system, the **company name and website
   address** (for the logo and colours; "none" is fine), whether this is a personal
   dev box or a shared server (decides `localhost` versus a host name + HTTPS), and
   **which ERP they run, where it is hosted and who looks after it**. Claude then hands
   over the matching card from `docs/erp-connections.md` and a filled-in list of
   questions for IT, so the (slow) request for read-only access runs while the (fast)
   install proceeds.
2. Install the stack per `docs/install-<os>.md`. Checkpoint: the "Database not reachable"
   card in the browser and `bin/doctor.php` green apart from the database.
3. Create the database and its user, apply `sql/schema.sql` then `sql/seed.sql`.
   Checkpoint: doctor green.
4. `php bin/seed_admin.php`. Checkpoint: sign in at the base address; the rail shows
   Administration.
5. Branding: fetch the site, pick the logo (an SVG/PNG from the header, else
   `apple-touch-icon`, else the favicon), derive an accent colour, write the `theme.css`
   variables, `img/`, the manifest and `APP_NAME`. Show the result and ask the recipient to
   approve or hand over a better image.
6. First page: copy `examples/hello.php` to a folder of their choosing, add a menu row on
   the Menus page, grant it, open it. Then point at `docs/building-pages.md` and ask what
   data source they have (MySQL, SQL Server, ODBC, CSV, REST) to scaffold their first real page.
7. A checklist before anyone else connects: no default database password, `secrets.php`
   not world-readable, HTTPS if shared, no `phpinfo` page left behind.
8. The first ERP pages, read-only, once IT has answered: one `includes/erp.php`, a
   proven connection, then open orders, production schedule, shipments and sales by
   month. The hub never writes to the ERP; that is a separate project with the vendor's
   posting rules.

Rules written into HANDOFF.md for the recipient's Claude: never put secrets in tracked
files (`includes/secrets.php` and `uploads/` are gitignored from day one); never guess a
menu `p_id`; pages start with `require_page_access`; keep page CSS scoped; no CDN tags;
commit and push after each milestone and whenever the recipient says something works;
explain each git command in one plain line the first time it is used.

### Access model

A role's menu grant decides what shows in the rail and in Ctrl+K. Without a check on the
page itself, a signed-in user could still open any address by typing it, which is how the
original app worked. The kit keeps that meaning but makes the check easy and visible:
`includes/require_page_access.inc.php` signs the visitor in and then refuses (a 403 page,
or JSON for a script) when the current page has a menu row the person has no grant for;
pages with no menu row stay open to anyone signed in. `examples/hello.php` and every
snippet in `docs/building-pages.md` use it, so a recipient's first page is protected the
way they expect. The original's mechanism for pages that must never act as menu folders
(`menuGatedIds()` and friends) is carried as a generic mechanism with empty lists, because
the admin pages route through it.

### Exposure

The kit is for a company network or a personal dev box, and HANDOFF.md says so in step 1
and step 7. A dev box is a first-class path, not a compromise: the install guides have the
recipient's own desktop or laptop listen on `127.0.0.1` only, cope with a busy port 80,
and describe the move to a server later (clone, copy `secrets.php`, `mysqldump`). It is not hardened for the public internet; an external-facing server would be
a later, separate design. Two cheap fixes are carried anyway because they cost nothing and
change no schema: the administrator's "View as" is a CSRF-protected POST, and the minimum
password length is 10. There is no login throttling or lockout. The web `bin/doctor.php` is
administrator-only and prints no secrets.

### Anonymity

The goal is no secrets and no business coupling. `LICENSE` carries the copyright line;
nothing else names where the kit came from. The publish gate (`bin/gate.php`) scans code,
configuration and Markdown files (`*.php`, `*.js`, `*.css`, `*.sql`, `*.json`, `.htaccess`,
`*.md`) in every folder, so `docs/` and `HANDOFF.md` are scanned too, prose included; only
vendored and upstream code and `LICENSE` are exempt. It fails on the identity
words of the original organisation, its hosts and its database account, in any scanned file
(never written in the repository: the publisher keeps them in the gitignored
`bin/gate.local.php` or the `HUB_GATE_WORDS` environment variable; see
`bin/gate.local.example.php`); on two private address ranges (those starting 10 and 172.16
to 172.31; the 192.168 range is the usual example range and allowed) and a public font
host, in any scanned file; and on any CDN host in code and configuration only, so the docs
may name where vendored files came from. The docs may say "ODBC" as a data source and
"Entra ID" as a later step.

### What was removed from the carried files

- `header.php`: the SSO button and its error messages, notification badges that needed
  other databases, the original logo and name, hard-coded paths (now `HUB_BASE`), and the
  legacy v1 menu renderers (the kit ships the v2 shell only).
- `index.php`: the original's dashboards and alerts; it keeps the sign-in page and a blank
  welcome card with the company name, a "Build your first page" link to the docs and a
  link to the example page.
- `userManagement.php` / `profile.php`: ERP employee fields, location and department; they
  keep name, e-mail, roles, language, theme, soft-delete and password reset (e-mail
  optional).
- `login.inc.php`: the return-address guard uses `HUB_BASE` instead of a fixed folder.
- `footer.php`: the service-worker registration is kept, with its path from `HUB_BASE`.
- Every file: the publish gate at the end.

### Decisions made while building

- Tailwind: the in-browser build, vendored (see Goals), instead of a one-off CSS build.
- No settings table: nothing in the shell needed one, so the schema has none.
- `includes/icons.php` (the icon set) is carried whole.
- Spanish strings: `includes/lang/common.es.php` is carried as-is; the EN | ES toggle stays.
- The page gate (`require_page_access`) and `menu_add_row()` were added so that protecting
  a page and adding a menu row each have one obvious, safe way.

## Verification

- A clean walkthrough on a fresh Ubuntu 24.04 machine and on a fresh Windows machine, each
  following HANDOFF.md literally with a Claude session, must reach step 6 with no edits to
  the kit.
- The publish gate returns nothing. The repository's history starts fresh.
- "Use this template" from a second GitHub account, clone, follow HANDOFF.md.
- PHP lint on every file; `bin/doctor.php` green; an administrator can create a user, a
  role, a menu row and a grant, see the rail update, and sign in as that user.
