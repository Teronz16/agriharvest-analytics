# AquaRoute: Project Documentation
ITPE 130 – Integrative Programming and Technologies 2 · Final Project

> **Note to the group:** the parts marked **[EDIT]** need your own real information (interview, local numbers, names). Replace them before presenting.

---

## 1. The problem (Project Relevance)

**Who has it.** Small water refilling stations and the households or small businesses that buy 5-gallon (reusable) containers from them. **[EDIT: name the station/barangay/people you actually interviewed.]**

**What the problem is.** Refilling stations usually run on text messages, notebooks and memory:
- Orders arrive by text/call and are written on paper, so they are lost, duplicated or forgotten.
- Regular customers (offices, households) order the same quantity every week, and the station has to remember each one by hand.
- Containers are reusable and belong to the station. Nobody can say exactly **how many gallons each customer is holding**, so containers go missing.
- The owner cannot see which deliveries were completed, which failed and why, or who has not paid.

**Why it needs solving.** Missed or double deliveries lose sales and customers, unreturned gallons are a real money loss, and manual record keeping does not scale as the station grows. **[EDIT: add one real number from your interview, e.g. "Station X loses about N gallons a month".]**

**The solution.** AquaRoute is a web system that:
1. lets customers order refills or new containers and **set an automatic daily / weekly / biweekly schedule**;
2. lets the admin assign each order to a driver, with an SMS sent to the customer;
3. lets drivers see today's deliveries, contact the customer, add extra gallons, and record delivered / returned gallons or a failure reason;
4. **tracks every gallon** (delivered minus returned) per customer;
5. records payments and shows sales reports.

It is not just CRUD: the automatic order generator, gallon-balance ledger, delivery workflow and SMS notifications are the core of the system.

---

## 2. Architecture and design patterns

```
Browser (Bootstrap + assets/js/app.js)
   │  fetch() JSON + CSRF header
   ▼
api/index.php            ← Front Controller (one entry point, routing, auth, role checks, HTTP codes)
   ▼
src/Services.php         ← Service Layer (business rules + validation)
   ▼
src/Repositories.php     ← Repository (all SQL, PDO prepared statements)
   ▼
MySQL (aquaroute.sql)

cron/generate_orders.php → ScheduleService::generate() (same services, run daily)
```

| # | Pattern | Where | Purpose | How it improves the system |
|---|---------|-------|---------|----------------------------|
| 1 | **Repository** | `Repo`, `UserRepo`, `OrderRepo`, … in `src/Repositories.php` | Hide all SQL behind methods like `OrderRepo::assign()` | SQL is in one place. Changing a table touches one file, and services contain no SQL. |
| 2 | **Service Layer** | `AuthService`, `OrderService`, `DeliveryService`, `ScheduleService` | Business rules (who may cancel, gallon limits, validation, transactions) | The API and the cron script reuse the same rules, so there is no duplicated logic. |
| 3 | **Strategy** | `Notifier` interface → `TextBeeNotifier`, `SemaphoreNotifier`, `TelegramNotifier`, `LogNotifier` | Different ways to send an SMS behind one interface | A new channel (email, another SMS provider) is added with one class and no change in the services. |
| 4 | **Factory** | `NotifierFactory::make()` | Chooses the strategy from config (`TEXTBEE_API_KEY` set → TextBee; else `SEMAPHORE_KEY` → Semaphore; else Telegram token → Telegram; else log) | Services never use `new` on a provider, so the system works in a demo with no API key. |
| 5 | **Dependency Injection** | Constructors, e.g. `new OrderService($db, $orders, $products, $addr)` | Dependencies are passed in, not created inside | Classes are easy to swap or test. |
| 6 | **Front Controller** | `api/index.php` | One entry point for every API request | Authentication, CSRF and 405 handling are written once. |

(Patterns 1–2 are the main required pair; 3–4 are the "design pattern" examples to demo in code: open `Services.php` → the SMS section.)

---

## 3. API (HTTP methods)

Base URL: `api/index.php?r=<resource>[&id=<id>][&a=<action>]`. Body is JSON. Every non-GET request needs the header `X-CSRF-Token`. Unsupported methods return **405** with an `Allow` header.

| Resource `r` | GET | POST | PUT | DELETE | Roles |
|---|---|---|---|---|---|
| `auth` (`a=login`/`register`/`logout`) | – | login, register (201), logout | – | – | public |
| `profile` | own profile + gallon balance | – | update name/phone | – | customer |
| `addresses` | own addresses | add (own) | edit (`id`) | delete (`id`) | customer |
| `products` | list | – | change price (`id`) | – | all read, admin write |
| `orders` | list (own / all for admin) | place order (201) | admin assign / reschedule (`id`) | cancel (`id`) | customer, admin |
| `schedules` | list; `POST a=run` generates tomorrow's orders | create schedule (201) | pause / resume / skip / cancel (`id`) | cancel (`id`) | customer, admin |
| `deliveries` (`a=` none, `upcoming`, `history`) | driver lists | – | `contact` / `extra` / `complete` / `fail` (`id`) | – | driver |
| `users` (`role=driver\|customer`) | list | add driver (201) | activate / deactivate (`id`) | – | admin |
| `payments` | list | – | mark paid (`id`) | – | admin writes |
| `gallons` | gallon ledger | – | – | – | customer (own), admin |
| `reports` | dashboard data | – | – | – | admin |
| `sms` | SMS log | – | – | – | admin |
| `weather` | forecast for today and tomorrow (OpenWeatherMap, Open-Meteo fallback) | – | – | – | all logged-in |
| `geocode` | address text (`&q=`) → latitude/longitude for the map (Nominatim) | – | – | – | all logged-in |
| `password` | – | – | change own password | – | all |

