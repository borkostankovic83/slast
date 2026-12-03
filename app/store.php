<?php
declare(strict_types=1);

function default_cakes(): array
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
    ];
}

function load_cakes(): array
{
    $statement = database_connection()->query(
        'SELECT id, name, category, description, image, featured, available, price_6, price_8
         FROM cakes ORDER BY sort_order, name'
    );

    return array_map(
        static function (array $cake): array {
            $cake['featured'] = (bool) $cake['featured'];
            $cake['available'] = (bool) $cake['available'];
            return $cake;
        },
        $statement->fetchAll()
    );
}

function find_cake(string $id): ?array
{
    $statement = database_connection()->prepare(
        'SELECT id, name, category, description, image, featured, available, price_6, price_8
         FROM cakes WHERE id = :id'
    );
    $statement->execute(['id' => $id]);
    $cake = $statement->fetch();
    if ($cake === false) {
        return null;
    }

    $cake['featured'] = (bool) $cake['featured'];
    $cake['available'] = (bool) $cake['available'];

    return $cake;
}

function cart_items(): array
{
    $cakesById = [];
    foreach (load_cakes() as $cake) {
        $cakesById[(string) $cake['id']] = $cake;
    }

    $items = [];
    $cart = $_SESSION['cart'] ?? [];
    if (!is_array($cart)) {
        return $items;
    }

    foreach ($cart as $cakeId => $sizes) {
        if (!is_string($cakeId) || !isset($cakesById[$cakeId]) || !is_array($sizes)) {
            continue;
        }

        foreach (['6', '8'] as $size) {
            $quantity = filter_var(
                $sizes[$size] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 20]]
            );
            if ($quantity === false) {
                continue;
            }

            $price = $cakesById[$cakeId]['price_' . $size];
            $items[] = [
                'cake' => $cakesById[$cakeId],
                'size' => $size,
                'quantity' => $quantity,
                'unit_price' => $price === null || $price === '' ? null : (float) $price,
            ];
        }
    }

    return $items;
}

function cart_item_count(): int
{
    return array_sum(array_map(
        static fn (array $item): int => (int) $item['quantity'],
        cart_items()
    ));
}

function save_cakes(array $cakes): void
{
    $connection = database_connection();
    $connection->beginTransaction();

    try {
        $connection->exec('DELETE FROM cakes');
        $statement = $connection->prepare(
            'INSERT INTO cakes
                (id, name, category, description, image, featured, available, price_6, price_8, sort_order)
             VALUES
                (:id, :name, :category, :description, :image, :featured, :available, :price_6, :price_8, :sort_order)'
        );

        foreach (array_values($cakes) as $order => $cake) {
            $statement->execute([
                'id' => (string) $cake['id'],
                'name' => (string) $cake['name'],
                'category' => (string) $cake['category'],
                'description' => (string) $cake['description'],
                'image' => (string) ($cake['image'] ?? ''),
                'featured' => !empty($cake['featured']) ? 1 : 0,
                'available' => ($cake['available'] ?? true) ? 1 : 0,
                'price_6' => isset($cake['price_6']) && $cake['price_6'] !== '' ? $cake['price_6'] : null,
                'price_8' => isset($cake['price_8']) && $cake['price_8'] !== '' ? $cake['price_8'] : null,
                'sort_order' => $order,
            ]);
        }

        $connection->commit();
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $exception;
    }
}

function load_settings(): array
{
    $settings = [
        'brand' => 'Slast',
        'tagline' => 'A little sweetness, made just for you.',
        'currency' => 'USD',
        'email' => '',
        'inquiry_emails' => '',
        'phone' => '',
        'instagram' => '',
        'location' => '',
    ];
    $statement = database_connection()->query('SELECT setting_key, setting_value FROM site_settings');
    foreach ($statement->fetchAll() as $row) {
        if (array_key_exists($row['setting_key'], $settings)) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }

    return $settings;
}

function save_settings(array $settings): void
{
    $connection = database_connection();
    $connection->beginTransaction();

    try {
        $connection->exec('DELETE FROM site_settings');
        $statement = $connection->prepare(
            'INSERT INTO site_settings (setting_key, setting_value) VALUES (:key, :value)'
        );

        foreach ($settings as $key => $value) {
            $statement->execute(['key' => (string) $key, 'value' => (string) $value]);
        }

        $connection->commit();
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $exception;
    }
}

function load_admin(): ?array
{
    $statement = database_connection()->query(
        'SELECT email, password_hash FROM admins WHERE id = 1'
    );
    $admin = $statement->fetch();

    return $admin === false ? null : $admin;
}

function save_admin(string $email, string $passwordHash): void
{
    $statement = database_connection()->prepare(
        'INSERT INTO admins (id, email, password_hash) VALUES (1, :email, :password_hash)'
    );
    $statement->execute([
        'email' => $email,
        'password_hash' => $passwordHash,
    ]);
}
