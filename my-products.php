<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mindanao_catalog.php';
require_once __DIR__ . '/includes/reservation_helpers.php';

require_login();
verify_csrf();

// Make sure the products table has the "variety" column.
mindanao_ensure_variety_column(db());

expire_stale_reservations();

$user = current_user();
$userId = (int) $user['id'];

// Admins use the separate admin product management page.
if (($user['role'] ?? '') === 'admin') {
    redirect('admin/products.php');
}

$errors = [];

// Handle form submissions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    // DELETE PRODUCT
    if ($action === 'delete') {

        $id = (int) ($_POST['id'] ?? 0);

        $activeRes = 0;
        if ($id > 0) {
            $chk = db()->prepare("SELECT COUNT(*) FROM reservations WHERE product_id = ? AND seller_id = ? AND status IN ('pending','confirmed')");
            $chk->execute([$id, $userId]);
            $activeRes = (int) $chk->fetchColumn();
        }

        if ($activeRes > 0) {
            flash('error', 'This product has active reservations. Complete or cancel them first.');
        } elseif ($id > 0) {
            $stmt = db()->prepare(
                'DELETE FROM products
                 WHERE id = ? AND user_id = ?'
            );

            $stmt->execute([$id, $userId]);

            if ($stmt->rowCount() > 0) {
                flash('success', 'Your product listing has been deleted.');
            } else {
                flash('error', 'Product not found or you do not own this listing.');
            }
        } else {
            flash('error', 'Invalid product.');
        }

        redirect('my-products.php');
    }

    // ADD OR UPDATE PRODUCT
    if ($action === 'save') {

        $id = (int) ($_POST['id'] ?? 0);

        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $location = trim($_POST['location'] ?? '');

        // Prices are always per kilogram.
        $unit = 'kg';

        // Existing listing (used to keep older, non-catalog values when editing).
        $existing = null;
        if ($id > 0) {
            $existingStmt = db()->prepare(
                'SELECT name, category, location, variety FROM products WHERE id = ? AND user_id = ? LIMIT 1'
            );
            $existingStmt->execute([$id, $userId]);
            $existing = $existingStmt->fetch() ?: null;
        }

        // The category is decided by the selected product, never typed by the user.
        $catalogName = mindanao_product_name($name);
        if ($catalogName !== null) {
            $name = $catalogName;
            $category = mindanao_product_category($name);
        } elseif ($existing && strcasecmp($existing['name'], $name) === 0) {
            $category = $existing['category']; // older listing, keep as is
        } else {
            $category = '';
        }

        // Variety must belong to the selected product (or be an older saved value).
        $variety = trim($_POST['variety'] ?? '');
        if ($variety !== '') {
            $catalogVariety = mindanao_variety_name($name, $variety);
            if ($catalogVariety !== null) {
                $variety = $catalogVariety;
            } elseif (!($existing && strcasecmp((string) $existing['variety'], $variety) === 0)) {
                $errors[] = 'Please select a valid variety for the chosen product.';
            }
        }

        $quantity = filter_var(
            $_POST['quantity'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $price = filter_var(
            $_POST['price'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $status = $_POST['status'] ?? 'Available';

        $listingType = $_POST['listing_type'] ?? 'ready';
        if (!in_array($listingType, ['ready', 'pre_harvest'], true)) {
            $listingType = 'ready';
        }
        $harvestDate = trim((string) ($_POST['expected_harvest_date'] ?? ''));
        if ($listingType === 'ready') {
            $harvestDate = '';
        } elseif ($harvestDate !== '') {
            $hd = DateTime::createFromFormat('Y-m-d', $harvestDate);
            if (!$hd || $hd->format('Y-m-d') !== $harvestDate) {
                $errors[] = 'Enter a valid expected harvest date.';
            }
        } else {
            $errors[] = 'Pre-harvest listings need an expected harvest date.';
        }
        $harvestDate = $harvestDate !== '' ? $harvestDate : null;

        $validStatuses = [
            'Available',
            'Limited',
            'Unavailable'
        ];

        // VALIDATION
        if ($name === '') {
            $errors[] = 'Please select a product from the list.';
        }

        if ($category === '') {
            $errors[] = 'Please select a product from the list so its category can be identified.';
        }

        if ($location === '') {
            $errors[] = 'Please select the product location.';
        } elseif (
            !in_array($location, mindanao_locations(), true) &&
            !($existing && $existing['location'] === $location)
        ) {
            $errors[] = 'Please select a valid Mindanao location.';
        }

        if ($unit === '') {
            $errors[] = 'Product unit is required.';
        }

        if ($quantity === false || $quantity < 0) {
            $errors[] = 'Enter a valid product quantity.';
        }

        if ($id > 0 && $quantity !== false) {
            $rs = db()->prepare('SELECT reserved_quantity FROM products WHERE id = ? AND user_id = ?');
            $rs->execute([$id, $userId]);
            $heldKg = (float) $rs->fetchColumn();
            if ($quantity < $heldKg) {
                $errors[] = 'Quantity cannot be lower than the ' . rtrim(rtrim(number_format($heldKg, 2, '.', ''), '0'), '.') . ' kg already reserved.';
            }
        }

        if ($price === false || $price < 0) {
            $errors[] = 'Enter a valid product price.';
        }

        if (!in_array($status, $validStatuses, true)) {
            $errors[] = 'Invalid product availability status.';
        }

        if (!$errors) {

            if ($id > 0) {

                // UPDATE ONLY THE LOGGED-IN USER'S PRODUCT.
                $stmt = db()->prepare(
                    'UPDATE products
                     SET name = ?,
                         variety = ?,
                         category = ?,
                         description = ?,
                         unit = ?,
                         quantity = ?,
                         price = ?,
                         location = ?,
                         status = ?,
                         listing_type = ?,
                         expected_harvest_date = ?
                     WHERE id = ? AND user_id = ?'
                );

                $stmt->execute([
                    $name,
                    $variety,
                    $category,
                    $description,
                    $unit,
                    $quantity,
                    $price,
                    $location,
                    $status,
                    $listingType,
                    $harvestDate,
                    $id,
                    $userId
                ]);

                if ($stmt->rowCount() > 0) {
                    flash('success', 'Your product has been updated.');
                } else {
                    // Check whether the product exists and belongs to this user.
                    $check = db()->prepare(
                        'SELECT id FROM products WHERE id = ? AND user_id = ?'
                    );

                    $check->execute([$id, $userId]);

                    if (!$check->fetch()) {
                        flash('error', 'Product not found or you do not own this listing.');
                    } else {
                        flash('success', 'No changes were made to your product.');
                    }
                }

            } else {

                // ADD NEW PRODUCT WITH THE CURRENT USER AS OWNER.
                $stmt = db()->prepare(
                    'INSERT INTO products
                    (
                        user_id,
                        name,
                        variety,
                        category,
                        description,
                        unit,
                        quantity,
                        price,
                        location,
                        status,
                        listing_type,
                        expected_harvest_date
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );

                $stmt->execute([
                    $userId,
                    $name,
                    $variety,
                    $category,
                    $description,
                    $unit,
                    $quantity,
                    $price,
                    $location,
                    $status,
                    $listingType,
                    $harvestDate
                ]);

                flash('success', 'Your product listing has been added successfully.');
            }

            redirect('my-products.php');
        }
    }
}

// LOAD PRODUCT FOR EDITING.
$edit = null;

if (isset($_GET['edit'])) {

    $editId = (int) $_GET['edit'];

    $stmt = db()->prepare(
        'SELECT *
         FROM products
         WHERE id = ? AND user_id = ?
         LIMIT 1'
    );

    $stmt->execute([$editId, $userId]);

    $edit = $stmt->fetch() ?: null;

    if (!$edit) {
        flash('error', 'Product not found or you do not own this listing.');
        redirect('my-products.php');
    }
}

// LOAD ONLY THE CURRENT USER'S PRODUCTS.
$stmt = db()->prepare(
    'SELECT *
     FROM products
     WHERE user_id = ?
     ORDER BY created_at DESC'
);

$stmt->execute([$userId]);

$rows = $stmt->fetchAll();

// Values used by the product selector.
$selectedName = trim($edit['name'] ?? ($_POST['name'] ?? ''));
$selectedCategory = mindanao_product_category($selectedName) ?? '';
$legacyName = '';
$legacyCategory = '';

// Older listings whose name is not in the catalog stay selectable while editing.
if ($edit && $selectedName !== '' && mindanao_product_category($selectedName) === null) {
    $legacyName = $selectedName;
    $legacyCategory = (string) ($edit['category'] ?? '');
    $selectedCategory = $legacyCategory;
}

$selectedVariety = trim($edit['variety'] ?? ($_POST['variety'] ?? ''));
$varietyMap = mindanao_varieties();

$pageTitle = 'My Product Listings';

require __DIR__ . '/includes/header.php';
?>

<style>
.seller-heading {
    margin-bottom: 25px;
}

.seller-heading h1 {
    color: #173d2b;
    margin-bottom: 8px;
}

.seller-heading p {
    color: #718078;
}

.seller-layout {
    display: grid;
    grid-template-columns: minmax(300px, 0.9fr) minmax(0, 1.4fr);
    gap: 22px;
    align-items: start;
}

.seller-panel {
    background: #ffffff;
    border: 1px solid #e2ebe4;
    border-radius: 15px;
    padding: 24px;
}

.seller-panel h2 {
    color: #173d2b;
    margin-bottom: 20px;
}

.seller-form-group {
    margin-bottom: 17px;
}

.seller-form-group label {
    display: block;
    font-weight: 600;
    color: #374151;
    margin-bottom: 8px;
}

.seller-form-group input,
.seller-form-group select,
.seller-form-group textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d5ded8;
    border-radius: 8px;
    font-size: 14px;
    box-sizing: border-box;
}

.seller-form-group input:focus,
.seller-form-group select:focus,
.seller-form-group textarea:focus {
    outline: none;
    border-color: #238747;
    box-shadow: 0 0 0 3px rgba(35,135,71,0.1);
}

.seller-form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}

.seller-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 20px;
}

.seller-alert {
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 15px;
    font-size: 14px;
}

.seller-alert.error {
    background: #fee2e2;
    color: #991b1b;
}

.seller-table-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
}

