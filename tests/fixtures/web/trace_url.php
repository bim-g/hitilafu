<?php

require __DIR__ . '/../bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()
    ->setTraceUrl('http://localhost:8000/trace-detail.html?id=%id');

throw new RuntimeException('traced failure');
