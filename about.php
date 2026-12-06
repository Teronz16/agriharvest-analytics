<?php
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'About';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="eyebrow">About the project</div>
        <h1>AgriHarvest Analytics</h1>
        <p>A simple data and product-information portal for local agriculture.</p>
    </div>
</div>

<div class="panel">
    <h2>Purpose</h2>
    <p>
        This project demonstrates how a web application can organize
        agricultural product listings, store market-price observations,
        visualize trends, and support buyer-seller communication.
    </p>

    <h2>Technology</h2>
    <p>
        PHP with PDO, MySQL, HTML, CSS, and JavaScript. Charts use Chart.js
        from a CDN, so an internet connection is needed for the chart library
        to load.
    </p>

    <h2>Important note</h2>
    <p>
        Initial prices and products are sample records for testing. They are
        not verified government or live market prices. Replace them with
        verified local data before using the site for real decisions.
    </p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
