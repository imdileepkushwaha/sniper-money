<?php
$lpCompany = $company ?? setting('company_name', 'Binary MLM');
$lpLogo = $logoUrl ?? company_logo_url();
$lpPhone = (string) setting('contact_phone', '');
$lpWhatsapp = preg_replace('/\D+/', '', (string) setting('contact_whatsapp', ''));
$lpEmail = (string) setting('contact_email', setting('support_email', ''));
$lpSocialIcons = [
    'Facebook' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 9h3V6h-3c-2.2 0-4 1.8-4 4v2H8v3h2v7h3v-7h2.6l.4-3H13v-2c0-.6.4-1 1-1z"/></svg>',
    'Instagram' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="0.8" fill="currentColor" stroke="none"/></svg>',
    'Twitter' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.6 3H20.4l-6.1 7 7.2 11h-5.5l-4.3-6.5L6.8 21H4l6.6-7.6L3.6 3h5.6l3.9 6L17.6 3zm-1 16.2h1.6L7.5 4.7H5.8l10.8 14.5z"/></svg>',
    'YouTube' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12.2s0-3.2-.4-4.6c-.2-.9-.9-1.6-1.8-1.8C18.2 5.4 12 5.4 12 5.4s-6.2 0-7.8.4c-.9.2-1.6.9-1.8 1.8C2 9 2 12.2 2 12.2s0 3.2.4 4.6c.2.9.9 1.6 1.8 1.8 1.6.4 7.8.4 7.8.4s6.2 0 7.8-.4c.9-.2 1.6-.9 1.8-1.8.4-1.4.4-4.6.4-4.6zM10 15.5v-6.6l5.2 3.3-5.2 3.3z"/></svg>',
    'Telegram' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.5 4.4 3.7 11.2c-1.2.5-1.2 1.1-.2 1.4l4.6 1.4 1.8 5.4c.2.6.1.9.8.9.4 0 .6-.2.8-.4l2.6-2.5 5.4 4c1 .5 1.7.3 1.9-.9l3.5-16.4c.3-1.4-.5-2-1.4-1.6zM9.3 13.7l8.8-5.5c.4-.3.8 0 .5.3l-7.5 6.8-.3 3.2-1.5-4.8z"/></svg>',
];
$lpSocial = [];
foreach ([
    'Facebook' => 'contact_facebook',
    'Instagram' => 'contact_instagram',
    'Twitter' => 'contact_twitter',
    'YouTube' => 'contact_youtube',
    'Telegram' => 'contact_telegram',
] as $label => $key) {
    $url = trim((string) setting($key, ''));
    if ($url !== '') {
        $lpSocial[] = ['label' => $label, 'url' => $url, 'icon' => $lpSocialIcons[$label]];
    }
}
$lpPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$lpHome = $lpPage === 'index.php' ? '' : 'index.php';
?>
    <footer class="lp-foot">
        <div class="lp-foot-glow" aria-hidden="true"></div>
        <div class="lp-shell">
            <div class="lp-foot-intro">
                <div class="lp-foot-brand-block">
                    <?php if ($lpLogo): ?>
                    <img src="<?= e($lpLogo) ?>" alt="<?= e($lpCompany) ?>" class="lp-foot-logo">
                    <?php endif; ?>
                    <strong class="lp-foot-brand"><?= e($lpCompany) ?></strong>
                    <p>Trading-style member desk for daily margin, team income, and clear payouts.</p>
                    <?php if ($lpSocial): ?>
                    <div class="lp-foot-social" aria-label="Social media">
                        <?php foreach ($lpSocial as $item): ?>
                        <a href="<?= e($item['url']) ?>" target="_blank" rel="noopener" aria-label="<?= e($item['label']) ?>" title="<?= e($item['label']) ?>"><?= $item['icon'] ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <a href="user/register.php" class="lp-foot-join">
                    <span>Open trading ID</span>
                    <span class="lp-foot-join-arrow" aria-hidden="true">→</span>
                </a>
            </div>

            <div class="lp-foot-grid">
                <nav class="lp-foot-col" aria-label="Explore">
                    <h3>Explore</h3>
                    <a href="<?= e($lpHome) ?>#about">About</a>
                    <a href="<?= e($lpHome) ?>#how">How it works</a>
                    <a href="<?= e($lpHome) ?>#income">Income plans</a>
                    <a href="<?= e($lpHome) ?>#stories">Member stories</a>
                </nav>
                <nav class="lp-foot-col" aria-label="Members">
                    <h3>Members</h3>
                    <a href="user/register.php">Register</a>
                    <a href="user/login.php">Member login</a>
                    <a href="franchise/login.php">Franchise login</a>
                    <a href="contact.php">Contact</a>
                    <a href="admin/login.php">Admin login</a>
                </nav>
                <div class="lp-foot-col lp-foot-reach">
                    <h3>Reach us</h3>
                    <?php if ($lpPhone !== ''): ?>
                    <a href="tel:<?= e(preg_replace('/\s+/', '', $lpPhone)) ?>">
                        <span class="lp-foot-reach-label">Phone</span>
                        <span class="lp-foot-reach-value"><?= e($lpPhone) ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($lpWhatsapp !== ''): ?>
                    <a href="https://wa.me/<?= e($lpWhatsapp) ?>" target="_blank" rel="noopener">
                        <span class="lp-foot-reach-label">WhatsApp</span>
                        <span class="lp-foot-reach-value">Chat with support</span>
                    </a>
                    <?php endif; ?>
                    <?php if ($lpEmail !== ''): ?>
                    <a href="mailto:<?= e($lpEmail) ?>">
                        <span class="lp-foot-reach-label">Email</span>
                        <span class="lp-foot-reach-value"><?= e($lpEmail) ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($lpPhone === '' && $lpWhatsapp === '' && $lpEmail === ''): ?>
                    <a href="contact.php">
                        <span class="lp-foot-reach-label">Support</span>
                        <span class="lp-foot-reach-value">Open contact form</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="lp-foot-bottom">
                <span>&copy; <?= date('Y') ?> <?= e($lpCompany) ?>. All rights reserved.</span>
                <a href="contact.php">Need help? Contact support</a>
            </div>
        </div>
    </footer>

    <script>
    (function () {
        var header = document.getElementById('lpHeader');
        var btn = document.getElementById('lpNavToggle');
        var drawer = document.getElementById('lpDrawer');

        function onScroll() {
            if (!header) return;
            header.classList.toggle('is-scrolled', window.scrollY > 24);
        }
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });

        if (btn && drawer) {
            btn.addEventListener('click', function () {
                var open = drawer.hasAttribute('hidden');
                if (open) drawer.removeAttribute('hidden');
                else drawer.setAttribute('hidden', '');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (header && open) header.classList.add('is-scrolled');
            });
            drawer.querySelectorAll('a').forEach(function (a) {
                a.addEventListener('click', function () {
                    drawer.setAttribute('hidden', '');
                    btn.setAttribute('aria-expanded', 'false');
                });
            });
        }

        var carousel = document.getElementById('lpStoriesCarousel');
        var track = document.getElementById('lpStoriesTrack');
        var prev = document.getElementById('lpStoriesPrev');
        var next = document.getElementById('lpStoriesNext');
        var dotsWrap = document.getElementById('lpStoriesDots');
        if (carousel && track && prev && next && dotsWrap) {
            var index = 0;
            var timer = 0;
            var startX = 0;
            var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            function cards() {
                return Array.prototype.slice.call(track.querySelectorAll('.lp-story'));
            }

            function visibleCount() {
                var value = parseInt(window.getComputedStyle(track).getPropertyValue('--lp-story-visible'), 10);
                return value > 0 ? value : 1;
            }

            function maxIndex() {
                return Math.max(0, cards().length - visibleCount());
            }

            function stepSize() {
                var card = cards()[0];
                if (!card) return 0;
                var styles = window.getComputedStyle(track);
                var gap = parseFloat(styles.columnGap || styles.gap) || 0;
                return card.getBoundingClientRect().width + gap;
            }

            function renderDots() {
                var total = maxIndex() + 1;
                dotsWrap.innerHTML = '';
                for (var i = 0; i < total; i++) {
                    var dot = document.createElement('button');
                    dot.type = 'button';
                    dot.className = 'lp-stories-dot' + (i === index ? ' is-active' : '');
                    dot.setAttribute('aria-label', 'Show stories ' + (i + 1));
                    dot.setAttribute('aria-selected', i === index ? 'true' : 'false');
                    dot.addEventListener('click', function (page) {
                        return function () { goTo(page); restart(); };
                    }(i));
                    dotsWrap.appendChild(dot);
                }
            }

            function goTo(nextIndex) {
                var max = maxIndex();
                if (nextIndex > max) index = 0;
                else if (nextIndex < 0) index = max;
                else index = nextIndex;
                track.style.transform = 'translate3d(' + (-index * stepSize()) + 'px, 0, 0)';
                renderDots();
            }

            function restart() {
                if (reduceMotion) return;
                window.clearInterval(timer);
                timer = window.setInterval(function () { goTo(index + 1); }, 5000);
            }

            prev.addEventListener('click', function () { goTo(index - 1); restart(); });
            next.addEventListener('click', function () { goTo(index + 1); restart(); });
            carousel.addEventListener('mouseenter', function () { window.clearInterval(timer); });
            carousel.addEventListener('mouseleave', restart);
            carousel.addEventListener('focusin', function () { window.clearInterval(timer); });
            carousel.addEventListener('focusout', restart);
            track.addEventListener('pointerdown', function (e) { startX = e.clientX; });
            track.addEventListener('pointerup', function (e) {
                var delta = e.clientX - startX;
                if (Math.abs(delta) < 40) return;
                goTo(delta < 0 ? index + 1 : index - 1);
                restart();
            });
            window.addEventListener('resize', function () { goTo(Math.min(index, maxIndex())); });

            goTo(0);
            restart();
        }
    })();
    </script>
<?php require __DIR__ . '/telegram_chat_widget.php'; ?>
</body>
</html>
