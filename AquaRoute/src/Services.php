<?php
/*
 * SERVICES  (design pattern: Service Layer)
 * -------------------------------------------------------------------------
 * Business rules and server-side validation live here. A service checks the
 * input, applies the rules, then calls a repository to read or save data.
 * Services never write SQL. Both api/index.php and cron/generate_orders.php
 * use these same classes, so the rules are written only once.
 *
 * Contents:
 *   1. Validate         shared input validators
 *   2. AuthService      register, login, change password
 *   3. OrderService     place, cancel and assign orders
 *   4. DeliveryService  what a driver can do with an assigned order
 *   5. ScheduleService  customer schedules + the daily order generator
 *   6. SMS              Notifier interface, Strategy classes, Factory, Sms facade
 *   7. WeatherService   OpenWeatherMap forecast (free key), Open-Meteo as fallback
 *   8. GeocodeService   address -> latitude/longitude (OpenStreetMap Nominatim) for the map
 */


// ---------------------------------------------------------------------------
// 1. Validate: the REAL input checks.
//    (The JavaScript rules in assets/js/app.js are only for convenience.)
// ---------------------------------------------------------------------------
class Validate
{
    /** Trimmed text, required and not longer than $max characters. */
    public static function text(string $value, string $label, int $max = 100, bool $required = true): string
    {
        $value = trim($value);

        if ($required && $value === '') {
            throw new InvalidArgumentException("$label is required.");
        }
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException("$label must be at most $max characters.");
        }
        return $value;
    }

    /** Optional phone number: digits, +, - and spaces, 7 to 15 characters. */
    public static function phone(?string $value): string
    {
        $value = trim((string) $value);

        if ($value !== '' && !preg_match('/^[0-9+\-\s]{7,15}$/', $value)) {
            throw new InvalidArgumentException('Enter a valid phone number.');
        }
        return $value;
    }

    /** Time like 09:30 (24-hour). Returns "HH:MM". Empty uses $default. */
    public static function time(?string $value, string $default = '09:00'): string
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value)) {
            throw new InvalidArgumentException('Invalid time.');
        }
        return substr($value, 0, 5);
    }

    /** Real calendar date in YYYY-MM-DD format. */
    public static function date(?string $value): string
    {
        $looksRight = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value);

        if (!$looksRight || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            throw new InvalidArgumentException('Invalid date.');
        }
        return $value;
    }

    /** Whole number between $min and $max. */
    public static function qty($value, string $label = 'Quantity', int $min = 0, int $max = 50): int
    {
        if (!is_numeric($value) || (int) $value != $value) {
            throw new InvalidArgumentException("$label must be a whole number.");
        }
        $value = (int) $value;

        if ($value < $min || $value > $max) {
            throw new InvalidArgumentException("$label must be between $min and $max.");
        }
        return $value;
    }

    /** 8 to 72 characters (72 is the limit of bcrypt hashing). */
    public static function password(string $password): void
    {
        if (strlen($password) < 8 || strlen($password) > 72) {
            throw new InvalidArgumentException('Password must be 8 to 72 characters.');
        }
    }
}


// ---------------------------------------------------------------------------
// 2. AuthService: registration, login, change password
// ---------------------------------------------------------------------------
class AuthService
{
    public function __construct(private UserRepo $users)
    {
    }

