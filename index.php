
<?php
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Agricultural Price Intelligence';

$user = current_user();

$stats = [
    'products' => 0,
    'prices' => 0,
    'sellers' => 0,
    'categories' => 0,
];

$featuredProducts = [];
$recentPrices = [];

try {
    $pdo = db();

    // Dashboard statistics
    $stats['products'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM products WHERE status <> 'Unavailable'"
    )->fetchColumn();

    $stats['prices'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM market_prices"
    )->fetchColumn();

    $stats['sellers'] = (int) $pdo->query(
        "SELECT COUNT(DISTINCT user_id) FROM products WHERE status <> 'Unavailable'"
    )->fetchColumn();

    $stats['categories'] = (int) $pdo->query(
        "SELECT COUNT(DISTINCT category)
         FROM products
         WHERE status <> 'Unavailable'
         AND category IS NOT NULL
         AND category <> ''"
    )->fetchColumn();

    // Latest available products
    $featuredProducts = $pdo->query(
        "SELECT p.*, u.name AS seller_name
         FROM products p
         LEFT JOIN users u ON p.user_id = u.id
         WHERE p.status <> 'Unavailable'
           AND (p.quantity - p.reserved_quantity) > 0
         ORDER BY p.created_at DESC
         LIMIT 4"
    )->fetchAll(PDO::FETCH_ASSOC);

    // Latest recorded market prices
    $recentPrices = $pdo->query(
        "SELECT * FROM market_prices
         ORDER BY created_at DESC
         LIMIT 5"
    )->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    // Keep the homepage available even if a query fails.
}

// Product image helper: uses the same images as the Products page.
// Looks in:  images/products/  and  assets/images/products/
if (!function_exists('homeProductImage')) {
    function homeProductImage($product) {
        $folders = ['images/products/', 'assets/images/products/'];
        $exts    = ['jpg', 'jpeg', 'png', 'webp', 'jfif', 'gif'];

        $find = static function (string $filename) use ($folders): string {
            foreach ($folders as $folder) {
                if (is_file(__DIR__ . '/' . $folder . $filename)) {
                    return BASE_URL . '/' . $folder . rawurlencode($filename);
                }
            }
            return '';
        };

        // 1) Image saved on the product itself (database column)
        foreach (['image', 'image_url', 'product_image', 'image_path'] as $key) {
            $saved = trim((string) ($product[$key] ?? ''));
            if ($saved === '') {
                continue;
            }
            if (preg_match('#^https?://#i', $saved)) {
                return $saved;
            }
            if (strpos($saved, '..') === false && is_file(__DIR__ . '/' . ltrim($saved, '/'))) {
                return BASE_URL . '/' . ltrim($saved, '/');
            }
            if (strpos($saved, '/') === false && ($url = $find($saved)) !== '') {
                return $url;
            }
        }

        $name     = strtolower((string) ($product['name'] ?? ''));
        $variety  = strtolower((string) ($product['variety'] ?? ''));
        $category = strtolower((string) ($product['category'] ?? ''));
        $slug     = static fn(string $s): string => trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');

        // 2) File named after the product, e.g. banana-saba.jpg then banana.jpg
        $slugs = [];
        if ($variety !== '') {
            $slugs[] = $slug($name . ' ' . $variety);
        }
        $slugs[] = $slug($name);
        foreach ($slugs as $s) {
            foreach ($exts as $ext) {
                if (($url = $find($s . '.' . $ext)) !== '') {
                    return $url;
                }
            }
        }

        // 3) Same keyword map as products.php
        $imageMap = [
            'coconut' => ['coconut.webp', 'cocont.webp'],
            'niyog' => ['cocont.webp', 'coconut.webp'],
            'rice' => ['bugas.jfif'],
            'palay' => ['bugas.jfif'],
            'corn' => ['corn.jfif'],
            'mais' => ['corn.jfif'],
            'banana' => ['banana.png', 'banana.jpg'],
            'saging' => ['banana.jpg', 'banana.png'],
            'mango' => ['mango.jpg'],
            'mangga' => ['mango.jpg'],
            'pineapple' => ['pineapple.jpg'],
            'pinya' => ['pineapple.jpg'],
            'vegetable' => ['vegetables.jpg'],
            'vegetables' => ['vegetables.jpg'],
            'gulay' => ['vegetables.jpg'],
            'tomato' => ['tomato.webp'],
            'kamatis' => ['tomato.webp'],
            'cassava' => ['cassava.webp'],
            'sweet potato' => ['sweet-potato.jpg'],
            'camote' => ['sweet-potato.jpg'],
            'coffee' => ['coffee.jpg'],
            'kape' => ['coffee.jpg'],
            'durian' => ['durian.jfif', 'durian.jpg'],
            'fish' => ['fish.jpg'],
            'egg' => ['eggs.jpg'],
            'chicken' => ['chicken.jpg'],
            'manok' => ['chicken.jpg'],
            'watermelon' => ['watermelon.jpg'],
        ];

        foreach ($imageMap as $keyword => $files) {
            if (strpos($name, $keyword) !== false || strpos($category, $keyword) !== false) {
                foreach ($files as $file) {
                    if (($url = $find($file)) !== '') {
                        return $url;
                    }
                }
            }
        }

        // 4) Default picture, if you have one
        return $find('default-product.jpg');
    }
}

