<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إتقان | تصميم وتشطيب وإدارة تنفيذ</title>
    <meta name="description" content="إتقان: تصميم وتشطيب وإدارة تنفيذ، ومتابعة مشروعك أول بأول من بوابة العملاء.">
    <meta name="theme-color" content="#0b0b0c">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=alexandria:300,400,500,600,700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0b0b0c;
            --bg-2: #111113;
            --card: #151517;
            --line: rgba(255, 255, 255, .08);
            --line-2: rgba(255, 255, 255, .14);
            --text: #f3efe7;
            --muted: #a29d93;
            --dim: #6f6b64;
            --gold: #d6a756;
            --gold-2: #f0cf8e;
            --gold-ink: #1a1307;
            --ok: #6fcf97;
            --danger: #f2877a;
            --radius: 22px;
            --font: 'Alexandria', 'Segoe UI', Tahoma, sans-serif;
        }

        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; -webkit-text-size-adjust: 100%; }
        body { margin: 0; background: var(--bg); color: var(--text); font-family: var(--font); font-weight: 300; font-size: 16px; line-height: 1.8; overflow-x: hidden; }
        img { display: block; max-width: 100%; }
        a { color: inherit; text-decoration: none; }
        .wrap { width: min(1200px, 100% - 48px); margin-inline: auto; }
        .gold { background: linear-gradient(100deg, var(--gold-2), var(--gold) 55%, #b9832f); -webkit-background-clip: text; background-clip: text; color: transparent; }

        /* ── Buttons ─────────────────────────────── */
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 10px; height: 52px; padding: 0 26px; border-radius: 999px; font-family: var(--font); font-size: 15px; font-weight: 500; border: 1px solid transparent; cursor: pointer; transition: transform .2s ease, background .2s ease, border-color .2s ease, box-shadow .2s ease; white-space: nowrap; }
        .btn svg { width: 18px; height: 18px; }
        .btn-gold { background: linear-gradient(180deg, var(--gold-2), var(--gold)); color: var(--gold-ink); box-shadow: 0 10px 30px -12px rgba(214, 167, 86, .6), inset 0 1px 0 rgba(255, 255, 255, .45); }
        .btn-gold:hover { transform: translateY(-2px); box-shadow: 0 16px 36px -14px rgba(214, 167, 86, .75), inset 0 1px 0 rgba(255, 255, 255, .45); }
        .btn-ghost { border-color: var(--line-2); color: var(--text); background: rgba(255, 255, 255, .02); }
        .btn-ghost:hover { border-color: rgba(214, 167, 86, .55); background: rgba(214, 167, 86, .06); }

        /* ── Nav ─────────────────────────────────── */
        .nav { position: fixed; inset: 0 0 auto; z-index: 50; transition: background .3s ease, border-color .3s ease; border-bottom: 1px solid transparent; }
        .nav.scrolled { background: rgba(11, 11, 12, .72); backdrop-filter: blur(16px) saturate(140%); -webkit-backdrop-filter: blur(16px) saturate(140%); border-color: var(--line); }
        .nav .wrap { display: flex; align-items: center; justify-content: space-between; height: 76px; }
        .logo { display: flex; align-items: center; gap: 12px; }
        .logo-mark { width: 38px; height: 38px; }
        .logo b { font-weight: 700; font-size: 22px; letter-spacing: -.01em; display: block; line-height: 1.3; }
        .logo small { display: block; font-size: 10px; letter-spacing: .32em; color: var(--dim); direction: ltr; text-align: right; }
        .nav-links { display: flex; align-items: center; gap: 30px; font-size: 14.5px; color: var(--muted); }
        .nav-links a:hover { color: var(--text); }
        .nav-cta { display: flex; align-items: center; gap: 10px; }
        .nav-cta .btn { height: 44px; padding: 0 20px; font-size: 14px; }

        /* ── Hero ────────────────────────────────── */
        .hero { position: relative; padding: 140px 0 110px; isolation: isolate; }
        .hero::before { content: ''; position: absolute; inset: 0; z-index: -1; background: radial-gradient(700px 420px at 85% 10%, rgba(214, 167, 86, .13), transparent 70%), radial-gradient(520px 380px at 8% 70%, rgba(214, 167, 86, .06), transparent 70%); }
        .hero::after { content: ''; position: absolute; inset: 0; z-index: -1; opacity: .5; background-image: linear-gradient(var(--line) 1px, transparent 1px), linear-gradient(90deg, var(--line) 1px, transparent 1px); background-size: 72px 72px; mask-image: radial-gradient(ellipse at 70% 30%, #000 10%, transparent 65%); -webkit-mask-image: radial-gradient(ellipse at 70% 30%, #000 10%, transparent 65%); }
        .hero-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 64px; align-items: center; }
        .pill { display: inline-flex; align-items: center; gap: 10px; padding: 7px 16px 7px 14px; border: 1px solid var(--line-2); border-radius: 999px; font-size: 13px; color: var(--muted); background: rgba(255, 255, 255, .03); }
        .pill i { width: 7px; height: 7px; border-radius: 50%; background: var(--gold); box-shadow: 0 0 0 4px rgba(214, 167, 86, .18); }
        h1 { font-size: clamp(2.6rem, 5.4vw, 4.6rem); font-weight: 700; line-height: 1.22; letter-spacing: -.02em; margin: 26px 0 22px; }
        .lead { font-size: 18px; color: var(--muted); max-width: 32em; margin: 0 0 36px; }
        .hero-actions { display: flex; flex-wrap: wrap; gap: 12px; }
        .trust { display: flex; flex-wrap: wrap; gap: 26px; margin-top: 46px; padding-top: 28px; border-top: 1px solid var(--line); }
        .trust div { display: flex; align-items: center; gap: 10px; font-size: 14px; color: var(--muted); }
        .trust svg { width: 20px; height: 20px; color: var(--gold); flex: none; }

        .visual { position: relative; padding-bottom: 60px; }
        .visual-frame { position: relative; border-radius: 28px; overflow: hidden; aspect-ratio: 4 / 4.6; border: 1px solid var(--line); box-shadow: 0 40px 80px -30px rgba(0, 0, 0, .8); }
        .visual-frame img { width: 100%; height: 100%; object-fit: cover; transform: scale(1.04); animation: settle 1.6s cubic-bezier(.2, .7, .2, 1) forwards; }
        .visual-frame::after { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(11, 11, 12, 0) 45%, rgba(11, 11, 12, .75)); }
        @keyframes settle { to { transform: scale(1); } }
        .live-chip { position: absolute; top: 22px; inset-inline-start: 22px; z-index: 2; display: flex; align-items: center; gap: 10px; padding: 9px 14px; border-radius: 14px; font-size: 13px; background: rgba(11, 11, 12, .6); border: 1px solid var(--line-2); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); }
        .live-chip i { width: 8px; height: 8px; border-radius: 50%; background: var(--ok); box-shadow: 0 0 0 0 rgba(111, 207, 151, .6); animation: pulse 2s infinite; }
        @keyframes pulse { 70% { box-shadow: 0 0 0 9px rgba(111, 207, 151, 0); } 100% { box-shadow: 0 0 0 0 rgba(111, 207, 151, 0); } }

        /* Login card, floating over the photo */
        .login { position: absolute; z-index: 3; bottom: 0; inset-inline-end: -36px; width: min(380px, 100%); padding: 28px; border-radius: var(--radius); background: rgba(17, 17, 19, .78); border: 1px solid var(--line-2); backdrop-filter: blur(22px) saturate(140%); -webkit-backdrop-filter: blur(22px) saturate(140%); box-shadow: 0 30px 70px -20px rgba(0, 0, 0, .85); scroll-margin-top: 110px; }
        .login .eyebrow { font-size: 12.5px; color: var(--gold); font-weight: 500; }
        .login h2 { font-size: 22px; font-weight: 600; margin: 4px 0 18px; }
        .field { position: relative; margin-bottom: 12px; }
        .field svg { position: absolute; top: 50%; inset-inline-start: 16px; width: 18px; height: 18px; transform: translateY(-50%); color: var(--dim); pointer-events: none; }
        .field input { width: 100%; height: 50px; padding: 0 46px 0 16px; border-radius: 14px; border: 1px solid var(--line-2); background: rgba(255, 255, 255, .04); color: var(--text); font-family: var(--font); font-size: 15px; outline: none; transition: border-color .2s ease, background .2s ease, box-shadow .2s ease; }
        .field input::placeholder { color: var(--dim); }
        .field input:focus { border-color: rgba(214, 167, 86, .7); background: rgba(255, 255, 255, .06); box-shadow: 0 0 0 4px rgba(214, 167, 86, .12); }
        .field input[dir=ltr] { text-align: right; }
        .field input[dir=ltr]:not(:placeholder-shown) { text-align: left; }
        .row { display: flex; align-items: center; justify-content: space-between; margin: 4px 0 18px; font-size: 13px; color: var(--muted); }
        .check { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; }
        .check input { width: 16px; height: 16px; accent-color: var(--gold); margin: 0; }
        .login .btn { width: 100%; }
        .login .help { font-size: 12.5px; color: var(--dim); margin: 14px 0 0; text-align: center; }
        .alert { display: flex; gap: 10px; align-items: flex-start; padding: 11px 14px; margin-bottom: 14px; border-radius: 12px; font-size: 13.5px; line-height: 1.6; color: #ffd9d3; background: rgba(242, 135, 122, .1); border: 1px solid rgba(242, 135, 122, .35); }
        .alert svg { width: 18px; height: 18px; flex: none; color: var(--danger); margin-top: 1px; }
        .welcome p { color: var(--muted); font-size: 14.5px; margin: 0 0 18px; }

        /* ── Sections ────────────────────────────── */
        section.block { padding: 110px 0; position: relative; }
        .head { display: flex; align-items: end; justify-content: space-between; gap: 30px; margin-bottom: 48px; }
        .kicker { font-size: 13px; font-weight: 500; color: var(--gold); margin-bottom: 12px; display: flex; align-items: center; gap: 10px; }
        .kicker::before { content: ''; width: 26px; height: 1px; background: var(--gold); }
        h2.title { font-size: clamp(1.9rem, 3.4vw, 2.8rem); font-weight: 600; line-height: 1.35; letter-spacing: -.015em; margin: 0; max-width: 18em; text-wrap: balance; }
        .head p { color: var(--muted); max-width: 26em; margin: 0; }

        .bento { display: grid; grid-template-columns: 1.5fr 1fr; grid-template-rows: 300px 300px; gap: 18px; }
        .tile { position: relative; margin: 0; border-radius: var(--radius); overflow: hidden; border: 1px solid var(--line); background: var(--card); }
        .tile:first-child { grid-row: span 2; }
        .tile img { width: 100%; height: 100%; object-fit: cover; transition: transform 1.2s cubic-bezier(.2, .7, .2, 1); }
        .tile:hover img { transform: scale(1.05); }
        .tile::after { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, transparent 50%, rgba(8, 8, 9, .85)); }
        .tile figcaption { position: absolute; z-index: 1; inset: auto 24px 22px; display: flex; align-items: end; justify-content: space-between; gap: 12px; }
        .tile h3 { margin: 0; font-size: 19px; font-weight: 500; }
        .tile span { font-size: 12.5px; color: var(--gold-2); border: 1px solid rgba(240, 207, 142, .35); padding: 4px 12px; border-radius: 999px; background: rgba(11, 11, 12, .45); white-space: nowrap; }

        .steps { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; }
        .step { position: relative; padding: 30px 26px; border-radius: var(--radius); background: linear-gradient(180deg, rgba(255, 255, 255, .035), rgba(255, 255, 255, .01)); border: 1px solid var(--line); transition: border-color .3s ease, transform .3s ease, opacity .9s ease; }
        .step:hover { border-color: rgba(214, 167, 86, .4); transform: translateY(-4px); }
        .step .num { font-size: 46px; font-weight: 700; line-height: 1; color: transparent; -webkit-text-stroke: 1px rgba(214, 167, 86, .75); margin-bottom: 26px; }
        .step h3 { font-size: 18px; font-weight: 600; margin: 0 0 8px; }
        .step p { margin: 0; color: var(--muted); font-size: 14.5px; line-height: 1.85; }

        .portal { display: grid; grid-template-columns: 1fr 1fr; gap: 70px; align-items: center; }
        .features { list-style: none; margin: 30px 0 34px; padding: 0; display: grid; gap: 16px; }
        .features li { display: flex; gap: 14px; align-items: flex-start; }
        .features .ic { flex: none; width: 40px; height: 40px; border-radius: 12px; display: grid; place-items: center; background: rgba(214, 167, 86, .1); border: 1px solid rgba(214, 167, 86, .25); color: var(--gold); }
        .features .ic svg { width: 19px; height: 19px; }
        .features b { display: block; font-weight: 500; font-size: 16px; }
        .features small { color: var(--muted); font-size: 14px; }

        .mock { position: relative; padding: 26px; border-radius: 26px; background: linear-gradient(180deg, #17171a, #121214); border: 1px solid var(--line-2); box-shadow: 0 50px 90px -40px rgba(0, 0, 0, .9), 0 0 0 10px rgba(255, 255, 255, .015); }
        .mock-top { display: flex; justify-content: space-between; align-items: center; padding-bottom: 18px; border-bottom: 1px solid var(--line); }
        .mock-top b { font-weight: 500; font-size: 16px; }
        .mock-top small { display: block; color: var(--dim); font-size: 12.5px; }
        .badge { font-size: 12px; padding: 4px 12px; border-radius: 999px; background: rgba(111, 207, 151, .1); color: var(--ok); border: 1px solid rgba(111, 207, 151, .3); }
        .mock-body { display: grid; grid-template-columns: 150px 1fr; gap: 26px; align-items: center; padding: 24px 0; border-bottom: 1px solid var(--line); }
        .ring { position: relative; width: 150px; height: 150px; }
        .ring svg { width: 100%; height: 100%; transform: rotate(-90deg); }
        .ring .val { position: absolute; inset: 0; display: grid; place-items: center; text-align: center; }
        .ring .val b { font-size: 32px; font-weight: 600; line-height: 1; display: block; }
        .ring .val small { font-size: 12px; color: var(--muted); }
        .phases { display: grid; gap: 11px; font-size: 14px; }
        .phase { display: grid; grid-template-columns: 1fr auto; gap: 6px 10px; align-items: center; }
        .phase em { font-style: normal; font-size: 12px; color: var(--muted); }
        .phase .bar { grid-column: 1 / -1; height: 5px; border-radius: 9px; background: rgba(255, 255, 255, .06); overflow: hidden; }
        .phase .bar i { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, var(--gold), var(--gold-2)); }
        .phase.done .bar i { background: var(--ok); }
        .mock-foot { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; padding-top: 20px; }
        .stat { padding: 14px 16px; border-radius: 14px; background: rgba(255, 255, 255, .03); border: 1px solid var(--line); }
        .stat small { display: block; color: var(--muted); font-size: 12.5px; }
        .stat b { font-weight: 600; font-size: 19px; }
        .stat b span { font-size: 12px; color: var(--muted); font-weight: 400; }
        .mock-note { position: absolute; bottom: -22px; inset-inline-start: 30px; display: flex; gap: 10px; align-items: center; padding: 12px 16px; border-radius: 16px; font-size: 13px; background: #1b1b1e; border: 1px solid var(--line-2); box-shadow: 0 20px 40px -20px rgba(0, 0, 0, .9); }
        .mock-note i { width: 30px; height: 30px; border-radius: 10px; display: grid; place-items: center; background: rgba(214, 167, 86, .14); color: var(--gold); }
        .mock-note i svg { width: 16px; height: 16px; }

        .cta { margin: 20px 0 110px; padding: 56px; border-radius: 30px; display: flex; align-items: center; justify-content: space-between; gap: 30px; background: radial-gradient(500px 220px at 15% 50%, rgba(214, 167, 86, .18), transparent 70%), linear-gradient(180deg, #161618, #111113); border: 1px solid var(--line-2); }
        .cta h2 { font-size: clamp(1.6rem, 2.8vw, 2.3rem); font-weight: 600; margin: 0 0 6px; }
        .cta p { margin: 0; color: var(--muted); }

        footer { border-top: 1px solid var(--line); padding: 34px 0; color: var(--dim); font-size: 13.5px; }
        footer .wrap { display: flex; align-items: center; justify-content: space-between; gap: 20px; }
        footer nav { display: flex; gap: 22px; }
        footer nav a:hover { color: var(--text); }

        /* Reveal on scroll */
        .js [data-reveal] { opacity: 0; transform: translateY(24px); transition: opacity .9s cubic-bezier(.2, .7, .2, 1), transform .9s cubic-bezier(.2, .7, .2, 1); }
        .js [data-reveal].in { opacity: 1; transform: none; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition: none !important; }
            .js [data-reveal] { opacity: 1; transform: none; }
            html { scroll-behavior: auto; }
        }

        /* ── Responsive ──────────────────────────── */
        @media (max-width: 1080px) {
            .login { inset-inline-end: 0; }
            .steps { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 920px) {
            .nav-links { display: none; }
            .hero { padding: 116px 0 70px; }
            .hero-grid, .portal { grid-template-columns: 1fr; gap: 48px; }
            .visual { padding-bottom: 0; }
            .visual-frame { aspect-ratio: 4 / 3.4; }
            .login { position: relative; inset: auto; width: 100%; margin-top: -90px; margin-inline: auto; max-width: 440px; }
            .head { flex-direction: column; align-items: flex-start; }
            .bento { grid-template-columns: 1fr 1fr; grid-template-rows: 340px 240px; }
            .tile:first-child { grid-row: auto; grid-column: 1 / -1; }
            .cta { flex-direction: column; align-items: flex-start; padding: 36px; }
            section.block { padding: 80px 0; }
        }
        @media (max-width: 560px) {
            .wrap { width: calc(100% - 32px); }
            .nav-cta .btn-ghost { display: none; }
            .lead { font-size: 16.5px; }
            .hero-actions .btn { flex: 1; }
            .trust { gap: 14px; flex-direction: column; }
            .bento { grid-template-columns: 1fr; grid-template-rows: 300px 240px 240px; }
            .tile:first-child { grid-column: auto; }
            .tile figcaption { flex-direction: column; align-items: flex-start; gap: 8px; }
            .steps { grid-template-columns: 1fr; }
            .mock { padding: 20px; }
            .mock-body { grid-template-columns: 1fr; justify-items: center; }
            .phases { width: 100%; }
            .login { padding: 22px; }
            footer .wrap { flex-direction: column; text-align: center; }
        }
    </style>
    <script>document.documentElement.classList.add('js');</script>
</head>
<body>
@php
    $user = auth()->user();
    $isClient = (bool) $user?->hasRole('client');
    $home = $user ? ($isClient ? url('/client') : url('/admin')) : null;
    $loginError = $errors->getBag('clientLogin')->first('email');
@endphp

<header class="nav" id="nav">
    <div class="wrap">
        <a href="{{ route('home') }}" class="logo" aria-label="إتقان">
            <svg class="logo-mark" viewBox="0 0 40 40" fill="none" aria-hidden="true">
                <defs><linearGradient id="lg" x1="12" y1="12" x2="28" y2="28" gradientUnits="userSpaceOnUse"><stop stop-color="#f0cf8e"/><stop offset="1" stop-color="#c38f3c"/></linearGradient></defs>
                <rect x="1" y="1" width="38" height="38" rx="11" fill="#151517" stroke="rgba(214,167,86,.55)"/>
                <path d="M12 28V12h16" stroke="url(#lg)" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M17 28h11V17" stroke="url(#lg)" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" opacity=".55"/>
            </svg>
            <span><b>إتقان</b><small>COREBUILD</small></span>
        </a>
        <nav class="nav-links">
            <a href="#details">التفاصيل</a>
            <a href="#how">إزاي بنشتغل</a>
            <a href="#portal">بوابة العملاء</a>
        </nav>
        <div class="nav-cta">
            @if ($user)
                <a class="btn btn-gold" href="{{ $home }}">{{ $isClient ? 'مشروعي' : 'لوحة التحكم' }}</a>
            @else
                <a class="btn btn-ghost" href="{{ url('/admin/login') }}">دخول الفريق</a>
                <a class="btn btn-gold" href="#login">دخول العملاء</a>
            @endif
        </div>
    </div>
</header>

<main>
    <section class="hero">
        <div class="wrap hero-grid">
            <div data-reveal>
                <span class="pill"><i></i>تصميم · تشطيب · إدارة تنفيذ</span>
                <h1>تشطيب بيتك،<br><span class="gold">من غير مفاجآت.</span></h1>
                <p class="lead">بنصمم وننفّذ ونتابع كل بند في شقتك أو فيلتك، وانت شايف كل حاجة أول بأول: نسبة الإنجاز، صور الموقع، وكل جنيه اتصرف فين.</p>
                <div class="hero-actions">
                    <a class="btn btn-gold" href="{{ $home ?? '#login' }}">
                        {{ $user ? ($isClient ? 'افتح مشروعك' : 'لوحة التحكم') : 'دخول العملاء' }}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                    </a>
                    <a class="btn btn-ghost" href="#how">إزاي بنشتغل</a>
                </div>
                <div class="trust">
                    <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3h10a2 2 0 0 1 2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5a2 2 0 0 1 2-2z"/><path d="M9 8h6M9 12h6"/></svg>كشف حساب بكل جنيه</div>
                    <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>جدول تنفيذ بمواعيد</div>
                    <div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8a2 2 0 0 1 2-2h2l2-2h4l2 2h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><circle cx="12" cy="13" r="3.5"/></svg>صور ومتابعة من الموقع</div>
                </div>
            </div>

            <div class="visual" data-reveal>
                <div class="visual-frame">
                    <img src="{{ asset('images/landing/hero.jpg') }}" alt="ريسبشن بتشطيب مودرن غامق وإضاءة مخفية" fetchpriority="high">
                    <div class="live-chip"><i></i>متابعة مشروعك لحظة بلحظة</div>
                </div>

                <div class="login" id="login">
                    @if ($user)
                        <div class="welcome">
                            <div class="eyebrow">{{ $isClient ? 'بوابة العملاء' : 'فريق العمل' }}</div>
                            <h2>أهلاً، {{ \Illuminate\Support\Str::of($user->name)->before(' ') }}</h2>
                            <p>{{ $isClient ? 'انت داخل. مشروعك وكشف حسابك مستنيينك.' : 'انت داخل بحساب فريق العمل.' }}</p>
                            <a class="btn btn-gold" href="{{ $home }}">{{ $isClient ? 'افتح مشروعك' : 'افتح لوحة التحكم' }}</a>
                        </div>
                    @else
                        <div class="eyebrow">بوابة العملاء</div>
                        <h2>تابع مشروعك</h2>
                        @if ($loginError)
                            <div class="alert" role="alert">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
                                <span>{{ $loginError }}</span>
                            </div>
                        @endif
                        <form method="POST" action="{{ route('client.login') }}">
                            @csrf
                            <div class="field">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                                <input type="email" name="email" value="{{ old('email') }}" placeholder="الإيميل" autocomplete="email" dir="ltr" required aria-label="الإيميل">
                            </div>
                            <div class="field">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                                <input type="password" name="password" placeholder="كلمة السر" autocomplete="current-password" dir="ltr" required aria-label="كلمة السر">
                            </div>
                            <div class="row">
                                <label class="check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> افتكرني</label>
                            </div>
                            <button class="btn btn-gold" type="submit">دخول</button>
                        </form>
                        <p class="help">نسيت كلمة السر أو معندكش حساب؟ كلّم مدير مشروعك.</p>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <section class="block" id="details">
        <div class="wrap">
            <div class="head" data-reveal>
                <div>
                    <div class="kicker">التفاصيل</div>
                    <h2 class="title">التفاصيل هي اللي بتفرق</h2>
                </div>
                <p>خشب، إضاءة مخفية، رخام، وتوزيع مدروس للمساحة. كل تفصيلة بتتحسب في المقايسة قبل ما نبدأ، مش بعد ما نخلص.</p>
            </div>
            <div class="bento">
                <figure class="tile" data-reveal>
                    <img src="{{ asset('images/landing/lounge.jpg') }}" alt="ريسبشن بحائط خشب طبيعي ونجفة كريستال" loading="lazy">
                    <figcaption><h3>ريسبشن كلاسيك مودرن</h3><span>خشب طبيعي · نجف</span></figcaption>
                </figure>
                <figure class="tile" data-reveal>
                    <img src="{{ asset('images/landing/living.jpg') }}" alt="معيشة بحائط شرائح خشب" loading="lazy" style="object-position: center 35%">
                    <figcaption><h3>معيشة</h3><span>شرائح خشب · إضاءة</span></figcaption>
                </figure>
                <figure class="tile" data-reveal>
                    <img src="{{ asset('images/landing/corner.jpg') }}" alt="ركن جلوس بإضاءة دافية" loading="lazy" style="object-position: center 60%">
                    <figcaption><h3>ركن هادي</h3><span>ستاير · إضاءة دافية</span></figcaption>
                </figure>
            </div>
        </div>
    </section>

    <section class="block" id="how" style="background: linear-gradient(180deg, transparent, var(--bg-2) 30%, var(--bg-2) 70%, transparent)">
        <div class="wrap">
            <div class="head" data-reveal>
                <div>
                    <div class="kicker">إزاي بنشتغل</div>
                    <h2 class="title">أربع خطوات، وانت عارف كل خطوة فيهم</h2>
                </div>
                <p>مفيش مرحلة بتبدأ قبل ما اللي قبلها تخلص وتوافق عليها.</p>
            </div>
            <div class="steps">
                <div class="step" data-reveal><div class="num">01</div><h3>معاينة وتصميم</h3><p>بنعاين الموقع ونصمم معاك، وبتوافق على كل مرحلة في التصميم قبل اللي بعدها.</p></div>
                <div class="step" data-reveal><div class="num">02</div><h3>مقايسة واضحة</h3><p>كل بند بالكمية والسعر قبل التنفيذ، فانت عارف هتدفع كام وفي إيه.</p></div>
                <div class="step" data-reveal><div class="num">03</div><h3>تنفيذ بجدول</h3><p>صنايعية متخصصين ومواعيد محددة لكل مرحلة، والتأخير بيبان من بدري.</p></div>
                <div class="step" data-reveal><div class="num">04</div><h3>تسليم وكشف حساب</h3><p>بتستلم بيتك ومعاه كشف حساب نهائي فيه كل مصروف بفاتورته.</p></div>
            </div>
        </div>
    </section>

    <section class="block" id="portal">
        <div class="wrap portal">
            <div data-reveal>
                <div class="kicker">بوابة العملاء</div>
                <h2 class="title">مشروعك كله قدامك، من موبايلك</h2>
                <ul class="features">
                    <li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg></span><div><b>نسبة الإنجاز لكل مرحلة</b><small>وصور من الموقع بتتحدّث مع الشغل.</small></div></li>
                    <li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span><div><b>موافقات التصميم والمقايسة</b><small>توافق أو تطلب تعديل من غير مشاوير.</small></div></li>
                    <li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/></svg></span><div><b>كشف حساب ورصيد العهدة</b><small>كل دفعة دفعتها وكل مصروف اتصرف منها.</small></div></li>
                    <li><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg></span><div><b>إشعارات بأي جديد</b><small>مرحلة خلصت، أو مطلوب منك موافقة.</small></div></li>
                </ul>
                <a class="btn btn-gold" href="{{ $isClient ? $home : '#login' }}">{{ $isClient ? 'افتح مشروعك' : 'ادخل البوابة' }}</a>
            </div>

            <div class="mock" data-reveal aria-hidden="true">
                <div class="mock-top">
                    <div><b>فيلا · الشيخ زايد</b><small>مثال لشاشة العميل</small></div>
                    <span class="badge">قيد التنفيذ</span>
                </div>
                <div class="mock-body">
                    <div class="ring">
                        <svg viewBox="0 0 120 120"><defs><linearGradient id="rg" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#f0cf8e"/><stop offset="1" stop-color="#c38f3c"/></linearGradient></defs><circle cx="60" cy="60" r="50" fill="none" stroke="rgba(255,255,255,.07)" stroke-width="10"/><circle cx="60" cy="60" r="50" fill="none" stroke="url(#rg)" stroke-width="10" stroke-linecap="round" stroke-dasharray="314" stroke-dashoffset="100"/></svg>
                        <div class="val"><div><b>68%</b><small>الإنجاز الكلي</small></div></div>
                    </div>
                    <div class="phases">
                        <div class="phase done"><span>التصميم</span><em>اتسلم</em><div class="bar"><i style="width:100%"></i></div></div>
                        <div class="phase done"><span>المحارة</span><em>اتسلم</em><div class="bar"><i style="width:100%"></i></div></div>
                        <div class="phase"><span>الدهانات</span><em>60%</em><div class="bar"><i style="width:60%"></i></div></div>
                        <div class="phase"><span>الأرضيات</span><em>لسه</em><div class="bar"><i style="width:4%"></i></div></div>
                    </div>
                </div>
                <div class="mock-foot">
                    <div class="stat"><small>رصيد العهدة</small><b>42,500 <span>ج.م</span></b></div>
                    <div class="stat"><small>الزيارة الجاية</small><b>الخميس <span>10 ص</span></b></div>
                </div>
                <div class="mock-note"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></i>مرحلة المحارة اتسلمت النهارده</div>
            </div>
        </div>
    </section>

    <div class="wrap">
        <div class="cta" data-reveal>
            <div>
                <h2>عندك مشروع معانا؟</h2>
                <p>ادخل بالإيميل وكلمة السر اللي وصلوك من مدير المشروع، وتابع كل حاجة.</p>
            </div>
            <a class="btn btn-gold" href="{{ $isClient ? $home : '#login' }}">{{ $isClient ? 'افتح مشروعك' : 'دخول العملاء' }}</a>
        </div>
    </div>
</main>

<footer>
    <div class="wrap">
        <span>© {{ now()->year }} إتقان. كل الحقوق محفوظة.</span>
        <nav>
            <a href="#login">دخول العملاء</a>
            <a href="{{ url('/admin/login') }}">دخول الفريق</a>
        </nav>
    </div>
</footer>

<script>
    (() => {
        const nav = document.getElementById('nav');
        const onScroll = () => nav.classList.toggle('scrolled', window.scrollY > 12);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });

        const items = document.querySelectorAll('[data-reveal]');
        if (!('IntersectionObserver' in window)) { items.forEach((el) => el.classList.add('in')); return; }
        const io = new IntersectionObserver((entries) => entries.forEach((e) => {
            if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
        }), { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
        items.forEach((el, i) => { el.style.transitionDelay = (i % 4) * 80 + 'ms'; io.observe(el); });

        @if ($loginError)
            document.querySelector('#login input[name=password]')?.focus();
        @endif
    })();
</script>
</body>
</html>
