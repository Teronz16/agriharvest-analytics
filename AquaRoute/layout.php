<?php
/*
 * Page layout shared by every page.
 *   head($title, $user, $tabs)  prints the top of the page (navbar + greeting banner)
 *   foot()                      prints the bottom (scripts)
 * The page content itself is drawn by assets/js/app.js inside <div id="view">.
 */

function head(string $title, ?array $u = null, array $tabs = [])
{
    // Greeting shown under the navbar, depending on the role.
    $taglines = [
        'customer' => 'Fresh water, right at your door.',
        'driver'   => 'Your deliveries for today.',
        'admin'    => 'Orders, drivers and gallons at a glance.',
    ];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf" content="<?= csrf() ?>"><!-- read by app.js and sent with every request -->
    <title><?= htmlspecialchars($title) ?> | AquaRoute</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>

<nav class="navbar navbar-expand-md aqua-nav">
    <div class="container">
        <span class="navbar-brand fw-bold">AquaRoute</span>

        <?php if ($u): ?>
        <button class="navbar-toggler border-0" data-bs-toggle="collapse" data-bs-target="#nv">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nv">
            <ul class="navbar-nav me-auto">
                <?php foreach ($tabs as $key => $label): ?>
                <li class="nav-item">
                    <a class="nav-link" href="#" data-tab="<?= $key ?>"><?= $label ?></a>
                </li>
                <?php endforeach; ?>
            </ul>
            <span class="text-white me-3"><?= htmlspecialchars($u['name']) ?></span>
            <a class="btn btn-sm btn-outline-light me-2" href="#" id="pw">Change password</a>
            <a class="btn btn-sm btn-light" href="logout.php?t=<?= csrf() ?>">Log out</a>
        </div>
        <?php endif; ?>
    </div>
</nav>

<div class="container py-4">
    <?php if ($u): ?>
    <div class="hero-banner">
        <h2>Hello, <?= htmlspecialchars(explode(' ', $u['name'])[0]) ?>!</h2>
        <p><?= $taglines[$u['role']] ?></p>
        <img class="jug" src="assets/img/gallon.svg" alt="">
    </div>
    <?php endif; ?>

    <div id="msg"></div>   <!-- success / error messages -->
    <div id="view"></div>  <!-- the page content is drawn here by app.js -->
<?php
}

function foot()
{
?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
<script>window.Leaflet = L.noConflict();   // app.js already uses the name L for its tab functions</script>
<script src="assets/js/app.js"></script>
</body>
</html>
<?php
}
