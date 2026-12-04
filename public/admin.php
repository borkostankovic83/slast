<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$adminCount = count_admins();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'setup') {
            if (count_admins() > 0) {
                throw new InvalidArgumentException('An admin account already exists.');
            }

            $email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
            $password = (string) ($_POST['password'] ?? '');
            $confirmation = (string) ($_POST['password_confirmation'] ?? '');
            if ($email === false) {
                throw new InvalidArgumentException('Enter a valid email address.');
            }
            if (strlen($password) < 12) {
                throw new InvalidArgumentException('Choose a password with at least 12 characters.');
            }
            if (!hash_equals($password, $confirmation)) {
                throw new InvalidArgumentException('The passwords do not match.');
            }

            $adminId = save_admin($email, password_hash($password, PASSWORD_DEFAULT));
            session_regenerate_id(true);
            $_SESSION['admin_signed_in'] = true;
            $_SESSION['admin_id'] = $adminId;
            flash('Your admin account is ready. Add a real contact email and update the example cakes.');
            redirect_admin();
        }

        if ($action === 'login') {
            $email = trim((string) ($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $admin = find_admin_by_email($email);
            if ($admin === null || !password_verify($password, (string) $admin['password_hash'])) {
                throw new InvalidArgumentException('That email and password combination was not recognized.');
            }

            session_regenerate_id(true);
            $_SESSION['admin_signed_in'] = true;
            $_SESSION['admin_id'] = (int) $admin['id'];
            redirect_admin();
        }

        if ($action === 'logout') {
            unset($_SESSION['admin_signed_in']);
            unset($_SESSION['admin_id']);
            session_regenerate_id(true);
            flash('You have been signed out.');
            redirect_admin();
        }

        if (!admin_is_signed_in()) {
            throw new InvalidArgumentException('Please sign in to continue.');
        }

        if ($action === 'add_admin') {
            $email = trim((string) ($_POST['email'] ?? ''));
            $validEmail = filter_var($email, FILTER_VALIDATE_EMAIL);
            $password = (string) ($_POST['password'] ?? '');
            $confirmation = (string) ($_POST['password_confirmation'] ?? '');
            if ($validEmail === false || strlen($email) > 254) {
                throw new InvalidArgumentException('Enter a valid email address.');
            }
            if (find_admin_by_email($email) !== null) {
                throw new InvalidArgumentException('An admin account already uses that email.');
            }
            if (strlen($password) < 12) {
                throw new InvalidArgumentException('Choose a password with at least 12 characters.');
            }
            if (!hash_equals($password, $confirmation)) {
                throw new InvalidArgumentException('The passwords do not match.');
            }

            save_admin($email, password_hash($password, PASSWORD_DEFAULT));
            flash('Admin account added.');
            redirect_admin();
        }

        if ($action === 'delete_admin') {
            $adminId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($adminId === false) {
                throw new InvalidArgumentException('Choose a valid admin account.');
            }
            if ($adminId === (int) $_SESSION['admin_id']) {
                throw new InvalidArgumentException('You cannot remove your own admin account.');
            }
            if (count_admins() <= 1) {
                throw new InvalidArgumentException('At least one admin account must remain.');
            }
            if (!delete_admin($adminId)) {
                throw new InvalidArgumentException('That admin account could not be found.');
            }

            flash('Admin access removed.');
            redirect_admin();
        }

        if ($action === 'save_cake') {
            $id = trim((string) ($_POST['id'] ?? ''));
            $name = trim((string) ($_POST['name'] ?? ''));
            $category = trim((string) ($_POST['category'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            if ($name === '' || strlen($name) > 80) {
                throw new InvalidArgumentException('Give the cake a name (up to 80 characters).');
            }
            if ($category === '' || strlen($category) > 40) {
                throw new InvalidArgumentException('Add an occasion or category (up to 40 characters).');
            }
            if ($description === '' || strlen($description) > 280) {
                throw new InvalidArgumentException('Add a short description (up to 280 characters).');
            }
            $price6Input = $_POST['price_6'] ?? '';
            $price8Input = $_POST['price_8'] ?? '';
            if (!is_string($price6Input) || !is_string($price8Input)) {
                throw new InvalidArgumentException('Enter valid cake prices.');
            }
            $price6 = optional_price($price6Input, '6-inch price');
            $price8 = optional_price($price8Input, '8-inch price');

            $cakes = load_cakes();
            foreach ($cakes as $savedCake) {
                $savedCategory = trim((string) ($savedCake['category'] ?? ''));
                if ($savedCategory !== '' && strcasecmp($category, $savedCategory) === 0) {
                    $category = $savedCategory;
                    break;
                }
            }
            $existingIndex = null;
            $existing = null;
            if ($id !== '') {
                foreach ($cakes as $index => $cake) {
                    if (($cake['id'] ?? '') === $id) {
                        $existingIndex = $index;
                        $existing = $cake;
                        break;
                    }
                }
                if ($existing === null) {
                    throw new InvalidArgumentException('That cake could not be found. Refresh the page and try again.');
                }
            }

            $newImage = uploaded_image($_FILES['photo'] ?? []);
            $image = $newImage !== '' ? $newImage : (string) ($existing['image'] ?? '');
            $cake = [
                'id' => $id !== '' ? $id : bin2hex(random_bytes(8)),
                'name' => $name,
                'category' => $category,
                'description' => $description,
                'image' => $image,
                'featured' => isset($_POST['featured']),
                'available' => isset($_POST['available']),
                'price_6' => $price6,
                'price_8' => $price8,
            ];

            if ($existingIndex === null) {
                array_unshift($cakes, $cake);
            } else {
                $cakes[$existingIndex] = $cake;
            }
            save_cakes($cakes);
            if ($newImage !== '' && isset($existing['image'])) {
                remove_uploaded_image((string) $existing['image']);
            }

            flash($existing === null ? 'Cake added to the showcase.' : 'Cake details updated.');
            redirect_admin();
        }

        if ($action === 'delete_cake') {
            $id = (string) ($_POST['id'] ?? '');
            $cakes = load_cakes();
            $found = null;
            foreach ($cakes as $cake) {
                if (($cake['id'] ?? '') === $id) {
                    $found = $cake;
                    break;
                }
            }
            if ($found === null) {
                throw new InvalidArgumentException('That cake could not be found.');
            }

            save_cakes(array_values(array_filter($cakes, static fn (array $cake): bool => ($cake['id'] ?? '') !== $id)));
            remove_uploaded_image((string) ($found['image'] ?? ''));
            flash('Cake removed from the showcase.');
            redirect_admin();
        }

        if ($action === 'save_settings') {
            $brand = trim((string) ($_POST['brand'] ?? ''));
            $tagline = trim((string) ($_POST['tagline'] ?? ''));
            $currency = (string) ($_POST['currency'] ?? '');
            $email = trim((string) ($_POST['email'] ?? ''));
            $inquiryEmails = trim((string) ($_POST['inquiry_emails'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $instagram = trim((string) ($_POST['instagram'] ?? ''));
            $location = trim((string) ($_POST['location'] ?? ''));
            $heroCakeId = trim((string) ($_POST['hero_cake_id'] ?? ''));
            $storyCakeId = trim((string) ($_POST['story_cake_id'] ?? ''));

            if ($brand === '' || strlen($brand) > 50 || $tagline === '' || strlen($tagline) > 120) {
                throw new InvalidArgumentException('Add a business name and a short tagline.');
            }
            if (!in_array($currency, ['USD', 'EUR', 'RSD', 'CAD', 'GBP'], true)) {
                throw new InvalidArgumentException('Choose a supported price currency.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid contact email address.');
            }
            if (strlen($inquiryEmails) > 500 || ($inquiryEmails !== '' && parse_email_recipients($inquiryEmails) === [])) {
                throw new InvalidArgumentException('Enter valid inquiry email addresses, separated by commas.');
            }
            if ($phone !== '' && !preg_match('/\A[0-9+().\-\s]{6,30}\z/', $phone)) {
                throw new InvalidArgumentException('Enter a valid phone number.');
            }
            if ($instagram !== '' && safe_instagram_url($instagram) === '') {
                throw new InvalidArgumentException('Use a complete Instagram profile link, such as https://www.instagram.com/yourname.');
            }
            if (strlen($location) > 100) {
                throw new InvalidArgumentException('Keep the location under 100 characters.');
            }
            $cakeIds = array_map(
                static fn (array $cake): string => (string) ($cake['id'] ?? ''),
                load_cakes()
            );
            foreach ([$heroCakeId, $storyCakeId] as $selectedCakeId) {
                if ($selectedCakeId !== '' && !in_array($selectedCakeId, $cakeIds, true)) {
                    throw new InvalidArgumentException('Choose a cake that is still in your showcase.');
                }
            }

            save_settings([
                'brand' => $brand,
                'tagline' => $tagline,
                'currency' => $currency,
                'email' => $email,
                'inquiry_emails' => $inquiryEmails,
                'phone' => $phone,
                'instagram' => $instagram,
                'location' => $location,
                'hero_cake_id' => $heroCakeId,
                'story_cake_id' => $storyCakeId,
            ]);
            flash('Business details updated.');
            redirect_admin();
        }

        throw new InvalidArgumentException('That action was not recognized.');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
}

$adminCount = count_admins();
$signedIn = admin_is_signed_in();
$settings = load_settings();
$cakes = $signedIn ? load_cakes() : [];
$adminUsers = $signedIn ? load_admins() : [];
$currentAdminId = $signedIn ? (int) $_SESSION['admin_id'] : 0;
$cakeCategories = [];
foreach ($cakes as $cake) {
    $category = trim((string) ($cake['category'] ?? ''));
    if ($category !== '') {
        $cakeCategories[strtolower($category)] = $category;
    }
}
asort($cakeCategories, SORT_NATURAL | SORT_FLAG_CASE);
$flashMessage = take_flash();
$editingId = (string) ($_GET['edit'] ?? '');
$editingCake = null;
foreach ($cakes as $cake) {
    if (($cake['id'] ?? '') === $editingId) {
        $editingCake = $cake;
        break;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f9f5ee">
    <title>Studio dashboard — <?= escape((string) ($settings['brand'] ?? 'Slast')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=Kalam:wght@400;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= escape(app_url('assets/style.css')) ?>">
</head>
<body class="admin-body">
<header class="admin-header">
    <div class="container d-flex justify-content-between align-items-center">
        <a class="brand-lockup" href="<?= escape(app_url()) ?>">
            <img src="<?= escape(app_url('assets/slast-logo.png?v=2')) ?>" width="140" height="105" alt="Slast monogram with cocoa and botanical details">
            <span>SLAST<small>CAKES AND MORE</small></span>
        </a>
        <div class="d-flex align-items-center gap-3">
            <a class="admin-view-link" href="<?= escape(app_url()) ?>">View website ↗</a>
            <?php if ($signedIn): ?>
                <a class="admin-view-link" href="<?= escape(app_url('recipes.php')) ?>">Recipes &amp; Costs</a>
                <form method="post" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button class="btn btn-outline-dark btn-sm" type="submit">Sign out</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</header>
<main class="container admin-main">
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= escape($error) ?></div><?php endif; ?>
    <?php if ($flashMessage !== null): ?><div class="alert alert-<?= escape((string) ($flashMessage['kind'] ?? 'success')) ?>" role="status"><?= escape((string) ($flashMessage['message'] ?? '')) ?></div><?php endif; ?>

    <?php if ($adminCount === 0): ?>
        <section class="admin-gate">
            <p class="eyebrow">A little setup, then you're in</p>
            <h1>Create your studio login.</h1>
            <p>Make an account to manage the cakes and details on your website. Use a unique password with at least 12 characters.</p>
            <form method="post" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <input type="hidden" name="action" value="setup">
                <label for="setup-email">Your email</label>
                <input id="setup-email" class="form-control" type="email" name="email" autocomplete="email" required>
                <label for="setup-password">Create a password</label>
                <input id="setup-password" class="form-control" type="password" name="password" autocomplete="new-password" minlength="12" required>
                <label for="setup-confirmation">Confirm password</label>
                <input id="setup-confirmation" class="form-control" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
                <button class="btn btn-dark btn-lg w-100" type="submit">Create account</button>
            </form>
        </section>
    <?php elseif (!$signedIn): ?>
        <section class="admin-gate">
            <p class="eyebrow">Welcome back</p>
            <h1>Sign in to your studio.</h1>
            <p>Your little corner to keep the cake showcase lovely and up to date.</p>
            <form method="post" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <input type="hidden" name="action" value="login">
                <label for="login-email">Email</label>
                <input id="login-email" class="form-control" type="email" name="email" autocomplete="username" required>
                <label for="login-password">Password</label>
                <input id="login-password" class="form-control" type="password" name="password" autocomplete="current-password" required>
                <button class="btn btn-dark btn-lg w-100" type="submit">Sign in</button>
            </form>
        </section>
    <?php else: ?>
        <section class="admin-welcome">
            <p class="eyebrow">Your little corner of the internet</p>
            <h1>Make yourself at home.</h1>
            <p>Add your latest creations, update your contact details, and let the world see what you're baking.</p>
        </section>
        <?php if (count($cakes) > 0): ?>
            <div class="alert alert-warning">The showcase starts with example cakes. Replace their details and photos with your own before sharing your website.</div>
        <?php endif; ?>
        <div class="row g-4 align-items-start">
            <section class="col-lg-7">
                <div class="admin-panel">
                    <div class="admin-panel-heading">
                        <div>
                            <p class="eyebrow">Your collection</p>
                            <h2><?= $editingCake !== null ? 'Edit a cake' : 'Add a cake' ?></h2>
                        </div>
                        <?php if ($editingCake !== null): ?><a class="text-link" href="<?= escape(app_url('admin.php')) ?>">Cancel edit</a><?php endif; ?>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="admin-form">
                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save_cake">
                        <input type="hidden" name="id" value="<?= escape((string) ($editingCake['id'] ?? '')) ?>">
                        <label for="cake-name">Cake name</label>
                        <input id="cake-name" class="form-control" type="text" name="name" maxlength="80" value="<?= escape((string) ($editingCake['name'] ?? '')) ?>" required>
                        <label for="cake-category">Occasion or category <span class="label-hint">Choose an existing one or type a new one</span></label>
                        <input id="cake-category" class="form-control" type="text" name="category" list="cake-categories" maxlength="40" placeholder="Celebration, wedding, custom…" value="<?= escape((string) ($editingCake['category'] ?? '')) ?>" required>
                        <datalist id="cake-categories">
                            <?php foreach ($cakeCategories as $category): ?>
                                <option value="<?= escape($category) ?>">
                            <?php endforeach; ?>
                        </datalist>
                        <label for="cake-description">A little description</label>
                        <textarea id="cake-description" class="form-control" name="description" rows="3" maxlength="280" required><?= escape((string) ($editingCake['description'] ?? '')) ?></textarea>
                        <div class="admin-price-grid">
                            <div>
                                <label for="cake-price-6">6-inch price (<?= escape((string) $settings['currency']) ?>) <span class="label-hint">Leave blank for a quote</span></label>
                                <input id="cake-price-6" class="form-control" type="number" name="price_6" min="0" max="999999.99" step="0.01" value="<?= escape((string) ($editingCake['price_6'] ?? '')) ?>" placeholder="e.g. 45.00">
                            </div>
                            <div>
                                <label for="cake-price-8">8-inch price (<?= escape((string) $settings['currency']) ?>) <span class="label-hint">Leave blank for a quote</span></label>
                                <input id="cake-price-8" class="form-control" type="number" name="price_8" min="0" max="999999.99" step="0.01" value="<?= escape((string) ($editingCake['price_8'] ?? '')) ?>" placeholder="e.g. 65.00">
                            </div>
                        </div>
                        <label for="cake-photo">Cake photo <span class="label-hint">JPG, PNG or WebP · up to 5 MB</span></label>
                        <input id="cake-photo" class="form-control" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                        <?php if ($editingCake !== null && cake_image_url((string) ($editingCake['image'] ?? '')) !== ''): ?>
                            <div class="current-photo">Current photo saved. Choose a new photo only if you'd like to replace it.</div>
                        <?php endif; ?>
                        <label class="form-check admin-featured">
                            <input class="form-check-input" type="checkbox" name="featured" value="1" <?= !empty($editingCake['featured']) ? 'checked' : '' ?>>
                            <span class="form-check-label">Mark as a favourite</span>
                        </label>
                        <label class="form-check admin-featured">
                            <input class="form-check-input" type="checkbox" name="available" value="1" <?= $editingCake === null || !empty($editingCake['available']) ? 'checked' : '' ?>>
                            <span class="form-check-label">Available to order</span>
                        </label>
                        <button class="btn btn-dark" type="submit"><?= $editingCake !== null ? 'Save cake changes' : 'Add cake to showcase' ?></button>
                    </form>
                </div>
                <div class="admin-panel">
                    <div class="admin-panel-heading">
                        <div>
                            <p class="eyebrow"><?= count($cakes) ?> <?= count($cakes) === 1 ? 'cake' : 'cakes' ?></p>
                            <h2>Your showcase</h2>
                        </div>
                    </div>
                    <?php if ($cakes === []): ?>
                        <p>Your cake showcase is empty. Add your first creation above.</p>
                    <?php else: ?>
                        <div class="admin-cake-list">
                            <?php foreach ($cakes as $cake): ?>
                                <div class="admin-cake-row">
                                    <div class="admin-cake-thumb">
                                        <?php $adminImage = cake_image_url((string) ($cake['image'] ?? '')); ?>
                                        <?php if ($adminImage !== ''): ?><img src="<?= escape($adminImage) ?>" alt=""><?php else: ?><span aria-hidden="true">✳</span><?php endif; ?>
                                    </div>
                                    <div class="admin-cake-info">
                                        <strong><?= escape((string) ($cake['name'] ?? 'Untitled cake')) ?></strong>
                                        <span><?= escape((string) ($cake['category'] ?? '')) ?><?= !empty($cake['featured']) ? ' · A favourite' : '' ?><?= empty($cake['available']) ? ' · Unavailable' : '' ?></span>
                                        <span>6″ <?= $cake['price_6'] !== null ? escape(format_money((float) $cake['price_6'], (string) $settings['currency'])) : 'price on request' ?> · 8″ <?= $cake['price_8'] !== null ? escape(format_money((float) $cake['price_8'], (string) $settings['currency'])) : 'price on request' ?></span>
                                    </div>
                                    <a class="btn btn-outline-dark btn-sm" href="<?= escape(app_url('admin.php')) ?>?edit=<?= escape((string) ($cake['id'] ?? '')) ?>">Edit</a>
                                    <form method="post" class="m-0" data-confirm="Remove this cake from your showcase?">
                                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_cake">
                                        <input type="hidden" name="id" value="<?= escape((string) ($cake['id'] ?? '')) ?>">
                                        <button class="btn btn-outline-danger btn-sm" type="submit">Remove</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            <section class="col-lg-5">
                <div class="admin-panel">
                    <div class="admin-panel-heading">
                        <div>
                            <p class="eyebrow">Keep it up to date</p>
                            <h2>Business details</h2>
                        </div>
                    </div>
                    <form method="post" class="admin-form">
                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save_settings">
                        <label for="brand">Business name</label>
                        <input id="brand" class="form-control" type="text" name="brand" maxlength="50" value="<?= escape((string) ($settings['brand'] ?? 'Slast')) ?>" required>
                        <label for="tagline">Short tagline</label>
                        <input id="tagline" class="form-control" type="text" name="tagline" maxlength="120" value="<?= escape((string) ($settings['tagline'] ?? '')) ?>" required>
                        <label for="hero-cake-id">Homepage hero cake <span class="label-hint">Choose a cake photo for the main banner</span></label>
                        <select id="hero-cake-id" class="form-select" name="hero_cake_id">
                            <option value="" <?= empty($settings['hero_cake_id']) ? 'selected' : '' ?>>Use first cake in collection</option>
                            <?php foreach ($cakes as $cake): ?>
                                <option value="<?= escape((string) $cake['id']) ?>" <?= (string) ($settings['hero_cake_id'] ?? '') === (string) $cake['id'] ? 'selected' : '' ?>><?= escape((string) $cake['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="story-cake-id">Our story photo <span class="label-hint">Choose the same cake or a different one</span></label>
                        <select id="story-cake-id" class="form-select" name="story_cake_id">
                            <option value="" <?= empty($settings['story_cake_id']) ? 'selected' : '' ?>>Use first cake in collection</option>
                            <?php foreach ($cakes as $cake): ?>
                                <option value="<?= escape((string) $cake['id']) ?>" <?= (string) ($settings['story_cake_id'] ?? '') === (string) $cake['id'] ? 'selected' : '' ?>><?= escape((string) $cake['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="price-currency">Cake price currency</label>
                        <select id="price-currency" class="form-select" name="currency" required>
                            <?php foreach (['USD', 'EUR', 'RSD', 'CAD', 'GBP'] as $currency): ?>
                                <option value="<?= escape($currency) ?>" <?= ($settings['currency'] ?? 'USD') === $currency ? 'selected' : '' ?>><?= escape($currency) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="contact-email">Contact email <span class="label-hint">Receives website inquiries</span></label>
                        <input id="contact-email" class="form-control" type="email" name="email" value="<?= escape((string) ($settings['email'] ?? '')) ?>" placeholder="hello@example.com">
                        <label for="inquiry-emails">Inquiry recipients <span class="label-hint">Private · separate addresses with commas</span></label>
                        <input id="inquiry-emails" class="form-control" type="text" name="inquiry_emails" maxlength="500" value="<?= escape((string) ($settings['inquiry_emails'] ?? '')) ?>" placeholder="you@example.com, orders@example.com" autocomplete="off">
                        <label for="contact-phone">Phone number <span class="label-hint">Optional</span></label>
                        <input id="contact-phone" class="form-control" type="tel" name="phone" maxlength="30" value="<?= escape((string) ($settings['phone'] ?? '')) ?>">
                        <label for="contact-instagram">Instagram profile link <span class="label-hint">Optional</span></label>
                        <input id="contact-instagram" class="form-control" type="url" name="instagram" value="<?= escape((string) ($settings['instagram'] ?? '')) ?>" placeholder="https://www.instagram.com/yourname">
                        <label for="location">Location <span class="label-hint">Optional</span></label>
                        <input id="location" class="form-control" type="text" name="location" maxlength="100" value="<?= escape((string) ($settings['location'] ?? '')) ?>" placeholder="City or area">
                        <button class="btn btn-dark" type="submit">Save business details</button>
                    </form>
                </div>
                <div class="admin-panel">
                    <div class="admin-panel-heading">
                        <div>
                            <p class="eyebrow">Studio access</p>
                            <h2>Admin users</h2>
                        </div>
                    </div>
                    <p class="admin-account-note">Every account has the same access to manage your website.</p>
                    <div class="admin-user-list">
                        <?php foreach ($adminUsers as $adminUser): ?>
                            <?php $isCurrentAdmin = (int) $adminUser['id'] === $currentAdminId; ?>
                            <div class="admin-user-row">
                                <div>
                                    <strong><?= escape((string) $adminUser['email']) ?></strong>
                                    <?php if ($isCurrentAdmin): ?><span class="admin-current-account">Your account</span><?php endif; ?>
                                </div>
                                <?php if (!$isCurrentAdmin): ?>
                                    <form method="post" class="m-0" data-confirm="Remove admin access for this account?">
                                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_admin">
                                        <input type="hidden" name="id" value="<?= escape((string) $adminUser['id']) ?>">
                                        <button class="btn btn-outline-danger btn-sm" type="submit">Remove</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <form method="post" class="admin-form">
                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                        <input type="hidden" name="action" value="add_admin">
                        <label for="admin-email">Add an admin email</label>
                        <input id="admin-email" class="form-control" type="email" name="email" maxlength="254" autocomplete="email" required>
                        <label for="admin-password">Set a password <span class="label-hint">At least 12 characters</span></label>
                        <input id="admin-password" class="form-control" type="password" name="password" minlength="12" autocomplete="new-password" required>
                        <label for="admin-password-confirmation">Confirm password</label>
                        <input id="admin-password-confirmation" class="form-control" type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required>
                        <button class="btn btn-dark" type="submit">Add admin user</button>
                    </form>
                </div>
            </section>
        </div>
    <?php endif; ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= escape(app_url('assets/app.js')) ?>" defer></script>
</body>
</html>