.seller-table-heading h2 {
    margin: 0;
}

.seller-count {
    background: #e8f5ec;
    color: #176b35;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
}

.seller-product-name {
    font-weight: 700;
    color: #173d2b;
}

.seller-product-category {
    display: block;
    color: #718078;
    font-size: 12px;
    margin-top: 4px;
}

.seller-status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
    background: #edf4ef;
    color: #315b3e;
}

.seller-inline-form {
    display: inline;
}

.seller-small-btn {
    padding: 7px 10px;
    font-size: 12px;
}

.seller-empty {
    text-align: center;
    padding: 35px 15px;
    color: #718078;
}

.seller-empty-icon {
    font-size: 35px;
    margin-bottom: 10px;
}

@media (max-width: 850px) {
    .seller-layout {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 550px) {
    .seller-form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .seller-panel {
        padding: 18px;
    }
}

/* =========================================
   MY PRODUCTS - DESIGN IMPROVEMENTS
========================================= */

/* PAGE CONTAINER */

.page-shell {
    width: 100%;
    max-width: 1250px;
    min-height: 70vh;
    margin: 0 auto;
    padding: 35px 25px;
}

/* PAGE HEADING */

.seller-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 30px;
}

.seller-heading .eyebrow {
    color: #238747;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 8px;
}

