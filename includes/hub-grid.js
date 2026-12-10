/*
 * hub-grid — shared data-grid behaviour. Auto-loaded by header.php.
 *
 * Gives every grid the things that were previously re-implemented per page:
 * sortable headers, per-column filters, global search, collapsible groups,
 * expandable detail rows, filter-aware totals, a column chooser and CSV export.
 * New pages get it for free instead of hand-rolling a subset of it.
 *
 * Pairs with includes/hub_grid.php (renderer) and includes/hub-grid.css.
 * No build step and no dependencies, matching includes/ui.js.
 *
 * SCOPE: filtering and sorting are CLIENT-SIDE. That is right for the
 * hundreds-to-low-thousands of rows internal pages usually render. For a table
 * of tens of thousands of rows paginate server-side and use this
 * only for presentation — do not lazily point it at an unbounded query.
 */
(function () {
    'use strict';

    function text(el) {
        return (el.getAttribute('data-sort-value') !== null
            ? el.getAttribute('data-sort-value') : el.textContent).trim();
    }

    function cmp(a, b, type) {
        if (type === 'number') {
            var x = parseFloat(a.replace(/[^0-9.eE+-]/g, '')),
                y = parseFloat(b.replace(/[^0-9.eE+-]/g, ''));
            x = isNaN(x) ? -Infinity : x; y = isNaN(y) ? -Infinity : y;
            return x < y ? -1 : x > y ? 1 : 0;
        }
        if (type === 'date') {
            return (Date.parse(a) || 0) - (Date.parse(b) || 0);
        }
        return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
    }

    // A detail panel must span the columns that are actually RENDERED.
    // CSS display:none takes a cell out of the table's column tracks, so a
    // colspan counted from row.cells -- which still holds the hidden ones --
    // makes the table grow back to the full track count and strands a blank
    // gutter beside the data. Covers both ways a cell disappears: the mobile
    // hgrid-hide-sm rules and the column chooser's hidden attribute.
    function visibleCellCount(row) {
        var n = 0;
        Array.prototype.forEach.call(row.cells, function (c) {
            if (!c.hidden && getComputedStyle(c).display !== 'none') n++;
        });
        return n || row.cells.length;
    }

    // Re-spans every open detail panel in a grid. Cheap: it walks only the
    // detail rows, and there is at most one open on the scheduling screens.
    function respanDetails(grid) {
        if (!grid || !grid.tbody) return;
        Array.prototype.forEach.call(grid.tbody.rows, function (r) {
            if (!r.classList.contains('hgrid-detail') || !r.cells.length) return;
            var p = r.previousElementSibling;
            if (p && p.cells.length) r.cells[0].colSpan = visibleCellCount(p);
        });
    }

    function Grid(root) {
        this.root  = root;
        this.table = root.querySelector('table.hgrid');
        if (!this.table) return;
        this.tbody = this.table.tBodies[0];
        this.groupBy = root.getAttribute('data-group-by') || '';
        // Lazy grids have no detail markup until a row is first opened: the
        // page fills the panel in response to 'hgrid:expand'. Single grids keep
        // at most one row open, matching the scheduling screens' behaviour.
        this.searchSel = root.getAttribute('data-search-external') || '';
        this.lazy   = root.getAttribute('data-hgrid-lazy') === '1';
        this.single = root.getAttribute('data-hgrid-single') === '1';
        this.bind();
        this.apply();
    }

    // Only the real records: not group headers, not expansion panels. Counting
    // detail rows as records would inflate "N records", and letting them match
    // a filter would hide rows on the strength of text the user cannot see.
    // The search box is either the one the grid rendered or one the page owns
    // elsewhere on the document -- resolved each time, because a page that
    // re-renders may have replaced it.
    Grid.prototype.searchBox = function () {
        return this.searchSel ? document.querySelector(this.searchSel)
                              : this.root.querySelector('.hgrid-search');
    };

    Grid.prototype.dataRows = function () {
        return Array.prototype.filter.call(this.tbody.rows, function (r) {
            return !r.classList.contains('hgrid-group') && !r.classList.contains('hgrid-detail');
        });
    };

    Grid.prototype.detailOf = function (row) {
        var n = row.nextElementSibling;
        return (n && n.classList.contains('hgrid-detail')) ? n : null;
    };

    Grid.prototype.bind = function () {
        var self = this;

        Array.prototype.forEach.call(this.table.querySelectorAll('th.hgrid-sortable'), function (th) {
            th.addEventListener('click', function (e) {
                if (e.target.tagName === 'INPUT') return;   // the filter row lives inside thead
                self.sort(th);
            });
        });

        Array.prototype.forEach.call(this.root.querySelectorAll('.hgrid-filter, .hgrid-search'), function (inp) {
            inp.addEventListener('input', function () { self.apply(); });
        });
        var ext = this.searchSel ? this.searchBox() : null;
        if (ext) {
            // The external box outlives re-renders of the grid, so the listener
            // would stack up on every init. Mark it and bind once.
            if (ext.getAttribute('data-hgrid-bound') !== '1') {
                ext.setAttribute('data-hgrid-bound', '1');
                ext.addEventListener('input', function () {
                    Array.prototype.forEach.call(document.querySelectorAll('.hgrid-wrap'), function (w) {
                        if (w.__hgrid && w.__hgrid.searchSel && w.__hgrid.searchBox() === ext) w.__hgrid.apply();
                    });
                });
            }
        }

        // Group collapse + row expansion
        this.tbody.addEventListener('click', function (e) {
            var gr = e.target.closest ? e.target.closest('tr.hgrid-group') : null;
            if (gr) { self.toggleGroup(gr); return; }
            // Never hijack a click meant for a control or link inside the row.
            if (e.target.closest && e.target.closest('input,select,textarea,button,a,label')) return;
            var pr = e.target.closest ? e.target.closest('tr.hgrid-parent') : null;
            if (pr) self.toggleRow(pr);
        });

        var ft = this.root.querySelector('[data-hgrid-action="toggle-filters"]');
        if (ft) ft.addEventListener('click', function () {
            var row = self.table.querySelector('tr.hgrid-filters');
            if (!row) return;
            var show = row.hasAttribute('hidden');
            if (show) { row.removeAttribute('hidden'); } else {
                row.setAttribute('hidden', '');
                Array.prototype.forEach.call(row.querySelectorAll('input'), function (i) { i.value = ''; });
                self.apply();
            }
            ft.setAttribute('aria-pressed', show ? 'true' : 'false');
        });

        var ex = this.root.querySelector('[data-hgrid-action="export"]');
        if (ex) ex.addEventListener('click', function () { self.exportCsv(); });

        var cb = this.root.querySelector('[data-hgrid-action="columns"]');
        if (cb) cb.addEventListener('click', function (e) {
            e.stopPropagation();
            var m = self.root.querySelector('.hgrid-cols-menu');
            if (m) m.hidden = !m.hidden;
        });
        document.addEventListener('click', function () {
            var m = self.root.querySelector('.hgrid-cols-menu');
            if (m && !m.hidden) m.hidden = true;
        });
        var menu = this.root.querySelector('.hgrid-cols-menu');
        if (menu) {
            menu.addEventListener('click', function (e) { e.stopPropagation(); });
            Array.prototype.forEach.call(menu.querySelectorAll('input[type=checkbox]'), function (chk) {
                chk.addEventListener('change', function () { self.toggleColumn(+chk.value, chk.checked); });
            });
        }
    };

    // Build the detail row for a lazy grid the first time it is needed. Grids
    // that render panels server-side already have one and never reach here.
    Grid.prototype.ensureDetail = function (row) {
        var d = this.detailOf(row);
        if (d || !this.lazy) return d;
        d = document.createElement('tr');
        d.className = 'hgrid-detail';
        if (row.dataset.group !== undefined) d.dataset.group = row.dataset.group;
        var td = document.createElement('td');
        // Spans only the columns actually on screen. A count taken from
        // row.cells would include the ones display:none has removed from the
        // table's column tracks, which pushes the table back out to the full
        // track count and leaves the data crushed into the left of a phone.
        td.colSpan = visibleCellCount(row);
        td.innerHTML = '<div class="hgrid-detail-loading">Loading…</div>';
        d.appendChild(td);
        row.parentNode.insertBefore(d, row.nextSibling);
        return d;
    };

    Grid.prototype.toggleRow = function (row) {
        if (row.getAttribute('data-expanded') === '1') {
            row.setAttribute('data-expanded', '0');
            this.apply();
            return;
        }
        if (this.single) {
            this.dataRows().forEach(function (r) {
                if (r !== row) r.setAttribute('data-expanded', '0');
            });
        }
        row.setAttribute('data-expanded', '1');
        var d = this.ensureDetail(row);
        this.apply();
        if (!d || !this.lazy || d.getAttribute('data-loaded') === '1') return;
        // Fired once per row. A page whose fetch fails calls detail.reload() so
        // the next open retries -- otherwise one blip strands the panel on an
        // error message until a full page reload.
        d.setAttribute('data-loaded', '1');
        this.root.dispatchEvent(new CustomEvent('hgrid:expand', {
            bubbles: true,
            detail: {
                row:    row,
                panel:  d.cells[0],
                grid:   this,
                reload: function () { d.removeAttribute('data-loaded'); }
            }
        }));
    };

    Grid.prototype.sort = function (th) {
        var idx  = th.cellIndex,
            type = th.getAttribute('data-sort-as') || 'text',
            cur  = th.getAttribute('data-sort-dir'),
            // First click on a number or date opens DESCENDING — for money and
            // counts the interesting end is the big one. Text opens ascending.
            dir  = cur ? (cur === 'asc' ? 'desc' : 'asc')
                       : ((type === 'number' || type === 'date') ? 'desc' : 'asc');

        Array.prototype.forEach.call(this.table.querySelectorAll('th'), function (o) {
            if (o !== th) o.removeAttribute('data-sort-dir');
        });
        th.setAttribute('data-sort-dir', dir);

        // Sorting a grouped grid sorts WITHIN each group — flattening to one
        // order would silently discard the grouping the page asked for.
        var self = this, sign = dir === 'asc' ? 1 : -1;
        var pairs = this.dataRows().map(function (r) { return [r, self.detailOf(r)]; });
        pairs.sort(function (a, b) {
            if (a[0].dataset.group !== b[0].dataset.group) return 0;
            return sign * cmp(text(a[0].cells[idx]), text(b[0].cells[idx]), type);
        });

        var frag = document.createDocumentFragment(), seen = {}, groupRows = {};
        Array.prototype.forEach.call(this.tbody.querySelectorAll('tr.hgrid-group'), function (g) {
            groupRows[g.dataset.group] = g;
        });
        pairs.forEach(function (p) {
            var g = p[0].dataset.group || '';
            if (g && !seen[g]) { seen[g] = 1; if (groupRows[g]) frag.appendChild(groupRows[g]); }
            frag.appendChild(p[0]);
            if (p[1]) frag.appendChild(p[1]);      // detail travels with its parent
        });
        this.tbody.appendChild(frag);
        this.apply();
    };

    Grid.prototype.apply = function () {
        var self = this,
            searchEl = this.searchBox(),
            q = searchEl ? searchEl.value.trim().toLowerCase() : '',
            filters = [];
        Array.prototype.forEach.call(this.root.querySelectorAll('.hgrid-filter'), function (inp) {
            var v = inp.value.trim().toLowerCase();
            if (v) filters.push({ idx: +inp.getAttribute('data-col'), v: v });
        });

        var visible = 0, perGroup = {};
        this.dataRows().forEach(function (r) {
            var ok = true;
            // data-search carries text that matches but is not displayed --
            // item numbers behind an order, say. Already lowercased at render.
            if (q && r.textContent.toLowerCase().indexOf(q) === -1
                  && (r.getAttribute('data-search') || '').indexOf(q) === -1) ok = false;
            if (ok) {
                for (var i = 0; i < filters.length; i++) {
                    var c = r.cells[filters[i].idx];
                    if (!c || c.textContent.toLowerCase().indexOf(filters[i].v) === -1) { ok = false; break; }
                }
            }
            r.hidden = !ok;
            // A detail panel shows only when its parent is both visible and
            // expanded, otherwise a filtered-out row leaves an orphan panel.
            var d = self.detailOf(r);
            if (d) d.hidden = !ok || r.getAttribute('data-expanded') !== '1';
            if (ok) { visible++; perGroup[r.dataset.group || ''] = (perGroup[r.dataset.group || ''] || 0) + 1; }
        });

        // A group header with no surviving rows is noise — hide it, and keep
        // its count honest rather than showing the pre-filter total.
        Array.prototype.forEach.call(this.tbody.querySelectorAll('tr.hgrid-group'), function (g) {
            var n = perGroup[g.dataset.group] || 0;
            g.hidden = n === 0;
            var c = g.querySelector('.hgrid-group-count');
            if (c) c.textContent = n === 1 ? '1 record' : n + ' records';
            if (g.getAttribute('data-collapsed') === '1') {
                var cur = g.nextElementSibling;
                while (cur && !cur.classList.contains('hgrid-group')) {
                    cur.hidden = true; cur = cur.nextElementSibling;
                }
            }
        });

        var countEl = this.root.querySelector('.hgrid-count');
        if (countEl) {
            var total = this.dataRows().length;
            countEl.textContent = visible === total
                ? total + (total === 1 ? ' record' : ' records')
                : visible + ' of ' + total + ' records';
        }
        var empty = this.root.querySelector('.hgrid-empty');
        if (empty) empty.hidden = visible !== 0;

        respanDetails(this);
        this.recalcFooter();

        // For anything the page keeps in step with the filter that the grid
        // cannot know about -- stat cards above the table, say. Without it a
        // page's own figures silently describe the unfiltered set.
        this.root.dispatchEvent(new CustomEvent('hgrid:filtered', {
            bubbles: true,
            detail: {
                grid: this,
                rows: this.dataRows().filter(function (r) { return !r.hidden; })
            }
        }));
    };

    // Totals describe what is ON SCREEN. Recomputed from the visible rows on
    // every filter or search change, because a TOTAL still showing the
    // unfiltered sum while the grid shows a subset is a reporting bug — the
    // same family as an export that quietly returns everything.
    Grid.prototype.recalcFooter = function () {
        var foot = this.table.tFoot;
        if (!foot) return;
        var rows = this.dataRows().filter(function (r) { return !r.hidden; });

        var lbl = foot.querySelector('td.hgrid-foot-label[data-label-tpl]');
        if (lbl) {
            lbl.textContent = lbl.getAttribute('data-label-tpl')
                .replace('{count}', rows.length.toLocaleString());
        }
        Array.prototype.forEach.call(foot.querySelectorAll('td.hgrid-agg'), function (td) {
            var idx = td.cellIndex,
                how = td.getAttribute('data-agg') || 'sum',
                fmt = td.getAttribute('data-agg-format') || 'money',
                n = 0, seen = 0;
            rows.forEach(function (r) {
                var c = r.cells[idx];
                if (!c) return;
                var raw = c.getAttribute('data-agg-value');
                var v = parseFloat(raw !== null ? raw : c.textContent.replace(/[^0-9.eE+-]/g, ''));
                if (!isNaN(v)) { n += v; seen++; }
            });
            var out = how === 'count' ? rows.length
                    : how === 'avg'   ? (seen ? n / seen : 0)
                    :                   n;
            // A plain number means "this many decimal places" -- the pages being
            // converted show totals at 0 and 1 dp, which none of the named
            // formats produce.
            var dp = /^[0-6]$/.test(fmt) ? +fmt : null;
            td.textContent = fmt === 'raw' ? String(out)
                : fmt === 'int' ? Math.round(out).toLocaleString()
                : dp !== null ? out.toLocaleString(undefined, { minimumFractionDigits: dp, maximumFractionDigits: dp })
                : out.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        });
    };

    Grid.prototype.toggleGroup = function (gr) {
        var collapsed = gr.getAttribute('data-collapsed') === '1';
        gr.setAttribute('data-collapsed', collapsed ? '0' : '1');
        this.apply();
    };

    Grid.prototype.toggleColumn = function (idx, show) {
        Array.prototype.forEach.call(this.table.querySelectorAll('tr'), function (tr) {
            // Detail rows are a single full-width cell; hiding column N of them
            // would blank the panel.
            if (tr.classList.contains('hgrid-detail') || tr.classList.contains('hgrid-group')) return;
            var c = tr.cells[idx];
            if (c) c.hidden = !show;
        });
        respanDetails(this);
    };

    Grid.prototype.exportCsv = function () {
        // Exports what you can SEE — current filters, current sort, visible
        // columns. An export that quietly returns the unfiltered set is a
        // reporting bug waiting to happen. Detail panels are excluded: they are
        // free-form HTML, not columns.
        var rows = [], head = [];
        Array.prototype.forEach.call(this.table.tHead.rows[0].cells, function (th) {
            if (!th.hidden) head.push(th.textContent.replace(/[⇅▲▼▸]/g, '').trim());
        });
        rows.push(head);

        this.dataRows().forEach(function (r) {
            if (r.hidden) return;
            var line = [];
            Array.prototype.forEach.call(r.cells, function (c) {
                if (c.hidden) return;
                var inp = c.querySelector('input,select,textarea');
                if (inp) {
                    line.push(inp.type === 'checkbox' ? (inp.checked ? '1' : '0') : inp.value);
                } else {
                    line.push(c.textContent.trim().replace(/\s+/g, ' '));
                }
            });
            rows.push(line);
        });

        var foot = this.table.tFoot;
        if (foot && foot.rows.length) {
            var fline = [];
            Array.prototype.forEach.call(foot.rows[0].cells, function (c) {
                if (!c.hidden) fline.push(c.textContent.trim());
            });
            rows.push(fline);
        }

        var csv = rows.map(function (r) {
            return r.map(function (v) { return '"' + String(v).replace(/"/g, '""') + '"'; }).join(',');
        }).join('\r\n');

        var name = (this.root.getAttribute('data-export-name') || 'export') + '_' +
                   new Date().toISOString().slice(0, 10) + '.csv';
        // The BOM keeps Excel from mangling non-ASCII on open.
        var blob = new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = name;
        document.body.appendChild(a); a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
        if (window.showToast) window.showToast('Exported ' + (rows.length - 1) + ' rows', 'success');
    };

    function initAll(scope) {
        Array.prototype.forEach.call((scope || document).querySelectorAll('.hgrid-wrap'), function (el) {
            if (!el.__hgrid) el.__hgrid = new Grid(el);
        });
    }

    // Rotating a phone crosses the 640/768px breakpoints, which changes how
    // many cells are display:none -- so an already-open panel has to be
    // re-spanned or it under-spans the wider table. Debounced, and it walks
    // only grids that exist.
    var respanTimer = null;
    window.addEventListener('resize', function () {
        clearTimeout(respanTimer);
        respanTimer = setTimeout(function () {
            Array.prototype.forEach.call(document.querySelectorAll('.hgrid-wrap'), function (el) {
                if (el.__hgrid) respanDetails(el.__hgrid);
            });
        }, 120);
    });

    // initAll is idempotent and takes a scope, so a grid injected into a modal
    // after page load can be started with HubGrid.init(modalEl).
    window.HubGrid = { init: initAll };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initAll(); });
    } else { initAll(); }
})();
