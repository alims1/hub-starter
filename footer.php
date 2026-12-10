    </main>

    <?php if (!($useV2Login ?? false) && empty($hubEmbed)): /* the sign-in page carries its own footnote; a page in a popup has none */ ?>
    <!-- Footer -->
    <footer class="bg-gray-800 text-gray-400 py-4 mt-auto">
        <div class="max-w-7xl mx-auto px-4 text-center text-sm">
            &copy; <?php echo date('Y'); ?> <?= htmlspecialchars(APP_NAME) ?>. All rights reserved.
        </div>
    </footer>
    <?php endif; ?>

    <!-- Service Worker Registration -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register(<?= json_encode(hub_url('sw.js'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)
                    .then(registration => {
                        console.log('SW registered:', registration.scope);
                    })
                    .catch(error => {
                        console.log('SW registration failed:', error);
                    });
            });
        }
    </script>
    <?php if (($useV2Shell ?? false)): /* close .ds-content + .ds-shell, add drawer toggle */ ?>
      </div></div>
      <script>
        // ===== v2 adaptive push-drawer: open/close on #ds-shell.ds-drawer-open =====
        (function(){
          var shell = document.getElementById('ds-shell');
          var rail  = document.getElementById('ds-rail');
          var content = document.querySelector('.ds-content');
          var ham   = document.querySelector('.ds-hamburger');
          if(!shell || !rail || !content){ window.dsOpenDrawer=function(){}; window.dsCloseDrawer=function(){}; return; }
          var mqCramped = window.matchMedia('(max-width: 820px), (max-height: 600px) and (orientation: landscape)');
          var scrollY = 0;
          function lock(on){
            var html = document.documentElement;
            if(on){ scrollY = window.scrollY || window.pageYOffset || 0; html.classList.add('ds-drawer-locked'); document.body.style.top = (-scrollY)+'px'; }
            else { html.classList.remove('ds-drawer-locked'); document.body.style.top=''; window.scrollTo(0, scrollY); }
          }
          function isOpen(){ return shell.classList.contains('ds-drawer-open'); }
          // Visible focusable elements inside the drawer (skips collapsed/hidden rows).
          function focusables(){
            return Array.prototype.slice.call(
              rail.querySelectorAll('a[href],button:not([disabled]),select:not([disabled]),input:not([disabled]),[tabindex]:not([tabindex="-1"])')
            ).filter(function(el){ return el.offsetParent !== null && getComputedStyle(el).visibility !== 'hidden'; });
          }
          // Settle to open/closed. If a drag left inline transforms, a forced reflow commits
          // that dragged position as the transition's START frame, so the slide animates FROM
          // where the finger let go (no jump-back to 0) before the class governs the rest state.
          function settle(open){
            shell.classList.remove('ds-swiping');
            void shell.offsetWidth;                       // flush: lock in the current (possibly dragged) transform
            rail.style.transform=''; content.style.transform='';
            shell.classList.toggle('ds-drawer-open', open);
            lock(open);
            if(ham) ham.setAttribute('aria-expanded', open ? 'true' : 'false');
          }
          window.dsDrawerOpen = function(){
            settle(true);
            var f = focusables()[0]; if(f){ try{ f.focus(); }catch(_){} }
          };
          window.dsDrawerClose = function(){
            settle(false);
            if(ham){ try{ ham.focus(); }catch(_){} }
          };
          window.dsOpenDrawer  = function(){ if(mqCramped.matches) window.dsDrawerOpen(); };
          window.dsCloseDrawer = function(){ window.dsDrawerClose(); };
          document.addEventListener('keydown', function(e){ if(e.key==='Escape' && isOpen()) window.dsDrawerClose(); });
          mqCramped.addEventListener('change', function(){ if(!mqCramped.matches && isOpen()) window.dsDrawerClose(); });
          window.__dsDrawer = { shell:shell, rail:rail, content:content, ham:ham, mq:mqCramped, isOpen:isOpen, focusables:focusables };
        })();
        // ===== v2 push-drawer: touch gestures (edge-open / swipe-close) =====
        (function(){
          var d = window.__dsDrawer; if(!d) return;
          var shell=d.shell, rail=d.rail, content=d.content, mq=d.mq;
          var cs = getComputedStyle(shell);
          function drawerW(){ return parseInt(cs.getPropertyValue('--ds-drawer-w'),10) || 264; }
          function edgeZone(){ return parseInt(cs.getPropertyValue('--ds-edge-zone'),10) || 24; }
          var startX=0, startY=0, lastX=0, lastT=0, vx=0, dragging=false, decided=false, opening=false;
          function onStart(e){
            if(!mq.matches || e.touches.length>1) return;
            if(e.target.closest('[data-no-swipe]')) return;
            var t=e.touches[0], openNow=d.isOpen();
            if(!openNow && t.clientX > edgeZone()) return;   // open only from the left edge
            startX=lastX=t.clientX; startY=t.clientY; lastT=e.timeStamp;
            dragging=true; decided=false; opening=!openNow; vx=0;
          }
          function onMove(e){
            if(!dragging) return;
            var t=e.touches[0], dx=t.clientX-startX, dy=t.clientY-startY;
            if(!decided){
              if(Math.abs(dx)<8 && Math.abs(dy)<8) return;
              if(Math.abs(dy)>Math.abs(dx)){ dragging=false; return; }  // vertical intent -> let the page scroll
              decided=true; shell.classList.add('ds-swiping');
            }
            e.preventDefault();
            var w=drawerW(), base=opening?0:w;
            var pos=Math.max(0, Math.min(w, base+dx));        // content X in [0..w]
            content.style.transform='translateX('+pos+'px)';
            rail.style.transform='translateX('+(pos-w)+'px)'; // rail X in [-w..0]
            vx=(t.clientX-lastX)/Math.max(1,(e.timeStamp-lastT));
            lastX=t.clientX; lastT=e.timeStamp;
          }
          function onEnd(){
            if(!dragging){ return; } dragging=false;
            if(!decided){ return; }
            var w=drawerW();
            var m=content.style.transform.match(/-?[\d.]+/);
            var pos=m?parseFloat(m[0]):0;
            var settleOpen = (Math.abs(vx)>0.3) ? (vx>0) : (pos > w*0.4);
            requestAnimationFrame(function(){ settleOpen ? window.dsDrawerOpen() : window.dsDrawerClose(); });
          }
          document.addEventListener('touchstart', onStart, {passive:true});
          document.addEventListener('touchmove',  onMove,  {passive:false});
          document.addEventListener('touchend',   onEnd,   {passive:true});
          document.addEventListener('touchcancel',onEnd,   {passive:true});
        })();

        // ===== v2 push-drawer: keep Tab focus inside the open drawer =====
        (function(){
          var d = window.__dsDrawer; if(!d || !d.focusables) return;
          // wrap Tab/Shift+Tab at the visible boundaries
          document.addEventListener('keydown', function(e){
            if(e.key !== 'Tab' || !d.isOpen()) return;
            var f = d.focusables(); if(!f.length){ e.preventDefault(); return; }
            var first=f[0], last=f[f.length-1], a=document.activeElement;
            if(e.shiftKey && a===first){ e.preventDefault(); last.focus(); }
            else if(!e.shiftKey && a===last){ e.preventDefault(); first.focus(); }
          });
          // safety net: if focus escapes the open drawer (e.g. to the top-bar hamburger), pull it back
          document.addEventListener('focusin', function(e){
            if(!d.isOpen() || d.rail.contains(e.target)) return;
            var f = d.focusables(); if(f.length) f[0].focus();
          });
        })();

        function dsToggleGroup(btn){
          var sec=btn.closest('.ds-rail-section'); if(!sec) return;
          sec.classList.toggle('ds-collapsed');   // in-session only; not persisted (resets on reload)
        }
        function dsToggleSub(btn){
          var sec=btn.closest('.ds-rail-subsection'); if(!sec) return;
          var collapsed = sec.classList.toggle('ds-subcollapsed');   // in-session only, like dsToggleGroup
          btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }
        function dsToggleMini(){
          var sh=document.getElementById('ds-shell'); if(!sh) return;
          sh.classList.toggle('ds-rail-mini');
          sh.classList.remove('ds-rail-peek');   // a peek in progress ends when the rail is pinned either way
          try{localStorage.setItem('ds_mini', sh.classList.contains('ds-rail-mini')?'1':'0');}catch(e){}
        }
        function dsToggleFav(ev, pid){
          ev.preventDefault(); ev.stopPropagation();
          fetch(<?= json_encode(hub_url('fav_toggle.php'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, {
            method:'POST',
            headers:{'X-CSRF-Token': window.DS_CSRF || '', 'Content-Type':'application/x-www-form-urlencoded'},
            body: 'p_id=' + encodeURIComponent(pid)
          }).then(function(r){return r.json();}).then(function(d){
            if(d && d.success) dsApplyFav(pid, d.pinned);
          }).catch(function(){});
        }
        function dsApplyFav(pid, pinned){
          document.querySelectorAll('.ds-star[data-pid="'+pid+'"]').forEach(function(s){
            s.classList.toggle('on', pinned);
            s.title = pinned ? 'Unpin from Favorites' : 'Pin to Favorites';
          });
          var box = document.getElementById('ds-fav-items');
          if(!box) return;
          var clone = box.querySelector('.ds-rail-item[data-pid="'+pid+'"]');
          if(pinned && !clone){
            var home = document.querySelector('.ds-rail-nav .ds-rail-section:not(.ds-fav-section) .ds-rail-item[data-pid="'+pid+'"]');
            if(home){ var c = home.cloneNode(true); c.classList.remove('active'); c.setAttribute('draggable','true'); box.appendChild(c); }
          } else if(!pinned && clone){ clone.remove(); }
          var empty = document.querySelector('.ds-fav-empty');
          if(empty) empty.style.display = box.children.length ? 'none' : 'block';
        }
        function dsFavAfter(box, y){
          var els = Array.prototype.slice.call(box.querySelectorAll('.ds-rail-item:not(.ds-dragging)'));
          var closest = null, closestOffset = -Infinity;
          els.forEach(function(el){ var r = el.getBoundingClientRect(); var o = y - r.top - r.height/2; if(o < 0 && o > closestOffset){ closestOffset = o; closest = el; } });
          return closest;
        }
        function dsSaveFavOrder(){
          var box = document.getElementById('ds-fav-items'); if(!box) return;
          var ids = Array.prototype.slice.call(box.querySelectorAll('.ds-rail-item')).map(function(el){ return el.dataset.pid; });
          if(!ids.length) return;
          fetch(<?= json_encode(hub_url('fav_reorder.php'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, {
            method:'POST',
            headers:{'X-CSRF-Token': window.DS_CSRF || '', 'Content-Type':'application/x-www-form-urlencoded'},
            body: ids.map(function(p){ return 'order[]=' + encodeURIComponent(p); }).join('&')
          }).catch(function(){});
        }
        (function(){
          var box = document.getElementById('ds-fav-items'); if(!box) return;
          var dragEl = null;
          box.addEventListener('dragstart', function(e){ var it = e.target.closest('.ds-rail-item'); if(!it) return; dragEl = it; it.classList.add('ds-dragging'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', it.dataset.pid || ''); } catch(_){} });
          box.addEventListener('dragover', function(e){ if(!dragEl) return; e.preventDefault(); var after = dsFavAfter(box, e.clientY); if(after == null) box.appendChild(dragEl); else box.insertBefore(dragEl, after); });
          box.addEventListener('drop', function(e){ e.preventDefault(); });
          box.addEventListener('dragend', function(){ if(dragEl){ dragEl.classList.remove('ds-dragging'); dragEl = null; dsSaveFavOrder(); } });
        })();
        (function(){
          try{
            var sh=document.getElementById('ds-shell');
            if(sh && localStorage.getItem('ds_mini')==='1') sh.classList.add('ds-rail-mini');
            // Group open/close is intentionally NOT restored — every load starts with all
            // top menus collapsed; opening one lasts only until the next reload.
          }catch(e){}
        })();
        // ===== rail hover-peek: while the rail is collapsed (ds-rail-mini) and a mouse rests on it,
        //       ui-v2.css .ds-rail-peek slides the full-width rail out over the page. The enter
        //       delay stops a pointer sweeping past the edge from flashing it open; the leave delay
        //       lets it cross the gap to a label. Touch devices never match the media query, and
        //       the mobile drawer is left alone. Tab-focus into the rail peeks too. =====
        (function(){
          var sh=document.getElementById('ds-shell'), rail=document.getElementById('ds-rail'); if(!sh||!rail) return;
          var mq=window.matchMedia('(min-width: 821px) and (min-height: 601px) and (hover: hover) and (pointer: fine)');
          var openT=null, closeT=null;
          function canPeek(){ return mq.matches && sh.classList.contains('ds-rail-mini') && !sh.classList.contains('ds-drawer-open'); }
          function show(){ if(canPeek()) sh.classList.add('ds-rail-peek'); }
          function hide(){ sh.classList.remove('ds-rail-peek'); }
          function armOpen(){ clearTimeout(closeT); closeT=null; if(!openT) openT=setTimeout(function(){ openT=null; show(); }, 180); }
          function armClose(){ clearTimeout(openT); openT=null; if(!closeT) closeT=setTimeout(function(){ closeT=null; hide(); }, 280); }
          rail.addEventListener('mouseenter', armOpen);
          rail.addEventListener('mouseleave', armClose);
          rail.addEventListener('focusin', function(){ clearTimeout(closeT); closeT=null; show(); });
          rail.addEventListener('focusout', function(e){ if(!rail.contains(e.relatedTarget)) armClose(); });
          document.addEventListener('keydown', function(e){ if(e.key==='Escape'){ clearTimeout(openT); openT=null; hide(); } });
        })();
      </script>
    <?php endif; ?>
<?php
  // Menu-search overlay, deliberately at body level: header.php only renders the
  // trigger. .ds-topbar is a stacking context and .ds-content carries
  // will-change:transform when cramped, either of which would trap a fixed overlay.
  if (($useV2Shell ?? false) && function_exists('renderMenuSearchOverlay')) {
      renderMenuSearchOverlay();
  }
?>
<!-- Installed app (no browser back button): a same-site link that would open a
     new tab opens in a popup with a close button instead. Only plain clicks;
     never a download; never a click the page already handled; other sites open
     the way the device opens them. One popup per app window, so popups never
     stack: the page shown in the popup runs this script too, so it hands its
     new-tab links to the window that owns the popup, which shows them in place
     of what it showed, and the bar names the page shown. So a new-tab link
     pressed on the page in the popup replaces that page, typing and all; the
     browser asks first only where the page guards its typing with beforeunload.
     Only a page load renames the bar: a page that moves between its own views
     without one (a "#" route) keeps the name it loaded with. -->
<script>
(function () {
    var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
        || window.navigator.standalone === true;
    var box = null, frame = null, label = null, expect = null;
    /** The window a new-tab link opens in: the highest one up the frame chain that has a popup (this page is in the
     *  popup, or in a same-origin frame of an app page), else this one. A parent from another site stops the climb. */
    function host() {
        var h = window;
        try {
            for (var w = window; w.parent && w.parent !== w; ) { w = w.parent; if (w.hubTabPopup) h = w; }
        } catch (_) { /* another site's window: no further */ }
        return h;
    }
    /** The popup page's name: its own <title> (header.php gives every page the same one), else its first h1, else the
     *  menu item the rail marks as this page (rail.php: .active, with the menu's words as its title); '' for none. */
    function pageName(d) {
        if (!d || !d.body) return '';
        var t = (d.title || '').trim();
        if (t !== '' && t !== <?= json_encode(APP_NAME, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>) return t;
        var h = d.querySelector('h1');
        var n = h ? (h.textContent || '').replace(/\s+/g, ' ').trim() : '';
        if (n !== '') return n;
        var r = d.querySelector('a.ds-rail-item.active[title]');
        return r ? (r.getAttribute('title') || '').replace(/\s+/g, ' ').trim() : '';
    }
    function close() {
        if (!box || box.style.display === 'none') return;
        box.style.display = 'none';
        expect = null;
        frame.src = 'about:blank';
        document.body.style.overflow = '';
    }
    function open(href, title) {
        if (!box) {
            var wrap = document.createElement('div');
            wrap.innerHTML = '<div id="hub-tab-popup" role="dialog" aria-modal="true" style="position:fixed;inset:0;z-index:4000;display:none;flex-direction:column;background:#0f172a;">'
                + '<div style="display:flex;align-items:center;gap:10px;padding:8px 10px 8px 16px;background:#1e293b;color:#fff;">'
                + '<span class="hub-tab-title" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:600;"></span>'
                + '<button type="button" aria-label="Close" style="width:44px;height:44px;border-radius:999px;border:0;background:rgba(255,255,255,.16);color:#fff;font-size:26px;line-height:1;cursor:pointer;">&times;</button>'
                + '</div><iframe title="Page" style="flex:1;width:100%;border:0;background:#fff;"></iframe></div>';
            box = wrap.firstChild;
            document.body.appendChild(box);
            frame = box.querySelector('iframe');
            label = box.querySelector('.hub-tab-title');
            box.querySelector('button').addEventListener('click', close);
            // A load of exactly the address a link named shows that page under the link's words. Any other load (a link,
            // the menu or a form inside the popup, and a redirect or an address the page rewrites as it loads) names the
            // page it shows; another site's page cannot be read, so the words stay. The address is kept, not a yes/no: a
            // hand-off that differs only after "#" loads nothing, and a yes/no left set would have kept the link's words
            // over the next page.
            frame.addEventListener('load', function () {
                var d = null, at = '';
                try { d = frame.contentDocument; at = d ? d.location.href : ''; } catch (_) { d = null; }
                if (at === 'about:blank') return;   // close() blanking the frame
                var named = at !== '' && at === expect;
                expect = null;
                if (named) return;
                var name = pageName(d);
                if (name !== '') label.textContent = name.slice(0, 80);
            });
        }
        label.textContent = title;
        expect = href;
        frame.src = href;
        box.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        box.querySelector('button').focus();
    }
    if (standalone) window.hubTabPopup = { open: open, close: close };
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest ? e.target.closest('a[target="_blank"]') : null;
        if (!a || a.hasAttribute('download') || !a.getAttribute('href')) return;
        var url;
        try { url = new URL(a.getAttribute('href'), window.location.href); } catch (_) { return; }
        if (url.origin !== window.location.origin) return;
        var h = host();
        if (h === window && !standalone) return;
        e.preventDefault();
        var title = (a.textContent || '').trim().slice(0, 80) || 'Page';
        if (h === window) open(url.href, title); else h.hubTabPopup.open(url.href, title);
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
</script>
</body>
</html>
