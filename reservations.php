<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/reservation_helpers.php';

require_login();
verify_csrf();

$user = current_user();
$uid  = (int) $user['id'];

if (($user['role'] ?? '') === 'admin') {
    redirect('admin/products.php');
}

expire_stale_reservations();

// ---------------------------------------------------------------
// ACTIONS: accept / decline / cancel / complete
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $rid    = (int) ($_POST['id'] ?? 0);
    $pdo    = db();
    $chatConv = 0;

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = ? FOR UPDATE');
        $stmt->execute([$rid]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$r) {
            throw new RuntimeException('Reservation not found.');
        }

        $chatConv = reservation_find_conversation($pdo, (int) $r['product_id'], (int) $r['buyer_id']);
        $isSeller = (int) $r['seller_id'] === $uid;
        $isBuyer  = (int) $r['buyer_id'] === $uid;
        $qty      = (float) $r['quantity'];

        $release = static function () use ($pdo, $r, $qty) {
            $pdo->prepare('UPDATE products SET reserved_quantity = GREATEST(0, reserved_quantity - ?) WHERE id = ?')
                ->execute([$qty, $r['product_id']]);
        };
        $setStatus = static function (string $s) use ($pdo, $rid) {
            $pdo->prepare('UPDATE reservations SET status = ? WHERE id = ?')->execute([$s, $rid]);
        };

        if ($action === 'accept') {
            if (!$isSeller || $r['status'] !== 'pending') {
                throw new RuntimeException('This request cannot be accepted.');
            }
            $pdo->prepare("UPDATE reservations SET status = 'confirmed', expires_at = NULL WHERE id = ?")->execute([$rid]);
            reservation_notify($pdo, $r, $uid, 'confirmed');
            flash('success', 'Reservation approved. The buyer was notified in the chat.');

        } elseif ($action === 'decline') {
            if (!$isSeller || $r['status'] !== 'pending') {
                throw new RuntimeException('This request cannot be declined.');
            }
            $release();
            $setStatus('declined');
            reservation_notify($pdo, $r, $uid, 'declined');
            flash('success', 'Reservation declined. The kg are back in your listing.');

        } elseif ($action === 'cancel') {
            if (!($isBuyer || $isSeller) || !in_array($r['status'], ['pending', 'confirmed'], true)) {
                throw new RuntimeException('This reservation cannot be cancelled.');
            }
            $release();
            $setStatus('cancelled');
            reservation_notify($pdo, $r, $uid, 'cancelled');
            flash('success', 'Reservation cancelled. The kg are available again.');

        } elseif ($action === 'complete') {
            if (!$isSeller || $r['status'] !== 'confirmed') {
                throw new RuntimeException('Only confirmed reservations can be completed.');
            }
            // Kg are really sold: remove from stock and from the hold.
            $pdo->prepare(
                'UPDATE products
                 SET quantity = GREATEST(0, quantity - ?),
                     reserved_quantity = GREATEST(0, reserved_quantity - ?)
                 WHERE id = ?'
            )->execute([$qty, $qty, $r['product_id']]);
            $pdo->prepare("UPDATE products SET status = 'Unavailable' WHERE id = ? AND quantity <= 0")
                ->execute([$r['product_id']]);
            $setStatus('completed');
            reservation_notify($pdo, $r, $uid, 'completed');
            flash('success', 'Marked as completed.');

        } else {
            throw new RuntimeException('Unknown action.');
        }

        $pdo->commit();
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('error', 'Something went wrong. Please try again.');
    }

    if (!empty($_POST['from_chat']) && $chatConv > 0) {
        redirect('message.php?id=' . $chatConv . '#latest');
    }
    redirect('reservations.php');
}

// ---------------------------------------------------------------
// LOAD DATA
// ---------------------------------------------------------------
$base = 'SELECT r.*, p.name AS product_name, p.variety, p.listing_type, p.expected_harvest_date,
                p.price, p.location AS product_location,
                bu.name AS buyer_name, su.name AS seller_name,
                (SELECT c.id FROM conversations c WHERE c.product_id = r.product_id AND c.buyer_id = r.buyer_id LIMIT 1) AS conv_id
         FROM reservations r
         JOIN products p ON p.id = r.product_id
         LEFT JOIN users bu ON bu.id = r.buyer_id
         LEFT JOIN users su ON su.id = r.seller_id';