    /** Create an account. Customers register themselves; the admin creates drivers. */
    public function register(array $in, string $role = 'customer'): int
    {
        $name     = Validate::text((string) ($in['name'] ?? ''), 'Name');
        $email    = strtolower(trim($in['email'] ?? ''));
        $password = (string) ($in['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
            throw new InvalidArgumentException('Enter a valid email.');
        }
        Validate::password($password);
        $phone = Validate::phone($in['phone'] ?? '');

        if ($this->users->byEmail($email)) {
            throw new InvalidArgumentException('That email is already registered.');
        }

        // Never store the real password: only its hash.
        return $this->users->create($name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $role);
    }

    public function changePassword(int $userId, array $in): void
    {
        if (!password_verify($in['current'] ?? '', $this->users->pwHash($userId))) {
            throw new InvalidArgumentException('Current password is wrong.');
        }
        Validate::password((string) ($in['new'] ?? ''));

        $this->users->setPassword($userId, password_hash($in['new'], PASSWORD_DEFAULT));
    }

    /** Check the credentials and start the session. Returns the logged-in user. */
    public function login(array $in): array
    {
        $email = strtolower(trim($in['email'] ?? ''));
        $ip    = $_SERVER['REMOTE_ADDR'] ?? 'cli';

        // 1. Throttle: 5 wrong attempts in 15 minutes locks this email + IP.
        if ($this->users->failCount($email, $ip) >= 5) {
            throw new InvalidArgumentException('Too many failed attempts. Try again in 15 minutes.');
        }

        // 2. Check the account and the password.
        $user = $this->users->byEmail($email);
        $valid = $user
            && $user['status'] === 'active'
            && password_verify($in['password'] ?? '', $user['password']);

        if (!$valid) {
            $this->users->logFail($email, $ip);
            throw new InvalidArgumentException('Wrong email or password.');
        }
        $this->users->clearFails($email, $ip);

        // 3. COOKIE: "Remember my email" keeps the email for 30 days.
        $cookie = ['path' => '/', 'httponly' => true, 'samesite' => 'Lax'];
        if (!empty($in['remember'])) {
            setcookie('aq_email', $email, $cookie + ['expires' => time() + 30 * 24 * 3600]);
        } else {
            setcookie('aq_email', '', $cookie + ['expires' => time() - 3600]);   // delete the cookie
        }

        // 4. SESSION: new session id (prevents session fixation) and remember who logged in.
        session_regenerate_id(true);
        return $_SESSION['user'] = [
            'id'   => (int) $user['id'],
            'name' => $user['name'],
            'role' => $user['role'],
        ];
    }
}


// ---------------------------------------------------------------------------
// 3. OrderService: place, cancel, assign
// ---------------------------------------------------------------------------
class OrderService
{
    public function __construct(
        private PDO $db,
        private OrderRepo $orders,
        private ProductRepo $products,
        private AddressRepo $addr
    ) {
    }

