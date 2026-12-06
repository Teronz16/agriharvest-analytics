<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/reservation_helpers.php';

require_login();
verify_csrf();
expire_stale_reservations();

$user    = current_user();
$userId  = (int) $user['id'];
$isAdmin = ($user['role'] ?? '') === 'admin';

$convId    = (int) ($_GET['id'] ?? $_POST['conversation_id'] ?? 0);
$productId = (int) ($_GET['product_id'] ?? $_POST['product_id'] ?? 0);

$conv    = null; // existing conversation
$product = null; // product for a brand-new conversation
$errors  = [];

// ---------------------------------------------------------------
// 1) LOAD AN EXISTING CONVERSATION
// ---------------------------------------------------------------
if ($convId > 0) {

    $stmt = db()->prepare(
        'SELECT c.*,
                p.name   AS current_product_name,
                p.price  AS product_price,
                p.unit   AS product_unit,
                p.status AS product_status,
                p.quantity AS product_quantity,
                p.reserved_quantity AS product_reserved,
                p.variety AS product_variety,
                p.listing_type AS product_listing_type,
                p.expected_harvest_date AS product_harvest,
                b.name   AS buyer_name,
                s.name   AS seller_name
         FROM conversations c
         INNER JOIN users b ON b.id = c.buyer_id
         INNER JOIN users s ON s.id = c.seller_id
         LEFT JOIN products p ON p.id = c.product_id
         WHERE c.id = ?
         LIMIT 1'
    );
    $stmt->execute([$convId]);
    $conv = $stmt->fetch();

    $isParticipant = $conv && in_array($userId, [(int) $conv['buyer_id'], (int) $conv['seller_id']], true);

    if (!$conv || (!$isParticipant && !$isAdmin)) {
        flash('error', 'Conversation not found.');
        redirect($isAdmin ? 'admin/messages.php' : 'messages.php');
    }

// ---------------------------------------------------------------
// 2) START A NEW CONVERSATION FROM A PRODUCT
// ---------------------------------------------------------------
} elseif ($productId > 0) {

    if ($isAdmin) {
        flash('error', 'Admin accounts cannot send messages. Use a regular account.');
        redirect('products.php');
    }

    $stmt = db()->prepare(
        'SELECT p.id, p.name, p.price, p.unit, p.status, p.user_id AS seller_id,
                p.quantity, p.reserved_quantity, p.variety, p.listing_type, p.expected_harvest_date,
                u.name AS seller_name
         FROM products p
         LEFT JOIN users u ON u.id = p.user_id
         WHERE p.id = ?
         LIMIT 1'
    );
    $stmt->execute([$productId]);
    $product = $stmt->fetch();

    if (!$product) {
        flash('error', 'Product not found.');
        redirect('products.php');
    }

    if (empty($product['seller_id'])) {
        flash('error', 'This listing has no seller account, so it cannot be messaged.');
        redirect('products.php');
    }

    if ((int) $product['seller_id'] === $userId) {
        flash('error', 'This is your own product. Buyers will message you here once they contact you.');
        redirect('messages.php');
    }

    // Already talking to this seller about this product? Continue that chat.
    $stmt = db()->prepare('SELECT id FROM conversations WHERE product_id = ? AND buyer_id = ? LIMIT 1');
    $stmt->execute([$productId, $userId]);
    $existingId = $stmt->fetchColumn();

    if ($existingId) {
        redirect('message.php?id=' . (int) $existingId);
    }

    if ($product['status'] === 'Unavailable') {
        flash('error', 'This product is currently unavailable.');
        redirect('products.php');
    }

} else {
    redirect('messages.php');
}

