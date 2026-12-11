# Building pages

Everything a new page needs: the skeleton, the access rule, tables, forms, scripts that
save without reloading, menu rows, and connecting your own data. Every snippet here is
taken from how the kit's own pages work.

## The page skeleton

A page at the top level of the app (for example `orders.php`):

```php
<?php
require_once __DIR__ . '/includes/require_page_access.inc.php';
require __DIR__ . '/header.php';
?>
<h1>Orders</h1>
<p>Your content here.</p>
<?php require __DIR__ . '/footer.php'; ?>
```

A page in a sub-folder (for example `reports/sales.php`) adds one `/..` per folder level:

```php
<?php
require_once __DIR__ . '/../includes/require_page_access.inc.php';
require __DIR__ . '/../header.php';
?>
<h1>Sales</h1>
<?php require __DIR__ . '/../footer.php'; ?>
```

What the three lines do:

- `require_page_access.inc.php` signs the visitor in (or sends them to the sign-in page),
  then checks that their role may open this page. It also opens the database connections
  `$conn` (your data) and `$authConn` (users, roles, menus). Put it first, at file scope
  (not inside a function).
- `header.php` draws the page shell: the `<head>`, the rail, the top bar and the opening
  `<main>`.
- `footer.php` closes it.

`examples/hello.php` is a complete working page; copying it is the quickest start.

## The access rule

Copied from `includes/require_page_access.inc.php`:

> The rule to remember: a page is protected by giving it a menu row, and opened by granting
> that row to a role. Add the row on the Menu Maintenance page (or with menu_add_row() in
> includes/menu_add_lib.php). Be careful with the address, because a mismatch means the page
> is NOT protected:
>   - the address must be the page's path inside the app exactly as the file sits on disk,
>     e.g. examples/hello.php (a leading / or the sub-folder prefix, e.g. /hub/examples/hello.php,
>     is also accepted);
>   - an address with a query string (page.php?x=1) does not gate anything;
>   - a page with no row is open to every signed-in user;
>   - administrators always pass, except while viewing as someone else.

Someone without the grant gets a "Not allowed" card (or `{"success":false,"error":"Forbidden"}`
when a script asked).

## Page variables to leave alone

`header.php` sets these for the page, so do not use the names for your own values:
`$error` and `$success` (it fills them from the address, so a value you set before the
header is overwritten, and one you set after it is never shown), `$UI`, `$isAdmin`,
`$isImpersonating`, `$menuTree`, `$useV2Shell`, `$useV2Login`, `$hubEmbed`, `$conn` and
`$authConn`. Give your own a prefix instead: `$pageError`, `$pageMessage`, `$orders`.

For the same reason, do not use `error`, `login` or `newpwd` as keys in your page's
address (`?error=…`): the header shows its own pop-up message for them.

## Showing a table: `hub_grid()`

`hub_grid()` turns rows into a table with sortable headers, a filter per column, a search
box, a column chooser and CSV export. This is the call in `examples/hello.php`:

```php
require_once __DIR__ . '/../includes/hub_grid.php';

$roles = $authConn->query('SELECT role_name, is_admin FROM roles ORDER BY role_name')->fetch_all(MYSQLI_ASSOC);

hub_grid([
    'id'      => 'hello-roles',
    'rows'    => $roles,
    'columns' => [
        ['key' => 'role_name', 'label' => 'Role'],
        ['key' => 'is_admin', 'label' => 'Admin', 'sort_as' => 'number'],
    ],
]);
```

Useful column options: `'sort_as' => 'number'` or `'date'`, `'badge' => true` (a small
pill), `'agg' => 'sum'` (a total in the footer that follows the filters), `'hide_sm' => true`
(hidden on phones), and `'render' => fn(array $r) => '…'` for your own HTML (**you** escape
it, with `htmlspecialchars()`). Grid options include `'group_by' => 'column'` and
`'export' => 'file-name'`. The full list is at the top of `includes/hub_grid.php`.

## Your own tables

