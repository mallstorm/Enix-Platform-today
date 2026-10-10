<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Скоро вернемся — EnixCMS</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, #f5e6d3 0%, #e8d4bd 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .maintenance-container {
            text-align: center;
            max-width: 800px;
            padding: 40px 20px;
            animation: fadeIn 0.8s ease-in;
        }

        .maintenance-title {
            font-size: 3.2rem;
            font-weight: 900;
            color: #2c2c2c;
            margin-bottom: 12px;
            letter-spacing: 0.05em;
            animation: slideDown 0.6s ease-out;
        }

        .maintenance-subtitle {
            font-size: 1.1rem;
            color: #8b7355;
            margin-bottom: 50px;
            font-weight: 500;
            animation: slideDown 0.6s ease-out 0.2s both;
        }

        .illustration {
            position: relative;
            height: 350px;
            margin-bottom: 40px;
            animation: slideUp 0.8s ease-out 0.3s both;
        }

        /* Robot */
        .robot {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-65%, -50%);
            z-index: 2;
        }

        .robot-head {
            width: 100px;
            height: 100px;
            background: #7a92a8;
            border: 3px solid #5a7a8a;
            border-radius: 20px;
            margin: 0 auto 8px;
            position: relative;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .robot-antenna {
            position: absolute;
            width: 8px;
            height: 40px;
            background: #5a7a8a;
            top: -38px;
            border-radius: 4px;
        }

        .robot-antenna-left {
            left: 20px;
        }

        .robot-antenna-right {
            right: 20px;
        }

        .antenna-ball {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            position: absolute;
            top: -10px;
            left: 50%;
            transform: translateX(-50%);
            animation: float 2s ease-in-out infinite;
        }

        .antenna-ball-red {
            background: #e74c3c;
            animation-delay: 0s;
        }

        .antenna-ball-yellow {
            background: #f1c40f;
            animation-delay: 0.2s;
        }

        .robot-eyes {
            display: flex;
            justify-content: center;
            gap: 18px;
            padding-top: 22px;
        }

        .eye {
            width: 24px;
            height: 32px;
            background: white;
            border-radius: 50%;
            position: relative;
            border: 2px solid #5a7a8a;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .pupil {
            width: 10px;
            height: 10px;
            background: #2c2c2c;
            border-radius: 50%;
            animation: blink 3s ease-in-out infinite;
        }

        .mouth {
            width: 8px;
            height: 8px;
            background: #2c2c2c;
            border-radius: 50%;
            margin: 12px auto 0;
        }

        .robot-body {
            width: 110px;
            height: 120px;
            background: #7a92a8;
            border: 3px solid #5a7a8a;
            border-radius: 18px;
            margin: 0 auto;
            position: relative;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .robot-lights {
            display: flex;
            justify-content: center;
            gap: 12px;
            padding-top: 24px;
        }

        .light {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            box-shadow: 0 0 8px currentColor;
        }

        .light-blue {
            background: #3498db;
            color: #3498db;
            animation: pulse 1.5s ease-in-out infinite;
        }

        .light-green {
            background: #2ecc71;
            color: #2ecc71;
            animation: pulse 1.5s ease-in-out infinite 0.3s;
        }

        .light-yellow {
            background: #f1c40f;
            color: #f1c40f;
            animation: pulse 1.5s ease-in-out infinite 0.6s;
        }

        .robot-arm {
            position: absolute;
            height: 6px;
            background: #5a7a8a;
            top: 50px;
            transform-origin: right center;
            border-radius: 3px;
        }

        .robot-arm-left {
            width: 90px;
            right: 110px;
            animation: armSwing 2s ease-in-out infinite;
        }

        .arm-ball {
            position: absolute;
            width: 18px;
            height: 18px;
            background: #5a7a8a;
            border-radius: 50%;
            top: -6px;
        }

        .arm-ball-left {
            left: -12px;
        }

        .robot-legs {
            position: absolute;
            bottom: -40px;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            gap: 20px;
        }

        .leg {
            width: 12px;
            height: 40px;
            background: #5a7a8a;
            border-radius: 6px;
        }

        /* Easel */
        .easel {
            position: absolute;
            right: 50%;
            top: 50%;
            transform: translate(35%, -50%);
            z-index: 1;
        }

        .easel-stand {
            position: relative;
            margin: 0 auto;
        }

        .easel-leg {
            position: absolute;
            width: 12px;
            height: 150px;
            background: #a67c52;
            bottom: -80px;
            transform-origin: top;
        }

        .easel-leg-left {
            left: -30px;
            transform: rotate(-25deg);
        }

        .easel-leg-right {
            right: -30px;
            transform: rotate(25deg);
        }

        .easel-support {
            position: absolute;
            width: 8px;
            height: 100px;
            background: #8b6941;
            left: 50%;
            transform: translateX(-50%);
            top: -100px;
            border-radius: 4px;
        }

        .canvas {
            width: 200px;
            height: 140px;
            background: white;
            border: 8px solid #d4a574;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            position: relative;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
        }

        .canvas-text {
            font-size: 4rem;
            font-weight: 900;
            letter-spacing: 0.1em;
            font-family: 'Arial', sans-serif;
        }

        .canvas-letter {
            display: inline-block;
            animation: paintStroke 0.8s ease-out both;
        }

        .canvas-letter:nth-child(1) { color: #e74c3c; animation-delay: 0.2s; }
        .canvas-letter:nth-child(2) { color: #3498db; animation-delay: 0.4s; }
        .canvas-letter:nth-child(3) { color: #2ecc71; animation-delay: 0.6s; }

        .easel-palette {
            position: absolute;
            bottom: -50px;
            left: 50%;
            transform: translateX(-50%);
            width: 120px;
            height: 80px;
            background: #c9a961;
            border: 3px solid #a67c52;
            border-radius: 60px 60px 20px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }

        .palette-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        }

        .palette-dot:nth-child(1) { background: #e74c3c; }
        .palette-dot:nth-child(2) { background: #3498db; }
        .palette-dot:nth-child(3) { background: #2ecc71; }

        .brush {
            position: absolute;
            width: 8px;
            height: 60px;
            background: #5a4a3a;
            bottom: -60px;
            right: -40px;
            transform: rotate(-15deg);
            border-radius: 4px 4px 8px 8px;
        }

        .brush-bristles {
            position: absolute;
            width: 14px;
            height: 12px;
            background: #8b7d6b;
            bottom: -8px;
            left: -3px;
            border-radius: 50%;
        }

        .shadow {
            position: absolute;
            bottom: -60px;
            left: 50%;
            transform: translateX(-50%);
            width: 300px;
            height: 30px;
            background: radial-gradient(ellipse at center, rgba(0, 0, 0, 0.15), transparent 70%);
            border-radius: 50%;
            z-index: -1;
        }

        .maintenance-info {
            margin-top: 40px;
            animation: slideDown 0.6s ease-out 0.5s both;
        }

        .maintenance-status {
            display: inline-block;
            padding: 12px 24px;
            background: rgba(255, 255, 255, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.6);
            border-radius: 25px;
            color: #5a4a3a;
            font-size: 0.95rem;
            font-weight: 500;
            backdrop-filter: blur(10px);
        }

        /* Animations */
        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes float {
            0%, 100% {
                transform: translateX(-50%) translateY(0);
            }
            50% {
                transform: translateX(-50%) translateY(-8px);
            }
        }

        @keyframes armSwing {
            0%, 100% {
                transform: rotate(0deg);
            }
            50% {
                transform: rotate(-20deg);
            }
        }

        @keyframes blink {
            0%, 90%, 100% {
                opacity: 1;
            }
            92%, 98% {
                opacity: 0;
            }
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 0.6;
                transform: scale(1);
            }
            50% {
                opacity: 1;
                transform: scale(1.1);
            }
        }

        @keyframes paintStroke {
            from {
                opacity: 0;
                transform: scale(0.8) rotate(-5deg);
            }
            to {
                opacity: 1;
                transform: scale(1) rotate(0deg);
            }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .maintenance-title {
                font-size: 2.2rem;
            }

            .maintenance-subtitle {
                font-size: 1rem;
            }

            .illustration {
                height: 280px;
            }

            .canvas {
                width: 160px;
                height: 110px;
            }

            .canvas-text {
                font-size: 2.8rem;
            }
        }
    </style>
</head>
<body>
    <div class="maintenance-container">
        <h1 class="maintenance-title">СКОРО ВЕРНЕМСЯ</h1>
        <p class="maintenance-subtitle">Сайт находится на глобальной реконструкции</p>

        <div class="illustration">
            <div class="shadow"></div>

            <!-- Robot -->
            <div class="robot">
                <div class="robot-head">
                    <div class="robot-antenna robot-antenna-left">
                        <div class="antenna-ball antenna-ball-red"></div>
                    </div>
                    <div class="robot-antenna robot-antenna-right">
                        <div class="antenna-ball antenna-ball-yellow"></div>
                    </div>
                    <div class="robot-eyes">
                        <div class="eye">
                            <div class="pupil"></div>
                        </div>
                        <div class="eye">
                            <div class="pupil"></div>
                        </div>
                    </div>
                    <div class="mouth"></div>
                </div>
                <div class="robot-body">
                    <div class="robot-lights">
                        <div class="light light-blue"></div>
                        <div class="light light-green"></div>
                        <div class="light light-yellow"></div>
                    </div>
                </div>
                <div class="robot-arm robot-arm-left">
                    <div class="arm-ball arm-ball-left"></div>
                </div>
                <div class="robot-legs">
                    <div class="leg"></div>
                    <div class="leg"></div>
                </div>
            </div>

            <!-- Easel with Canvas -->
            <div class="easel">
                <div class="easel-support"></div>
                <div class="canvas">
                    <div class="canvas-text">
                        <span class="canvas-letter">А</span><span class="canvas-letter">Б</span><span class="canvas-letter">Е</span>
                    </div>
                </div>
                <div class="easel-palette">
                    <div class="palette-dot"></div>
                    <div class="palette-dot"></div>
                    <div class="palette-dot"></div>
                </div>
                <div class="brush">
                    <div class="brush-bristles"></div>
                </div>
                <div class="easel-stand">
                    <div class="easel-leg easel-leg-left"></div>
                    <div class="easel-leg easel-leg-right"></div>
                </div>
            </div>
        </div>

        <div class="maintenance-info">
            <div class="maintenance-status">
                ⏱ Обновление в процессе — скоро всё будет готово!
            </div>
        </div>
    </div>
</body>
</html>
