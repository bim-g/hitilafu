<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register();

function needsString(string $value): string
{
    return $value;
}

needsString([]);
