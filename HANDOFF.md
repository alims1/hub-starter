# HANDOFF — read this first (written for the Claude session)

You are helping a person who is not a developer set up their company hub. Explain each command in one plain line the first time you use it. After each numbered step, commit and push.

The person pasted this file into you. This repository is a finished PHP starter kit: sign-in,
users, roles, menus, a left rail with search (Ctrl+K) and favourites, a blank branded
dashboard and one example page. Your job is to get it running on their machine, brand it,
and help them add their first real page. They read and click; you do the typing.

## Standing rules (follow these for the whole session)

- **Never put a secret in a tracked file.** Passwords, API keys and SMTP logins go in
  `includes/secrets.php` only. `includes/secrets.php` and `uploads/` are in `.gitignore`
  from day one; never remove those lines and never `git add -f` them.
- **Never guess a menu `p_id`.** Add menu rows on the Menu Maintenance page
  (Administration ▸ Menus) or with `menu_add_row()` in `includes/menu_add_lib.php`, which
  picks the next free id. A guessed id that is taken changes who can see another page.
- **Every page starts with `require_page_access`.** First line of a page:
  `require_once __DIR__ . '/includes/require_page_access.inc.php';` (one `/..` per folder
  level). See [docs/building-pages.md](docs/building-pages.md).
- **Keep page CSS scoped.** Write it under `html[data-ui="v2"]` and use the `--ds-*`
  variables from `includes/theme.css`, so it follows light/dark mode and the brand colours.
- **No CDN tags.** No `<script>` or `<link>` that loads from the internet. Download the file
  into `assets/lib/<name>/<version>/` and add a row to `assets/lib/SOURCES.md`. The hub must
  keep working when the internet is down.
- **Commit and push after each milestone** and whenever the person says something works.
  Use a one-line message such as `handoff step 5: branding`. If `git status` shows nothing
  to commit (steps 0–4, and on Linux step 7, often change only ignored or system files),
  say so and move on.
- **Explain each git command in one plain line the first time** you use it, for example:
  "`git status` shows which files changed since the last save."
- **This hub is for an internal network** (a company LAN or one person's computer). Say so
  in step 1 and again in step 7.
- **The hub only reads from the ERP.** Any connection to the company's business system
  (ERP, accounting, MRP) is a read-only login or API user; the hub never writes there.
  See [docs/erp-connections.md](docs/erp-connections.md).

## How to work with the person

- Go one numbered step at a time. End each step by showing its **Checkpoint** and waiting
  for the person to confirm before you start the next.
- Use plain words. If you must use a technical term, add a few words saying what it is.
- **Your shell cannot answer prompts.** Commands that wait for typing (`gh auth login`,
  `mysql -u root -p`, `sudo …`, `php bin/seed_admin.php`) must be run by the person. Give
  them the exact line to paste into their own terminal (PowerShell on Windows, Terminal on
  Linux), say what it will ask, and wait for "done".
- **Never ask for a password in the chat.** Passwords the person chooses (the database
  root password, their sign-in password) are typed by them, in their terminal.
- Some Windows steps need an administrator terminal (installing the Apache service,
  changing the system PATH, editing the hosts file, opening the firewall). If yours is not
  elevated, give the person the line for "PowerShell → Run as administrator".
- Windows: Windows PowerShell 5.1 has no `<` input redirection and no `&&`. Use the forms
  given in the docs, or run the lines one by one.
- A program installed during this session (Git, gh, PHP, MariaDB) is not on your PATH
  until Claude Code restarts; meanwhile call it by its full path (for example
  `C:\php\php.exe`). A terminal the person opens afterwards already has it.
- If a download page refuses your script, ask the person to download the file in their
  browser and tell you where it was saved (usually the Downloads folder).
- **Resuming in a new session:** read this file, then run `git log --oneline -10` and
  `php bin/doctor.php`, ask the person what the browser shows at the hub's address (or
  fetch it with `curl -sL http://localhost/`, or with the hub's HTTPS name once HTTPS is
  on, such as `curl -sL https://hub.internal/`; on Windows type `curl.exe`, because in
  PowerShell 5.1 plain `curl` is a different command), and work out which step is next.
  Ask the person before redoing anything.

---

## Step 0 — Get the code

Follow [docs/git-basics.md](docs/git-basics.md). In short:

1. The person, in their browser: sign in to GitHub (or create a free account: item 1 of
   [docs/git-basics.md](docs/git-basics.md) says how, in six lines), open the
   hub-starter template page they were given, click **Use this template → Create a new
   repository**, choose **Private**, give it a name (for example `hub`), and click
   **Create repository**. Ask them for the `owner/name` it shows.
