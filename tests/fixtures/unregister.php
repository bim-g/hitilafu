<?php

require __DIR__ . '/bootstrap.php';

use Wepesi\Hitilafu\Hitilafu;

set_exception_handler(function (Throwable $e) {
    echo 'PREVIOUS HANDLER: ' . $e->getMessage();
});

Hitilafu::register();
Hitilafu::register();
echo 'registered=' . var_export(Hitilafu::isRegistered(), true) . PHP_EOL;

Hitilafu::unregister();
echo 'registered=' . var_export(Hitilafu::isRegistered(), true) . PHP_EOL;

throw new Exception('after unregister');