try {
    $s = db()->prepare($base . ' WHERE r.buyer_id = ? ORDER BY r.created_at DESC');
    $s->execute([$uid]);
    $myReservations = $s->fetchAll(PDO::FETCH_ASSOC);

    $s = db()->prepare($base . ' WHERE r.seller_id = ? ORDER BY FIELD(r.status,\'pending\',\'confirmed\',\'completed\',\'cancelled\',\'declined\',\'expired\'), r.created_at DESC');
    $s->execute([$uid]);
    $requests = $s->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $myReservations = [];
    $requests = [];
}

$pageTitle = 'Reservations';
require __DIR__ . '/includes/header.php';

function res_kg($n): string
{
    return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
}

function res_action_form(int $id, string $action, string $label, string $class = '', string $confirm = ''): void
{
    echo '<form method="POST" class="res-inline"'
        . ($confirm !== '' ? ' onsubmit="return confirm(\'' . e($confirm) . '\');"' : '') . '>'
        . csrf_field()
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<button type="submit" class="btn res-btn ' . e($class) . '">' . e($label) . '</button></form>';
}
?>

<style>
.res-page { max-width: 1100px; margin: 0 auto; padding: 25px 25px 60px; box-sizing: border-box; }
.res-page h1 { color: #173d2b; margin-bottom: 6px; }
.res-sub { color: #718078; margin-bottom: 26px; font-size: 14px; }
.res-panel { background: #fff; border: 1px solid #e2ebe4; border-radius: 14px; padding: 20px; margin-bottom: 26px; }
.res-panel h2 { margin: 0 0 14px; color: #173d2b; font-size: 19px; display: flex; align-items: center; gap: 10px; }
.res-count { font-size: 12px; background: #eef7ee; color: #238747; padding: 3px 10px; border-radius: 20px; font-weight: 700; }
.res-wrap { overflow-x: auto; }
.res-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.res-table th { text-align: left; padding: 10px 8px; color: #627367; border-bottom: 1px solid #e2ebe4; white-space: nowrap; }
.res-table td { padding: 12px 8px; border-bottom: 1px solid #f0f4f1; vertical-align: top; }
.res-name { font-weight: 700; color: #173d2b; display: block; }
.res-meta { color: #718078; font-size: 12px; display: block; margin-top: 2px; }
.res-badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 800; }
.res-pending { background: #fff4d6; color: #8a6100; }
.res-confirmed { background: #e4f6e8; color: #246c3a; }
.res-completed { background: #dfeaff; color: #1f4fa3; }
.res-cancelled, .res-declined, .res-expired { background: #f3e4e4; color: #9a2f2f; }
.res-harvest { display: inline-block; margin-top: 4px; padding: 2px 8px; background: #fff4d6; color: #8a6100; border-radius: 20px; font-size: 11px; font-weight: 700; }
.res-inline { display: inline-block; margin: 2px 4px 2px 0; }
.res-btn { padding: 6px 12px; font-size: 12px; min-height: 0; }
.res-empty { color: #718078; font-size: 14px; padding: 12px 0; }
</style>

<div class="res-page">

    <h1>Reservations</h1>
    <p class="res-sub">
        Reserved kg are held for the buyer. Unconfirmed requests are released automatically after
        <?= (int) RESERVATION_HOLD_HOURS ?> hours.
    </p>

    <!-- REQUESTS TO ME (SELLER) -->
    <section class="res-panel">
        <h2>Requests for My Products <span class="res-count"><?= count($requests) ?></span></h2>

        <?php if (!$requests): ?>
            <p class="res-empty">No one has reserved your products yet.</p>
        <?php else: ?>
        <div class="res-wrap">
        <table class="res-table">
            <thead><tr>
                <th>Product</th><th>Buyer</th><th>Quantity</th><th>Meet-up</th><th>Status</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td>
                        <span class="res-name"><?= e($r['product_name']) ?><?= $r['variety'] ? ' · ' . e($r['variety']) : '' ?></span>
                        <span class="res-meta"><?= e(money($r['price'])) ?> / kg</span>
                        <?php if ($r['listing_type'] === 'pre_harvest'): ?>
                            <span class="res-harvest">Pre-harvest<?= $r['expected_harvest_date'] ? ' · ' . e(date('M j, Y', strtotime($r['expected_harvest_date']))) : '' ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= e($r['buyer_name'] ?? 'Buyer') ?>
                        <?php if (!empty($r['conv_id'])): ?><span class="res-meta"><a href="<?= e(url('message.php?id=' . (int) $r['conv_id'])) ?>">Open chat</a></span><?php endif; ?>
                        <?php if (!empty($r['note'])): ?><span class="res-meta">“<?= e($r['note']) ?>”</span><?php endif; ?>
                    </td>
                    <td><strong><?= e(res_kg($r['quantity'])) ?> kg</strong>
                        <span class="res-meta"><?= e(money($r['quantity'] * $r['price'])) ?></span></td>
                    <td>
                        <?= $r['meetup_location'] ? e($r['meetup_location']) : '<span class="res-meta">Not set</span>' ?>
                        <?php if ($r['meetup_date']): ?><span class="res-meta"><?= e(date('M j, Y', strtotime($r['meetup_date']))) ?></span><?php endif; ?>
                    </td>
                    <td>
                        <span class="res-badge res-<?= e($r['status']) ?>"><?= e(reservation_status_label($r['status'])) ?></span>
                        <?php if ($r['status'] === 'pending' && $r['expires_at']): ?>
                            <span class="res-meta">Expires <?= e(date('M j, g:i A', strtotime($r['expires_at']))) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['status'] === 'pending'): ?>
                            <?php res_action_form((int) $r['id'], 'accept', 'Accept'); ?>
                            <?php res_action_form((int) $r['id'], 'decline', 'Decline', 'danger', 'Decline this request?'); ?>
                        <?php elseif ($r['status'] === 'confirmed'): ?>
                            <?php res_action_form((int) $r['id'], 'complete', 'Mark Completed', '', 'Mark as sold and deduct the kg from your stock?'); ?>
                            <?php res_action_form((int) $r['id'], 'cancel', 'Cancel', 'danger secondary', 'Cancel this reservation? The kg will be released.'); ?>
                        <?php else: ?>
                            <span class="res-meta">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </section>

    <!-- MY RESERVATIONS (BUYER) -->
    <section class="res-panel">
        <h2>My Reservations <span class="res-count"><?= count($myReservations) ?></span></h2>

        <?php if (!$myReservations): ?>
            <p class="res-empty">You have not reserved anything yet. Browse <a href="<?= e(url('products.php')) ?>">Farm Products</a>.</p>
        <?php else: ?>
        <div class="res-wrap">
        <table class="res-table">
            <thead><tr>
                <th>Product</th><th>Seller</th><th>Quantity</th><th>Meet-up</th><th>Status</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php foreach ($myReservations as $r): ?>
                <tr>
                    <td>
                        <span class="res-name"><?= e($r['product_name']) ?><?= $r['variety'] ? ' · ' . e($r['variety']) : '' ?></span>
                        <span class="res-meta">📍 <?= e($r['product_location']) ?></span>
                        <?php if ($r['listing_type'] === 'pre_harvest'): ?>
                            <span class="res-harvest">Pre-harvest<?= $r['expected_harvest_date'] ? ' · ' . e(date('M j, Y', strtotime($r['expected_harvest_date']))) : '' ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($r['seller_name'] ?? 'Seller') ?>
                        <span class="res-meta"><a href="<?= e(url('message.php?product_id=' . (int) $r['product_id'])) ?>">Message</a></span></td>
                    <td><strong><?= e(res_kg($r['quantity'])) ?> kg</strong>
                        <span class="res-meta"><?= e(money($r['quantity'] * $r['price'])) ?></span></td>
                    <td>
                        <?= $r['meetup_location'] ? e($r['meetup_location']) : '<span class="res-meta">Not set</span>' ?>
                        <?php if ($r['meetup_date']): ?><span class="res-meta"><?= e(date('M j, Y', strtotime($r['meetup_date']))) ?></span><?php endif; ?>
                    </td>
                    <td>
                        <span class="res-badge res-<?= e($r['status']) ?>"><?= e(reservation_status_label($r['status'])) ?></span>
                        <?php if ($r['status'] === 'pending' && $r['expires_at']): ?>
                            <span class="res-meta">Expires <?= e(date('M j, g:i A', strtotime($r['expires_at']))) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (in_array($r['status'], ['pending', 'confirmed'], true)): ?>
                            <?php res_action_form((int) $r['id'], 'cancel', 'Cancel', 'danger secondary', 'Cancel this reservation?'); ?>
                        <?php else: ?>
                            <span class="res-meta">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </section>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
