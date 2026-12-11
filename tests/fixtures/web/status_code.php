<?php

require __DIR__ . '/../bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register();

class NotFoundForTest extends Exception
{
    public function getStatusCode(): int
    {
        return 404;
    }
}

throw new NotFoundForTest('page not found');
