<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mindanao_catalog.php';

$pageTitle = 'Mindanao Market Prices';
$activePage = 'prices';


/*
|--------------------------------------------------------------------------
| SAMPLE DATA - DEMONSTRATION ONLY
|--------------------------------------------------------------------------
*/

$samplePrices = [
    ['product_name'=>'Rice', 'location'=>'Davao City', 'price'=>52, 'unit'=>'kg'],
    ['product_name'=>'Rice', 'location'=>'Tagum City', 'price'=>50, 'unit'=>'kg'],
    ['product_name'=>'Rice', 'location'=>'Cagayan de Oro', 'price'=>54, 'unit'=>'kg'],
    ['product_name'=>'Rice', 'location'=>'General Santos City', 'price'=>53, 'unit'=>'kg'],
    ['product_name'=>'Rice', 'location'=>'Butuan City', 'price'=>51, 'unit'=>'kg'],

    ['product_name'=>'Corn', 'location'=>'Davao City', 'price'=>28, 'unit'=>'kg'],
    ['product_name'=>'Corn', 'location'=>'Tagum City', 'price'=>26, 'unit'=>'kg'],
    ['product_name'=>'Corn', 'location'=>'Cagayan de Oro', 'price'=>29, 'unit'=>'kg'],
    ['product_name'=>'Corn', 'location'=>'General Santos City', 'price'=>27, 'unit'=>'kg'],

    ['product_name'=>'Coconut', 'location'=>'Davao City', 'price'=>18, 'unit'=>'kg'],
    ['product_name'=>'Coconut', 'location'=>'Tagum City', 'price'=>16, 'unit'=>'kg'],
    ['product_name'=>'Coconut', 'location'=>'Butuan City', 'price'=>17, 'unit'=>'kg'],

    ['product_name'=>'Banana', 'location'=>'Davao City', 'price'=>35, 'unit'=>'kg'],
    ['product_name'=>'Banana', 'location'=>'Tagum City', 'price'=>32, 'unit'=>'kg'],
    ['product_name'=>'Banana', 'location'=>'Cagayan de Oro', 'price'=>38, 'unit'=>'kg'],

    ['product_name'=>'Mango', 'location'=>'Davao City', 'price'=>85, 'unit'=>'kg'],
    ['product_name'=>'Mango', 'location'=>'Tagum City', 'price'=>80, 'unit'=>'kg'],
    ['product_name'=>'Mango', 'location'=>'General Santos City', 'price'=>88, 'unit'=>'kg'],

    ['product_name'=>'Tomato', 'location'=>'Davao City', 'price'=>65, 'unit'=>'kg'],
    ['product_name'=>'Tomato', 'location'=>'Tagum City', 'price'=>60, 'unit'=>'kg'],
    ['product_name'=>'Tomato', 'location'=>'Butuan City', 'price'=>66, 'unit'=>'kg'],

    ['product_name'=>'Durian', 'location'=>'Davao City', 'price'=>120, 'unit'=>'kg'],
    ['product_name'=>'Durian', 'location'=>'Tagum City', 'price'=>110, 'unit'=>'kg'],
    ['product_name'=>'Durian', 'location'=>'General Santos City', 'price'=>130, 'unit'=>'kg'],

    ['product_name'=>'Pineapple', 'location'=>'Davao City', 'price'=>30, 'unit'=>'kg'],
    ['product_name'=>'Pineapple', 'location'=>'Tagum City', 'price'=>27, 'unit'=>'kg'],
    ['product_name'=>'Pineapple', 'location'=>'Cagayan de Oro', 'price'=>33, 'unit'=>'kg'],
];

/*
|--------------------------------------------------------------------------
| LOCATIONS
|--------------------------------------------------------------------------
*/

$locations = mindanao_locations();

/*
|--------------------------------------------------------------------------
| GET DATABASE RECORDS
|--------------------------------------------------------------------------
*/

$dbPrices = [];
$listingPrices = [];
$databaseError = false;

