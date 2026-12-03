<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$id = trim((string) ($_GET['id'] ?? ''));
$cake = find_cake($id);
if ($cake === null) {
    http_response_code(404);
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cake !== null) {
    verify_csrf();

    try {
        if ((string) ($_POST['action'] ?? '') !== 'add_to_cart') {
            throw new InvalidArgumentException('That action was not recognized.');
        }
        if (!$cake['available']) {
            throw new InvalidArgumentException('This cake is not available to order right now.');
        }

        $size = $_POST['size'] ?? '';
        if (!is_string($size) || !in_array($size, ['6', '8'], true)) {
            throw new InvalidArgumentException('Choose a 6-inch or 8-inch cake.');
        }
        $quantity = filter_var(
            $_POST['quantity'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 20]]
        );
        if ($quantity === false) {
            throw new InvalidArgumentException('Choose a quantity between 1 and 20.');
        }

        $cart = $_SESSION['cart'] ?? [];
        if (!is_array($cart)) {
            $cart = [];
        }
        $currentQuantity = filter_var(
            $cart[$id][$size] ?? 0,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 20]]
        );
        if ($currentQuantity === false || $currentQuantity + $quantity > 20) {
            throw new InvalidArgumentException('The maximum quantity for one cake size is 20.');
        }

        $cart[$id][$size] = $currentQuantity + $quantity;
        $_SESSION['cart'] = $cart;
        flash('Added to your order request.');
        header('Location: ' . app_url('product.php?id=' . rawurlencode($id)));
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
}

$notice = take_flash();
$cartCount = cart_item_count();
$imageUrl = $cake === null ? '' : cake_image_url((string) $cake['image']);
$settings = load_settings();
$brand = (string) ($settings['brand'] ?? 'Slast');
$currency = (string) ($settings['currency'] ?? 'USD');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= escape($cake === null ? 'Cake not found.' : (string) $cake['description']) ?>">
    <title><?= escape($cake === null ? 'Cake not found' : (string) $cake['name']) ?> — <?= escape($brand) ?></title>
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
    <?php if ($cake === null): ?>
        <section class="commerce-empty">
            <p class="eyebrow">Oops, this cake wandered off</p>
            <h1>We couldn't find that cake.</h1>
            <a class="btn btn-dark" href="<?= escape(app_url()) ?>#cakes">Back to the cakes</a>
        </section>
    <?php else: ?>
        <?php if ($notice !== null): ?><div class="commerce-alert" role="status"><?= escape((string) ($notice['message'] ?? '')) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="commerce-alert commerce-alert-error" role="alert"><?= escape($error) ?></div><?php endif; ?>
        <a class="commerce-back-link" href="<?= escape(app_url()) ?>#cakes">← All cakes</a>
        <div class="product-layout">
            <div class="product-photo">
                <?php if ($imageUrl !== ''): ?>
                    <img src="<?= escape($imageUrl) ?>" alt="<?= escape((string) $cake['name']) ?>">
                <?php else: ?>
                    <div class="image-placeholder" aria-label="Photo coming soon"><span aria-hidden="true">✳</span></div>
                <?php endif; ?>
                <?php if (!$cake['available']): ?><span class="product-unavailable">Unavailable at the moment</span><?php endif; ?>
            </div>
            <section class="product-copy">
                <p class="eyebrow"><?= escape((string) $cake['category']) ?><?= $cake['featured'] ? ' · A favourite' : '' ?></p>
                <h1><?= escape((string) $cake['name']) ?></h1>
                <p class="product-description"><?= escape((string) $cake['description']) ?></p>
                <p class="product-order-note">Choose a size to add it to your order request. We’ll confirm availability and final details by email; no payment is taken online.</p>
                <form method="post" class="product-order-form">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="add_to_cart">
                    <fieldset class="size-options" <?= !$cake['available'] ? 'disabled' : '' ?>>
                        <legend>Choose your size</legend>
                        <?php foreach (['6' => '6-inch', '8' => '8-inch'] as $size => $label): ?>
                            <?php $price = $cake['price_' . $size]; ?>
                            <label class="size-option" for="size-<?= $size ?>">
                                <input id="size-<?= $size ?>" type="radio" name="size" value="<?= $size ?>" <?= (string) $size === '6' ? 'checked' : '' ?> required>
                                <span><?= $label ?></span>
                                <strong><?= $price === null ? 'Price on request' : escape(format_money((float) $price, $currency)) ?></strong>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label class="product-quantity-label" for="product-quantity">Quantity</label>
                    <input id="product-quantity" class="form-control product-quantity" type="number" name="quantity" value="1" min="1" max="20" required>
                    <button class="btn btn-dark btn-lg" type="submit" <?= !$cake['available'] ? 'disabled' : '' ?>>Add to order request <span aria-hidden="true">↗</span></button>
                    <?php if (!$cake['available']): ?><p class="unavailable-note">This cake is still shown for inspiration, but can't be requested right now.</p><?php endif; ?>
                </form>
            </section>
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
