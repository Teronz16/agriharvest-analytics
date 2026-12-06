
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/reservation_helpers.php';

// Release kg from unanswered reservations before listing products.
expire_stale_reservations();

$pageTitle = 'Farm Products';

$q = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');
$sort = trim($_GET['sort'] ?? 'newest');
$focusId = (int) ($_GET['product'] ?? 0); // product to highlight (from Market / Home links)

$allowedSorts = [
    'newest' => 'p.created_at DESC',
    'oldest' => 'p.created_at ASC',
    'price_low' => 'p.price ASC',
    'price_high' => 'p.price DESC',
    'name' => 'p.name ASC'
];

$orderBy = $allowedSorts[$sort] ?? $allowedSorts['newest'];

// FETCH PRODUCTS AND SELLER INFORMATION
$sql = "SELECT p.*, u.name AS seller_name,
               (SELECT COALESCE(SUM(rs.quantity), 0) FROM reservations rs WHERE rs.product_id = p.id AND rs.status = 'pending') AS pending_quantity
        FROM products p
        LEFT JOIN users u ON u.id = p.user_id
        WHERE p.status <> 'Unavailable'
        AND (p.quantity - p.reserved_quantity) > 0";

$params = [];

if ($q !== '') {
    $sql .= " AND (
        p.name LIKE ?
        OR p.description LIKE ?
        OR p.location LIKE ?
        OR u.name LIKE ?
    )";

    $search = "%{$q}%";

    $params = [
        $search,
        $search,
        $search,
        $search
    ];
}

if ($category !== '') {
    $sql .= " AND p.category = ?";
    $params[] = $category;
}

$sql .= " ORDER BY {$orderBy}";

try {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();

    $categories = db()->query(
        "SELECT DISTINCT category
         FROM products
         WHERE status <> 'Unavailable'
         AND category IS NOT NULL
         AND category <> ''
         ORDER BY category ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

} catch (Throwable $e) {
    $products = [];
    $categories = [];
}

// PRODUCT IMAGE HELPER
function agriProductImage(array $product): string
{
    $name = strtolower((string) ($product['name'] ?? ''));
    $category = strtolower((string) ($product['category'] ?? ''));

    // Same image lookup as market.php: images/products/<product-variety>.ext, then <product>.ext
    // Example: "Banana" + "Saba" -> images/products/banana-saba.jpg, then images/products/banana.jpg
    $variety = strtolower(trim((string) ($product['variety'] ?? '')));
    $slugs = [];
    if ($variety !== '') {
        $slugs[] = trim(preg_replace('/[^a-z0-9]+/', '-', $name . ' ' . $variety), '-');
    }
    $slugs[] = trim(preg_replace('/[^a-z0-9]+/', '-', $name), '-');

    foreach ($slugs as $slug) {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            if (file_exists(__DIR__ . '/images/products/' . $slug . '.' . $ext)) {
                return url('images/products/' . $slug . '.' . $ext);
            }
        }
    }

    // Not found there: use the older lookup (saved image, then assets/images/products/).
    $savedImage = '';

    foreach (['image', 'image_url', 'product_image', 'image_path'] as $key) {
        if (!empty($product[$key]) && is_string($product[$key])) {
            $savedImage = trim($product[$key]);
            break;
        }
    }

    if ($savedImage !== '') {
        if (
            preg_match('#^https?://#i', $savedImage) ||
            strpos($savedImage, 'assets/') === 0
        ) {
            return $savedImage;
        }

        if (
            strpos($savedImage, '/') === false &&
            strpos($savedImage, '\\') === false &&
            strpos($savedImage, '..') === false
        ) {
            return 'assets/images/products/' . $savedImage;
        }
    }

    $imageMap = [
        'coconut' => 'coconut.webp',
        'niyog' => 'cocont.webp',
        'rice' => 'bugas.jfif',
        'palay' => 'bugas.jfif',
        'corn' => 'corn.jfif',
        'mais' => 'corn.jfif',
        'banana' => 'banana.png',
        'saging' => 'banana.jpg',
        'mango' => 'mango.jpg',
        'mangga' => 'mango.jpg',
        'pineapple' => 'pineapple.jpg',
        'pinya' => 'pineapple.jpg',
        'vegetable' => 'vegetables.jpg',
        'vegetables' => 'vegetables.jpg',
        'gulay' => 'vegetables.jpg',
        'tomato' => 'tomato.webp',
        'kamatis' => 'tomato.webp',
        'cassava' => 'cassava.webp',
        'kamoteng kahoy' => 'cassava.webp',
        'sweet potato' => 'sweet-potato.jpg',
        'camote' => 'sweet-potato.jpg',
        'coffee' => 'coffee.jpg',
        'kape' => 'coffee.jpg',
        'durian' => 'durian.jpg',
        'fish' => 'fish.jpg',
        'isda' => 'fish.jpg',
        'egg' => 'eggs.jpg',
        'eggs' => 'eggs.jpg',
        'manok' => 'chicken.jpg',
        'chicken' => 'chicken.jpg',
        'durian' => 'durian.jfif',
        'watermelon' => 'watermelon.jpg',
    ];

    foreach ($imageMap as $keyword => $filename) {
        if (
            strpos($name, $keyword) !== false ||
            strpos($category, $keyword) !== false
        ) {
            return 'assets/images/products/' . $filename;
        }
    }

    return 'assets/images/products/default-product.jpg';
}

