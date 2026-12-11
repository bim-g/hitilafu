<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register();

throw new Exception('Database connection refused by MySQL server');
