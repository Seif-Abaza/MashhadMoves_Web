<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>VideoPipeline — asset {{ $assetId }}</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #0b0b0f;
            color: #e8e8ef;
            font: 15px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif;
        }
        main { width: min(1100px, 100%); padding: 24px; }
        h1 { font-size: 16px; font-weight: 600; margin: 0 0 12px; color: #9a9ab0; }
        .vp-player, .vp-video {
            width: 100%;
            aspect-ratio: 16 / 9;
            background: #000;
            border-radius: 12px;
            overflow: hidden;
        }
        .vp-video { display: block; }
    </style>
</head>
<body>
    <main>
        <h1>VideoPipeline — asset {{ $assetId }}</h1>
        <x-videopipeline-player :asset-id="$assetId" />
    </main>
</body>
</html>
