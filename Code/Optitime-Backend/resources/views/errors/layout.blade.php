@php
    // The browser's language decides; Arabic unless English is clearly preferred.
    $locale = request()->getPreferredLanguage(['ar', 'en']) === 'en' ? 'en' : 'ar';
    $rtl = $locale === 'ar';
    $institution = '';
    try {
        $institution = (string) \App\Services\System\SettingsService::value($rtl ? 'app.institution_name_ar' : 'app.institution_name_en');
        $support = (string) \App\Services\System\SettingsService::value('app.support_email');
    } catch (\Throwable) {
        // A page shown because something is wrong must not need the database.
        $support = '';
    }
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} — OptiTime</title>
    <style>
        :root {
            --bg: #f4f5fc;
            --surface: rgba(255, 255, 255, 0.88);
            --border: #e7e9f6;
            --text: #14162e;
            --muted: #5b6081;
            --faint: #9298b8;
            --a: {{ $toneA ?? '#4a32cf' }};
            --b: {{ $toneB ?? '#6d5efc' }};
            --c: {{ $toneC ?? '#a855f7' }};
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            background:
                radial-gradient(60% 50% at 80% 0%, color-mix(in srgb, var(--c) 14%, transparent), transparent 70%),
                radial-gradient(50% 40% at 10% 100%, color-mix(in srgb, var(--b) 14%, transparent), transparent 70%),
                var(--bg);
            color: var(--text);
            font-family: system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif;
            line-height: 1.7;
        }

        .card {
            width: min(560px, 100%);
            padding: 28px 30px 30px;
            border: 1px solid var(--border);
            border-radius: 30px;
            background: var(--surface);
            backdrop-filter: blur(18px);
            box-shadow: 0 30px 70px rgba(30, 33, 92, 0.14);
            text-align: center;
            animation: in 700ms cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        @keyframes in { from { opacity: 0; transform: translateY(18px); } }

        .brand {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-weight: 800;
        }

        .brand span:last-child { font-size: 0.78rem; color: var(--muted); font-weight: 700; }

        .code {
            margin: 18px 0 6px;
            font-size: clamp(64px, 14vw, 104px);
            font-weight: 900;
            letter-spacing: -0.04em;
            line-height: 1;
            background: linear-gradient(160deg, var(--a), var(--b) 55%, var(--c));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            filter: drop-shadow(0 14px 22px color-mix(in srgb, var(--b) 30%, transparent));
        }

        h1 { margin: 0 0 6px; font-size: 1.3rem; font-weight: 900; }

        p { margin: 0 auto; max-width: 44ch; color: var(--muted); }

        .foot { margin-top: 18px; font-size: 0.78rem; color: var(--faint); }

        .foot a { color: var(--b); font-weight: 700; text-decoration: none; }

        @media (prefers-reduced-motion: reduce) { .card { animation: none; } }
    </style>
</head>
<body>
<main class="card">
    <div class="brand">
        <span>OptiTime</span>
        @if ($institution !== '')
            <span>{{ $institution }}</span>
        @endif
    </div>

    <div class="code" dir="ltr">{{ $code }}</div>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>

    <p class="foot">
        {{ $locale === 'ar' ? 'رمز الخطأ' : 'Error code' }}: <span dir="ltr">{{ $errorCode }}</span>
        @if (!empty($support))
            · <a href="mailto:{{ $support }}" dir="ltr">{{ $support }}</a>
        @endif
    </p>
</main>
</body>
</html>
