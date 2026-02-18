<?php declare(strict_types=1);

namespace Axis\Api;

use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;

final class HealthGet
   implements HandlerInterface
{

   public function handle(Request $request) :Response {
      return Response::ok([
         'status'    => 'ok',
         'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
      ]);
   }

}