    /**
     * Place an order. $scheduleId is set only when the daily generator creates it.
     * Expected $in: address_id, delivery_date, delivery_time, items[] of {product_id, qty}.
     */
    public function create(int $customerId, array $in, ?int $scheduleId = null): int
    {
        // --- validate ---
        if (!$this->addr->owns($customerId, (int) ($in['address_id'] ?? 0))) {
            throw new InvalidArgumentException('Choose a saved delivery address.');
        }

        $date = Validate::date($in['delivery_date'] ?? '');
        if ($date < date('Y-m-d')) {
            throw new InvalidArgumentException('Delivery date must be today or later.');
        }
        if ($date > date('Y-m-d', strtotime('+1 year'))) {
            throw new InvalidArgumentException('Delivery date is too far ahead.');
        }
        $time = Validate::time($in['delivery_time'] ?? null);

        // --- build the item list and the total (prices always come from the database) ---
        $items = [];
        $total = 0;
        foreach ($in['items'] ?? [] as $item) {
            $qty = Validate::qty($item['qty'] ?? 0, 'Quantity');
            if ($qty === 0) {
                continue;                       // skip lines with zero gallons
            }
            $product = $this->products->find((int) ($item['product_id'] ?? 0));
            if (!$product || !$product['active']) {
                throw new InvalidArgumentException('Unknown product.');
            }
            $items[] = [$product['id'], $qty, $product['price']];
            $total  += $qty * $product['price'];
        }
        if (!$items) {
            throw new InvalidArgumentException('Add at least one gallon.');
        }

        // --- save order + items + payment together: all succeed or none (transaction) ---
        $this->db->beginTransaction();
        try {
            $orderId = $this->orders->insert($customerId, (int) $in['address_id'], $scheduleId, $date, $time, $total);
            foreach ($items as $line) {
                $this->orders->addItem($orderId, ...$line);
            }
            $this->orders->addPayment($orderId, $total);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $orderId;
    }

    /** Cancel an order. Customers can only cancel their own. */
    public function cancel(array $user, int $id): void
    {
        $order = $this->orders->find($id);

        if (!$order || ($user['role'] === 'customer' && $order['customer_id'] != $user['id'])) {
            throw new InvalidArgumentException('Order not found.');
        }
        if (!in_array($order['status'], ['pending', 'assigned', 'failed'])) {
            throw new InvalidArgumentException('This order can no longer be cancelled.');
        }
        $this->orders->setStatus($id, 'cancelled');
    }

    /** Admin assigns (or reschedules) an order to a driver and the customer gets an SMS. */
    public function assign(int $id, array $in): void
    {
        $order = $this->orders->find($id);
        if (!$order) {
            throw new InvalidArgumentException('Order not found.');
        }
        if (in_array($order['status'], ['delivered', 'cancelled'])) {
            throw new InvalidArgumentException('This order is closed.');
        }

        $driverId = (int) ($in['driver_id'] ?? 0) ?: null;
        if ($driverId && !$this->orders->isActiveDriver($driverId)) {
            throw new InvalidArgumentException('Choose an active driver.');
        }

        $date = Validate::date($in['delivery_date'] ?? $order['delivery_date']);
        if ($date < date('Y-m-d')) {
            throw new InvalidArgumentException('Delivery date must be today or later.');
        }
        $time = Validate::time($in['delivery_time'] ?? null, substr($order['delivery_time'], 0, 5));

        $this->orders->assign($id, $driverId, $date, $time, $driverId ? 'assigned' : 'pending');

        if ($driverId) {
            Sms::send($order['cphone'], "AquaRoute: Your order #$id is scheduled for $date. The driver will contact you before delivery.");
        }
    }
}


// ---------------------------------------------------------------------------
// 4. DeliveryService: what a driver can do with an assigned order
//    Actions: contact | extra | fail | complete
// ---------------------------------------------------------------------------
class DeliveryService
{
    public function __construct(private PDO $db, private OrderRepo $orders)
    {
    }

    public function act(int $orderId, array $user, array $in): void
    {
        // A driver can only work on orders assigned to him that are still open.
        $order = $this->orders->find($orderId);
        if (!$order || $order['driver_id'] != $user['id'] || $order['status'] !== 'assigned') {
            throw new InvalidArgumentException('Delivery not available.');
        }

        $action = $in['action'] ?? '';

        if ($action === 'contact') {
            $this->orders->contacted($orderId);
            return;
        }

        if ($action === 'extra') {
            $qty = Validate::qty($in['qty'] ?? 0, 'Extra gallons', 1, 20);
            $this->orders->addExtra($orderId, $qty, $user['id']);
            return;
        }

        if ($action === 'fail') {
            $reason = Validate::text((string) ($in['reason'] ?? ''), 'Reason', 255);
            $this->orders->logDelivery($orderId, $user['id'], 'failed', 0, 0, $reason);
            $this->orders->setStatus($orderId, 'failed');
            Sms::send($order['cphone'], "AquaRoute: Delivery of order #$orderId was unsuccessful ($reason). We will reschedule it.");
            return;
        }

        if ($action === 'complete') {
            $this->complete($order, $user, $in);
            return;
        }

        throw new InvalidArgumentException('Unknown action.');
    }

