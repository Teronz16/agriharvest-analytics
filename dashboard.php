
<?php
require_once __DIR__ . '/includes/functions.php';

require_login();

$user = current_user();
$isAdmin = ($user['role'] === 'admin');

$pageTitle = 'Dashboard';

$productCount = 0;
$priceCount = 0;
$conversationCount = 0;
$unreadCount = 0;
$userCount = 0;
$recent = [];

try {
    $priceCount = (int) db()->query(
        'SELECT COUNT(*) FROM market_prices'
    )->fetchColumn();

    if ($isAdmin) {
        $productCount = (int) db()->query(
            'SELECT COUNT(*) FROM products'
        )->fetchColumn();

        $userCount = (int) db()->query(
            'SELECT COUNT(*) FROM users'
        )->fetchColumn();
    } else {
        $stmt = db()->prepare('SELECT COUNT(*) FROM products WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        $productCount = (int) $stmt->fetchColumn();

        $unreadCount = unread_message_count((int) $user['id']);
    }

    // Conversations: everything for admin, only my own for a regular user.
    $where  = $isAdmin ? '' : 'WHERE c.buyer_id = ? OR c.seller_id = ?';
    $params = $isAdmin ? [] : [$user['id'], $user['id']];

    $stmt = db()->prepare("SELECT COUNT(*) FROM conversations c $where");
    $stmt->execute($params);
    $conversationCount = (int) $stmt->fetchColumn();

    $stmt = db()->prepare(
        "SELECT c.id, c.product_name, c.buyer_id, c.updated_at,
                b.name AS buyer_name, s.name AS seller_name,
                p.name AS live_product_name
         FROM conversations c
         INNER JOIN users b ON b.id = c.buyer_id
         INNER JOIN users s ON s.id = c.seller_id
         LEFT JOIN products p ON p.id = c.product_id
         $where
         ORDER BY c.updated_at DESC
         LIMIT 6"
    );
    $stmt->execute($params);
    $recent = $stmt->fetchAll();

} catch (Throwable $e) {
    // Leave the zero defaults so the page still loads.
}

require __DIR__ . '/includes/header.php';
?>

<style>
.dashboard-welcome {
    margin-bottom: 28px;
}

.dashboard-welcome h1 {
    color: #173d2b;
    margin-bottom: 8px;
}

.dashboard-welcome p {
    color: #718078;
}

.dashboard-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin: 28px 0;
}

.dashboard-action {
    background: #fff;
    border: 1px solid #e2ebe4;
    border-radius: 14px;
    padding: 23px;
}

.dashboard-action h3 {
    color: #173d2b;
    margin: 10px 0;
}

.dashboard-action p {
    color: #718078;
    font-size: 14px;
    line-height: 1.6;
}

.dashboard-action a {
    color: #238747;
    font-weight: 600;
    text-decoration: none;
}

.dashboard-icon {
    font-size: 30px;
}

@media (max-width: 650px) {
    .dashboard-actions {
        grid-template-columns: 1fr;
    }
}

/* =========================================
   DASHBOARD MAIN LAYOUT
========================================= */

.page-shell {
    width: 100%;
    max-width: 1250px;
    margin: 0 auto;
    padding: 35px 25px;
    min-height: 70vh;
}

/* PAGE HEADING */

.page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 30px;
}

.dashboard-welcome {
    margin-bottom: 30px;
}

.dashboard-welcome .eyebrow {
    color: #238747;
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 8px;
}

.dashboard-welcome h1 {
    color: #173d2b;
    font-size: 30px;
    font-weight: 800;
    margin-bottom: 8px;
}

.dashboard-welcome p {
    color: #718078;
    font-size: 15px;
}

/* GRID SYSTEM */

.grid {
    display: grid;
    gap: 18px;
    width: 100%;
}

.grid-2 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.grid-3 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.grid-4 {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

/* DASHBOARD CARDS */

.card {
    background: #ffffff;
    border: 1px solid #e2ebe4;
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(23, 61, 43, 0.04);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.card:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 20px rgba(23, 61, 43, 0.08);
}

/* STATISTICS */

.metric-icon {
    display: inline-flex;
    width: 42px;
    height: 42px;
    align-items: center;
    justify-content: center;
    background: #e9f5ec;
    border-radius: 12px;
    font-size: 22px;
    margin-bottom: 13px;
}

.metric {
    color: #173d2b;
    font-size: 30px;
    font-weight: 800;
    margin-bottom: 4px;
}

.metric-label {
    color: #718078;
    font-size: 13px;
    font-weight: 500;
}

/* DASHBOARD ACTION CARDS */

.dashboard-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    margin: 30px 0;
}

