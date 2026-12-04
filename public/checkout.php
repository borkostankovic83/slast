<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$settings = load_settings();
$brand = (string) ($settings['brand'] ?? 'Slast');
$error = '';
$sent = (($_GET['sent'] ?? '') === '1');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        if (trim((string) ($_POST['website'] ?? '')) !== '') {
            flash('Thank you for your order request. We will be in touch soon.');
            header('Location: ' . app_url('checkout.php?sent=1'));
            exit;
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($name === '' || strlen($name) > 100 || preg_match('/[\r\n]/', $name)) {
            throw new InvalidArgumentException('Please enter your name (up to 100 characters).');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new InvalidArgumentException('Please enter a valid email address.');
        }
        if ($phone !== '' && (strlen($phone) > 30 || preg_match('/[\r\n]/', $phone))) {
            throw new InvalidArgumentException('Enter a valid phone number.');
        }
        if (strlen($notes) > 2000) {
            throw new InvalidArgumentException('Keep your notes under 2,000 characters.');
        }
        if (!empty($_SESSION['order_sent_at']) && time() - (int) $_SESSION['order_sent_at'] < 30) {
            throw new InvalidArgumentException('Please wait a little before sending another order request.');
        }

        $items = cart_items();
        if ($items === []) {
            throw new InvalidArgumentException('Your order request is empty. Add a cake before continuing.');
        }
        foreach ($items as $item) {
            if (!$item['cake']['available']) {
                throw new InvalidArgumentException('One of the cakes in your request is unavailable. Update your cart before continuing.');
            }
        }

        $recipients = parse_email_recipients((string) ($settings['inquiry_emails'] ?? ''));
        if ($recipients === []) {
            $recipients = parse_email_recipients((string) ($settings['email'] ?? ''));
        }
        if ($recipients === []) {
            throw new RuntimeException('We are not able to receive order requests just yet. Please try another way to reach us.');
        }

        $lines = ['Order request (not confirmed; no online payment taken)', ''];
        $subtotal = 0.0;
        $hasUnpriced = false;
        $emailItems = [];
        foreach ($items as $item) {
            $emailItems[] = [
                'name' => (string) $item['cake']['name'],
                'size' => (string) $item['size'],
                'quantity' => (int) $item['quantity'],
                'unit_price' => $item['unit_price'],
            ];
            $line = sprintf(
                '%s — %s-inch, quantity %d',
                (string) $item['cake']['name'],
                (string) $item['size'],
                (int) $item['quantity']
            );
            if ($item['unit_price'] === null) {
                $line .= ' — price on request';
                $hasUnpriced = true;
            } else {
                $line .= ' — ' . format_money($item['unit_price'], (string) ($settings['currency'] ?? 'USD')) . ' each';
                $subtotal += $item['unit_price'] * $item['quantity'];
            }
            $lines[] = $line;
        }
        $lines[] = '';
        $lines[] = $hasUnpriced
            ? 'Some prices are not set; please confirm the final total.'
            : 'Estimated subtotal: ' . format_money($subtotal, (string) ($settings['currency'] ?? 'USD'));
        $lines[] = 'Customer phone: ' . ($phone !== '' ? $phone : 'Not provided');
        if ($notes !== '') {
            $lines[] = '';
            $lines[] = 'Customer notes:';
            $lines[] = $notes;
        }

        require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'mail.php';
        send_contact_email([
            'name' => $name,
            'email' => $email,
            'message' => implode("\n", $lines),
            'phone' => $phone,
            'notes' => $notes,
            'items' => $emailItems,
            'subtotal' => $subtotal,
            'has_unpriced' => $hasUnpriced,
            'currency' => (string) ($settings['currency'] ?? 'USD'),
        ], $recipients, $brand, 'Website cake order request', 'order_request');

        unset($_SESSION['cart']);
        $_SESSION['order_sent_at'] = time();
        flash('Your order request has been sent. We’ll confirm the details with you soon.');
        header('Location: ' . app_url('checkout.php?sent=1'));
        exit;
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$notice = take_flash();
$items = cart_items();
$hasUnavailable = false;
$hasUnpriced = false;
$total = 0.0;
foreach ($items as $item) {
    $hasUnavailable = $hasUnavailable || !$item['cake']['available'];
    if ($item['unit_price'] === null) {
        $hasUnpriced = true;
    } else {
        $total += $item['unit_price'] * $item['quantity'];
    }
}
$cartCount = cart_item_count();

if (!$sent && $items === [] && $error === '') {
    header('Location: ' . app_url('cart.php'));
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Send Slast your cake order request.">
    <title>Send an order request — <?= escape($brand) ?></title>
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
            <a class="text-link" href="<?= escape(app_url('cart.php')) ?>">Back to request</a>
            <a class="btn btn-dark btn-sm" href="<?= escape(app_url('cart.php')) ?>">Order request <span class="cart-count"><?= $cartCount ?></span></a>
        </div>
    </nav>
</header>
<main class="commerce-main container">
    <?php if ($sent): ?>
        <section class="commerce-empty order-confirmation">
            <span class="empty-gallery-flower" aria-hidden="true">✳</span>
            <p class="eyebrow">Thank you</p>
            <h1>Your request is on its way.</h1>
            <p><?= escape((string) ($notice['message'] ?? 'We’ll confirm availability and final details with you soon.')) ?></p>
            <p>No payment was taken. Your order is not confirmed until we reply.</p>
            <a class="btn btn-dark" href="<?= escape(app_url()) ?>">Back to the cakes</a>
        </section>
    <?php else: ?>
        <p class="eyebrow">Almost there</p>
        <h1 class="commerce-title">Send an order request</h1>
        <?php if ($error !== ''): ?><div class="commerce-alert commerce-alert-error" role="alert"><?= escape($error) ?></div><?php endif; ?>
        <?php if ($notice !== null): ?><div class="commerce-alert" role="status"><?= escape((string) ($notice['message'] ?? '')) ?></div><?php endif; ?>
        <div class="cart-layout checkout-layout">
            <section class="checkout-panel">
                <?php if ($hasUnavailable): ?>
                    <div class="commerce-alert commerce-alert-error" role="alert">Your request includes a cake marked unavailable. <a href="<?= escape(app_url('cart.php')) ?>">Update your cart</a> before sending.</div>
                <?php endif; ?>
                <form method="post" class="checkout-form">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <div class="contact-honeypot" aria-hidden="true">
                        <label for="checkout-website">Leave this field empty</label>
                        <input id="checkout-website" type="text" name="website" tabindex="-1" autocomplete="off">
                    </div>
                    <label for="checkout-name">Your name</label>
                    <input id="checkout-name" class="form-control" type="text" name="name" maxlength="100" autocomplete="name" required>
                    <label for="checkout-email">Your email</label>
                    <input id="checkout-email" class="form-control" type="email" name="email" maxlength="254" autocomplete="email" required>
                    <label for="checkout-phone">Phone <span class="label-hint">Optional</span></label>
                    <input id="checkout-phone" class="form-control" type="tel" name="phone" maxlength="30" autocomplete="tel">
                    <label for="checkout-notes">Anything else we should know? <span class="label-hint">Optional · date, pickup, or flavor requests</span></label>
                    <textarea id="checkout-notes" class="form-control" name="notes" rows="4" maxlength="2000"></textarea>
                    <button class="btn btn-dark btn-lg" type="submit" <?= $hasUnavailable ? 'disabled' : '' ?>>Send order request <span aria-hidden="true">↗</span></button>
                </form>
            </section>
            <aside class="cart-summary checkout-summary">
                <p class="eyebrow">Your cakes</p>
                <?php foreach ($items as $item): ?>
                    <div class="checkout-line">
                        <span><?= escape((string) $item['cake']['name']) ?> · <?= escape($item['size']) ?>″ × <?= (int) $item['quantity'] ?></span>
                        <strong><?= $item['unit_price'] === null ? 'Quote' : escape(format_money($item['unit_price'] * $item['quantity'], (string) ($settings['currency'] ?? 'USD'))) ?></strong>
                    </div>
                <?php endforeach; ?>
                <div class="checkout-total">
                    <span><?= $hasUnpriced ? 'Final total to be confirmed' : 'Estimated subtotal' ?></span>
                    <strong><?= $hasUnpriced ? 'On request' : escape(format_money($total, (string) ($settings['currency'] ?? 'USD'))) ?></strong>
                </div>
                <p class="cart-payment-note">This sends an inquiry only. We’ll confirm availability, pickup details, and final pricing. No payment is taken online.</p>
                <a class="text-link" href="<?= escape(app_url('cart.php')) ?>">Edit your request</a>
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
