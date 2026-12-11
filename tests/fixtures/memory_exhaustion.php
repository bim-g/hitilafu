<?php

require __DIR__ . '/bootstrap.php';

ini_set('memory_limit', '16M');
\Wepesi\Hitilafu\Hitilafu::register();

$data = [];
while (true) {
    $data[] = str_repeat('x', 10000);
}
