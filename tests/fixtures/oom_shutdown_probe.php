<?php

// Probe without Hitilafu: does this PHP build run shutdown functions after
// "Allowed memory size exhausted"? Some builds (seen with PHP 8.0/8.1 on CI)
// terminate immediately, in which case no library can render anything.
ini_set('display_errors', '0');
ini_set('memory_limit', '16M');

$reserve = str_repeat(' ', 64 * 1024);
register_shutdown_function(function () use (&$reserve) {
    $reserve = null;
    fwrite(STDOUT, 'SHUTDOWN_RAN');
});

$data = [];
while (true) {
    $data[] = str_repeat('x', 10000);
}