// CATEGORY URL HELPER
function productFilterUrl(array $changes = []): string
{
    $filters = [
        'q' => $GLOBALS['q'],
        'category' => $GLOBALS['category'],
        'sort' => $GLOBALS['sort']
    ];

    $filters = array_merge($filters, $changes);

    $filters = array_filter(
        $filters,
        static fn($value) => $value !== ''
    );

    return url('products.php') . '?' . http_build_query($filters);
}

require __DIR__ . '/includes/header.php';

$currentUser = current_user();
$currentUserId = (int) ($currentUser['id'] ?? 0);
?>

<style>
/* MARKETPLACE */
.products-page {
    max-width: 1500px;
    width: 100%;
    margin: 0 auto;
    padding: 20px 25px 55px;
    box-sizing: border-box;
}

.products-hero {
    padding: 25px 0 30px;
}

.products-eyebrow {
    color: #238747;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 1px;
    margin-bottom: 12px;
}

.products-hero h1 {
    color: #173d2b;
    font-size: clamp(30px, 4vw, 44px);
    margin-bottom: 12px;
}

.products-hero p {
    max-width: 720px;
    color: #718078;
    line-height: 1.7;
}

/* INFORMATION */
.marketplace-info {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 18px 20px;
    margin-bottom: 30px;
    background: #eef7ee;
    border: 1px solid #dcebdd;
    border-radius: 14px;
}

.marketplace-info-icon {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 45px;
    height: 45px;
    background: #dcefdc;
    border-radius: 12px;
    font-size: 23px;
}

.marketplace-info strong {
    display: block;
    color: #244e32;
    margin-bottom: 4px;
}

.marketplace-info p {
    margin: 0;
    color: #58735d;
    font-size: 13px;
    line-height: 1.5;
}

/* SECTION HEADING */
.products-section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 18px;
}

.products-section-heading h2 {
    margin: 0;
    color: #173d2b;
}

.products-count {
    color: #718078;
    font-size: 14px;
}

.products-count strong {
    color: #238747;
}

/* FILTER */
.products-filter {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) 200px 200px auto;
    gap: 12px;
    padding: 17px;
    margin-bottom: 24px;
    background: #fff;
    border: 1px solid #e2ebe4;
    border-radius: 14px;
}

.products-filter input,
.products-filter select {
    width: 100%;
    height: 46px;
    padding: 0 12px;
    border: 1px solid #d5ded8;
    border-radius: 8px;
    box-sizing: border-box;
    background: #fff;
}

.products-filter input:focus,
.products-filter select:focus {
    outline: none;
    border-color: #238747;
}

.products-filter-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

.products-filter-actions .btn {
    min-height: 46px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    white-space: nowrap;
}

/* CATEGORY */
.products-categories {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 28px;
}

.category-chip {
    display: inline-flex;
    align-items: center;
    padding: 9px 16px;
    border: 1px solid #e2ebe4;
    border-radius: 30px;
    background: #fff;
    color: #263d30;
    text-decoration: none;
    font-size: 13px;
    font-weight: 650;
    transition: .2s;
}

