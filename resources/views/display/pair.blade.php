<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Connect this screen - {{ config('app.name') }}</title>
    {{-- Framework-free on purpose (old TV browsers): plain CSS, no scripts. --}}
    <style>
        html { font-size: 24px; font-size: 1.6vw; }
        body {
            margin: 0; padding: 4rem 2rem; text-align: center;
            background: #0b0f14; color: #f3f4f6;
            font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        h1 { font-size: 2rem; margin: 0 0 0.5rem; }
        p { color: #9ca3af; margin: 0 0 2rem; }
        input {
            font-size: 2.5rem; width: 9ch; padding: 0.3rem 0.5rem; text-align: center;
            letter-spacing: 0.3em; border: 0.15rem solid #374151; border-radius: 0.4rem;
            background: #111827; color: #fff;
        }
        input:focus { outline: none; border-color: #3b82f6; }
        button {
            display: block; margin: 1.5rem auto 0; font-size: 1.3rem; padding: 0.6rem 2rem;
            background: #2563eb; color: #fff; border: 0.15rem solid transparent; border-radius: 0.4rem;
        }
        button:focus { outline: none; border-color: #fbbf24; }
        .error { color: #f87171; margin: 1rem 0 0; }
    </style>
</head>
<body>
    <h1>Connect this screen</h1>
    <p>Enter the 6-digit PIN for this location. An administrator can find it on the location's page.</p>

    <form method="POST" action="{{ route('display.pair') }}">
        @csrf
        <input name="pin" type="text" inputmode="numeric" maxlength="6" autocomplete="off" autofocus aria-label="PIN">
        @error('pin')
            <p class="error">{{ $message }}</p>
        @enderror
        <button type="submit">Connect</button>
    </form>
</body>
</html>
