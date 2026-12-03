<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $action = (string) ($_POST['action'] ?? '');
        $cart = $_SESSION['cart'] ?? [];
        if (!is_array($cart)) {
            $cart = [];
        }

        if ($action === 'update_cart') {
            $cakeId = $_POST['cake_id'] ?? '';
            $size = $_POST['size'] ?? '';
            if (!is_string($cakeId) || !is_string($size) || !in_array($size, ['6', '8'], true) || !isset($cart[$cakeId][$size])) {
                throw new InvalidArgumentException('That cart item could not be updated.');
            }
            $quantity = filter_var(
                $_POST['quantity'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => 20]]
            );
            if ($quantity === false) {
                throw new InvalidArgumentException('Use a quantity between 0 and 20.');
            }
            if ($quantity === 0) {
                unset($cart[$cakeId][$size]);
                if ($cart[$cakeId] === []) {
                    unset($cart[$cakeId]);
                }
            } else {
                $cart[$cakeId][$size] = $quantity;
            }
            $_SESSION['cart'] = $cart;
            flash('Your order request was updated.');
            header('Location: ' . app_url('cart.php'));
            exit;
        }

        if ($action === 'remove_item') {
            $cakeId = $_POST['cake_id'] ?? '';
            $size = $_POST['size'] ?? '';
            if (!is_string($cakeId) || !is_string($size) || !in_array($size, ['6', '8'], true)) {
                throw new InvalidArgumentException('That item could not be removed.');
            }
            unset($cart[$cakeId][$size]);
            if (isset($cart[$cakeId]) && $cart[$cakeId] === []) {
                unset($cart[$cakeId]);
            }
            $_SESSION['cart'] = $cart;
            flash('That cake was removed from your order request.');
            header('Location: ' . app_url('cart.php'));
            exit;
        }

        throw new InvalidArgumentException('That action was not recognized.');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
}

$notice = take_flash();
$items = cart_items();
$cartCount = cart_item_count();
$settings = load_settings();
$hasUnavailable = false;
$hasUnpriced = false;
$total = 0.0;
$currency = (string) ($settings['currency'] ?? 'USD');
foreach ($items as $item) {
    $hasUnavailable = $hasUnavailable || !$item['cake']['available'];
    if ($item['unit_price'] === null) {
        $hasUnpriced = true;
    } else {
        $total += $item['unit_price'] * $item['quantity'];
    }
}
$brand = (string) ($settings['brand'] ?? 'Slast');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Review the cakes in your Slast order request.">
    <title>Your order request — <?= escape($brand) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=Kalam:wght@400;700&display=swap" rel="stylesheet">
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= escape(app_url('assets/style.css')) ?>">
</head>
<body>
<div class="topline">Handmade with love <span aria-hidden="true">✳</span> baked for your special moments</div>
<header class="site-header">
    <nav class="navbar navbar-expand-lg container" aria-label="Main navigation">
        <a class="navbar-brand brand-lockup" href="<?= escape(app_url()) ?>" aria-label="<?= escape($brand) ?> home">
            <img src="<?= escape(app_url('assets/slast-logo.png?v=2')) ?>" width="120" height="90" alt="Slast monogram with cocoa and botanical details">
            <span>SLAST<small>CAKES AND MORE</small></span>
        </a>
        <div class="commerce-nav">
            <a class="text-link" href="<?= escape(app_url() . '#cakes') ?>">All cakes</a>
            <a class="btn btn-dark btn-sm" href="<?= escape(app_url('cart.php')) ?>">Order request <span class="cart-count"><?= $cartCount ?></span></a>
        </div>
    </nav>
