<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$settings = load_settings();
$contactNotice = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'contact') {
    verify_csrf();

    try {
        $honeypot = trim((string) ($_POST['website'] ?? ''));
        if ($honeypot !== '') {
            flash('Thank you for reaching out. We will be in touch soon.');
            header('Location: ' . app_url() . '#contact');
            exit;
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $senderEmail = trim((string) ($_POST['email'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($name === '' || strlen($name) > 100 || preg_match('/[\r\n]/', $name)) {
            throw new InvalidArgumentException('Please enter your name (up to 100 characters).');
        }
        if (!filter_var($senderEmail, FILTER_VALIDATE_EMAIL) || strlen($senderEmail) > 254) {
            throw new InvalidArgumentException('Please enter a valid email address.');
        }
        if ($message === '' || strlen($message) > 5000) {
            throw new InvalidArgumentException('Please write a message (up to 5,000 characters).');
        }
        if (!empty($_SESSION['contact_sent_at']) && time() - (int) $_SESSION['contact_sent_at'] < 30) {
            throw new InvalidArgumentException('Please wait a little before sending another message.');
        }

        $recipients = parse_email_recipients((string) ($settings['inquiry_emails'] ?? ''));
        if ($recipients === []) {
            $recipients = parse_email_recipients((string) ($settings['email'] ?? ''));
        }
        if ($recipients === []) {
            throw new RuntimeException('We are not able to receive messages just yet. Please try another way to reach us.');
        }

        require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'mail.php';
        send_contact_email([
            'name' => $name,
            'email' => $senderEmail,
            'message' => $message,
        ], $recipients, (string) ($settings['brand'] ?? 'Slast'));
        $_SESSION['contact_sent_at'] = time();
        flash('Thank you for your message! We will be in touch soon.');
    } catch (InvalidArgumentException | RuntimeException $exception) {
        flash($exception->getMessage(), 'danger');
    }

    header('Location: ' . app_url() . '#contact');
    exit;
}

$contactNotice = take_flash();
$cakes = load_cakes();
$cartCount = cart_item_count();
$categories = array_values(array_unique(array_filter(array_map(
    static fn (array $cake): string => trim((string) ($cake['category'] ?? '')),
    $cakes
))));
$email = filter_var((string) ($settings['email'] ?? ''), FILTER_VALIDATE_EMAIL) ? (string) $settings['email'] : '';
$phone = trim((string) ($settings['phone'] ?? ''));
$instagram = safe_instagram_url((string) ($settings['instagram'] ?? ''));
$brand = (string) ($settings['brand'] ?? 'Slast');
$tagline = (string) ($settings['tagline'] ?? 'A little sweetness, made just for you.');
$location = trim((string) ($settings['location'] ?? ''));
$cakesById = [];
foreach ($cakes as $cake) {
    $cakesById[(string) ($cake['id'] ?? '')] = $cake;
}
$firstCake = $cakes[0] ?? null;
$heroCake = $cakesById[(string) ($settings['hero_cake_id'] ?? '')] ?? $firstCake;
$storyCake = $cakesById[(string) ($settings['story_cake_id'] ?? '')] ?? $firstCake;
$heroImage = cake_image_url((string) ($heroCake['image'] ?? ''));
$storyImage = cake_image_url((string) ($storyCake['image'] ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= escape($tagline) ?> Discover handcrafted celebration cakes by <?= escape($brand) ?>.">
    <meta name="theme-color" content="#f9f5ee">
    <title><?= escape($brand) ?> — Handcrafted cakes for your sweetest days</title>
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
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNavigation">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-4">
                <li class="nav-item"><a class="nav-link" href="#cakes">The cakes</a></li>
                <li class="nav-item"><a class="nav-link" href="#story">Our story</a></li>
                <li class="nav-item"><a class="nav-link" href="#contact">Say hello</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= escape(app_url('cart.php')) ?>">Order request <span class="cart-count"><?= $cartCount ?></span></a></li>
                <li class="nav-item"><a class="btn btn-dark btn-sm nav-cta" href="#contact">Order your cake <span aria-hidden="true">↗</span></a></li>
            </ul>
        </div>
    </nav>
</header>

<main>
    <section class="hero-section">
        <div class="container hero-grid">
            <div class="hero-copy">
                <p class="eyebrow"><span aria-hidden="true">✳</span> A little bakery, a lot of love</p>
                <h1>Made to make<br>your day <em>sweeter.</em></h1>
                <p class="hero-intro"><?= escape($tagline) ?> Thoughtful, made-to-order cakes for the moments you'll remember.</p>
                <div class="hero-actions">
                    <a class="btn btn-dark btn-lg" href="#cakes">Find your cake <span aria-hidden="true">↗</span></a>
                    <a class="text-link" href="#story">Get to know us <span aria-hidden="true">↓</span></a>
                </div>
                <div class="hero-note"><span class="tiny-flower" aria-hidden="true">✳</span> Made by hand, just for you</div>
            </div>
            <div class="hero-art">
                <div class="hero-image-frame">
                    <?php if ($heroImage !== ''): ?>
                        <img src="<?= escape($heroImage) ?>" alt="A handcrafted celebration cake" fetchpriority="high">
                    <?php else: ?>
                        <div class="image-placeholder" aria-label="Cake photo coming soon"><span aria-hidden="true">✳</span></div>
                    <?php endif; ?>
                </div>
                <div class="hero-sticker"><span>made with</span><strong>love</strong><span>always</span></div>
                <div class="hero-sparkle sparkle-one" aria-hidden="true">✳</div>
                <div class="hero-sparkle sparkle-two" aria-hidden="true">✳</div>
            </div>
        </div>
        <div class="hero-bottom container">
            <span>GOOD CAKE. GOOD COMPANY. GOOD DAYS.</span>
            <?php if ($location !== ''): ?><span><?= escape($location) ?></span><?php endif; ?>
        </div>
    </section>

    <section class="cakes-section section-space" id="cakes">
        <div class="container">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">A few of our favourites</p>
                    <h2>Something <em>sweet</em> for every occasion.</h2>
                </div>
                <p class="section-aside">Every cake is made to order, with your people and your moment in mind.</p>
            </div>
            <?php if ($cakes !== []): ?>
                <div class="filter-row" role="group" aria-label="Filter cakes by occasion">
                    <button class="filter-button is-active" type="button" data-filter="all" aria-pressed="true">All cakes</button>
                    <?php foreach ($categories as $category): ?>
                        <button class="filter-button" type="button" data-filter="<?= escape(strtolower($category)) ?>" aria-pressed="false"><?= escape($category) ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="row g-4 cake-grid">
                    <?php foreach ($cakes as $index => $cake): ?>
                        <?php $imageUrl = cake_image_url((string) ($cake['image'] ?? '')); ?>
                        <article class="col-md-6 col-lg-4 cake-card" data-category="<?= escape(strtolower((string) ($cake['category'] ?? ''))) ?>">
                            <div class="cake-image-wrap">
                                <a class="cake-image-link" href="<?= escape(app_url('product.php?id=' . rawurlencode((string) $cake['id']))) ?>" aria-label="View details for <?= escape((string) $cake['name']) ?>">
                                    <?php if ($imageUrl !== ''): ?>
                                        <img src="<?= escape($imageUrl) ?>" alt="<?= escape((string) $cake['name']) ?>" loading="lazy">
                                    <?php else: ?>
                                        <div class="image-placeholder" aria-label="Photo coming soon"><span aria-hidden="true">✳</span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($cake['featured'])): ?><span class="cake-badge">A favourite</span><?php endif; ?>
                                    <?php if (empty($cake['available'])): ?><span class="cake-unavailable-badge">Unavailable</span><?php endif; ?>
                                    <span class="cake-number">0<?= (int) $index + 1 ?></span>
                                </a>
                            </div>
                            <div class="cake-card-copy">
                                <p class="cake-category"><?= escape((string) ($cake['category'] ?? 'Made to order')) ?></p>
                                <h3><a href="<?= escape(app_url('product.php?id=' . rawurlencode((string) $cake['id']))) ?>"><?= escape((string) ($cake['name'] ?? 'A sweet creation')) ?></a></h3>
                                <p><?= escape((string) ($cake['description'] ?? 'Made with love, just for you.')) ?></p>
                                <a class="cake-detail-link" href="<?= escape(app_url('product.php?id=' . rawurlencode((string) $cake['id']))) ?>">View sizes and details <span aria-hidden="true">↗</span></a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p class="no-results d-none" id="noResults">No cakes in this category just yet. Try another one.</p>
            <?php else: ?>
                <div class="empty-gallery">
                    <span class="empty-gallery-flower" aria-hidden="true">✳</span>
                    <h3>Our first cakes are in the oven.</h3>
                    <p>Check back soon for something lovely.</p>
                </div>
            <?php endif; ?>
            <div class="order-note">
                <span class="order-note-icon" aria-hidden="true">✳</span>
                <p>Have an idea in mind? <strong>We'd love to make it real.</strong></p>
                <a class="text-link" href="#contact">Let's talk <span aria-hidden="true">↗</span></a>
            </div>
        </div>
    </section>

    <section class="story-section section-space" id="story">
        <div class="container story-grid">
            <div class="story-art">
                <div class="story-photo">
                    <?php if ($storyImage !== ''): ?>
                        <img src="<?= escape($storyImage) ?>" alt="A cake made with care in the Slast kitchen" loading="lazy">
                    <?php else: ?>
                        <div class="image-placeholder" aria-label="Cake photo coming soon"><span aria-hidden="true">✳</span></div>
                    <?php endif; ?>
                </div>
                <div class="story-caption">A little sweetness goes a long way.</div>
            </div>
            <div class="story-copy">
                <p class="eyebrow">A note from our kitchen</p>
                <h2>For the moments<br>that <em>bring us together.</em></h2>
                <p>At <?= escape($brand) ?>, we believe the best celebrations have a homemade heart. Each cake starts with a good idea and ends with something made by hand, with care in every little detail.</p>
                <p>Whether it's a big day or a just-because day, we'd be so happy to bake a part of it.</p>
                <a class="text-link" href="#contact">Tell us what you're celebrating <span aria-hidden="true">↗</span></a>
            </div>
        </div>
    </section>

    <section class="contact-section section-space" id="contact">
        <div class="container contact-card">
            <div class="contact-flower" aria-hidden="true">✳</div>
            <div class="contact-heading">
                <p class="eyebrow">Your celebration starts here</p>
                <h2>Let's make something<br><em>wonderful.</em></h2>
                <p>Tell us what you're dreaming up. We can't wait to hear about it.</p>
            </div>
            <?php if ($contactNotice !== null): ?>
                <?php $noticeKind = (string) ($contactNotice['kind'] ?? 'success'); ?>
                <div class="contact-alert contact-alert-<?= escape($noticeKind) ?>" role="<?= $noticeKind === 'danger' ? 'alert' : 'status' ?>"><?= escape((string) ($contactNotice['message'] ?? '')) ?></div>
            <?php endif; ?>
            <form class="contact-form" method="post" action="<?= escape(app_url()) ?>#contact">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <input type="hidden" name="action" value="contact">
                <div class="contact-honeypot" aria-hidden="true">
                    <label for="contact-website">Leave this field empty</label>
                    <input id="contact-website" type="text" name="website" tabindex="-1" autocomplete="off">
                </div>
                <div class="contact-form-row">
                    <div class="contact-field">
                        <label for="contact-name">Your name</label>
                        <input id="contact-name" name="name" type="text" maxlength="100" autocomplete="name" placeholder="How should we address you?" required>
                    </div>
                    <div class="contact-field">
                        <label for="contact-email-address">Your email</label>
                        <input id="contact-email-address" name="email" type="email" maxlength="254" autocomplete="email" placeholder="Where can we reply?" required>
                    </div>
                </div>
                <div class="contact-field">
                    <label for="contact-message">What are you celebrating?</label>
                    <textarea id="contact-message" name="message" rows="4" maxlength="5000" placeholder="Tell us a little about the cake you're dreaming of…" required></textarea>
                </div>
                <button class="btn btn-light btn-lg" type="submit">Send your message <span aria-hidden="true">↗</span></button>
            </form>
            <div class="contact-alternatives">
                <?php if ($email !== ''): ?><a class="contact-phone" href="mailto:<?= escape($email) ?>"><?= escape($email) ?></a><?php endif; ?>
                <?php if ($phone !== ''): ?><a class="contact-phone" href="<?= escape(phone_href($phone)) ?>"><?= escape($phone) ?></a><?php endif; ?>
                <?php if ($instagram !== ''): ?><a class="contact-phone" href="<?= escape($instagram) ?>" target="_blank" rel="noopener noreferrer">Instagram ↗</a><?php endif; ?>
                <?php if ($email === '' && $phone === '' && $instagram === ''): ?><span class="contact-setup-note">Contact details coming soon</span><?php endif; ?>
            </div>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <a class="brand-lockup footer-brand" href="<?= escape(app_url()) ?>">
            <img src="<?= escape(app_url('assets/slast-logo.png?v=2')) ?>" width="120" height="90" alt="Slast monogram with cocoa and botanical details">
            <span>SLAST<small>CAKES AND MORE</small></span>
        </a>
        <p>Made with love, and a little extra butter. <span aria-hidden="true">✳</span></p>
        <a class="footer-admin" href="<?= escape(app_url('admin.php')) ?>">Studio login</a>
        <span class="copyright">© <?= date('Y') ?> <?= escape($brand) ?></span>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= escape(app_url('assets/app.js')) ?>" defer></script>
</body>
</html>