// ---------------------------------------------------------------
// 3) SEND A MESSAGE (reply, or first message of a new chat)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $body = trim($_POST['body'] ?? '');

    if ($isAdmin) {
        $errors[] = 'Admin accounts can only view conversations.';
    } elseif ($body === '') {
        $errors[] = 'Please type a message.';
    } elseif (mb_strlen($body) > 5000) {
        $errors[] = 'Your message must not exceed 5,000 characters.';
    }

    if (!$errors) {

        $pdo = db();

        if ($conv) {
            $pdo->prepare('INSERT INTO messages (conversation_id, sender_id, body) VALUES (?, ?, ?)')
                ->execute([(int) $conv['id'], $userId, $body]);

            $pdo->prepare('UPDATE conversations SET updated_at = NOW() WHERE id = ?')
                ->execute([(int) $conv['id']]);

            redirect('message.php?id=' . (int) $conv['id'] . '#latest');
        }

        // New conversation
        try {
            $pdo->beginTransaction();

            $pdo->prepare(
                'INSERT INTO conversations (product_id, product_name, buyer_id, seller_id)
                 VALUES (?, ?, ?, ?)'
            )->execute([
                (int) $product['id'],
                $product['name'],
                $userId,
                (int) $product['seller_id'],
            ]);

            $newId = (int) $pdo->lastInsertId();

            $pdo->prepare('INSERT INTO messages (conversation_id, sender_id, body) VALUES (?, ?, ?)')
                ->execute([$newId, $userId, $body]);

            $pdo->commit();

            flash('success', 'Message sent to ' . $product['seller_name'] . '.');
            redirect('message.php?id=' . $newId . '#latest');

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }

            // Double-click safety: the chat already exists, so just open it.
            if ($e->getCode() === '23000') {
                $stmt = $pdo->prepare('SELECT id FROM conversations WHERE product_id = ? AND buyer_id = ? LIMIT 1');
                $stmt->execute([(int) $product['id'], $userId]);
                $dupId = $stmt->fetchColumn();
                if ($dupId) { redirect('message.php?id=' . (int) $dupId); }
            }

            $errors[] = 'Could not send your message. Please make sure the database is up to date.';
        }
    }
}

// ---------------------------------------------------------------
// 4) LOAD THE THREAD + MARK INCOMING MESSAGES AS READ
// ---------------------------------------------------------------
$thread = [];

if ($conv) {
    if (!$isAdmin) {
        db()->prepare(
            'UPDATE messages SET is_read = 1
             WHERE conversation_id = ? AND sender_id <> ? AND is_read = 0'
        )->execute([(int) $conv['id'], $userId]);
    }

    $stmt = db()->prepare(
        'SELECT m.*, u.name AS sender_name
         FROM messages m
         INNER JOIN users u ON u.id = m.sender_id
         WHERE m.conversation_id = ?
         ORDER BY m.id ASC'
    );
    $stmt->execute([(int) $conv['id']]);
    $thread = $stmt->fetchAll();
}

// Who is on the other side?
if ($conv) {
    $iAmBuyer     = (int) $conv['buyer_id'] === $userId;
    $otherName    = $isAdmin ? ($conv['buyer_name'] . ' ↔ ' . $conv['seller_name'])
                             : ($iAmBuyer ? $conv['seller_name'] : $conv['buyer_name']);
    $productTitle = $conv['current_product_name'] ?? ($conv['product_name'] ?: 'Removed product');
    $productGone  = $conv['current_product_name'] === null;
} else {
    $otherName    = $product['seller_name'];
    $productTitle = $product['name'];
    $productGone  = false;
}

// ---------------------------------------------------------------
// 5) RESERVATION CONTEXT (reserve form + active reservations)
// ---------------------------------------------------------------
if ($conv) {
    $resProductId = (int) ($conv['product_id'] ?? 0);
    $resInfo = [
        'quantity' => $conv['product_quantity'] ?? 0,
        'reserved_quantity' => $conv['product_reserved'] ?? 0,
        'status' => $conv['product_status'] ?? 'Unavailable',
        'variety' => (string) ($conv['product_variety'] ?? ''),
        'listing_type' => $conv['product_listing_type'] ?? 'ready',
        'harvest' => $conv['product_harvest'] ?? null,
    ];
    $buyerOfChat = (int) $conv['buyer_id'];
} else {
    $resProductId = (int) $product['id'];
    $resInfo = [
        'quantity' => $product['quantity'] ?? 0,
        'reserved_quantity' => $product['reserved_quantity'] ?? 0,
        'status' => $product['status'] ?? 'Unavailable',
        'variety' => (string) ($product['variety'] ?? ''),
        'listing_type' => $product['listing_type'] ?? 'ready',
        'harvest' => $product['expected_harvest_date'] ?? null,
    ];
    $buyerOfChat = $userId;
}

