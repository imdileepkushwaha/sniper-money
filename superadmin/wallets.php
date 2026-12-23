<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/wallet.php';

$pageTitle = 'Wallet Names';
feature_ensure_defaults($pdo);
wallet_ensure_schema($pdo);

$types = wallet_types();
$coreDefaults = [
    'income' => 'Income Wallet',
    'topup' => 'Topup Wallet',
    'shopping' => 'Shopping Wallet',
];
$toneClass = [
    'income' => 'is-green',
    'topup' => 'is-blue',
    'shopping' => 'is-purple',
    'orange' => 'is-orange',
    'slate' => 'is-slate',
];
$icos = [
    'income' => '<path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>',
    'topup' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
    'shopping' => '<path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/>',
    'default' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'save');
    $before = function_exists('feature_audit_snapshot') ? feature_audit_snapshot($pdo) : [];

    if ($action === 'add') {
        $key = (string) ($_POST['new_key'] ?? '');
        $label = trim((string) ($_POST['new_label'] ?? ''));
        $desc = trim((string) ($_POST['new_desc'] ?? ''));
        $tone = (string) ($_POST['new_tone'] ?? 'slate');
        $res = wallet_custom_add($pdo, $key, $label, $desc, $tone);
        if (function_exists('feature_audit_log') && $res['ok']) {
            feature_audit_log($pdo, 'wallet_add', 'Added custom wallet ' . ($res['key'] ?? ''), $before, ['wallet_custom_list']);
        }
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? ('Wallet “' . ($res['key'] ?? '') . '” added.') : ($res['error'] ?? 'Could not add wallet.'));
        header('Location: wallets.php');
        exit;
    }

    if ($action === 'delete') {
        $key = wallet_normalize_key((string) ($_POST['delete_key'] ?? ''));
        $res = wallet_custom_delete($pdo, $key);
        if (function_exists('feature_audit_log') && $res['ok']) {
            feature_audit_log($pdo, 'wallet_delete', 'Deleted custom wallet ' . $key, $before, ['wallet_custom_list']);
        }
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? ('Wallet “' . $key . '” deleted.') : ($res['error'] ?? 'Could not delete.'));
        header('Location: wallets.php');
        exit;
    }

    // Save on/off + names (core + custom)
    $enabledCount = 0;
    $customList = wallet_custom_list();
    $customByKey = [];
    foreach ($customList as $row) {
        $customByKey[$row['key']] = $row;
    }

    foreach (wallet_core_keys() as $key) {
        $flag = wallet_feature_key($key);
        $on = isset($_POST['wallet_on'][$key]) ? '1' : '0';
        if ($key === 'shopping') {
            $on = '0';
        }
        if ($on === '1') {
            $enabledCount++;
        }
        feature_save($pdo, $flag, $on);
        $name = trim((string) ($_POST['wallet_name'][$key] ?? ''));
        $name = preg_replace('/\s+/', ' ', $name) ?? '';
        if (mb_strlen($name) > 60) {
            $name = mb_substr($name, 0, 60);
        }
        feature_save($pdo, 'wallet_name_' . $key, $name);
    }

    $nextCustom = [];
    foreach ($customByKey as $key => $row) {
        $on = isset($_POST['wallet_on'][$key]) ? '1' : '0';
        if ($on === '1') {
            $enabledCount++;
        }
        $name = trim((string) ($_POST['wallet_name'][$key] ?? ''));
        $name = preg_replace('/\s+/', ' ', $name) ?? '';
        if ($name === '') {
            $name = $row['label'];
        }
        if (mb_strlen($name) > 60) {
            $name = mb_substr($name, 0, 60);
        }
        $row['label'] = $name;
        $row['enabled'] = $on;
        $nextCustom[] = $row;
    }
    wallet_custom_list_save($pdo, $nextCustom);
    clear_setting_cache();

    if (function_exists('feature_audit_log')) {
        feature_audit_log($pdo, 'wallet_names_save', 'Updated wallet names / on-off (' . $enabledCount . ' on)', $before, [
            'feature_wallet_income_enabled',
            'feature_wallet_topup_enabled',
            'feature_wallet_shopping_enabled',
            'wallet_custom_list',
        ]);
    }

    if ($enabledCount === 0) {
        flash('error', 'Saved — but all wallets are OFF. Admin/User will not show any wallet cards until you turn at least one on.');
    } else {
        flash('success', 'Wallet settings saved. Enabled wallets will show in Admin and User panels.');
    }
    header('Location: wallets.php');
    exit;
}

