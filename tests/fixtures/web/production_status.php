<?php

require __DIR__ . '/../bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()->setDebug(false);

class MissingPageForTest extends Exception
{
    public function getStatusCode(): int
    {
        return 404;
    }
}

throw new MissingPageForTest('SECRET_MISSING_PAGE_DETAIL');