    /** Delivery done: log it and update the customer's gallon ledger. */
    private function complete(array $order, array $user, array $in): void
    {
        $orderId   = $order['id'];
        $delivered = Validate::qty($in['delivered'] ?? '', 'Delivered gallons', 0, 100);
        $returned  = Validate::qty($in['returned'] ?? '', 'Returned gallons', 0, 100);

        // A customer cannot return more empties than he holds (including the ones just delivered).
        if ($returned > $this->orders->balance($order['customer_id']) + $delivered) {
            throw new InvalidArgumentException('Returned gallons exceed the gallons this customer holds.');
        }

        // Everything below is saved together (transaction).
        $this->db->beginTransaction();
        try {
            $this->orders->logDelivery($orderId, $user['id'], 'delivered', $delivered, $returned, null);
            $this->orders->gallons($order['customer_id'], $orderId, 'delivered', $delivered);
            $this->orders->gallons($order['customer_id'], $orderId, 'returned', $returned);
            $this->orders->setStatus($orderId, 'delivered');
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        Sms::send($order['cphone'], "AquaRoute: Order #$orderId delivered ($delivered gallon/s, $returned empty returned). Thank you!");
    }
}


// ---------------------------------------------------------------------------
// 5. ScheduleService: recurring schedules + the daily order generator
// ---------------------------------------------------------------------------
class ScheduleService
{
    public function __construct(
        private ScheduleRepo $schedules,
        private OrderService $orders,
        private ProductRepo $products,
        private AddressRepo $addr
    ) {
    }

    public function create(int $customerId, array $in): int
    {
        $frequency = $in['frequency'] ?? '';
        $qty       = Validate::qty($in['qty'] ?? 0, 'Gallons', 1, 50);

        if (!in_array($frequency, ['daily', 'weekly', 'biweekly'])) {
            throw new InvalidArgumentException('Choose a frequency.');
        }
        if (!$this->addr->owns($customerId, (int) ($in['address_id'] ?? 0))) {
            throw new InvalidArgumentException('Choose a saved delivery address.');
        }

        $dayOfWeek = max(0, min(6, (int) ($in['day_of_week'] ?? 1)));   // 0 = Sunday ... 6 = Saturday
        $time      = Validate::time($in['delivery_time'] ?? null);

        return $this->schedules->create($customerId, (int) $in['address_id'], $frequency, $dayOfWeek, $time, $qty);
    }

    /** pause | resume | cancel | skip. Customers can only change their own schedules. */
    public function change(array $user, int $id, string $action): void
    {
        $schedule = $this->schedules->find($id);

        if (!$schedule || ($user['role'] === 'customer' && $schedule['customer_id'] != $user['id'])) {
            throw new InvalidArgumentException('Schedule not found.');
        }

        match ($action) {
            'pause'  => $this->schedules->setStatus($id, 'paused'),
            'resume' => $this->schedules->setStatus($id, 'active'),
            'cancel' => $this->schedules->setStatus($id, 'cancelled'),
            'skip'   => $this->schedules->skip($id),
            default  => throw new InvalidArgumentException('Unknown action.'),
        };
    }

