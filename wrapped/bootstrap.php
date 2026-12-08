<?php
declare(strict_types=1);
// The deploy workflow rewrites this line per environment (QA -> wrapped-qa,
// main -> wrapped-prod). Never put the private folder under a web document root.
$private = '/home/rcpediaq/wrapped-prod';
if (!is_file($private . '/app.php')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Setup incomplete: set the private directory path in bootstrap.php.');
}
require $private . '/app.php';
