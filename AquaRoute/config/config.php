<?php
/*
 * CONFIG: loaded first by every page, by the API and by the cron script.
 *   1. Session and security headers (web requests only)
 *   2. Settings (TextBee, OpenWeatherMap, map, database login)
 *   3. Helper functions: db(), csrf(), requireRole()
 *   4. Loads the repositories and services
 */

// ---------------------------------------------------------------------------
// 1. Session + security headers (skipped when run from the command line / cron)
// ---------------------------------------------------------------------------
if (PHP_SAPI !== 'cli') {
    // SESSION: HttpOnly (JavaScript cannot read it), SameSite, and Secure when on HTTPS.
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();

    ini_set('display_errors', '0');     // never show PHP errors to visitors

    // Security headers
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "img-src 'self' data: https://cdn.jsdelivr.net https://*.tile.openstreetmap.org; "
        . "connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');   // OpenStreetMap tiles need the site origin as Referer

    // Idle logout: after 30 minutes without a request the session is cleared.
    if (isset($_SESSION['user'], $_SESSION['last']) && time() - $_SESSION['last'] > 1800) {
        session_unset();
        session_destroy();
        session_start();
    }
    $_SESSION['last'] = time();
}

// ---------------------------------------------------------------------------
// 2. Settings
// ---------------------------------------------------------------------------

// ---- SMS: TextBee (FREE: 300 SMS/month, 50/day; your Android phone sends the SMS) ----
//   1. Sign up at https://textbee.dev and log in to the dashboard.
//   2. Install the textbee Android app (link in the dashboard), allow the SMS permission, keep the phone online.
//   3. Dashboard > Register device > Generate API Key > scan the QR code with the app.
//   4. Paste the API key below. TEXTBEE_DEVICE_ID is optional (copy it from the dashboard's device list if your
//      account needs it). Leave TEXTBEE_API_KEY empty to use the options below.
const TEXTBEE_API_KEY   = 'txb_tJtOzsHCMia8MG9mn51qteCRruUVdCvk';
const TEXTBEE_DEVICE_ID = '';

// SMS (Semaphore, https://semaphore.co, paid). Used only when TEXTBEE_API_KEY is empty.
const SEMAPHORE_KEY = '';
const SMS_SENDER    = 'AquaRoute';

// Telegram bot (free, used when both keys above are empty).
//   1. In Telegram, chat with @BotFather -> /newbot -> copy the token here.
//   2. Open a chat with your new bot and send it any message.
//   3. Open https://api.telegram.org/bot<TOKEN>/getUpdates in the browser and copy the number in "chat":{"id": ...}.
// Leave all SMS settings empty to only log messages (Admin > SMS log).
const TELEGRAM_TOKEN   = '';
const TELEGRAM_CHAT_ID = '';

// ---- Weather: OpenWeatherMap (FREE key) ----
//   1. Sign up at https://home.openweathermap.org/users/sign_up and confirm your email.
//   2. Open https://home.openweathermap.org/api_keys and copy the "Default" key (or create one).
//   3. Paste it below. A new key can take a while (up to a couple of hours) to start working.
// If OWM_API_KEY is empty (or the call fails), the free Open-Meteo API (no key) is used instead.
const OWM_API_KEY  = '';
const WEATHER_CITY = 'Davao City';
const WEATHER_LAT  = 7.0731;
const WEATHER_LON  = 125.6128;

// ---- Map: OpenStreetMap + Leaflet (no key). Addresses are found with Nominatim (free, max 1 request/second). ----
const GEOCODE_COUNTRY = 'ph';      // search only in this country (ISO code)
const NOMINATIM_EMAIL = '';        // optional: your email, as asked by the Nominatim usage policy

// Database login (XAMPP default: user root, no password).
const DB_HOST = 'localhost';
const DB_NAME = 'aquaroute';
const DB_USER = 'root';
const DB_PASS = '';

// ---------------------------------------------------------------------------
// 3. Helper functions
// ---------------------------------------------------------------------------

/** The one shared database connection (created on first use). */
function db(): PDO
{
    static $pdo;
    return $pdo ??= new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}

/** The CSRF token of this session (created on first use). */
function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

/** Page guard: only a logged-in user with this role may stay, others go to the login page. */
function requireRole(string $role): array
{
    $user = $_SESSION['user'] ?? null;

    if (!$user || $user['role'] !== $role) {
        header('Location: index.php');
        exit;
    }
    return $user;
}

// ---------------------------------------------------------------------------
// 4. Load the application classes
// ---------------------------------------------------------------------------
require __DIR__ . '/../src/Repositories.php';
require __DIR__ . '/../src/Services.php';
