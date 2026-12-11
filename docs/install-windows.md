# Installing on Windows

This guide sets up the three programs the hub needs on Windows 10 or 11 (a desktop or a
small Windows Server works the same way):

| Program | What it does | Where it goes |
|---|---|---|
| Apache 2.4 (Apache Lounge build) | the web server: answers the browser | `C:\Apache24` |
| PHP 8.4, Thread Safe, x64 | runs the hub's pages | `C:\php` |
| MariaDB 10.11 (or MySQL 8) | the database: users, roles, menus and your data | installed by its MSI |

The hub itself is the clone from step 0 of `HANDOFF.md`, in `C:\hub`. It sits at the top
of `C:` because a normal account may create a folder there and then owns it, so the person
can edit the hub's files without an administrator; Windows' own folders (such as the IIS
web folder) let only administrators write.

**For the Claude session:** pick the current 2.4.x, 8.4.x and 10.11.x from the download
pages below rather than a version from memory; direct file links change with every
release. Lines that need an administrator are marked **(admin)**: run them in
"PowerShell → Run as administrator", or hand them to the person.

## 1. Microsoft Visual C++ runtime

Apache and PHP need Microsoft's Visual C++ runtime library. The current Apache Lounge
build is "VS18" (Visual Studio 2026, runtime 14.5x); PHP 8.4's Apache module is built with
VS17 and loads in it without trouble. Install the **latest** x64 runtime even if an older
14.x one is already on the machine: the VS18 Apache needs the newest (one test machine had
14.36, and Apache needed 14.52). **(admin)**

```powershell
winget install --id Microsoft.VCRedist.2015+.x64 -e --accept-source-agreements --accept-package-agreements
```

From a shell that is not elevated, winget pops up a Windows permission (UAC) dialog: tell
the person to click **Yes**.

If winget is missing or fails (for example `0x8a15000f`), or says the runtime is already
installed, use Microsoft's installer directly; it also brings an older runtime up to the
newest. Download <https://aka.ms/vc14/vc_redist.x64.exe> (the link the Apache Lounge
download page gives) and, in the folder it was saved to, run **(admin)**

```powershell
.\vc_redist.x64.exe /install /quiet /norestart
```

PowerShell returns before the installer finishes: give it about a minute.

## 2. PHP

