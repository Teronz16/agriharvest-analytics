<?php
// Login / register page. A logged-in user is sent straight to his own page.
require 'config/config.php';
require 'layout.php';

if (!empty($_SESSION['user'])) {
    header('Location: ' . $_SESSION['user']['role'] . '.php');   // customer.php, driver.php or admin.php
    exit;
}

head('Welcome');
?>
<div class="row g-4 align-items-center login-wrap">

    <!-- Left: welcome banner -->
    <div class="col-lg-6">
        <div class="login-hero">
            <h1 class="fw-bold">💧 AquaRoute</h1>
            <p class="lead mb-0">Water refills delivered on your schedule, with every gallon tracked.</p>
            <ul>
                <li>✔ Order refills or a new gallon in seconds</li>
                <li>✔ Automatic daily, weekly or biweekly delivery</li>
                <li>✔ Know exactly how many gallons you hold</li>
            </ul>
            <img src="assets/img/gallon.svg" alt="Water gallon">
        </div>
    </div>

    <!-- Right: login and register forms (submitted by app.js) -->
    <div class="col-lg-5 offset-lg-1">
        <div class="card aqua-card p-4">
            <h3 class="mb-1">Water delivered, gallons tracked.</h3>
            <p class="text-muted">Log in or create a customer account.</p>

            <ul class="nav nav-pills mb-3">
                <li class="nav-item"><a class="nav-link active" data-bs-toggle="pill" href="#li">Log in</a></li>
                <li class="nav-item"><a class="nav-link" data-bs-toggle="pill" href="#rg">Register</a></li>
            </ul>

            <div class="tab-content">

                <!-- Log in -->
                <form class="tab-pane fade show active" id="li" data-auth="login" novalidate>
                    <input class="form-control mb-2" name="email" type="email" placeholder="Email"
                           value="<?= htmlspecialchars($_COOKIE['aq_email'] ?? '') ?>" required><!-- COOKIE: remembered email -->
                    <input class="form-control mb-3" name="password" type="password" placeholder="Password" required>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="remember" id="rm"
                               <?= isset($_COOKIE['aq_email']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="rm">Remember my email</label>
                    </div>
                    <button class="btn btn-aqua w-100">Log in</button>
                    <small class="text-muted d-block mt-2">
                        Demo: admin@ / driver@ / customer@aquaroute.test, password: password
                    </small>
                </form>

                <!-- Register -->
                <form class="tab-pane fade" id="rg" data-auth="register" novalidate>
                    <input class="form-control mb-2" name="name" placeholder="Full name" required>
                    <input class="form-control mb-2" name="email" type="email" placeholder="Email" required>
                    <input class="form-control mb-2" name="phone" placeholder="Phone">
                    <input class="form-control mb-3" name="password" type="password" placeholder="Password (8+ characters)" required>
                    <button class="btn btn-aqua w-100">Create account</button>
                </form>

            </div>
        </div>
    </div>
</div>
<?php foot();
