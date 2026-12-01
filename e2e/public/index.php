<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

// The front controller of the e2e app on port 8001 (see Caddyfile), for PwaTest only: the browser
// fetches the script of a service worker with no route of Playwright, so the worker needs a real
// server. The other tests send their requests to the kernel in the PHPUnit process.

use App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/vendor/autoload.php';

// The PHPUnit process compiled the sources: the kernel does not compile them again (see
// Kernel::boot()).
$_SERVER['E2E_SERVER'] = '1';

$kernel = new Kernel('test', true);
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
