</main>
        <nav class="up-bottom-nav" aria-label="Quick navigation">
            <?php
            $bnDashActive = $isDash;
            $bnInvestHref = (function_exists('activation_sniper_amount_mode') && activation_sniper_amount_mode())
                ? 'invest-fund.php'
                : 'activate.php';
            $bnInvestActive = in_array($currentPage, ['invest-fund', 'activate'], true);
            $bnWdHref = $featWithdrawals ? 'withdrawal-fund.php' : 'wallet.php';
            $bnWdActive = $wdOpen || (!$featWithdrawals && $walletOpen);
            $bnProfileActive = $profileOpen;
            $bnSettingsActive = ($currentPage === 'settings') || $kycOpen;
            ?>
            <a href="index.php" class="up-bn-item <?= $bnDashActive ? 'active' : '' ?>">
                <span class="up-bn-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 11.5 12 4l8 7.5"/><path d="M6.5 10.5V20h11V10.5"/></svg>
                </span>
                <span class="up-bn-label">Dashboard</span>
            </a>
            <a href="<?= e($bnInvestHref) ?>" class="up-bn-item <?= $bnInvestActive ? 'active' : '' ?>">
                <span class="up-bn-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 16.5 9.5 11l3.5 3.5L20 8"/><path d="M15 8h5v5"/></svg>
                </span>
                <span class="up-bn-label">Invest</span>
            </a>
            <a href="<?= e($bnWdHref) ?>" class="up-bn-item is-withdraw <?= $bnWdActive ? 'active' : '' ?>">
                <span class="up-bn-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11"/><path d="M8 11.5 12 15.5 16 11.5"/><path d="M5 19h14"/></svg>
                </span>
                <span class="up-bn-label">Withdraw</span>
            </a>
            <a href="profile.php" class="up-bn-item <?= $bnProfileActive ? 'active' : '' ?>">
                <span class="up-bn-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </span>
                <span class="up-bn-label">Profile</span>
            </a>
            <a href="settings.php" class="up-bn-item <?= $bnSettingsActive ? 'active' : '' ?>">
                <span class="up-bn-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9c.3.6.9 1 1.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/></svg>
                </span>
                <span class="up-bn-label">Settings</span>
            </a>
        </nav>
        <footer class="up-footer">
            <div class="up-footer-inner">
                <div class="up-footer-brand">
                    <div>
                        <strong><?= e($company) ?></strong>
                        <!-- <small>Member User Panel</small> -->
                    </div>
                </div>

               

                <div class="up-footer-meta">
                    <span class="up-footer-copy">&copy; <?= date('Y') ?> <?= e($company) ?>. All rights reserved.</span>
                    <span class="up-footer-pill">Secure Session</span>
                </div>
            </div>
        </footer>
    </div>
</div>
<div class="up-overlay" id="upOverlay"></div>
<script src="../assets/js/theme.js?v=<?= (int) @filemtime(__DIR__ . '/../../assets/js/theme.js') ?>"></script>
<script src="../assets/js/process-loader.js?v=<?= (int) @filemtime(__DIR__ . '/../../assets/js/process-loader.js') ?>"></script>
<script src="assets/js/user.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/user.js') ?>"></script>
<?php require __DIR__ . '/../../includes/telegram_chat_widget.php'; ?>
</body>
</html>
