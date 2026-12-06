<?php
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$rows = db()->query(
    'SELECT c.id, c.product_name, c.updated_at,
            p.name AS live_product_name,
            b.name AS buyer_name, s.name AS seller_name,
            (SELECT COUNT(*)    FROM messages m WHERE m.conversation_id = c.id) AS total,
            (SELECT m.body      FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_body
     FROM conversations c
     INNER JOIN users b ON b.id = c.buyer_id
     INNER JOIN users s ON s.id = c.seller_id
     LEFT JOIN products p ON p.id = c.product_id
     ORDER BY c.updated_at DESC
     LIMIT 300'
)->fetchAll();

$pageTitle = 'Messages';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div>
        <div class="eyebrow">Admin tools</div>
        <h1>Messages</h1>
        <p>All buyer–seller conversations on the platform (read only).</p>
    </div>
</div>

<?php if (!$rows): ?>
    <div class="panel empty">No conversations yet.</div>
<?php else: ?>
    <div class="panel table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Buyer</th>
                    <th>Seller</th>
                    <th>Messages</th>
                    <th>Last message</th>
                    <th>Updated</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e($r['live_product_name'] ?? ($r['product_name'] ?: 'Removed product')) ?></td>
                    <td><?= e($r['buyer_name']) ?></td>
                    <td><?= e($r['seller_name']) ?></td>
                    <td><?= (int) $r['total'] ?></td>
                    <td><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', (string) $r['last_body']), 0, 60, '…')) ?></td>
                    <td><?= e(format_datetime($r['updated_at'])) ?></td>
                    <td><a href="<?= e(url('message.php?id=' . (int) $r['id'])) ?>">View →</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
