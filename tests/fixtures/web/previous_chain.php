<?php

require __DIR__ . '/../bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register();

$root = new InvalidArgumentException('ROOT_CAUSE_MESSAGE');
$middle = new LogicException('MIDDLE_MESSAGE', 0, $root);
throw new RuntimeException('TOP_MESSAGE', 0, $middle);
