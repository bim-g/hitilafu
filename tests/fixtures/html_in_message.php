<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register();

throw new Exception('<script>alert("xss")</script>');
