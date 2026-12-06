<?php
/**
 * Reservation helpers.
 * Rule: products.quantity = total kg still owned by the seller.
 *       products.reserved_quantity = kg on hold (pending + confirmed).
 *       Available = quantity - reserved_quantity.
 * Held kg are released when a reservation is declined / cancelled / expired.
 * On "completed" the kg are permanently deducted from quantity.
 */

const RESERVATION_HOLD_HOURS = 24; // pending requests auto-expire after this

function reservation_available(array $product): float
{
    return max(0.0, round((float) $product['quantity'] - (float) ($product['reserved_quantity'] ?? 0), 2));
}

/** Release kg held by pending reservations that were never answered. */
function expire_stale_reservations(): void
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $rows = $pdo->query(
            "SELECT id, product_id, quantity FROM reservations
             WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < NOW()
             FOR UPDATE"
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $r) {
            $pdo->prepare("UPDATE reservations SET status = 'expired' WHERE id = ?")->execute([$r['id']]);
            $pdo->prepare(
                'UPDATE products SET reserved_quantity = GREATEST(0, reserved_quantity - ?) WHERE id = ?'
            )->execute([$r['quantity'], $r['product_id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

function reservation_status_label(string $status): string
{
    return [
        'pending'   => 'Pending',
        'confirmed' => 'Confirmed',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'declined'  => 'Declined',
        'expired'   => 'Expired',
    ][$status] ?? ucfirst($status);
}


function reservation_kg($n): string
{
    return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
}

/** Number of pending reservation requests waiting for this seller's approval. */
function pending_reservation_count(int $sellerId): int
{
    try {
        $s = db()->prepare(
            "SELECT COUNT(*) FROM reservations
             WHERE seller_id = ? AND status = 'pending'
               AND (expires_at IS NULL OR expires_at > NOW())"
        );
        $s->execute([$sellerId]);
        return (int) $s->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** Find the chat (conversation) between a buyer and the seller of a product. */
function reservation_find_conversation(PDO $pdo, int $productId, int $buyerId): int
{
    $s = $pdo->prepare('SELECT id FROM conversations WHERE product_id = ? AND buyer_id = ? LIMIT 1');
    $s->execute([$productId, $buyerId]);
    return (int) $s->fetchColumn();
}

/** Find the chat, or create it if the buyer never messaged the seller. */
function reservation_conversation(PDO $pdo, int $productId, int $buyerId, int $sellerId, string $productName): int
{
    $pdo->prepare(
        'INSERT IGNORE INTO conversations (product_id, product_name, buyer_id, seller_id) VALUES (?, ?, ?, ?)'
    )->execute([$productId, $productName, $buyerId, $sellerId]);

    return reservation_find_conversation($pdo, $productId, $buyerId);
}

/**
 * Post an automatic message in the buyer/seller chat about a reservation.
 * $r = reservation row (product_id, buyer_id, seller_id, quantity, meetup_date, meetup_location).
 * $event = requested | confirmed | declined | cancelled | completed
 * Never throws: a failed message must not undo the reservation.
 */
function reservation_notify(PDO $pdo, array $r, int $actorId, string $event): void
{
    try {
        $s = $pdo->prepare('SELECT id, name, variety, price FROM products WHERE id = ?');
        $s->execute([(int) $r['product_id']]);
        $p = $s->fetch(PDO::FETCH_ASSOC);
        if (!$p) {
            return;
        }

        $title = $p['name'] . (!empty($p['variety']) ? ' (' . $p['variety'] . ')' : '');
        $kg    = reservation_kg($r['quantity']);
        $total = '₱' . number_format((float) $r['quantity'] * (float) $p['price'], 2);

        $meet = [];
        if (!empty($r['meetup_date'])) {
            $meet[] = date('M j, Y', strtotime($r['meetup_date']));
        }
        if (!empty($r['meetup_location'])) {
            $meet[] = $r['meetup_location'];
        }
        $meetText = $meet ? ' Meet-up: ' . implode(' · ', $meet) . '.' : '';

        $body = [
            'requested' => "🧺 Reservation request: {$kg} kg of {$title} ({$total}).{$meetText} Status: Pending. "
                         . 'The seller needs to approve it within ' . RESERVATION_HOLD_HOURS . ' hours or it is released automatically.',
            'confirmed' => "✅ Reservation confirmed: {$kg} kg of {$title} is now reserved for you.{$meetText}",
            'declined'  => "❌ Reservation declined: the {$kg} kg of {$title} was released back to the listing.",
            'cancelled' => "🚫 Reservation cancelled: the {$kg} kg of {$title} was released back to the listing.",
            'completed' => "🎉 Sold: {$kg} kg of {$title} marked as completed ({$total}).",
        ][$event] ?? null;

        if ($body === null) {
            return;
        }

        $convId = reservation_conversation(
            $pdo, (int) $r['product_id'], (int) $r['buyer_id'], (int) $r['seller_id'], (string) $p['name']
        );
        if ($convId <= 0) {
            return;
        }

        $pdo->prepare('INSERT INTO messages (conversation_id, sender_id, body) VALUES (?, ?, ?)')
            ->execute([$convId, $actorId, $body]);
        $pdo->prepare('UPDATE conversations SET updated_at = NOW() WHERE id = ?')->execute([$convId]);
    } catch (Throwable $e) {
        // ignore: the reservation itself is already saved
    }
}
