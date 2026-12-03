<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_ROOT', dirname(__DIR__));
define('STORAGE_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'storage');
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'database.php';

function read_legacy_file(string $filename, array $default): array
{
    $path = STORAGE_DIR . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($path)) {
        return $default;
    }

    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Could not read the legacy ' . $filename . ' file.');
    }

    $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new RuntimeException('The legacy ' . $filename . ' file has an invalid format.');
    }

    return $data;
}

function legacy_default_cakes(): array
{
    return [
        [
            'id' => bin2hex(random_bytes(8)),
            'name' => 'Berry Blossom',
            'category' => 'Celebration',
            'description' => 'Soft layers, seasonal berries, and little details made by hand.',
            'image' => 'https://images.unsplash.com/photo-1578985545062-69928b1d9587?auto=format&fit=crop&w=1200&q=85',
            'featured' => true,
        ],
        [
            'id' => bin2hex(random_bytes(8)),
            'name' => 'Chocolate Velvet',
            'category' => 'Celebration',
            'description' => 'Deep chocolate, a silky finish, and a reason to celebrate.',
            'image' => 'https://images.unsplash.com/photo-1606313564200-e75d5e30476c?auto=format&fit=crop&w=1200&q=85',
            'featured' => false,
        ],
        [
            'id' => bin2hex(random_bytes(8)),
            'name' => 'Little Moments',
            'category' => 'Custom',
            'description' => 'A one-of-a-kind cake, thoughtfully made for your kind of day.',
            'image' => 'https://images.unsplash.com/photo-1464349095431-e9a21285b5f3?auto=format&fit=crop&w=1200&q=85',
            'featured' => false,
        ],
        [
            'id' => bin2hex(random_bytes(8)),
            'name' => 'Lemon Ginger Tea Cake',
            'category' => 'Seasonal',
            'description' => 'A bright lemon and ginger cake, lovely alongside an afternoon cup of tea.',
            'image' => 'https://images.unsplash.com/photo-1757450296755-f875c2dc80bf?auto=format&fit=crop&w=1200&q=85',
            'featured' => false,
        ],
        [
            'id' => bin2hex(random_bytes(8)),
            'name' => 'Cherry Garden Tier Cake',
            'category' => 'Wedding',
            'description' => 'A tall white cake decorated with cherries for a memorable celebration.',
            'image' => 'https://images.unsplash.com/photo-1764380746142-b35392fe7428?auto=format&fit=crop&w=1200&q=85',
            'featured' => false,
        ],
        [
            'id' => bin2hex(random_bytes(8)),
            'name' => 'Black Forest Birthday',
            'category' => 'Birthday',
            'description' => 'Chocolate layers, cream, and cherries in a classic party-ready style.',
            'image' => 'https://images.unsplash.com/photo-1606890737304-57a1ca8a5b62?auto=format&fit=crop&w=1200&q=85',
            'featured' => false,
        ],
        [
            'id' => bin2hex(random_bytes(8)),
            'name' => 'Chocolate Drizzle Cake',
            'category' => 'Custom',
            'description' => 'A soft white cake finished with a generous chocolate drizzle.',
            'image' => 'https://images.unsplash.com/photo-1588195538326-c5b1e9f80a1b?auto=format&fit=crop&w=1200&q=85',
            'featured' => false,
        ],
    ];
}

$connection = database_connection();
$migration = 'import_json_data_v1';
$check = $connection->prepare('SELECT 1 FROM schema_migrations WHERE migration = :migration');
$check->execute(['migration' => $migration]);
if ($check->fetchColumn() !== false) {
    fwrite(STDOUT, "JSON data has already been imported. No changes were made.\n");
    exit(0);
}

$rowCounts = [
    (int) $connection->query('SELECT COUNT(*) FROM cakes')->fetchColumn(),
    (int) $connection->query('SELECT COUNT(*) FROM site_settings')->fetchColumn(),
    (int) $connection->query('SELECT COUNT(*) FROM admins')->fetchColumn(),
];
if (array_sum($rowCounts) !== 0) {
    fwrite(STDERR, "The Slast database already has data. Nothing was imported or changed.\n");
    exit(1);
}

$cakes = read_legacy_file('cakes.json', legacy_default_cakes());
$settings = read_legacy_file('settings.json', [
    'brand' => 'Slast',
    'tagline' => 'A little sweetness, made just for you.',
    'email' => '',
    'phone' => '',
    'instagram' => '',
    'location' => '',
]);
$admin = read_legacy_file('admin.json', []);

$connection->beginTransaction();
try {
    $cakeInsert = $connection->prepare(
        'INSERT INTO cakes (id, name, category, description, image, featured, sort_order)
         VALUES (:id, :name, :category, :description, :image, :featured, :sort_order)'
    );
    foreach (array_values($cakes) as $order => $cake) {
        $cakeInsert->execute([
            'id' => (string) $cake['id'],
            'name' => (string) $cake['name'],
            'category' => (string) $cake['category'],
            'description' => (string) $cake['description'],
            'image' => (string) ($cake['image'] ?? ''),
            'featured' => !empty($cake['featured']) ? 1 : 0,
            'sort_order' => $order,
        ]);
    }

    $settingInsert = $connection->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (:key, :value)'
    );
    foreach ($settings as $key => $value) {
        $settingInsert->execute(['key' => (string) $key, 'value' => (string) $value]);
    }

    if (isset($admin['email'], $admin['password_hash'])) {
        $adminInsert = $connection->prepare(
            'INSERT INTO admins (id, email, password_hash) VALUES (1, :email, :password_hash)'
        );
        $adminInsert->execute([
            'email' => (string) $admin['email'],
            'password_hash' => (string) $admin['password_hash'],
        ]);
    }

    $mark = $connection->prepare('INSERT INTO schema_migrations (migration) VALUES (:migration)');
    $mark->execute(['migration' => $migration]);
    $connection->commit();
} catch (Throwable $exception) {
    if ($connection->inTransaction()) {
        $connection->rollBack();
    }
    throw $exception;
}

fwrite(STDOUT, sprintf(
    "Imported %d cakes, %d business settings, and %s admin account.\n",
    count($cakes),
    count($settings),
    isset($admin['email'], $admin['password_hash']) ? 'the existing' : 'no'
));
