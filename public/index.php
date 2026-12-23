<?php

declare(strict_types=1);

use Turnout\Kernel;

use function Safe\fastcgi_finish_request;

require __DIR__ . '/../vendor/autoload.php';

Kernel::boot(dirname(__DIR__))->serve();

// The answer is complete here: without this it ends only once PHP has shut down, which is when
// OpenTelemetry sends the request's trace. The function is the web server's alone.
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
