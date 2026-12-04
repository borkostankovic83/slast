<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'recipe_costing.php';

function recipe_page_redirect(): never
{
    header('Location: ' . app_url('recipes.php'));
    exit;
}

function recipe_page_post_value(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        throw new InvalidArgumentException('Enter valid form values.');
    }

    return (string) $value;
}

function recipe_page_decimal(
    mixed $value,
    string $label,
    int $scale,
    bool $allowZero,
    float $maximum,
    bool $allowFraction = false
): string {
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        throw new InvalidArgumentException('Enter a valid ' . $label . '.');
    }
    $numberText = trim((string) $value);
    if ($numberText === '') {
        throw new InvalidArgumentException('Enter a valid ' . $label . '.');
    }
    $number = $allowFraction
        ? parse_recipe_quantity($numberText)
        : (is_numeric($numberText) ? (float) $numberText : null);
    if ($number === null) {
        throw new InvalidArgumentException('Enter a valid ' . $label . '.');
    }

    if (!is_finite($number) || $number > $maximum || (!$allowZero && $number <= 0) || ($allowZero && $number < 0)) {
        throw new InvalidArgumentException('Enter a valid ' . $label . '.');
    }

    $formatted = number_format($number, $scale, '.', '');
    if (!$allowZero && (float) $formatted <= 0) {
        throw new InvalidArgumentException('Enter a ' . $label . ' greater than zero.');
    }

    return $formatted;
}

function recipe_page_amount(string $amount): string
{
    return rtrim(rtrim(number_format((float) $amount, 4, '.', ''), '0'), '.');
}

if (!admin_is_signed_in()) {
    redirect_admin();
}