.category-chip:hover,
.category-chip.active {
    background: #238747;
    border-color: #238747;
    color: #fff;
}

/* PRODUCT GRID */
.products-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 22px;
}

.product-card {
    display: flex;
    flex-direction: column;
    min-width: 0;
    overflow: hidden;
    background: #fff;
    border: 1px solid #e2ebe4;
    border-radius: 16px;
    box-shadow: 0 4px 15px rgba(20,50,30,.045);
    transition: .25s;
}

.product-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 28px rgba(20,50,30,.10);
}

/* IMAGE */
.product-image-wrap {
    position: relative;
    width: 100%;
    height: 205px;
    overflow: hidden;
    background: #edf3ec;
}

.product-image {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .4s;
}

.product-card:hover .product-image {
    transform: scale(1.05);
}

.product-status {
    position: absolute;
    top: 12px;
    right: 12px;
    padding: 6px 11px;
    background: #e4f6e8;
    color: #246c3a;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 800;
}

/* CARD BODY */
.product-card-body {
    display: flex;
    flex: 1;
    flex-direction: column;
    padding: 18px;
}

.product-category {
    display: inline-block;
    margin-bottom: 8px;
    color: #238747;
    font-size: 12px;
    font-weight: 800;
    text-transform: uppercase;
}

.product-card-body h3 {
    margin: 0 0 9px;
    color: #173d2b;
    font-size: 18px;
    overflow-wrap: anywhere;
}

.product-location {
    display: flex;
    gap: 7px;
    margin-bottom: 13px;
    color: #718078;
    font-size: 13px;
}

.product-price-row {
    display: flex;
    align-items: baseline;
    flex-wrap: wrap;
    gap: 5px;
    padding: 13px 0;
    margin-bottom: 12px;
    border-top: 1px solid #e6eee7;
    border-bottom: 1px solid #e6eee7;
}

.product-price {
    color: #238747;
    font-size: 24px;
    font-weight: 850;
}

.product-unit {
    color: #718078;
    font-size: 13px;
}

.product-description {
    display: -webkit-box;
    min-height: 42px;
    overflow: hidden;
    margin: 0 0 14px;
    color: #718078;
    font-size: 13px;
    line-height: 1.6;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
}

/* QUANTITY */
.product-quantity {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 11px;
    margin-bottom: 15px;
    background: #f4f8f3;
    border-radius: 9px;
    color: #627367;
    font-size: 12px;
}

.product-quantity strong {
    color: #173d2b;
    text-align: right;
}

/* SELLER */
.product-seller {
    display: flex;
    align-items: center;
    gap: 9px;
    padding-bottom: 15px;
    margin-top: auto;
}

.product-seller-avatar {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 35px;
    height: 35px;
    background: #e8f3e8;
    color: #238747;
    border-radius: 50%;
    font-weight: 800;
}

.product-seller-info small {
    display: block;
    margin-bottom: 2px;
    color: #718078;
    font-size: 11px;
}

.product-seller-info strong {
    display: block;
    color: #263d30;
    font-size: 13px;
}

/* BUTTON */
.product-card-action {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    min-height: 44px;
    box-sizing: border-box;
    text-decoration: none;
    font-size: 13px;
    font-weight: 750;
}

/* EMPTY */
.products-empty {
    padding: 60px 20px;
    background: #fff;
    border: 1px solid #e2ebe4;
    border-radius: 17px;
    text-align: center;
}

.products-empty-icon {
    font-size: 42px;
    margin-bottom: 15px;
}

.products-empty h2 {
    color: #173d2b;
    margin-bottom: 9px;
}

.products-empty p {
    color: #718078;
    margin-bottom: 20px;
}

/* RESPONSIVE */
@media (max-width: 1200px) {
    .products-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .products-filter {
        grid-template-columns: 1fr 1fr;
    }
}

@media (max-width: 850px) {
    .products-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .products-filter {
        grid-template-columns: 1fr 1fr;
    }

    .products-search {
        grid-column: 1 / -1;
    }

    .products-filter-actions {
        grid-column: 1 / -1;
    }
}