Your data can live in the same database as the users and menus. Write each new table as a
small SQL file in `sql/` (for example `sql/suppliers.sql`) so it is in git, and apply it
once with `mysql -u hub -p hub < sql/suppliers.sql` (in PowerShell:
`mysql -u hub -p hub -e "source sql/suppliers.sql"`):

```sql
CREATE TABLE IF NOT EXISTS suppliers (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## Forms

A form that posts back to its own page. Handle the post **before** `header.php`, because
the redirect after saving must happen before anything is printed:

```php
<?php
require_once __DIR__ . '/../includes/require_page_access.inc.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name !== '') {
        $stmt = $conn->prepare('INSERT INTO suppliers (name) VALUES (?)');
        $stmt->bind_param('s', $name);
        $stmt->execute();
    }
    header('Location: ' . hub_url('purchasing/suppliers.php?saved=1'));
    exit;
}

require __DIR__ . '/../header.php';
?>
<?php if (isset($_GET['saved'])): ?><p>Saved.</p><?php endif; ?>
<form method="post">
    <?= csrf_field() ?>
    <label>Name <input name="name" required></label>
    <button type="submit">Add supplier</button>
</form>
<?php require __DIR__ . '/../footer.php'; ?>
```

- `csrf_field()` adds a hidden token that proves the form came from this site (CSRF
  protection: another website cannot make a signed-in person's browser post here). The
  sign-in check already refuses a post without it in the default `enforce` mode;
  `csrf_check()` keeps the page safe even if `CSRF_MODE` is switched to `report`.
- Always use prepared statements (`prepare` + `bind_param`) for values that come from the
  person. Never paste them into SQL.
- `hub_url('purchasing/suppliers.php')` builds an address inside the app, with the
  sub-folder prefix when there is one (`HUB_BASE`).

## Saving without reloading (fetch + a JSON endpoint)

In the page, call an endpoint with `fetch`. You do not need to add the CSRF token:
`includes/csrf-shim.js`, loaded by `header.php`, adds the `X-CSRF-Token` header to every
same-origin `fetch` or `XMLHttpRequest` that writes. Send `X-Requested-With:
XMLHttpRequest` so that, if the person was signed out meanwhile, the answer is JSON rather
than the sign-in page. `HUB_BASE` (set on every signed-in page) is the sub-folder prefix
for addresses built in JavaScript.

```html
<script>
function renameSupplier(id, name) {
    fetch(HUB_BASE + '/purchasing/suppliers_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ action: 'rename', id: id, name: name })
    })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.success) { showToast('Saved', 'success'); }
            else { showToast(data.error || 'Could not save', 'error'); }
        })
        .catch(function () { showToast('Network error', 'error'); });
}
</script>
```

`showToast(message, type)` comes with every page (`includes/ui.js`); `type` is
`'success'`, `'error'`, `'info'` or `'warning'`.

The endpoint, `purchasing/suppliers_api.php`:

```php
<?php
require_once __DIR__ . '/../includes/require_login.inc.php';   // signed out: JSON, not a redirect
require_once __DIR__ . '/../includes/dbh.inc.php';             // $conn and $authConn
require_once __DIR__ . '/../includes/menu_permission.php';
header('Content-Type: application/json');

csrf_check();   // the X-CSRF-Token header the shim added