try {
    $pdo = db();

    $stmt = $pdo->query("
        SELECT product_name, location, price, unit, recorded_on
        FROM market_prices
        ORDER BY recorded_on DESC
    ");

    $dbPrices = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $databaseError = true;
}

/*
|--------------------------------------------------------------------------
| SELLER LISTINGS (from "My Products") - shown automatically as market prices
|--------------------------------------------------------------------------
*/

try {
    $pdo = db();
    mindanao_ensure_variety_column($pdo);

    try {
        $stmt = $pdo->query("
            SELECT id AS listing_id,
                   name AS product_name,
                   COALESCE(variety, '') AS variety,
                   COALESCE(NULLIF(location, ''), 'Mindanao') AS location,
                   price,
                   created_at AS recorded_on
            FROM products
            WHERE price > 0
              AND status <> 'Unavailable'
            ORDER BY created_at DESC
        ");
    } catch (Throwable $e) {
        // "variety" column not available yet: still show the listings.
        $stmt = $pdo->query("
            SELECT id AS listing_id,
                   name AS product_name,
                   '' AS variety,
                   COALESCE(NULLIF(location, ''), 'Mindanao') AS location,
                   price,
                   created_at AS recorded_on
            FROM products
            WHERE price > 0
              AND status <> 'Unavailable'
            ORDER BY created_at DESC
        ");
    }

    $listingPrices = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $listingPrices = [];
}

// Mark the source of each record. All prices are per kilogram.
foreach ($dbPrices as &$r) {
    $r['unit'] = 'kg';
    $r['variety'] = '';
    $r['source'] = 'Database Record';
}
unset($r);

foreach ($listingPrices as &$r) {
    $r['unit'] = 'kg';
    $r['recorded_on'] = substr((string) $r['recorded_on'], 0, 10);
    $r['source'] = 'Seller Listing';
}
unset($r);

$isSampleData = empty($dbPrices) && empty($listingPrices);

if ($isSampleData) {
    $allPrices = array_map(function ($r) {
        $r['source'] = 'Sample';
        $r['variety'] = '';
        return $r;
    }, $samplePrices);
} else {
    $allPrices = array_merge($dbPrices, $listingPrices);
}

/*
|--------------------------------------------------------------------------
| FILTERS
|--------------------------------------------------------------------------
*/

$selectedProduct = trim($_GET['product'] ?? '');
$selectedLocation = trim($_GET['location'] ?? '');
$selectedVariety = trim($_GET['variety'] ?? '');

// Every product in the "My Products" name selector, plus any extra name found in the data.
$productsByCategory = mindanao_catalog();
$catalogNames = array_keys(mindanao_product_map());
$extraProducts = [];

foreach ($allPrices as $row) {
    $inCatalog = false;
    foreach ($catalogNames as $n) {
        if (strcasecmp($n, $row['product_name']) === 0) {
            $inCatalog = true;
            break;
        }
    }
    if (!$inCatalog) {
        $extraProducts[$row['product_name']] = true;
    }
}

$extraProducts = array_keys($extraProducts);
sort($extraProducts);
if ($extraProducts) {
    $productsByCategory['Other'] = $extraProducts;
}

// Varieties for the filter: catalog varieties plus any extra found in the data.
$varietiesByProduct = mindanao_varieties();

foreach ($allPrices as $row) {
    $v = trim((string) ($row['variety'] ?? ''));
    if ($v === '') {
        continue;
    }
    $found = false;
    foreach ($varietiesByProduct[$row['product_name']] ?? [] as $known) {
        if (strcasecmp($known, $v) === 0) {
            $found = true;
            break;
        }
    }
    if (!$found) {
        $varietiesByProduct[$row['product_name']][] = $v;
    }
}

$categoryIcons = [
    'Grains & Cereals' => '🌾',
    'Fruits' => '🍍',
    'Vegetables' => '🥬',
    'Root Crops' => '🥔',
    'Cash & Industrial Crops' => '☕',
    'Other' => '🌱',
];

$filteredPrices = [];

foreach ($allPrices as $row) {

    $productMatch = (
        $selectedProduct === '' ||
        strcasecmp($row['product_name'], $selectedProduct) === 0
    );

    $locationMatch = (
        $selectedLocation === '' ||
        strcasecmp($row['location'], $selectedLocation) === 0
    );

    $varietyMatch = (
        $selectedVariety === '' ||
        strcasecmp((string) ($row['variety'] ?? ''), $selectedVariety) === 0
    );

    if ($productMatch && $locationMatch && $varietyMatch) {
        $filteredPrices[] = $row;
    }
}

/*
|--------------------------------------------------------------------------
| SUMMARY
|--------------------------------------------------------------------------
*/

$summaryRows = [];

foreach ($filteredPrices as $row) {
    if (
        $selectedProduct === '' ||
        strcasecmp($row['product_name'], $selectedProduct) === 0
    ) {
        $summaryRows[] = $row;
    }
}

$priceValues = array_map('floatval', array_column($summaryRows, 'price'));

$average = count($priceValues)
    ? array_sum($priceValues) / count($priceValues)
    : 0;

$lowest = count($priceValues) ? min($priceValues) : 0;
$highest = count($priceValues) ? max($priceValues) : 0;

$lowestLocation = '';
$highestLocation = '';
$lowestId = 0;
$highestId = 0;

foreach ($summaryRows as $row) {
    if ((float)$row['price'] == $lowest && $lowestLocation === '') {
        $lowestLocation = $row['location'];
        $lowestId = (int) ($row['listing_id'] ?? 0);
    }

    if ((float)$row['price'] == $highest && $highestLocation === '') {
        $highestLocation = $row['location'];
        $highestId = (int) ($row['listing_id'] ?? 0);
    }
}

/*
|--------------------------------------------------------------------------
| GROUP BY PRODUCT
|--------------------------------------------------------------------------
*/

$groups = [];

foreach ($filteredPrices as $row) {
    $groups[$row['product_name'] . "\0" . ($row['variety'] ?? '')][] = $row;
}

foreach ($groups as &$groupRows) {
    usort($groupRows, function ($a, $b) {
        return (float) $a['price'] <=> (float) $b['price'];
    });
}
unset($groupRows);

ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);

/*
|--------------------------------------------------------------------------
| CHART DATA
|--------------------------------------------------------------------------
*/

$chartLabels = [];
$chartValues = [];
$chartIds = [];

foreach ($filteredPrices as $row) {
    $chartLabels[] = $row['product_name'] . (!empty($row['variety']) ? ' (' . $row['variety'] . ')' : '') . ' - ' . $row['location'];
    $chartValues[] = (float)$row['price'];
    $chartIds[] = (int) ($row['listing_id'] ?? 0);
}

require __DIR__ . '/includes/header.php';
?>

<style>
.market-page {
    padding: 30px 0 50px;
}

.market-hero {
    background: linear-gradient(120deg, #145c3b, #218653);
    color: white;
    padding: 38px;
    border-radius: 18px;
    margin-bottom: 24px;
}

.market-hero h1 {
    color: white;
    margin: 0 0 10px;
}

.market-hero p {
    color: #e5f5e9;
    margin: 0;
}

.market-notice {
    padding: 14px 17px;
    background: #fff8e6;
    border: 1px solid #f1dfad;
    border-radius: 10px;
    color: #805b12;
    margin-bottom: 22px;
}

.market-filter,
.market-card,
.market-chart,
.market-table-card {
    background: white;
    border: 1px solid #e4ece6;
    border-radius: 14px;
    padding: 20px;
    margin-bottom: 22px;
}

.market-filter-grid {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    gap: 15px;
    align-items: end;
}

.market-filter label {
    display: block;
    margin-bottom: 7px;
    font-weight: 600;
}

.market-filter select {
    width: 100%;
    padding: 12px;
    border: 1px solid #dce7df;
    border-radius: 9px;
    background: white;
}

.market-actions {
    display: flex;
    gap: 8px;
}

.market-actions .btn {
    text-decoration: none;
    cursor: pointer;
}

.market-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 24px;
}

.market-stat {
    background: white;
    border: 1px solid #e4ece6;
    border-radius: 13px;
    padding: 20px;
}

.market-stat small {
    color: #68786f;
    display: block;
    margin-bottom: 9px;
}

.market-stat strong {
    color: #176b45;
    font-size: 23px;
}

.market-stat span {
    display: block;
    color: #68786f;
    font-size: 12px;
    margin-top: 6px;
}

.market-products {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 17px;
}

.market-product {
    background: white;
    border: 1px solid #e4ece6;
    border-radius: 13px;
    padding: 18px;
}

.market-product h3 {
    margin: 0 0 12px;
    color: #176b45;
}

.market-product .average {
    font-size: 19px;
    font-weight: bold;
    margin-bottom: 12px;
}

.market-price-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 10px 0;
    border-top: 1px solid #edf1ed;
    font-size: 14px;
}

.market-price-row strong {
    color: #176b45;
}

.market-tag {
    color: #176b45;
    background: #e5f6e9;
    padding: 3px 7px;
    border-radius: 20px;
    font-size: 11px;
}

.market-chart canvas {
    width: 100% !important;
    max-height: 420px;
}

.market-table-wrap {
    overflow-x: auto;
}

.market-table {
    width: 100%;
    border-collapse: collapse;
}

.market-table th,
.market-table td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #e8eee9;
}

