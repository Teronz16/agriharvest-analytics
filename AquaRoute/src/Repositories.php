<?php
/*
 * REPOSITORIES  (design pattern: Repository)
 * -------------------------------------------------------------------------
 * Every SQL query in the system lives in this file. The services call these
 * methods and never write SQL themselves. All queries use PDO prepared
 * statements (the "?" placeholders), which protects against SQL injection.
 *
 * Contents:
 *   1. Repo           base class with 3 helpers (rows, row, run)
 *   2. UserRepo       users, passwords, login attempts
 *   3. AddressRepo    customer delivery addresses
 *   4. ProductRepo    refill / new gallon products and prices
 *   5. OrderRepo      orders, items, payments, deliveries, gallon ledger, reports
 *   6. ScheduleRepo   recurring delivery schedules
 *   7. SmsLogRepo     SMS notification history
 */


// ---------------------------------------------------------------------------
// 1. Base class
// ---------------------------------------------------------------------------
abstract class Repo
{
    public function __construct(protected PDO $db)
    {
    }

    /** Run a SELECT and return all rows. */
    protected function rows($sql, $params = [])
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Run a SELECT and return the first row (or null). */
    protected function row($sql, $params = [])
    {
        return $this->rows($sql, $params)[0] ?? null;
    }

    /** Run an INSERT / UPDATE / DELETE and return the new auto-increment id. */
    protected function run($sql, $params = [])
    {
        $this->db->prepare($sql)->execute($params);
        return (int) $this->db->lastInsertId();
    }
}


// ---------------------------------------------------------------------------
// 2. Users
// ---------------------------------------------------------------------------
class UserRepo extends Repo
{
    /** SQL snippet: gallons a customer holds = delivered minus returned. */
    const BALANCE = "(SELECT COALESCE(SUM(IF(type='delivered', qty, -qty)), 0)
                      FROM gallon_transactions
                      WHERE customer_id = users.id)";

    public function byEmail($email)
    {
        return $this->row('SELECT * FROM users WHERE email = ?', [$email]);
    }

    public function find($id)
    {
        return $this->row(
            'SELECT id, name, email, phone, role, status, ' . self::BALANCE . ' balance
             FROM users WHERE id = ?',
            [$id]
        );
    }

    public function create($name, $email, $phone, $passwordHash, $role)
    {
        return $this->run(
            'INSERT INTO users(name, email, phone, password, role) VALUES(?, ?, ?, ?, ?)',
            [$name, $email, $phone, $passwordHash, $role]
        );
    }

    public function byRole($role)
    {
        return $this->rows(
            'SELECT id, name, email, phone, status, ' . self::BALANCE . ' balance
             FROM users WHERE role = ? ORDER BY name',
            [$role]
        );
    }

    /** Activate / deactivate a user (admin accounts are protected). */
    public function setStatus($id, $status)
    {
        $this->run("UPDATE users SET status = ? WHERE id = ? AND role <> 'admin'", [$status, $id]);
    }

    public function updateProfile($id, $name, $phone)
    {
        $this->run('UPDATE users SET name = ?, phone = ? WHERE id = ?', [$name, $phone, $id]);
    }

    public function pwHash($id)
    {
        return $this->row('SELECT password FROM users WHERE id = ?', [$id])['password'] ?? '';
    }

    public function setPassword($id, $passwordHash)
    {
        $this->run('UPDATE users SET password = ? WHERE id = ?', [$passwordHash, $id]);
    }

    // --- login throttling (5 wrong attempts in 15 minutes = locked) ---

    public function failCount($email, $ip)
    {
        $row = $this->row(
            'SELECT COUNT(*) n FROM login_attempts
             WHERE email = ? AND ip = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)',
            [$email, $ip]
        );
        return (int) $row['n'];
    }

    public function logFail($email, $ip)
    {
        $this->run('INSERT INTO login_attempts(email, ip) VALUES(?, ?)', [$email, $ip]);
    }

    public function clearFails($email, $ip)
    {
        $this->run('DELETE FROM login_attempts WHERE email = ? AND ip = ?', [$email, $ip]);
    }
}


