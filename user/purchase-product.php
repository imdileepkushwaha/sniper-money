<?php
$pageTitle = 'Purchase Product';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/product_orders.php';
require_once __DIR__ . '/../includes/wallet.php';

require_user();
feature_guard_user_page('purchase-product');
$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

product_orders_ensure_tables($pdo);
wallet_ensure_schema($pdo);
product_shop_activation_require_funds($pdo, $user);

$uid = (int) $user['id'];
$q = trim($_GET['q'] ?? $_POST['q'] ?? '');

$postAction = (string) ($_POST['action'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($postAction, ['add', 'buy'], true)) {
    $pid = (int) ($_POST['product_id'] ?? 0);
    $qty = max(1, (int) ($_POST['qty'] ?? 1));
    $found = null;
    foreach (product_orders_catalog($pdo) as $p) {
        if ((int) $p['id'] === $pid) {
            $found = $p;
            break;
        }
    }
    if (!$found) {
        flash('error', 'Product not found or inactive.');
        header('Location: purchase-product.php' . ($q !== '' ? '?q=' . rawurlencode($q) : ''));
        exit;
    }
    if ((int) ($found['stock_qty'] ?? 0) < 1) {
        flash('error', 'Product is out of stock.');
        header('Location: purchase-product.php' . ($q !== '' ? '?q=' . rawurlencode($q) : ''));
        exit;
    }
    $max = (int) $found['stock_qty'];
    $cart = product_orders_cart_get();
    if ($postAction === 'buy') {
        // Buy Now: set this product qty (replace prior qty for same product) then checkout
        $newQty = min($max, $qty);
        product_orders_cart_update($pid, $newQty);
    } else {
        $newQty = min($max, ($cart[$pid] ?? 0) + $qty);
        product_orders_cart_update($pid, $newQty);
    }
    // Drop deleted/inactive leftovers so cart page is not blanked by a ghost id.
    product_orders_build_lines($pdo, product_orders_cart_get());
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if ($postAction === 'buy') {
        flash('success', $found['name'] . ' ready for checkout.');
        header('Location: purchase-checkout.php');
        exit;
    }
    flash('success', $found['name'] . ' added to cart.');
    header('Location: purchase-product.php' . ($q !== '' ? '?q=' . rawurlencode($q) : ''));
    exit;
}

$catalog = product_orders_catalog($pdo, $q);
$cart = product_orders_cart_get();
$cartCount = product_orders_cart_count();
$productActivates = feature_enabled('feature_product_activates_package');
$productOnly = feature_product_only_activation();
$needsShopActivate = $productActivates && empty($user['package_id']);
$productMinActivate = product_activate_min_amount();
$shopBal = wallet_balance($pdo, $uid, 'shopping');
$catalogCount = count($catalog);
$inStockCount = 0;
foreach ($catalog as $p) {
    if ((int) ($p['stock_qty'] ?? 0) > 0) {
        $inStockCount++;
    }
}

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="shop-page">
    <div class="shop-hero">
        <div class="shop-hero-main">
            <span class="shop-hero-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
            </span>
            <div class="shop-hero-copy">
                <span class="shop-hero-kicker">Product shop</span>
                <h1>Purchase Product</h1>
                <p>Browse catalog, add to cart, then checkout with Shopping Wallet.</p>
            </div>
        </div>
        <div class="shop-hero-actions">
            <a href="purchase-cart.php" class="up-btn up-btn-primary shop-cart-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M3 4h2l2.4 11.2a2 2 0 002 1.6h7.8a2 2 0 001.95-1.55L21 8H7"/></svg>
                Cart
                <?php if ($cartCount > 0): ?><em><?= (int) $cartCount ?></em><?php endif; ?>
            </a>
            <a href="purchase-report.php" class="up-btn up-btn-outline">Orders</a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($needsShopActivate): ?>
        <div class="up-alert up-alert-ok">
            <?php if ($productOnly): ?>
                <?= $productMinActivate > 0
                    ? 'Your ID activates after you buy any product priced at least ' . e(strip_tags(currency($productMinActivate))) . '.'
                    : 'Your ID activates after you complete a product purchase.' ?>
            <?php else: ?>
                <?= $productMinActivate > 0
                    ? 'Your ID activates after you buy a product priced at least ' . e(strip_tags(currency($productMinActivate))) . ' that is linked to a package.'
                    : 'Your ID activates after you buy a product linked to a package.' ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="shop-stats">
        <article class="shop-stat g-purple">
            <span class="shop-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg></span>
            <div>
                <span class="shop-stat-label">Products</span>
                <strong><?= (int) $catalogCount ?></strong>
            </div>
        </article>
        <article class="shop-stat g-green">
            <span class="shop-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 6L9 17l-5-5"/></svg></span>
            <div>
                <span class="shop-stat-label">In stock</span>
                <strong><?= (int) $inStockCount ?></strong>
            </div>
        </article>
        <article class="shop-stat g-orange">
            <span class="shop-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M3 4h2l2.4 11.2a2 2 0 002 1.6h7.8a2 2 0 001.95-1.55L21 8H7"/></svg></span>
            <div>
                <span class="shop-stat-label">In cart</span>
                <strong><?= (int) $cartCount ?></strong>
            </div>
        </article>
        <article class="shop-stat g-blue">
            <span class="shop-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg></span>
            <div>
                <span class="shop-stat-label">Shopping wallet</span>
                <strong class="is-sm"><?= currency($shopBal) ?></strong>
            </div>
        </article>
    </div>

    <section class="shop-card">
        <div class="shop-banner">
            <div class="shop-banner-copy">
                <span class="shop-kicker">Catalog</span>
                <h2><?= $q !== '' ? 'Search results' : 'All products' ?></h2>
                <p><?= $q !== '' ? 'Showing matches for “' . e($q) . '”' : 'Add items to cart — checkout opens on the next page.' ?></p>
            </div>
            <form method="get" class="shop-search" role="search">
                <label class="shop-search-field">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or SKU" aria-label="Search products">
                </label>
                <button type="submit" class="up-btn up-btn-primary">Search</button>
                <?php if ($q !== ''): ?>
                    <a href="purchase-product.php" class="up-btn up-btn-outline">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (!$catalog): ?>
            <div class="shop-empty">
                <span class="shop-empty-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg>
                </span>
                <strong>No products found</strong>
                <p>Admin has not published active products yet<?= $q !== '' ? ' matching your search' : '' ?>.</p>
                <?php if ($q !== ''): ?>
                    <a href="purchase-product.php" class="up-btn up-btn-outline">Clear search</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="shop-grid">
                <?php foreach ($catalog as $p):
                    $pid = (int) $p['id'];
                    $stock = (int) ($p['stock_qty'] ?? 0);
                    $thumb = product_thumb_url($p['thumbnail'] ?? null);
                    $inCart = (int) ($cart[$pid] ?? 0);
                    $oos = $stock < 1;
                    $price = (float) ($p['price'] ?? 0);
                    $mrp = (float) ($p['mrp'] ?? 0);
                    $hasDiscount = $mrp > $price && $price > 0;
                    $offPct = $hasDiscount ? (int) round((($mrp - $price) / $mrp) * 100) : 0;
                ?>
                <article class="shop-product<?= $oos ? ' is-oos' : '' ?><?= $inCart > 0 ? ' is-incart' : '' ?>">
                    <div class="shop-product-media">
                        <?php if ($thumb !== ''): ?>
                            <img src="<?= e($thumb) ?>" alt="<?= e($p['name']) ?>">
                        <?php else: ?>
                            <span class="shop-product-ph" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg>
                            </span>
                        <?php endif; ?>
                        <?php if ($oos): ?>
                            <span class="shop-stock-tag is-out">Out of stock</span>
                        <?php elseif ($stock <= 5): ?>
                            <span class="shop-stock-tag is-low">Only <?= $stock ?> left</span>
                        <?php elseif ($hasDiscount): ?>
                            <span class="shop-stock-tag is-off"><?= $offPct ?>% OFF</span>
                        <?php endif; ?>
                        <?php if ($inCart > 0): ?>
                            <span class="shop-cart-chip"><?= $inCart ?> in cart</span>
                        <?php endif; ?>
                    </div>
                    <div class="shop-product-body">
                        <small class="shop-product-cat"><?= e($p['category_name'] ?? 'General') ?><?= !empty($p['sku']) ? ' · ' . e($p['sku']) : '' ?></small>
                        <h3><?= e($p['name']) ?></h3>
                        <div class="shop-product-price">
                            <strong><?= currency($price) ?></strong>
                            <?php if ($hasDiscount): ?>
                                <s><?= currency($mrp) ?></s>
                            <?php endif; ?>
                            <span class="shop-bv">PV <?= number_format((float) ($p['bv'] ?? 0), 0) ?></span>
                        </div>
                        <form method="post" class="shop-add-form" data-shop-add>
                            <input type="hidden" name="product_id" value="<?= $pid ?>">
                            <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>

                            <div class="shop-qty-row">
                                <button type="button" class="shop-qty-btn" data-qty-dec aria-label="Decrease quantity" <?= $oos ? 'disabled' : '' ?>>−</button>
                                <input type="number" name="qty" min="1" max="<?= max(1, $stock) ?>" value="1" <?= $oos ? 'disabled' : '' ?> aria-label="Quantity">
                                <button type="button" class="shop-qty-btn" data-qty-inc aria-label="Increase quantity" <?= $oos ? 'disabled' : '' ?>>+</button>
                                <?php if ($inCart > 0): ?>
                                    <span class="shop-qty-incart"><?= (int) $inCart ?> in cart</span>
                                <?php endif; ?>
                            </div>

                            <div class="shop-buy-row">
                                <button type="submit" name="action" value="buy" class="up-btn up-btn-primary shop-buy-btn" <?= $oos ? 'disabled' : '' ?>>
                                    Buy Now
                                </button>
                                <button type="submit" name="action" value="add" class="shop-cart-ico-btn" title="<?= $inCart > 0 ? 'Add more to cart' : 'Add to cart' ?>" aria-label="<?= $inCart > 0 ? 'Add more to cart' : 'Add to cart' ?>" <?= $oos ? 'disabled' : '' ?>>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M3 4h2l2.4 11.2a2 2 0 002 1.6h7.8a2 2 0 001.95-1.55L21 8H7"/></svg>
                                </button>
                            </div>
                        </form>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<script>
(function () {
    document.querySelectorAll('[data-shop-add]').forEach(function (form) {
        var input = form.querySelector('input[name="qty"]');
        if (!input) return;
        var min = parseInt(input.min || '1', 10) || 1;
        var max = parseInt(input.max || '99', 10) || 99;
        function clamp() {
            var v = parseInt(input.value || String(min), 10);
            if (isNaN(v) || v < min) v = min;
            if (v > max) v = max;
            input.value = String(v);
        }
        var dec = form.querySelector('[data-qty-dec]');
        var inc = form.querySelector('[data-qty-inc]');
        if (dec) dec.addEventListener('click', function () {
            input.value = String(Math.max(min, (parseInt(input.value, 10) || min) - 1));
        });
        if (inc) inc.addEventListener('click', function () {
            input.value = String(Math.min(max, (parseInt(input.value, 10) || min) + 1));
        });
        input.addEventListener('change', clamp);
        input.addEventListener('blur', clamp);
    });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
