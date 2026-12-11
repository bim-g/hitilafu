<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()
    ->onError(function (Throwable $e) {
        echo 'REPORTED: ' . $e->getMessage() . PHP_EOL;
    })
    ->onError(function () {
        throw new RuntimeException('reporter is broken');
    })
    ->onError(function (Throwable $e) {
        echo 'SECOND REPORTER: ' . get_class($e) . PHP_EOL;
    });

throw new LogicException('reported error');