.seller-heading h1 {
    color: #173d2b;
    font-size: 30px;
    font-weight: 800;
    margin-bottom: 8px;
}

.seller-heading p {
    color: #718078;
    font-size: 15px;
    line-height: 1.6;
}

/* BUTTONS */

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #176b43;
    color: #ffffff;
    border: 1px solid #176b43;
    padding: 11px 18px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    transition: 0.2s ease;
}

.btn:hover {
    background: #238b54;
    border-color: #238b54;
}

.btn.secondary {
    background: #ffffff;
    color: #176b43;
    border: 1px solid #cfe2d4;
}

.btn.secondary:hover {
    background: #edf6ef;
}

.btn.danger {
    background: #dc4545;
    border-color: #dc4545;
    color: #ffffff;
}

.btn.danger:hover {
    background: #b92e2e;
}

/* SELLER LAYOUT */

.seller-layout {
    display: grid;
    grid-template-columns: minmax(300px, 0.9fr) minmax(0, 1.4fr);
    gap: 22px;
    align-items: start;
}

/* PANELS */

.seller-panel {
    background: #ffffff;
    border: 1px solid #e2ebe4;
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 3px 12px rgba(23, 61, 43, 0.04);
}

.seller-panel h2 {
    color: #173d2b;
    font-size: 20px;
    font-weight: 800;
    margin-bottom: 22px;
}

/* FORM */

.seller-form-group label {
    color: #173d2b;
    font-size: 14px;
    font-weight: 600;
}