    /**
     * Run once a day (cron/generate_orders.php): creates orders for TOMORROW.
     * A unique key (schedule_id, delivery_date) in the database blocks duplicates.
     * Returns how many orders were created.
     */
    public function generate(): int
    {
        $target  = date('Y-m-d', strtotime('+1 day'));
        $weekday = (int) date('w', strtotime($target));
        $created = 0;
        $refill  = $this->products->byType('refill');

        foreach ($this->schedules->active() as $schedule) {
            // Weekly and biweekly schedules only run on their chosen weekday.
            if ($schedule['frequency'] !== 'daily' && (int) $schedule['day_of_week'] !== $weekday) {
                continue;
            }

            // Biweekly: wait at least 14 days since the last generated order.
            if ($schedule['frequency'] === 'biweekly' && $schedule['last_generated']) {
                $daysSince = (strtotime($target) - strtotime($schedule['last_generated'])) / 86400;
                if ($daysSince < 14) {
                    continue;
                }
            }

            // Customer chose "skip next": do not create an order, but mark this date as handled.
            if ($schedule['skip_next']) {
                $this->schedules->generated($schedule['id'], $target);
                continue;
            }

            try {
                $this->orders->create(
                    (int) $schedule['customer_id'],
                    [
                        'address_id'    => $schedule['address_id'],
                        'delivery_date' => $target,
                        'delivery_time' => $schedule['delivery_time'],
                        'items'         => [['product_id' => $refill['id'], 'qty' => $schedule['qty']]],
                    ],
                    (int) $schedule['id']
                );
                $this->schedules->generated($schedule['id'], $target);
                $created++;
            } catch (Throwable $e) {
                // Duplicate or invalid: skip this schedule and continue with the next one.
            }
        }
        return $created;
    }
}


// ---------------------------------------------------------------------------
// 6. SMS
//    STRATEGY pattern: every notifier implements Notifier, so the services do
//                      not care HOW a message is delivered.
//    FACTORY pattern:  NotifierFactory picks the strategy from config
//                      (TextBee, Semaphore, Telegram or the log, depending on the settings).
// ---------------------------------------------------------------------------
interface Notifier
{
    public function send(string $to, string $message): bool;
}

/** No API key: store the message in sms_log so the admin can still see what would be sent. */
class LogNotifier implements Notifier
{
    public function send(string $to, string $message): bool
    {
        SmsLog::write($to, $message, 'log', 'logged');
        return true;
    }
}

/** FREE SMS through the TextBee gateway (https://textbee.dev): your Android phone sends the message. */
class TextBeeNotifier implements Notifier
{
    /** 09171234567 or 639171234567 -> +639171234567 (the format TextBee expects). */
    private static function e164(string $phone): string
    {
        $digits = preg_replace('/[^0-9+]/', '', $phone);
        if (str_starts_with($digits, '+')) {
            return $digits;
        }
        if (str_starts_with($digits, '0')) {
            return '+63' . substr($digits, 1);
        }
        return '+' . $digits;
    }

