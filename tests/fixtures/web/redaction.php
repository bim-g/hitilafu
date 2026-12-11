<?php

require __DIR__ . '/../bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()->hideKeys(['ssn']);

$_SESSION = ['user_secret' => 'SESSION_SECRET_VALUE', 'customer_ssn' => 'SSN_VALUE', 'locale' => 'VISIBLE_LOCALE'];

throw new Exception('redaction test');