.seller-form-group input,
.seller-form-group select,
.seller-form-group textarea {
    background: #ffffff;
    color: #263b2e;
    border: 1px solid #d5e2d8;
    border-radius: 9px;
    transition: 0.2s ease;
}

.seller-form-group input:focus,
.seller-form-group select:focus,
.seller-form-group textarea:focus {
    border-color: #238747;
    box-shadow: 0 0 0 3px rgba(35, 135, 71, 0.10);
    outline: none;
}

.seller-form-group input::placeholder,
.seller-form-group textarea::placeholder {
    color: #9aa79e;
}

/* PRODUCT COUNT */

.seller-count {
    background: #e8f5ec;
    color: #176b35;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

/* PRODUCT TABLE */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

.table-wrap table {
    width: 100%;
    border-collapse: collapse;
}

.table-wrap th {
    background: #edf6ef;
    color: #173d2b;
    padding: 13px;
    font-size: 12px;
    text-align: left;
}

.table-wrap td {
    padding: 14px 12px;
    color: #52665a;
    font-size: 13px;
    border-bottom: 1px solid #edf1ed;
}

.table-wrap tr:hover td {
    background: #f8fbf8;
}

/* PRODUCT STATUS */

.seller-status {
    background: #e8f5ec;
    color: #176b35;
    padding: 6px 10px;
    border-radius: 20px;
    font-weight: 600;
}

/* EMPTY LISTING */

.seller-empty {
    padding: 45px 15px;
    text-align: center;
    color: #718078;
}

.seller-empty-icon {
    width: 55px;
    height: 55px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
    background: #e9f5ec;
    border-radius: 15px;
    font-size: 30px;
}

.seller-empty h3 {
    color: #173d2b;
    margin-bottom: 8px;
    font-size: 18px;
}

.seller-empty p {
    font-size: 14px;
    line-height: 1.6;
}

/* RESPONSIVE */

@media (max-width: 850px) {
    .seller-layout {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 650px) {
    .page-shell {
        padding: 25px 16px;
    }

    .seller-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .seller-heading h1 {
        font-size: 25px;
    }

    .seller-panel {
        padding: 18px;
    }
}

@media (max-width: 480px) {
    .seller-form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .seller-actions {
        flex-direction: column;
    }

    .seller-actions .btn {
        width: 100%;
    }
}


/* Read-only auto-filled fields */
.seller-form-group input.seller-readonly {
    background: #f1f6f2;
    color: #315b3e;
    font-weight: 600;
    cursor: default;
}

.seller-form-group select {
    background: #ffffff;
}

.seller-hint {
    display: block;
    margin-top: 6px;
    font-size: 12px;
    color: #718078;
}
</style>

<div class="page-heading seller-heading">
    <div>
        <div class="eyebrow">My workspace</div>

        <h1>My Product Listings</h1>

        <p>
            Add agricultural products, update your listings,
            and manage your available products.
        </p>
    </div>

    <a class="btn secondary" href="<?= e(url('products.php')) ?>">
        View Marketplace
    </a>
</div>

<?php foreach ($errors as $error): ?>
    <div class="seller-alert error">
        <?= e($error) ?>
    </div>
<?php endforeach; ?>

<div class="seller-layout">

    <!-- PRODUCT FORM -->
    <div class="seller-panel">

        <h2>
            <?= $edit ? 'Edit Product' : 'Add New Product' ?>
        </h2>

        <form method="POST">

            <?= csrf_field() ?>

            <input type="hidden" name="action" value="save">

            <input
                type="hidden"
                name="id"
                value="<?= (int) ($edit['id'] ?? 0) ?>"
            >

            <div class="seller-form-group">
                <label for="name">Product Name *</label>

                <select id="name" name="name" required>
                    <option value="">Select a product...</option>

                    <?php foreach (mindanao_catalog() as $catName => $catItems): ?>
                        <optgroup label="<?= e($catName) ?>">
                            <?php foreach ($catItems as $item): ?>
                                <option
                                    value="<?= e($item) ?>"
                                    data-category="<?= e($catName) ?>"
                                    <?= strcasecmp($item, $selectedName) === 0 ? 'selected' : '' ?>
                                >
                                    <?= e($item) ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>

                    <?php if ($legacyName !== ''): ?>
                        <optgroup label="Your current listing">
                            <option
                                value="<?= e($legacyName) ?>"
                                data-category="<?= e($legacyCategory) ?>"
                                selected
                            >
                                <?= e($legacyName) ?>
                            </option>
                        </optgroup>
                    <?php endif; ?>
                </select>
            </div>

            <div class="seller-form-group">
                <label for="category_display">Category</label>

                <input
                    id="category_display"
                    type="text"
                    class="seller-readonly"
                    readonly
                    tabindex="-1"
                    placeholder="Automatically filled when you select a product"
                    value="<?= e($selectedCategory) ?>"
                >
            </div>

            <div class="seller-form-group" id="variety_group" style="display:none">
                <label for="variety">Variety</label>

                <select id="variety" name="variety" disabled>
                    <option value="">Not specified</option>
                </select>

                <span class="seller-hint">Optional. Prices are compared per variety in Market Prices.</span>
            </div>

            <div class="seller-form-group">
                <label>Unit</label>

                <input
                    type="text"
                    class="seller-readonly"
                    readonly
                    tabindex="-1"
                    value="Per kilogram (kg)"
                >

                <input type="hidden" name="unit" value="kg">
            </div>

            <div class="seller-form-row">

                <div class="seller-form-group">
                    <label for="quantity">Quantity (kg) *</label>

                    <input
                        id="quantity"
                        type="number"
                        name="quantity"
                        min="0"
                        step="0.01"
                        required
                        value="<?= e($edit['quantity'] ?? ($_POST['quantity'] ?? '0')) ?>"
                    >
                </div>

                <div class="seller-form-group">
                    <label for="price">Price per kg (₱) *</label>

                    <input
                        id="price"
                        type="number"
                        name="price"
                        min="0"
                        step="0.01"
                        required
                        value="<?= e($edit['price'] ?? ($_POST['price'] ?? '0')) ?>"
                    >
                </div>

            </div>

            <div class="seller-form-group">
                <label for="location">Location *</label>

                <select id="location" name="location" required>
                    <option value="">Select location...</option>

                    <?php
                    $selectedLocation = $edit['location'] ?? ($_POST['location'] ?? '');
                    $locationList = mindanao_locations();
                    if ($selectedLocation !== '' && !in_array($selectedLocation, $locationList, true)) {
                        array_unshift($locationList, $selectedLocation);
                    }
                    ?>

                    <?php foreach ($locationList as $loc): ?>
                        <option
                            value="<?= e($loc) ?>"
                            <?= $loc === $selectedLocation ? 'selected' : '' ?>
                        >
                            <?= e($loc) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="seller-form-group">
                <label for="status">Availability Status</label>

                <select id="status" name="status">

                    <?php foreach (['Available', 'Limited', 'Unavailable'] as $option): ?>

                        <option
                            value="<?= e($option) ?>"
                            <?= $option === ($edit['status'] ?? ($_POST['status'] ?? 'Available')) ? 'selected' : '' ?>
                        >
                            <?= e($option) ?>
                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

            <div class="seller-form-row">

                <div class="seller-form-group">
                    <label for="listing_type">Listing Type</label>

                    <select id="listing_type" name="listing_type">
                        <?php $curType = $edit['listing_type'] ?? ($_POST['listing_type'] ?? 'ready'); ?>
                        <option value="ready" <?= $curType === 'ready' ? 'selected' : '' ?>>Ready stock (harvested)</option>
                        <option value="pre_harvest" <?= $curType === 'pre_harvest' ? 'selected' : '' ?>>Pre-harvest (to be harvested)</option>
                    </select>
                </div>

                <div class="seller-form-group" id="harvest-group">
                    <label for="expected_harvest_date">Expected Harvest Date</label>

                    <input
                        id="expected_harvest_date"
                        type="date"
                        name="expected_harvest_date"
                        value="<?= e($edit['expected_harvest_date'] ?? ($_POST['expected_harvest_date'] ?? '')) ?>"
                    >
                </div>

            </div>

            <div class="seller-form-group">
                <label for="description">Description</label>

                <textarea
                    id="description"
                    name="description"
                    rows="4"
                    placeholder="Describe your agricultural product..."
                ><?= e($edit['description'] ?? ($_POST['description'] ?? '')) ?></textarea>
            </div>

            <div class="seller-actions">

                <button type="submit" class="btn">
                    <?= $edit ? 'Save Changes' : 'Add Product' ?>
                </button>

                <?php if ($edit): ?>

                    <a
                        href="<?= e(url('my-products.php')) ?>"
                        class="btn secondary"
                    >
                        Cancel
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </div>

    <!-- PRODUCT LISTINGS -->
    <div class="seller-panel">

        <div class="seller-table-heading">

            <h2>Your Listings</h2>

            <span class="seller-count">
                <?= count($rows) ?> Products
            </span>

        </div>

        <?php if (!$rows): ?>

            <div class="seller-empty">

                <div class="seller-empty-icon">🌾</div>

                <h3>No products yet</h3>

                <p>
                    Your product listings will appear here
                    after you add your first product.
                </p>

            </div>

        <?php else: ?>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Price</th>
                            <th>Stock</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($rows as $row): ?>

                            <tr>

                                <td>
                                    <span class="seller-product-name">
                                        <?= e($row['name']) ?>
                                    </span>

                                    <span class="seller-product-category">
                                        <?= e($row['category']) ?><?= !empty($row['variety']) ? ' · ' . e($row['variety']) : '' ?>
                                    </span>
                                </td>

                                <td>
                                    <?= money($row['price']) ?>
                                    / kg
                                </td>

                                <td>
                                    <?php
                                    $fmt = static fn($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
                                    ?>
                                    <strong><?= e($fmt(reservation_available($row))) ?> kg</strong> free
                                    <span class="seller-product-category">
                                        <?= e($fmt($row['quantity'])) ?> kg total<?= (float) $row['reserved_quantity'] > 0 ? ' · ' . e($fmt($row['reserved_quantity'])) . ' kg reserved' : '' ?>
                                        <?php if (($row['listing_type'] ?? 'ready') === 'pre_harvest'): ?>
                                            <br>Pre-harvest<?= !empty($row['expected_harvest_date']) ? ' · ' . e(date('M j, Y', strtotime($row['expected_harvest_date']))) : '' ?>
                                        <?php endif; ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="seller-status">
                                        <?= e($row['status']) ?>
                                    </span>
                                </td>

                                <td>

                                    <a
                                        class="btn secondary seller-small-btn"
                                        href="<?= e(url('my-products.php?edit=' . (int) $row['id'])) ?>"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        class="seller-inline-form"
                                        onsubmit="return confirm('Are you sure you want to delete this product?');"
                                    >

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $row['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn danger seller-small-btn"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var lt = document.getElementById('listing_type');
    var hg = document.getElementById('harvest-group');
    var hd = document.getElementById('expected_harvest_date');
    function toggleHarvest() {
        var pre = lt && lt.value === 'pre_harvest';
        if (hg) { hg.style.display = pre ? '' : 'none'; }
        if (hd) { hd.required = pre; }
    }
    if (lt) { lt.addEventListener('change', toggleHarvest); toggleHarvest(); }
    var select = document.getElementById('name');
    var category = document.getElementById('category_display');
    var varietyGroup = document.getElementById('variety_group');
    var varietySelect = document.getElementById('variety');

    if (!select || !category) {
        return;
    }

    var varieties = <?= json_encode($varietyMap, JSON_UNESCAPED_UNICODE) ?>;
    var currentVariety = <?= json_encode($selectedVariety, JSON_UNESCAPED_UNICODE) ?>;

    function updateVarieties(keepValue) {
        if (!varietyGroup || !varietySelect) {
            return;
        }

        var list = varieties[select.value] || [];
        var wanted = keepValue ? currentVariety : '';

        // An older saved variety that is not in the list stays selectable.
        if (wanted !== '' && list.indexOf(wanted) === -1 && list.length) {
            list = list.concat([wanted]);
        }

        varietySelect.innerHTML = '';
        var none = document.createElement('option');
        none.value = '';
        none.textContent = 'Not specified';
        varietySelect.appendChild(none);

        list.forEach(function (v) {
            var o = document.createElement('option');
            o.value = v;
            o.textContent = v;
            if (v === wanted) { o.selected = true; }
            varietySelect.appendChild(o);
        });

        var has = list.length > 0;
        varietyGroup.style.display = has ? '' : 'none';
        varietySelect.disabled = !has;   // disabled fields are not submitted
    }

    function updateCategory() {
        var option = select.options[select.selectedIndex];
        category.value = option && option.dataset.category ? option.dataset.category : '';
    }

    select.addEventListener('change', function () {
        updateCategory();
        updateVarieties(false);
    });

    updateCategory();
    updateVarieties(true);
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
