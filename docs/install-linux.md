# Installing on Linux (Ubuntu 24.04)

This guide sets up Apache (the web server), PHP 8.3 (runs the hub's pages) and MariaDB
(the database) on Ubuntu 24.04 LTS, desktop or server. Other recent Debian-family systems
work the same way with their own PHP version number.

The hub itself is the clone from step 0 of `HANDOFF.md`, in `/var/www/hub`.

**For the Claude session:** lines starting with `sudo` ask for the person's password, so
the person runs them (your shell cannot answer the prompt). Group them so they paste once.

## 1. Install the packages

```bash
sudo apt update
sudo apt install apache2 php8.3 libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-mbstring php8.3-curl php8.3-gd php8.3-xml mariadb-server
```

`php8.3-mysql` gives PHP its MariaDB connection, `php8.3-gd` lets `bin/make_icons.php`
draw the app icons, and `openssl`, `json` and `fileinfo` are built into PHP already.
Check with `php -m`: the list must include `curl`, `gd`, `mbstring`, `mysqli` and
`openssl`.

## 2. Secure the database server

```bash
sudo mysql_secure_installation
```

It asks a few questions. Press Enter for the current root password (there is none), answer
`n` to switching to unix_socket authentication (Ubuntu already uses it) and to changing the
root password, and `Y` to everything else (remove anonymous users, disallow remote root
login, remove the test database, reload). On Ubuntu the database administrator signs in
with `sudo mysql`, using the computer's own login, so there is no separate root password
to lose.

## 3. Point Apache at the clone

Create `/etc/apache2/sites-available/hub.conf` (for example with `sudo nano`):

```apache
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

`configtest` must print `Syntax OK`.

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
read it:

```bash
sudo chgrp www-data includes/secrets.php
chmod 640 includes/secrets.php
```

## 5. Time zone (optional)

The hub reads its time zone from `APP_TZ` in `includes/secrets.php`. For other PHP scripts,
also set `date.timezone = America/New_York` (your zone) in
`/etc/php/8.3/apache2/php.ini` and `/etc/php/8.3/cli/php.ini`, then
`sudo systemctl restart apache2`.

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

1. Find the server's address: `ip -4 addr` (for example `192.168.1.50`).
2. Pick a name, for example `hub.internal` (`.internal` is reserved for private networks;
   avoid `.local`), and set `ServerName hub.internal` in `hub.conf`.
3. Make the name point at the server: a record on the company DNS server, or on **each**
   computer a hosts-file line `192.168.1.50   hub.internal` (Windows:
   `C:\Windows\System32\drivers\etc\hosts`, edited in Notepad run as administrator;
   Linux and macOS: `/etc/hosts`).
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
   sudo openssl req -x509 -nodes -days 825 -newkey rsa:2048 -keyout /etc/ssl/hub/hub.key -out /etc/ssl/hub/hub.crt -subj "/CN=hub.internal" -addext "subjectAltName=DNS:hub.internal" -addext "extendedKeyUsage=serverAuth"
   sudo chmod 600 /etc/ssl/hub/hub.key
   ```

   Browsers ignore the plain name (`CN`) and check `subjectAltName`, so keep that part.
2. **Switch on SSL:** `sudo a2enmod ssl`.
3. **Add the HTTPS site** to the end of `/etc/apache2/sites-available/hub.conf`:

   ```apache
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
   ```

4. **Send plain-HTTP visitors to HTTPS** (optional): in the `<VirtualHost *:80>` block,
   replace the `DocumentRoot` line with `Redirect permanent / https://hub.internal/`.
   Once this redirect is on, `http://localhost/` on the server redirects too, so the server
   itself needs the `hub.internal` line in its own `/etc/hosts` as well.
5. **Check and restart:** `sudo apache2ctl configtest`, then `sudo systemctl restart apache2`.
6. **Trust the certificate on each computer**, or every browser shows a warning. Copy
   `/etc/ssl/hub/hub.crt` to it. Windows: double-click it → Install Certificate → Local
   Machine → "Place all certificates in the following store" → Trusted Root Certification
   Authorities → Finish. Ubuntu:
   `sudo cp hub.crt /usr/local/share/ca-certificates/hub.crt && sudo update-ca-certificates`.
7. Set `'APP_URL' => 'https://hub.internal'` in `includes/secrets.php`, so e-mailed links
   use the HTTPS address.

Renew the certificate (repeat 1, 5 and 6) before it expires in about two years.

## Troubleshooting

| What you see | What to do |
|---|---|
| A blank page or "500 Internal Server Error" | `sudo tail -n 50 /var/log/apache2/hub-error.log` shows the PHP error. |
| The browser downloads `index.php` or shows PHP code | `libapache2-mod-php8.3` is missing or not enabled: `sudo a2enmod php8.3 && sudo systemctl restart apache2`. |
| doctor or the card says an extension is missing | Install the matching `php8.3-…` package, then `sudo systemctl restart apache2`. |
| "Access denied for user 'hub'@'127.0.0.1'" | Set `'DB_HOST' => 'localhost'` in `includes/secrets.php` (PHP then uses the local socket), or create the same user for that address: `CREATE USER 'hub'@'127.0.0.1' IDENTIFIED BY '…'; GRANT ALL ON hub.* TO 'hub'@'127.0.0.1';` |
| `uploads/ writable` fails | Repeat section 4. |
| A card titled "Base path mismatch" | `HUB_BASE` in `includes/secrets.php` is not the folder the hub is served from: `''` for the web root, `'/hub'` for the sub-folder setup. |
| A page works on Windows but "file not found" on Linux | Linux file names are case-sensitive: `Reports/Sales.php` and `reports/sales.php` are different files. Match the case in includes and menu addresses. |
