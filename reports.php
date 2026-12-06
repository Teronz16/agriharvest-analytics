<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mindanao_catalog.php';

require_login();

$pageTitle = 'Analytics reports';

/*
|--------------------------------------------------------------------------
| LOAD DATA
|--------------------------------------------------------------------------
| Price records = market_prices table + products listed by sellers
| (My Products). All prices are per kilogram.
*/

$totalProducts = 0;
$available = 0;
$byCategory = [];
$records = [];

try {
    $pdo = db();
    mindanao_ensure_variety_column($pdo);

    $totalProducts = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();

    $available = (int) $pdo->query(
        "SELECT COUNT(*) FROM products WHERE status = 'Available'"
    )->fetchColumn();

    $byCategory = $pdo->query(
        "SELECT category,
                COUNT(*) AS total,
                SUM(status = 'Available') AS available_total,
                AVG(price) AS avg_price
         FROM products
         GROUP BY category
         ORDER BY total DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $totalProducts = 0;
    $available = 0;
    $byCategory = [];
}

// 1) Records from the market_prices table.
try {
    $stmt = db()->query(
        'SELECT product_name, location, price, recorded_on FROM market_prices'
    );

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ((float) $r['price'] <= 0) {
            continue;
        }
        $records[] = [
            'product'  => $r['product_name'],
            'variety'  => '',
            'location' => $r['location'],
            'price'    => (float) $r['price'],
            'month'    => substr((string) $r['recorded_on'], 0, 7),
        ];
    }
} catch (Throwable $e) {
    // table missing or empty: ignore
}

// 2) Records from seller listings (My Products).
try {
    try {
        $stmt = db()->query(
            "SELECT name, COALESCE(variety, '') AS variety,
                    COALESCE(NULLIF(location, ''), 'Mindanao') AS location,
                    price, created_at
             FROM products
             WHERE price > 0 AND status <> 'Unavailable'"
        );
    } catch (Throwable $e) {
        $stmt = db()->query(
            "SELECT name, '' AS variety,
                    COALESCE(NULLIF(location, ''), 'Mindanao') AS location,
                    price, created_at
             FROM products
             WHERE price > 0 AND status <> 'Unavailable'"
        );
    }

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $records[] = [
            'product'  => $r['name'],
            'variety'  => trim((string) $r['variety']),
            'location' => $r['location'],
            'price'    => (float) $r['price'],
            'month'    => substr((string) $r['created_at'], 0, 7),
        ];
    }
} catch (Throwable $e) {
    // ignore
}

$totalRecords = count($records);

/*
|--------------------------------------------------------------------------
| ANALYSIS
|--------------------------------------------------------------------------
*/

$label = function (string $product, string $variety): string {
    return $variety !== '' ? $product . ' (' . $variety . ')' : $product;
};

// Group by product + variety (different varieties are compared separately).
$groups = [];
$productAgg = [];
$locationAgg = [];

foreach ($records as $r) {
    $groups[$r['product'] . "\0" . $r['variety']][] = $r;

    $productAgg[$r['product']]['sum'] = ($productAgg[$r['product']]['sum'] ?? 0) + $r['price'];
    $productAgg[$r['product']]['n']   = ($productAgg[$r['product']]['n'] ?? 0) + 1;

    $locationAgg[$r['location']]['sum'] = ($locationAgg[$r['location']]['sum'] ?? 0) + $r['price'];
    $locationAgg[$r['location']]['n']   = ($locationAgg[$r['location']]['n'] ?? 0) + 1;
    $locationAgg[$r['location']]['products'][$r['product']] = true;
}

$summary = [];
$locationWins = [];