1. Download the newest **PHP 8.4**, x64 Thread Safe, named like
   `php-8.4.x-Win32-vs17-x64.zip`. Take the one **without** `nts` in its name: only the
   Thread Safe build contains the Apache module `php8apache2_4.dll`.
   The download page (<https://windows.php.net/download/>) lists only the newest PHP
   branch when a script reads it, so use the file list for every branch instead:
   <https://downloads.php.net/~windows/releases/releases.json>. Under the key `"8.4"`, then
   `"ts-vs17-x64"`, `zip.path` is the file name and `zip.sha256` its checksum; the file is
   at `https://downloads.php.net/~windows/releases/<path>`. Run these four lines in one go
   (the variable `$z` does not survive between separate commands); the last one must
   print `True`:

   ```powershell
   curl.exe -sSL -o $env:TEMP\php-releases.json https://downloads.php.net/~windows/releases/releases.json
   $z = (Get-Content $env:TEMP\php-releases.json -Raw | ConvertFrom-Json).'8.4'.'ts-vs17-x64'.zip
   curl.exe -sSL -o "$env:TEMP\$($z.path)" "https://downloads.php.net/~windows/releases/$($z.path)"
   (Get-FileHash "$env:TEMP\$($z.path)" -Algorithm SHA256).Hash -eq $z.sha256
   ```

   If your script cannot download it, ask the person to open
   <https://windows.php.net/download/>, pick 8.4 in the version list, download the x64
   Thread Safe zip in their browser, and tell you where it was saved.
2. Extract it so that `C:\php\php.exe` and `C:\php\php8apache2_4.dll` exist
   (PowerShell: `Expand-Archive <zip> -DestinationPath C:\php`).
3. Copy `C:\php\php.ini-development` to `C:\php\php.ini` and edit `php.ini`:
   - `extension_dir = "C:/php/ext"` (remove the leading `;`). Use the full path: a short
     `"ext"` is looked up from Apache's folder, not PHP's, and the extensions silently fail
     to load in the web server.
   - remove the leading `;` from these lines: `extension=curl`, `extension=fileinfo`,
     `extension=gd`, `extension=mbstring`, `extension=mysqli`, `extension=openssl`;
   - `date.timezone = America/New_York` (use the company's time zone; the hub itself also
     reads `APP_TZ` from `includes/secrets.php`).
4. Add `C:\php` to the system PATH, so the `php` command works in any terminal and Apache
   finds PHP's DLL files. **(admin)**

   ```powershell
   $p = [Environment]::GetEnvironmentVariable('Path', 'Machine')
   [Environment]::SetEnvironmentVariable('Path', "$p;C:\php", 'Machine')
   ```

   A terminal (and Claude Code itself) keeps the old PATH until it is restarted: until
   then, call `C:\php\php.exe` by its full path. Check with `C:\php\php.exe -m`: the list
   must include `curl`, `gd`, `mbstring`, `mysqli` and `openssl`.

## 3. MariaDB (or MySQL)

1. Download the newest **MariaDB Server 10.11** (a long-term release) for Windows x64, the
   MSI package, named like `mariadb-10.11.x-winx64.msi`. The download page
   (<https://mariadb.org/download/>) is built by JavaScript, so a script finds no file
   there. The file list is <https://downloads.mariadb.org/rest-api/mariadb/10.11/latest/>:
   each file has a `file_name`, a `file_download_url` and, under `checksum`, a
   `sha256sum`. Run these four lines in one go; the last one must print `True`:

   ```powershell
   curl.exe -sSL -o $env:TEMP\mariadb-files.json https://downloads.mariadb.org/rest-api/mariadb/10.11/latest/
   $m = (Get-Content $env:TEMP\mariadb-files.json -Raw | ConvertFrom-Json).releases.PSObject.Properties.Value.files | Where-Object { $_.file_name -like '*-winx64.msi' }
   curl.exe -sSL -o "$env:TEMP\$($m.file_name)" $m.file_download_url
   (Get-FileHash "$env:TEMP\$($m.file_name)" -Algorithm SHA256).Hash -eq $m.checksum.sha256sum
   ```

   If your script cannot download it, ask the person to open
   <https://mariadb.org/download/>, choose MariaDB Server 10.11.x, Windows, x86_64, MSI,
   download it in their browser, and tell you where it was saved.
2. Install it. The usual way: start the installer (`Start-Process <msi>`); it opens
   windows that **the person clicks through**, so tell them what to choose:
   - set a **root password** (the database administrator's password). The person types it
     and keeps it, so it never passes through this chat; it is needed once in step 3 of
     `HANDOFF.md`;
   - leave "Enable access from remote machines for 'root' user" **unticked**;
   - tick "Use UTF8 as default server's character set";
   - keep the service name `MariaDB` and port `3306`;
   - keep **HeidiSQL** ticked: it is a window for looking at the database's tables.

   **If the person prefers a one-line install instead of clicking through,** give them this
   line to paste in an administrator PowerShell, with their own password in place of
   `<root-password>` (you fill in the MSI's full path in place of `<msi>`):

   ```powershell
   msiexec /i "<msi>" /qn SERVICENAME=MariaDB PASSWORD=<root-password> ADDLOCAL=ALL UTF8=1
   ```

   They type the password into the line themselves, so it never passes through this chat.
   It should be at least 12 letters and digits, and nothing else, because PowerShell reads
   `$`, quotes, `;` and spaces in this line as part of the command. The line makes the same
   choices as the list above (no remote root, UTF8, service `MariaDB` on port 3306,
   HeidiSQL). PowerShell returns at once; the install is done when `Get-Service MariaDB`
   says `Running` (about a minute; if no such service appears, check that the line ran as
   administrator and that the path is right).
3. **Keep the database on this computer.** The installer lets MariaDB answer on every
   network (and adds a firewall rule for it), but only the hub, on this same computer,
   talks to it, so one line in its settings file closes it to everything else. This block
   adds `bind-address=127.0.0.1` under `[mysqld]` in
   `C:\Program Files\MariaDB 10.11\data\my.ini` (the folder is named after the version)
   and restarts MariaDB. **(admin)** Paste it in one go; pasting it twice does no harm:

   ```powershell
   $f = 'C:\Program Files\MariaDB 10.11\data\my.ini'
   (Get-Content $f) -notmatch '^bind-address' -replace '^\[mysqld\]$', "[mysqld]`r`nbind-address=127.0.0.1" | Set-Content $f
   Restart-Service MariaDB
   ```

   Check: `Get-NetTCPConnection -LocalPort 3306 -State Listen` shows only `127.0.0.1`
   under `LocalAddress` (before the change it showed `0.0.0.0` and `::`).
4. Add the MariaDB `bin` folder to the system PATH so the `mysql` command works. **(admin)**
   The folder is named after the version, for example `C:\Program Files\MariaDB 10.11\bin`:

   ```powershell
   $p = [Environment]::GetEnvironmentVariable('Path', 'Machine')
   [Environment]::SetEnvironmentVariable('Path', "$p;C:\Program Files\MariaDB 10.11\bin", 'Machine')
   ```

   Until a terminal is restarted, call it by its full path:
   `& "C:\Program Files\MariaDB 10.11\bin\mysql.exe" -u root -p` (PowerShell needs the `&`
   to run a program whose path is in quotes).

**MySQL instead:** <https://dev.mysql.com/downloads/> → MySQL Community Server (8.4 LTS) →
the Windows MSI installer. Set a root password the same way; MySQL Workbench is its table
viewer. Everything in the hub works the same on MySQL 8.

## 4. Apache

1. Download the current Win64 zip from <https://www.apachelounge.com/download/>, named
   like `httpd-2.4.x-<build date>-Win64-VS18.zip` (VS18 or whatever the page currently
   offers; take the newest). The page's links leave out the site's address, so the lines
   below put it in front; next to each zip sits a `.zip.txt` with its checksums. Run these
   four lines in one go; the last one must print `True`:

   ```powershell
   $a = [regex]::Match((curl.exe -sSL https://www.apachelounge.com/download/) -join "`n", 'href="(/download/[^"]+/httpd-[^"]+-Win64-VS\d+\.zip)"').Groups[1].Value
   $zip = "$env:USERPROFILE\Downloads\$(Split-Path $a -Leaf)"
   curl.exe -sSL -o $zip "https://www.apachelounge.com$a"
   ((curl.exe -sSL "https://www.apachelounge.com$a.txt") -join "`n") -match (Get-FileHash $zip -Algorithm SHA256).Hash
   ```

   If your script cannot download it, ask the person to download the Win64 zip in their
   browser and tell you where it was saved.

   Then extract it so that `C:\Apache24\bin\httpd.exe` exists. The zip is in the
   Downloads folder (`<zip>` below is its full path, for example
   `$env:USERPROFILE\Downloads\httpd-2.4.x-<build date>-Win64-VS18.zip`). It holds an
   `Apache24` folder plus a few loose files, and a normal account may not write loose
   files into `C:\`, so extract to a temporary folder and move the folder:

   ```powershell
   Expand-Archive <zip> -DestinationPath $env:TEMP\apache
   Move-Item $env:TEMP\apache\Apache24 C:\Apache24
   ```
2. Edit `C:\Apache24\conf\httpd.conf` (a text file; any editor):
   - Find `#ServerName www.example.com:80` and change it to `ServerName localhost:80`.
   - Dev box (your own computer): also change `Listen 80` to `Listen 127.0.0.1:80` now
     (see [Your own computer as the dev box](#your-own-computer-as-the-dev-box)).
   - Find `LoadModule rewrite_module modules/mod_rewrite.so` and remove the leading `# `
     (the hash and the space after it, if any) in front of it.
   - Point the web folder at the clone. Change `DocumentRoot "${SRVROOT}/htdocs"` and the
     `<Directory "${SRVROOT}/htdocs">` block that follows it to:

     ```apache
     DocumentRoot "C:/hub"
     <Directory "C:/hub">
         Options FollowSymLinks
         AllowOverride All
         Require all granted
     </Directory>
     ```

     (`Options` without `Indexes` stops Apache listing a folder's files. `AllowOverride All`
     is what makes the kit's `.htaccess` file work: with mod_rewrite, switched on just above,
     it answers 404 for folders that are not web pages, such as `tests/`, `vendor/`, `sql/`
     and the git folder. Those rules are Apache-only: under nginx or IIS they do nothing, and
     the same folders need hiding in that server's own settings; for nginx, see the
     snippet in [install-linux.md](install-linux.md#nginx-instead-of-apache).)
   - Change `DirectoryIndex index.html` to `DirectoryIndex index.php index.html`.
   - Add these lines at the end of the file:

     ```apache
     # PHP
     LoadModule php_module "C:/php/php8apache2_4.dll"
     PHPIniDir "C:/php"
     AddHandler application/x-httpd-php .php

     # Never serve the git history
     RedirectMatch 404 "/\.git(/|$)"
     ```
3. Check the file: `C:\Apache24\bin\httpd.exe -t` must print `Syntax OK`.
4. Install and start Apache as a Windows service (it then starts with Windows). **(admin)**

   ```powershell
   C:\Apache24\bin\httpd.exe -k install
   Start-Service Apache2.4
   ```

   The service is named `Apache2.4`. After any later change to `httpd.conf` or `php.ini`:
   `Restart-Service Apache2.4` **(admin)**.
5. **Restart Windows once now.** A running service only sees PATH changes after a restart,
   and Apache needs `C:\php` on its PATH to load PHP's extensions. Before the restart,
   tell the person how to come back: open a terminal, `cd C:/hub`, run `claude`, and
   say "Continue HANDOFF.md step 2: after the Windows restart, uploads folder and check".

## 5. The uploads folder

The hub expects a writable `uploads/` folder in the clone (it is in `.gitignore`, so the
clone does not have one yet):

```powershell
mkdir C:/hub/uploads
```

## 6. Check

- Browser: `http://localhost/` shows a card titled **"Database not reachable"**. That is
  the expected result before step 3 of `HANDOFF.md`: Apache and PHP work.
- Terminal, in `C:\hub`: `php bin/doctor.php` shows `[ok]` for everything except
  `Database - no connection: …` (the reason follows).
- Private folders: `http://localhost/.git/config`, `http://localhost/tests/` and
  `http://localhost/vendor/` each answer 404 (Not Found). If one shows anything else,
  `AllowOverride All`, the `rewrite_module` line or the `RedirectMatch` line (section 4) is
  missing. Step 7 of `HANDOFF.md` checks this again.

## Your own computer as the dev box

The person's everyday Windows 10 or 11 desktop or laptop is a fine place to build the hub.
Windows Home works; a Windows Server is not needed. The three programs take about 2 GB of
disk and little memory, and Apache and MariaDB run as services that start with Windows, so
the hub is simply there after a restart or waking from sleep.

Do these three things differently from a shared server:

1. **Listen only on this computer.** In `C:\Apache24\conf\httpd.conf` change `Listen 80`
   to `Listen 127.0.0.1:80` (section 4.2 already says to); if Apache is already running,
   `Restart-Service Apache2.4` **(admin)**. Nothing else on the office or home Wi-Fi can
   then reach the hub, no firewall rule is needed (the database step above already keeps
   MariaDB on this computer only), and the "A server other people use" section does not
   apply. Undo this when the hub moves to a server (next section), or when the person
   wants to show it on another computer (the quick form at the start of "A server other
   people use").
2. **If port 80 is taken** ("Address already in use"), do not fight the other program: use
   `Listen 127.0.0.1:8080` and open `http://localhost:8080/` instead. Nothing in the hub
   cares about the port; only the address the person types changes. To see what is
   listening on port 80:
   `Get-NetTCPConnection -LocalPort 80 -State Listen -ErrorAction SilentlyContinue | Select OwningProcess`
   prints nothing when the port is free; otherwise `Get-Process -Id <pid>`, with the number
   it printed, names the program (`httpd` is this hub's own Apache).
3. **Installing needs administrator rights on the machine.** On a company-managed laptop
   the person may not have them (the UAC dialog asks for a different account). Then ask
   IT to run the four installs, or use a personal computer or a virtual machine; the hub's
   own steps (3 onward) do not need an administrator.

One more thing for the ERP step: a laptop's network address changes, so when IT opens the
ERP database to "the hub machine", ask them to open it to the person's login or to a
reserved address, and to allow the connection over the company VPN if the laptop leaves
the building.

## Moving to a server later

The dev box is where pages are built; when other people need the hub, it moves to a
server on the network. Nothing is lost:

1. Clone the repository on the server (step 0 of `HANDOFF.md`) and install the stack
   there (sections 1 to 6 above, then "A server other people use"). On the server leave
   `Listen 80` as it is.
2. Copy `includes/secrets.php` across by hand (a USB stick or a shared folder; it holds
   passwords and is never in git) and set `APP_URL` in it to the server's name.
3. Copy the database: on the dev box `mysqldump -u hub -p --result-file=hub.sql hub`; on the
   server, after step 3 of `HANDOFF.md` has created the empty `hub` database, `mysql -u hub -p hub`
   then `SOURCE C:/path/to/hub.sql;`. Copy the `uploads/` folder the same way.
4. Run `php bin/doctor.php` on the server and go through step 7 of `HANDOFF.md` there,
   including its line that locks `C:\hub` so only administrators, the system account that
   runs Apache, and the folder's owner (the account that cloned it, not whoever opens the
   administrator window) can change files.

From then on the dev box keeps its own copy: build and test there, commit and push, and on
the server `git pull` (see [git-basics.md](git-basics.md#a-second-computer)).

## The hub in a sub-folder instead

If Apache on this machine already serves another site, leave `DocumentRoot` alone and add
an alias instead:

```apache
Alias /hub "C:/hub"
<Directory "C:/hub">
    Options FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

Then set `'HUB_BASE' => '/hub'` in `includes/secrets.php`. The address becomes
`http://localhost/hub/`, and every link the hub builds starts with `/hub`.

## A server other people use

**The quick form: the address only.** To let another computer open the hub (for example,
to show it to a colleague), three things are enough: on a dev box change
`Listen 127.0.0.1:80` back to `Listen 80` in `C:\Apache24\conf\httpd.conf`, add the
firewall rule from item 4 below, and `Restart-Service Apache2.4` **(admin)**. The other
person then opens `http://<address>/` with the address (the `ipconfig` line, item 1
below), for example `http://192.168.1.50/` (a laptop's address can change from day to
day; run `ipconfig` again if it stops answering). Items 2 and 3, a name and the DNS
record or hosts-file lines behind it, are for when several people will use the hub.
Passwords then cross the network unencrypted: fine for a look, not for daily use (step 7
of `HANDOFF.md` says when to add a name and HTTPS).

The full setup gives the hub a name people can remember, and lets them in through the
firewall:

1. Find the server's address: `ipconfig` (the IPv4 address, for example `192.168.1.50`).
2. Pick a name, for example `hub.internal` (`.internal` is reserved for private networks;
   avoid `.local`, which clashes with other software), and set `ServerName hub.internal:80`
   in `httpd.conf`.
3. Make the name point at the server:
   - with a company DNS server (often on the domain controller): DNS Manager
     (`dnsmgmt.msc`) → Forward Lookup Zones → your zone → New Host (A) → name `hub`, the
     server's address;
   - without one: on **each** computer that will use the hub, open Notepad as
     administrator, open `C:\Windows\System32\drivers\etc\hosts`, and add a line
     `192.168.1.50   hub.internal`.
4. Open the firewall for the company network only. **(admin)**

   ```powershell
   New-NetFirewallRule -DisplayName "Hub HTTP" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow -Profile Domain,Private
   ```

   If another computer times out, run `Get-NetConnectionProfile` on the hub machine: a
   network whose `NetworkCategory` is `Public` is blocked by this rule. If it really is the
   office or home network, make it Private with
   `Set-NetConnectionProfile -InterfaceIndex <n> -NetworkCategory Private` **(admin)**,
   using the `InterfaceIndex` it showed. Do that only on a trusted network, never on a
   café or hotel Wi-Fi.

5. `Restart-Service Apache2.4` **(admin)**, then open `http://hub.internal/` from another
   computer.

## Optional: HTTPS with a self-signed certificate

HTTPS encrypts the traffic between the browsers and the server, so passwords do not cross
the network in plain text. On a shared server, do it. You need the name from the section
above (here `hub.internal`).

1. **Make the certificate** (a key file and a certificate file, valid for about two
   years):

   ```powershell
   mkdir C:\Apache24\conf\ssl
   C:\Apache24\bin\openssl.exe req -x509 -nodes -days 825 -newkey rsa:2048 -keyout C:\Apache24\conf\ssl\hub.key -out C:\Apache24\conf\ssl\hub.crt -subj "/CN=hub.internal" -addext "subjectAltName=DNS:hub.internal" -addext "extendedKeyUsage=serverAuth" -addext "basicConstraints=critical,CA:FALSE"
   ```

   Browsers ignore the plain name (`CN`) and check `subjectAltName`, so keep that part.
   `CA:FALSE` marks it as a site certificate: without it OpenSSL makes a certificate
   authority (CA) certificate, which Apache warns about at every start and Firefox refuses
   to accept for a site.
   If `openssl.exe` says it cannot find a configuration file, first run
   `$env:OPENSSL_CONF = 'C:\Apache24\conf\openssl.cnf'`. Running it in Git Bash instead?
   Put `MSYS_NO_PATHCONV=1` in front of the command, or Git Bash rewrites `/CN=…` into a
   file path.
2. **Switch on SSL in `httpd.conf`:** remove the leading `# ` (the hash and the space after
   it, if any) in front of these three lines:

   ```apache
   LoadModule socache_shmcb_module modules/mod_socache_shmcb.so
   LoadModule ssl_module modules/mod_ssl.so
   Include conf/extra/httpd-ssl.conf
   ```

3. **Edit `C:\Apache24\conf\extra\httpd-ssl.conf`.** It already says `Listen 443` (do not
   add a second one) and has a `<VirtualHost _default_:443>` block. Inside that block set:

   ```apache
   DocumentRoot "C:/hub"
   ServerName hub.internal:443
   SSLCertificateFile "${SRVROOT}/conf/ssl/hub.crt"
   SSLCertificateKeyFile "${SRVROOT}/conf/ssl/hub.key"
   ```

   The `<Directory "C:/hub">` block in `httpd.conf` already covers this site.
4. **Send plain-HTTP visitors to HTTPS** (optional): add to the end of `httpd.conf`

   ```apache
   <VirtualHost *:80>
       ServerName hub.internal
       Redirect permanent / https://hub.internal/
   </VirtualHost>
   ```

   Once this block exists, `http://localhost/` on the server redirects too, so the server
   itself needs the `hub.internal` hosts line as well.
5. **Check and restart:** `C:\Apache24\bin\httpd.exe -t`, then `Restart-Service Apache2.4`
   **(admin)**.
6. **Open port 443** **(admin)**:

   ```powershell
   New-NetFirewallRule -DisplayName "Hub HTTPS" -Direction Inbound -Protocol TCP -LocalPort 443 -Action Allow -Profile Domain,Private
   ```

7. **Trust the certificate on each computer**, or every browser shows a warning. Copy
   `hub.crt` to the computer, double-click it → Install Certificate → Local Machine →
   "Place all certificates in the following store" → Trusted Root Certification
   Authorities → Finish. In a Windows domain, Group Policy can do this for every computer:
   Computer Configuration → Policies → Windows Settings → Security Settings → Public Key
   Policies → Trusted Root Certification Authorities → Import.
8. Set `'APP_URL' => 'https://hub.internal'` in `includes/secrets.php`, so e-mailed links
   use the HTTPS address.

Renew the certificate (repeat 1, 5 and 7) before it expires in about two years.

## If a page calls an HTTPS web service

PHP for Windows ships without the list of trusted certificate authorities, so `curl` calls
to `https://` addresses fail with "unable to get local issuer certificate". Download
<https://curl.se/ca/cacert.pem> to `C:\php\extras\ssl\cacert.pem` and set both of these in
`php.ini`, then restart Apache:

```ini
curl.cainfo = "C:/php/extras/ssl/cacert.pem"
openssl.cafile = "C:/php/extras/ssl/cacert.pem"
```

## Troubleshooting

| What you see | What to do |
|---|---|
| Apache will not start | `C:\Apache24\bin\httpd.exe -t` names the bad line; `C:\Apache24\logs\error_log` (no dot) says more. |
| "Address already in use" / port 80 busy | Another program has port 80. `(Get-NetTCPConnection -LocalPort 80 -State Listen -ErrorAction SilentlyContinue).OwningProcess` shows its process id and `Get-Process -Id <pid>` names it; stop it (often IIS: the "World Wide Web Publishing Service"), or use port 8080 as in "Your own computer as the dev box". |
| Another computer cannot open the hub (it times out) | On the hub machine run `Get-NetConnectionProfile`: a network shown as `Public` is blocked by the "Hub HTTP" firewall rule. If it really is the office or home network, make it Private with `Set-NetConnectionProfile -InterfaceIndex <n> -NetworkCategory Private` **(admin)**, using the `InterfaceIndex` it showed; only on a trusted network. |
| The browser downloads `index.php` or shows PHP code | The three PHP lines at the end of `httpd.conf` are missing or wrong; restart Apache after fixing. |
| doctor or the card says an extension is missing | `extension_dir` is not the full path, the `extension=` line still starts with `;`, or Apache was not restarted. Compare `php -m` with the web page. |
| "The specified module could not be found" for PHP | The Visual C++ runtime (section 1) is missing, or `C:\php` is not on the PATH yet (restart Windows). |
| "Access denied for user 'hub'@'127.0.0.1'" | Set `'DB_HOST' => 'localhost'` in `includes/secrets.php`, or create the same user for that address: `CREATE USER 'hub'@'127.0.0.1' IDENTIFIED BY '…'; GRANT ALL ON hub.* TO 'hub'@'127.0.0.1';` |
| "The server requested authentication method unknown to the client [auth_gssapi_client]" | The database user in `includes/secrets.php` does not exist (yet): MariaDB on Windows answers an unknown user this way instead of "Access denied". Before step 3 of `HANDOFF.md` this is expected. After step 3, check `DB_USER` and that the `CREATE USER` lines ran. |
| Downloaded files are blocked | Right-click the zip → Properties → Unblock, before extracting. |
| A card titled "Base path mismatch" | `HUB_BASE` in `includes/secrets.php` is not the folder the hub is served from: `''` for the web root, `'/hub'` for the sub-folder setup. |

## Windows already has a `convert.exe`

Windows ships its own `convert.exe` (a disk tool that converts FAT drives to NTFS) in
`C:\Windows\System32`. ImageMagick 7 must therefore be called as `magick`, never as
`convert`, on Windows. See [tools.md](tools.md).
