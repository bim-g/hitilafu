<?php

require __DIR__ . '/../bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()
    ->setEditor('vscode')
    ->setBasePath(dirname(__DIR__, 3));

throw new Exception('editor links');
