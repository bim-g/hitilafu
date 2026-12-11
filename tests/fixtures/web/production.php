<?php

require __DIR__ . '/../bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()->setDebug(false);

throw new RuntimeException('SECRET_PRODUCTION_MESSAGE');