require __DIR__ . '/includes/header.php';
?>

<style>
/* =========================================
   AGRIHARVEST HOMEPAGE
========================================= */

.homepage {
    --agri-green: #176b45;
    --agri-dark: #10452f;
    --agri-light: #eaf5ed;
    --agri-muted: #647568;
    color: #23352a;
}

.homepage * {
    box-sizing: border-box;
}

.homepage a {
    text-decoration: none;
}

.home-container {
    width: 100%;
    max-width: 1320px;
    margin: 0 auto;
}

.home-section {
    padding: 64px 0;
}

.home-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--agri-green);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.home-eyebrow::before {
    content: "";
    width: 22px;
    height: 2px;
    background: #69a879;
}

/* HERO */

.home-hero {
    position: relative;
    overflow: hidden;
    background:
        radial-gradient(circle at 85% 20%, rgba(140, 194, 143, .20), transparent 35%),
        linear-gradient(125deg, #f0f7ef 0%, #e5f2e6 55%, #dceede 100%);
    border-radius: 24px;
    padding: 65px 55px;
    margin: 20px auto 35px;
    display: grid;
    grid-template-columns: 1.1fr .9fr;
    align-items: center;
    gap: 40px;
}

.hero-content {
    position: relative;
    z-index: 2;
}

.hero-content h1 {
    font-size: clamp(36px, 5vw, 58px);
    line-height: 1.1;
    letter-spacing: -2px;
    color: #153d2a;
    font-weight: 800;
    margin: 20px 0;
    max-width: 680px;
}

.hero-content h1 span {
    color: #2e8956;
}

.hero-content p {
    max-width: 570px;
    color: #5d7062;
    font-size: 16px;
    line-height: 1.8;
    margin-bottom: 28px;
}

.hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.home-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 14px 21px;
    border-radius: 10px;
    font-weight: 700;
    font-size: 14px;
    transition: .2s ease;
}

.home-btn:hover {
    transform: translateY(-2px);
}

.home-btn-primary {
    background: var(--agri-green);
    color: white !important;
    box-shadow: 0 7px 18px rgba(23,107,69,.17);
}

.home-btn-primary:hover {
    background: var(--agri-dark);
}

.home-btn-light {
    background: white;
    color: var(--agri-green) !important;
    border: 1px solid #d7e8d9;
}

.hero-visual {
    position: relative;
    min-height: 310px;
    display: flex;
    justify-content: center;
    align-items: center;
}