$types = wallet_types();
$enabledNow = 0;
foreach ($types as $k => $_) {
    if (wallet_enabled($k)) {
        $enabledNow++;
    }
}

require __DIR__ . '/includes/header.php';
?>
<section class="sa-hero sa-wallet-hero">
    <div>
        <span class="sa-hero-kicker">Wallets</span>
        <h1>Wallet Names</h1>
        <p>Rename wallets, switch ON/OFF, and add custom wallets. Only enabled wallets show in Admin and User panels.</p>
    </div>
    <div class="sa-hero-actions">
        <span class="sa-wallet-hero-pill"><?= (int) $enabledNow ?> / <?= count($types) ?> ON</span>
        <a href="features.php" class="btn btn-ghost">Plan &amp; Features</a>
    </div>
</section>

<section class="sa-panel">
    <div class="sa-panel-head">
        <div>
            <h2>Add custom wallet</h2>
            <p>Create a new wallet key (e.g. <code>bonus</code>, <code>reward</code>). Balances are tracked separately from core wallets.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <form method="post" class="sa-wallet-add-form">
            <input type="hidden" name="action" value="add">
            <div class="sa-form-grid">
                <div class="form-group">
                    <label for="new_key">Key *</label>
                    <input type="text" name="new_key" id="new_key" maxlength="32" required pattern="[A-Za-z0-9_]+" placeholder="bonus">
                    <span class="sa-field-hint">Letters, numbers, underscore only</span>
                </div>
                <div class="form-group">
                    <label for="new_label">Display name *</label>
                    <input type="text" name="new_label" id="new_label" maxlength="60" required placeholder="Bonus Wallet">
                </div>
                <div class="form-group">
                    <label for="new_tone">Color</label>
                    <select name="new_tone" id="new_tone">
                        <option value="slate">Slate</option>
                        <option value="orange">Orange</option>
                        <option value="green">Green</option>
                        <option value="blue">Blue</option>
                        <option value="purple">Purple</option>
                    </select>
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label for="new_desc">Description</label>
                    <input type="text" name="new_desc" id="new_desc" maxlength="160" placeholder="Optional short description">
                </div>
            </div>
            <div class="sa-form-actions" style="margin-top:1rem;padding-top:0;border:0">
                <button type="submit" class="btn btn-primary">Add wallet</button>
            </div>
        </form>
    </div>
</section>

