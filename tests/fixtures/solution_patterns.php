<?php

require __DIR__ . '/bootstrap.php';

\Wepesi\Hitilafu\Hitilafu::register()
    ->addSolution('app/models', 'SOLUTION_SLASH', 'Pattern with a slash.')
    ->addSolution('Composer\Autoload', 'SOLUTION_BACKSLASH', 'Pattern with a backslash.')
    ->addSolution('#bo+m#i', 'SOLUTION_REGEX', 'Delimited regex.')
    ->addSolution('(unclosed', 'SOLUTION_INVALID', 'Invalid regex, must be ignored.')
    ->addSolution('nothing-matches-this', 'SOLUTION_NO_MATCH', 'Must not be shown.');

throw new Exception('BOOOM in app/models via Composer\Autoload');
