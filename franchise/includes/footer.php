<?php
/**
 * Franchise Footer - Closes main-wrap and includes admin.js
 */
$frShowWalletPopup = !empty($frShowWalletPopup);
$frWalletBal = isset($frWalletBal) ? (float) $frWalletBal : 0.0;
$frJoinNeed = (isset($currentFranchise) && function_exists('franchise_joining_amount'))
    ? franchise_joining_amount($currentFranchise)
    : 0.0;
$frJoinDue = (isset($currentFranchise) && function_exists('franchise_joining_required'))
    ? franchise_joining_required($currentFranchise)
    : false;
?>
        </main>
    </div>
</div>

<?php if ($frShowWalletPopup): ?>
<div class="fr-wallet-modal" id="frWalletModal" role="dialog" aria-modal="true" aria-labelledby="frWalletModalTitle">
    <div class="fr-wallet-modal-backdrop" data-fr-wallet-dismiss></div>
    <div class="fr-wallet-modal-card">
        <button type="button" class="fr-wallet-modal-x" data-fr-wallet-dismiss aria-label="Close">&times;</button>
        <div class="fr-wallet-modal-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M12 14v-3M12 8h.01"/></svg>
        </div>
        <h2 id="frWalletModalTitle">Add Wallet Balance</h2>
        <?php if ($frJoinDue && $frJoinNeed > 0): ?>
            <p>First deposit of <strong>₹<?= number_format($frJoinNeed, 2) ?></strong> is required before you continue.</p>
        <?php else: ?>
            <p>Your wallet balance is <strong>₹<?= number_format($frWalletBal, 2) ?></strong>. Add money to buy stock and use the franchise panel.</p>
        <?php endif; ?>
        <div class="fr-wallet-modal-actions">
            <a href="wallet.php" class="btn btn-primary">Add Wallet Balance</a>
            <button type="button" class="btn btn-outline" data-fr-wallet-dismiss>Later</button>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="../assets/js/theme.js?v=<?= (int) @filemtime(__DIR__ . '/../../assets/js/theme.js') ?>"></script>
<script src="../assets/js/admin.js?v=<?= (int) @filemtime(__DIR__ . '/../../assets/js/admin.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const closeBtn = document.getElementById('sidebarCloseBtn');
    const sidebar = document.getElementById('sidebar');
    if (closeBtn && sidebar) {
        closeBtn.addEventListener('click', () => {
            sidebar.classList.remove('open');
            document.querySelector('.sidebar-overlay')?.classList.remove('show');
        });
    }

    const modal = document.getElementById('frWalletModal');
    if (modal) {
        const dismiss = () => { modal.hidden = true; };
        modal.querySelectorAll('[data-fr-wallet-dismiss]').forEach((el) => {
            el.addEventListener('click', dismiss);
        });
        document.addEventListener('keydown', (ev) => {
            if (ev.key === 'Escape' && !modal.hidden) dismiss();
        });
    }
});
</script>
</body>
</html>
