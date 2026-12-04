<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Display Check - {{ config('app.name') }}</title>
    {{--
        Deliberately framework-free: plain CSS and ES5 JavaScript only, so this
        page runs on old Smart TV and streaming-device browsers. Do not add a
        build step, modern syntax (let/const/arrow functions), or CSS grid here.
    --}}
    <style>
        html { font-size: 24px; font-size: 1.25vw; }
        body {
            margin: 0; padding: 1.5rem 2rem;
            background: #0f172a; color: #f8fafc;
            font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 1rem; line-height: 1.35;
        }
        h1 { font-size: 2rem; margin: 0 0 0.25rem; }
        h2 { font-size: 1.2rem; margin: 0 0 0.5rem; color: #93c5fd; text-transform: uppercase; letter-spacing: 0.05em; }
        .sub { color: #94a3b8; margin: 0 0 1rem; }
        .cols { overflow: hidden; }
        .col { float: left; width: 48%; margin-right: 2%; }
        .card { background: #1e293b; border-radius: 0.4rem; padding: 0.8rem 1rem; margin-bottom: 1rem; }
        table { border-collapse: collapse; width: 100%; }
        td { padding: 0.2rem 0.4rem 0.2rem 0; vertical-align: top; }
        td.k { color: #94a3b8; width: 45%; }
        .ok { color: #4ade80; font-weight: bold; }
        .bad { color: #f87171; font-weight: bold; }
        .warn { color: #fbbf24; font-weight: bold; }
        .mono { font-family: Consolas, "Courier New", monospace; font-size: 0.8rem; word-break: break-all; }
        .sizes span { display: block; margin-bottom: 0.3rem; }
        button {
            font-size: 1.1rem; padding: 0.6rem 1.4rem; margin-right: 0.6rem;
            background: #2563eb; color: #fff; border: 0.15rem solid transparent; border-radius: 0.4rem;
        }
        button:focus { outline: none; border-color: #fbbf24; background: #1d4ed8; }
    </style>
</head>
<body>
    <h1>Display Compatibility Check</h1>
    <p class="sub">
        Leave this page open, then reload it or switch the TV/device off and on at the power socket.
        Take a photo of this screen for the hardware evaluation.
    </p>

    <div class="cols">
        <div class="col">
            <div class="card">
                <h2>Persistence</h2>
                <table>
                    <tr>
                        <td class="k">Server cookie (pairing method)</td>
                        <td>
                            @if ($cookieFirstSeen)
                                <span class="ok">KEPT</span> since {{ $cookieFirstSeen->format('M j, Y g:i A') }}
                            @else
                                <span class="warn">NEW</span> - reload to confirm it is kept
                            @endif
                        </td>
                    </tr>
                    <tr><td class="k">Local storage</td><td id="ls">checking...</td></tr>
                    <tr><td class="k">Page loads on this device</td><td id="loads">-</td></tr>
                </table>
            </div>

            <div class="card">
                <h2>Clock and network</h2>
                <table>
                    <tr><td class="k">Server time</td><td>{{ $serverNow->format('M j, Y g:i:s A') }} ({{ config('app.timezone') }})</td></tr>
                    <tr><td class="k">Device clock difference</td><td id="drift">-</td></tr>
                    <tr><td class="k">Page open for</td><td id="uptime">-</td></tr>
                    <tr><td class="k">Server check (every 30 s)</td><td id="net">waiting...</td></tr>
                    <tr><td class="k">Failed checks / recoveries</td><td id="netstats">0 / 0</td></tr>
                </table>
            </div>

            <div class="card">
                <h2>Remote control</h2>
                <p>
                    <button id="fs" type="button">Fullscreen</button>
                    <button id="reload" type="button">Reload</button>
                </p>
                <table>
                    <tr><td class="k">Fullscreen</td><td id="fsstate">-</td></tr>
                    <tr><td class="k">Last key pressed</td><td id="key">press arrows, OK, numbers, Back</td></tr>
                </table>
            </div>
        </div>

        <div class="col">
            <div class="card">
                <h2>Screen</h2>
                <table>
                    <tr><td class="k">Browser viewport</td><td id="viewport">-</td></tr>
                    <tr><td class="k">Screen</td><td id="screen">-</td></tr>
                    <tr><td class="k">Pixel ratio</td><td id="dpr">-</td></tr>
                    <tr><td class="k">Connection</td><td id="proto">-</td></tr>
                </table>
            </div>

            <div class="card">
                <h2>Browser features</h2>
                <table id="features"></table>
            </div>

            <div class="card sizes">
                <h2>Readability from a distance</h2>
                <span style="font-size:0.83rem">Small text - 16 px on a 1080p layout</span>
                <span style="font-size:1.25rem">Body text - 24 px on a 1080p layout</span>
                <span style="font-size:1.67rem">Schedule rows - 32 px on a 1080p layout</span>
                <span style="font-size:2.5rem">Headings - 48 px</span>
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Browser identification</h2>
        <div id="ua" class="mono">-</div>
    </div>

    <script>
    (function () {
        'use strict';

        var SERVER_NOW_MS = {{ $serverNow->getTimestampMs() }};
        var PAGE_START = new Date().getTime();
        var netFailures = 0, netRecoveries = 0, netWasDown = false;

        function $(id) { return document.getElementById(id); }
        function text(id, value) { $(id).textContent = value; }
        function mark(id, ok, okText, badText) {
            var el = $(id);
            el.textContent = ok ? okText : badText;
            el.className = ok ? 'ok' : 'bad';
        }
        function pad(n) { return n < 10 ? '0' + n : String(n); }
        function clock(d) { return pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds()); }

        // --- Local storage persistence -------------------------------------
        try {
            var key = 'ops_probe_first_seen';
            var first = window.localStorage.getItem(key);
            var loads = parseInt(window.localStorage.getItem('ops_probe_loads') || '0', 10) + 1;
            window.localStorage.setItem('ops_probe_loads', String(loads));
            if (first) {
                $('ls').innerHTML = '<span class="ok">KEPT</span> since ' + new Date(parseInt(first, 10)).toString();
            } else {
                window.localStorage.setItem(key, String(PAGE_START));
                $('ls').innerHTML = '<span class="warn">NEW</span> - reload to confirm it is kept';
            }
            text('loads', String(loads));
        } catch (e) {
            mark('ls', false, '', 'NOT AVAILABLE');
        }

        // --- Clock drift -----------------------------------------------------
        var driftSec = Math.round((PAGE_START - SERVER_NOW_MS) / 1000);
        var driftEl = $('drift');
        driftEl.textContent = (driftSec >= 0 ? '+' : '') + driftSec + ' s';
        driftEl.className = Math.abs(driftSec) <= 60 ? 'ok' : 'warn';

        // --- Screen ------------------------------------------------------------
        function updateScreen() {
            text('viewport', window.innerWidth + ' x ' + window.innerHeight);
            text('screen', (window.screen ? screen.width + ' x ' + screen.height : 'unknown'));
            text('dpr', String(window.devicePixelRatio || 1));
        }
        updateScreen();
        window.addEventListener('resize', updateScreen);
        mark('proto', location.protocol === 'https:', 'HTTPS (secure)', location.protocol.replace(':', '').toUpperCase() + ' (not secure)');
        text('ua', navigator.userAgent);

        // --- Feature detection -------------------------------------------------
        function cssSupports(prop, value) {
            var el = document.createElement('div');
            try { el.style[prop] = value; } catch (e) { return false; }
            return el.style[prop] === value;
        }
        function syntaxSupported(src) {
            try { new Function(src); return true; } catch (e) { return false; }
        }
        var docEl = document.documentElement;
        var features = [
            ['Flexbox layout', cssSupports('display', 'flex') || cssSupports('display', '-webkit-flex')],
            ['Grid layout', cssSupports('display', 'grid')],
            ['CSS variables', !!(window.CSS && CSS.supports && CSS.supports('--a', '0'))],
            ['Viewport units (vw)', cssSupports('width', '10vw')],
            ['XMLHttpRequest', typeof XMLHttpRequest !== 'undefined'],
            ['fetch()', typeof window.fetch === 'function'],
            ['Promise', typeof window.Promise === 'function'],
            ['Modern JavaScript (ES2015)', syntaxSupported('let a = () => 1; class B {}')],
            ['Newer JavaScript (ES2020)', syntaxSupported('var a = null; var b = a?.c ?? 1;')],
            ['Fullscreen API', !!(docEl.requestFullscreen || docEl.webkitRequestFullscreen || docEl.msRequestFullscreen)],
            ['Intl date formatting', typeof window.Intl === 'object']
        ];
        var table = $('features');
        for (var i = 0; i < features.length; i++) {
            var row = table.insertRow(-1);
            var k = row.insertCell(0), v = row.insertCell(1);
            k.className = 'k';
            k.textContent = features[i][0];
            v.textContent = features[i][1] ? 'YES' : 'NO';
            v.className = features[i][1] ? 'ok' : 'bad';
        }

        // --- Uptime ----------------------------------------------------------
        function updateUptime() {
            var s = Math.floor((new Date().getTime() - PAGE_START) / 1000);
            var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60);
            text('uptime', h + ' h ' + pad(m) + ' m ' + pad(s % 60) + ' s');
        }
        setInterval(updateUptime, 1000);
        updateUptime();

        // --- Network check: recovers by itself after an outage ----------------
        function checkNetwork() {
            var xhr = new XMLHttpRequest();
            xhr.open('GET', '/up?t=' + new Date().getTime(), true);
            xhr.timeout = 10000;
            xhr.onreadystatechange = function () {
                if (xhr.readyState !== 4) { return; }
                var el = $('net');
                if (xhr.status >= 200 && xhr.status < 300) {
                    if (netWasDown) { netRecoveries++; }
                    netWasDown = false;
                    el.textContent = 'OK at ' + clock(new Date());
                    el.className = 'ok';
                } else {
                    netFailures++;
                    netWasDown = true;
                    el.textContent = 'FAILED at ' + clock(new Date()) + ' (retrying)';
                    el.className = 'bad';
                }
                text('netstats', netFailures + ' / ' + netRecoveries);
            };
            try { xhr.send(); } catch (e) { /* reported through readyState */ }
        }
        checkNetwork();
        setInterval(checkNetwork, 30000);

        // --- Remote control and fullscreen -------------------------------------
        function isFullscreen() {
            return !!(document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement);
        }
        function updateFsState() {
            var api = docEl.requestFullscreen || docEl.webkitRequestFullscreen || docEl.msRequestFullscreen;
            if (!api) { mark('fsstate', false, '', 'Not supported by this browser'); return; }
            text('fsstate', isFullscreen() ? 'ON' : 'off');
        }
        $('fs').onclick = function () {
            var api = docEl.requestFullscreen || docEl.webkitRequestFullscreen || docEl.msRequestFullscreen;
            if (!api) { updateFsState(); return; }
            try {
                var result = api.call(docEl);
                if (result && typeof result.then === 'function') {
                    result.then(updateFsState, function () { mark('fsstate', false, '', 'Request refused'); });
                }
            } catch (e) {
                mark('fsstate', false, '', 'Request refused');
            }
        };
        $('reload').onclick = function () { location.reload(); };
        document.addEventListener('fullscreenchange', updateFsState);
        document.addEventListener('webkitfullscreenchange', updateFsState);
        updateFsState();

        document.addEventListener('keydown', function (e) {
            text('key', (e.key || '(no key name)') + '  -  code ' + (e.keyCode || e.which));
        });

        $('fs').focus();
    })();
    </script>
</body>
</html>