// An endpoint has no menu row of its own, so it is open to every signed-in user.
// Give it the same access as its page:
if (!userHasMenuAccess('purchasing/suppliers.php', true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
if (($in['action'] ?? '') === 'rename') {
    $id = (int) ($in['id'] ?? 0);
    $name = trim((string) ($in['name'] ?? ''));
    $stmt = $conn->prepare('UPDATE suppliers SET name = ? WHERE id = ?');
    $stmt->bind_param('si', $name, $id);
    $stmt->execute();
    echo json_encode(['success' => true]);
    exit;
}
echo json_encode(['success' => false, 'error' => 'Unknown action']);
```

For an administrators-only endpoint, replace the access check with:

```php
require_once __DIR__ . '/../includes/require_admin.inc.php';
hubRequireAdminJson($authConn);   // answers {"success":false,...} and stops for anyone else
```

The token must travel in the `X-CSRF-Token` header (or a `csrf_token` form field). A token
only inside a JSON body is refused in the default `enforce` mode.

## Adding the menu row and granting it

Never insert a menu row with a `p_id` you picked yourself; the page does it for you.

1. Sign in as an administrator. Open **Administration ▸ Menus** (the "Menu Management"
   page).
2. Under **Add New Menu Item** fill in:
   - **Menu Title**: what the rail shows, for example `Suppliers`;
   - **Parent Menu**: "-- Top Level Menu --", or the folder it belongs in. A folder is a
     row whose Link URL is `#`; add the folder first if you need one. A folder appears in
     the rail once it has at least one page under it, so a new, empty folder is hidden
     there until then. Menus go at most three levels deep;
   - **Link URL**: the file's path inside the app, exactly as on disk, for example
     `purchasing/suppliers.php` (no `?` part);
   - **Search keywords** (optional): other words Ctrl+K search should match, such as
     `vendors`;
   - **Icon** (optional): picked from the list, or chosen from the title when left blank.
3. Click **Add Menu Item**. The row gets the next free id, goes last under its parent, and
   is granted to every administrator role.
4. Open **Administration ▸ Role Permissions**, pick a role on the left, and tick the new
   row (it saves at once). People get roles on the **Users** page (Manage Roles) or the
   **Roles** page.
5. Check with **View as…** at the bottom of the rail (administrators only): you see the
   site, the rail and the access exactly as that person does.

Ctrl+K search and Favourites (the star next to each rail item) pick up the new row on
their own.

A setup script can add rows with the same function the page uses:

```php
require_once __DIR__ . '/../includes/menu_add_lib.php';
$pId = menu_add_row($authConn, 0, 'Suppliers', 'purchasing/suppliers.php', null, 'vendors', false);
// arguments: connection, parent p_id (0 = top level), title, address, icon, keywords, open in new tab
```

## Connecting your own data

Keep every password for another system in `includes/secrets.php` under a name you choose,
and read it with `hub_secrets()`:

```php
// in includes/secrets.php, inside its return [ … ] list:
    'SALES_DB_PASS' => '…',
```

### Another MySQL or MariaDB database

```php
$salesConnector = new \App\Database\MySqlConnector(dbname: 'sales');   // same server, other database
$sales = $salesConnector->getMysqli();
$rows = $sales->query('SELECT order_no, customer, total FROM orders ORDER BY order_no DESC LIMIT 100')->fetch_all(MYSQLI_ASSOC);
```

The hub's database account may only use the `hub` database (step 3 of `HANDOFF.md`
granted it `hub.*` and nothing else). Before this works, the database administrator lets it
read the other one, once: `GRANT SELECT ON sales.* TO 'hub'@'localhost';` (run as
root, read-only). Or create a separate read-only account for it and connect with that
account's name and password, as below.

On another server, name the connection details too:
`new \App\Database\MySqlConnector(host: '192.168.1.20', user: 'reader', pass: hub_secrets()['SALES_DB_PASS'], dbname: 'sales')`.
Keep `$salesConnector` in a variable for as long as you use the connection: a connector
that is thrown away closes its connection. A failed connection throws a
`RuntimeException`; catch it to show a friendly message.

### SQL Server (PDO)

Needs Microsoft's free "Drivers for PHP for SQL Server" (`pdo_sqlsrv`) and "ODBC Driver 18
for SQL Server" installed on the hub's machine.

```php
$s = hub_secrets();
$db = new PDO('sqlsrv:Server=sqlhost,1433;Database=Sales;TrustServerCertificate=1', $s['MSSQL_USER'], $s['MSSQL_PASS'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$stmt = $db->prepare('SELECT TOP 100 OrderNo, Customer, Total FROM Orders WHERE Status = ?');
$stmt->execute(['Open']);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
```

### ODBC (PDO)

For any system that offers an ODBC driver. Windows: enable `extension=pdo_odbc` in
`php.ini` and create a **System** DSN (a named connection) in "ODBC Data Sources (64-bit)";
Apache runs as a service and cannot see a User DSN. Ubuntu: `sudo apt install php8.3-odbc`
plus the system's driver.

```php
$s = hub_secrets();
$db = new PDO('odbc:MyDsnName', $s['ODBC_USER'], $s['ODBC_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$stmt = $db->prepare('SELECT item, description, on_hand FROM inventory WHERE warehouse = ?');
$stmt->execute(['MAIN']);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
```

### SQLite (PDO)

A single-file database. Windows: enable `extension=pdo_sqlite`; Ubuntu:
`sudo apt install php8.3-sqlite3`. Keep the file **outside** the web folder, or anyone can
download it.

```php
$db = new PDO('sqlite:C:/data/stock.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$stmt = $db->prepare('SELECT sku, name, qty FROM stock WHERE qty < ?');
$stmt->execute([10]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
```

### CSV files

```php
$rows = [];
if (($fh = fopen('C:/data/prices.csv', 'r')) !== false) {
    $head = fgetcsv($fh, null, ',', '"', '');
    while (($line = fgetcsv($fh, null, ',', '"', '')) !== false) {
        if ($head !== false && count($line) === count($head)) {
            $rows[] = array_combine($head, $line);   // ['sku' => ..., 'price' => ...]
        }
    }
    fclose($fh);
}
```

### A web service (REST)

```php
$ch = curl_init('https://api.example.com/v1/orders?status=open');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Authorization: Bearer ' . (hub_secrets()['EXAMPLE_API_KEY'] ?? '')],
]);
$body = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$orders = ($body !== false && $status === 200) ? (json_decode($body, true) ?: []) : [];
```

On Windows, HTTPS calls need the certificate list described in
[install-windows.md](install-windows.md#if-a-page-calls-an-https-web-service).

Any of these `$rows` can go straight into `hub_grid()`.

## Things that bite

- **Include the gate and the header at file scope**, never inside a function or a shared
  include: the gate needs the page's own database handle, and the header leaves its
  variables for the page.
- **A gated page must be opened by its own address.** A page that `require`s another gated
  page is judged only by its own menu row.
- **A page with no menu row is open to every signed-in user.** So is an endpoint: check
  `userHasMenuAccess()` in it, as above.
- **A menu address with a `?` part, or with a typo, protects nothing.** Copy the path from
  the file's location on disk.
- **On Linux, file names are case-sensitive**: `Reports/Sales.php` is not
  `reports/sales.php`.
- **ImageMagick is `magick` on Windows** (Windows has its own `convert.exe`) and `convert`
  on Ubuntu 24.04. See [tools.md](tools.md).
- **There is no login rate limiting.** Keep the hub on the internal network.
- **E-mail is off until SMTP is set** in `includes/secrets.php`. Password reset and welcome
  e-mails stay silent until then; the Users page shows temporary passwords on screen
  instead.
- **`uploads/` sits inside the web folder**: a file saved there can be downloaded by anyone
  who guesses its address. Serve private files through a page that checks access.
- **No CDN links.** Every script, stylesheet and font comes from `assets/lib/`
  (see `assets/lib/SOURCES.md`).
- **Translations are a hook, not a feature yet.** The files exist (`includes/lang/common.en.php`
  and `common.es.php`) and each user has a `preferred_language`, but nothing reads them yet, so
  the EN | ES toggle and the language choice on My Profile are hidden.

## Ask Claude to build it

With the page and its data source in mind, say this to Claude (fill in the parts in
angle brackets):

> Read docs/building-pages.md, then build a page at `<folder/file.php>` that shows
> `<what>` from `<where the data lives>` in a hub_grid, starting from the page skeleton.
> Then walk me through adding its menu row under `<menu folder>` and granting it to
> `<role>`.

For a dashboard (several things on one page), say this instead:

> Read docs/building-pages.md, then build a dashboard page at `<folder/file.php>` with
> `<three or four things>` from `<where the data lives>`, each as its own hub_grid table,
> starting from the page skeleton. Then walk me through adding its menu row under
> `<menu folder>` and granting it to `<role>`.

A dashboard is several `hub_grid()` tables on one page, each with its own small query
(give each one its own `'id'`).

Claude copies the skeleton, writes the query, and tells you what to click. Check the page
in the browser, then ask Claude to save your work to GitHub.