.dashboard-action {
    background: #ffffff;
    border: 1px solid #e2ebe4;
    border-radius: 14px;
    padding: 25px;
    transition: 0.2s ease;
}

.dashboard-action:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 20px rgba(23, 61, 43, 0.07);
}

.dashboard-icon {
    width: 46px;
    height: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e9f5ec;
    border-radius: 12px;
    font-size: 25px;
    margin-bottom: 14px;
}

.dashboard-action h3 {
    color: #173d2b;
    margin-bottom: 10px;
}

.dashboard-action p {
    color: #718078;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 12px;
}

.dashboard-action a {
    color: #238747;
    font-weight: 700;
    text-decoration: none;
}

.dashboard-action a:hover {
    color: #176b39;
}

/* SECTIONS AND PANELS */

.section {
    margin-top: 30px;
}

.panel {
    background: #ffffff;
    border: 1px solid #e2ebe4;
    border-radius: 14px;
    padding: 24px;
}

.panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 20px;
}

.panel-head h2,
.card h2 {
    color: #173d2b;
    font-size: 18px;
}

.panel-head a,
.list-clean a {
    color: #238747;
    text-decoration: none;
    font-weight: 600;
}

.panel-head a:hover,
.list-clean a:hover {
    text-decoration: underline;
}

/* LISTS */

.list-clean {
    list-style: none;
    padding: 0;
    margin-top: 15px;
}

.list-clean li {
    padding: 13px 0;
    border-bottom: 1px solid #edf1ed;
    color: #52665a;
    font-size: 14px;
    line-height: 1.6;
}

.list-clean li:last-child {
    border-bottom: none;
}

.small-note {
    color: #849188;
    font-size: 12px;
}

/* TABLE */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
}

th {
    background: #edf6ef;
    color: #173d2b;
    font-size: 13px;
    font-weight: 700;
    padding: 14px;
}

td {
    color: #52665a;
    font-size: 13px;
    padding: 14px;
    border-bottom: 1px solid #edf1ed;
}

td a {
    color: #238747;
    text-decoration: none;
    font-weight: 600;
}

/* EMPTY STATE */

.empty {
    padding: 25px;
    text-align: center;
    color: #718078;
    background: #f7faf7;
    border-radius: 10px;
    font-size: 14px;
}

.empty a {
    color: #238747;
    font-weight: 700;
    text-decoration: none;
}

/* RESPONSIVE */

@media (max-width: 900px) {
    .grid-4 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .grid-3 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 650px) {
    .page-shell {
        padding: 25px 16px;
    }

    .grid-2,
    .grid-3,
    .grid-4,
    .dashboard-actions {
        grid-template-columns: 1fr;
    }

    .page-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .dashboard-welcome h1 {
        font-size: 25px;
    }

    .panel {
        padding: 16px;
    }
}

</style>

<div class="page-heading dashboard-welcome">
    <div>
        <div class="eyebrow">
            <?= $isAdmin ? 'Admin workspace' : 'My workspace' ?>
        </div>

        <h1>Hello, <?= e($user['name']) ?>!</h1>

        <p>
            Welcome to your AgriHarvest Analytics dashboard.
        </p>
    </div>

    <?php if ($isAdmin): ?>
        <a class="btn" href="<?= e(url('admin/products.php')) ?>">
            Manage products
        </a>
    <?php endif; ?>
</div>

