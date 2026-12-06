<?php
// Customer page: only customers may open it. The tabs are drawn by assets/js/app.js.
require 'config/config.php';
require 'layout.php';

$u = requireRole('customer');

head('Customer', $u, [
    'order'     => 'New order',
    'orders'    => 'My orders',
    'schedules' => 'Schedules',
    'payments'  => 'Payments',
    'gallons'   => 'Gallon log',
    'profile'   => 'Profile',
]);
?>
<script>window.ROLE = 'customer';</script>
<?php foot();
