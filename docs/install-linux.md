# Installing on Linux (Ubuntu 24.04)

This guide sets up Apache (the web server), PHP 8.3 (runs the hub's pages) and MariaDB
(the database) on Ubuntu 24.04 LTS, desktop or server. Other recent Debian-family systems
work the same way with their own PHP version number.

The hub itself is the clone from step 0 of `HANDOFF.md`, in `/var/www/hub`.

**For the Claude session:** lines starting with `sudo` ask for the person's password, so
the person runs them (your shell cannot answer the prompt). Group them so they paste once.
A block that writes a file (`sudo tee … <<'EOF'`) is pasted whole, down to its last line,
`EOF`, which must stay at the start of its line.

## A server without a screen

Ubuntu Server has no desktop and no browser, so the person works on it from their own PC:

1. **Connect from the PC.** In a terminal on the PC (PowerShell on Windows, Terminal on a
   Mac) the person runs `ssh you@server`: their account on the server and its address, for
   example `ssh owner@192.168.1.50`. The first time, ssh asks whether to trust the server:
   answer `yes`, then type the account's password.
2. **Run Claude Code on the server,** in that SSH window: install it there with
   `curl -fsSL https://claude.ai/install.sh | bash`, then start it with `claude` (inside
   `/var/www/hub` once the clone exists). If it says `claude: command not found`, type
   `exit`, run the same `ssh` line again, and then `claude`. (Ubuntu adds the new folder
   to the search path when you sign in.) Every command Claude runs then runs on the
   server. On its first start it asks the person to sign in; with no browser on the server
   it shows a web address to open on the PC; after signing in there, the page shows a code
   to paste back into the SSH window. claude.ai may ask the person to log in again on that
   page even if they are already signed in there; after that the page is titled
   "Authentication code", and the long code goes into the "Paste code here" prompt in the
   SSH window, then Enter, and Claude Code says "Login successful".
3. **A second SSH window for the person's own lines.** The first window is busy with
   Claude Code, so the person opens another terminal on the PC, runs the same `ssh` line,
   and pastes the `sudo` blocks there.
4. **GitHub sign-in:** in `gh auth login` choose "Login with a web browser". No browser
   opens on the server, so gh prints a one-time code and the address
   `https://github.com/login/device`: the person copies the code, opens that address on the
   PC and types it there. After the code, GitHub may ask the person to confirm it is them
   (with GitHub Mobile or their password) before it finishes; gh in the SSH window then
   prints "Authentication complete".
5. **Browser checks:** wherever `HANDOFF.md` or this guide says to open
   `http://localhost/`, the person opens `http://<server address>/` on the PC instead (for
   example `http://192.168.1.50/`), and later the hub's name (`http://hub.internal/`, or
   `https://hub.internal/` once HTTPS is on). If the page does not load, the server's
   firewall may be on: see step 4 of "A server other people use".

## 1. Install the packages

```bash
sudo apt update
sudo apt install -y apache2 php8.3 libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-mbstring php8.3-curl php8.3-gd php8.3-xml mariadb-server
```

`-y` answers apt's "Do you want to continue?" with yes, so a line pasted after it is not
taken as the answer. `php8.3-mysql` gives PHP its MariaDB connection, `php8.3-gd` lets
`bin/make_icons.php` draw the app icons, and `openssl`, `json` and `fileinfo` are built
into PHP already. Check with `php -m`: the list must include `curl`, `gd`, `mbstring`,
`mysqli` and `openssl`.

## 2. Secure the database server

```bash
sudo mysql_secure_installation
```

It asks a few questions. Press Enter for the current root password (there is none), answer
`n` to switching to unix_socket authentication (Ubuntu already uses it) and to changing the
root password, and `Y` to everything else (remove anonymous users, disallow remote root
login, remove the test database, reload). On Ubuntu the database administrator signs in
with `sudo mysql`, using the computer's own login, so there is no separate root password
to lose. Ubuntu's MariaDB also listens only on this computer (`bind-address = 127.0.0.1`
in its settings), so no other machine on the network can reach the database.

## 3. Point Apache at the clone

The person pastes this whole block into their terminal. It writes the hub's Apache
settings to `/etc/apache2/sites-available/hub.conf`: `sudo tee` writes a file that only
the administrator may change, and every line up to `EOF` is the file's text, so paste the
block in one go.

