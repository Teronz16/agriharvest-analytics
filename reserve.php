<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/reservation_helpers.php';

require_login();
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('products.php');
}

$user    = current_user();
$buyerId = (int) $user['id'];

$productId = (int) ($_POST['product_id'] ?? 0);
$fromChat  = !empty($_POST['from_chat']);

// Where to go back to when something is wrong.
$backOnError = $fromChat && $productId > 0
    ? 'message.php?product_id=' . $productId   // message.php opens the existing chat if there is one
    : 'products.php';

if (($user['role'] ?? '') === 'admin') {
    flash('error', 'Admin accounts cannot reserve products.');
    redirect('products.php');
}

$qty      = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
$location = trim((string) ($_POST['meetup_location'] ?? ''));
$dateRaw  = trim((string) ($_POST['meetup_date'] ?? ''));
$note     = trim((string) ($_POST['note'] ?? ''));

if ($productId <= 0 || $qty === false || $qty < 0.01) {
    flash('error', 'Enter a valid quantity to reserve.');
    redirect($backOnError);
}
$qty = round($qty, 2);

$meetupDate = null;
if ($dateRaw !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $dateRaw);
    if (!$d || $d->format('Y-m-d') !== $dateRaw || $dateRaw < date('Y-m-d')) {
        flash('error', 'Please choose a valid meet-up date (today or later).');
        redirect($backOnError);
    }
    $meetupDate = $dateRaw;
}

expire_stale_reservations();

$pdo = db();
try {
    $pdo->beginTransaction();

    // Lock the product row so two buyers cannot take the same kg.
    $stmt = $pdo->prepare(
        'SELECT id, user_id, name, variety, quantity, reserved_quantity, status, listing_type, expected_harvest_date
         FROM products WHERE id = ? FOR UPDATE'
    );
    $stmt->execute([$productId]);
    $p = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$p || $p['status'] === 'Unavailable' || (int) $p['user_id'] <= 0) {
        throw new RuntimeException('This product is no longer available.');
    }
    if ((int) $p['user_id'] === $buyerId) {
        throw new RuntimeException('You cannot reserve your own product.');
    }
    if ($meetupDate !== null && $p['listing_type'] === 'pre_harvest'
        && !empty($p['expected_harvest_date']) && $meetupDate < $p['expected_harvest_date']) {
        throw new RuntimeException(
            'Meet-up date must be on or after the expected harvest date (' . $p['expected_harvest_date'] . ').'
        );
    }

    $available = reservation_available($p);
    if ($qty > $available + 0.0001) {
        throw new RuntimeException('Only ' . reservation_kg($available) . ' kg is still available.');
    }

    $expires = date('Y-m-d H:i:s', time() + RESERVATION_HOLD_HOURS * 3600);

    $pdo->prepare(
        'INSERT INTO reservations
         (product_id, buyer_id, seller_id, quantity, status, meetup_location, meetup_date, note, expires_at)
         VALUES (?, ?, ?, ?, \'pending\', ?, ?, ?, ?)'
    )->execute([
        $productId, $buyerId, (int) $p['user_id'], $qty,
        $location !== '' ? mb_substr($location, 0, 255) : null,
        $meetupDate,
        $note !== '' ? mb_substr($note, 0, 255) : null,
        $expires,
    ]);

    // Hold the kg right away so nobody else can take them while the seller decides.
    $pdo->prepare('UPDATE products SET reserved_quantity = reserved_quantity + ? WHERE id = ?')
        ->execute([$qty, $productId]);

    // Tell the seller inside the chat (creates the chat if the buyer never messaged first).
    $reservation = [
        'product_id'      => $productId,
        'buyer_id'        => $buyerId,
        'seller_id'       => (int) $p['user_id'],
        'quantity'        => $qty,
        'meetup_date'     => $meetupDate,
        'meetup_location' => $location !== '' ? $location : null,
    ];
    reservation_notify($pdo, $reservation, $buyerId, 'requested');
    if ($note !== '') {
        $convId = reservation_find_conversation($pdo, $productId, $buyerId);
        if ($convId > 0) {
            $pdo->prepare('INSERT INTO messages (conversation_id, sender_id, body) VALUES (?, ?, ?)')
                ->execute([$convId, $buyerId, mb_substr($note, 0, 255)]);
        }
    }

    $pdo->commit();

    $convId = reservation_find_conversation($pdo, $productId, $buyerId);
    flash('success', 'Reservation sent. ' . reservation_kg($qty) . ' kg of ' . $p['name']
        . ' is on hold while the seller approves it (up to ' . RESERVATION_HOLD_HOURS . ' hours).');
    redirect($convId > 0 ? 'message.php?id=' . $convId . '#latest' : 'reservations.php');

} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    flash('error', $e->getMessage());
    redirect($backOnError);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    flash('error', 'Could not save your reservation. Did you run database/reservations.sql?');
    redirect($backOnError);
}