@media (max-width: 560px) {
    .products-page {
        padding: 10px 13px 35px;
    }

    .products-grid {
        grid-template-columns: 1fr;
    }

    .product-image-wrap {
        height: 230px;
    }

    .products-filter {
        grid-template-columns: 1fr;
    }

    .products-search,
    .products-filter-actions {
        grid-column: auto;
    }

    .products-filter-actions {
        display: grid;
        grid-template-columns: 1fr auto;
    }

    .products-section-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}

/* RESERVATION */
.product-card.is-focused { border-color: #238747; box-shadow: 0 0 0 3px rgba(35,135,71,.28), 0 14px 30px rgba(30,70,40,.15); animation: focusPulse 1.6s ease-out 2; }
@keyframes focusPulse { 0% { box-shadow: 0 0 0 0 rgba(35,135,71,.55); } 100% { box-shadow: 0 0 0 14px rgba(35,135,71,0); } }
.product-card { scroll-margin-top: 100px; }
.product-variety { font-size: 0.8em; font-weight: 600; color: #627367; }
.product-badge-harvest {
    display: inline-block;
    margin: 0 0 8px 6px;
    padding: 3px 9px;
    background: #fff4d6;
    color: #8a6100;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 800;
}
.product-availability { margin-bottom: 15px; padding: 11px; background: #f4f8f3; border-radius: 9px; color: #627367; font-size: 12px; }
.product-availability-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.product-availability strong { color: #173d2b; }
.availability-bar { height: 7px; margin-top: 8px; background: #dcebdd; border-radius: 10px; overflow: hidden; }
.availability-bar span { display: block; height: 100%; background: #238747; border-radius: 10px; }
.availability-note { margin-top: 6px; font-size: 11px; color: #8a6100; }
.reserve-box { margin-top: 10px; border: 1px solid #dcebdd; border-radius: 9px; background: #fbfdfb; }
.reserve-box summary { cursor: pointer; padding: 11px; text-align: center; font-size: 13px; font-weight: 750; color: #238747; list-style: none; }
.reserve-box summary::-webkit-details-marker { display: none; }
.reserve-box[open] summary { border-bottom: 1px solid #dcebdd; }
.reserve-form { display: grid; gap: 8px; padding: 11px; }
.reserve-form label { font-size: 11px; font-weight: 700; color: #627367; }
.reserve-form input { width: 100%; height: 38px; padding: 0 10px; border: 1px solid #d5ded8; border-radius: 8px; box-sizing: border-box; font-size: 13px; }
.reserve-form small { color: #718078; font-size: 11px; }
</style>

<div class="products-page">

    <!-- INTRO -->
    <section class="products-hero">

        <div class="products-eyebrow">
            🌱 AGRICULTURAL MARKETPLACE
        </div>

        <h1>Explore Farm Products</h1>

        <p>
            Discover agricultural products from local farmers and sellers.
            Compare prices, check available quantities, and connect
            directly with product owners.
        </p>

    </section>

    <!-- INFORMATION -->
    <section class="marketplace-info">

        <div class="marketplace-info-icon">🌾</div>

        <div>
            <strong>Discover. Compare. Connect.</strong>

            <p>
                Find agricultural products, compare seller prices,
                and communicate with sellers before making a purchase.
            </p>
        </div>

    </section>

    <!-- SECTION HEADING -->
    <div class="products-section-heading">

        <h2>Available Agricultural Products</h2>

        <div class="products-count">
            Showing
            <strong><?= count($products) ?></strong>
            <?= count($products) === 1 ? 'product' : 'products' ?>
        </div>

    </div>

    <!-- SEARCH AND FILTER -->
    <form class="products-filter" method="get">

        <div class="products-search">

            <input
                type="search"
                name="q"
                placeholder="Search products, sellers, or locations..."
                aria-label="Search agricultural products"
                value="<?= e($q) ?>"
            >

        </div>

        <select name="category" aria-label="Filter by category">

            <option value="">All Categories</option>

            <?php foreach ($categories as $item): ?>

                <option
                    value="<?= e($item) ?>"
                    <?= $category === $item ? 'selected' : '' ?>
                >
                    <?= e($item) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <select name="sort" aria-label="Sort products">

            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>
                Newest First
            </option>

            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>
                Oldest First
            </option>

            <option value="price_low" <?= $sort === 'price_low' ? 'selected' : '' ?>>
                Price: Lowest First
            </option>

            <option value="price_high" <?= $sort === 'price_high' ? 'selected' : '' ?>>
                Price: Highest First
            </option>

            <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>
                Product Name: A-Z
            </option>

        </select>

        <div class="products-filter-actions">

            <button type="submit" class="btn">
                Search
            </button>

            <?php if ($q !== '' || $category !== '' || $sort !== 'newest'): ?>

                <a href="<?= e(url('products.php')) ?>" class="btn outline">
                    Reset
                </a>

            <?php endif; ?>

        </div>

    </form>

    <!-- CATEGORY SHORTCUTS -->
    <div class="products-categories">

        <a
            href="<?= e(productFilterUrl(['category' => ''])) ?>"
            class="category-chip <?= $category === '' ? 'active' : '' ?>"
        >
            All Products
        </a>

        <?php foreach ($categories as $item): ?>

            <a
                href="<?= e(productFilterUrl(['category' => $item])) ?>"
                class="category-chip <?= $category === $item ? 'active' : '' ?>"
            >
                <?= e($item) ?>
            </a>

        <?php endforeach; ?>

    </div>

    <!-- PRODUCT LIST -->
    <?php if (!$products): ?>

        <section class="products-empty">

            <div class="products-empty-icon">🌾</div>

            <h2>No Products Found</h2>

            <p>
                We couldn't find any products matching your search.
                Try another product name, seller, location, or category.
            </p>

            <a href="<?= e(url('products.php')) ?>" class="btn secondary">
                View All Products
            </a>

        </section>

    <?php else: ?>

        <section class="products-grid">

            <?php foreach ($products as $product): ?>

                <?php
                $image = agriProductImage($product);

                $productName = (string) ($product['name'] ?? 'Farm Product');
                $categoryName = (string) ($product['category'] ?? 'Produce');
                $location = trim((string) ($product['location'] ?? ''));
                $description = trim((string) ($product['description'] ?? ''));
                $unit = trim((string) ($product['unit'] ?? 'unit'));

                $sellerName = trim((string) ($product['seller_name'] ?? ''));

                if ($sellerName === '') {
                    $sellerName = 'Farm Seller';
                }

                $quantity = $product['quantity'] ?? null;
                $reserved = (float) ($product['reserved_quantity'] ?? 0);
                $totalQty = (float) ($product['quantity'] ?? 0);
                $availableQty = reservation_available($product);
                $pendingKg = min($reserved, (float) ($product['pending_quantity'] ?? 0));
                $confirmedKg = max(0, $reserved - $pendingKg);
                $reservedPct = $totalQty > 0 ? min(100, round(($reserved / $totalQty) * 100)) : 0;
                $isPreHarvest = ($product['listing_type'] ?? 'ready') === 'pre_harvest';
                $harvestDate = $product['expected_harvest_date'] ?? null;
                $fmtKg = static fn($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
                $status = (string) ($product['status'] ?? 'Available');

                $sellerInitial = strtoupper(
                    substr($sellerName, 0, 1)
                );

                $productId = (int) ($product['id'] ?? 0);
                $sellerId = (int) ($product['user_id'] ?? 0);

                // Prevent a seller from contacting themselves.
                $isOwnProduct = $currentUserId > 0 &&
                    $currentUserId === $sellerId;
                ?>

                <article class="product-card<?= $focusId === (int) $productId ? ' is-focused' : '' ?>" id="product-<?= (int) $productId ?>">

                    <!-- IMAGE -->
                    <div class="product-image-wrap">

                        <img
                            class="product-image"
                            src="<?= e($image) ?>"
                            alt="<?= e($productName . ' - ' . $categoryName) ?>"
                            loading="lazy"
                            onerror="this.onerror=null;this.src='<?= e(url('assets/images/products/default-product.jpg')) ?>';"
                        >

                        <span class="product-status">
                            <?= e($status) ?>
                        </span>

                    </div>

                    <!-- DETAILS -->
                    <div class="product-card-body">

                        <span class="product-category">
                            <?= e($categoryName) ?>
                        </span>

                        <?php if ($isPreHarvest): ?>
                            <span class="product-badge-harvest">
                                Pre-harvest<?= $harvestDate ? ' · ' . e(date('M j', strtotime($harvestDate))) : '' ?>
                            </span>
                        <?php endif; ?>

                        <h3>
                            <?= e($productName) ?>
                            <?php if (!empty($product['variety'])): ?>
                                <span class="product-variety">(<?= e($product['variety']) ?>)</span>
                            <?php endif; ?>
                        </h3>

                        <div class="product-location">
                            <span>📍</span>

                            <span>
                                <?= e(
                                    $location !== ''
                                        ? $location
                                        : 'Location not specified'
                                ) ?>
                            </span>
                        </div>

                        <!-- PRICE -->
                        <div class="product-price-row">

                            <span class="product-price">
                                <?= money($product['price']) ?>
                            </span>

                            <span class="product-unit">
                                / <?= e($unit) ?>
                            </span>

                        </div>

                        <!-- DESCRIPTION -->
                        <p class="product-description">
                            <?= e(
                                $description !== ''
                                    ? $description
                                    : 'Contact the seller for more information about this agricultural product.'
                            ) ?>
                        </p>

                        <!-- QUANTITY / AVAILABILITY -->
                        <div class="product-availability">
                            <div class="product-availability-top">
                                <span>Available</span>
                                <strong><?= e($fmtKg($availableQty)) ?> kg <small>of <?= e($fmtKg($totalQty)) ?> kg</small></strong>
                            </div>
                            <?php if ($reserved > 0): ?>
                                <div class="availability-bar"><span style="width: <?= (int) $reservedPct ?>%"></span></div>
                                <div class="availability-note">
                                    <?= $confirmedKg > 0 ? e($fmtKg($confirmedKg)) . ' kg reserved' : '' ?>
                                    <?= $confirmedKg > 0 && $pendingKg > 0 ? ' · ' : '' ?>
                                    <?= $pendingKg > 0 ? e($fmtKg($pendingKg)) . ' kg pending approval' : '' ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- SELLER -->
                        <div class="product-seller">

                            <div class="product-seller-avatar">
                                <?= e($sellerInitial) ?>
                            </div>

                            <div class="product-seller-info">

                                <small>Listed by</small>

                                <strong><?= e($sellerName) ?></strong>

                            </div>

                        </div>

                        <!-- CONTACT SELLER -->
                        <?php if ($isOwnProduct): ?>

                            <span class="btn secondary product-card-action">
                                Your Product
                            </span>

                        <?php elseif ($sellerId <= 0): ?>

                            <span class="btn secondary product-card-action">
                                Demo listing
                            </span>

                        <?php elseif (($currentUser['role'] ?? '') === 'admin'): ?>

                            <span class="btn secondary product-card-action">
                                Admin view
                            </span>

                        <?php elseif ($currentUser): ?>

                            <a
                                class="btn product-card-action"
                                href="<?= e(url('message.php?product_id=' . $productId)) ?>"
                            >
                                Message Seller →
                            </a>

                            <details class="reserve-box">
                                <summary>Reserve kg</summary>
                                <form class="reserve-form" method="POST" action="<?= e(url('reserve.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="product_id" value="<?= $productId ?>">

                                    <label for="rq<?= $productId ?>">How many kg? (max <?= e($fmtKg($availableQty)) ?>)</label>
                                    <input id="rq<?= $productId ?>" type="number" name="quantity" min="0.01" max="<?= e($availableQty) ?>" step="0.01" required>

                                    <label for="rd<?= $productId ?>">Meet-up date (optional)</label>
                                    <input id="rd<?= $productId ?>" type="date" name="meetup_date" min="<?= e($isPreHarvest && $harvestDate && $harvestDate > date('Y-m-d') ? $harvestDate : date('Y-m-d')) ?>">

                                    <label for="rl<?= $productId ?>">Meet-up place (optional)</label>
                                    <input id="rl<?= $productId ?>" type="text" name="meetup_location" maxlength="255" placeholder="e.g. Mati City public market">

                                    <button type="submit" class="btn">Confirm Reservation</button>
                                    <small>Held for you until the seller answers (<?= (int) RESERVATION_HOLD_HOURS ?> hrs max).</small>
                                </form>
                            </details>

                        <?php else: ?>

                            <a
                                class="btn secondary product-card-action"
                                href="<?= e(url('login.php')) ?>"
                            >
                                Sign In to Message Seller →
                            </a>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </section>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
