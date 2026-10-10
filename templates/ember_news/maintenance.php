<?php
$message = trim((string)($offlineMessage ?? ''));
if ($message === '') {
    $message = 'Проводим техническую реконструкцию. Скоро все снова будет доступно.';
}
$logoPath = trim((string)($logoUrl ?? '/assets/images/maintenance-logo.png'));
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow,noarchive,nosnippet,noimageindex,max-image-preview:none">
    <title>Сайт на реконструкции</title>
    <style>
        :root {
            --bg-a: #f4ead6;
            --bg-b: #ead8b8;
            --ink: #2d2924;
            --muted: #5e5345;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            width: 100%;
            height: 100%;
        }

        body {
            font-family: "Segoe UI", Tahoma, sans-serif;
            color: var(--ink);
            background:
                radial-gradient(circle at 82% 12%, rgba(255, 255, 255, 0.55) 0, rgba(255, 255, 255, 0) 35%),
                linear-gradient(170deg, var(--bg-a) 0%, var(--bg-b) 100%);
            overflow: hidden;
        }

        .stage {
            position: relative;
            width: 100%;
            height: 100%;
            display: grid;
            grid-template-rows: auto 1fr auto;
            padding: clamp(18px, 2.3vw, 34px) clamp(18px, 2.8vw, 42px);
            gap: clamp(10px, 1.6vh, 16px);
        }

        .title {
            margin: 0;
            font-size: clamp(32px, 5.4vw, 72px);
            line-height: 1;
            text-align: center;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            text-shadow: 0 3px 0 rgba(255, 255, 255, 0.4);
        }

        .subtitle {
            margin: 0;
            text-align: center;
            font-size: clamp(16px, 1.8vw, 25px);
            color: var(--muted);
            line-height: 1.45;
        }

        .art-wrap {
            width: min(1500px, 100%);
            height: 100%;
            margin: 0 auto;
            display: grid;
            align-items: center;
        }

        .art {
            width: 100%;
            max-height: 100%;
            object-fit: contain;
            filter: drop-shadow(0 22px 36px rgba(76, 52, 22, 0.22));
            user-select: none;
            pointer-events: none;
        }

        .paint-floor {
            height: clamp(12px, 1.9vh, 16px);
            border-radius: 20px;
            background: linear-gradient(90deg, #4d78bf 0%, #4c95c5 40%, #4f6ab8 100%);
            box-shadow: 0 8px 18px rgba(41, 74, 125, 0.3);
        }

        @media (max-height: 760px) {
            .title {
                font-size: clamp(28px, 4.2vw, 52px);
            }

            .subtitle {
                font-size: clamp(14px, 1.5vw, 20px);
            }
        }
    </style>
</head>
<body>
<main class="stage">
    <h1 class="title">Скоро вернемся</h1>
    <p class="subtitle"><?= htmlspecialchars($message) ?></p>

    <div class="art-wrap" aria-hidden="true">
        <img class="art" src="<?= htmlspecialchars($logoPath) ?>" alt="Иллюстрация реконструкции">
    </div>

    <div class="paint-floor"></div>
</main>
</body>
</html>
