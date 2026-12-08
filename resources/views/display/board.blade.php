<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    {{-- Full reload every 6 hours as a safety net for long-running TV browsers. --}}
    <meta http-equiv="refresh" content="21600">
    <title>{{ $location->name }} - {{ config('app.name') }}</title>
    {{--
        Framework-free on purpose (old TV browsers): plain CSS and ES5 only.
        The screen styles and markup match the editor preview (BoardScreen.vue).
    --}}
    <style>
        html, body { margin: 0; height: 100%; background: {{ $location->board_theme === 'dark' ? '#0b0f14' : '#ffffff' }}; overflow: hidden; cursor: none; }
        {!! $css !!}
    </style>
</head>
<body>
    <div @class(['bs-screen', 'bs-light' => $location->board_theme !== 'dark'])>
        <div class="bs-header">
            {{-- Company branding is fixed on every screen. --}}
            <div class="bs-brand">
                <img class="bs-logo" src="{{ asset('brand/aiyu-logo.png') }}" alt="">
                <div class="bs-company">AIYU<span>BUILDERS</span></div>
            </div>
            <div class="bs-title">{{ $content['title'] ?? $location->name }}</div>
            <div class="bs-clock">
                <div class="bs-time" id="bs-time">{{ $now->format('g:i A') }}</div>
                <div class="bs-date" id="bs-date">{{ $now->format('D, M j, Y') }}</div>
            </div>
        </div>

        @if ($content === null)
            <div class="bs-big-notice"></div>
        @elseif (count($content['columns']) > 0)
            <div class="bs-table-wrap">
                <table class="bs-table" id="bs-table">
                    <thead>
                        <tr>
                            @foreach ($content['columns'] as $header)
                                <th>{{ $header }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($content['rows'] as $r => $row)
                            <tr>
                                @foreach ($row as $c => $cell)
                                    @php($mark = $colors[$content['marks'][$r][$c] ?? 0] ?? null)
                                    <td @class(['bs-label' => $c === 0]) @if ($mark) style="background: {{ $mark['tint'] }}" @endif>{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($content['notice'] !== '' || $colors !== [])
                <div class="bs-footer">
                    @if ($content['notice'] !== '')
                        <div class="bs-notice">{{ $content['notice'] }}</div>
                    @endif
                    @if ($colors !== [])
                        <div class="bs-legend">
                            @foreach ($colors as $color)
                                <span class="bs-legend-item"><span class="bs-swatch" style="background: {{ $color['color'] }}"></span>{{ $color['name'] }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        @else
            <div class="bs-big-notice">{{ $content['notice'] }}</div>
        @endif
    </div>

    <script>
        (function () {
            var current = @json($version);
            var versionUrl = @json(route('display.version'));

            // Clock in the company's time zone, using the server's clock
            // (TV clocks are often wrong): skew corrects the TV's clock.
            var skew = {{ $now->getTimestampMs() }} - new Date().getTime();
            var offset = {{ $now->utcOffset() }} * 60000;
            var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            var timeEl = document.getElementById('bs-time');
            var dateEl = document.getElementById('bs-date');
            var table = document.getElementById('bs-table');
            var shownDay = -1;

            function localNow() {
                return new Date(new Date().getTime() + skew + offset);
            }

            function text(el) {
                return el.textContent || el.innerText || '';
            }

            // Same rule as the editor (resources/js/lib/board.ts):
            // "Tuesday", "Tue", "tues", "TUE 12/8" all name Tuesday.
            function namesDay(label, day) {
                var word = label.replace(/^\s+/, '').toLowerCase().split(/[^a-z]/)[0];
                return word.length >= 3 && DAYS[day].toLowerCase().indexOf(word) === 0;
            }

            function setToday(el, on) {
                var cls = (' ' + el.className + ' ').replace(' bs-today ', ' ');
                el.className = (on ? cls + 'bs-today' : cls).replace(/^\s+|\s+$/g, '');
            }

            function highlight(day) {
                if (!table) {
                    return;
                }
                var rows = table.rows;
                var headers = rows[0].cells;
                var todayCols = {};
                var i, j;

                for (j = 0; j < headers.length; j++) {
                    todayCols[j] = namesDay(text(headers[j]), day);
                    setToday(headers[j], todayCols[j]);
                }
                for (i = 1; i < rows.length; i++) {
                    var cells = rows[i].cells;
                    var todayRow = cells.length > 0 && namesDay(text(cells[0]), day);
                    for (j = 0; j < cells.length; j++) {
                        setToday(cells[j], todayRow || todayCols[j]);
                    }
                }
            }

            function tick() {
                var d = localNow();
                var h = d.getUTCHours();
                var m = d.getUTCMinutes();

                timeEl.innerHTML = (h % 12 || 12) + ':' + (m < 10 ? '0' : '') + m + ' ' + (h < 12 ? 'AM' : 'PM');
                dateEl.innerHTML = DAYS[d.getUTCDay()].substring(0, 3) + ', ' + MONTHS[d.getUTCMonth()] + ' '
                    + d.getUTCDate() + ', ' + d.getUTCFullYear();

                if (d.getUTCDay() !== shownDay) {
                    shownDay = d.getUTCDay();
                    highlight(shownDay);
                }
            }

            tick();
            setInterval(tick, 15000);

            // Every 30 seconds ask whether something new was published; reload
            // only then. 401 means this TV was disconnected: reload to re-pair.
            setInterval(function () {
                var xhr = new XMLHttpRequest();
                xhr.open('GET', versionUrl, true);
                xhr.onreadystatechange = function () {
                    if (xhr.readyState !== 4) {
                        return;
                    }
                    if ((xhr.status === 200 && xhr.responseText !== current) || xhr.status === 401) {
                        window.location.reload();
                    }
                };
                xhr.send();
            }, 30000);
        })();
    </script>
</body>
</html>