<?php if ($isAdmin): ?>

    <div class="grid grid-4">
        <div class="card">
            <span class="metric-icon">🥬</span>
            <div class="metric"><?= $productCount ?></div>
            <div class="metric-label">Total products</div>
        </div>

        <div class="card">
            <span class="metric-icon">📊</span>
            <div class="metric"><?= $priceCount ?></div>
            <div class="metric-label">Price records</div>
        </div>

        <div class="card">
            <span class="metric-icon">✉️</span>
            <div class="metric"><?= $conversationCount ?></div>
            <div class="metric-label">Conversations</div>
        </div>

        <div class="card">
            <span class="metric-icon">👥</span>
            <div class="metric"><?= $userCount ?></div>
            <div class="metric-label">Registered users</div>
        </div>
    </div>

    <div class="section grid grid-2">
        <div class="card">
            <h2>Management shortcuts</h2>

            <ul class="list-clean">
                <li><a href="<?= e(url('admin/products.php')) ?>">Manage products →</a></li>
                <li><a href="<?= e(url('admin/prices.php')) ?>">Manage market prices →</a></li>
                <li><a href="<?= e(url('admin/messages.php')) ?>">View messages →</a></li>
                <li><a href="<?= e(url('reports.php')) ?>">Analytics reports →</a></li>
            </ul>
        </div>

        <div class="card">
            <h2>Recent conversations</h2>

            <?php if (!$recent): ?>
                <p>No conversations yet.</p>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($recent as $row): ?>
                        <li>
                            <a href="<?= e(url('message.php?id=' . (int) $row['id'])) ?>">
                                <strong><?= e($row['live_product_name'] ?? ($row['product_name'] ?: 'Removed product')) ?></strong>
                            </a>
                            <br>
                            <span class="small-note">
                                <?= e($row['buyer_name']) ?> ↔ <?= e($row['seller_name']) ?>
                                · <?= e(format_datetime($row['updated_at'])) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

<?php else: ?>

    <div class="grid grid-3">
        <div class="card">
            <span class="metric-icon">✉️</span>
            <div class="metric"><?= $unreadCount ?></div>
            <div class="metric-label">Unread messages</div>
        </div>

        <div class="card">
            <span class="metric-icon">🌾</span>
            <div class="metric"><?= $productCount ?></div>
            <div class="metric-label">My product listings</div>
        </div>

        <div class="card">
            <span class="metric-icon">📈</span>
            <div class="metric"><?= $priceCount ?></div>
            <div class="metric-label">Market price records</div>
        </div>
    </div>

    <div class="dashboard-actions">

        <div class="dashboard-action">
            <div class="dashboard-icon">🛒</div>
            <h3>Buying</h3>
            <p>
                Explore agricultural products and message sellers
                about their listings.
            </p>
            <a href="<?= e(url('products.php')) ?>">Browse marketplace →</a>
        </div>

        <div class="dashboard-action">
            <div class="dashboard-icon">🌾</div>
            <h3>Selling</h3>
            <p>
                Add and manage your own agricultural product listings.
                Buyers can message you directly.
            </p>
            <a href="<?= e(url('my-products.php')) ?>">Manage my products →</a>
        </div>

        <div class="dashboard-action">
            <div class="dashboard-icon">📊</div>
            <h3>Market Prices</h3>
            <p>
                Explore agricultural market price records
                and compare available data.
            </p>
            <a href="<?= e(url('market.php')) ?>">View market prices →</a>
        </div>

        <div class="dashboard-action">
            <div class="dashboard-icon">💬</div>
            <h3>Messages</h3>
            <p>
                Chat with buyers and sellers. Reply to people who
                are interested in your products.
            </p>
            <a href="<?= e(url('messages.php')) ?>">Open my messages →</a>
        </div>

    </div>

    <div class="panel section">
        <div class="panel-head">
            <h2>Recent conversations</h2>
            <a href="<?= e(url('messages.php')) ?>">View all</a>
        </div>

        <?php if (!$recent): ?>
            <div class="empty">
                You have no conversations yet.
                <a href="<?= e(url('products.php')) ?>">Browse products</a>
                to message a seller.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>With</th>
                            <th>Role</th>
                            <th>Last activity</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($recent as $row):
                            $iAmBuyer = (int) $row['buyer_id'] === (int) $user['id'];
                        ?>
                            <tr>
                                <td>
                                    <a href="<?= e(url('message.php?id=' . (int) $row['id'])) ?>">
                                        <?= e($row['live_product_name'] ?? ($row['product_name'] ?: 'Removed product')) ?>
                                    </a>
                                </td>
                                <td><?= e($iAmBuyer ? $row['seller_name'] : $row['buyer_name']) ?></td>
                                <td><?= $iAmBuyer ? 'Buying' : 'Selling' ?></td>
                                <td><?= e(format_datetime($row['updated_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