```bash
sudo tee /etc/apache2/sites-available/hub.conf >/dev/null <<'EOF'
<VirtualHost *:80>
    ServerName localhost
    DocumentRoot /var/www/hub

    <Directory /var/www/hub>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Never serve the git history
    RedirectMatch 404 "/\.git(/|$)"

    ErrorLog ${APACHE_LOG_DIR}/hub-error.log
    CustomLog ${APACHE_LOG_DIR}/hub-access.log combined
</VirtualHost>
EOF
```

(`-Indexes` stops Apache listing a folder's files. `AllowOverride All` is what makes the
kit's `.htaccess` file work: with mod_rewrite, enabled below, it answers 404 for folders
that are not web pages, such as `tests/`, `vendor/`, `sql/` and the git folder.) Then
switch it on, switch Ubuntu's welcome page off, enable `mod_rewrite`, check the
configuration and restart:

```bash
sudo a2ensite hub
sudo a2dissite 000-default
sudo a2enmod rewrite
sudo apache2ctl configtest
sudo systemctl restart apache2
```

`configtest` must print `Syntax OK`. It may also print a line starting `AH00558:` that
says Apache "could not reliably determine the server's fully qualified domain name": that
line is harmless (Apache has no name for the whole machine, and the hub does not need one).

## 4. Folder permissions

Apache runs as the user `www-data`. The `uploads/` folder (in `.gitignore`, so the clone
does not have one yet) must be writable by Apache and by you, so `php bin/doctor.php`
passes when you run it too:

```bash
cd /var/www/hub
mkdir -p uploads
sudo chown $USER:www-data uploads
chmod 775 uploads
```

Once step 3 of `HANDOFF.md` has created `includes/secrets.php`, let only you and Apache
read it, and keep Apache from changing the hub's code. These are **the permission lines**:

```bash
cd /var/www/hub
sudo chgrp www-data includes && sudo chmod 2755 includes
sudo chmod -R g-w includes
sudo chgrp www-data includes/secrets.php && sudo chmod 640 includes/secrets.php
```

- The first gives the `includes/` folder the web server's group. The `2` in `2755` makes
  new files in it get that group too, so a rewritten `secrets.php` keeps it; `755` lets
  only you add, rename or delete files there.
- The second (`-R`: in every subfolder too) exists because Ubuntu's umask gives new and
  git-updated files group write, and Apache must never be able to rewrite the code it
  runs.
- The third gives `secrets.php` itself to the web server's group, lets you change it and
  Apache read it, and shuts every other account out.

`php bin/doctor.php` then shows `[ok] includes/ not writable by the web server` and
`[ok] secrets.php readable by the web server`. Run the three lines again after every
`git pull` on the server: git, like some editors, writes the files it changes anew, with
group write, and doctor says `[WARN] includes/ writable by the web server` until you do.
Run them again after any edit of `secrets.php` too: some editors save it as a new file
that the web server cannot read, or that every account can read, and doctor's last line
then says `[WARN] secrets.php readable by the web server`. If the web server cannot read
it, every page also says "Database not reachable" while doctor still connects.

## 5. Time zone (optional)

The hub reads its time zone from `APP_TZ` in `includes/secrets.php`. For other PHP scripts,
also set it in PHP's own settings files, `/etc/php/8.3/apache2/php.ini` and
`/etc/php/8.3/cli/php.ini`. In both the line is already there but switched off, as
`;date.timezone =` (the `;` makes it a comment). This block switches it on with the time
zone for the city from step 1 of `HANDOFF.md` (Claude puts it in place of
`America/New_York`) and restarts Apache:

```bash
sudo sed -i 's|^;\?date\.timezone =.*|date.timezone = America/New_York|' /etc/php/8.3/apache2/php.ini /etc/php/8.3/cli/php.ini
sudo systemctl restart apache2
```

(`sed -i` changes a line in place.) Check: `grep ^date.timezone /etc/php/8.3/apache2/php.ini /etc/php/8.3/cli/php.ini`
prints the zone once for each file.

## 6. Check