$error = '';
$unitOptions = recipe_unit_options();
$ingredients = load_ingredients();
$ingredientIds = [];
foreach ($ingredients as $ingredient) {
    $ingredientIds[(int) $ingredient['id']] = true;
}
$cakes = load_cakes();
$cakeIds = [];
foreach ($cakes as $cake) {
    $cakeIds[(string) $cake['id']] = true;
}
$recipes = load_recipes();
$recipeIds = [];
foreach ($recipes as $recipe) {
    $recipeIds[(int) $recipe['id']] = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    try {
        if ($action === 'save_ingredient') {
            $rawId = trim(recipe_page_post_value('id'));
            $id = null;
            if ($rawId !== '') {
                $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false || !isset($ingredientIds[$id])) {
                    throw new InvalidArgumentException('That ingredient could not be found.');
                }
            }

            $name = trim(recipe_page_post_value('name'));
            if ($name === '' || strlen($name) > 120) {
                throw new InvalidArgumentException('Enter an ingredient name up to 120 characters long.');
            }
            if (find_ingredient_by_name($name, $id)) {
                throw new InvalidArgumentException('An ingredient with that name already exists.');
            }

            $packageQuantity = recipe_page_decimal(
                $_POST['package_quantity'] ?? null,
                'package size',
                4,
                false,
                99999999.9999
            );
            $packageUnit = recipe_page_post_value('package_unit');
            if (!isset($unitOptions[$packageUnit])) {
                throw new InvalidArgumentException('Choose a valid package unit.');
            }
            $packagePrice = recipe_page_decimal(
                $_POST['package_price'] ?? null,
                'package price',
                2,
                true,
                99999999.99
            );
            $densityInput = trim(recipe_page_post_value('grams_per_ml'));
            $gramsPerMl = $densityInput === ''
                ? null
                : recipe_page_decimal($densityInput, 'grams-per-milliliter conversion', 6, false, 999999.999999);

            save_ingredient($id, $name, $packageQuantity, $packageUnit, $packagePrice, $gramsPerMl);
            flash($id === null ? 'Ingredient added.' : 'Ingredient updated.');
            recipe_page_redirect();
        }

        if ($action === 'delete_ingredient') {
            $id = filter_var(recipe_page_post_value('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || !isset($ingredientIds[$id])) {
                throw new InvalidArgumentException('That ingredient could not be found.');
            }
            if (ingredient_is_used($id)) {
                throw new InvalidArgumentException('Remove this ingredient from its recipes before deleting it.');
            }
            if (!delete_ingredient($id)) {
                throw new InvalidArgumentException('That ingredient could not be found.');
            }

            flash('Ingredient removed.');
            recipe_page_redirect();
        }

        if ($action === 'save_recipe') {
            $rawId = trim(recipe_page_post_value('id'));
            $id = null;
            if ($rawId !== '') {
                $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false || !isset($recipeIds[$id])) {
                    throw new InvalidArgumentException('That recipe could not be found.');
                }
            }

            $name = trim(recipe_page_post_value('name'));
            if ($name === '' || strlen($name) > 120) {
                throw new InvalidArgumentException('Enter a recipe name up to 120 characters long.');
            }
            $cakeId = trim(recipe_page_post_value('cake_id'));
            if ($cakeId !== '' && !isset($cakeIds[$cakeId])) {
                throw new InvalidArgumentException('Choose a cake that is still in your showcase.');
            }

            $ingredientInput = $_POST['ingredient_ids'] ?? [];
            $quantityInput = $_POST['quantities'] ?? [];
            $unitInput = $_POST['units'] ?? [];
            if (!is_array($ingredientInput) || !is_array($quantityInput) || !is_array($unitInput)) {
                throw new InvalidArgumentException('Enter valid recipe ingredients.');
            }
            if (count($ingredientInput) > 100 || count($quantityInput) > 100 || count($unitInput) > 100) {
                throw new InvalidArgumentException('A recipe can have up to 100 ingredient lines.');
            }

            $recipeIngredients = [];
            $rowCount = max(count($ingredientInput), count($quantityInput), count($unitInput));
            for ($index = 0; $index < $rowCount; $index++) {
                $ingredientValue = $ingredientInput[$index] ?? '';
                $quantityValue = $quantityInput[$index] ?? '';
                $unitValue = $unitInput[$index] ?? '';
                if (!is_scalar($ingredientValue) || !is_scalar($quantityValue) || !is_scalar($unitValue)) {
                    throw new InvalidArgumentException('Enter valid recipe ingredients.');
                }

                $ingredientValue = trim((string) $ingredientValue);
                $quantityValue = trim((string) $quantityValue);
                $unitValue = (string) $unitValue;
                if ($ingredientValue === '' && $quantityValue === '') {
                    continue;
                }
                $ingredientId = filter_var($ingredientValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($ingredientId === false || !isset($ingredientIds[$ingredientId])) {
                    throw new InvalidArgumentException('Choose a valid ingredient for every completed row.');
                }
                if (!isset($unitOptions[$unitValue])) {
                    throw new InvalidArgumentException('Choose a valid unit for every recipe amount.');
                }
                $quantity = recipe_page_decimal($quantityValue, 'recipe amount', 4, false, 99999999.9999, true);
                $recipeIngredients[] = [
                    'ingredient_id' => $ingredientId,
                    'quantity' => $quantity,
                    'unit' => $unitValue,
                ];
            }
            if ($recipeIngredients === []) {
                throw new InvalidArgumentException('Add at least one ingredient to the recipe.');
            }

            save_recipe($id, $name, $cakeId === '' ? null : $cakeId, $recipeIngredients);
            flash($id === null ? 'Recipe added.' : 'Recipe updated.');
            recipe_page_redirect();
        }

        if ($action === 'delete_recipe') {
            $id = filter_var(recipe_page_post_value('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || !isset($recipeIds[$id]) || !delete_recipe($id)) {
                throw new InvalidArgumentException('That recipe could not be found.');
            }

            flash('Recipe removed.');
            recipe_page_redirect();
        }

        throw new InvalidArgumentException('That action was not recognized.');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
}

$settings = load_settings();
$currency = (string) ($settings['currency'] ?? 'USD');
$flashMessage = take_flash();
$editingIngredient = null;
$editIngredientId = filter_var($_GET['edit_ingredient'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($editIngredientId !== false) {
    foreach ($ingredients as $ingredient) {
        if ((int) $ingredient['id'] === $editIngredientId) {
            $editingIngredient = $ingredient;
            break;
        }
    }
}
$editingRecipe = null;
$editRecipeId = filter_var($_GET['edit_recipe'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($editRecipeId !== false) {
    foreach ($recipes as $recipe) {
        if ((int) $recipe['id'] === $editRecipeId) {
            $editingRecipe = $recipe;
            break;
        }
    }
}

foreach ($recipes as &$recipe) {
    $total = 0.0;
    $complete = $recipe['ingredients'] !== [];
    foreach ($recipe['ingredients'] as &$recipeIngredient) {
        $lineCost = calculate_recipe_ingredient_cost(
            (float) $recipeIngredient['quantity'],
            (string) $recipeIngredient['unit'],
            (float) $recipeIngredient['package_quantity'],
            (string) $recipeIngredient['package_unit'],
            (float) $recipeIngredient['package_price'],
            $recipeIngredient['grams_per_ml'] === null ? null : (float) $recipeIngredient['grams_per_ml']
        );
        $recipeIngredient['cost'] = $lineCost;
        if ($lineCost === null) {
            $complete = false;
        } else {
            $total += $lineCost;
        }
    }
    unset($recipeIngredient);
    $recipe['total_cost'] = $complete ? $total : null;
}
unset($recipe);

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f9f5ee">
    <title>Recipes &amp; Costs — <?= escape((string) ($settings['brand'] ?? 'Slast')) ?></title>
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
            <a class="admin-view-link" href="<?= escape(app_url('admin.php')) ?>">Dashboard</a>
            <a class="admin-view-link" href="<?= escape(app_url()) ?>">View website ↗</a>
            <form method="post" action="<?= escape(app_url('admin.php')) ?>" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <input type="hidden" name="action" value="logout">
                <button class="btn btn-outline-dark btn-sm" type="submit">Sign out</button>
            </form>
        </div>
    </div>
</header>
<main class="container admin-main">
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= escape($error) ?></div><?php endif; ?>
    <?php if ($flashMessage !== null): ?><div class="alert alert-<?= escape((string) ($flashMessage['kind'] ?? 'success')) ?>" role="status"><?= escape((string) ($flashMessage['message'] ?? '')) ?></div><?php endif; ?>

    <section class="admin-welcome">
        <p class="eyebrow">Private studio tools</p>
        <h1>Recipes &amp; costs.</h1>
        <p>Keep ingredient package prices and recipe quantities together to estimate the ingredient cost for each batch.</p>
    </section>
    <div class="alert alert-light recipe-measure-note">
        Weight units convert between g, kg, oz, and lb (1 lb = 453.592 g). Volume units convert between ml, L, tsp, tbsp, cup, and fl oz (US measures).
        There is no universal lb-to-ml conversion: enter the ingredient's density in g/ml below. The equivalent volume is grams ÷ g/ml;
        without a density, that recipe cost is marked incomplete.
        Ingredient costs use current package prices and the site currency (<?= escape($currency) ?>).
    </div>

    <section class="admin-panel" id="ingredients">
        <div class="admin-panel-heading">
            <div>
                <p class="eyebrow">Ingredient packages</p>
                <h2><?= $editingIngredient === null ? 'Add an ingredient' : 'Edit ingredient' ?></h2>
            </div>
            <?php if ($editingIngredient !== null): ?><a class="text-link" href="<?= escape(app_url('recipes.php')) ?>">Cancel edit</a><?php endif; ?>
        </div>
        <form method="post" class="admin-form recipe-ingredient-form">
            <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_ingredient">
            <input type="hidden" name="id" value="<?= escape((string) ($editingIngredient['id'] ?? '')) ?>">
            <label for="ingredient-name">Ingredient name</label>
            <input id="ingredient-name" class="form-control" type="text" name="name" maxlength="120" value="<?= escape((string) ($editingIngredient['name'] ?? '')) ?>" placeholder="Raw cashews" required>
            <div class="recipe-package-fields">
                <div>
                    <label for="package-quantity">Package size</label>
                    <input id="package-quantity" class="form-control" type="number" name="package_quantity" min="0.0001" step="0.0001" value="<?= escape((string) ($editingIngredient['package_quantity'] ?? '')) ?>" placeholder="1200" required>
                </div>
                <div>
                    <label for="package-unit">Unit</label>
                    <select id="package-unit" class="form-select" name="package_unit" required>
                        <?php foreach ($unitOptions as $unit => $label): ?>
                            <option value="<?= escape($unit) ?>" <?= (string) ($editingIngredient['package_unit'] ?? 'g') === $unit ? 'selected' : '' ?>><?= escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="package-price">Package price (<?= escape($currency) ?>)</label>
                    <input id="package-price" class="form-control" type="number" name="package_price" min="0" step="0.01" value="<?= escape((string) ($editingIngredient['package_price'] ?? '')) ?>" placeholder="18.99" required>
                </div>
            </div>
            <label for="grams-per-ml">Ingredient density (g/ml) <span class="label-hint">Needed to convert between weight and volume, such as lb and ml</span></label>
            <input id="grams-per-ml" class="form-control" type="number" name="grams_per_ml" min="0.000001" step="0.000001" value="<?= escape((string) ($editingIngredient['grams_per_ml'] ?? '')) ?>" placeholder="For example, use a known ingredient conversion">
            <button class="btn btn-dark" type="submit"><?= $editingIngredient === null ? 'Save ingredient package' : 'Update ingredient package' ?></button>
        </form>

        <div class="recipe-ingredient-list">
            <?php if ($ingredients === []): ?>
                <p class="text-muted mb-0">No ingredients yet. Add the package size and price above to start.</p>
            <?php else: ?>
                <?php foreach ($ingredients as $ingredient): ?>
                    <div class="recipe-ingredient-item">
                        <div>
                            <strong><?= escape((string) $ingredient['name']) ?></strong>
                            <span><?= escape(recipe_page_amount((string) $ingredient['package_quantity'])) ?> <?= escape($unitOptions[(string) $ingredient['package_unit']] ?? (string) $ingredient['package_unit']) ?>
                                · <?= escape(format_money((float) $ingredient['package_price'], $currency)) ?>
                                <?php if ($ingredient['grams_per_ml'] !== null): ?> · <?= escape((string) $ingredient['grams_per_ml']) ?> g/ml<?php endif; ?>
                            </span>
                        </div>
                        <div class="recipe-row-actions">
                            <a class="btn btn-outline-dark btn-sm" href="<?= escape(app_url('recipes.php')) ?>?edit_ingredient=<?= escape((string) $ingredient['id']) ?>#ingredients">Edit</a>
                            <form method="post" class="m-0" data-confirm="Remove this ingredient package?">
                                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete_ingredient">
                                <input type="hidden" name="id" value="<?= escape((string) $ingredient['id']) ?>">
                                <button class="btn btn-outline-danger btn-sm" type="submit">Remove</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="admin-panel" id="recipe-form">
        <div class="admin-panel-heading">
            <div>
                <p class="eyebrow">Recipe cards</p>
                <h2><?= $editingRecipe === null ? 'Add a recipe' : 'Edit recipe' ?></h2>
            </div>
            <?php if ($editingRecipe !== null): ?><a class="text-link" href="<?= escape(app_url('recipes.php')) ?>#recipe-form">Cancel edit</a><?php endif; ?>
        </div>
        <?php if ($ingredients === []): ?>
            <p class="text-muted mb-0">Add at least one ingredient package above before creating a recipe.</p>
        <?php else: ?>
            <form method="post" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_recipe">
                <input type="hidden" name="id" value="<?= escape((string) ($editingRecipe['id'] ?? '')) ?>">
                <label for="recipe-name">Recipe name</label>
                <input id="recipe-name" class="form-control" type="text" name="name" maxlength="120" value="<?= escape((string) ($editingRecipe['name'] ?? '')) ?>" placeholder="Cashew cake filling" required>
                <label for="recipe-cake">Related cake <span class="label-hint">Optional</span></label>
                <select id="recipe-cake" class="form-select" name="cake_id">
                    <option value="">No cake linked</option>
                    <?php foreach ($cakes as $cake): ?>
                        <option value="<?= escape((string) $cake['id']) ?>" <?= (string) ($editingRecipe['cake_id'] ?? '') === (string) $cake['id'] ? 'selected' : '' ?>><?= escape((string) $cake['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="recipe-lines-heading">
                    <strong>Ingredients for one recipe batch</strong>
                    <button class="btn btn-outline-dark btn-sm" type="button" data-add-recipe-ingredient>Add ingredient row</button>
                </div>
                <div class="recipe-lines" data-recipe-ingredient-rows>
                    <?php
                    $editingLines = $editingRecipe['ingredients'] ?? [[]];
                    foreach ($editingLines as $editingLine):
                    ?>
                        <div class="recipe-line">
                            <div>
                                <label class="visually-hidden">Ingredient</label>
                                <select class="form-select" name="ingredient_ids[]">
                                    <option value="">Choose ingredient</option>
                                    <?php foreach ($ingredients as $ingredient): ?>
                                        <option value="<?= escape((string) $ingredient['id']) ?>" <?= (string) ($editingLine['ingredient_id'] ?? '') === (string) $ingredient['id'] ? 'selected' : '' ?>><?= escape((string) $ingredient['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="visually-hidden">Amount</label>
                                <input class="form-control" type="text" inputmode="decimal" name="quantities[]" value="<?= escape((string) ($editingLine['quantity'] ?? '')) ?>" placeholder="100 or 1/4">
                            </div>
                            <div>
                                <label class="visually-hidden">Unit</label>
                                <select class="form-select" name="units[]">
                                    <?php foreach ($unitOptions as $unit => $label): ?>
                                        <option value="<?= escape($unit) ?>" <?= (string) ($editingLine['unit'] ?? 'g') === $unit ? 'selected' : '' ?>><?= escape($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button class="btn btn-outline-danger btn-sm" type="button" data-remove-recipe-ingredient aria-label="Remove ingredient row">×</button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <template id="recipe-ingredient-row-template">
                    <div class="recipe-line">
                        <div>
                            <label class="visually-hidden">Ingredient</label>
                            <select class="form-select" name="ingredient_ids[]">
                                <option value="">Choose ingredient</option>
                                <?php foreach ($ingredients as $ingredient): ?>
                                    <option value="<?= escape((string) $ingredient['id']) ?>"><?= escape((string) $ingredient['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="visually-hidden">Amount</label>
                            <input class="form-control" type="text" inputmode="decimal" name="quantities[]" placeholder="100 or 1/4">
                        </div>
                        <div>
                            <label class="visually-hidden">Unit</label>
                            <select class="form-select" name="units[]">
                                <?php foreach ($unitOptions as $unit => $label): ?>
                                    <option value="<?= escape($unit) ?>"><?= escape($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn-outline-danger btn-sm" type="button" data-remove-recipe-ingredient aria-label="Remove ingredient row">×</button>
                    </div>
                </template>
                <button class="btn btn-dark" type="submit"><?= $editingRecipe === null ? 'Save recipe' : 'Update recipe' ?></button>
            </form>
        <?php endif; ?>
    </section>

    <section class="admin-panel">
        <div class="admin-panel-heading">
            <div>
                <p class="eyebrow">Estimated ingredient spend</p>
                <h2>Your recipes</h2>
            </div>
        </div>
        <?php if ($recipes === []): ?>
            <p class="text-muted mb-0">Recipes you add will appear here with an ingredient-by-ingredient cost estimate.</p>
        <?php else: ?>
            <div class="recipe-cost-list">
                <?php foreach ($recipes as $recipe): ?>
                    <article class="recipe-cost-card">
                        <div class="recipe-cost-heading">
                            <div>
                                <h3><?= escape((string) $recipe['name']) ?></h3>
                                <?php if ($recipe['cake_name'] !== null): ?><p><?= escape((string) $recipe['cake_name']) ?></p><?php endif; ?>
                            </div>
                            <strong class="recipe-total">
                                <?= $recipe['total_cost'] === null ? 'Needs conversion' : escape(format_money((float) $recipe['total_cost'], $currency)) ?>
                            </strong>
                        </div>
                        <details>
                            <summary>Show ingredient cost breakdown</summary>
                            <div class="recipe-cost-lines">
                                <?php foreach ($recipe['ingredients'] as $recipeIngredient): ?>
                                    <div class="recipe-cost-line">
                                        <span><?= escape((string) $recipeIngredient['ingredient_name']) ?> · <?= escape(recipe_page_amount((string) $recipeIngredient['quantity'])) ?> <?= escape($unitOptions[(string) $recipeIngredient['unit']] ?? (string) $recipeIngredient['unit']) ?></span>
                                        <strong><?= $recipeIngredient['cost'] === null ? 'Set g/ml conversion' : escape(format_money((float) $recipeIngredient['cost'], $currency)) ?></strong>
                                    </div>
                                <?php endforeach; ?>
                                <p class="recipe-cost-footnote">Estimate is based on the package prices entered above. It excludes labor, packaging, and other overhead.</p>
                            </div>
                        </details>
                        <div class="recipe-row-actions">
                            <a class="btn btn-outline-dark btn-sm" href="<?= escape(app_url('recipes.php')) ?>?edit_recipe=<?= escape((string) $recipe['id']) ?>#recipe-form">Edit recipe</a>
                            <form method="post" class="m-0" data-confirm="Remove this recipe?">
                                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete_recipe">
                                <input type="hidden" name="id" value="<?= escape((string) $recipe['id']) ?>">
                                <button class="btn btn-outline-danger btn-sm" type="submit">Remove</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>
<script src="<?= escape(app_url('assets/app.js')) ?>" defer></script>
</body>
</html>
