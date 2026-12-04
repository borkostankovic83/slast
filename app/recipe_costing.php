<?php
declare(strict_types=1);

function recipe_unit_options(): array
{
    return [
        'g' => 'g',
        'kg' => 'kg',
        'oz' => 'oz',
        'lb' => 'lb',
        'ml' => 'ml',
        'l' => 'L',
        'tsp' => 'tsp',
        'tbsp' => 'tbsp',
        'cup' => 'cup',
        'fl_oz' => 'fl oz',
        'each' => 'each',
    ];
}

function parse_recipe_quantity(string $value): ?float
{
    $value = trim($value);
    if (is_numeric($value)) {
        $quantity = (float) $value;
        return is_finite($quantity) ? $quantity : null;
    }

    if (preg_match('/\A(?:(\d+)\s+)?(\d+)\/(\d+)\z/', $value, $matches) !== 1) {
        return null;
    }
    $denominator = (float) $matches[3];
    if ($denominator <= 0) {
        return null;
    }
    $whole = isset($matches[1]) && $matches[1] !== '' ? (float) $matches[1] : 0.0;
    $quantity = $whole + ((float) $matches[2] / $denominator);

    return is_finite($quantity) ? $quantity : null;
}

function recipe_unit_measure(float $quantity, string $unit): ?array
{
    $units = [
        'g' => ['mass', 1.0],
        'kg' => ['mass', 1000.0],
        'oz' => ['mass', 28.349523125],
        'lb' => ['mass', 453.59237],
        'ml' => ['volume', 1.0],
        'l' => ['volume', 1000.0],
        'tsp' => ['volume', 4.92892159375],
        'tbsp' => ['volume', 14.78676478125],
        'cup' => ['volume', 236.5882365],
        'fl_oz' => ['volume', 29.5735295625],
        'each' => ['count', 1.0],
    ];
    if (!isset($units[$unit]) || !is_finite($quantity) || $quantity <= 0) {
        return null;
    }

    return [
        'dimension' => $units[$unit][0],
        'base_quantity' => $quantity * $units[$unit][1],
    ];
}

function calculate_recipe_ingredient_cost(
    float $recipeQuantity,
    string $recipeUnit,
    float $packageQuantity,
    string $packageUnit,
    float $packagePrice,
    ?float $gramsPerMl
): ?float {
    $recipeMeasure = recipe_unit_measure($recipeQuantity, $recipeUnit);
    $packageMeasure = recipe_unit_measure($packageQuantity, $packageUnit);
    if ($recipeMeasure === null || $packageMeasure === null || !is_finite($packagePrice) || $packagePrice < 0) {
        return null;
    }

    if ($recipeMeasure['dimension'] === $packageMeasure['dimension']) {
        $usedBaseQuantity = $recipeMeasure['base_quantity'];
    } elseif ($gramsPerMl !== null && is_finite($gramsPerMl) && $gramsPerMl > 0) {
        if ($recipeMeasure['dimension'] === 'volume' && $packageMeasure['dimension'] === 'mass') {
            $usedBaseQuantity = $recipeMeasure['base_quantity'] * $gramsPerMl;
        } elseif ($recipeMeasure['dimension'] === 'mass' && $packageMeasure['dimension'] === 'volume') {
            $usedBaseQuantity = $recipeMeasure['base_quantity'] / $gramsPerMl;
        } else {
            return null;
        }
    } else {
        return null;
    }

    return $packagePrice * $usedBaseQuantity / $packageMeasure['base_quantity'];
}
