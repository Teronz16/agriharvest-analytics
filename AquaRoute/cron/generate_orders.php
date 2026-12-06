<?php
/*
 * Creates tomorrow's orders from all active schedules.
 * Run once a day:  php cron/generate_orders.php
 * (Windows Task Scheduler setup is in README.txt.)
 */
require __DIR__ . '/../config/config.php';

$db       = db();
$products = new ProductRepo($db);
$addr     = new AddressRepo($db);

$service = new ScheduleService(
    new ScheduleRepo($db),
    new OrderService($db, new OrderRepo($db), $products, $addr),
    $products,
    $addr
);

echo 'Generated orders: ' . $service->generate() . PHP_EOL;
