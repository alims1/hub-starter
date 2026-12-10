<?php
/**
 * Menu search — a launcher over the menu tree.
 *
 * Scope is deliberately narrow: menu items only, to open a page. Not orders,
 * items or models; those would need a server endpoint and a different design.
 *
 * The index is built from the SAME $tree fetchMenuTree() already produced for
 * the rail, so it costs no extra queries and is already filtered to what this
 * user's roles can see (and correctly scoped while impersonating), so search can
 * never surface a page the user was not granted. It is independent of Favorites:
 * every granted page is findable whether or not it is pinned, and pinning does
 * not change ranking.
 *
 * The trigger in the top bar is a BUTTON, not the search field. The real input
 * lives in a body-level overlay, which sidesteps the stacking-context trap:
 * the top bar sits inside .ds-shell, and in the mobile drawer .ds-rail carries
 * a transform, so a panel anchored in the bar would be clipped or captured.
 */

if (!function_exists('buildMenuSearchIndex')) {

    /**
     * Flatten the tree into launchable entries, carrying each item's ancestor path
     * so a deeply nested row is identifiable ("Users - Administration / People").
     *
     * A row is a CONTAINER if it has children -- not merely if its address looks
     * like a placeholder. A container whose address is a real page (say 'index.php')
     * would otherwise be indexed, score a perfect title match, and send Enter to
     * the home page. Containers are still walked so their children get a path.
     *
     * Every bucket is walked, not just what hangs off $tree[0]. role_permissions
     * grants a row without requiring its parent, so a granted child of an ungranted
     * parent is real and live (and can be pinned to Favorites). fetchUserFavorites()
     * (rail.php) already treats all buckets as visible; matching that keeps the two
     * agreeing. Such a row simply gets whatever ancestor path is actually present.
     */
    function buildMenuSearchIndex($tree) {
        // p_id => row, and p_id => parent_id, across every bucket.
        $rows = [];
        foreach ($tree as $parentId => $kids) {
            foreach ($kids as $m) { $rows[(int)$m['p_id']] = ['m' => $m, 'parent' => (int)$parentId]; }
        }
        // Rows that are somebody's parent are containers.
        $hasChildren = [];
        foreach ($rows as $pid => $r) { if ($r['parent'] !== 0) { $hasChildren[$r['parent']] = true; } }

        $out = [];
        $seen = [];
        foreach ($rows as $pid => $r) {
            if (isset($hasChildren[$pid])) continue;          // container: not a destination
            $m   = $r['m'];
            $raw = trim((string)($m['p_dynamic_address'] ?? ''));
            if ($raw === '' || $raw === '#' || $raw === '0' || $raw === '/'
                || stripos($raw, 'javascript:') === 0) continue;

            $url = makeAbsolutePath($raw);
            if (isset($seen[$url])) continue;                 // two rows, one page: first wins
            $seen[$url] = true;

            // Ancestor path from whatever is present, with a visited-set: nothing in
            // the schema forbids a p_parent_id cycle.
            $trail = [];
            $cur = $r['parent'];
            $guard = [];
            while ($cur > 0 && isset($rows[$cur]) && !isset($guard[$cur])) {
                $guard[$cur] = true;
                array_unshift($trail, trim((string)$rows[$cur]['m']['p_title']));
                $cur = $rows[$cur]['parent'];
            }

            $entry = [
                't' => trim((string)$m['p_title']),
                'u' => $url,
                'p' => implode(' / ', $trail),
                'i' => $pid,
                'n' => !empty($m['open_new_tab']) ? 1 : 0,
            ];
            // Admin-entered synonyms (menus.search_keywords) -- another language's
            // words, and how "Role Permissions" gets to match "access". Only emitted
            // when set, so the payload does not grow for rows without one.
            $kw = trim((string)($m['search_keywords'] ?? ''));
            if ($kw !== '') { $entry['k'] = $kw; }
            $out[] = $entry;
        }
        usort($out, function ($a, $b) { return strcasecmp($a['t'], $b['t']); });
        return $out;
    }

    /**
     * The top-bar trigger only. The overlay MUST NOT be emitted here: .ds-topbar is
     * position:sticky with a z-index, i.e. a stacking context, so an overlay inside
     * it competes at the bar's z-index rather than its own -- the rail (z-40) and the
     * page's own z-50 modals would paint over it. Worse, at the cramped breakpoint
     * .ds-content carries will-change:transform, which makes it the containing block
     * for position:fixed descendants, so the full-screen box would measure the
     * scrolled content box instead of the viewport and paint off-screen while
     * body.ds-search-open froze the page. Call renderMenuSearchOverlay() before </body>.
     */
    function renderMenuSearch($tree) {
        $GLOBALS['dsSearchIndex'] = buildMenuSearchIndex($tree);
        if (empty($GLOBALS['dsSearchIndex'])) return;
        ?>
        <button type="button" class="ds-search-trigger" onclick="dsSearchOpen()"
                aria-label="Search menus" title="Search menus (Ctrl+K)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <span class="ds-search-trigger-lbl">Search menus</span>
            <kbd class="ds-search-kbd">Ctrl K</kbd>
        </button>

        <?php
    }

    /** The overlay, the index payload and the behaviour. Call once, just before </body>. */
    function renderMenuSearchOverlay() {
        $index = $GLOBALS['dsSearchIndex'] ?? [];
        if (empty($index)) return;
        ?>
        <div class="ds-search-overlay" id="ds-search-overlay" hidden>
            <div class="ds-search-backdrop" onclick="dsSearchClose()"></div>
            <div class="ds-search-box" role="dialog" aria-modal="true" aria-label="Search menus">
                <div class="ds-search-field">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input type="text" id="ds-search-input" name="menu-search" autocomplete="off" data-lpignore="true" data-1p-ignore spellcheck="false"
                           placeholder="Search menus" aria-controls="ds-search-results"
                           role="combobox" aria-expanded="true" aria-autocomplete="list">
                    <button type="button" class="ds-search-esc" onclick="dsSearchClose()" aria-label="Close">Esc</button>
                </div>
                <div class="ds-search-results" id="ds-search-results" role="listbox" aria-label="Results"></div>
                <div class="ds-search-foot">
                    <span><kbd>&uarr;</kbd><kbd>&darr;</kbd> move</span>
                    <span><kbd>&crarr;</kbd> open</span>
                    <span><kbd>Esc</kbd> close</span>
                </div>
            </div>
        </div>

        <?php
          // If a title ever carries malformed UTF-8, json_encode returns false and the
          // tag would be empty -- JSON.parse throws, the catch sets INDEX = [], and
          // search silently finds nothing with no error anywhere. Emit a valid empty
          // array and log instead, so a broken index is visible rather than quiet.
          $indexJson = json_encode($index, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
          if ($indexJson === false) {
              error_log('menu_search: index encode failed - ' . json_last_error_msg());
              $indexJson = '[]';
          }
        ?>
        <script type="application/json" id="ds-search-index"><?= $indexJson ?></script>
        <script>
        (function () {
          var INDEX = [];
          try { INDEX = JSON.parse(document.getElementById('ds-search-index').textContent) || []; } catch (e) { INDEX = []; }

          var overlay = document.getElementById('ds-search-overlay');
          var input   = document.getElementById('ds-search-input');
          var results = document.getElementById('ds-search-results');
          var rows = [], cursor = -1;

          var RECENT_KEY = 'ds_menu_recent_' + <?= (int)($_SESSION['userId'] ?? 0) ?>, RECENT_MAX = 6;
          function recentIds() {
            try { return JSON.parse(localStorage.getItem(RECENT_KEY)) || []; } catch (e) { return []; }
          }
          function pushRecent(pid) {
            try {
              var r = recentIds().filter(function (x) { return x !== pid; });
              r.unshift(pid);
              localStorage.setItem(RECENT_KEY, JSON.stringify(r.slice(0, RECENT_MAX)));
            } catch (e) {}   // private window or blocked storage: recents are a nicety
          }

          // ---- menu-search: ranking -- start ----
          function norm(s) { return (s || '').toLowerCase(); }

          // Predictable beats clever: rank by WHERE the match lands, not a fuzzy score.
          // A keyword written "!word" pins its page: the answer to exactly that word, ranked as its exact title (when
          // several pages tie on a title prefix, the alphabet would otherwise pick the first). A plain keyword never
          // pins, so a pin moves nothing but its own word.
          function score(entry, q) {
            var t = norm(entry.t), p = norm(entry.p), k = norm(entry.k);
            if (t === q) return 0;
            if (k && (' ' + k.replace(/[\s,]+/g, ' ') + ' ').indexOf(' !' + q + ' ') > -1) return 0;
            if (t.indexOf(q) === 0) return 1;
            if (t.indexOf(' ' + q) > -1) return 2;
            if (t.indexOf(q) > -1) return 3;
            if (k && k.indexOf(q) > -1) return 4;   // admin-entered synonym (search_keywords)
            if (p.indexOf(q) > -1) return 5;        // matched the parent path, not the item
            return -1;
          }

          // Best rank first; a tie goes by the alphabet.
          function byRank(a, b) { return a.s - b.s || a.e.t.localeCompare(b.e.t); }
          // ---- menu-search: ranking -- end ----

          function search(q) {
            q = norm(q).trim();
            if (!q) {
              var byId = {};
              INDEX.forEach(function (e) { byId[e.i] = e; });
              var recents = recentIds().map(function (i) { return byId[i]; }).filter(Boolean);
              return { rows: recents, heading: recents.length ? 'Recent' : '' };
            }
            var hits = [];
            INDEX.forEach(function (e) {
              var s = score(e, q);
              if (s > -1) hits.push({ e: e, s: s });
            });
            hits.sort(byRank);
            return { rows: hits.slice(0, 40).map(function (h) { return h.e; }), heading: '' };
          }

          function render(q) {
            var res = search(q);
            rows = res.rows;
            cursor = rows.length ? 0 : -1;
            results.textContent = '';

            if (!rows.length) {
              var empty = document.createElement('div');
              empty.className = 'ds-search-empty';
              empty.textContent = q ? 'No menu matches that.' : 'Start typing to find a page.';
              results.appendChild(empty);
              return;
            }
            if (res.heading) {
              var h = document.createElement('div');
              h.className = 'ds-search-heading';
              h.textContent = res.heading;
              results.appendChild(h);
            }
            rows.forEach(function (e, i) {
              // Built with textContent throughout: a menu title is admin-entered
              // text and must never be parsed as markup here.
              var a = document.createElement('a');
              a.className = 'ds-search-row' + (i === 0 ? ' on' : '');
              a.href = e.u;
              a.setAttribute('role', 'option');
              a.setAttribute('aria-selected', i === 0 ? 'true' : 'false');
              if (e.n) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
              var t = document.createElement('span');
              t.className = 'ds-search-row-t';
              t.textContent = e.t;
              a.appendChild(t);
              if (e.p) {
                var p = document.createElement('span');
                p.className = 'ds-search-row-p';
                p.textContent = e.p;
                a.appendChild(p);
              }
              a.addEventListener('click', function () {
                pushRecent(e.i);
                // target=_blank means the page never unloads, so nothing else would
                // ever close the overlay or release body.ds-search-open.
                if (e.n) dsSearchClose();
              });
              a.addEventListener('mousemove', function () { if (i !== cursor) move(i - cursor); });
              results.appendChild(a);
            });
          }

          function move(delta) {
            if (!rows.length) return;
            var els = results.querySelectorAll('.ds-search-row');
            if (els[cursor]) { els[cursor].classList.remove('on'); els[cursor].setAttribute('aria-selected', 'false'); }
            cursor = (cursor + delta + rows.length) % rows.length;
            var el = els[cursor];
            if (el) {
              el.classList.add('on');
              el.setAttribute('aria-selected', 'true');
              el.scrollIntoView({ block: 'nearest' });
            }
          }

          function launch() {
            if (cursor < 0 || !rows[cursor]) return;
            var e = rows[cursor];
            pushRecent(e.i);
            if (e.n) { window.open(e.u, '_blank', 'noopener'); dsSearchClose(); }
            else { window.location.href = e.u; }
          }

          window.dsSearchOpen = function () {
            // footer.php's drawer keeps a focusin net that pulls focus back into the
            // rail; with the drawer open our input.focus() would be yanked and the
            // overlay left up but unusable behind the z-40 rail.
            if (typeof dsCloseDrawer === 'function'
                && document.getElementById('ds-shell')
                && document.getElementById('ds-shell').classList.contains('ds-drawer-open')) {
              dsCloseDrawer();
            }
            overlay.hidden = false;
            document.body.classList.add('ds-search-open');
            input.value = '';
            render('');
            input.focus();
          };
          window.dsSearchClose = function () {
            if (overlay.hidden) return;
            overlay.hidden = true;
            document.body.classList.remove('ds-search-open');
            var trigger = document.querySelector('.ds-search-trigger');
            if (trigger) trigger.focus();   // otherwise Tab restarts from the document top
          };

          input.addEventListener('input', function () { render(input.value); });
          input.addEventListener('keydown', function (ev) {
            if (ev.key === 'ArrowDown')      { ev.preventDefault(); move(1); }
            else if (ev.key === 'ArrowUp')   { ev.preventDefault(); move(-1); }
            else if (ev.key === 'Enter')     { ev.preventDefault(); launch(); }
            // stopPropagation: pages that include header.php may also bind a
            // document-level Escape of their own.
            else if (ev.key === 'Escape')    { ev.preventDefault(); ev.stopPropagation(); dsSearchClose(); }
          });

          // Ctrl/Cmd+K only. Deliberately NOT a bare "/": barcode wedge scanners
          // type at machine speed, and a slash inside a barcode payload opening a
          // modal mid-scan is not a bug you debug remotely.
          document.addEventListener('keydown', function (ev) {
            if ((ev.ctrlKey || ev.metaKey) && (ev.key === 'k' || ev.key === 'K')) {
              ev.preventDefault();
              if (overlay.hidden) { dsSearchOpen(); } else { dsSearchClose(); }
            }
          });
        })();
        </script>
        <?php
    }
}
