<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Spamr - Private Access</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            align-items: center;
            background: radial-gradient(circle at 18% 20%, #362019 0, transparent 34%), #090b12;
            color: #f7f7f8;
            display: flex;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
            justify-content: center;
            margin: 0;
            min-height: 100svh;
            padding: 24px;
        }
        main { max-width: 420px; width: 100%; }
        .mark { color: #ff5a1f; font-size: 1.6rem; font-weight: 800; letter-spacing: -.06em; }
        h1 { font-size: clamp(2rem, 8vw, 3.25rem); letter-spacing: -.06em; line-height: .98; margin: 36px 0 16px; }
        p { color: #b4bac7; font-size: 1rem; line-height: 1.6; margin: 0 0 28px; }
        form { background: rgba(20, 24, 36, .86); border: 1px solid #2b3142; border-radius: 18px; padding: 22px; }
        label { display: block; font-size: .85rem; font-weight: 700; margin-bottom: 9px; }
        input { background: #0c0f17; border: 1px solid #3b4356; border-radius: 10px; color: #fff; font: inherit; padding: 14px; width: 100%; }
        input:focus { border-color: #ff5a1f; outline: 2px solid rgba(255, 90, 31, .25); }
        button { background: #f4511e; border: 0; border-radius: 10px; color: #fff; cursor: pointer; font: inherit; font-weight: 800; margin-top: 14px; padding: 14px; width: 100%; }
        .error { color: #ff9a7a; font-size: .9rem; margin: 0 0 14px; }
        .note { color: #757e90; font-size: .78rem; margin-top: 18px; text-align: center; }
    </style>
</head>
<body>
    <main>
        <div class="mark">Spamr</div>
        <h1>Private access</h1>
        <p>This site is temporarily available by invitation only.</p>
        <form method="post" action="{{ route('site.access.unlock') }}">
            @csrf
            @if ($errors->has('password'))
                <div class="error">{{ $errors->first('password') }}</div>
            @endif
            <label for="password">Access password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" autofocus required>
            <button type="submit">Continue</button>
        </form>
        <div class="note">Access is remembered for this browser session.</div>
    </main>
</body>
</html>
