<?php
/**
 * Mobile-first welcome gate → Continue opens member login.
 */
require_once __DIR__ . '/config/database.php';

$company = setting('company_name', 'Sniper Money');
$tagline = setting('company_tagline', 'Trade with precision. Grow with your network.');
$logoUrl = company_logo_url();
$favUrl = company_favicon_url();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#070b10">
    <title><?= e($company) ?> — Welcome</title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500;600&family=IBM+Plex+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/welcome.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/welcome.css') ?>">
</head>
<body class="wc-body">
<div class="wc-app" id="wcApp">
    <div class="wc-stage" aria-hidden="true"></div>

    <div class="wc-carousel" id="wcCarousel">
        <div class="wc-track" id="wcTrack">
            <section class="wc-slide" data-slide="0">
                <header class="wc-brand">
                    <?php if ($logoUrl): ?>
                        <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
                    <?php else: ?>
                        <div class="wc-brand-mark">S</div>
                    <?php endif; ?>
                    <div>
                        <h1><?= e($company) ?></h1>
                        <p>Next-generation USDT desk</p>
                    </div>
                </header>
                <div class="wc-hero">
                    <div class="wc-orb" aria-hidden="true">
                        <div>
                            <strong>USDT</strong>
                            <span>Trading desk</span>
                        </div>
                    </div>
                </div>
                <div class="wc-copy">
                    <h2>Trade smarter.<br><em>Build faster.</em></h2>
                    <p><?= e($tagline) ?></p>
                </div>
                <div class="wc-features" aria-label="Highlights">
                    <article><i aria-hidden="true">S</i><strong>Secure</strong><small>Your assets</small></article>
                    <article><i aria-hidden="true">F</i><strong>Fast</strong><small>Daily margin</small></article>
                    <article><i aria-hidden="true">A</i><strong>Advanced</strong><small>Level ROI</small></article>
                    <article><i aria-hidden="true">G</i><strong>Global</strong><small>USDT desk</small></article>
                </div>
            </section>

            <section class="wc-slide" data-slide="1">
                <header class="wc-brand">
                    <?php if ($logoUrl): ?>
                        <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
                    <?php else: ?>
                        <div class="wc-brand-mark">S</div>
                    <?php endif; ?>
                    <div>
                        <h1><?= e($company) ?></h1>
                        <p>Daily trade margin · 2X cap</p>
                    </div>
                </header>
                <div class="wc-hero">
                    <div class="wc-chart" aria-hidden="true">
                        <svg viewBox="0 0 360 180">
                            <g stroke="rgba(232,238,244,0.08)" stroke-width="1">
                                <path d="M0 30H360M0 70H360M0 110H360M0 150H360"/>
                            </g>
                            <path d="M10 140 C 50 132, 80 108, 110 116 S 160 86, 200 94 S 250 62, 300 72 S 340 48, 352 42" fill="none" stroke="#22c55e" stroke-width="2.4"/>
                            <g fill="#22c55e">
                                <rect x="40" y="100" width="10" height="28"/><rect x="70" y="88" width="10" height="36"/>
                                <rect x="100" y="78" width="10" height="40" fill="#ef4444"/><rect x="130" y="70" width="10" height="42"/>
                                <rect x="160" y="62" width="10" height="44"/><rect x="190" y="54" width="10" height="40" fill="#ef4444"/>
                                <rect x="220" y="48" width="10" height="46"/><rect x="250" y="42" width="10" height="44"/>
                                <rect x="280" y="36" width="10" height="42"/><rect x="310" y="30" width="10" height="40"/>
                            </g>
                        </svg>
                    </div>
                </div>
                <div class="wc-copy">
                    <h2>0.50% daily margin<br><em>up to 2X</em></h2>
                    <p>Boosters lift your rate. Working income and trade margin stay on separate rails.</p>
                </div>
            </section>

            <section class="wc-slide" data-slide="2">
                <header class="wc-brand">
                    <?php if ($logoUrl): ?>
                        <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
                    <?php else: ?>
                        <div class="wc-brand-mark">S</div>
                    <?php endif; ?>
                    <div>
                        <h1><?= e($company) ?></h1>
                        <p>Sponsor · Level · Salary</p>
                    </div>
                </header>
                <div class="wc-hero">
                    <div class="wc-orb" aria-hidden="true" style="max-width:240px">
                        <div>
                            <strong>20%</strong>
                            <span>Sponsor book</span>
                        </div>
                    </div>
                </div>
                <div class="wc-copy">
                    <h2>Open your desk.<br><em>Grow the book.</em></h2>
                    <p>Continue to member login, or create a new trading ID in one tap.</p>
                </div>
            </section>
        </div>
    </div>

    <div class="wc-dots" id="wcDots" aria-label="Slides">
        <button type="button" class="is-on" data-go="0" aria-label="Slide 1"></button>
        <button type="button" data-go="1" aria-label="Slide 2"></button>
        <button type="button" data-go="2" aria-label="Slide 3"></button>
    </div>

    <div class="wc-actions">
        <a class="wc-continue" href="user/login.php">Continue <span aria-hidden="true">→</span></a>
        <a class="wc-register" href="user/register.php">New here? <strong>Open an ID</strong></a>
    </div>
</div>
<script>
(() => {
    const track = document.getElementById('wcTrack');
    const dots = [...document.querySelectorAll('#wcDots button')];
    let i = 0;
    const go = (n) => {
        i = (n + 3) % 3;
        track.style.transform = 'translateX(' + (-i * 33.3333) + '%)';
        dots.forEach((d, idx) => d.classList.toggle('is-on', idx === i));
    };
    dots.forEach((d) => d.addEventListener('click', () => go(+d.dataset.go)));
    let startX = 0;
    const carousel = document.getElementById('wcCarousel');
    carousel.addEventListener('touchstart', (e) => { startX = e.changedTouches[0].clientX; }, { passive: true });
    carousel.addEventListener('touchend', (e) => {
        const dx = e.changedTouches[0].clientX - startX;
        if (Math.abs(dx) < 40) return;
        go(i + (dx < 0 ? 1 : -1));
    }, { passive: true });
    setInterval(() => go(i + 1), 4500);
})();
</script>
<?php require __DIR__ . '/includes/telegram_chat_widget.php'; ?>
</body>
</html>
