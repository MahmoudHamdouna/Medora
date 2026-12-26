@php
    $arabic = request()->cookie('dw_language') !== 'en';
    $code = trim($__env->yieldContent('code'));
    $copy = [
        '401' => ['يلزم تسجيل الدخول', 'Sign in required', 'سجّل الدخول إلى حسابك للمتابعة.', 'Sign in to your account to continue.'],
        '403' => ['لا تملك صلاحية الوصول', 'Access denied', 'راجع الصفحة المناسبة لحسابك.', 'Use the page available for your account.'],
        '404' => ['الصفحة غير موجودة', 'Page not found', 'تأكّد من الرابط أو ارجع للرئيسية.', 'Check the address or return home.'],
        '419' => ['انتهت صلاحية الجلسة', 'Session expired', 'ارجع للرئيسية وأعد المحاولة.', 'Return home and try again.'],
        '429' => ['محاولات كثيرة', 'Too many attempts', 'انتظر قليلًا ثم أعد المحاولة.', 'Wait a moment and try again.'],
        '503' => ['الخدمة غير متاحة مؤقتًا', 'Temporarily unavailable', 'حاول مجددًا بعد قليل.', 'Please try again shortly.'],
    ][$code] ?? ['تعذّر تحميل الصفحة', 'Could not load the page', 'ارجع للرئيسية أو حاول مجددًا بعد قليل.', 'Return home or try again shortly.'];
@endphp
<!doctype html>
<html lang="{{ $arabic ? 'ar' : 'en' }}" dir="{{ $arabic ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/svg+xml" href="/favicon/mark.svg">
    <title>{{ $copy[$arabic ? 0 : 1] }} | Medora</title>
    <style>
        * { box-sizing: border-box; }
        body { margin:0; min-height:100svh; display:grid; place-items:center; background:#f7f9fd; color:#131f40; font:1rem/1.8 system-ui,sans-serif; }
        main { width:min(89%,940px); margin:40px auto; }
        .brand { display:inline-flex; align-items:center; gap:8px; color:inherit; font:700 28px/1 Arial,sans-serif; letter-spacing:-1.4px; text-decoration:none; }
        .layout { display:grid; grid-template-columns:1fr 44%; gap:6%; align-items:center; margin-top:32px; padding-block:48px; border-block:1px solid #dce3f0; }
        .code { color:#3648db; font:700 clamp(84px,13vw,170px)/1 Arial,sans-serif; text-align:center; letter-spacing:-.06em; }
        svg { display:block; width:100%; margin-top:10px; }
        h1 { line-height:1.35; margin:0 0 12px; font-size:clamp(27px,3.1vw,42px); text-wrap:balance; }
        p { margin:0; color:#4d5e7b; }
        .home { display:inline-block; margin-top:26px; padding:10px 24px; border-radius:99px; background:#3648db; color:white; font-weight:600; text-decoration:none; }
        .home:hover { background:#2233a8; }
        a:focus-visible { outline:3px solid #3648db; outline-offset:4px; }
        @media(max-width:680px) {
            .layout { grid-template-columns:1fr; gap:30px; padding-block:32px; }
            .code { grid-row:1; width:min(80%,290px); margin:auto; }
        }
    </style>
</head>
<body>
    <main>
        <a class="brand" dir="ltr" href="{{ url('/') }}"><img src="/favicon/mark.svg" width="36" height="36" alt="">Medora</a>
        <div class="layout">
            <div>
                <h1>{{ $copy[$arabic ? 0 : 1] }}</h1>
                <p>{{ $copy[$arabic ? 2 : 3] }}</p>
                <a class="home" href="{{ url('/') }}">{{ $arabic ? 'العودة إلى الرئيسية' : 'Back to home' }}</a>
            </div>
            <div class="code" dir="ltr">{{ $code }}
                <svg viewBox="0 0 360 60" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 32H105Q116 32 121 25T135 32H149L157 41L167 4L181 56L193 26L201 32H217Q230 13 243 32H345"/>
                    <circle cx="349" cy="32" r="6" fill="#aff9ec"/>
                </svg>
            </div>
        </div>
    </main>
</body>
</html>
