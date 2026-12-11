<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register();

// Warnings are excluded from the reporting level: the handler must ignore them.
error_reporting(E_ALL & ~E_WARNING);
$values = [];
$value = $values['missing_key'];
echo 'survived';
