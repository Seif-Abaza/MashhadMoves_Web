<!DOCTYPE html>
<html lang="en">

<head>
    <link rel="shortcut icon" href="{{ Tab_Icon() }}">
    <title>403 - {{ App_Name() }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@400;500;700;900&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #1e1e2e;
            font-family: 'Rubik', sans-serif;
            overflow: hidden;
        }
        /* ── Animated background particles ── */
        .bg-particles {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 0;
        }
        .particle {
            position: absolute;
            border-radius: 50%;
            opacity: 0.12;
            animation: drift linear infinite;
        }
        .particle:nth-child(1)  { width:320px; height:320px; background:#BAFA34; top:-80px;  left:-60px;  animation-duration:18s; }
        .particle:nth-child(2)  { width:220px; height:220px; background:#BAFA34; top:60%;    right:-40px; animation-duration:14s; animation-delay:-6s; }
        .particle:nth-child(3)  { width:160px; height:160px; background:#BAFA34; bottom:-40px; left:30%;  animation-duration:20s; animation-delay:-3s; }
        .particle:nth-child(4)  { width:100px; height:100px; background:#fff;    top:20%;    left:15%;    animation-duration:12s; animation-delay:-9s; opacity:0.04; }
        @keyframes drift {
            0%   { transform: translateY(0)   scale(1); }
            50%  { transform: translateY(-40px) scale(1.05); }
            100% { transform: translateY(0)   scale(1); }
        }
        /* ── Card ── */
        .error-card {
            position: relative;
            z-index: 1;
            text-align: center;
            padding: 48px 48px 40px;
            max-width: 680px;
            width: 90%;
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(186,250,52,0.12);
            border-radius: 24px;
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            box-shadow: 0 32px 80px rgba(0,0,0,0.6), 0 0 0 1px rgba(186,250,52,0.08);
            animation: cardIn 0.7s cubic-bezier(0.22,1,0.36,1) both;
        }
        @keyframes cardIn {
            from { opacity: 0; transform: translateY(40px) scale(0.96); }
            to   { opacity: 1; transform: translateY(0)    scale(1); }
        }
        /* ── Access denied image ── */
        .denied-image {
            display: block;
            width: 100%;
            max-width: 560px;
            height: auto;
            margin: 0 auto 24px;
            filter: drop-shadow(0 18px 28px rgba(0,0,0,0.55));
            animation: imageIn 0.8s 0.1s cubic-bezier(0.22,1,0.36,1) both;
        }
        @keyframes imageIn {
            from { opacity: 0; transform: scale(0.9); }
            to   { opacity: 1; transform: scale(1); }
        }
        /* ── Back link ── */
        .back-link {
            display: inline-block;
            padding: 10px 24px;
            border: 1px solid rgba(186,250,52,0.35);
            border-radius: 999px;
            color: #BAFA34;
            font-size: 13px;
            font-weight: 500;
            text-decoration: none;
            transition: background 0.2s ease, color 0.2s ease;
        }
        .back-link:hover {
            background: #BAFA34;
            color: #1e1e2e;
        }
        @media (max-width: 480px) {
            .error-card { padding: 32px 20px; }
        }
    </style>
</head>

<body>

    <!-- Background particles -->
    <div class="bg-particles">
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
    </div>

    <!-- Error card -->
    <div class="error-card">
        <img class="denied-image" src="{{ asset('assets/imgs/no_access.png') }}" alt="Access Denied">
        <a class="back-link" href="{{ route('admin.dashboard') }}">&larr; {{ __('label.dashboard') }}</a>
    </div>

</body>

</html>