.market-table th {
    background: #f4f8f4;
}

.market-table td strong {
    color: #176b45;
}

.market-empty {
    background: white;
    border: 1px dashed #cbd8ce;
    padding: 30px;
    text-align: center;
    border-radius: 12px;
    color: #68786f;
}

@media(max-width: 900px) {
    .market-stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .market-products {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .market-hero {
        padding: 25px;
    }

    .market-filter-grid,
    .market-stats,
    .market-products {
        grid-template-columns: 1fr;
    }

    .market-actions {
        flex-wrap: wrap;
    }
}

/* ===== PRICE COMPARISON BY PRODUCT ===== */
.pc-section { margin-bottom: 28px; }

.pc-head {
    display: flex; justify-content: space-between; align-items: flex-end;
    gap: 16px; flex-wrap: wrap; margin-bottom: 18px;
}
.pc-head h2 { margin: 0 0 4px; }
.pc-head p { margin: 0; color: #68786f; font-size: 14px; }

.pc-legend { display: flex; gap: 14px; font-size: 12px; color: #52665a; font-weight: 600; }
.pc-legend .dot {
    display: inline-block; width: 10px; height: 10px; border-radius: 50%;
    margin-right: 5px; vertical-align: -1px;
}
.dot.low { background: #1f9d55; } .dot.mid { background: #e0a82e; } .dot.high { background: #dc4545; }

.pc-grid {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 20px;
}

.pc-card {
    background: #fff; border: 1px solid #dfeae2; border-radius: 18px; padding: 20px;
    box-shadow: 0 4px 16px rgba(23, 61, 43, 0.06);
    transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease;
    opacity: 0; transform: translateY(18px);
    animation: pcRise .6s cubic-bezier(.2,.8,.2,1) forwards;
    position: relative; overflow: hidden;
}
.pc-card::before {
    content: ""; position: absolute; inset: 0 0 auto 0; height: 5px;
    background: linear-gradient(90deg, #1f9d55, #e0a82e, #dc4545);
}
.pc-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 16px 34px rgba(23, 61, 43, 0.14);
    border-color: #a9d3b7;
}

.pc-card-top { display: flex; align-items: center; gap: 12px; margin: 6px 0 16px; }
.pc-icon {
    width: 48px; height: 48px; flex: 0 0 48px; display: flex; align-items: center; justify-content: center;
    font-size: 25px; background: #e8f5ec; border-radius: 14px; transition: transform .3s ease;
}
.pc-card:hover .pc-icon { transform: rotate(-8deg) scale(1.12); }
.pc-icon.has-img { width: 64px; height: 64px; flex: 0 0 64px; padding: 0; overflow: hidden; border-radius: 16px; }
.pc-icon.has-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.pc-card:hover .pc-icon.has-img { transform: scale(1.08); }
.pc-title { flex: 1; min-width: 0; }
.pc-title h3 { margin: 0; color: #173d2b; font-size: 18px; font-weight: 800; }
.pc-title small { color: #718078; font-size: 12px; }
.pc-avg { text-align: right; line-height: 1.15; }
.pc-avg span { display: block; font-size: 11px; color: #718078; text-transform: uppercase; letter-spacing: .5px; }
.pc-avg strong { display: block; font-size: 22px; color: #176b45; font-weight: 800; }
.pc-avg em { font-size: 11px; color: #718078; font-style: normal; }

.pc-range { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 16px; }
.pc-range-box { border-radius: 11px; padding: 9px 10px; text-align: center; }
.pc-range-box span { display: block; font-size: 11px; font-weight: 600; opacity: .85; }
.pc-range-box strong { font-size: 15px; }
.pc-range-box.low { background: #e5f6e9; color: #176b35; }
.pc-range-box.high { background: #fdeaea; color: #b92e2e; }
.pc-range-box.gap { background: #fff4dc; color: #8a5b00; }

.pc-rows { display: flex; flex-direction: column; gap: 11px; }
.pc-row-info { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 5px; }
.pc-loc { font-size: 14px; color: #33463b; font-weight: 600; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.pc-price { font-size: 15px; font-weight: 800; color: #173d2b; white-space: nowrap; }
.pc-price small { font-size: 11px; font-weight: 700; color: #b92e2e; margin-left: 3px; }

.pc-bar { height: 10px; background: #eef3ef; border-radius: 20px; overflow: hidden; }
.pc-bar-fill {
    height: 100%; border-radius: 20px; transform-origin: left;
    animation: pcGrow 1s cubic-bezier(.2,.8,.2,1) both;
}
.pc-row.low .pc-bar-fill { background: linear-gradient(90deg, #35c077, #1f9d55); }
.pc-row.mid .pc-bar-fill { background: linear-gradient(90deg, #f3c65a, #e0a82e); }
.pc-row.high .pc-bar-fill { background: linear-gradient(90deg, #f27b7b, #dc4545); }

.pc-row.low {
    background: #f3fbf5; margin: 0 -10px; padding: 8px 10px; border-radius: 12px;
    border: 1px solid #c9ead2;
}
.pc-row.low .pc-price { color: #176b35; font-size: 17px; }

.pc-badge { font-size: 10px; font-weight: 800; padding: 3px 8px; border-radius: 20px; text-transform: uppercase; letter-spacing: .4px; }
.pc-badge.low { background: #1f9d55; color: #fff; animation: pcPulse 2s ease-in-out infinite; }
.pc-badge.high { background: #dc4545; color: #fff; }
.pc-badge.seller { background: #e8eefc; color: #2d4b9a; }

/* clickable listing rows / stats */
a.pc-row, a.market-stat { display: block; text-decoration: none; color: inherit; }
.pc-row.is-link { margin: 0 -10px; padding: 8px 10px; border: 1px solid transparent; border-radius: 12px; cursor: pointer; transition: background .2s ease, box-shadow .2s ease; }
.pc-row.is-link:hover { background: #f1f8f3; box-shadow: 0 4px 14px rgba(30,70,40,.10); }
.pc-row.low.is-link { border-color: #c9ead2; }
.market-stat.is-link { cursor: pointer; transition: transform .2s ease, box-shadow .2s ease; }
.market-stat.is-link:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(30,70,40,.10); }

.pc-save {
    margin-top: 16px; padding: 11px 13px; border-radius: 11px;
    background: #f4f8f4; color: #4a5f52; font-size: 13px; line-height: 1.5;
}
.pc-save strong { color: #176b45; }

.pc-variety {
    display: inline-block; vertical-align: middle; margin-left: 6px; padding: 3px 10px;
    font-size: 12px; font-weight: 800; border-radius: 20px;
    background: #fff4dc; color: #8a5b00; border: 1px solid #f0d9a0;
}

@keyframes pcRise { to { opacity: 1; transform: translateY(0); } }
@keyframes pcGrow { from { width: 0; } }
@keyframes pcPulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(31, 157, 85, .45); }
    50% { box-shadow: 0 0 0 6px rgba(31, 157, 85, 0); }
}

@media (prefers-reduced-motion: reduce) {
    .pc-card, .pc-bar-fill, .pc-badge.low { animation: none; opacity: 1; transform: none; }
}
@media (max-width: 420px) {
    .pc-grid { grid-template-columns: 1fr; }
    .pc-card-top { flex-wrap: wrap; }
}
</style>

<div class="market-page">

    <div class="container">

        <section class="market-hero">
            <h1>Mindanao Agricultural Market Prices</h1>
            <p>
                Compare agricultural commodity prices across cities
                in Mindanao and identify lower and higher market prices.
            </p>
        </section>

        <?php if ($isSampleData): ?>
            <div class="market-notice">
                <strong>Sample Data Notice:</strong>
                <?php if ($databaseError): ?>
                    The database could not be read. Demonstration prices are displayed.
                <?php else: ?>
                    No database price records were found. Demonstration prices are displayed.
                <?php endif; ?>
                These values are illustrative only, not official or verified current prices.
            </div>
        <?php else: ?>
            <div class="market-notice">
                <strong>Live Records:</strong>
                Prices below come from database records and from products listed by sellers
                in <em>My Products</em>. All prices are per kilogram (kg).
                Verify the source and date before making decisions.
            </div>
        <?php endif; ?>

        <section class="market-filter">
            <h2>Filter Market Prices</h2>

            <form method="GET">
                <div class="market-filter-grid">

                    <div>
                        <label for="product">Agricultural Product</label>
                        <select name="product" id="product">
                            <option value="">All Products</option>

                            <?php foreach ($productsByCategory as $catLabel => $catProducts): ?>
                                <optgroup label="<?= e($catLabel) ?>">
                                    <?php foreach ($catProducts as $product): ?>
                                        <option
                                            value="<?= e($product) ?>"
                                            <?= strcasecmp($selectedProduct, $product) === 0 ? 'selected' : '' ?>>
                                            <?= e($product) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="variety">Variety</label>
                        <select name="variety" id="variety">
                            <option value="">All Varieties</option>

                            <?php foreach ($varietiesByProduct as $vProduct => $vList): ?>
                                <optgroup label="<?= e($vProduct) ?>" data-product="<?= e($vProduct) ?>">
                                    <?php foreach ($vList as $vName): ?>
                                        <option
                                            value="<?= e($vName) ?>"
                                            data-product="<?= e($vProduct) ?>"
                                            <?= strcasecmp($selectedVariety, $vName) === 0 ? 'selected' : '' ?>>
                                            <?= e($vName) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="location">Location</label>
                        <select name="location" id="location">
                            <option value="">All Mindanao Locations</option>

                            <?php foreach ($locations as $location): ?>
                                <option
                                    value="<?= e($location) ?>"
                                    <?= $selectedLocation === $location ? 'selected' : '' ?>>
                                    <?= e($location) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="market-actions">
                        <button type="submit" class="btn btn-primary">
                            Apply Filters
                        </button>

                        <a href="<?= e(url('market.php')) ?>" class="btn">
                            Reset
                        </a>
                    </div>

                </div>
            </form>
        </section>

        <section class="market-stats">

            <div class="market-stat">
                <small>Average Price</small>
                <strong>₱<?= number_format($average, 2) ?></strong>
                <span>Selected records</span>
            </div>

            <?php $statHref = $lowestId > 0 ? url('products.php?product=' . $lowestId) . '#product-' . $lowestId : ''; ?>
            <<?= $statHref ? 'a' : 'div' ?> class="market-stat<?= $statHref ? ' is-link' : '' ?>"<?= $statHref ? ' href="' . e($statHref) . '"' : '' ?>>
                <small>Lowest Price</small>
                <strong>₱<?= number_format($lowest, 2) ?></strong>
                <span><?= e($lowestLocation ?: 'No data') ?><?= $statHref ? ' →' : '' ?></span>
            </<?= $statHref ? 'a' : 'div' ?>>

            <?php $statHref = $highestId > 0 ? url('products.php?product=' . $highestId) . '#product-' . $highestId : ''; ?>
            <<?= $statHref ? 'a' : 'div' ?> class="market-stat<?= $statHref ? ' is-link' : '' ?>"<?= $statHref ? ' href="' . e($statHref) . '"' : '' ?>>
                <small>Highest Price</small>
                <strong>₱<?= number_format($highest, 2) ?></strong>
                <span><?= e($highestLocation ?: 'No data') ?><?= $statHref ? ' →' : '' ?></span>
            </<?= $statHref ? 'a' : 'div' ?>>

            <div class="market-stat">
                <small>Price Records</small>
                <strong><?= count($filteredPrices) ?></strong>
                <span>Matching records</span>
            </div>

        </section>

        <section class="pc-section">
            <div class="pc-head">
                <div>
                    <h2>Price Comparison by Product</h2>
                    <p>Prices per kilogram, sorted from cheapest to most expensive.</p>
                </div>

                <div class="pc-legend">
                    <span><i class="dot low"></i> Lowest</span>
                    <span><i class="dot mid"></i> In between</span>
                    <span><i class="dot high"></i> Highest</span>
                </div>
            </div>

            <?php if (empty($groups)): ?>

                <div class="market-empty">
                    No market prices found for your selected filters.
                </div>

            <?php else: ?>

                <div class="pc-grid">

                    <?php $cardIndex = 0; ?>
                    <?php foreach ($groups as $groupKey => $rows): ?>

                        <?php
                        $product = $rows[0]['product_name'];
                        $variety = trim((string) ($rows[0]['variety'] ?? ''));
                        $values = array_map('floatval', array_column($rows, 'price'));
                        $averageProduct = array_sum($values) / count($values);
                        $minimumProduct = min($values);
                        $maximumProduct = max($values);
                        $spread = $maximumProduct - $minimumProduct;
                        $hasSpread = $spread > 0.0001;
                        $productCategory = mindanao_product_category($product) ?? 'Other';
                        $icon = mindanao_product_icon($product) ?? ($categoryIcons[$productCategory] ?? '🌱');

                        // Real product image: images/products/<product-name>.(jpg|jpeg|png|webp)
                        // Example: "Sweet Potato (Kamote)" -> images/products/sweet-potato-kamote.jpg
                        // If no image file exists, the emoji icon is shown instead.
                        $slugs = [];
                        if ($variety !== '') {
                            // e.g. rice-jasmine.jpg is used before rice.jpg
                            $slugs[] = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($product . ' ' . $variety)), '-');
                        }
                        $slugs[] = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($product)), '-');
                        $imageUrl = null;
                        foreach ($slugs as $slug) {
                            foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                                if (file_exists(__DIR__ . '/images/products/' . $slug . '.' . $ext)) {
                                    $imageUrl = url('images/products/' . $slug . '.' . $ext);
                                    break 2;
                                }
                            }
                        }
                        $cardIndex++;
                        ?>

                        <article class="pc-card" style="animation-delay: <?= min($cardIndex, 12) * 70 ?>ms">

                            <header class="pc-card-top">
                                <div class="pc-icon <?= $imageUrl ? 'has-img' : '' ?>">
                                    <?php if ($imageUrl): ?>
                                        <img src="<?= e($imageUrl) ?>" alt="<?= e($product) ?>" loading="lazy">
                                    <?php else: ?>
                                        <?= $icon ?>
                                    <?php endif; ?>
                                </div>

                                <div class="pc-title">
                                    <h3><?= e($product) ?><?php if ($variety !== ''): ?> <span class="pc-variety"><?= e($variety) ?></span><?php endif; ?></h3>
                                    <small><?= e($productCategory) ?> &middot; <?= count($rows) ?> price<?= count($rows) === 1 ? '' : 's' ?></small>
                                </div>

                                <div class="pc-avg">
                                    <span>Average</span>
                                    <strong>₱<?= number_format($averageProduct, 2) ?></strong>
                                    <em>per kg</em>
                                </div>
                            </header>

                            <div class="pc-range">
                                <div class="pc-range-box low">
                                    <span>Lowest</span>
                                    <strong>₱<?= number_format($minimumProduct, 2) ?></strong>
                                </div>

                                <div class="pc-range-box high">
                                    <span>Highest</span>
                                    <strong>₱<?= number_format($maximumProduct, 2) ?></strong>
                                </div>

                                <div class="pc-range-box gap">
                                    <span>Difference</span>
                                    <strong>₱<?= number_format($spread, 2) ?></strong>
                                </div>
                            </div>

                            <div class="pc-rows">

                                <?php foreach ($rows as $i => $row): ?>

                                    <?php
                                    $p = (float) $row['price'];
                                    $isLow = $p == $minimumProduct;
                                    $isHigh = $hasSpread && $p == $maximumProduct;
                                    $state = $isLow ? 'low' : ($isHigh ? 'high' : 'mid');
                                    $width = $maximumProduct > 0 ? max(8, round($p / $maximumProduct * 100)) : 8;
                                    $diff = $p - $minimumProduct;
                                    ?>

                                    <?php
                                    $listingId = (int) ($row['listing_id'] ?? 0);
                                    $rowTag = $listingId > 0 ? 'a' : 'div';
                                    $rowHref = $listingId > 0
                                        ? ' href="' . e(url('products.php?product=' . $listingId) . '#product-' . $listingId) . '" title="View this product"'
                                        : '';
                                    ?>
                                    <<?= $rowTag ?> class="pc-row <?= $state ?><?= $listingId > 0 ? ' is-link' : '' ?>"<?= $rowHref ?>>

                                        <div class="pc-row-info">
                                            <span class="pc-loc">
                                                <?= e($row['location']) ?>

                                                <?php if ($isLow): ?>
                                                    <span class="pc-badge low">Best price</span>
                                                <?php elseif ($isHigh): ?>
                                                    <span class="pc-badge high">Highest</span>
                                                <?php endif; ?>

                                                <?php if (($row['source'] ?? '') === 'Seller Listing'): ?>
                                                    <span class="pc-badge seller">Seller</span>
                                                <?php endif; ?>
                                            </span>

                                            <span class="pc-price">
                                                ₱<?= number_format($p, 2) ?>
                                                <?php if (!$isLow && $hasSpread): ?>
                                                    <small>+₱<?= number_format($diff, 2) ?></small>
                                                <?php endif; ?>
                                            </span>
                                        </div>

                                        <div class="pc-bar">
                                            <div
                                                class="pc-bar-fill"
                                                style="width: <?= (int) $width ?>%; animation-delay: <?= 250 + $i * 90 ?>ms"
                                            ></div>
                                        </div>

                                    </<?= $rowTag ?>>

                                <?php endforeach; ?>

                            </div>

                            <?php if ($hasSpread): ?>
                                <footer class="pc-save">
                                    💡 Buying at <strong><?= e($rows[0]['location']) ?></strong>
                                    saves up to <strong>₱<?= number_format($spread, 2) ?>/kg</strong>
                                    (<?= number_format($spread / $maximumProduct * 100, 0) ?>%)
                                    compared with the highest price.
                                </footer>
                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>
        </section>

        <section class="market-chart">
            <h2>Market Price Comparison Chart</h2>
            <p>Compare recorded prices across Mindanao locations.</p>

            <?php if (!empty($chartLabels)): ?>
                <canvas id="marketChart"></canvas>
            <?php else: ?>
                <div class="market-empty">No chart data available.</div>
            <?php endif; ?>
        </section>

        <section class="market-table-card">
            <h2>Detailed Market Price Records</h2>

            <div class="market-table-wrap">
                <table class="market-table">

                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Variety</th>
                            <th>Location</th>
                            <th>Price</th>
                            <th>Unit</th>
                            <th>Recorded Date</th>
                            <th>Data Type</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($filteredPrices as $row): ?>

                            <tr>
                                <td><?= e($row['product_name']) ?></td>

                                <td><?= !empty($row['variety']) ? e($row['variety']) : '—' ?></td>

                                <td><?= e($row['location']) ?></td>

                                <td>
                                    <strong>
                                        ₱<?= number_format((float)$row['price'], 2) ?>
                                    </strong>
                                </td>

                                <td>kg</td>

                                <td>
                                    <?= !empty($row['recorded_on'])
                                        ? e($row['recorded_on'])
                                        : 'Sample' ?>
                                </td>

                                <td>
                                    <?= e($row['source'] ?? 'Database Record') ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        <?php if (empty($filteredPrices)): ?>
                            <tr>
                                <td colspan="7">No records found.</td>
                            </tr>
                        <?php endif; ?>

                    </tbody>

                </table>
            </div>
        </section>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var product = document.getElementById('product');
    var variety = document.getElementById('variety');
    if (!product || !variety) { return; }

    // Keep a full copy of the groups, then show only the selected product's varieties.
    var groups = Array.prototype.slice.call(variety.querySelectorAll('optgroup'));

    function filterVarieties() {
        var chosen = product.value.toLowerCase();
        groups.forEach(function (g) {
            var show = chosen === '' || g.dataset.product.toLowerCase() === chosen;
            g.hidden = !show;
            g.disabled = !show;
        });
        var current = variety.options[variety.selectedIndex];
        if (current && current.value !== '' && current.parentNode.disabled) {
            variety.value = '';
        }
    }

    product.addEventListener('change', filterVarieties);
    filterVarieties();
});
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const canvas = document.getElementById('marketChart');

    if (!canvas || typeof Chart === 'undefined') {
        return;
    }

    const labels = <?= json_encode($chartLabels) ?>;
    const values = <?= json_encode($chartValues) ?>;
    const ids = <?= json_encode($chartIds) ?>;
    const productsUrl = <?= json_encode(url('products.php')) ?>;

    new Chart(canvas, {
        type: 'bar',

        data: {
            labels: labels,
            datasets: [{
                label: 'Market Price (₱)',
                data: values,
                backgroundColor: '#218653',
                borderRadius: 6
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: true,

            onClick: function (evt, elements) {
                if (!elements.length) { return; }
                var id = ids[elements[0].index];
                if (id > 0) {
                    window.location.href = productsUrl + '?product=' + id + '#product-' + id;
                }
            },
            onHover: function (evt, elements) {
                var id = elements.length ? ids[elements[0].index] : 0;
                evt.native.target.style.cursor = id > 0 ? 'pointer' : 'default';
            },

            plugins: {
                legend: {
                    display: true
                }
            },

            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'Price (₱)'
                    }
                },

                x: {
                    ticks: {
                        autoSkip: true,
                        maxRotation: 55,
                        minRotation: 25
                    }
                }
            }
        }
    });

});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>