foreach ($groups as $rows) {
    usort($rows, function ($a, $b) {
        return $a['price'] <=> $b['price'];
    });

    $prices = array_column($rows, 'price');
    $first = $rows[0];
    $last = $rows[count($rows) - 1];
    $locCount = count(array_unique(array_column($rows, 'location')));
    $hasGap = $locCount >= 2 && $last['price'] > $first['price'];

    $summary[] = [
        'product'  => $first['product'],
        'variety'  => $first['variety'],
        'avg'      => array_sum($prices) / count($prices),
        'min'      => $first['price'],
        'max'      => $last['price'],
        'n'        => count($rows),
        'minLoc'   => $first['location'],
        'maxLoc'   => $last['location'],
        'locCount' => $locCount,
        'gapPct'   => $hasGap ? ($last['price'] - $first['price']) / $last['price'] * 100 : 0,
        'gap'      => $hasGap ? $last['price'] - $first['price'] : 0,
    ];

    if ($hasGap) {
        $locationWins[$first['location']] = ($locationWins[$first['location']] ?? 0) + 1;
    }
}

usort($summary, function ($a, $b) {
    return [$b['n'], $a['product'], $a['variety']] <=> [$a['n'], $b['product'], $b['variety']];
});

// Product averages (all varieties together).
foreach ($productAgg as $name => &$agg) {
    $agg['avg'] = $agg['sum'] / $agg['n'];
}
unset($agg);

uasort($productAgg, function ($a, $b) {
    return $b['n'] <=> $a['n'];
});

// Insights.
$priciest = null;
$cheapest = null;

foreach ($productAgg as $name => $agg) {
    if ($priciest === null || $agg['avg'] > $priciest['avg']) {
        $priciest = ['name' => $name, 'avg' => $agg['avg']];
    }
    if ($cheapest === null || $agg['avg'] < $cheapest['avg']) {
        $cheapest = ['name' => $name, 'avg' => $agg['avg']];
    }
}

$biggestGap = null;
foreach ($summary as $s) {
    if ($s['gapPct'] > 0 && ($biggestGap === null || $s['gapPct'] > $biggestGap['gapPct'])) {
        $biggestGap = $s;
    }
}

$bestLocation = null;
if ($locationWins) {
    arsort($locationWins);
    $bestLocation = ['name' => array_key_first($locationWins), 'wins' => reset($locationWins)];
}

// Location summary.
$locationRows = [];
foreach ($locationAgg as $name => $agg) {
    $locationRows[] = [
        'location' => $name,
        'avg'      => $agg['sum'] / $agg['n'],
        'n'        => $agg['n'],
        'products' => count($agg['products']),
    ];
}
usort($locationRows, function ($a, $b) {
    return $b['n'] <=> $a['n'];
});

$locationCount = count($locationRows);

// Price trend for one product (selected in the dropdown).
$trendOptions = array_keys($productAgg);
$trendProduct = trim($_GET['trend'] ?? '');

if (!in_array($trendProduct, $trendOptions, true)) {
    $trendProduct = $trendOptions[0] ?? '';
}

$monthly = [];
foreach ($records as $r) {
    if ($r['product'] === $trendProduct && $r['month'] !== '') {
        $monthly[$r['month']]['sum'] = ($monthly[$r['month']]['sum'] ?? 0) + $r['price'];
        $monthly[$r['month']]['n']   = ($monthly[$r['month']]['n'] ?? 0) + 1;
    }
}
ksort($monthly);

$trendLabels = [];
$trendValues = [];
foreach ($monthly as $month => $m) {
    $trendLabels[] = date('M Y', strtotime($month . '-01'));
    $trendValues[] = round($m['sum'] / $m['n'], 2);
}

// Chart data.
$productChartRows = array_slice($productAgg, 0, 12, true);
$productChartLabels = array_keys($productChartRows);
$productChartValues = array_map(function ($a) {
    return round($a['avg'], 2);
}, array_values($productChartRows));

$locationChartRows = $locationRows;
usort($locationChartRows, function ($a, $b) {
    return $b['avg'] <=> $a['avg'];
});
$locationChartRows = array_slice($locationChartRows, 0, 10);

$availablePct = $totalProducts > 0 ? round($available / $totalProducts * 100) : 0;

require __DIR__ . '/includes/header.php';
?>

<style>
.rp-insights {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 16px;
    margin: 20px 0;
}

