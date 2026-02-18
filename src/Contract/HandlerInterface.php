<?php declare(strict_types=1);

namespace Axis\Contract;

use Axis\Http\Request;
use Axis\Http\Response;

interface HandlerInterface
{

   public function handle(Request $request) :Response;

}
