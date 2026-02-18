<?php declare(strict_types=1);

namespace Axis\Contract;

use Axis\Http\Request;
use Axis\Http\Response;

interface MiddlewareInterface
{

   public function process(Request $request, callable $next) :Response;

}
