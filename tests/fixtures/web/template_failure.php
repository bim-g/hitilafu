<?php

require __DIR__ . '/../bootstrap.php';

// A solution link without 'url' makes the template fail: the handler must
// fall back to plain text instead of recursing.
\Wepesi\Hitilafu\Hitilafu::register()
    ->addSolution('broken', 'Broken solution', 'Link without url.', [['text' => 'no url']]);

throw new Exception('broken template');
