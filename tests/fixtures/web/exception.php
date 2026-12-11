<?php

require __DIR__ . '/../bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()->setAppName('Web Fixture');

echo 'PARTIAL_APP_OUTPUT';
throw new RuntimeException('web <b>failure</b>');
