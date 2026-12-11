<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register();

try {
    file_get_contents(__DIR__ . '/does-not-exist.txt');
} catch (ErrorException $e) {
    echo 'caught: ' . get_class($e);
}
