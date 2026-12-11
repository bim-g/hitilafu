<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register();

$content = @file_get_contents(__DIR__ . '/does-not-exist.txt');
echo 'survived';