$resAvailable = reservation_available($resInfo);
$canReserve   = !$isAdmin && !$productGone && $resProductId > 0
    && $buyerOfChat === $userId
    && $resInfo['status'] !== 'Unavailable'
    && $resAvailable > 0;
$isPreHarvest = $resInfo['listing_type'] === 'pre_harvest';
$minMeetup    = ($isPreHarvest && $resInfo['harvest'] && $resInfo['harvest'] > date('Y-m-d'))
    ? $resInfo['harvest'] : date('Y-m-d');
$productTitle .= $resInfo['variety'] !== '' ? ' (' . $resInfo['variety'] . ')' : '';

$activeRes = [];
if ($conv && $resProductId > 0) {
    try {
        $s = db()->prepare(
            "SELECT * FROM reservations
             WHERE product_id = ? AND buyer_id = ? AND status IN ('pending','confirmed')
             ORDER BY id DESC"
        );
        $s->execute([$resProductId, (int) $conv['buyer_id']]);
        $activeRes = $s->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $activeRes = [];
    }
}

function chat_res_form(int $id, string $action, string $label, string $class = '', string $confirm = ''): void
{
    echo '<form method="POST" action="' . e(url('reservations.php')) . '" class="chat-res-inline"'
        . ($confirm !== '' ? ' onsubmit="return confirm(\'' . e($confirm) . '\');"' : '') . '>'
        . csrf_field()
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="from_chat" value="1">'
        . '<button type="submit" class="chat-res-btn ' . e($class) . '">' . e($label) . '</button></form>';
}

$pageTitle = 'Chat with ' . ($isAdmin ? 'users' : $otherName);

require __DIR__ . '/includes/header.php';
?>