- Browser: `http://localhost/` (or the server's address) shows a card titled **"Database
  not reachable"**. That is the expected result before step 3 of `HANDOFF.md`: Apache and
  PHP work.
- Terminal, in `/var/www/hub`: `php bin/doctor.php` shows `[ok]` for everything except
  `Database - no connection: …` (the reason follows).
- Private folders: `http://localhost/.git/config`, `http://localhost/tests/` and
  `http://localhost/vendor/` each answer 404 (Not Found). If one shows anything else,
  `AllowOverride All` or `mod_rewrite` (section 3) is missing. Step 7 of `HANDOFF.md`
  checks this again.

## Your own computer as the dev box

An everyday Ubuntu desktop or laptop (or Windows with WSL 2 running Ubuntu) is a fine
place to build the hub. The packages take under 1 GB. Apache and MariaDB start with the
system, so the hub is there after a reboot.

Do these things differently from a shared server:

1. **Listen only on this computer.** The person runs this block; it changes `Listen 80` to
   `Listen 127.0.0.1:80` in `/etc/apache2/ports.conf` and restarts Apache:

   ```bash
   sudo sed -i 's/^Listen 80$/Listen 127.0.0.1:80/' /etc/apache2/ports.conf
   sudo systemctl restart apache2
   ```

   Nothing else on the network can reach the hub, `ufw` needs no rule, and the "A server
   other people use" section does not apply. Undo this when the hub moves to a server
   (next section), or when the person wants to show it on another computer (the quick
   form at the start of "A server other people use").
2. **If port 80 is taken** (`sudo ss -ltnp | grep :80` shows another program), move the
   hub to port 8080. Both files name the port, so this block changes both:

   ```bash
   sudo sed -i 's/^Listen \(127\.0\.0\.1:\)\?80$/Listen 127.0.0.1:8080/' /etc/apache2/ports.conf
   sudo sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/hub.conf
   sudo systemctl restart apache2
   ```

   Then open `http://localhost:8080/`. The hub does not care which port it runs on.
3. **WSL 2:** open `http://localhost/` in the Windows browser; WSL forwards localhost
   automatically. The clone can live in the WSL file system (`/var/www/hub`), where it is
   much faster than under `/mnt/c/`.
4. **A company-managed laptop** may not allow `sudo` to the person. Then ask IT to run
   section 1 and the `ports.conf` change, or use a personal computer or a virtual machine.

For the ERP step: a laptop's network address changes, so when IT opens the ERP database to
"the hub machine", ask them to open it to the person's login or to a reserved address, and
to allow the connection over the company VPN if the laptop leaves the building.

## Moving to a server later

The dev box is where pages are built; when other people need the hub, it moves to a
server on the network. Nothing is lost:

1. Clone the repository on the server (step 0 of `HANDOFF.md`) and install the stack
   there (sections 1 to 6 above, then "A server other people use"). Leave `Listen 80`
   as it is on the server.
2. Copy `includes/secrets.php` across by hand (`scp`, or a USB stick; it holds passwords
   and is never in git), set `APP_URL` in it to the server's name, and then run the
   permission lines from section 4.
3. Copy the database: on the dev box `mysqldump -u hub -p --result-file=hub.sql hub`; on the
   server, after step 3 of `HANDOFF.md` has created the empty `hub` database,
   `mysql -u hub -p hub` then `SOURCE /path/to/hub.sql;`. Copy `uploads/` the same way and
   redo its permission line from section 4.
4. Run `php bin/doctor.php` on the server and go through step 7 of `HANDOFF.md` there.

From then on the dev box keeps its own copy: build and test there, commit and push, and on
the server `git pull` (see [git-basics.md](git-basics.md#a-second-computer)), then the
permission lines from section 4.

## The hub in a sub-folder instead

If Apache already serves another site, leave its vhost alone and add to it:

```apache
Alias /hub /var/www/hub
<Directory /var/www/hub>
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

Then set `'HUB_BASE' => '/hub'` in `includes/secrets.php`. The address becomes
`http://localhost/hub/`.

## A server other people use

**The quick form: the address only.** To let another computer open the hub (for example,
to show it to a colleague), three things are enough: on a dev box change
`Listen 127.0.0.1:80` back to `Listen 80` in `/etc/apache2/ports.conf`, open the firewall
as in item 4 below, and restart Apache. On a dev box the person runs:

```bash
sudo sed -i 's/^Listen 127\.0\.0\.1:80$/Listen 80/' /etc/apache2/ports.conf
sudo systemctl restart apache2
```

If the hub was moved to port 8080, use
`sudo sed -i 's/^Listen 127\.0\.0\.1:8080$/Listen 8080/' /etc/apache2/ports.conf` instead,
and the other person opens `http://<address>:8080/`.

The other person then opens `http://<address>/` with the address (the `ip -4 addr` line,
item 1 below), for example `http://192.168.1.50/` (a laptop's address can change from day
to day; run `ip -4 addr` again if it stops answering). Items 2 and 3, a name and the DNS
record or hosts-file lines behind it, are for when several people will use the hub.
Passwords then cross the network unencrypted: fine for a look, not for daily use (step 7
of `HANDOFF.md` says when to add a name and HTTPS).

The full setup gives the hub a name people can remember:

1. Find the server's address: `ip -4 addr` (for example `192.168.1.50`).
2. Pick a name, for example `hub.internal` (`.internal` is reserved for private networks;
   avoid `.local`), and put it in `hub.conf` in place of `localhost`. The person runs:

   ```bash
   sudo sed -i 's/ServerName localhost/ServerName hub.internal/' /etc/apache2/sites-available/hub.conf
   ```

3. Make the name point at the server: a record on the company DNS server, or on **each**
   computer, the server included, a hosts-file line with the address from 1. On Linux and
   macOS the person runs this (Claude puts in the real address):

   ```bash
   echo "192.168.1.50   hub.internal" | sudo tee -a /etc/hosts
   ```

   On Windows, add the line `192.168.1.50   hub.internal` to
   `C:\Windows\System32\drivers\etc\hosts`, edited in Notepad run as administrator.
4. If the firewall is on (`sudo ufw status` says "active"): `sudo ufw allow 'Apache Full'`.
5. `sudo systemctl reload apache2`, then open `http://hub.internal/` from another computer.

## nginx instead of Apache

nginx with php-fpm also runs the hub, but this guide covers Apache only. The kit's
`.htaccess` rules are Apache-only: on nginx, put the equivalent `location` blocks in the
`server` block, above the `location ~ \.php$` block (for a sub-folder install, put the
folder in front, as in `^/hub/(\.git|…)`):

```nginx
location ~ ^/(\.git|\.superpowers|tests|vendor|sql|composer\.(json|lock)|phpunit\.xml)(/|$) { return 404; }
location ~ (\.(bak|orig|save|swp|old|dist)|~)$ { return 404; }
location ~* ^/uploads/.*\.ph(p[0-9]?|tml|ar)$ { return 404; }
```

## Optional: HTTPS with a self-signed certificate

HTTPS encrypts the traffic between the browsers and the server, so passwords do not cross
the network in plain text. On a shared server, do it. The hub is internal, so a public
certificate service such as Let's Encrypt (which needs a public DNS name reachable from
the internet) does not fit; a self-signed certificate does. You need the name from the
section above (here `hub.internal`).

1. **Make the certificate** (valid for about two years):

   ```bash
   sudo mkdir -p /etc/ssl/hub
   sudo openssl req -x509 -nodes -days 825 -newkey rsa:2048 -keyout /etc/ssl/hub/hub.key -out /etc/ssl/hub/hub.crt -subj "/CN=hub.internal" -addext "subjectAltName=DNS:hub.internal" -addext "extendedKeyUsage=serverAuth" -addext "basicConstraints=critical,CA:FALSE"
   sudo chmod 600 /etc/ssl/hub/hub.key
   ```

   Browsers ignore the plain name (`CN`) and check `subjectAltName`, so keep that part.
   `CA:FALSE` marks it as a site certificate: without it OpenSSL makes a certificate
   authority (CA) certificate, which Apache warns about at every start and Firefox refuses
   to accept for a site.
2. **Switch on SSL:** `sudo a2enmod ssl`.
3. **Add the HTTPS site.** This block rewrites `/etc/apache2/sites-available/hub.conf`
   whole: the plain-HTTP site as before (with the name), then the new HTTPS site. Writing
   the whole file means pasting it twice does no harm.

```bash
sudo tee /etc/apache2/sites-available/hub.conf >/dev/null <<'EOF'
<VirtualHost *:80>
    ServerName hub.internal
    DocumentRoot /var/www/hub

    <Directory /var/www/hub>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Never serve the git history
    RedirectMatch 404 "/\.git(/|$)"

    ErrorLog ${APACHE_LOG_DIR}/hub-error.log
    CustomLog ${APACHE_LOG_DIR}/hub-access.log combined
</VirtualHost>

<VirtualHost *:443>
    ServerName hub.internal
    DocumentRoot /var/www/hub

    SSLEngine on
    SSLCertificateFile /etc/ssl/hub/hub.crt
    SSLCertificateKeyFile /etc/ssl/hub/hub.key

    <Directory /var/www/hub>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    RedirectMatch 404 "/\.git(/|$)"
    ErrorLog ${APACHE_LOG_DIR}/hub-error.log
    CustomLog ${APACHE_LOG_DIR}/hub-access.log combined
</VirtualHost>
EOF
```

4. **Send plain-HTTP visitors to HTTPS** (optional). This block rewrites `hub.conf` whole
   once more: the plain-HTTP site becomes a single redirect to the HTTPS address, and the
   HTTPS site stays exactly as in 3.

```bash
sudo tee /etc/apache2/sites-available/hub.conf >/dev/null <<'EOF'
<VirtualHost *:80>
    ServerName hub.internal
    Redirect permanent / https://hub.internal/

    ErrorLog ${APACHE_LOG_DIR}/hub-error.log
    CustomLog ${APACHE_LOG_DIR}/hub-access.log combined
</VirtualHost>

<VirtualHost *:443>
    ServerName hub.internal
    DocumentRoot /var/www/hub

    SSLEngine on
    SSLCertificateFile /etc/ssl/hub/hub.crt
    SSLCertificateKeyFile /etc/ssl/hub/hub.key

    <Directory /var/www/hub>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    RedirectMatch 404 "/\.git(/|$)"
    ErrorLog ${APACHE_LOG_DIR}/hub-error.log
    CustomLog ${APACHE_LOG_DIR}/hub-access.log combined
</VirtualHost>
EOF
```

Once the redirect is on, every computer needs the name (the DNS record or a hosts line,
step 3 of "A server other people use"): opening the hub by its address alone stops
working, and `https://<address>/` fails the certificate's name check. That includes the
server itself, where `http://localhost/` now redirects too: if
`grep hub.internal /etc/hosts` prints nothing there, run the `echo` line from that step 3
on the server.

5. **Check and restart:**

   ```bash
   sudo apache2ctl configtest
   sudo systemctl restart apache2
   ```

6. **Trust the certificate on each computer**, or every browser shows a warning. Copy
   `/etc/ssl/hub/hub.crt` to it. Windows: double-click it → Install Certificate → Local
   Machine → "Place all certificates in the following store" → Trusted Root Certification
   Authorities → Finish. Ubuntu, in the folder it was copied to:
   `sudo cp hub.crt /usr/local/share/ca-certificates/hub.crt && sudo update-ca-certificates`.
   On the server itself the file is already there, and trusting it lets
   `curl https://hub.internal/` work on the server too:
   `sudo cp /etc/ssl/hub/hub.crt /usr/local/share/ca-certificates/hub.crt && sudo update-ca-certificates`.
7. Set `'APP_URL' => 'https://hub.internal'` in `includes/secrets.php`, so e-mailed links
   use the HTTPS address. After any edit of `secrets.php`, run the permission lines from
   section 4 again: some editors save it as a new file that the web server cannot read, or
   that every account can read, and doctor's last line then says
   `[WARN] secrets.php readable by the web server`. If the web server cannot read it,
   every page also says "Database not reachable" while doctor still connects.

Renew the certificate (repeat 1, 5 and 6) before it expires in about two years.

## Troubleshooting

| What you see | What to do |
|---|---|
| A blank page or "500 Internal Server Error" | `sudo tail -n 50 /var/log/apache2/hub-error.log` shows the PHP error. |
| The browser downloads `index.php` or shows PHP code | `libapache2-mod-php8.3` is missing or not enabled: `sudo a2enmod php8.3 && sudo systemctl restart apache2`. |
| doctor or the card says an extension is missing | Install the matching `php8.3-…` package, then `sudo systemctl restart apache2`. |
| "Access denied for user 'hub'@'127.0.0.1'" | Set `'DB_HOST' => 'localhost'` in `includes/secrets.php` (PHP then uses the local socket), or create the same user for that address: `CREATE USER 'hub'@'127.0.0.1' IDENTIFIED BY '…'; GRANT ALL ON hub.* TO 'hub'@'127.0.0.1';` |
| `uploads/ writable` fails | Repeat section 4. |
| The browser card says `(using password: NO)` after `Access denied for user 'hub'@'localhost'`, while `php bin/doctor.php` says `[ok]` for the database | Apache cannot read `includes/secrets.php` (doctor's `secrets.php readable by the web server` line says `[WARN]`). Run the permission lines from section 4 again. The Apache error log, `/var/log/apache2/hub-error.log`, shows `Permission denied` for `secrets.php`. |
| doctor says `[WARN] includes/ writable by the web server` | Files in `includes/`, or the folder itself, can be changed by the web server, usually after a `git pull`. Run the permission lines from section 4 again. |
| A card titled "Base path mismatch" | `HUB_BASE` in `includes/secrets.php` is not the folder the hub is served from: `''` for the web root, `'/hub'` for the sub-folder setup. |
| A page works on Windows but "file not found" on Linux | Linux file names are case-sensitive: `Reports/Sales.php` and `reports/sales.php` are different files. Match the case in includes and menu addresses. |
