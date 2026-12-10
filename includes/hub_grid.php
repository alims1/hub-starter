<?php
/**
 * hub_grid() — the shared data-grid renderer.
 *
 * Pairs with includes/hub-grid.css and includes/hub-grid.js, both auto-loaded
 * by header.php. Declare columns, pass rows, and the page gets sortable
 * headers, per-column filters, global search, collapsible groups, a column
 * chooser and CSV export without writing any of it.
 *
 * WHY THIS EXISTS
 * ---------------
 * Without a shared grid every page that needs a table ends up with a private
 * implementation of some subset of sort/filter/search. This is that component,
 * written once.
 *
 * USAGE
 *   require_once __DIR__ . '/../includes/hub_grid.php';
 *   hub_grid([
 *       'id'       => 'hub-settings',
 *       'rows'     => $rows,                       // list of assoc arrays
 *       'group_by' => 'category',                  // optional
 *       'export'   => 'hub-settings',              // filename stem, or false
 *       'columns'  => [
 *           ['key' => 'setting_key', 'label' => 'Setting', 'class' => 'font-mono'],
 *           ['key' => 'description', 'label' => 'Description'],
 *           ['key' => 'value', 'label' => 'Value', 'sort' => false,
 *            'render' => fn(array $r) => '<input ...>'],           // raw HTML
 *           ['key' => 'value_type', 'label' => 'Type', 'badge' => true],
 *       ],
 *   ]);
 *
 * COLUMN OPTIONS
 *   key        array key in each row (also the default sort value)
 *   label      header text
 *   sort       false to disable sorting on this column        (default true)
 *   sort_as    'text' | 'number' | 'date'                     (default 'text')
 *   sort_value callable(row): string — sort key when the rendered cell is not
 *              sortable text (e.g. a checkbox or a formatted date)
 *   filter     false to omit this column's filter input       (default true)
 *   render     callable(row): string of RAW HTML — YOU escape it
 *   badge      true to render the value as a small pill
 *   class      extra CSS classes for the <td>. A callable(row): string when
 *              the class depends on the value (an overdue date in red, say).
 *   label_html raw HTML header, used instead of 'label' when it must contain
 *              markup — headers built by t() carry <br> line breaks.
 *   width      CSS width for the column
 *   hide_sm    true to hide on phones
 *   agg        'sum' | 'avg' | 'count' — show a total for this column in the
 *              footer. Recomputed as filters narrow, so the total always
 *              describes what is on screen.
 *   agg_value  callable(row): float — the number to aggregate, when the cell
 *              renders formatted text rather than a bare number
 *   agg_format 'money' | 'int' | 'raw', or '0'..'6' for that many decimal
 *              places                                        (default 'money')
 *
 * GRID OPTIONS (beyond rows/columns/group_by/search/export)
 *   expand       callable(row): string of RAW HTML — renders a detail panel
 *                under the row; the row becomes click-to-expand. Detail rows
 *                travel with their parent when sorting, and hide with it when
 *                filtered.
 *   toolbar      false to render no toolbar at all — sortable headers only
 *   footer_label label for the totals row                    (default 'TOTAL').
 *                A '{count}' in it is replaced by the number of rows on screen
 *                and kept current as filters narrow.
 *   row_class    callable(row): string — extra classes for the <tr>, e.g. to
 *                shade an order that is on credit hold
 * EVENTS (on the .hgrid-wrap element, both bubbling)
 *   hgrid:expand    {row, panel, grid, reload} — a lazy grid opened a row and
 *                   wants its panel filled. Call reload() on failure.
 *   hgrid:filtered  {grid, rows} — the visible rows after every filter, sort
 *                   or expand. Use it to keep the page's own figures in step.
 *
 *   row_search   callable(row): string — extra text the search should match
 *                but that is not shown in any cell, e.g. the item numbers and
 *                descriptions behind an order. Lowercased here, so the callback
 *                need not bother.
 *   table_class  extra classes on the <table>, to keep a skin the page already
 *                has (e.g. 'my-table').
 *   row_data     callable(row): array — data-* attributes on the <tr>. Give a
 *                lazy-expand handler its key here rather than reading it back
 *                out of a cell, which would break the moment a column moves.
 *
 * SECURITY: every value is escaped unless it comes from a 'render' callback,
 * which is trusted verbatim. Escape inside your callback.
 */

