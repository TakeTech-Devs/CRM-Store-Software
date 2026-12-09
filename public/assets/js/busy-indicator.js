/*
 * Busy indicator — shows a "Working…" overlay whenever the page is waiting on the server,
 * so a click never looks like it did nothing (and nobody clicks twice).
 *
 *  - Saving requests (POST / PUT / PATCH / DELETE): overlay appears at once and blocks the page,
 *    which also stops a second click on the same button.
 *  - Loading requests (GET): overlay only appears if the server takes longer than 700 ms,
 *    so quick dropdown/option lookups don't flash.
 *  - Background and self-reporting requests are left alone (see IGNORE).
 *
 * It patches the browser's own XMLHttpRequest and fetch, so it covers every page
 * (jQuery $.ajax included) without touching each screen.
 */
(function () {
    'use strict';
    if (window.__busyIndicatorLoaded) return;
    window.__busyIndicatorLoaded = true;

    // Requests that must stay silent or already show their own progress screen.
    var IGNORE = [
        '/store/backup/auto-check', // background heartbeat
        '/sync/',                   // sync / update screens have their own progress dialog
        '/sync-data/',
        '/api/update/'
    ];
    var GET_DELAY = 700;

    var pending = 0;
    var timer = null;
    var overlay = null;
    var wantsOverlay = false;

    function ignored(url) {
        url = String(url || '');
        for (var i = 0; i < IGNORE.length; i++) if (url.indexOf(IGNORE[i]) !== -1) return true;
        return false;
    }

    function build() {
        if (overlay || !document.body) return;
        var style = document.createElement('style');
        style.textContent =
            '#busyOverlay{position:fixed;inset:0;z-index:1055;display:none;align-items:center;justify-content:center;' +
            'background:rgba(255,255,255,.55);cursor:progress}' +
            '#busyOverlay.show{display:flex}' +
            '#busyOverlay .busy-box{background:#fff;border-radius:10px;padding:18px 28px;box-shadow:0 4px 18px rgba(0,0,0,.2);' +
            'display:flex;align-items:center;gap:14px;font-weight:600;color:#444}' +
            '#busyOverlay .busy-spin{width:26px;height:26px;border:4px solid #e0b89e;border-top-color:#c0603a;border-radius:50%;' +
            'animation:busyspin .8s linear infinite}' +
            '@keyframes busyspin{to{transform:rotate(360deg)}}';
        document.head.appendChild(style);
        overlay = document.createElement('div');
        overlay.id = 'busyOverlay';
        overlay.innerHTML = '<div class="busy-box"><div class="busy-spin"></div><div>Please wait…</div></div>';
        document.body.appendChild(overlay);
    }

    function show() {
        build();
        if (overlay) overlay.classList.add('show');
    }

    function hide() {
        if (overlay) overlay.classList.remove('show');
    }

    function start(method, url) {
        if (ignored(url)) return false;
        pending++;
        var saving = String(method || 'GET').toUpperCase() !== 'GET';
        if (saving) {
            wantsOverlay = true;
            show();
        } else if (!wantsOverlay && !timer) {
            timer = setTimeout(function () { timer = null; if (pending > 0) show(); }, GET_DELAY);
        }
        return true;
    }

    function finish() {
        pending = Math.max(0, pending - 1);
        if (pending === 0) {
            if (timer) { clearTimeout(timer); timer = null; }
            wantsOverlay = false;
            hide();
        }
    }

    // XMLHttpRequest (jQuery $.ajax)
    var xhrOpen = XMLHttpRequest.prototype.open;
    var xhrSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url) {
        this.__busy = { method: method, url: url };
        return xhrOpen.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
        var info = this.__busy;
        if (info && start(info.method, info.url)) {
            var done = false;
            var end = function () { if (!done) { done = true; finish(); } };
            this.addEventListener('loadend', end);
        }
        return xhrSend.apply(this, arguments);
    };

    // fetch
    if (window.fetch) {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            var url = typeof input === 'string' ? input : (input && input.url);
            var method = (init && init.method) || (input && input.method) || 'GET';
            if (!start(method, url)) return nativeFetch.apply(this, arguments);
            return nativeFetch.apply(this, arguments).then(
                function (r) { finish(); return r; },
                function (e) { finish(); throw e; }
            );
        };
    }

    // Never leave the overlay stuck after the user comes back via the browser's back button.
    window.addEventListener('pageshow', function () { pending = 0; wantsOverlay = false; hide(); });
})();