</header>
<main class="commerce-main container">
    <p class="eyebrow">Your sweet picks</p>
    <h1 class="commerce-title">Order request</h1>
    <?php if ($notice !== null): ?><div class="commerce-alert" role="status"><?= escape((string) ($notice['message'] ?? '')) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="commerce-alert commerce-alert-error" role="alert"><?= escape($error) ?></div><?php endif; ?>
    <?php if ($items === []): ?>
        <section class="commerce-empty">
            <h2>Your order request is empty.</h2>
            <p>Find a cake you love and add a size to get started.</p>
            <a class="btn btn-dark" href="<?= escape(app_url()) ?>#cakes">Browse the cakes</a>
        </section>
    <?php else: ?>
        <div class="cart-layout">
            <section class="cart-items" aria-label="Cakes in your order request">
                <?php foreach ($items as $item): ?>
                    <?php
                    $cake = $item['cake'];
                    $imageUrl = cake_image_url((string) $cake['image']);
                    ?>
                    <article class="cart-item">
                        <a class="cart-item-photo" href="<?= escape(app_url('product.php?id=' . rawurlencode((string) $cake['id']))) ?>">
                            <?php if ($imageUrl !== ''): ?><img src="<?= escape($imageUrl) ?>" alt=""><?php else: ?><span aria-hidden="true">✳</span><?php endif; ?>
                        </a>
                        <div class="cart-item-details">
                            <p class="cake-category"><?= escape((string) $cake['category']) ?></p>
                            <h2><a href="<?= escape(app_url('product.php?id=' . rawurlencode((string) $cake['id']))) ?>"><?= escape((string) $cake['name']) ?></a></h2>
                            <p><?= $item['size'] ?>-inch<?= !$cake['available'] ? ' · Unavailable at the moment' : '' ?></p>
                            <strong><?= $item['unit_price'] === null ? 'Price on request' : escape(format_money($item['unit_price'], $currency)) . ' each' ?></strong>
                        </div>
                        <form method="post" class="cart-quantity">
                            <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                            <input type="hidden" name="action" value="update_cart">
                            <input type="hidden" name="cake_id" value="<?= escape((string) $cake['id']) ?>">
                            <input type="hidden" name="size" value="<?= escape($item['size']) ?>">
                            <label for="quantity-<?= escape((string) $cake['id']) ?>-<?= escape($item['size']) ?>">Qty</label>
                            <input id="quantity-<?= escape((string) $cake['id']) ?>-<?= escape($item['size']) ?>" class="form-control" type="number" name="quantity" value="<?= (int) $item['quantity'] ?>" min="0" max="20">
                            <button class="cart-quantity-update" type="submit">Update</button>
                        </form>
                        <div class="cart-line-total">
                            <?= $item['unit_price'] === null ? '—' : escape(format_money($item['unit_price'] * $item['quantity'], $currency)) ?>
                            <form method="post" class="cart-remove-form">
                                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                <input type="hidden" name="action" value="remove_item">
                                <input type="hidden" name="cake_id" value="<?= escape((string) $cake['id']) ?>">
                                <input type="hidden" name="size" value="<?= escape($item['size']) ?>">
                                <button class="cart-remove" type="submit">Remove</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
            <aside class="cart-summary">
                <p class="eyebrow">A little note</p>
                <h2>Review your request</h2>
                <?php if ($hasUnpriced): ?>
                    <p>Some prices are not set yet. We’ll confirm your total when we reply.</p>
                <?php else: ?>
                    <p class="cart-total">Estimated subtotal <strong><?= escape(format_money($total, $currency)) ?></strong></p>
                <?php endif; ?>
                <?php if ($hasUnavailable): ?>
                    <p class="unavailable-note">Remove unavailable cakes before continuing.</p>
                    <button class="btn btn-dark btn-lg w-100" type="button" disabled>Continue to request</button>
                <?php else: ?>
                    <a class="btn btn-dark btn-lg w-100" href="<?= escape(app_url('checkout.php')) ?>">Continue to request <span aria-hidden="true">↗</span></a>
                <?php endif; ?>
                <p class="cart-payment-note">This is an order inquiry, not a payment. We’ll confirm availability, pickup details, and final pricing with you.</p>
            </aside>
        </div>
    <?php endif; ?>
</main>
<footer class="site-footer">
    <div class="container footer-inner">
        <a class="brand-lockup footer-brand" href="<?= escape(app_url()) ?>">
            <img src="<?= escape(app_url('assets/slast-logo.png?v=2')) ?>" width="120" height="90" alt="Slast monogram with cocoa and botanical details">
            <span>SLAST<small>CAKES AND MORE</small></span>
        </a>
        <p>Made with love, and a little extra butter. <span aria-hidden="true">✳</span></p>
        <a class="footer-admin" href="<?= escape(app_url('admin.php')) ?>">Studio login</a>
    </div>
</footer>
</body>
</html>