<style>
.chat-wrap { max-width: 820px; margin: 30px auto; padding: 0 16px; }
.chat-back { display: inline-block; margin-bottom: 14px; color: #238747; font-weight: 600; text-decoration: none; font-size: 14px; }
.chat-card { background: #fff; border: 1px solid #e2ebe4; border-radius: 16px; overflow: hidden; box-shadow: 0 6px 22px rgba(0,0,0,.05); }
.chat-head { padding: 18px 22px; border-bottom: 1px solid #edf1ed; display: flex; justify-content: space-between; gap: 14px; flex-wrap: wrap; align-items: center; }
.chat-head h1 { margin: 0 0 4px; font-size: 20px; color: #173d2b; }
.chat-head small { color: #718078; }
.chat-role { display: inline-block; padding: 5px 11px; border-radius: 30px; font-size: 11px; font-weight: 700; background: #e0edff; color: #245a9b; }
.chat-role.selling { background: #e0f5e8; color: #237443; }
.chat-product { padding: 12px 22px; background: #f1f8f3; border-bottom: 1px solid #dcecdf; font-size: 14px; color: #315b3e; display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.chat-product a { color: #238747; font-weight: 600; text-decoration: none; }
.chat-thread { padding: 22px; display: flex; flex-direction: column; gap: 14px; min-height: 160px; max-height: 520px; overflow-y: auto; background: #fafcfa; }
.chat-empty { text-align: center; color: #89958d; padding: 30px 10px; font-size: 14px; }
.bubble { max-width: 78%; padding: 11px 15px; border-radius: 14px; font-size: 14px; line-height: 1.6; overflow-wrap: anywhere; white-space: pre-wrap; }
.bubble-row { display: flex; flex-direction: column; }
.bubble-row.mine { align-items: flex-end; }
.bubble-row.theirs { align-items: flex-start; }
.bubble.mine { background: #238747; color: #fff; border-bottom-right-radius: 4px; }
.bubble.theirs { background: #fff; color: #374151; border: 1px solid #e2ebe4; border-bottom-left-radius: 4px; }
.bubble-meta { font-size: 11px; color: #89958d; margin-top: 4px; }
.chat-form { padding: 18px 22px; border-top: 1px solid #edf1ed; }
.chat-form textarea { width: 100%; min-height: 90px; resize: vertical; padding: 13px; border: 1px solid #d1d5db; border-radius: 11px; font-family: inherit; font-size: 14px; box-sizing: border-box; }
.chat-form textarea:focus { outline: none; border-color: #238747; box-shadow: 0 0 0 3px rgba(35,135,71,.12); }
.chat-form-actions { display: flex; justify-content: space-between; align-items: center; margin-top: 12px; gap: 10px; flex-wrap: wrap; }
.chat-send { background: #238747; color: #fff; border: none; padding: 12px 24px; border-radius: 9px; font-weight: 700; cursor: pointer; font-size: 14px; }
.chat-send:hover { background: #176b35; }
.chat-hint { color: #89958d; font-size: 12px; }
.chat-error { background: #fee2e2; color: #991b1b; padding: 11px 14px; border-radius: 9px; margin-bottom: 12px; font-size: 14px; }
.chat-note { padding: 16px 22px; border-top: 1px solid #edf1ed; color: #718078; font-size: 13px; background: #f6f9f6; }
.chat-res-panel { padding: 14px 22px; background: #fffaf0; border-bottom: 1px solid #f3e4bd; display: grid; gap: 10px; }
.chat-res-card { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; background: #fff; border: 1px solid #f0dfae; border-radius: 12px; padding: 12px 14px; }
.chat-res-card.confirmed { border-color: #bfe3c9; background: #f4fbf6; }
.chat-res-info { font-size: 14px; color: #33463b; line-height: 1.5; }
.chat-res-info small { display: block; color: #718078; font-size: 12px; }
.chat-res-pill { display: inline-block; margin-left: 6px; padding: 2px 9px; border-radius: 30px; font-size: 11px; font-weight: 800; background: #fff1c7; color: #8a6100; }
.chat-res-card.confirmed .chat-res-pill { background: #dff3e5; color: #246c3a; }
.chat-res-inline { display: inline-block; margin: 2px 4px 2px 0; }
.chat-res-btn { border: none; background: #238747; color: #fff; padding: 9px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; }
.chat-res-btn:hover { background: #176b35; }
.chat-res-btn.danger { background: #dc2626; }
.chat-res-btn.danger:hover { background: #b91c1c; }
.chat-res-btn.ghost { background: #fff; color: #7a2a2a; border: 1px solid #e3b6b6; }
.chat-reserve { border-top: 1px solid #edf1ed; background: #f6faf6; }
.chat-reserve summary { cursor: pointer; padding: 14px 22px; font-weight: 700; color: #238747; font-size: 14px; list-style: none; }
.chat-reserve summary::-webkit-details-marker { display: none; }
.chat-reserve summary span { font-weight: 600; color: #718078; font-size: 13px; }
.chat-reserve-form { padding: 4px 22px 18px; display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
.chat-reserve-form label { display: block; font-size: 12px; font-weight: 700; color: #627367; margin-bottom: 4px; }
.chat-reserve-form input { width: 100%; height: 40px; padding: 0 11px; border: 1px solid #d1d5db; border-radius: 9px; font-size: 14px; box-sizing: border-box; font-family: inherit; }
.chat-reserve-form .full { grid-column: 1 / -1; }
.chat-reserve-form small { color: #718078; font-size: 12px; }
@media (max-width: 600px) { .chat-reserve-form { grid-template-columns: 1fr; } }
@media (max-width: 600px) { .bubble { max-width: 90%; } .chat-thread { max-height: 420px; } }
</style>

<div class="chat-wrap">

    <a class="chat-back" href="<?= e(url($isAdmin ? 'admin/messages.php' : 'messages.php')) ?>">← Back to messages</a>

    <div class="chat-card">

        <div class="chat-head">
            <div>
                <h1><?= e($otherName) ?></h1>
                <small>
                    <?php if ($conv && !$isAdmin): ?>
                        <?= $iAmBuyer ? 'You are buying from this user' : 'This user is buying from you' ?>
                    <?php elseif ($isAdmin): ?>
                        Admin view (read only)
                    <?php else: ?>
                        New conversation
                    <?php endif; ?>
                </small>
            </div>

            <?php if ($conv && !$isAdmin): ?>
                <span class="chat-role <?= $iAmBuyer ? '' : 'selling' ?>"><?= $iAmBuyer ? 'BUYING' : 'SELLING' ?></span>
            <?php endif; ?>
        </div>

        <div class="chat-product">
            <span>
                About: <strong><?= e($productTitle) ?></strong>
                <?php if ($productGone): ?>
                    (listing removed)
                <?php else: $pp = $conv ? $conv['product_price'] : $product['price']; $pu = $conv ? $conv['product_unit'] : $product['unit']; ?>
                    · <?= e(money($pp)) ?> / <?= e($pu) ?>
                <?php endif; ?>
            </span>
            <?php if (!$productGone): ?>
                <a href="<?= e(url($resProductId > 0 ? 'products.php?product=' . $resProductId . '#product-' . $resProductId : 'products.php?q=' . urlencode($productTitle))) ?>">View listing →</a>
            <?php endif; ?>
        </div>

        <?php if ($activeRes): ?>
            <div class="chat-res-panel">
                <?php foreach ($activeRes as $ar):
                    $sellerSide = !$isAdmin && (int) $ar['seller_id'] === $userId;
                    $buyerSide  = !$isAdmin && (int) $ar['buyer_id'] === $userId;
                    $pending    = $ar['status'] === 'pending';
                ?>
                    <div class="chat-res-card <?= e($ar['status']) ?>">
                        <div class="chat-res-info">
                            <strong><?= e(reservation_kg($ar['quantity'])) ?> kg</strong> of <?= e($productTitle) ?>
                            <span class="chat-res-pill"><?= e(reservation_status_label($ar['status'])) ?></span>
                            <small>
                                <?php if ($pending): ?>
                                    <?= $sellerSide ? 'Waiting for your approval' : 'Waiting for the seller to approve' ?>
                                    <?php if ($ar['expires_at']): ?> · held until <?= e(date('M j, g:i A', strtotime($ar['expires_at']))) ?><?php endif; ?>
                                <?php else: ?>
                                    Reserved for the buyer
                                <?php endif; ?>
                                <?php if ($ar['meetup_date'] || $ar['meetup_location']): ?>
                                    · Meet-up: <?= e(trim(($ar['meetup_date'] ? date('M j, Y', strtotime($ar['meetup_date'])) : '') . ($ar['meetup_date'] && $ar['meetup_location'] ? ' · ' : '') . ($ar['meetup_location'] ?? ''))) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                        <div>
                            <?php if ($sellerSide && $pending): ?>
                                <?php chat_res_form((int) $ar['id'], 'accept', 'Approve'); ?>
                                <?php chat_res_form((int) $ar['id'], 'decline', 'Decline', 'danger', 'Decline this reservation?'); ?>
                            <?php elseif ($sellerSide): ?>
                                <?php chat_res_form((int) $ar['id'], 'complete', 'Mark Completed', '', 'Mark as sold and deduct the kg from your stock?'); ?>
                                <?php chat_res_form((int) $ar['id'], 'cancel', 'Cancel', 'ghost', 'Cancel this reservation? The kg will be released.'); ?>
                            <?php elseif ($buyerSide): ?>
                                <?php chat_res_form((int) $ar['id'], 'cancel', 'Cancel reservation', 'ghost', 'Cancel this reservation?'); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="chat-thread" id="thread">
            <?php if (!$thread): ?>
                <div class="chat-empty">
                    Say hello to <?= e($otherName) ?>! Ask about availability, quantity, or price.
                </div>
            <?php endif; ?>

            <?php foreach ($thread as $m): $mine = (int) $m['sender_id'] === $userId; ?>
                <div class="bubble-row <?= $mine ? 'mine' : 'theirs' ?>">
                    <div class="bubble <?= $mine ? 'mine' : 'theirs' ?>"><?= e($m['body']) ?></div>
                    <div class="bubble-meta">
                        <?= $mine && !$isAdmin ? 'You' : e($m['sender_name']) ?> · <?= e(format_datetime($m['created_at'])) ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <span id="latest"></span>
        </div>

        <?php if ($canReserve): ?>
            <details class="chat-reserve">
                <summary>🧺 Reserve kg of this product <span>· <?= e(reservation_kg($resAvailable)) ?> kg available<?= $isPreHarvest && $resInfo['harvest'] ? ' · pre-harvest, ready ' . e(date('M j', strtotime($resInfo['harvest']))) : '' ?></span></summary>

                <form method="POST" action="<?= e(url('reserve.php')) ?>" class="chat-reserve-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="product_id" value="<?= (int) $resProductId ?>">
                    <input type="hidden" name="from_chat" value="1">

                    <div>
                        <label for="rv-qty">How many kg? (max <?= e(reservation_kg($resAvailable)) ?>)</label>
                        <input id="rv-qty" type="number" name="quantity" min="0.01" max="<?= e($resAvailable) ?>" step="0.01" required>
                    </div>
                    <div>
                        <label for="rv-date">Meet-up date (optional)</label>
                        <input id="rv-date" type="date" name="meetup_date" min="<?= e($minMeetup) ?>">
                    </div>
                    <div class="full">
                        <label for="rv-loc">Meet-up place (optional)</label>
                        <input id="rv-loc" type="text" name="meetup_location" maxlength="255" placeholder="e.g. Mati City public market">
                    </div>
                    <div class="full">
                        <button type="submit" class="chat-send">Send reservation request →</button>
                        <small>The kg are held for you while the seller approves (up to <?= (int) RESERVATION_HOLD_HOURS ?> hours).</small>
                    </div>
                </form>
            </details>
        <?php endif; ?>

        <?php if ($isAdmin): ?>

            <div class="chat-note">Admins can read conversations but cannot send messages.</div>

        <?php else: ?>

            <form method="POST" class="chat-form">
                <?= csrf_field() ?>

                <?php if ($conv): ?>
                    <input type="hidden" name="conversation_id" value="<?= (int) $conv['id'] ?>">
                <?php else: ?>
                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                <?php endif; ?>

                <?php foreach ($errors as $err): ?>
                    <div class="chat-error"><?= e($err) ?></div>
                <?php endforeach; ?>

                <textarea
                    name="body"
                    required
                    maxlength="5000"
                    placeholder="<?= $conv ? 'Write a reply...' : 'Hello! I would like to ask about this product...' ?>"
                ><?= e($_POST['body'] ?? '') ?></textarea>

                <div class="chat-form-actions">
                    <span class="chat-hint">Maximum 5,000 characters.</span>
                    <button type="submit" class="chat-send"><?= $conv ? 'Send reply →' : 'Send message →' ?></button>
                </div>
            </form>

        <?php endif; ?>

    </div>
</div>

<script>
    // Open the chat at the newest message.
    (function () {
        var t = document.getElementById('thread');
        if (t) { t.scrollTop = t.scrollHeight; }
    })();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
