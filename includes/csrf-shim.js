/*
 * CSRF shim — loaded in <head> by header.php (includes/csrf_head.php) on every hub page.
 *
 * Every signed-in write (POST/PUT/PATCH/DELETE) must carry the session's CSRF token
 * (includes/require_login.inc.php -> csrf_enforce_post()). Pages were written over years
 * with fetch(), XMLHttpRequest, jQuery, sendBeacon and plain forms, so instead of editing
 * each caller this file attaches the token at the source for every SAME-ORIGIN write:
 *   - fetch():         X-CSRF-Token header (unless the caller set one)
 *   - XMLHttpRequest:  X-CSRF-Token header (unless the caller set one)
 *   - sendBeacon():    csrf_token field appended to a FormData body
 *   - <form method=post>: hidden csrf_token input added on submit (and to forms present at
 *                      load), including form.submit() and a button's formmethod="post"
 * Cross-origin requests are left alone. window.HUB_CSRF_TOKEN holds the token for code
 * that builds requests another way.
 *
 * window.HUB_BASE is the folder the app is served from ('' at the web root, '/hub' in a
 * sub-folder), read from <html data-hub-base="..."> which header.php writes. Page scripts
 * build app URLs with it: fetch(HUB_BASE + '/api/thing.php').
 */
(function () {
    window.HUB_BASE = document.documentElement.dataset.hubBase || '';

    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta && meta.getAttribute('content');
    if (!token) return;
    window.HUB_CSRF_TOKEN = token;

    var HEADER = 'X-CSRF-Token';
    var FIELD = 'csrf_token';

    function sameOrigin(url) {
        if (url === undefined || url === null || url === '') return true;
        try { return new URL(String(url), location.href).origin === location.origin; } catch (e) { return false; }
    }
    function isWrite(method) {
        method = String(method || 'GET').toUpperCase();
        return method !== 'GET' && method !== 'HEAD' && method !== 'OPTIONS';
    }

    // ---- fetch -------------------------------------------------------------------
    if (window.fetch) {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            try {
                var isRequest = (typeof Request !== 'undefined') && (input instanceof Request);
                var url = isRequest ? input.url : input;
                var method = (init && init.method) || (isRequest ? input.method : 'GET');
                if (isWrite(method) && sameOrigin(url)) {
                    // A header the caller set is kept, unless it is EMPTY: a page whose token lookup came up
                    // short sends 'X-CSRF-Token: ' and would be refused.
                    if (init && init.headers !== undefined) {
                        var h = new Headers(init.headers);
                        if (!h.get(HEADER)) h.set(HEADER, token);
                        init.headers = h;
                    } else if (isRequest) {
                        if (!input.headers.get(HEADER)) {
                            var rh = new Headers(input.headers);
                            rh.set(HEADER, token);
                            input = new Request(input, { headers: rh });
                        }
                    } else {
                        init = init || {};
                        init.headers = new Headers();
                        init.headers.set(HEADER, token);
                    }
                }
            } catch (e) { /* never break the request over the shim */ }
            return nativeFetch.call(this, input, init);
        };
    }

    // ---- XMLHttpRequest (also jQuery) ----------------------------------------------
    if (window.XMLHttpRequest) {
        var proto = XMLHttpRequest.prototype;
        var nativeOpen = proto.open, nativeSend = proto.send, nativeSet = proto.setRequestHeader;
        proto.open = function (method, url) {
            this.__hubCsrfWrite = isWrite(method) && sameOrigin(url);
            this.__hubCsrfSet = false;
            return nativeOpen.apply(this, arguments);
        };
        proto.setRequestHeader = function (name, value) {
            if (String(name).toLowerCase() === HEADER.toLowerCase()) {
                // An empty value is dropped (XHR would otherwise combine it with ours as ", token"), so
                // send() adds the real token; a non-empty caller value is kept and ours is not added.
                if (value === undefined || value === null || String(value) === '') return;
                this.__hubCsrfSet = true;
            }
            return nativeSet.apply(this, arguments);
        };
        proto.send = function () {
            if (this.__hubCsrfWrite && !this.__hubCsrfSet) {
                try { nativeSet.call(this, HEADER, token); } catch (e) { /* opened state only */ }
            }
            return nativeSend.apply(this, arguments);
        };
    }

    // ---- sendBeacon ----------------------------------------------------------------
    if (navigator.sendBeacon) {
        var nativeBeacon = navigator.sendBeacon.bind(navigator);
        navigator.sendBeacon = function (url, data) {
            try {
                if (sameOrigin(url) && typeof FormData !== 'undefined' && data instanceof FormData && !data.has(FIELD)) {
                    data.append(FIELD, token);
                }
            } catch (e) { /* fall through */ }
            return nativeBeacon(url, data);
        };
    }

    // ---- forms ---------------------------------------------------------------------
    function formMethod(form, submitter) {
        var m = submitter && submitter.getAttribute && submitter.getAttribute('formmethod');
        return String(m || form.getAttribute('method') || 'get').toLowerCase();
    }
    function inject(form, submitter) {
        if (!form || !(form instanceof HTMLFormElement)) return;
        if (formMethod(form, submitter) !== 'post') return;
        var action = (submitter && submitter.getAttribute && submitter.getAttribute('formaction')) || form.getAttribute('action');
        if (!sameOrigin(action)) return;
        if (form.querySelector('input[name="' + FIELD + '"]')) return;
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = FIELD;
        input.value = token;
        form.appendChild(input);
    }
    document.addEventListener('submit', function (e) { inject(e.target, e.submitter); }, true);
    if (window.HTMLFormElement) {
        var nativeSubmit = HTMLFormElement.prototype.submit;
        HTMLFormElement.prototype.submit = function () { inject(this); return nativeSubmit.apply(this, arguments); };
    }
    function injectAll() {
        var forms = document.querySelectorAll('form');
        for (var i = 0; i < forms.length; i++) inject(forms[i]);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', injectAll);
    else injectAll();
})();