if (!function_exists('hub_grid')) {

/** Escape helper — short because it is used on every cell. */
function hg_e($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function hub_grid(array $cfg): void {
    $id       = $cfg['id']       ?? 'hgrid-' . substr(md5(serialize(array_column($cfg['columns'] ?? [], 'key'))), 0, 8);
    $rows     = $cfg['rows']     ?? [];
    $columns  = $cfg['columns']  ?? [];
    $groupBy  = $cfg['group_by'] ?? '';
    $search   = $cfg['search']   ?? true;
    // Some grids want only sortable headers -- a modal showing nine small
    // report tables does not want nine toolbars above them.
    $toolbar  = $cfg['toolbar']  ?? true;
    // A CSS selector rather than true means the page supplies its own search
    // box and the grid binds to it. Worth having as a first-class option: on the
    // dashboards the box sits outside the region an auto-refresh replaces, so
    // leaving it there keeps the user's filter through a refresh for free.
    $searchSel = is_string($search) ? $search : '';
    $export   = $cfg['export']   ?? false;
    $chooser  = $cfg['columns_toggle'] ?? true;
    $filters  = $cfg['filters']  ?? true;
    $empty    = $cfg['empty']    ?? 'Nothing to show.';
    $expand   = $cfg['expand']   ?? null;
    // expand === true: the page fills the panel on first open, via the
    // 'hgrid:expand' JS event. A callable renders it server-side up front.
    $expandLazy   = ($expand === true);
    $expandSingle = !empty($cfg['expand_single']);
    $rowClass = ($cfg['row_class'] ?? null) instanceof Closure ? $cfg['row_class'] : null;
    $rowData  = ($cfg['row_data']  ?? null) instanceof Closure ? $cfg['row_data']  : null;
    $rowSearch = ($cfg['row_search'] ?? null) instanceof Closure ? $cfg['row_search'] : null;
    $tableCls = trim('hgrid ' . (string) ($cfg['table_class'] ?? ''));
    $footLbl  = $cfg['footer_label'] ?? 'TOTAL';
    $hasAgg   = false;
    foreach ($columns as $c) { if (!empty($c['agg'])) { $hasAgg = true; break; } }

    // A misspelt option used to degrade in silence -- 'num' instead of 'number'
    // fell back to text collation, which localeCompare's numeric:true then made
    // LOOK correct on plain integers while quietly dropping descending-first and
    // mis-ordering anything with a currency symbol or a minus sign. That is the
    // same failure the hand-rolled numericCols lists produce, so it is rejected
    // outright: these are static config, so a bad value is a programming error
    // and surfaces the first time the page is opened.
    $valid = [
        'sort_as'    => ['text', 'number', 'date'],
        'agg'        => ['sum', 'count', 'avg'],
        'agg_format' => ['money', 'int', 'raw', '0', '1', '2', '3', '4', '5', '6'],
    ];
    foreach ($columns as $c) {
        foreach ($valid as $opt => $allowed) {
            if (isset($c[$opt]) && !in_array($c[$opt], $allowed, true)) {
                throw new InvalidArgumentException(sprintf(
                    'hub_grid: column "%s" has %s="%s"; expected one of %s.',
                    $c['key'] ?? '?', $opt, (string) $c[$opt], implode(', ', $allowed)
                ));
            }
        }
    }
    $nCols    = count($columns);

    if (!$columns) { echo '<div class="hgrid-empty">hub_grid: no columns declared.</div>'; return; }

    // Group the rows up front so the renderer stays a simple loop. Preserves
    // the order the caller's query returned; it does not re-sort.
    $grouped = [];
    if ($groupBy !== '') {
        foreach ($rows as $r) { $grouped[(string) ($r[$groupBy] ?? '')][] = $r; }
    } else {
        $grouped[''] = $rows;
    }
    ?>
<div class="hgrid-wrap" id="<?= hg_e($id) ?>"
     data-group-by="<?= hg_e($groupBy) ?>"
     data-export-name="<?= hg_e(is_string($export) ? $export : $id) ?>"
     data-search-external="<?= hg_e($searchSel) ?>"
     data-hgrid-lazy="<?= $expandLazy ? '1' : '0' ?>"
     data-hgrid-single="<?= $expandSingle ? '1' : '0' ?>">

  <?php if ($toolbar): ?>
  <div class="hgrid-toolbar">
    <?php if ($search && $searchSel === ''): ?>
      <input type="search" class="hgrid-search" placeholder="Search all columns…"
             aria-label="Search all columns" autocomplete="off">
    <?php endif; ?>
    <span class="hgrid-count"></span>
    <span class="hgrid-spacer"></span>

    <?php if ($filters): ?>
      <button type="button" class="hgrid-btn" data-hgrid-action="toggle-filters"
              aria-pressed="false" title="Show a filter box under each column">Filters</button>
    <?php endif; ?>

    <?php if ($chooser): ?>
      <span class="hgrid-cols">
        <button type="button" class="hgrid-btn" data-hgrid-action="columns"
                title="Show or hide columns">Columns</button>
        <div class="hgrid-cols-menu" hidden>
          <?php foreach ($columns as $i => $c): ?>
            <label><input type="checkbox" value="<?= (int) $i ?>" checked>
              <?php
                // The chooser is plain text. Prefer 'label'; deriving it from
                // label_html needs the tag turned into a space, or "Order<br>Date"
                // lists as "OrderDate".
                $chooserLbl = $c['label'] ?? null;
                if ($chooserLbl === null && isset($c['label_html'])) {
                    $chooserLbl = preg_replace('/\s+/', ' ', trim(strip_tags(
                        str_replace('<', ' <', (string) $c['label_html'])
                    )));
                }
            ?><?= hg_e($chooserLbl ?? $c['key'] ?? '') ?></label>
          <?php endforeach; ?>
        </div>
      </span>
    <?php endif; ?>

    <?php if ($export !== false): ?>
      <button type="button" class="hgrid-btn" data-hgrid-action="export"
              title="Download what is currently shown, as CSV">Export</button>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="hgrid-scroll">
    <table class="<?= hg_e($tableCls) ?>">
      <thead>
        <tr>
          <?php foreach ($columns as $c):
              $sortable = ($c['sort'] ?? true) !== false;
              $cls = 'hgrid-sortable';
              if (!empty($c['hide_sm'])) $cls .= ' hgrid-hide-sm';
          ?>
            <th <?= $sortable ? 'class="' . hg_e($cls) . '"' : (!empty($c['hide_sm']) ? 'class="hgrid-hide-sm"' : '') ?>
                data-sort-as="<?= hg_e($c['sort_as'] ?? 'text') ?>"
                <?= isset($c['width']) ? 'style="width:' . hg_e($c['width']) . '"' : '' ?>>
              <?= isset($c['label_html']) ? $c['label_html'] /* trusted: caller escapes */ : hg_e($c['label'] ?? $c['key'] ?? '') ?><?php if ($sortable): ?><span class="hgrid-sort-ind"></span><?php endif; ?>
            </th>
          <?php endforeach; ?>
        </tr>
        <?php if ($filters): ?>
          <tr class="hgrid-filters" hidden>
            <?php foreach ($columns as $i => $c): ?>
              <th<?= !empty($c['hide_sm']) ? ' class="hgrid-hide-sm"' : '' ?>>
                <?php if (($c['filter'] ?? true) !== false): ?>
                  <input type="text" class="hgrid-filter" data-col="<?= (int) $i ?>"
                         placeholder="Filter…" aria-label="Filter by <?= hg_e($c['label'] ?? '') ?>"
                         autocomplete="off">
                <?php endif; ?>
              </th>
            <?php endforeach; ?>
          </tr>
        <?php endif; ?>
      </thead>
      <tbody>
        <?php foreach ($grouped as $gname => $grows):
            $gkey = $gname === '' ? '' : $gname;
            if ($groupBy !== ''): ?>
          <tr class="hgrid-group" data-group="<?= hg_e($gkey) ?>" data-collapsed="0">
            <td colspan="<?= count($columns) ?>">
              <span class="hgrid-caret">&#9660;</span><?= hg_e($gname !== '' ? $gname : 'Ungrouped') ?>
              <span class="hgrid-group-count"></span>
            </td>
          </tr>
        <?php endif;
            foreach ($grows as $r): ?>
          <?php
              $trCls = trim(($expand ? 'hgrid-parent ' : '') . ($rowClass ? (string) $rowClass($r) : ''));
              $trAttr = '';
              if ($rowSearch) {
                  // Lowercased at render so the client compares directly and does
                  // not re-lower a long blob on every keystroke.
                  $trAttr .= ' data-search="' . hg_e(mb_strtolower((string) $rowSearch($r), 'UTF-8')) . '"';
              }
              if ($rowData) {
                  foreach ((array) $rowData($r) as $dk => $dv) {
                      // Attribute names are code, not data: anything outside this
                      // shape would let a key break out of the tag.
                      if (!preg_match('/^[a-z][a-z0-9-]*$/', (string) $dk)) {
                          throw new InvalidArgumentException('hub_grid: row_data key "' . $dk . '" must be lowercase letters, digits and dashes.');
                      }
                      $trAttr .= ' data-' . $dk . '="' . hg_e($dv) . '"';
                  }
              }
          ?>
          <tr data-group="<?= hg_e($gkey) ?>"<?= $trCls !== '' ? ' class="' . hg_e($trCls) . '"' : '' ?><?= $expand ? ' data-expanded="0"' : '' ?><?= $trAttr ?>>
            <?php foreach ($columns as $ci => $c):
                $cls   = $c['class'] ?? '';
                // Deliberately NOT is_callable(): that is true for any string
                // naming a PHP function, so a class of "current" or "key" would
                // be invoked instead of printed.
                if ($cls instanceof Closure) { $cls = (string) $cls($r); }
                $tdCls = trim($cls . (!empty($c['hide_sm']) ? ' hgrid-hide-sm' : ''));
                $sv = null;
                if (isset($c['sort_value']) && is_callable($c['sort_value'])) {
                    $sv = (string) ($c['sort_value'])($r);
                }
            ?>
              <?php
                $av = null;
                if (!empty($c['agg'])) {
                    $av = isset($c['agg_value']) && is_callable($c['agg_value'])
                        ? (float) ($c['agg_value'])($r)
                        : (float) preg_replace('/[^0-9.eE+-]/', '', (string) ($r[$c['key']] ?? 0));
                }
              ?>
              <td<?= $tdCls !== '' ? ' class="' . hg_e($tdCls) . '"' : '' ?>
                  <?= $sv !== null ? 'data-sort-value="' . hg_e($sv) . '"' : '' ?>
                  <?= $av !== null ? 'data-agg-value="' . hg_e((string) $av) . '"' : '' ?>>
                <?php
                  // The caret goes in the first cell so the whole row reads as
                  // clickable without spending a column on a chevron.
                  if ($expand && $ci === 0) echo '<span class="hgrid-xcaret">&#9656;</span> ';
                  if (isset($c['render']) && is_callable($c['render'])) {
                      echo ($c['render'])($r);                    // trusted: caller escapes
                  } elseif (!empty($c['badge'])) {
                      echo '<span class="hgrid-badge">' . hg_e($r[$c['key']] ?? '') . '</span>';
                  } else {
                      echo hg_e($r[$c['key']] ?? '');
                  }
                ?>
              </td>
            <?php endforeach; ?>
          </tr>
          <?php if ($expand && !$expandLazy): ?>
            <tr class="hgrid-detail" data-group="<?= hg_e($gkey) ?>" hidden>
              <td colspan="<?= $nCols ?>"><?= ($expand)($r) /* trusted: caller escapes */ ?></td>
            </tr>
          <?php endif; ?>
        <?php endforeach; endforeach; ?>
      </tbody>
      <?php if ($hasAgg): ?>
        <?php /* Totals are rendered empty and filled by the JS from the rows
                 that are actually visible — a TOTAL showing the unfiltered sum
                 while the grid shows a subset is a reporting bug. */ ?>
        <tfoot>
          <tr>
            <?php $labelled = false; foreach ($columns as $c):
                $isAgg   = !empty($c['agg']);
                $isLabel = (!$isAgg && !$labelled);
                if ($isLabel) { $labelled = true; }
                // A {count} in the label is kept current as filters narrow. A
                // frozen "120 orders" above a filtered list of three is a
                // reporting bug of the same family as a total that does not follow.
                $liveLabel = $isLabel && strpos((string) $footLbl, '{count}') !== false; ?>
              <td class="<?= $isAgg ? 'hgrid-agg' : '' ?><?= $liveLabel ? 'hgrid-foot-label' : '' ?><?= !empty($c['hide_sm']) ? ' hgrid-hide-sm' : '' ?>"
                  <?= $isAgg ? 'data-agg="' . hg_e($c['agg']) . '" data-agg-format="' . hg_e($c['agg_format'] ?? 'money') . '"' : '' ?>
                  <?= $liveLabel ? 'data-label-tpl="' . hg_e($footLbl) . '"' : '' ?>>
                <?php if ($isLabel) { echo hg_e(str_replace('{count}', (string) count($rows), (string) $footLbl)); } ?>
              </td>
            <?php endforeach; ?>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
    <div class="hgrid-empty" <?= $rows ? 'hidden' : '' ?>><?= hg_e($empty) ?></div>
  </div>
</div>
<?php
}

} // function_exists