.hero-circle {
    width: 270px;
    height: 270px;
    border-radius: 50%;
    background: linear-gradient(145deg, #a7d3a9, #6eaa7d);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 120px;
    box-shadow: 0 25px 50px rgba(35, 102, 59, .15);
}

.hero-data-card {
    position: absolute;
    background: white;
    border: 1px solid rgba(255,255,255,.8);
    border-radius: 14px;
    padding: 15px 18px;
    box-shadow: 0 12px 35px rgba(25,75,44,.12);
    min-width: 185px;
}

.hero-data-card.top {
    top: 15px;
    right: 0;
}

.hero-data-card.bottom {
    bottom: 10px;
    left: 0;
}

.hero-data-label {
    display: block;
    color: #718176;
    font-size: 11px;
    margin-bottom: 6px;
}

.hero-data-value {
    font-size: 23px;
    font-weight: 800;
    color: #1b5939;
}

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin: 25px 0 10px;
}

.stat-card {
    background: white;
    border: 1px solid #e8eee8;
    border-radius: 15px;
    padding: 23px;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: 0 5px 18px rgba(30,60,40,.035);
}

.stat-icon {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
    border-radius: 13px;
    background: #eaf5ed;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
}

.stat-number {
    font-size: 26px;
    line-height: 1.2;
    font-weight: 800;
    color: #1d593a;
}

.stat-label {
    font-size: 12px;
    color: #78847a;
    margin-top: 4px;
}

/* SECTION HEADINGS */

.home-section-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    margin-bottom: 28px;
}

.home-section-heading h2 {
    font-size: clamp(24px, 3vw, 32px);
    line-height: 1.2;
    letter-spacing: -.7px;
    color: #193e2a;
    margin: 10px 0;
}

.home-section-heading p {
    color: #78847a;
    font-size: 14px;
    margin: 0;
    line-height: 1.7;
}

.home-text-link {
    color: var(--agri-green);
    font-size: 13px;
    font-weight: 800;
    white-space: nowrap;
}

/* FEATURE CARDS */

.feature-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.feature-card {
    background: white;
    border: 1px solid #e7eee7;
    border-radius: 17px;
    padding: 27px;
    transition: .25s ease;
}

.feature-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 14px 30px rgba(30,70,40,.08);
}

.feature-icon {
    width: 53px;
    height: 53px;
    border-radius: 15px;
    background: #eaf5ed;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 25px;
    margin-bottom: 19px;
}

.feature-card h3 {
    font-size: 18px;
    color: #244b32;
    margin: 0 0 10px;
}

.feature-card p {
    color: #78847a;
    font-size: 13px;
    line-height: 1.8;
    margin: 0 0 18px;
}

.feature-card a {
    color: var(--agri-green);
    font-weight: 800;
    font-size: 13px;
}

/* PRODUCTS */

.product-preview-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
}

.home-product-card {
    background: white;
    border: 1px solid #e7eee7;
    border-radius: 15px;
    overflow: hidden;
    transition: .25s ease;
}

.home-product-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 28px rgba(30,70,40,.08);
}