    public function send(string $to, string $message): bool
    {
        $ok = false;

        if (function_exists('curl_init')) {
            try {
                $base = 'https://api.textbee.dev/api/v1/gateway';
                $url  = TEXTBEE_DEVICE_ID !== '' ? "$base/devices/" . rawurlencode(TEXTBEE_DEVICE_ID) . '/send-sms' : "$base/send-sms";
                $curl = curl_init($url);
                curl_setopt_array($curl, [
                    CURLOPT_POST           => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 8,
                    CURLOPT_HTTPHEADER     => ['x-api-key: ' . TEXTBEE_API_KEY, 'Content-Type: application/json'],
                    CURLOPT_POSTFIELDS     => json_encode(['recipients' => [self::e164($to)], 'message' => $message]),
                ]);
                curl_exec($curl);
                $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
                curl_close($curl);
                $ok = $code >= 200 && $code < 300;
            } catch (Throwable $e) {
                $ok = false;
            }
        }

        SmsLog::write($to, $message, 'textbee', $ok ? 'sent' : 'failed');
        return $ok;
    }
}

/** Real SMS through the Semaphore REST API (https://semaphore.co). */
class SemaphoreNotifier implements Notifier
{
    public function send(string $to, string $message): bool
    {
        $ok = false;

        if (function_exists('curl_init')) {
            try {
                $curl = curl_init('https://api.semaphore.co/api/v4/messages');
                curl_setopt_array($curl, [
                    CURLOPT_POST           => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_POSTFIELDS     => http_build_query([
                        'apikey'     => SEMAPHORE_KEY,
                        'number'     => $to,
                        'message'    => $message,
                        'sendername' => SMS_SENDER,
                    ]),
                ]);
                curl_exec($curl);
                $ok = curl_getinfo($curl, CURLINFO_HTTP_CODE) === 200;
                curl_close($curl);
            } catch (Throwable $e) {
                $ok = false;
            }
        }

        SmsLog::write($to, $message, 'semaphore', $ok ? 'sent' : 'failed');
        return $ok;
    }
}

/** FREE alternative: sends the message to a Telegram chat through a bot (https://core.telegram.org/bots/api). */
class TelegramNotifier implements Notifier
{
    public function send(string $to, string $message): bool
    {
        $ok = false;

        if (function_exists('curl_init')) {
            try {
                $curl = curl_init('https://api.telegram.org/bot' . TELEGRAM_TOKEN . '/sendMessage');
                curl_setopt_array($curl, [
                    CURLOPT_POST           => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_POSTFIELDS     => http_build_query([
                        'chat_id' => TELEGRAM_CHAT_ID,
                        'text'    => $message . "\n(Customer phone: $to)",
                    ]),
                ]);
                curl_exec($curl);
                $ok = curl_getinfo($curl, CURLINFO_HTTP_CODE) === 200;
                curl_close($curl);
            } catch (Throwable $e) {
                $ok = false;
            }
        }

        SmsLog::write($to, $message, 'telegram', $ok ? 'sent' : 'failed');
        return $ok;
    }
}

/** Chooses which notifier to use: TextBee (free) > Semaphore (paid) > Telegram (free) > log only. */
class NotifierFactory
{
    public static function make(): Notifier
    {
        if (TEXTBEE_API_KEY !== '') {
            return new TextBeeNotifier();
        }
        if (SEMAPHORE_KEY !== '') {
            return new SemaphoreNotifier();
        }
        if (TELEGRAM_TOKEN !== '' && TELEGRAM_CHAT_ID !== '') {
            return new TelegramNotifier();
        }
        return new LogNotifier();
    }
}

/** Saves every message to the sms_log table. A logging problem must never break an order. */
class SmsLog
{
    public static function write(string $to, string $message, string $provider, string $status): void
    {
        try {
            (new SmsLogRepo(db()))->add($to, $message, $provider, $status);
        } catch (Throwable $e) {
            // ignore
        }
    }
}

/** Small facade used by the services: Sms::send($phone, $text). */
class Sms
{
    public static function send(?string $to, string $message): bool
    {
        if (!$to) {
            return false;
        }
        try {
            return NotifierFactory::make()->send($to, $message);
        } catch (Throwable $e) {
            return false;
        }
    }
}


// ---------------------------------------------------------------------------
// 7. WeatherService: OpenWeatherMap (free API key). Falls back to Open-Meteo (no key).
//    Used to warn the admin, drivers and customers when rain may delay deliveries.
// ---------------------------------------------------------------------------
class WeatherService
{
    /**
     * Forecast for today and tomorrow: ['city' => ..., 'days' => [['date', 'rain', 'temp'], ...]].
     * The answer is kept in the session for 30 minutes so we do not call the API on every click.
     * If no API can be reached, 'days' is empty and the pages simply hide the weather box.
     */
    public function forecast(): array
    {
        $cached = $_SESSION['weather'] ?? null;
        if ($cached && time() - $cached['at'] < 1800) {
            return $cached['data'];
        }

        $result = ['city' => WEATHER_CITY, 'days' => []];

        try {
            if (OWM_API_KEY !== '') {
                $result['days'] = $this->fromOpenWeatherMap();
            }
            if (!$result['days']) {                  // no key, or OpenWeatherMap failed
                $result['days'] = $this->fromOpenMeteo();
            }
        } catch (Throwable $e) {
            $result['days'] = [];
        }

        if ($result['days']) {                       // only remember successful answers
            $_SESSION['weather'] = ['at' => time(), 'data' => $result];
        }
        return $result;
    }

    /** GET a URL and decode the JSON answer (null on any problem). */
    private function getJson(string $url): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
        $body = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        return $code === 200 ? (json_decode((string) $body, true) ?: null) : null;
    }

