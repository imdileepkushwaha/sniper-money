<?php
require_once __DIR__ . '/config/database.php';

$company = setting('company_name', 'Binary MLM');
$logoUrl = company_logo_url();
$tagline = setting('company_tagline', 'Trade with precision. Grow with your network.');
$pageTitle = $company . ' — Trade · Network · Growth';
$pageDescription = $company . ' — a trading-style member platform for daily margin, team income, and transparent wallets.';
require __DIR__ . '/includes/site_header.php';
?>
    <main>
        <section class="lp-hero">
            <div class="lp-hero-stage" aria-hidden="true">
                <div class="lp-hero-grid"></div>
            </div>

            <div class="lp-shell lp-hero-shell">
                <div class="lp-hero-copy">
                    <p class="lp-hero-kicker"><i></i> Live desk · <?= e($company) ?></p>
                    <h1>Snipe the move.<br><span>Build the book.</span></h1>
                    <p class="lp-hero-lead"><?= e($tagline) ?></p>
                    <div class="lp-hero-cta">
                        <a href="user/register.php" class="lp-btn lp-btn-primary">Open trading ID</a>
                        <a href="user/login.php" class="lp-btn lp-btn-line">Member login</a>
                    </div>
                    <div class="lp-hero-stats">
                        <div>
                            <small>Daily margin</small>
                            <strong class="lp-up">0.50%</strong>
                        </div>
                        <div>
                            <small>Cap</small>
                            <strong>2X</strong>
                        </div>
                        <div>
                            <small>Desk</small>
                            <strong>USDT</strong>
                        </div>
                    </div>
                </div>

                <aside class="lp-chart" aria-label="Sample trading chart">
                    <div class="lp-chart-top">
                        <div>
                            <strong>SNP / USDT</strong>
                            <div>Network index</div>
                        </div>
                        <span>+2.48%</span>
                    </div>
                    <svg viewBox="0 0 520 260" role="img" aria-hidden="true">
                        <defs>
                            <linearGradient id="lpLineFill" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#22c55e" stop-opacity="0.28"/>
                                <stop offset="100%" stop-color="#22c55e" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        <g stroke="rgba(232,238,244,0.08)" stroke-width="1">
                            <path d="M0 40H520M0 90H520M0 140H520M0 190H520M0 240H520"/>
                        </g>
                        <path d="M8 190 C 60 180, 90 150, 130 158 S 190 120, 230 128 S 290 90, 340 102 S 410 70, 460 78 S 500 60, 512 54 L 512 250 L 8 250 Z" fill="url(#lpLineFill)"/>
                        <path d="M8 190 C 60 180, 90 150, 130 158 S 190 120, 230 128 S 290 90, 340 102 S 410 70, 460 78 S 500 60, 512 54" fill="none" stroke="#22c55e" stroke-width="2.2"/>
                        <g class="lp-candle">
                            <line x1="48" y1="150" x2="48" y2="210" stroke="#22c55e" stroke-width="2"/>
                            <rect x="42" y="162" width="12" height="32" fill="#22c55e"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="88" y1="138" x2="88" y2="198" stroke="#ef4444" stroke-width="2"/>
                            <rect x="82" y="150" width="12" height="28" fill="#ef4444"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="128" y1="120" x2="128" y2="176" stroke="#22c55e" stroke-width="2"/>
                            <rect x="122" y="132" width="12" height="30" fill="#22c55e"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="168" y1="128" x2="168" y2="188" stroke="#22c55e" stroke-width="2"/>
                            <rect x="162" y="140" width="12" height="26" fill="#22c55e"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="208" y1="108" x2="208" y2="170" stroke="#ef4444" stroke-width="2"/>
                            <rect x="202" y="122" width="12" height="30" fill="#ef4444"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="248" y1="96" x2="248" y2="158" stroke="#22c55e" stroke-width="2"/>
                            <rect x="242" y="108" width="12" height="34" fill="#22c55e"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="288" y1="88" x2="288" y2="150" stroke="#22c55e" stroke-width="2"/>
                            <rect x="282" y="100" width="12" height="28" fill="#22c55e"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="328" y1="102" x2="328" y2="164" stroke="#ef4444" stroke-width="2"/>
                            <rect x="322" y="114" width="12" height="30" fill="#ef4444"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="368" y1="78" x2="368" y2="142" stroke="#22c55e" stroke-width="2"/>
                            <rect x="362" y="90" width="12" height="32" fill="#22c55e"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="408" y1="70" x2="408" y2="128" stroke="#22c55e" stroke-width="2"/>
                            <rect x="402" y="82" width="12" height="28" fill="#22c55e"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="448" y1="62" x2="448" y2="120" stroke="#ef4444" stroke-width="2"/>
                            <rect x="442" y="74" width="12" height="26" fill="#ef4444"/>
                        </g>
                        <g class="lp-candle">
                            <line x1="488" y1="48" x2="488" y2="108" stroke="#22c55e" stroke-width="2"/>
                            <rect x="482" y="58" width="12" height="32" fill="#22c55e"/>
                        </g>
                    </svg>
                    <div class="lp-chart-foot">
                        <span>1D · 1W · 1M</span>
                        <span>Volume rising</span>
                    </div>
                </aside>
            </div>
        </section>

        <section class="lp-section lp-about" id="about">
            <div class="lp-shell">
                <div class="lp-about-panel">
                    <aside class="lp-about-aside">
                        <p class="lp-kicker">About desk</p>
                        <p class="lp-about-mark"><?= e(strtoupper(substr($company, 0, 1))) ?></p>
                        <p class="lp-about-aside-name"><?= e($company) ?></p>
                        <p class="lp-about-aside-tag">TRADE · NETWORK · PAYOUT</p>
                    </aside>
                    <div class="lp-about-main">
                        <h2>A trading floor for members, not a confusing dashboard</h2>
                        <p class="lp-about-lead">
                            <?= e($company) ?> brings daily trade margin, team income, and wallets onto one terminal —
                            so every partner can see how value moves.
                        </p>
                        <div class="lp-about-copy">
                            <p>
                                Activate your ID, track margin and team volume, and manage withdrawals
                                from a single member login.
                            </p>
                            <p>
                                Clear plan rules, live reports, and support when you need a desk check.
                            </p>
                        </div>
                        <ul class="lp-about-rail">
                            <li>
                                <span class="lp-about-rail-n">01</span>
                                <strong>Member terminal</strong>
                                <span>Wallet, team tree, KYC, and reports in one login.</span>
                            </li>
                            <li>
                                <span class="lp-about-rail-n">02</span>
                                <strong>Plan tape</strong>
                                <span>Income rules stay visible before you scale the book.</span>
                            </li>
                            <li>
                                <span class="lp-about-rail-n">03</span>
                                <strong>Desk support</strong>
                                <span>Reach the team by contact form, phone, or WhatsApp.</span>
                            </li>
                        </ul>
                        <a href="contact.php" class="lp-btn lp-btn-primary lp-about-cta">Talk to the desk</a>
                    </div>
                </div>
            </div>
        </section>

        <section class="lp-section lp-how" id="how">
            <div class="lp-shell">
                <header class="lp-how-head">
                    <div>
                        <p class="lp-kicker">How it works</p>
                        <h2>Three steps from ID to payout</h2>
                    </div>
                    <p class="lp-how-sub">Register, activate your position, then track margin and team income until withdrawal.</p>
                </header>

                <ol class="lp-journey">
                    <li class="lp-journey-step">
                        <div class="lp-journey-index">
                            <span>01</span>
                            <i class="lp-journey-dot" aria-hidden="true"></i>
                        </div>
                        <div class="lp-journey-body">
                            <h3>Open your ID</h3>
                            <p>Create a member account with a sponsor code and complete your profile.</p>
                            <a href="user/register.php" class="lp-journey-link">Start registration →</a>
                        </div>
                    </li>
                    <li class="lp-journey-step">
                        <div class="lp-journey-index">
                            <span>02</span>
                            <i class="lp-journey-dot" aria-hidden="true"></i>
                        </div>
                        <div class="lp-journey-body">
                            <h3>Activate position</h3>
                            <p>Choose a package and activate so daily margin and team income can start.</p>
                            <span class="lp-journey-meta">Package · T-PIN · Product</span>
                        </div>
                    </li>
                    <li class="lp-journey-step">
                        <div class="lp-journey-index">
                            <span>03</span>
                            <i class="lp-journey-dot" aria-hidden="true"></i>
                        </div>
                        <div class="lp-journey-body">
                            <h3>Track &amp; withdraw</h3>
                            <p>Watch trade margin and working income in your wallets, then request payout.</p>
                            <a href="user/login.php" class="lp-journey-link">Go to member login →</a>
                        </div>
                    </li>
                </ol>
            </div>
        </section>

        <section class="lp-section lp-income-sec" id="income">
            <div class="lp-shell">
                <header class="lp-income-head">
                    <div>
                        <p class="lp-kicker">Income rails</p>
                        <h2>Earnings mapped like a trading book</h2>
                    </div>
                    <p class="lp-income-sub">Daily margin, booster, team, and salary rails — shown as per the company plan.</p>
                </header>

                <ul class="lp-income-grid">
                    <li class="lp-income-tile">
                        <span class="lp-income-tile-n">01</span>
                        <strong>Daily trade margin</strong>
                        <p>Activated IDs earn a daily margin on principal, tracked up to the plan cap.</p>
                        <span class="lp-income-chip">0.50% · 2X cap</span>
                    </li>
                    <li class="lp-income-tile">
                        <span class="lp-income-tile-n">02</span>
                        <strong>Booster &amp; team booster</strong>
                        <p>Hit the early direct and team targets to lift your daily margin rate.</p>
                        <span class="lp-income-chip">7 day · 15 day</span>
                    </li>
                    <li class="lp-income-tile">
                        <span class="lp-income-tile-n">03</span>
                        <strong>Level ROI income</strong>
                        <p>Earn a share of downline daily margin across open levels in your book.</p>
                        <span class="lp-income-chip">ROI to ROI</span>
                    </li>
                    <li class="lp-income-tile">
                        <span class="lp-income-tile-n">04</span>
                        <strong>Safety salary</strong>
                        <p>Qualify team and business slabs for a fixed salary over the set weeks.</p>
                        <span class="lp-income-chip">Rank · Volume · Weeks</span>
                    </li>
                </ul>

                <div class="lp-income-foot">
                    <p>See your live income summary anytime after login.</p>
                    <a href="user/register.php" class="lp-btn lp-btn-primary">Open your ID</a>
                </div>
            </div>
        </section>

        <section class="lp-section lp-stories" id="stories">
            <div class="lp-shell">
                <header class="lp-stories-head">
                    <div>
                        <p class="lp-kicker">Desk notes</p>
                        <h2>What members say</h2>
                    </div>
                    <div class="lp-stories-head-right">
                        <p class="lp-stories-sub">Feedback from partners using <?= e($company) ?> for team growth and payouts.</p>
                        <div class="lp-stories-nav" aria-label="Testimonial carousel">
                            <button type="button" class="lp-stories-btn" id="lpStoriesPrev" aria-label="Previous story">‹</button>
                            <button type="button" class="lp-stories-btn" id="lpStoriesNext" aria-label="Next story">›</button>
                        </div>
                    </div>
                </header>

                <div class="lp-stories-carousel" id="lpStoriesCarousel" aria-roledescription="carousel" aria-label="Member stories">
                    <div class="lp-stories-viewport">
                    <div class="lp-stories-track" id="lpStoriesTrack">
                        <blockquote class="lp-story">
                            <p class="lp-story-quote">“Daily margin and team income sit on one screen. I can read the book without jumping across reports.”</p>
                            <footer class="lp-story-meta">
                                <span class="lp-story-avatar" aria-hidden="true">RK</span>
                                <div>
                                    <strong>Ravi Kumar</strong>
                                    <span>Team leader</span>
                                </div>
                            </footer>
                        </blockquote>
                        <blockquote class="lp-story">
                            <p class="lp-story-quote">“Registration to activation was clean. Support answered the same day on a KYC question.”</p>
                            <footer class="lp-story-meta">
                                <span class="lp-story-avatar" aria-hidden="true">PS</span>
                                <div>
                                    <strong>Priya Sharma</strong>
                                    <span>Direct partner</span>
                                </div>
                            </footer>
                        </blockquote>
                        <blockquote class="lp-story">
                            <p class="lp-story-quote">“Plan rules are clear. Margin, booster, and level income all show in the wallet.”</p>
                            <footer class="lp-story-meta">
                                <span class="lp-story-avatar" aria-hidden="true">AM</span>
                                <div>
                                    <strong>Amit Mehta</strong>
                                    <span>Member</span>
                                </div>
                            </footer>
                        </blockquote>
                        <blockquote class="lp-story">
                            <p class="lp-story-quote">“Tree view made placement simple. Closing and matching finally feel transparent.”</p>
                            <footer class="lp-story-meta">
                                <span class="lp-story-avatar" aria-hidden="true">NS</span>
                                <div>
                                    <strong>Neha Singh</strong>
                                    <span>Team builder</span>
                                </div>
                            </footer>
                        </blockquote>
                        <blockquote class="lp-story">
                            <p class="lp-story-quote">“Wallet credits and withdrawals stay in sync. Weekend margin payout is easy to follow.”</p>
                            <footer class="lp-story-meta">
                                <span class="lp-story-avatar" aria-hidden="true">VK</span>
                                <div>
                                    <strong>Vikram Kapoor</strong>
                                    <span>Active member</span>
                                </div>
                            </footer>
                        </blockquote>
                        <blockquote class="lp-story">
                            <p class="lp-story-quote">“KYC gate on withdrawals felt secure. After approval, payout tracking was easy for my group.”</p>
                            <footer class="lp-story-meta">
                                <span class="lp-story-avatar" aria-hidden="true">SJ</span>
                                <div>
                                    <strong>Sana Joshi</strong>
                                    <span>Region lead</span>
                                </div>
                            </footer>
                        </blockquote>
                    </div>
                    </div>
                    <div class="lp-stories-dots" id="lpStoriesDots" role="tablist" aria-label="Story slides"></div>
                </div>
            </div>
        </section>

        <section class="lp-cta-band">
            <div class="lp-shell">
                <div class="lp-cta-panel">
                    <div class="lp-cta-copy">
                        <p class="lp-kicker">Get started</p>
                        <h2>Ready to open your <?= e($company) ?> ID?</h2>
                        <p>Register in minutes. Your terminal, team book, and wallets are waiting after login.</p>
                        <div class="lp-cta-actions">
                            <a href="user/register.php" class="lp-btn lp-btn-primary lp-btn-lg">Create member ID</a>
                            <a href="user/login.php" class="lp-btn lp-btn-line lp-btn-lg">Member login</a>
                        </div>
                    </div>
                    <ul class="lp-cta-perks" aria-label="What you get">
                        <li>
                            <strong>Instant ID</strong>
                            <span>Register with a sponsor and start the same day.</span>
                        </li>
                        <li>
                            <strong>Live margin</strong>
                            <span>Daily trade margin and team income in one wallet view.</span>
                        </li>
                        <li>
                            <strong>Desk tools</strong>
                            <span>Trees, KYC, and withdrawals from the member panel.</span>
                        </li>
                    </ul>
                </div>
            </div>
        </section>
    </main>
<?php
require_once __DIR__ . '/includes/website.php';
website_render_popup_sequence($pdo);
require __DIR__ . '/includes/site_footer.php';