a.home-product-image { display: flex; text-decoration: none; cursor: pointer; }
.home-product-link { color: inherit; text-decoration: none; }
.home-product-link:hover { color: #197046; text-decoration: underline; }
.home-product-variety { font-size: 0.85em; font-weight: 600; color: #627367; }
.home-product-image {
    height: 165px;
    background: #eef5ed;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.home-product-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.home-product-placeholder {
    font-size: 55px;
}

.home-product-info {
    padding: 17px;
}

.home-product-info h3 {
    font-size: 16px;
    color: #244b32;
    margin: 0 0 7px;
}

.home-product-seller {
    font-size: 11px;
    color: #859187;
    margin-bottom: 12px;
}

.home-product-price {
    color: #197046;
    font-size: 19px;
    font-weight: 800;
}

.home-product-meta {
    font-size: 11px;
    color: #7d897f;
    margin-top: 6px;
}

/* MARKET PRICE RECORDS */

.price-panel {
    background: white;
    border: 1px solid #e7eee7;
    border-radius: 16px;
    overflow: hidden;
}

.price-table {
    width: 100%;
    border-collapse: collapse;
}

.price-table th {
    background: #f4f8f4;
    color: #6c7a6e;
    text-align: left;
    padding: 15px 18px;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .6px;
}

.price-table td {
    padding: 15px 18px;
    border-top: 1px solid #edf1ed;
    font-size: 13px;
    color: #405346;
}

.price-table tr:hover td {
    background: #fbfdfb;
}

.price-value {
    font-weight: 800;
    color: #176b45 !important;
}

.price-empty {
    padding: 35px;
    text-align: center;
    color: #849087;
    font-size: 13px;
}

/* RESEARCH CALLOUT */

.research-banner {
    background: linear-gradient(120deg, #164d34, #26754a);
    border-radius: 20px;
    padding: 42px;
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 30px;
}

.research-banner h2 {
    color: white;
    font-size: 27px;
    margin: 10px 0;
}

.research-banner p {
    color: #d5e8d9;
    max-width: 650px;
    line-height: 1.8;
    font-size: 13px;
}

.research-banner .home-btn {
    background: white;
    color: #176b45 !important;
    flex-shrink: 0;
}

/* TRUST NOTE */

.home-note {
    background: #f4f8f4;
    border: 1px solid #e4eee4;
    border-radius: 12px;
    padding: 17px 20px;
    color: #718074;
    font-size: 12px;
    line-height: 1.8;
    margin-top: 25px;
}

/* RESPONSIVE */

@media (max-width: 1050px) {
    .home-hero {
        padding: 45px 35px;
    }

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .product-preview-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 760px) {
    .home-section {
        padding: 42px 0;
    }

    .home-hero {
        grid-template-columns: 1fr;
        padding: 38px 24px;
        gap: 15px;
    }

    .hero-content h1 {
        font-size: 39px;
    }

    .hero-visual {
        min-height: 260px;
    }

    .hero-circle {
        width: 205px;
        height: 205px;
        font-size: 90px;
    }

    .hero-data-card.top {
        right: 0;
    }

    .hero-data-card.bottom {
        left: 0;
    }

    .feature-grid {
        grid-template-columns: 1fr;
    }

    .home-section-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .research-banner {
        flex-direction: column;
        align-items: flex-start;
        padding: 30px 24px;
    }
}

@media (max-width: 480px) {
    .stats-grid {
        grid-template-columns: 1fr 1fr;
        gap: 9px;
    }

    .stat-card {
        padding: 13px;
        gap: 9px;
    }

    .stat-icon {
        width: 37px;
        height: 37px;
        font-size: 18px;
    }

    .stat-number {
        font-size: 21px;
    }

    .stat-label {
        font-size: 10px;
    }

    .product-preview-grid {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .home-product-image {
        height: 120px;
    }

    .home-product-info {
        padding: 12px;
    }

    .home-product-price {
        font-size: 16px;
    }

    .price-panel {
        overflow-x: auto;
    }

    .price-table {
        min-width: 520px;
    }

    .hero-content h1 {
        font-size: 34px;
    }

    .hero-data-card {
        min-width: 155px;
        padding: 11px;
    }

    .hero-data-value {
        font-size: 19px;
    }
}
</style>

<div class="homepage">

<div class="home-container">

    <!-- HERO SECTION -->
    <section class="home-hero">

        <div class="hero-content">

            <div class="home-eyebrow">
                Agricultural Price Intelligence
            </div>

            <h1>
                Know the Market.
                <span>Compare Prices.</span>
                Make Better Decisions.
            </h1>

            <p>
                Discover agricultural products, monitor market-price
                movements, and compare farm produce from different sellers
                and locations through one accessible platform.
            </p>

            <div class="hero-actions">

                <a class="home-btn home-btn-primary"
                   href="<?= e(BASE_URL) ?>/market.php">
                    Explore Market Prices →
                </a>

                <a class="home-btn home-btn-light"
                   href="<?= e(BASE_URL) ?>/products.php">
                    Compare Farm Products
                </a>

            </div>

        </div>

        <div class="hero-visual">

            <div class="hero-circle">🌾</div>

            <div class="hero-data-card top">
                <span class="hero-data-label">
                    Available Products
                </span>

                <div class="hero-data-value">
                    <?= number_format($stats['products']) ?>
                </div>
            </div>

            <div class="hero-data-card bottom">
                <span class="hero-data-label">
                    Recorded Price Data
                </span>

                <div class="hero-data-value">
                    <?= number_format($stats['prices']) ?>
                </div>
            </div>

        </div>

    </section>


    <!-- STATISTICS -->
    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon">🥬</div>
            <div>
                <div class="stat-number">
                    <?= number_format($stats['products']) ?>
                </div>
                <div class="stat-label">Available Products</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">📊</div>
            <div>
                <div class="stat-number">
                    <?= number_format($stats['prices']) ?>
                </div>
                <div class="stat-label">Market Price Records</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">👨‍🌾</div>
            <div>
                <div class="stat-number">
                    <?= number_format($stats['sellers']) ?>
                </div>
                <div class="stat-label">Active Product Sellers</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">🌱</div>
            <div>
                <div class="stat-number">
                    <?= number_format($stats['categories']) ?>
                </div>
                <div class="stat-label">Product Categories</div>
            </div>
        </div>

    </section>


    <!-- CORE RESEARCH FEATURES -->
    <section class="home-section">

        <div class="home-section-heading">
            <div>
                <div class="home-eyebrow">Core System Features</div>
                <h2>Everything You Need to Understand the Market</h2>
                <p>
                    Practical tools that support agricultural price
                    monitoring and product discovery.
                </p>
            </div>
        </div>

        <div class="feature-grid">

            <article class="feature-card">

                <div class="feature-icon">📈</div>

                <h3>Market Price Monitoring</h3>

                <p>
                    Explore recorded agricultural prices and review
                    historical price movements across available dates
                    and markets.
                </p>

                <a href="<?= e(BASE_URL) ?>/market.php">
                    Explore Market Prices →
                </a>

            </article>

            <article class="feature-card">

                <div class="feature-icon">⚖️</div>

                <h3>Agricultural Price Comparison</h3>

                <p>
                    Browse agricultural products and compare their
                    listed prices, quantities, sellers, and locations.
                </p>

                <a href="<?= e(BASE_URL) ?>/products.php">
                    Compare Products →
                </a>

            </article>

            <article class="feature-card">

                <div class="feature-icon">📑</div>

                <h3>Reports and Analytics</h3>

                <p>
                    Access available reports and data visualizations
                    to support a better understanding of agricultural
                    market information.
                </p>

                <a href="<?= e(BASE_URL) ?>/reports.php">
                    View Reports →
                </a>

            </article>

        </div>

    </section>


    <!-- FEATURED PRODUCTS -->
    <section class="home-section">

        <div class="home-section-heading">

            <div>
                <div class="home-eyebrow">Product Discovery</div>
                <h2>Explore Available Farm Products</h2>
                <p>
                    Discover available agricultural produce from
                    registered sellers.
                </p>
            </div>

            <a class="home-text-link"
               href="<?= e(BASE_URL) ?>/products.php">
                View All Products →
            </a>

        </div>

        <?php if (!empty($featuredProducts)): ?>

            <div class="product-preview-grid">

                <?php foreach ($featuredProducts as $product): ?>

                    <?php
                    $productName = $product['name'] ?? 'Farm Product';
                    $image = homeProductImage($product);
                    $price = (float) ($product['price'] ?? 0);
                    $seller = $product['seller_name'] ?? 'Registered Seller';
                    $location = $product['location'] ?? 'Location not specified';
                    $variety = trim((string) ($product['variety'] ?? ''));
                    $productId = (int) ($product['id'] ?? 0);
                    $productLink = $productId > 0
                        ? url('products.php?product=' . $productId) . '#product-' . $productId
                        : url('products.php');
                    $quantity = max(0, round((float) ($product['quantity'] ?? 0) - (float) ($product['reserved_quantity'] ?? 0), 2));
                    ?>

                    <article class="home-product-card">

                        <a class="home-product-image" href="<?= e($productLink) ?>" aria-label="View <?= e($productName) ?>">

                            <?php if ($image): ?>

                                <img
                                    src="<?= e($image) ?>"
                                    alt="<?= e($productName) ?>"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                <div class="home-product-placeholder">
                                    🌾
                                </div>

                            <?php endif; ?>

                        </a>

                        <div class="home-product-info">

                            <h3>
                                <a class="home-product-link" href="<?= e($productLink) ?>">
                                    <?= e($productName) ?>
                                    <?php if ($variety !== ''): ?>
                                        <span class="home-product-variety">(<?= e($variety) ?>)</span>
                                    <?php endif; ?>
                                </a>
                            </h3>

                            <div class="home-product-seller">
                                Seller: <?= e($seller) ?>
                            </div>

                            <div class="home-product-price">
                                ₱<?= number_format($price, 2) ?>
                            </div>

                            <div class="home-product-meta">
                                Available: <?= e(rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.')) ?> kg
                            </div>

                            <div class="home-product-meta">
                                📍 <?= e($location) ?>
                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="price-panel">
                <div class="price-empty">
                    No available products to display yet.
                </div>
            </div>

        <?php endif; ?>

    </section>


    <!-- RECENT MARKET PRICE RECORDS -->
    <section class="home-section">

        <div class="home-section-heading">

            <div>
                <div class="home-eyebrow">Market Information</div>
                <h2>Recent Market Price Records</h2>
                <p>
                    A quick look at the latest recorded market-price data.
                </p>
            </div>

            <a class="home-text-link"
               href="<?= e(BASE_URL) ?>/market.php">
                View Market Data →
            </a>

        </div>

        <div class="price-panel">

            <?php if (!empty($recentPrices)): ?>

                <table class="price-table">

                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Market / Location</th>
                            <th>Price</th>
                            <th>Recorded</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($recentPrices as $record): ?>

                            <?php
                            $recordProduct = $record['product_name']
                                ?? $record['name']
                                ?? 'Agricultural Product';

                            $recordLocation = $record['location']
                                ?? $record['market_location']
                                ?? 'Not specified';

                            $recordPrice = $record['price'] ?? 0;

                            $recordDate = $record['created_at']
                                ?? $record['date_recorded']
                                ?? null;
                            ?>

                            <tr>

                                <td>
                                    <strong><?= e($recordProduct) ?></strong>
                                </td>

                                <td><?= e($recordLocation) ?></td>

                                <td class="price-value">
                                    ₱<?= number_format((float) $recordPrice, 2) ?>
                                </td>

                                <td>
                                    <?= $recordDate
                                        ? e(date('M d, Y', strtotime($recordDate)))
                                        : '—'
                                    ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="price-empty">
                    No market-price records available yet.
                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- RESEARCH VALUE / CALL TO ACTION -->
    <section class="home-section">

        <div class="research-banner">

            <div>

                <div class="home-eyebrow" style="color:#c4e6cc;">
                    Smarter Agricultural Decisions
                </div>

                <h2>
                    Turn Agricultural Data Into Better Decisions.
                </h2>

                <p>
                    AgriHarvest Analytics brings together agricultural
                    product listings and market-price information to
                    help farmers and buyers make more informed decisions.
                </p>

            </div>

            <a class="home-btn"
               href="<?= e(BASE_URL) ?>/products.php">
                Start Exploring →
            </a>

        </div>

        <div class="home-note">
            <strong>Data Notice:</strong>
            Market prices and product information displayed by this
            platform depend on the records entered into the system.
            Data should be interpreted as recorded information and
            not automatically treated as official market quotations.
        </div>

    </section>


</div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