    /** OpenWeatherMap "5 day / 3 hour forecast" (free plan): highest rain chance and temperature per day. */
    private function fromOpenWeatherMap(): array
    {
        $json = $this->getJson('https://api.openweathermap.org/data/2.5/forecast?' . http_build_query([
            'lat'   => WEATHER_LAT,
            'lon'   => WEATHER_LON,
            'units' => 'metric',
            'appid' => OWM_API_KEY,
        ]));

        $offset = (int) ($json['city']['timezone'] ?? 28800);     // seconds from UTC (Philippines = +8h)
        $byDate = [];
        foreach ($json['list'] ?? [] as $slot) {
            $date = gmdate('Y-m-d', (int) $slot['dt'] + $offset);
            $rain = (int) round(($slot['pop'] ?? 0) * 100);        // "pop" is 0..1
            $temp = (float) ($slot['main']['temp_max'] ?? $slot['main']['temp'] ?? 0);

            $byDate[$date]['rain'] = max($byDate[$date]['rain'] ?? 0, $rain);
            $byDate[$date]['temp'] = max($byDate[$date]['temp'] ?? -100, $temp);
        }
        ksort($byDate);

        $days = [];
        foreach (array_slice($byDate, 0, 2, true) as $date => $d) {
            $days[] = ['date' => $date, 'rain' => $d['rain'], 'temp' => (int) round($d['temp'])];
        }
        return $days;
    }

    /** Open-Meteo (free, no key). */
    private function fromOpenMeteo(): array
    {
        $json = $this->getJson('https://api.open-meteo.com/v1/forecast?' . http_build_query([
            'latitude'      => WEATHER_LAT,
            'longitude'     => WEATHER_LON,
            'daily'         => 'precipitation_probability_max,temperature_2m_max',
            'timezone'      => 'Asia/Manila',
            'forecast_days' => 2,
        ]));

        $days = [];
        foreach ($json['daily']['time'] ?? [] as $i => $date) {
            $days[] = [
                'date' => $date,
                'rain' => (int) ($json['daily']['precipitation_probability_max'][$i] ?? 0),
                'temp' => (int) round($json['daily']['temperature_2m_max'][$i] ?? 0),
            ];
        }
        return $days;
    }
}


// ---------------------------------------------------------------------------
// 8. GeocodeService: address text -> latitude/longitude (OpenStreetMap Nominatim, free, no key)
//    Used by the "View map" window. Nominatim allows 1 request per second, so answers are kept in the session.
// ---------------------------------------------------------------------------
class GeocodeService
{
    /**
     * ['found' => true, 'lat' => ..., 'lon' => ..., 'approx' => bool]  or  ['found' => false].
     * If the full address is unknown, the first part (house/street) is dropped and the search is repeated,
     * so "123 Sample St., Davao City" still shows Davao City (approx = true).
     */
    public function find(string $address): array
    {
        $address = trim($address);
        if ($address === '' || strlen($address) > 255) {
            throw new InvalidArgumentException('A valid address is required.');
        }

        $key = md5(strtolower($address));
        if (isset($_SESSION['geo'][$key])) {
            return $_SESSION['geo'][$key];
        }

        $parts = array_values(array_filter(array_map('trim', explode(',', $address))));
        for ($i = 0; $i < min(count($parts), 3); $i++) {
            if ($i > 0) {
                usleep(1100000);                     // respect Nominatim's 1 request/second rule
            }
            $hit = $this->search(implode(', ', array_slice($parts, $i)));
            if ($hit) {
                $result = ['found' => true, 'lat' => $hit[0], 'lon' => $hit[1], 'approx' => $i > 0];
                $_SESSION['geo'][$key] = $result;
                return $result;
            }
        }
        return ['found' => false];
    }

    /** One Nominatim search. Returns [lat, lon] or null. */
    private function search(string $query): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $params = ['q' => $query, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => GEOCODE_COUNTRY];
        if (NOMINATIM_EMAIL !== '') {
            $params['email'] = NOMINATIM_EMAIL;
        }

        $curl = curl_init('https://nominatim.openstreetmap.org/search?' . http_build_query($params));
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_USERAGENT      => 'AquaRoute/1.0 (school project)',   // Nominatim requires an identifying User-Agent
        ]);
        $body = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        $json = $code === 200 ? json_decode((string) $body, true) : null;
        return !empty($json[0]['lat']) ? [(float) $json[0]['lat'], (float) $json[0]['lon']] : null;
    }
}
