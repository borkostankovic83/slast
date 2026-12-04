<?php
declare(strict_types=1);

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/.');
    if (str_ends_with($basePath, '/public')) {
        $basePath = substr($basePath, 0, -strlen('/public'));
    }
    $suffix = ltrim($path, '/');

    return $basePath . '/' . $suffix;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(400);
        exit('Your session expired. Please reload the page and try again.');
    }
}

function redirect_admin(): never
{
    header('Location: ' . app_url('admin.php'));
    exit;
}

function flash(string $message, string $kind = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'kind' => $kind];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($message) ? $message : null;
}

function admin_is_signed_in(): bool
{
    if (($_SESSION['admin_signed_in'] ?? false) !== true
        || !isset($_SESSION['admin_id'])
        || (int) $_SESSION['admin_id'] < 1) {
        return false;
    }

    $statement = database_connection()->prepare('SELECT 1 FROM admins WHERE id = :id');
    $statement->execute(['id' => (int) $_SESSION['admin_id']]);

    return $statement->fetchColumn() !== false;
}

function uploaded_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new InvalidArgumentException('The photo could not be uploaded. Please try again.');
    }

    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('Photos must be 5 MB or smaller.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensions[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new InvalidArgumentException('Choose a JPG, PNG, or WebP image.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], UPLOADS_DIR . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('The photo could not be saved.');
    }

    return $filename;
}

function remove_uploaded_image(string $filename): void
{
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $filename)) {
        return;
    }

    $path = UPLOADS_DIR . DIRECTORY_SEPARATOR . $filename;
    if (is_file($path) && !unlink($path)) {
        throw new RuntimeException('The old photo could not be removed.');
    }
}

function cake_image_url(string $image): string
{
    if (filter_var($image, FILTER_VALIDATE_URL) && str_starts_with($image, 'https://images.unsplash.com/')) {
        return $image;
    }

    if (preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $image)) {
        return app_url('uploads/' . rawurlencode($image));
    }

    return '';
}

function optional_price(string $value, string $label): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    if (!preg_match('/\A\d{1,6}(?:\.\d{1,2})?\z/', $value)) {
        throw new InvalidArgumentException($label . ' must be a non-negative amount with up to two decimal places.');
    }

    return number_format((float) $value, 2, '.', '');
}

function format_money(float $amount, string $currency): string
{
    $symbols = [
        'USD' => '$',
        'EUR' => '€',
        'RSD' => 'RSD ',
        'CAD' => 'CA$',
        'GBP' => '£',
    ];

    return ($symbols[$currency] ?? ($currency . ' ')) . number_format($amount, 2);
}

function phone_href(string $phone): string
{
    return 'tel:' . preg_replace('/[^0-9+]/', '', $phone);
}

function safe_instagram_url(string $url): string
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }

    $scheme = parse_url($url, PHP_URL_SCHEME);
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (!in_array($scheme, ['http', 'https'], true) || !in_array($host, ['instagram.com', 'www.instagram.com'], true)) {
        return '';
    }

    return $url;
}

function parse_email_recipients(string $value): array
{
    $addresses = preg_split('/[,;\r\n]+/', $value);
    if ($addresses === false) {
        return [];
    }

    $recipients = [];
    foreach ($addresses as $address) {
        $address = trim($address);
        if ($address === '') {
            continue;
        }
        if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return [];
        }
        $recipients[] = $address;
    }

    return array_values(array_unique($recipients));
}
