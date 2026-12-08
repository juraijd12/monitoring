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
        The screen styles are the same file the editor preview uses.
    --}}
    <style>
        html, body { margin: 0; height: 100%; background: #0b0f14; overflow: hidden; cursor: none; }
        {!! $css !!}
    </style>
</head>
<body>
    <div class="bs-screen">
        @if ($content === null)
            <div class="bs-big-notice">{{ $location->name }}</div>
        @else
            @if ($content['title'] !== '')
                <div class="bs-title">{{ $content['title'] }}</div>
            @endif

            @if (count($content['columns']) > 0)
                <div class="bs-table-wrap">
                    <table class="bs-table">
                        <thead>
                            <tr>
                                @foreach ($content['columns'] as $header)
                                    <th>{{ $header }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($content['rows'] as $row)
                                <tr>
                                    @foreach ($row as $c => $cell)
                                        <td @class(['bs-label' => $c === 0])>{{ $cell }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($content['notice'] !== '')
                    <div class="bs-notice">{{ $content['notice'] }}</div>
                @endif
            @else
                <div class="bs-big-notice">{{ $content['notice'] }}</div>
            @endif
        @endif
    </div>

    <script>
        // Every 30 seconds ask whether something new was published; reload
        // only then. 401 means this TV was disconnected: reload to re-pair.
        (function () {
            var current = @json($version);
            var url = @json(route('display.version'));

            setInterval(function () {
                var xhr = new XMLHttpRequest();
                xhr.open('GET', url, true);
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