<form method="post" class="sa-panel sa-wallet-panel">
    <input type="hidden" name="action" value="save">
    <div class="sa-panel-head">
        <div>
            <h2>Configure wallets</h2>
            <p>Leave core display name blank to keep the default title. Custom wallets use the name you set.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <div class="sa-wallet-grid">
            <?php foreach ($types as $key => $meta):
                if ($key === 'shopping') {
                    continue;
                }
                $on = wallet_enabled($key);
                $isCore = !empty($meta['core']);
                $customName = $isCore ? setting('wallet_name_' . $key, '') : (string) ($meta['label'] ?? '');
                $defaultLabel = $coreDefaults[$key] ?? ((string) ($meta['label'] ?? ucfirst($key)));
                $swId = 'wallet_sw_' . preg_replace('/[^a-z0-9_]/i', '', $key);
                $cardTone = $toneClass[$key] ?? ('is-' . ($meta['tone'] ?? 'slate'));
            ?>
            <article class="sa-wallet-card <?= e($cardTone) ?><?= $on ? ' is-on' : '' ?>" data-wallet-card>
                <div class="sa-wallet-card-top">
                    <span class="sa-wallet-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><?= $icos[$key] ?? $icos['default'] ?></svg>
                    </span>
                    <div class="sa-wallet-card-title">
                        <strong><?= e($defaultLabel) ?><?= $isCore ? '' : ' · Custom' ?></strong>
                        <small><?= e((string) ($meta['desc'] ?? '')) ?></small>
                    </div>
                    <label class="sa-wallet-switch <?= $on ? 'is-on' : '' ?>" for="<?= e($swId) ?>" data-wallet-switch>
                        <input type="checkbox"
                               name="wallet_on[<?= e($key) ?>]"
                               id="<?= e($swId) ?>"
                               value="1"
                               <?= $on ? 'checked' : '' ?>>
                        <span class="sa-switch-track" aria-hidden="true"><span class="sa-switch-thumb"></span></span>
                        <span class="sa-switch-state"><?= $on ? 'ON' : 'OFF' ?></span>
                    </label>
                </div>

                <div class="sa-wallet-card-body">
                    <label class="sa-wallet-name-label" for="wallet_name_<?= e($key) ?>">Display name</label>
                    <input type="text"
                           class="sa-wallet-name-input"
                           name="wallet_name[<?= e($key) ?>]"
                           id="wallet_name_<?= e($key) ?>"
                           maxlength="60"
                           value="<?= e($customName) ?>"
                           placeholder="<?= e($defaultLabel) ?>">
                    <div class="sa-wallet-tags">
                        <?php if ($isCore): ?>
                            <span>Core</span>
                            <?php if ($key === 'income'): ?><span>Withdrawals</span><?php endif; ?>
                            <?php if ($key === 'topup'): ?><span>Topup requests</span><?php endif; ?>
                            <?php if ($key === 'shopping'): ?><span>Shop pay</span><?php endif; ?>
                        <?php else: ?>
                            <span>Custom</span>
                            <span>Transfer in/out</span>
                            <span>Admin + User</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="sa-wallet-card-foot">
                    <span class="sa-wallet-live" data-wallet-live><?= $on ? 'Visible in panels' : 'Hidden from panels' ?></span>
                    <span class="sa-wallet-card-foot-right">
                        <code><?= e($key) ?></code>
                        <?php if (!$isCore): ?>
                        <button type="submit"
                                class="sa-wallet-del"
                                form="walletDeleteForm"
                                name="delete_key"
                                value="<?= e($key) ?>"
                                onclick="return confirm('Delete custom wallet <?= e($key) ?>? Existing balances stay in DB but the wallet will disappear from panels.');">
                            Delete
                        </button>
                        <?php endif; ?>
                    </span>
                </div>
            </article>
            <?php endforeach; ?>
        </div>

        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save wallet settings</button>
            <a href="ops.php" class="btn btn-outline">Ops Center</a>
        </div>
    </div>
</form>

<form method="post" id="walletDeleteForm" style="display:none">
    <input type="hidden" name="action" value="delete">
</form>

<script>
(function () {
    document.querySelectorAll('[data-wallet-switch]').forEach(function (row) {
        var input = row.querySelector('input[type="checkbox"]');
        if (!input) return;
        function sync() {
            var on = !!input.checked;
            row.classList.toggle('is-on', on);
            var state = row.querySelector('.sa-switch-state');
            if (state) state.textContent = on ? 'ON' : 'OFF';
            var card = row.closest('[data-wallet-card]');
            if (card) {
                card.classList.toggle('is-on', on);
                var live = card.querySelector('[data-wallet-live]');
                if (live) live.textContent = on ? 'Visible in panels' : 'Hidden from panels';
            }
        }
        input.addEventListener('change', sync);
        sync();
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
