<?php
/*
 * REST API  (design pattern: Front Controller)
 * -------------------------------------------------------------------------
 * Every request from the browser comes through this one file.
 *
 *   URL format:  api/index.php?r=<resource>[&id=<id>][&a=<action>]
 *   Body:        JSON
 *   Examples:    GET    api/index.php?r=orders
 *                POST   api/index.php?r=orders            (place an order)
 *                PUT    api/index.php?r=orders&id=5       (admin assigns order 5)
 *                DELETE api/index.php?r=orders&id=5       (cancel order 5)
 *
 * Steps for every request:
 *   1. read the request           5. check the HTTP method is allowed (405)
 *   2. check the CSRF token (419) 6. check an id was given when needed (422)
 *   3. create repositories+services 7. route to the resource (switch below)
 *   4. check the user is logged in (401)
 *
 * Status codes: 200 OK, 201 Created, 401 not logged in, 403 wrong role,
 *               404 not found, 405 method not allowed, 419 bad CSRF token,
 *               422 validation error, 500 server error.
 */

require __DIR__ . '/../config/config.php';
header('Content-Type: application/json');

/** Send a JSON response and stop. */
function out($data, int $status = 200)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

try {
    // ----- 1. Read the request ------------------------------------------------
    $method   = $_SERVER['REQUEST_METHOD'];
    $resource = $_GET['r'] ?? '';
    $action   = $_GET['a'] ?? '';
    $id       = (int) ($_GET['id'] ?? 0);
    $in       = json_decode(file_get_contents('php://input'), true) ?: [];

    // ----- 2. CSRF: every request that changes data must carry the session token
    if ($method !== 'GET' && !hash_equals(csrf(), $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        out(['error' => 'Session expired. Reload the page.'], 419);
    }

    // ----- 3. Create the repositories (SQL) and services (business rules) ------
    $db      = db();
    $users   = new UserRepo($db);
    $addr    = new AddressRepo($db);
    $prod    = new ProductRepo($db);
    $orders  = new OrderRepo($db);
    $sch     = new ScheduleRepo($db);

    $auth    = new AuthService($users);
    $os      = new OrderService($db, $orders, $prod, $addr);
    $ds      = new DeliveryService($db, $orders);
    $ss      = new ScheduleService($sch, $os, $prod, $addr);

    // ----- Public resource: login / register / logout -------------------------
    if ($resource === 'auth') {
        if ($action === 'register' && $method === 'POST') {
            $auth->register($in);
            out(['ok' => true], 201);
        }
        if ($action === 'login' && $method === 'POST') {
            out($auth->login($in));
        }
        if ($action === 'logout' && $method === 'POST') {
            session_destroy();
            out(['ok' => true]);
        }
    }

    // ----- 4. Everything below needs a logged-in user --------------------------
    $user = $_SESSION['user'] ?? null;
    if (!$user) {
        out(['error' => 'Please log in.'], 401);
    }
    $role = $user['role'];      // 'customer', 'driver' or 'admin'
    $uid  = $user['id'];

    // ----- 5. Each resource accepts only its own HTTP methods; others get 405 --
    $allowed = [
        'profile'    => ['GET', 'PUT'],
        'addresses'  => ['GET', 'POST', 'PUT', 'DELETE'],
        'products'   => ['GET', 'PUT'],
        'orders'     => ['GET', 'POST', 'PUT', 'DELETE'],
        'schedules'  => ['GET', 'POST', 'PUT', 'DELETE'],
        'deliveries' => ['GET', 'PUT'],
        'users'      => ['GET', 'POST', 'PUT'],
        'payments'   => ['GET', 'PUT'],
        'reports'    => ['GET'],
        'gallons'    => ['GET'],
        'password'   => ['PUT'],
        'sms'        => ['GET'],
        'weather'    => ['GET'],
        'geocode'    => ['GET'],
    ];
    if (isset($allowed[$resource]) && !in_array($method, $allowed[$resource], true)) {
        header('Allow: ' . implode(', ', $allowed[$resource]));
        out(['error' => 'Method not allowed.'], 405);
    }

    // ----- 6. PUT and DELETE must say which record (id) they change ------------
    if (in_array($method, ['PUT', 'DELETE'], true) && !$id && !in_array($resource, ['profile', 'password'], true)) {
        throw new InvalidArgumentException('An id is required.');
    }

    /** Stop with 403 unless the logged-in user has this role. */
    $only = function (string $requiredRole) use ($role) {
        if ($role !== $requiredRole) {
            out(['error' => 'Not allowed.'], 403);
        }
    };

    // ----- 7. Route to the resource --------------------------------------------
    switch ($resource) {

        // ---- Customer profile (+ gallon balance) ----
        case 'profile':
            $only('customer');
            if ($method === 'PUT') {
                $users->updateProfile(
                    $uid,
                    Validate::text((string) ($in['name'] ?? ''), 'Name'),
                    Validate::phone($in['phone'] ?? '')
                );
            }
            out($users->find($uid));

        // ---- Customer delivery addresses ----
        case 'addresses':
            $only('customer');
            if ($method === 'POST' || $method === 'PUT') {
                $label   = Validate::text((string) ($in['label'] ?? ''), 'Label', 50);
                $address = Validate::text((string) ($in['address'] ?? ''), 'Address', 255);
                if ($method === 'POST') {
                    $addr->add($uid, $label, $address);
                } else {
                    $addr->update($id, $uid, $label, $address);
                }
            }
            if ($method === 'DELETE') {
                try {
                    $addr->delete($id, $uid);
                } catch (PDOException $e) {
                    throw new InvalidArgumentException('Address is used by an order or schedule.');
                }
            }
            out($addr->of($uid));

        // ---- Products and prices (everyone reads, admin changes the price) ----
        case 'products':
            if ($method === 'PUT') {
                $only('admin');
                $price = (float) ($in['price'] ?? 0);
                if ($price <= 0 || $price > 100000) {
                    throw new InvalidArgumentException('Price must be above 0 and at most 100000.');
                }
                $prod->setPrice($id, $price);
            }
            out($prod->all());

        // ---- Orders ----
        case 'orders':
            if ($method === 'POST') {                       // customer places an order
                $only('customer');
                out(['id' => $os->create($uid, $in)], 201);
            }
            if ($method === 'PUT') {                        // admin assigns / reschedules
                $only('admin');
                $os->assign($id, $in);
                out(['ok' => true]);
            }
            if ($method === 'DELETE') {                     // customer or admin cancels
                if ($role === 'driver') {
                    out(['error' => 'Not allowed.'], 403);
                }
                $os->cancel($user, $id);
                out(['ok' => true]);
            }
            // GET: admin sees all orders, a customer or driver sees only their own
            if ($role === 'admin') {
                out($orders->list());
            }
            out($orders->list($role === 'customer' ? 'o.customer_id=?' : 'o.driver_id=?', [$uid]));

        // ---- Recurring delivery schedules ----
        case 'schedules':
            if ($role === 'driver') {
                out(['error' => 'Not allowed.'], 403);
            }
            if ($method === 'POST' && $action === 'run') {  // admin: generate tomorrow's orders now
                $only('admin');
                out(['generated' => $ss->generate()]);
            }
            if ($method === 'POST') {                       // customer creates a schedule
                $only('customer');
                out(['id' => $ss->create($uid, $in)], 201);
            }
            if ($method === 'PUT') {                        // pause / resume / skip / cancel
                $ss->change($user, $id, $in['action'] ?? '');
                out(['ok' => true]);
            }
            if ($method === 'DELETE') {
                $ss->change($user, $id, 'cancel');
                out(['ok' => true]);
            }
            out($sch->list($role === 'customer' ? $uid : null));

        // ---- Driver deliveries ----
        case 'deliveries':
            $only('driver');
            if ($method === 'PUT') {                        // contact / extra / complete / fail
                $ds->act($id, $user, $in);
                out(['ok' => true]);
            }
            // GET views: today (default, includes overdue), upcoming, history
            $oldestFirst = 'o.delivery_date, o.delivery_time';
            if ($action === 'upcoming') {
                out($orders->list("o.driver_id=? AND o.status='assigned' AND o.delivery_date>CURDATE()", [$uid], $oldestFirst));
            }
            if ($action === 'history') {
                out($orders->list("o.driver_id=? AND o.status IN ('delivered','failed')", [$uid], 'o.delivery_date DESC, o.delivery_time DESC'));
            }
            out($orders->list("o.driver_id=? AND o.status='assigned' AND o.delivery_date<=CURDATE()", [$uid], $oldestFirst));

        // ---- Admin: customers and drivers ----
        case 'users':
            $only('admin');
            if ($method === 'POST') {                       // add a driver
                $auth->register($in, 'driver');
                out(['ok' => true], 201);
            }
            if ($method === 'PUT') {                        // activate / deactivate
                $status = ($in['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
                $users->setStatus($id, $status);
                out(['ok' => true]);
            }
            out($users->byRole(($_GET['role'] ?? '') === 'driver' ? 'driver' : 'customer'));

        // ---- Payments ----
        case 'payments':
            if ($method === 'PUT') {                        // admin marks as paid
                $only('admin');
                $orders->pay($id);
                out(['ok' => true]);
            }
            if ($role === 'driver') {
                out(['error' => 'Not allowed.'], 403);
            }
            out($orders->payments($role === 'admin' ? null : $uid));

        // ---- Admin dashboard data ----
        case 'reports':
            $only('admin');
            out($orders->report());

        // ---- Weather forecast (OpenWeatherMap, Open-Meteo fallback), for every logged-in role ----
        case 'weather':
            out((new WeatherService())->forecast());

        // ---- Address -> coordinates for the map (OpenStreetMap Nominatim), for every logged-in role ----
        case 'geocode':
            out((new GeocodeService())->find((string) ($_GET['q'] ?? '')));

        // ---- Admin: SMS history ----
        case 'sms':
            $only('admin');
            out((new SmsLogRepo($db))->recent());

        // ---- Gallon ledger ----
        case 'gallons':
            if ($role === 'driver') {
                out(['error' => 'Not allowed.'], 403);
            }
            out($orders->gallonLog($role === 'admin' ? null : $uid));

        // ---- Change own password ----
        case 'password':
            if ($method === 'PUT') {
                $auth->changePassword($uid, $in);
                out(['ok' => true]);
            }
            break;
    }

    out(['error' => 'Not found.'], 404);

} catch (InvalidArgumentException $e) {
    // Validation errors: safe to show to the user.
    out(['error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    // Anything else: hide the details.
    out(['error' => 'Server error. Check that the database is imported.'], 500);
}
