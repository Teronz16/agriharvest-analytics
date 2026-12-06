<?php
// Admin page: only the admin may open it. The tabs are drawn by assets/js/app.js.
require 'config/config.php';
require 'layout.php';

$u = requireRole('admin');

head('Admin', $u, [
    'dash'      => 'Dashboard',
    'orders'    => 'Orders',
    'schedules' => 'Schedules',
    'customers' => 'Customers',
    'gallons'   => 'Gallon log',
    'drivers'   => 'Drivers',
    'prices'    => 'Prices',
    'payments'  => 'Payments',
    'sms'       => 'SMS log',
]);
?>
<script>window.ROLE = 'admin';</script>
<?php foot();
