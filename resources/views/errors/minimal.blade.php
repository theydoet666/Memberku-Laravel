<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $code }} — {{ $title }} | MEMBERKU</title>
    <style>
        :root {
            color-scheme: light;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            background: #f6f1e7;
            color: #14231d;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
            line-height: 1.6;
        }

        main {
            width: 100%;
            max-width: 34rem;
            border: 1px solid rgba(20, 35, 29, 0.12);
            border-radius: 1.5rem;
            background: #ffffff;
            padding: 2rem;
            box-shadow: 0 24px 60px -30px rgba(20, 35, 29, 0.45);
        }

        .brand {
            margin: 0;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.2em;
            color: rgba(20, 35, 29, 0.55);
        }

        .code {
            margin: 1.25rem 0 0;
            font-size: 3.5rem;
            font-weight: 600;
            line-height: 1;
            color: #b45309;
        }

        h1 {
            margin: 0.5rem 0 0;
            font-size: 1.5rem;
            line-height: 1.25;
        }

        p.message {
            margin: 0.75rem 0 0;
            color: rgba(20, 35, 29, 0.7);
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-top: 1.75rem;
        }

        a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 9999px;
            padding: 0.65rem 1.15rem;
            font-size: 0.875rem;
            font-weight: 600;
            text-decoration: none;
        }

        a.primary {
            background: #14231d;
            color: #f6f1e7;
        }

        a.secondary {
            border: 1px solid rgba(20, 35, 29, 0.25);
            color: #14231d;
        }

        a:focus-visible {
            outline: 2px solid #14231d;
            outline-offset: 3px;
        }
    </style>
</head>
<body>
    <main>
        <p class="brand">MEMBERKU</p>
        <p class="code">{{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p class="message">{{ $message }}</p>

        <div class="actions">
            <a class="primary" href="{{ url('/') }}">Kembali ke beranda</a>
            <a class="secondary" href="{{ url('/login') }}">Masuk</a>
        </div>
    </main>
</body>
</html>
