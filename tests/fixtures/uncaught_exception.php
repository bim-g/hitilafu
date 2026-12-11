<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()->setAppName('Fixture App');

function failingFunction(): void
{
    throw new RuntimeException('Something exploded in the fixture');
}

failingFunction();
