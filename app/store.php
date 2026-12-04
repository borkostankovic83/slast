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
        'hero_cake_id' => '',
        'story_cake_id' => '',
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

function count_admins(): int
{
    return (int) database_connection()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
}

function load_admins(): array
{
    return database_connection()->query(
        'SELECT id, email FROM admins ORDER BY email'
    )->fetchAll();
}

function find_admin_by_email(string $email): ?array
{
    $statement = database_connection()->prepare(
        'SELECT id, email, password_hash FROM admins WHERE email = :email LIMIT 1'
    );
    $statement->execute(['email' => $email]);
    $admin = $statement->fetch();

    return $admin === false ? null : $admin;
}

function save_admin(string $email, string $passwordHash): int
{
    $connection = database_connection();
    $statement = $connection->prepare(
        'INSERT INTO admins (email, password_hash) VALUES (:email, :password_hash)'
    );
    $statement->execute([
        'email' => $email,
        'password_hash' => $passwordHash,
    ]);

    return (int) $connection->lastInsertId();
}

function delete_admin(int $id): bool
{
    $statement = database_connection()->prepare('DELETE FROM admins WHERE id = :id');
    $statement->execute(['id' => $id]);

    return $statement->rowCount() === 1;
}

function load_ingredients(): array
{
    return database_connection()->query(
        'SELECT id, name, package_quantity, package_unit, package_price, grams_per_ml
         FROM ingredients ORDER BY name'
    )->fetchAll();
}

function find_ingredient_by_name(string $name, ?int $excludeId = null): bool
{
    $sql = 'SELECT 1 FROM ingredients WHERE name = :name';
    if ($excludeId !== null) {
        $sql .= ' AND id <> :exclude_id';
    }
    $sql .= ' LIMIT 1';

    $statement = database_connection()->prepare($sql);
    $parameters = ['name' => $name];
    if ($excludeId !== null) {
        $parameters['exclude_id'] = $excludeId;
    }
    $statement->execute($parameters);

    return $statement->fetchColumn() !== false;
}

function save_ingredient(
    ?int $id,
    string $name,
    string $packageQuantity,
    string $packageUnit,
    string $packagePrice,
    ?string $gramsPerMl
): int {
    $connection = database_connection();
    if ($id === null) {
        $statement = $connection->prepare(
            'INSERT INTO ingredients (name, package_quantity, package_unit, package_price, grams_per_ml)
             VALUES (:name, :package_quantity, :package_unit, :package_price, :grams_per_ml)'
        );
    } else {
        $statement = $connection->prepare(
            'UPDATE ingredients
             SET name = :name, package_quantity = :package_quantity, package_unit = :package_unit,
                 package_price = :package_price, grams_per_ml = :grams_per_ml
             WHERE id = :id'
        );
    }

    $parameters = [
        'name' => $name,
        'package_quantity' => $packageQuantity,
        'package_unit' => $packageUnit,
        'package_price' => $packagePrice,
        'grams_per_ml' => $gramsPerMl,
    ];
    if ($id !== null) {
        $parameters['id'] = $id;
    }
    $statement->execute($parameters);

    return $id ?? (int) $connection->lastInsertId();
}

function ingredient_is_used(int $id): bool
{
    $statement = database_connection()->prepare(
        'SELECT 1 FROM recipe_ingredients WHERE ingredient_id = :id LIMIT 1'
    );
    $statement->execute(['id' => $id]);

    return $statement->fetchColumn() !== false;
}

function delete_ingredient(int $id): bool
{
    $statement = database_connection()->prepare('DELETE FROM ingredients WHERE id = :id');
    $statement->execute(['id' => $id]);

    return $statement->rowCount() === 1;
}

function load_recipes(): array
{
    $recipes = database_connection()->query(
        'SELECT recipes.id, recipes.name, recipes.cake_id, cakes.name AS cake_name
         FROM recipes LEFT JOIN cakes ON cakes.id = recipes.cake_id
         ORDER BY recipes.name'
    )->fetchAll();
    if ($recipes === []) {
        return [];
    }

    $recipesById = [];
    foreach ($recipes as $recipe) {
        $recipe['ingredients'] = [];
        $recipesById[(int) $recipe['id']] = $recipe;
    }

    $ingredientRows = database_connection()->query(
        'SELECT recipe_ingredients.recipe_id, recipe_ingredients.ingredient_id,
                recipe_ingredients.quantity, recipe_ingredients.unit,
                ingredients.name AS ingredient_name, ingredients.package_quantity,
                ingredients.package_unit, ingredients.package_price, ingredients.grams_per_ml
         FROM recipe_ingredients
         JOIN ingredients ON ingredients.id = recipe_ingredients.ingredient_id
         ORDER BY recipe_ingredients.recipe_id, recipe_ingredients.sort_order'
    )->fetchAll();

    foreach ($ingredientRows as $ingredientRow) {
        $recipeId = (int) $ingredientRow['recipe_id'];
        if (isset($recipesById[$recipeId])) {
            $recipesById[$recipeId]['ingredients'][] = $ingredientRow;
        }
    }

    return array_values($recipesById);
}

function save_recipe(?int $id, string $name, ?string $cakeId, array $ingredients): int
{
    $connection = database_connection();
    $connection->beginTransaction();

    try {
        if ($id === null) {
            $statement = $connection->prepare(
                'INSERT INTO recipes (name, cake_id) VALUES (:name, :cake_id)'
            );
            $statement->execute(['name' => $name, 'cake_id' => $cakeId]);
            $recipeId = (int) $connection->lastInsertId();
        } else {
            $statement = $connection->prepare(
                'UPDATE recipes SET name = :name, cake_id = :cake_id WHERE id = :id'
            );
            $statement->execute(['name' => $name, 'cake_id' => $cakeId, 'id' => $id]);
            $recipeId = $id;
            $deleteIngredients = $connection->prepare(
                'DELETE FROM recipe_ingredients WHERE recipe_id = :recipe_id'
            );
            $deleteIngredients->execute(['recipe_id' => $recipeId]);
        }

        $insertIngredient = $connection->prepare(
            'INSERT INTO recipe_ingredients (recipe_id, ingredient_id, quantity, unit, sort_order)
             VALUES (:recipe_id, :ingredient_id, :quantity, :unit, :sort_order)'
        );
        foreach (array_values($ingredients) as $order => $ingredient) {
            $insertIngredient->execute([
                'recipe_id' => $recipeId,
                'ingredient_id' => (int) $ingredient['ingredient_id'],
                'quantity' => (string) $ingredient['quantity'],
                'unit' => (string) $ingredient['unit'],
                'sort_order' => $order,
            ]);
        }

        $connection->commit();
        return $recipeId;
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $exception;
    }
}

function delete_recipe(int $id): bool
{
    $statement = database_connection()->prepare('DELETE FROM recipes WHERE id = :id');
    $statement->execute(['id' => $id]);

    return $statement->rowCount() === 1;
}