**Response codes:** 200 OK · 201 Created · 401 not logged in · 403 wrong role · 404 unknown resource · 405 method not allowed · 419 missing/invalid CSRF token · 422 validation error (`{"error": "..."}`) · 500 server error.

---

## 4. Security

| Measure | Where |
|---|---|
| Input validation on the server (type, range, length, format, date/time) | `Validate` class in `Services.php`; JavaScript rules are only a convenience |
| SQL injection protection (prepared statements everywhere) | `Repositories.php` |
| Passwords hashed (`password_hash` / `password_verify`), 8–72 characters | `AuthService` |
| Session fixation protection (`session_regenerate_id`), HttpOnly + SameSite cookies, 30-minute idle timeout | `AuthService::login`, `config.php` |
| CSRF token on every state-changing request, including logout | `api/index.php`, `logout.php` |
| Login throttling: 5 wrong attempts per email+IP locks login for 15 minutes | `AuthService`, table `login_attempts` |
| Role-based access control on every resource; ownership checks (a customer cannot touch another customer's orders, addresses or schedules) | `api/index.php`, services |
| Only active drivers can be assigned; returned gallons cannot exceed gallons held | `OrderService::assign`, `DeliveryService::act` |
| HTTP method whitelist per resource (405) | `api/index.php` |
| Security headers: Content-Security-Policy, X-Frame-Options, X-Content-Type-Options, Referrer-Policy | `config.php` |
| Output escaping in the browser (`esc()`) and server (`htmlspecialchars`) | `app.js`, PHP pages |
| PHP errors hidden from users | `config.php` |
| Secrets (SMS key, DB password) kept in `config/config.php`, never in JavaScript | `config.php` |

Known limit (say it honestly in the defense): the CSP still allows inline scripts because the UI uses inline `onclick`; the next step would be to move those to event listeners.

---

## 5. Authentication and integration

- **Authentication:** email + password login, role-based redirect (customer / driver / admin), registration for customers, drivers created by admin, change password.
- **Sessions (bonus):** the logged-in user, role, CSRF token and idle timer are kept in `$_SESSION`.
- **Cookies (bonus):** `aq_email` ("Remember my email", 30 days) and `aq_tab_<role>` (remembers the last tab).
- **OpenStreetMap + Leaflet (free, no key):** every address has a "View map" link that opens a map with a marker. `GeocodeService` converts the address to coordinates with Nominatim (`api/index.php?r=geocode`).
- **OpenWeatherMap weather (free API key):** `WeatherService` calls the OpenWeatherMap 5-day forecast from PHP (`api/index.php?r=weather`) using `OWM_API_KEY`, and falls back to Open-Meteo (no key). The pages show a rain warning for deliveries. City and coordinates are set in `config/config.php`.
- **TextBee SMS (free, API key):** when `TEXTBEE_API_KEY` is set, SMS is sent through the TextBee gateway (an Android phone with the textbee app). Free plan: 300 SMS/month, 50/day.
- **Telegram bot (free):** when `TEXTBEE_API_KEY` and `SEMAPHORE_KEY` are empty and `TELEGRAM_TOKEN` + `TELEGRAM_CHAT_ID` are set, notifications are sent to that Telegram chat in real time. Setup steps are in `config/config.php`.
- **Semaphore SMS (paid, optional alternative):** sent when a driver is assigned and when a delivery succeeds or fails. With no API key every message is stored in `sms_log` and shown in **Admin → SMS log** (status `logged`), so the feature can be demonstrated without credentials. With a key the status is `sent` or `failed`.
- **Cron / scheduler:** `cron/generate_orders.php` creates tomorrow's orders from active schedules (duplicates blocked by a unique key).

---

## 6. Where each rubric item is in the code

| Rubric item | Evidence |
|---|---|
| Project relevance | Section 1 |
| Design patterns | Section 2, `Services.php`, `Repositories.php` |
| API development | Section 3, `api/index.php` |
| API security | Section 4 |
| Authentication and integration | Section 5 |
| Server-side and client-side scripting | PHP: all `src/`, `api/`, pages · JS: `assets/js/app.js` (fetch, dynamic tables, modal forms, live price total, form validation, search filter) |
| PHP control structures and functions | `if/else`, `foreach`, `match`, `switch`, `try/catch`, user-defined functions and classes throughout `Services.php`, `Repositories.php`, `api/index.php` |
| System functionality | Customer, driver and admin flows, gallon ledger, schedules, reports (README "How to try it") |
| Bonus: sessions / cookies | Section 5 |

---

## 7. Database (ERD)

```mermaid
erDiagram
  users ||--o{ addresses : has
  users ||--o{ orders : places
  users ||--o{ delivery_schedules : sets
  delivery_schedules ||--o{ orders : generates
  addresses ||--o{ orders : "delivered to"
  orders ||--|{ order_items : contains
  products ||--o{ order_items : "is in"
  orders ||--o| payments : has
  orders ||--o{ deliveries : "logged by driver"
  orders ||--o{ gallon_transactions : moves
  orders ||--o{ order_adjustments : "extra gallons"
  users ||--o{ gallon_transactions : holds
```
Also: `login_attempts` (throttling) and `sms_log` (notification history).

---

## 8. Everyone must be able to explain
Each member should be ready to explain one path end to end, for example: *"Customer places an order"* → `app.js` form → `fetch` POST `orders` → `api/index.php` (CSRF, role) → `OrderService::create` (validation, transaction) → `OrderRepo` (SQL) → JSON 201 → table refresh.
