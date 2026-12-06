<?php
require_once __DIR__ . '/includes/functions.php';

require_login();

$user   = current_user();
$userId = (int) $user['id'];

// Admins use the admin message monitor instead.
if (($user['role'] ?? '') === 'admin') {
    redirect('admin/messages.php');
}

$pageTitle = 'My Messages';

$show = $_GET['show'] ?? 'all';
if (!in_array($show, ['all', 'buying', 'selling'], true)) { $show = 'all'; }

$rows = [];
$dbReady = true;

try {
    $stmt = db()->prepare(
        'SELECT c.id, c.product_name, c.buyer_id, c.seller_id, c.updated_at,
                p.name AS live_product_name,
                b.name AS buyer_name,
                s.name AS seller_name,
                (SELECT m.body      FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_body,
                (SELECT m.sender_id FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_sender,
                (SELECT COUNT(*)    FROM messages m WHERE m.conversation_id = c.id AND m.is_read = 0 AND m.sender_id <> ?) AS unread,
                (SELECT COUNT(*)    FROM reservations rs WHERE rs.product_id = c.product_id AND rs.buyer_id = c.buyer_id AND rs.status = \'pending\') AS pending_res
         FROM conversations c
         INNER JOIN users b ON b.id = c.buyer_id
         INNER JOIN users s ON s.id = c.seller_id
         LEFT JOIN products p ON p.id = c.product_id
         WHERE c.buyer_id = ? OR c.seller_id = ?
         ORDER BY c.updated_at DESC'
    );
    $stmt->execute([$userId, $userId, $userId]);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    $dbReady = false;
}

$buyingCount = $sellingCount = $unreadTotal = 0;
foreach ($rows as $r) {
    ((int) $r['buyer_id'] === $userId) ? $buyingCount++ : $sellingCount++;
    $unreadTotal += (int) $r['unread'];
}

$visible = array_filter($rows, static function ($r) use ($show, $userId) {
    $buying = (int) $r['buyer_id'] === $userId;
    return $show === 'all' || ($show === 'buying' && $buying) || ($show === 'selling' && !$buying);
});

require __DIR__ . '/includes/header.php';
?>

<style>
.inbox-container { max-width: 1000px; margin: 35px auto; padding: 0 18px; }
.inbox-heading { display: flex; justify-content: space-between; align-items: center; gap: 18px; flex-wrap: wrap; margin-bottom: 26px; }
.inbox-heading h1 { color: #173d2b; font-size: 30px; margin: 6px 0; }
.inbox-heading p { color: #6b7280; margin: 0; }
.inbox-label { color: #238747; font-weight: 700; font-size: 12px; letter-spacing: 1.5px; }
.inbox-btn { background: #238747; color: #fff; text-decoration: none; padding: 12px 20px; border-radius: 9px; font-weight: 600; }
.inbox-btn:hover { background: #176b35; }
.inbox-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 24px; }
.inbox-stat { background: #fff; border: 1px solid #e5eee7; border-radius: 13px; padding: 18px 20px; }
.inbox-stat span { color: #6b7280; font-size: 13px; }
.inbox-stat h2 { color: #173d2b; font-size: 26px; margin: 6px 0 0; }
.inbox-tabs { display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; }
.inbox-tab { padding: 8px 16px; border-radius: 30px; background: #edf4ef; color: #315b3e; text-decoration: none; font-size: 13px; font-weight: 600; }
.inbox-tab.active { background: #238747; color: #fff; }
.inbox-list { background: #fff; border: 1px solid #e5eee7; border-radius: 15px; overflow: hidden; }
.inbox-item { display: flex; gap: 14px; align-items: center; padding: 18px 22px; border-bottom: 1px solid #edf1ed; text-decoration: none; color: inherit; }
.inbox-item:last-child { border-bottom: none; }
.inbox-item:hover { background: #f6faf7; }
.inbox-item.unread { background: #f1f8f3; }
.inbox-avatar { flex: 0 0 44px; height: 44px; border-radius: 50%; background: #e0f5e8; color: #237443; display: flex; align-items: center; justify-content: center; font-weight: 800; }
.inbox-body { flex: 1; min-width: 0; }
.inbox-top { display: flex; justify-content: space-between; gap: 10px; align-items: baseline; }
.inbox-name { font-weight: 700; color: #173d2b; }
.inbox-time { font-size: 12px; color: #89958d; white-space: nowrap; }
.inbox-product { font-size: 12px; color: #718078; margin: 2px 0 5px; }
.inbox-snippet { font-size: 14px; color: #4b5563; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.inbox-tag { display: inline-block; padding: 2px 9px; border-radius: 30px; font-size: 10px; font-weight: 700; margin-left: 6px; background: #e0edff; color: #245a9b; }
.inbox-tag.pending { background: #fff1c7; color: #8a6100; }
.inbox-tag.selling { background: #e0f5e8; color: #237443; }
.inbox-dot { background: #dc2626; color: #fff; border-radius: 999px; font-size: 11px; font-weight: 700; min-width: 20px; text-align: center; padding: 2px 7px; }
.inbox-empty { text-align: center; padding: 60px 20px; color: #6b7280; }
.inbox-empty h3 { color: #173d2b; margin-bottom: 8px; }
.inbox-warning { background: #fff4d6; color: #946200; padding: 13px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 14px; }
@media (max-width: 760px) { .inbox-stats { grid-template-columns: repeat(2, 1fr); } }
</style>

<div class="inbox-container">

    <div class="inbox-heading">
        <div>
            <div class="inbox-label">MESSAGES</div>
            <h1>My Messages</h1>
            <p>Chat with sellers about their products, and reply to buyers interested in yours.</p>
        </div>
        <a href="<?= e(url('products.php')) ?>" class="inbox-btn">Browse Products</a>
    </div>

    <?php if (!$dbReady): ?>
        <div class="inbox-warning">
            The messaging tables are missing. Import <code>database/migrate_to_single_account.sql</code> in phpMyAdmin.
        </div>
    <?php endif; ?>

    <div class="inbox-stats">
        <div class="inbox-stat"><span>Conversations</span><h2><?= count($rows) ?></h2></div>
        <div class="inbox-stat"><span>Unread messages</span><h2><?= $unreadTotal ?></h2></div>
        <div class="inbox-stat"><span>As buyer</span><h2><?= $buyingCount ?></h2></div>
        <div class="inbox-stat"><span>As seller</span><h2><?= $sellingCount ?></h2></div>
    </div>

    <div class="inbox-tabs">
        <a class="inbox-tab <?= $show === 'all' ? 'active' : '' ?>" href="<?= e(url('messages.php')) ?>">All</a>
        <a class="inbox-tab <?= $show === 'buying' ? 'active' : '' ?>" href="<?= e(url('messages.php?show=buying')) ?>">Buying</a>
        <a class="inbox-tab <?= $show === 'selling' ? 'active' : '' ?>" href="<?= e(url('messages.php?show=selling')) ?>">Selling</a>
    </div>

    <div class="inbox-list">

        <?php if (!$visible): ?>

            <div class="inbox-empty">
                <h3>No messages yet</h3>
                <p>Browse products and tap “Message Seller” to start a conversation.</p>
            </div>

        <?php else: foreach ($visible as $r):
            $iAmBuyer = (int) $r['buyer_id'] === $userId;
            $other    = $iAmBuyer ? $r['seller_name'] : $r['buyer_name'];
            $product  = $r['live_product_name'] ?? ($r['product_name'] ?: 'Removed product');
            $snippet  = ((int) $r['last_sender'] === $userId ? 'You: ' : '') . preg_replace('/\s+/', ' ', (string) $r['last_body']);
            $unread   = (int) $r['unread'];
        ?>
            <a class="inbox-item <?= $unread > 0 ? 'unread' : '' ?>" href="<?= e(url('message.php?id=' . (int) $r['id'])) ?>">
                <div class="inbox-avatar"><?= e(mb_strtoupper(mb_substr($other, 0, 1))) ?></div>

                <div class="inbox-body">
                    <div class="inbox-top">
                        <span class="inbox-name">
                            <?= e($other) ?>
                            <span class="inbox-tag <?= $iAmBuyer ? '' : 'selling' ?>"><?= $iAmBuyer ? 'BUYING' : 'SELLING' ?></span>
                            <?php if ((int) ($r['pending_res'] ?? 0) > 0): ?>
                                <span class="inbox-tag pending"><?= $iAmBuyer ? 'RESERVATION PENDING' : 'NEEDS YOUR APPROVAL' ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="inbox-time"><?= e(format_datetime($r['updated_at'])) ?></span>
                    </div>
                    <div class="inbox-product">About: <?= e($product) ?></div>
                    <div class="inbox-snippet"><?= e($snippet) ?></div>
                </div>

                <?php if ($unread > 0): ?>
                    <span class="inbox-dot"><?= $unread ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; endif; ?>

    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
