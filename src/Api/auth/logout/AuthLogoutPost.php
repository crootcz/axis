<?php declare(strict_types=1);

namespace Axis\Api;

use Axis\Attribute\Middleware;
use Axis\Auth\TokenService;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Middleware\AuthMiddleware;

#[Middleware(class: AuthMiddleware::class)]
final class AuthLogoutPost
   implements HandlerInterface
{

   public function handle(Request $request) :Response {
      $token = substr((string)$request->getHeader('Authorization'), 7);
      TokenService::revokeByAccess($token);

      return Response::ok(['message' => 'Odhlášení proběhlo úspěšně.']);
   }

}