// ---------------------------------------------------------------------------
// 3. Addresses
// ---------------------------------------------------------------------------
class AddressRepo extends Repo
{
    /** All addresses of one user. */
    public function of($userId)
    {
        return $this->rows('SELECT * FROM addresses WHERE user_id = ?', [$userId]);
    }

    public function add($userId, $label, $address)
    {
        return $this->run(
            'INSERT INTO addresses(user_id, label, address) VALUES(?, ?, ?)',
            [$userId, $label, $address]
        );
    }

    /** "AND user_id = ?" makes sure users can only change their own address. */
    public function update($id, $userId, $label, $address)
    {
        $this->run(
            'UPDATE addresses SET label = ?, address = ? WHERE id = ? AND user_id = ?',
            [$label, $address, $id, $userId]
        );
    }

    public function delete($id, $userId)
    {
        $this->run('DELETE FROM addresses WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /** Does this address belong to this user? */
    public function owns($userId, $id)
    {
        return (bool) $this->row(
            'SELECT id FROM addresses WHERE id = ? AND user_id = ?',
            [$id, $userId]
        );
    }
}


// ---------------------------------------------------------------------------
// 4. Products
// ---------------------------------------------------------------------------
class ProductRepo extends Repo
{
    public function all()
    {
        return $this->rows('SELECT * FROM products ORDER BY id');
    }

    public function find($id)
    {
        return $this->row('SELECT * FROM products WHERE id = ?', [$id]);
    }

    /** $type is 'refill' or 'new'. */
    public function byType($type)
    {
        return $this->row('SELECT * FROM products WHERE type = ? AND active = 1', [$type]);
    }

    public function setPrice($id, $price)
    {
        $this->run('UPDATE products SET price = ? WHERE id = ?', [$price, $id]);
    }
}


// ---------------------------------------------------------------------------
// 5. Orders (also payments, deliveries, gallon ledger and reports)
// ---------------------------------------------------------------------------
class OrderRepo extends Repo
{
    /** Base SELECT used by list() and find(): order + customer + address + driver + payment + item summary. */
    const SQL = "SELECT o.*,
                        c.name  customer,
                        c.phone cphone,
                        a.address,
                        d.name  driver,
                        p.status pay_status,
                        p.amount,
                        (SELECT GROUP_CONCAT(
                                    CONCAT(pr.name, ' x', i.final_qty,
                                           IF(i.final_qty <> i.qty, CONCAT(' (orig ', i.qty, ')'), ''))
                                    SEPARATOR ', ')
                         FROM order_items i
                         JOIN products pr ON pr.id = i.product_id
                         WHERE i.order_id = o.id) items
                 FROM orders o
                 JOIN users c           ON c.id = o.customer_id
                 JOIN addresses a       ON a.id = o.address_id
                 LEFT JOIN users d      ON d.id = o.driver_id
                 LEFT JOIN payments p   ON p.order_id = o.id ";

    // --- reading orders ---

    /** $where and $order are written by our own code (never by users); user values go in $params. */
    public function list($where = '1', $params = [], $order = 'o.delivery_date DESC, o.id DESC')
    {
        return $this->rows(self::SQL . "WHERE $where ORDER BY $order", $params);
    }

    public function find($id)
    {
        return $this->row(self::SQL . 'WHERE o.id = ?', [$id]);
    }

    public function isActiveDriver($id)
    {
        return (bool) $this->row(
            "SELECT id FROM users WHERE id = ? AND role = 'driver' AND status = 'active'",
            [$id]
        );
    }

    // --- creating an order ---

    public function insert($customerId, $addressId, $scheduleId, $date, $time, $total)
    {
        return $this->run(
            'INSERT INTO orders(customer_id, address_id, schedule_id, delivery_date, delivery_time, total)
             VALUES(?, ?, ?, ?, ?, ?)',
            [$customerId, $addressId, $scheduleId, $date, $time, $total]
        );
    }

    public function addItem($orderId, $productId, $qty, $price)
    {
        $this->run(
            'INSERT INTO order_items(order_id, product_id, qty, final_qty, unit_price) VALUES(?, ?, ?, ?, ?)',
            [$orderId, $productId, $qty, $qty, $price]
        );
    }

    public function addPayment($orderId, $amount)
    {
        $this->run('INSERT INTO payments(order_id, amount) VALUES(?, ?)', [$orderId, $amount]);
    }

    // --- changing an order ---

    public function setStatus($id, $status)
    {
        $this->run('UPDATE orders SET status = ? WHERE id = ?', [$status, $id]);
    }

    public function assign($id, $driverId, $date, $time, $status)
    {
        $this->run(
            'UPDATE orders SET driver_id = ?, delivery_date = ?, delivery_time = ?, status = ? WHERE id = ?',
            [$driverId, $date, $time, $status, $id]
        );
    }

    public function contacted($id)
    {
        $this->run('UPDATE orders SET contacted_at = NOW() WHERE id = ?', [$id]);
    }

    /** Driver adds extra gallons: log it, raise the item quantity, then recompute order total and unpaid payment. */
    public function addExtra($orderId, $qty, $addedBy)
    {
        $this->run(
            'INSERT INTO order_adjustments(order_id, added_qty, added_by) VALUES(?, ?, ?)',
            [$orderId, $qty, $addedBy]
        );

        // Prefer the "refill" line; otherwise use the first line of the order.
        $item = $this->row(
            "SELECT i.id FROM order_items i
             JOIN products p ON p.id = i.product_id
             WHERE i.order_id = ?
             ORDER BY p.type = 'refill' DESC, i.id
             LIMIT 1",
            [$orderId]
        );
        $this->run('UPDATE order_items SET final_qty = final_qty + ? WHERE id = ?', [$qty, $item['id']]);

        $this->run(
            'UPDATE orders
             SET total = (SELECT SUM(final_qty * unit_price) FROM order_items WHERE order_id = ?)
             WHERE id = ?',
            [$orderId, $orderId]
        );
        $this->run(
            "UPDATE payments
             SET amount = (SELECT total FROM orders WHERE id = ?)
             WHERE order_id = ? AND status = 'unpaid'",
            [$orderId, $orderId]
        );
    }

    // --- deliveries and the gallon ledger ---

    public function logDelivery($orderId, $driverId, $status, $deliveredQty, $returnedQty, $reason)
    {
        $this->run(
            'INSERT INTO deliveries(order_id, driver_id, status, delivered_qty, returned_qty, reason)
             VALUES(?, ?, ?, ?, ?, ?)',
            [$orderId, $driverId, $status, $deliveredQty, $returnedQty, $reason]
        );
    }

    /** Record gallons moving to ('delivered') or back from ('returned') a customer. Zero is ignored. */
    public function gallons($customerId, $orderId, $type, $qty)
    {
        if ($qty > 0) {
            $this->run(
                'INSERT INTO gallon_transactions(customer_id, order_id, type, qty) VALUES(?, ?, ?, ?)',
                [$customerId, $orderId, $type, $qty]
            );
        }
    }

    /** Gallons one customer holds right now. */
    public function balance($customerId)
    {
        $row = $this->row(
            "SELECT COALESCE(SUM(IF(type='delivered', qty, -qty)), 0) b
             FROM gallon_transactions WHERE customer_id = ?",
            [$customerId]
        );
        return (int) $row['b'];
    }

    /** Ledger lines. Pass a customer id for one customer, or null for everyone (admin). */
    public function gallonLog($customerId = null)
    {
        return $this->rows(
            'SELECT g.*, u.name customer
             FROM gallon_transactions g
             JOIN users u ON u.id = g.customer_id
             WHERE (? IS NULL OR g.customer_id = ?)
             ORDER BY g.id DESC
             LIMIT 200',
            [$customerId, $customerId]
        );
    }

    // --- payments ---

    public function payments($customerId = null)
    {
        return $this->rows(
            'SELECT p.*, u.name customer, o.delivery_date
             FROM payments p
             JOIN orders o ON o.id = p.order_id
             JOIN users u  ON u.id = o.customer_id
             WHERE (? IS NULL OR o.customer_id = ?)
             ORDER BY p.id DESC',
            [$customerId, $customerId]
        );
    }

    public function pay($id)
    {
        $this->run("UPDATE payments SET status = 'paid', paid_at = NOW() WHERE id = ?", [$id]);
    }

    // --- admin dashboard ---

    public function report()
    {
        return [
            // Sales of the last 14 days (delivered orders only)
            'sales' => $this->rows(
                "SELECT delivery_date day, COUNT(*) orders, SUM(total) total
                 FROM orders WHERE status = 'delivered'
                 GROUP BY delivery_date ORDER BY day DESC LIMIT 14"
            ),
            // Number of orders per status
            'status' => $this->rows('SELECT status, COUNT(*) n FROM orders GROUP BY status'),
            // The four summary cards
            'cards' => $this->row(
                "SELECT (SELECT COUNT(*) FROM users WHERE role = 'customer')             customers,
                        (SELECT COUNT(*) FROM orders WHERE status = 'pending')           pending,
                        (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status='paid') paid,
                        (SELECT COALESCE(SUM(IF(type='delivered', qty, -qty)), 0)
                         FROM gallon_transactions)                                       gallons_out"
            ),
        ];
    }
}


// ---------------------------------------------------------------------------
// 6. Delivery schedules (daily / weekly / biweekly)
// ---------------------------------------------------------------------------
class ScheduleRepo extends Repo
{
    /** Pass a customer id for one customer, or null for everyone (admin). */
    public function list($customerId = null)
    {
        return $this->rows(
            'SELECT s.*, u.name customer, a.address
             FROM delivery_schedules s
             JOIN users u     ON u.id = s.customer_id
             JOIN addresses a ON a.id = s.address_id
             WHERE (? IS NULL OR s.customer_id = ?)
             ORDER BY s.id DESC',
            [$customerId, $customerId]
        );
    }

    public function active()
    {
        return $this->rows("SELECT * FROM delivery_schedules WHERE status = 'active'");
    }

    public function find($id)
    {
        return $this->row('SELECT * FROM delivery_schedules WHERE id = ?', [$id]);
    }

    public function create($customerId, $addressId, $frequency, $dayOfWeek, $time, $qty)
    {
        return $this->run(
            'INSERT INTO delivery_schedules(customer_id, address_id, frequency, day_of_week, delivery_time, qty)
             VALUES(?, ?, ?, ?, ?, ?)',
            [$customerId, $addressId, $frequency, $dayOfWeek, $time, $qty]
        );
    }

    public function setStatus($id, $status)
    {
        $this->run('UPDATE delivery_schedules SET status = ? WHERE id = ?', [$status, $id]);
    }

    public function skip($id)
    {
        $this->run('UPDATE delivery_schedules SET skip_next = 1 WHERE id = ?', [$id]);
    }

    /** Called after the generator handled this schedule for $date. */
    public function generated($id, $date)
    {
        $this->run(
            'UPDATE delivery_schedules SET skip_next = 0, last_generated = ? WHERE id = ?',
            [$date, $id]
        );
    }
}


// ---------------------------------------------------------------------------
// 7. SMS log
// ---------------------------------------------------------------------------
class SmsLogRepo extends Repo
{
    public function add($to, $message, $provider, $status)
    {
        return $this->run(
            'INSERT INTO sms_log(recipient, message, provider, status) VALUES(?, ?, ?, ?)',
            [$to, $message, $provider, $status]
        );
    }

    public function recent()
    {
        return $this->rows('SELECT * FROM sms_log ORDER BY id DESC LIMIT 100');
    }
}
