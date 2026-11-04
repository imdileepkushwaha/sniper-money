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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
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
    $newQty = min($max, ($cart[$pid] ?? 0) + $qty);
    product_orders_cart_update($pid, $newQty);
    // Drop deleted/inactive leftovers so cart page is not blanked by a ghost id.
    product_orders_build_lines($pdo, product_orders_cart_get());
    flash('success', $found['name'] . ' added to cart.');
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Location: purchase-cart.php');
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
                        <form method="post" class="shop-add-form">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="product_id" value="<?= $pid ?>">
                            <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
                            <input type="number" name="qty" min="1" max="<?= max(1, $stock) ?>" value="1" <?= $oos ? 'disabled' : '' ?> aria-label="Quantity">
                            <button type="submit" class="up-btn up-btn-primary" <?= $oos ? 'disabled' : '' ?>>
                                <?= $inCart > 0 ? 'Add more' : 'Add to cart' ?>
                            </button>
                        </form>
                        <?php if ($inCart > 0): ?>
                            <p class="shop-in-cart"><a href="purchase-cart.php">View cart</a></p>
                        <?php endif; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
