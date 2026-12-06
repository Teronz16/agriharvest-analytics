AquaRoute - Water Refilling Delivery and Reusable Gallon Return Tracking System
=============================================================================
REQUIREMENTS: XAMPP (PHP 8.0+, MySQL/MariaDB). Internet is needed once per page load for Bootstrap 5 (CDN).

INSTALL
1. Copy the AquaRoute folder to C:\xampp\htdocs\AquaRoute
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin > Import > choose aquaroute.sql > Go.
   (This creates the database "aquaroute" with sample data.)
4. If your MySQL has a root password, edit config/config.php (DB_USER / DB_PASS).
5. Open http://localhost/AquaRoute/

DEMO ACCOUNTS (password for all: password)
  admin@aquaroute.test | driver@aquaroute.test | customer@aquaroute.test

HOW TO TRY IT
- Customer: add an address (Profile), place an order, create a schedule.
- Admin: Orders > Assign (enter the driver ID shown, e.g. 2). Schedules > "Run generator now".
- Driver: tabs Today / Upcoming / History. Contacted, + Extra, Delivered (enter delivered/returned gallons) or Failed (reason).
- Admin can Reschedule failed orders. Gallon balances show under Customers and the customer Profile.

AUTOMATIC SCHEDULE GENERATION
The script cron/generate_orders.php creates tomorrow's orders. Duplicates are blocked by a database unique key.
Windows Task Scheduler (daily): C:\xampp\php\php.exe C:\xampp\htdocs\AquaRoute\cron\generate_orders.php

DOCUMENTATION: see DOCUMENTATION.md (problem statement, design patterns, API table, security, ERD, rubric mapping).
NOTE: re-importing aquaroute.sql resets the database. Passwords must now be 8+ characters (demo accounts still use "password").

STRUCTURE
config/ database + CSRF   src/ Repositories.php and Services.php   api/index.php REST API (GET/POST/PUT/DELETE)
assets/ css and js        index/customer/driver/admin.php pages     aquaroute.sql database

EXTERNAL SERVICES (Rubric: integration)  -  all free
- SMS, TextBee (https://textbee.dev): your Android phone sends the SMS. Free plan: 300 messages/month, 50/day.
    1. Sign up at textbee.dev. 2. Install the textbee Android app and allow SMS permission.
    3. Dashboard > Register device > Generate API Key > scan the QR code with the app.
    4. Paste the key in TEXTBEE_API_KEY (config/config.php). SMS is sent to the customer when a driver is assigned and when
       a delivery is completed or fails. Needs the PHP cURL extension (enabled by default in XAMPP).
    Without a key the messages are only recorded in sms_log (Admin > SMS log, status "logged"). Semaphore and Telegram
    are still supported as alternatives (see config/config.php).
- Weather, OpenWeatherMap (free key): sign up at https://home.openweathermap.org/users/sign_up, copy the key from
    https://home.openweathermap.org/api_keys and paste it in OWM_API_KEY. A new key may take up to a couple of hours to work.
    Without a key (or if it fails) the free Open-Meteo API is used. Change WEATHER_CITY / WEATHER_LAT / WEATHER_LON as needed.
- Map, OpenStreetMap + Leaflet (no key): every address has a "View map" link. Addresses are converted to coordinates with
    Nominatim (api/index.php?r=geocode). Optional: set NOMINATIM_EMAIL in config/config.php. Needs internet.