.rp-insight {
    display: flex;
    gap: 14px;
    align-items: center;
    padding: 18px;
    background: #fff;
    border: 1px solid #dfeae2;
    border-radius: 16px;
    box-shadow: 0 4px 14px rgba(23, 61, 43, .06);
    opacity: 0;
    transform: translateY(14px);
    animation: rpRise .55s cubic-bezier(.2, .8, .2, 1) forwards;
    transition: transform .25s ease, box-shadow .25s ease;
}

.rp-insight:hover {
    transform: translateY(-5px);
    box-shadow: 0 14px 28px rgba(23, 61, 43, .13);
}

.rp-insight-icon {
    flex: 0 0 52px;
    width: 52px;
    height: 52px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
    border-radius: 14px;
    background: #e8f5ec;
}

.rp-insight.warn .rp-insight-icon { background: #fff4dc; }
.rp-insight.danger .rp-insight-icon { background: #fdeaea; }
.rp-insight.info .rp-insight-icon { background: #e8eefc; }

.rp-insight span {
    display: block;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .5px;
    text-transform: uppercase;
    color: #718078;
}

.rp-insight strong {
    display: block;
    margin: 2px 0;
    font-size: 17px;
    color: #173d2b;
}

.rp-insight em {
    font-style: normal;
    font-size: 13px;
    color: #52665a;
}

.rp-metric-sub {
    margin-top: 4px;
    font-size: 12px;
    color: #718078;
}

.rp-bar {
    height: 8px;
    margin-top: 10px;
    border-radius: 20px;
    background: #eef3ef;
    overflow: hidden;
}

.rp-bar i {
    display: block;
    height: 100%;
    border-radius: 20px;
    background: linear-gradient(90deg, #35c077, #1f9d55);
    animation: rpGrow 1s cubic-bezier(.2, .8, .2, 1) both;
}

.rp-panel-head-flex {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.rp-trend-form select {
    padding: 8px 12px;
    border: 1px solid #cfdcd3;
    border-radius: 10px;
    background: #fff;
}

.rp-empty {
    padding: 28px;
    text-align: center;
    color: #718078;
    background: #f7faf8;
    border-radius: 12px;
}

.rp-variety {
    display: inline-block;
    margin-left: 6px;
    padding: 2px 9px;
    font-size: 11px;
    font-weight: 800;
    border-radius: 20px;
    background: #fff4dc;
    color: #8a5b00;
    border: 1px solid #f0d9a0;
}

.rp-low { color: #176b35; font-weight: 700; }
.rp-high { color: #b92e2e; font-weight: 700; }

@keyframes rpRise { to { opacity: 1; transform: translateY(0); } }
@keyframes rpGrow { from { width: 0; } }

@media (prefers-reduced-motion: reduce) {
    .rp-insight, .rp-bar i { animation: none; opacity: 1; transform: none; }
}

@media print {
    .rp-insight { animation: none; opacity: 1; transform: none; break-inside: avoid; box-shadow: none; }
    .rp-trend-form { display: none; }
}
</style>

<div class="page-heading">
    <div>
        <div class="eyebrow">Business intelligence</div>
        <h1>Analytics reports</h1>
        <p>
            Summaries of Davao Oriental product listings and market prices per kilogram,
            combining database records and seller listings.
        </p>
    </div>

    <button class="btn secondary" onclick="window.print()">
        Print report
    </button>
</div>

<div class="notice" style="margin-bottom: 20px">
    Interpretation note: results depend on the records in this database.
    Prices are per kilogram, and each variety is compared separately.
</div>

<div class="grid grid-4">
    <div class="card">
        <div class="metric"><?= $totalProducts ?></div>
        <div class="metric-label">Listed products</div>
    </div>

    <div class="card">
        <div class="metric"><?= $available ?></div>
        <div class="metric-label">Available products</div>
        <div class="rp-bar"><i style="width: <?= (int) $availablePct ?>%"></i></div>
        <div class="rp-metric-sub"><?= (int) $availablePct ?>% of all listings</div>
    </div>

    <div class="card">
        <div class="metric"><?= $totalRecords ?></div>
        <div class="metric-label">Price observations</div>
    </div>

    <div class="card">
        <div class="metric"><?= $locationCount ?></div>
        <div class="metric-label">Locations covered</div>
    </div>
</div>

<?php if ($totalRecords === 0): ?>

    <div class="panel section">
        <div class="rp-empty">
            No price records yet. Add a product in <strong>My Products</strong>
            and it will appear in these reports automatically.
        </div>
    </div>

<?php else: ?>

    <div class="rp-insights">

        <?php if ($priciest): ?>
            <div class="rp-insight danger" style="animation-delay: 60ms">
                <div class="rp-insight-icon">📈</div>
                <div>
                    <span>Highest average price</span>
                    <strong><?= e($priciest['name']) ?></strong>
                    <em><?= money($priciest['avg']) ?> / kg</em>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($cheapest): ?>
            <div class="rp-insight" style="animation-delay: 140ms">
                <div class="rp-insight-icon">📉</div>
                <div>
                    <span>Lowest average price</span>
                    <strong><?= e($cheapest['name']) ?></strong>
                    <em><?= money($cheapest['avg']) ?> / kg</em>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($biggestGap): ?>
            <div class="rp-insight warn" style="animation-delay: 220ms">
                <div class="rp-insight-icon">⚖️</div>
                <div>
                    <span>Biggest price gap</span>
                    <strong><?= e($label($biggestGap['product'], $biggestGap['variety'])) ?></strong>
                    <em>
                        <?= money($biggestGap['gap']) ?>/kg
                        (<?= number_format($biggestGap['gapPct'], 0) ?>%)
                        between <?= e($biggestGap['minLoc']) ?> and <?= e($biggestGap['maxLoc']) ?>
                    </em>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($bestLocation): ?>
            <div class="rp-insight info" style="animation-delay: 300ms">
                <div class="rp-insight-icon">📍</div>
                <div>
                    <span>Most often the cheapest</span>
                    <strong><?= e($bestLocation['name']) ?></strong>
                    <em>Lowest price for <?= (int) $bestLocation['wins'] ?> product<?= $bestLocation['wins'] === 1 ? '' : 's' ?></em>
                </div>
            </div>
        <?php endif; ?>

    </div>

<?php endif; ?>

<div class="grid grid-2 section">
    <div class="panel">
        <h2>Products by category</h2>
        <?php if ($byCategory): ?>
            <div class="chart-box">
                <canvas id="categoryChart"></canvas>
            </div>
        <?php else: ?>
            <div class="rp-empty">No product listings yet.</div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2>Average price per kg by product</h2>
        <?php if ($productChartLabels): ?>
            <div class="chart-box">
                <canvas id="productChart"></canvas>
            </div>
        <?php else: ?>
            <div class="rp-empty">No price records yet.</div>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-2 section">
    <div class="panel">
        <h2>Average price per kg by location</h2>
        <?php if ($locationChartRows): ?>
            <div class="chart-box">
                <canvas id="locationChart"></canvas>
            </div>
        <?php else: ?>
            <div class="rp-empty">No price records yet.</div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="rp-panel-head-flex">
            <h2>Price trend per month</h2>

            <?php if ($trendOptions): ?>
                <form method="GET" class="rp-trend-form">
                    <select name="trend" onchange="this.form.submit()" aria-label="Product for the trend chart">
                        <?php foreach ($trendOptions as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $opt === $trendProduct ? 'selected' : '' ?>>
                                <?= e($opt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($trendLabels): ?>
            <div class="chart-box">
                <canvas id="trendChart"></canvas>
            </div>
        <?php else: ?>
            <div class="rp-empty">No dated records for this product yet.</div>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>Product category summary</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Product count</th>
                    <th>Available</th>
                    <th>Average listing price</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($byCategory as $row): ?>
                    <tr>
                        <td><?= e($row['category'] !== '' ? $row['category'] : 'Uncategorized') ?></td>
                        <td><?= (int) $row['total'] ?></td>
                        <td><?= (int) $row['available_total'] ?></td>
                        <td><?= money($row['avg_price']) ?> / kg</td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$byCategory): ?>
                    <tr><td colspan="4">No product listings yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>Market price summary (per kg)</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Average</th>
                    <th>Lowest</th>
                    <th>Highest</th>
                    <th>Cheapest at</th>
                    <th>Observations</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($summary as $row): ?>
                    <tr>
                        <td>
                            <?= e($row['product']) ?>
                            <?php if ($row['variety'] !== ''): ?>
                                <span class="rp-variety"><?= e($row['variety']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= money($row['avg']) ?></td>
                        <td class="rp-low"><?= money($row['min']) ?></td>
                        <td class="rp-high"><?= money($row['max']) ?></td>
                        <td><?= e($row['minLoc']) ?></td>
                        <td><?= (int) $row['n'] ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$summary): ?>
                    <tr><td colspan="6">No price records yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>Location summary</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Location</th>
                    <th>Products</th>
                    <th>Observations</th>
                    <th>Average price per kg</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($locationRows as $row): ?>
                    <tr>
                        <td><?= e($row['location']) ?></td>
                        <td><?= (int) $row['products'] ?></td>
                        <td><?= (int) $row['n'] ?></td>
                        <td><?= money($row['avg']) ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$locationRows): ?>
                    <tr><td colspan="4">No price records yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    function initCharts() {
        var green = ['#176b45', '#218653', '#78b879', '#d9f99d', '#c3d8c9', '#8bb6a0'];

        var categoryCanvas = document.getElementById('categoryChart');
        if (categoryCanvas) {
            new Chart(categoryCanvas, {
                type: 'doughnut',
                data: {
                    labels: <?= json_encode(array_map(function ($r) {
                        return $r['category'] !== '' ? $r['category'] : 'Uncategorized';
                    }, $byCategory), JSON_UNESCAPED_UNICODE) ?>,
                    datasets: [{
                        data: <?= json_encode(array_map(function ($r) {
                            return (int) $r['total'];
                        }, $byCategory)) ?>,
                        backgroundColor: green
                    }]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        }

        var productCanvas = document.getElementById('productChart');
        if (productCanvas) {
            new Chart(productCanvas, {
                type: 'bar',
                data: {
                    labels: <?= json_encode($productChartLabels, JSON_UNESCAPED_UNICODE) ?>,
                    datasets: [{
                        label: 'Average price per kg (₱)',
                        data: <?= json_encode($productChartValues) ?>,
                        backgroundColor: '#218653',
                        borderRadius: 6
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } }
                }
            });
        }

        var locationCanvas = document.getElementById('locationChart');
        if (locationCanvas) {
            new Chart(locationCanvas, {
                type: 'bar',
                data: {
                    labels: <?= json_encode(array_column($locationChartRows, 'location'), JSON_UNESCAPED_UNICODE) ?>,
                    datasets: [{
                        label: 'Average price per kg (₱)',
                        data: <?= json_encode(array_map(function ($r) {
                            return round($r['avg'], 2);
                        }, $locationChartRows)) ?>,
                        backgroundColor: '#78b879',
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } }
                }
            });
        }

        var trendCanvas = document.getElementById('trendChart');
        if (trendCanvas) {
            new Chart(trendCanvas, {
                type: 'line',
                data: {
                    labels: <?= json_encode($trendLabels) ?>,
                    datasets: [{
                        label: <?= json_encode($trendProduct . ' - average price per kg (₱)', JSON_UNESCAPED_UNICODE) ?>,
                        data: <?= json_encode($trendValues) ?>,
                        borderColor: '#176b45',
                        backgroundColor: 'rgba(33, 134, 83, .15)',
                        fill: true,
                        tension: .3,
                        pointRadius: 5
                    }]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });
        }
    }

    if (window.Chart) {
        initCharts();
    } else {
        // Load Chart.js if the page layout does not already include it.
        var script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/chart.js';
        script.onload = initCharts;
        document.head.appendChild(script);
    }
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
