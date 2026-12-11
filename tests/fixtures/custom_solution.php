<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()
    ->addSolution('payment', 'Check the payment gateway', 'The payment gateway is unreachable.');

throw new Exception('payment gateway timeout');
