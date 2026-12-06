<?php
// Driver page: only drivers may open it. The tabs are drawn by assets/js/app.js.
require 'config/config.php';
require 'layout.php';

$u = requireRole('driver');

head('Driver', $u, [
    'deliveries' => 'Today',
    'upcoming'   => 'Upcoming',
    'history'    => 'History',
]);
?>
<script>window.ROLE = 'driver';</script>
<?php foot();