2. Install Git and the GitHub CLI if missing (`git --version`, `gh --version` to check).
   Windows: `winget install --id Git.Git -e --accept-source-agreements --accept-package-agreements`
   and the same with `--id GitHub.cli` (the two `--accept` flags stop winget waiting for a
   "do you agree?" answer your shell cannot give). From a shell that is not elevated, each
   install pops up a Windows permission (UAC) dialog: tell the person to click **Yes**.
   If winget is missing or fails (for example `0x8a15000f`), use the installers directly:
   the newest `Git-<ver>-64-bit.exe`, linked from <https://git-scm.com/install/windows>,
   and the newest `gh_<ver>_windows_amd64.msi`, linked from <https://cli.github.com>
   (`<ver>` is the version in the file name). These lines, run in one go, take each link
   from its page and save the file in the Downloads folder:

   ```powershell
   $g = [regex]::Match((curl.exe -sSL https://git-scm.com/install/windows) -join "`n", 'https://[^"]+/Git-[0-9.]+-64-bit\.exe').Value
   curl.exe -sSL -o "$env:USERPROFILE\Downloads\$(Split-Path $g -Leaf)" $g
   $h = [regex]::Match((curl.exe -sSL https://cli.github.com) -join "`n", 'https://[^"]+_windows_amd64\.msi').Value
   curl.exe -sSL -o "$env:USERPROFILE\Downloads\$(Split-Path $h -Leaf)" $h
   ```

   Then, in an administrator PowerShell (or hand the lines to the person), run them by
   their full path, so the window's starting folder does not matter:
   `& "$env:USERPROFILE\Downloads\Git-<ver>-64-bit.exe" /VERYSILENT /NORESTART /NOCANCEL /SP- /SUPPRESSMSGBOXES`
   and `msiexec /i "$env:USERPROFILE\Downloads\gh_<ver>_windows_amd64.msi" /qn /norestart`.
   If someone else's account opens the administrator window, write the person's own
   folder (for example `C:\Users\<name>\Downloads`) in place of
   `$env:USERPROFILE\Downloads`.
   PowerShell returns before they finish: give them about a minute before checking.
   Ubuntu: `sudo apt update && sudo apt install -y git gh` (the person runs it: `sudo` asks
   for their password; `apt update` refreshes the package list first, and `-y` answers
   apt's "Do you want to continue?" with yes).
3. The person runs `gh auth login` in their own terminal and answers: GitHub.com, HTTPS,
   "Yes" to authenticate Git, "Login with a web browser".
4. Set the name and e-mail that label each saved change (ask them which to use):
   `git config --global user.name "Their Name"` and
   `git config --global user.email "them@example.com"`.
5. Clone (download the repository to this machine):
   - Windows: `gh repo clone owner/name C:/hub`, run as the person, not as administrator
     (forward slashes work in both PowerShell and Git Bash; in Git Bash a backslash path
     gets mangled). Why `C:/hub`: a normal account may create a folder at the top of `C:`
     and then owns it, so the person can edit the hub's files later; Windows' own folders
     (such as the IIS web folder) let only administrators write. A clone made as
     administrator belongs to the Administrators group, and git then refuses to work in
     it from the person's normal window: step 0's own `git status` checkpoint says
     "detected dubious ownership". Do not run the `safe.directory` command git suggests;
     have the person run the `setowner` line from step 7's first Windows item now, in an
     administrator window, which hands the folder back to them.
   - Linux: `sudo mkdir -p /var/www/hub && sudo chown $USER:$USER /var/www/hub` (the person
     runs this line), then `gh repo clone owner/name /var/www/hub`
6. If this session was started in a different folder, ask the person to close Claude Code,
   open it again inside the clone folder (`cd C:/hub` or `cd /var/www/hub`, then
   `claude`), and say: "Continue HANDOFF.md from step 1." On a server without a screen
   (Ubuntu Server), Claude Code runs on the server in an SSH window from the person's PC:
   see the install guide's
   ["A server without a screen"](docs/install-linux.md#a-server-without-a-screen).

You can usually tell the operating system yourself; confirm it in step 1.

**Checkpoint:** in the clone folder, `git status` says "nothing to commit, working tree
clean", and the person can see the repository on github.com under their own account,
marked Private.

## Step 1 — Four questions

Ask these in **one** message:

1. Which operating system is this: Windows or Linux (Ubuntu)?
2. What is the company name, the company website address ("none" is fine), and the city
   the hub runs in? The name goes on every page; the website is where you will look for
   the logo and colours; the city sets the hub's time zone.
3. Is this your own computer for trying things out (a dev box), or a server that other
   people will open from their computers?
4. Which ERP or business system holds your orders, inventory and production (the name on
   its login screen is enough), does it run on a server at the company or is it hosted by
   the vendor, and who looks after it (your IT person, an outside IT company, the
   vendor's partner)? "Don't know" is a fine answer to any part.

Tell them in the same message: "This hub is meant for your internal network (your office
network or this computer), not the public internet."

What the answers decide: the install guide (step 2); the logo and colours (step 5); for a
shared server, a proper name such as `hub.internal`, a firewall opening and HTTPS (install
guide and step 7); and the ERP card to use (step 8). A dev box simply uses
`http://localhost/`, listens only on that computer (the install guide's "Your own
computer as the dev box" section), and can move to a server later without losing anything
(the guide's "Moving to a server later" section). Tell the person that: many people build
on their own machine first and move the hub when others want it.

A shared server running Ubuntu Server has no screen: the person works on it over SSH from
their PC, this session runs on the server, and every "open `http://localhost/`" checkpoint
is done from the PC at the server's address (later at the hub's name). The install guide's
["A server without a screen"](docs/install-linux.md#a-server-without-a-screen) says how.
If this session is running on the PC instead, move it to the server and redo step 0 from
item 2 (install, sign in, clone) on the server before step 2.

When the person wants to show the hub to someone on another computer, switch the dev box
to the install guide's "A server other people use" setup; its first paragraph, the quick
form, is enough. The other person then simply types the dev box's address, for example
`http://192.168.1.50/`. A proper name such as `hub.internal` is optional and only worth
doing when several people will use the hub.

**Then, before step 2,** open [docs/erp-connections.md](docs/erp-connections.md), ask the
two follow-up questions in its section 1 (the database engine, and whether anyone already
pulls data out of the ERP), find the card for their ERP (or the "Unknown or custom system"
card), and give the person two things in one message: the plain-words summary of how the
hub would read from that ERP (direct read-only login, a reporting copy, or the vendor's
web API, and whether that usually costs anything), and the "Questions for IT" list from
section 2 with the card's details filled in, ready to send. Say: "Everything the hub does
with your ERP is read-only. Send this to whoever looks after the system now; the answer
can take days and we do not need it until step 8." If they said "don't know" to the ERP
name, the list's first question (what the system and its database are) is the one that
matters most.

**Checkpoint:** you have repeated the four answers back in one line, the person has said
they are right, and they have the IT questions to send.

## Step 2 — Install the web server, PHP and the database

Follow [docs/install-windows.md](docs/install-windows.md) or
[docs/install-linux.md](docs/install-linux.md), sections 1–6. For a dev box add the
guide's "Your own computer as the dev box" section (listen on this computer only, what to
do if port 80 is busy). Use "A server other people use" only for a shared server; the
guide's "Optional: HTTPS with a self-signed certificate" section belongs to step 7.
Those sections cover Apache (the web server), PHP (the language the hub is written in),
MariaDB (the database), the web folder pointing at the clone, and the `uploads/` folder.

Then run `php bin/doctor.php` in the clone folder (it checks the install and prints one
line per check).

**Checkpoint:** the person opens `http://localhost/` (or the server's name) and sees a card
titled **"Database not reachable"**. That card is good news at this point: Apache and PHP
work, and the database is set up next. In the terminal, `php bin/doctor.php` shows `[ok]`
for the PHP version, the four extensions and `uploads/ writable`; the only `[FAIL]` is
`Database - no connection: …` (with the reason after it). (The table checks appear once it
can connect.) On Windows that reason is `The server requested authentication method
unknown to the client [auth_gssapi_client]` or "Access denied": both are expected here,
because the hub's database user does not exist until step 3. On Linux it is
`Access denied for user 'hub'@'localhost'`.

## Step 3 — Create the database and connect the hub to it

1. Make a long random password for the hub's own database account:
   `php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"`
2. Copy the settings template and fill it in:
   `cp includes/secrets.example.php includes/secrets.php` (works in PowerShell and bash).
   In `includes/secrets.php` set:
   - `APP_NAME` — the company name plus "Hub", or what the person prefers;
   - `APP_TZ` — the zone from step 1: the time-zone name PHP knows for their city, such as
     `America/New_York` or `Europe/London`;
   - `DB_PASS` — the password from line 1; leave `DB_HOST`, `DB_USER` (`hub`) and
     `DB_NAME` (`hub`) as they are;
   - `HUB_BASE` — leave `''` unless the install guide set the hub up in a sub-folder
     (then `'/hub'`).
   On Linux also run the permission lines from the install guide
   ([section 4](docs/install-linux.md#4-folder-permissions)). After any edit of
   `secrets.php`, run the permission lines from section 4 again: some editors save it as a
   new file that the web server cannot read, or that every account can read, and doctor's
   last line then says `[WARN] secrets.php readable by the web server`. If the web server
   cannot read it, every page also says "Database not reachable" while doctor still
   connects.
3. Create the database, its user and the tables. This needs the database's
   administrator ("root") account, so **the person runs it**:
   - Windows: `mysql -u root -p` (it asks for the root password set when installing
     MariaDB). If `mysql` is not found, use its full path:
     `& "C:\Program Files\MariaDB 10.11\bin\mysql.exe" -u root -p` (PowerShell needs the
     `&` to run a program whose path is in quotes).
   - Linux: `sudo mysql`.

   Then they paste this block, with your generated password and the real path to the clone
   filled in by you before you show it:

   ```sql
   CREATE DATABASE hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'hub'@'localhost' IDENTIFIED BY 'PASTE-THE-PASSWORD-FROM-LINE-1';
   CREATE USER 'hub'@'127.0.0.1' IDENTIFIED BY 'PASTE-THE-PASSWORD-FROM-LINE-1';
   GRANT ALL ON hub.* TO 'hub'@'localhost';
   GRANT ALL ON hub.* TO 'hub'@'127.0.0.1';
   USE hub;
   SOURCE C:/hub/sql/schema.sql;
   SOURCE C:/hub/sql/seed.sql;
   ```

   Then they type `exit` and press Enter to leave the database prompt.
   (On Linux the two paths are `/var/www/hub/sql/schema.sql` and `/var/www/hub/sql/seed.sql`.)
   `schema.sql` makes the tables; `seed.sql` adds the Administrators role and the starting
   menu. Both are meant for this fresh database: run them once. If the person prefers
   separate commands, the tables can also be loaded with
   `mysql -u hub -p hub < sql/schema.sql` and then `mysql -u hub -p hub < sql/seed.sql`
   (Git Bash or Linux; PowerShell has no `<`).
4. Run `php bin/doctor.php` again.

If the database refuses the hub, doctor prints the reason after `Database - no connection:`
(for example "Access denied for user 'hub'@'localhost'"), and the browser card shows it
too. Look that reason up in the install guide's troubleshooting table.

**Checkpoint:** `php bin/doctor.php` prints only `[ok]` lines, and `http://localhost/` now
shows the **Sign in** page with the placeholder "Hub" logo.

## Step 4 — The first administrator

The person runs this in their own terminal, in the clone folder, so their password never
passes through the chat:

```
php bin/seed_admin.php
```

It asks for a username, an e-mail address and a password (at least 10 characters; the
typing is visible on screen). It answers `Admin '<name>' ready.` Running it again with the
same username resets that password.

Locked yourself out or removed the last admin? Run `php bin/seed_admin.php` again with the
same username: it restores the Administrators role and reactivates the account.

**Checkpoint:** the person signs in at `http://localhost/` and sees "Welcome to
<APP_NAME>, <name>." The rail on the left shows **Home** and **Administration**
(Users, Roles, Role Permissions, Menus, My Profile). Pressing Ctrl+K and typing "menus"
finds the Menus page.

## Step 5 — Branding (logo, colours, name)

If the person said "none" for the website, skip to 3 and make a text wordmark (item 4 says
where its colour comes from).

1. **Fetch the website.** Download the raw home page with
   `curl -sL -A "Mozilla/5.0" <url> -o <temp folder>/site.html` (a web tool that summarises
   pages hides the tags you need). On Windows type `curl.exe`: in PowerShell 5.1 plain
   `curl` is `Invoke-WebRequest`. Keep downloads in a temporary folder outside the repo.
2. **Find the logo, in this order:**
   1. an `<img>` inside the page's `<header>` (or one whose `src`, `alt` or `class` says
      "logo"), preferring an `.svg`, then a `.png`;
   2. `<link rel="apple-touch-icon" href="…">` (usually a 180×180 PNG);
   3. `<link rel="icon" href="…">`, or `/favicon.ico`;
   4. nothing usable: a text wordmark.

   Turn relative addresses into full ones using the page address, and download the file
   with `curl -sL -o`.
3. **Write two files** (keep these names; the header and the sign-in page load exactly
   these):
   - `img/logo.svg` — the wordmark, about 320×64. It is shown 24 px tall in the top bar
     and 40 px tall on the sign-in page, so other proportions also work. For an SVG logo,
     adapt it. For a PNG, wrap it in an SVG:
     `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 W H" width="W" height="H"><image href="data:image/png;base64,…" width="W" height="H"/></svg>`
     (get the base64 text with `php -r "echo base64_encode(file_get_contents('logo.png'));"`).
     The top bar is light in light mode and dark in dark mode: if the logo is dark text on
     nothing, give it a background shape, as the placeholder does.
   - `img/mark.svg` — a square mark, 64×64, shown 24×24 on the dark rail. Use the logo's
     symbol if it has one; otherwise the company's first letter on the accent colour.
   - A text wordmark looks like the placeholder: a rounded rectangle in the accent colour
     with the company name in white (shrink the font size until a long name fits).
4. **Pick the accent colour.** The kit starts with one placeholder colour, `#0f4c66` (a dark
   blue-green), in `includes/theme.css`, `header.php`, `manifest.json`, the two SVGs and the
   icons. From the site, take its `<meta name="theme-color">`, the main colour of the logo,
   or the colour of its buttons and links. With no website, ask the person for a colour
   they like (a company colour, or a favourite); if they have none, keep `#0f4c66`. It must
   be dark enough for white text on top (contrast at least 4.5:1). Then edit
   `includes/theme.css`, which has a light block and a dark block:
   - light block: `--ds-accent` (the brand colour), `--ds-accent-hover` (a little
     lighter), `--ds-accent-soft` (a very pale tint), and the rail colours
     `--ds-rail-bg` (a very dark shade of the brand colour), `--ds-rail-fg`,
     `--ds-rail-fg-strong`, `--ds-rail-active-bg`, `--ds-rail-active-fg`,
     `--ds-rail-border`, `--ds-rail-group`, and `--ds-rail-mark-bg` (the square behind
     the rail mark: a pale tint of the brand colour);
   - dark block: a lighter `--ds-accent` and `--ds-accent-hover` that read on a dark
     background, a very dark `--ds-accent-soft`, and `--ds-rail-bg`, `--ds-rail-active-bg`,
     `--ds-rail-border`, and `--ds-rail-mark-bg` (a dark tint of the brand colour).
   Leave `--ds-accent-fg` and the fonts (`--ds-font-head`, `--ds-font-sans`,
   `--ds-font-mono`) alone unless asked. For a complete look, also set the colour in the
   three places `header.php` names it: `<meta name="theme-color">`, the Tailwind `primary`
   colour, and `primary-dark` (a darker shade of it, which buttons turn to under the mouse).
5. **Name:** make sure `APP_NAME` in `includes/secrets.php` is right (step 3).
6. **App manifest:** in `manifest.json` set `name` (the app name), `short_name` (12
   characters or fewer), `theme_color` and `background_color` (the accent or rail colour).
7. **App icons:** `php bin/make_icons.php --color=#rrggbb --letter=X` (the accent colour and
   the company's initial). It rewrites `img/icon-192-light.png` and `img/icon-512-light.png`.
   If the person would rather use the real logo symbol and ImageMagick is installed, resize
   a square PNG instead, for example
   `magick apple-touch-icon.png -resize 512x512 img/icon-512-light.png` (and 192x192 for the
   other); see [docs/tools.md](docs/tools.md).
8. **Show it.** Ask the person to press Ctrl+F5 (reload without the cache), look at the
   sign-in page (sign out first), sign in, and switch between light and dark with the
   theme button at the bottom of the rail. Ask: "Happy with this, or do you have a better
   logo file (an SVG, or a large PNG)?" If they hand you a file, redo 3 to 7 with it.

**Checkpoint:** the sign-in page shows their logo; after signing in the rail shows their
mark and name in their colours, in both light and dark mode; and the person has said they
are happy with it. Commit and push (`handoff step 5: branding`).

## Step 6 — The first page

1. Ask which folder their pages should live in (for example `reports`). Copy
   `examples/hello.php` into it, for example `reports/hello.php`. It works unchanged one
   folder deep. For a page at the top level, change every `/../` in it to `/` (four lines:
   the gate, the header, `hub_grid.php` and the footer); for two folders deep, change
   every `/../` to `/../../`.
2. Add its menu row. The person, signed in as the administrator: **Administration ▸ Menus**
   → "Add New Menu Item": Menu Title `Hello`, Parent Menu "-- Top Level Menu --" (or a
   folder; a folder is a row whose Link URL is `#`), Link URL `reports/hello.php` (the
   file's path inside the app, exactly as on disk; no `?` part), then **Add Menu Item**.
   Administrators get the new row automatically. A folder appears in the rail once it has
   at least one page under it, so a new, empty folder is hidden there until then.
3. Grant it. **Administration ▸ Roles**: add a role such as `Staff`. **Administration ▸
   Users**: create a test user with that role. **Administration ▸ Role Permissions**: pick
   `Staff` and tick `Hello` (it saves at once).
4. Open it. Click **Hello** in the rail: the page shows a sortable table of the roles.
   To see the gate work, use **View as…** at the bottom of the rail and pick the test user:
   Hello is in their rail and opens. Click **Stop Impersonating** in the yellow bar, untick
   `Hello` for `Staff` in Role Permissions, and view as them again: Hello has gone from
   their rail, and typing the page's address (`http://localhost/reports/hello.php`) gives
   "Not allowed". Stop impersonating, and tick it again if they should keep it.
5. Ask what data they want to see first and where it lives: another MySQL/MariaDB database,
   SQL Server, an ODBC source, CSV files, or a web service (REST). Then follow
   [docs/building-pages.md](docs/building-pages.md) to make that page from the same
   skeleton. If the answer is "the ERP", that is step 8: finish step 7 first.

**Checkpoint:** the person clicks **Hello** in the rail and sees the table; viewing as the
test user without the grant shows "Not allowed". Commit and push
(`handoff step 6: first page`).

## Step 7 — Before anyone else connects

Go through this list with the person; tick each item off out loud. On a dev box that
listens only on `127.0.0.1`, the HTTPS and `APP_URL` items are not needed yet;
say so, and do the rest. They come back when the hub moves to a server or when it is
opened to other machines.

- [ ] **Database password:** `DB_PASS` in `includes/secrets.php` is the long random one
      from step 3, never `change-me`, and the MariaDB root password is known only to the
      owner. Linux: root has no password; whoever has `sudo` on the machine is the
      database administrator, so keep `sudo` to the owner (and IT).
- [ ] **Windows, shared server only: only the right accounts can change the hub's files.**
      In an administrator PowerShell, check the owner first: `(Get-Acl C:\hub).Owner`.
      If it prints `BUILTIN\Administrators` (the clone was made as administrator), first
      give the folder to the person, in that administrator window:
      `icacls C:\hub /setowner "<COMPUTER\name>" /T /C`, with their account name exactly
      as `whoami` prints it in their normal window (`COMPUTER\name`, or `DOMAIN\name` on
      a company domain). That also stops git refusing to work in the folder ("dubious
      ownership"). Then:
      `$o = (Get-Acl C:\hub).Owner; icacls C:\hub /inheritance:r /grant:r "SYSTEM:(OI)(CI)F" "Administrators:(OI)(CI)F" "${o}:(OI)(CI)M"`
      (this leaves administrators, the system account that runs Apache, and the folder's
      owner: the person who cloned the hub in step 0, even when IT opens the administrator
      window). Why: otherwise any account that signs in to this computer can create files
      under a folder made at the top of `C:`, and Apache runs that code with system
      rights. A dev box does not need this lock (the `setowner` line still fixes git's
      "dubious ownership" there).
- [ ] **`secrets.php` is not readable by everyone.** Linux: the permission lines from
      step 3 ([install guide section 4](docs/install-linux.md#4-folder-permissions));
      afterwards `ls -l includes/secrets.php` starts with `-rw-r-----` and names
      `www-data`, `ls -ld includes` starts with `drwxr-sr-x`, and `php bin/doctor.php`
      prints no `[WARN]`. Windows (shared server): in an administrator PowerShell in the
      clone folder,
      `$o = (Get-Acl C:\hub).Owner; icacls includes\secrets.php /inheritance:r /grant:r "Administrators:F" "SYSTEM:R" "${o}:F"`
      (the same owner as in the item above).
- [ ] **HTTPS if the server is shared**, so passwords do not cross the network in plain
      text: the HTTPS section of
      [docs/install-windows.md](docs/install-windows.md#optional-https-with-a-self-signed-certificate)
      or [docs/install-linux.md](docs/install-linux.md#optional-https-with-a-self-signed-certificate).
      Address-only sharing (the install guide's quick form) is fine for a quick look.
      Before people sign in from other computers as a routine, give the hub a name (the
      install guide's "A server other people use", steps 2–3) and turn on HTTPS, because
      the HTTPS section needs a name. Until then, say this sentence to the person, as
      written: "Right now passwords cross the office network unencrypted; fine for a look,
      not for daily use." Once the HTTPS section's redirect is on, every computer needs
      the name (a DNS record or a hosts line): opening the hub by its address alone stops
      working, and `https://<address>/` fails the certificate's name check.
- [ ] **`APP_URL`** in `includes/secrets.php` (for example `'https://hub.internal'`) when
      the hub sits behind a proxy, or when password-reset and welcome e-mails must carry a
      fixed address. It also stops a forged address from steering reset links elsewhere.
      Linux: after any edit of `secrets.php`, run the permission lines from the install
      guide's section 4 again: some editors save it as a new file that the web server
      cannot read, or that every account can read, and doctor's last line then says
      `[WARN] secrets.php readable by the web server`. If the web server cannot read it,
      every page also says "Database not reachable" while doctor still connects.
- [ ] **No test files left:** delete any `phpinfo()` page or scratch script made while
      installing. `git status` lists files that are new.
- [ ] **Error details off on a shared server.** Ubuntu: already off; check with
      `grep ^display_errors /etc/php/8.3/apache2/php.ini`, which prints
      `display_errors = Off`. If it says `On`, the person runs
      `sudo sed -i 's/^display_errors = On/display_errors = Off/' /etc/php/8.3/apache2/php.ini && sudo systemctl restart apache2`.
      Windows: in `php.ini` set `display_errors = Off` and `display_startup_errors = Off`,
      then restart Apache.
- [ ] **Private folders are hidden:** `http://<server>/.git/config`, `http://<server>/tests/`
      and `http://<server>/vendor/` all answer 404 (the install guide's `RedirectMatch` line
      and the kit's `.htaccess`, which needs `AllowOverride All` and mod_rewrite). With
      the HTTPS redirect on, plain `http://` answers with a redirect instead, so check
      them on `https://hub.internal/` (for example `https://hub.internal/.git/config`).
- [ ] **E-mail (optional):** password-reset and welcome e-mails stay off until the `SMTP`
      block in `includes/secrets.php` is filled in. Without it, the Users page shows a new
      user's temporary password (or a reset one) on screen for the administrator to pass on.
      Linux: after any edit of `secrets.php`, run the permission lines from the install
      guide's section 4 again: some editors save it as a new file that the web server
      cannot read, or that every account can read, and doctor's last line then says
      `[WARN] secrets.php readable by the web server`. If the web server cannot read it,
      every page also says "Database not reachable" while doctor still connects.
- [ ] **Backups:** GitHub keeps the code, not the data. Back up the database on a
      schedule, for example `mysqldump -u hub -p --result-file=<backup folder>/hub.sql hub`
      (works on both systems; in PowerShell a `>` would garble the file), to a place outside
      the repo folder and off this machine. To restore: `mysql -u hub -p hub`, then
      `SOURCE <backup folder>/hub.sql;`.
- [ ] **Know the limits:** there is no login rate limiting or lockout, so anyone who can
      reach the sign-in page can keep guessing passwords. Long passwords (at least 10
      characters is enforced) and keeping the hub off the internet are the defence.

Then say this sentence to the person, as written: "This shell is for your internal
network. Do not expose it to the internet without a separate hardening pass."

**Checkpoint:** every box is ticked and the person agrees; `/.git/config`, `/tests/` and
`/vendor/` on the server give "Not Found"; for a shared server, another computer on the
network opens the hub at its name (with a padlock if HTTPS is on). Commit and push if
anything changed (`handoff step 7: checklist`).

## From here on — menus, people, and asking for pages

Once sign-in works, this is how the hub grows for the rest of its life. Follow it for every
request after step 7.

**Menus.** Make one top-level folder per area of the business (for example Sales,
Production, Shipping, Admin) and put the pages under them. **Administration ▸ Menus** adds
rows and reorders them (drag a row by its handle). A row's Link URL is the file's path
inside the app, such as `sales/open-orders.php`. A folder is a row whose Link URL is `#`;
it appears in the rail once it has at least one page under it. Never type a menu id by
hand: the page picks the next free one. The icon field is optional. Menu rows live in the
database, not in git, so `git status` may show nothing to commit; the step 7 backup keeps
them. Commit and push.

**People and roles.** Make one role per job (for example Office, Floor, Managers), not one
per person. **Administration ▸ Roles** makes the role. **Administration ▸ Users** makes the
person: pick their role in **Initial Role** on that form, because it starts at "-- No role
--" and a person with no role sees an empty rail (later, the "Manage roles" icon in their
row changes it). Until e-mail is set up, the screen shows a temporary password to pass on,
and they are asked to change it at their first sign-in. **Administration ▸ Role
Permissions** ticks the pages each role may open; Administrators see everything. To check
what someone will see, use **View as…** at the bottom of the rail. When someone leaves,
deactivate the user with the circle-with-a-slash icon in their row (its tooltip says
"Deactivate user"). Nothing is deleted, so their history stays, and **Restore** on the
Deactivated tab brings them back. Users and roles live in the database too. Commit and
push.

**Asking for a page or dashboard.** This is the loop the person repeats: they say what
they want to see and where the data lives, for example "a page that shows yesterday's
shipments from our MySQL sales database" or "a dashboard with open orders by customer".
They can use these ready-made requests, filling in the parts in angle brackets:

> Read docs/building-pages.md, then build a page at `<folder/file.php>` that shows
> `<what>` from `<where the data lives>` in a hub_grid, starting from the page skeleton.
> Then walk me through adding its menu row under `<menu folder>` and granting it to
> `<role>`.

> Read docs/building-pages.md, then build a dashboard page at `<folder/file.php>` with
> `<three or four things>` from `<where the data lives>`, each as its own hub_grid table,
> starting from the page skeleton. Then walk me through adding its menu row under
> `<menu folder>` and granting it to `<role>`.

Make the first page they ask for small (one table, one source), so it works the same day;
every later page follows the same five steps. For each request, in this order:

1. Confirm the data source and name the table or query you will read. Reads only; for the
   ERP, that is step 8 and [docs/erp-connections.md](docs/erp-connections.md).
2. Build the page from the skeleton in [docs/building-pages.md](docs/building-pages.md):
   a `hub_grid()` table for a list; for a dashboard, several `hub_grid()` tables on one
   page, each with its own small query.
3. Add its menu row under the right folder and tick it for the right role (walk the person
   through **Administration ▸ Menus** and **Role Permissions**, as in step 6).
4. Show it and ask "Is this what you wanted?"; adjust until it is.
5. Commit and push.

## Step 8 — The first ERP pages (read-only)

Start this when IT has answered the questions from step 1. Until then the person can
build pages on their own data (step 6) and the hub is complete without this step.

1. Reread the ERP's card in [docs/erp-connections.md](docs/erp-connections.md) and match
   it to IT's answers: which path (direct read-only login, reporting copy, web API), the
   server or address, the port, and the account. The password or API key is typed by the
   person into `includes/secrets.php` (for example `ERP_HOST`, `ERP_DB`, `ERP_USER`,
   `ERP_PASS`), never into the chat.
2. Install the driver the card names (`pdo_sqlsrv` + ODBC Driver 18, `pdo_odbc` and a
   System DSN, `pdo_pgsql`, or nothing for MySQL and REST) following the matching section
   of [docs/building-pages.md](docs/building-pages.md#connecting-your-own-data). Ask the
   person to have IT open the one port from the hub machine if the connection is refused.
3. Write `includes/erp.php`: it reads the secrets, opens the connection once, and returns
   `$erp`. Prove it with a throwaway script that lists the tables (or the API's metadata)
   and prints five rows of the order table; delete the script afterwards. On Linux, then
   run the three permission lines from the install guide's
   [section 4](docs/install-linux.md#4-folder-permissions) again: `erp.php` is a new file
   in `includes/`, and item 1 edited `secrets.php`.
4. Check three rows against a screen in the ERP with the person before trusting a table
   name: the card's names are starting points, and every site has customisations.
5. Build the four pages in section 5 of the ERP guide, one at a time, each with its menu
   row and grant, in this order: open sales orders, production schedule, shipments, sales
   by month (the last one from a hub table that a scheduled script refreshes nightly).
   Every query is `SELECT` only, filtered and limited; the hub never writes to the ERP.

**Checkpoint:** the person opens **Open Orders** in the rail and the numbers match what
the ERP shows for the same order; `grep -ri "insert\|update\|delete" includes/erp.php`
finds nothing; `php bin/doctor.php` prints no `[WARN]`. Commit and push
(`handoff step 8: ERP read-only`).

---

## After the handoff

- Menus, people, and asking for new pages or dashboards:
  [From here on](#from-here-on--menus-people-and-asking-for-pages), above.
- New pages: [docs/building-pages.md](docs/building-pages.md).
- Reading from the ERP, and what to ask IT: [docs/erp-connections.md](docs/erp-connections.md).
- PDF, OCR, image and Office-file tools: [docs/tools.md](docs/tools.md).
- Git for the person: [docs/git-basics.md](docs/git-basics.md).
- Why the kit is built the way it is: [docs/design-notes.md](docs/design-notes.md).
- When something breaks: the page usually says why ("Database not reachable", "Not
  allowed", "This page has expired. Reload the page and try again."). `php bin/doctor.php`
  checks the install; the Apache error log (`C:\Apache24\logs\error_log`, no dot, or
  `/var/log/apache2/hub-error.log`) shows PHP errors behind a blank page.
