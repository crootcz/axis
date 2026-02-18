<?php declare(strict_types=1);

namespace Axis\Api;

use Axis\Attribute\FromBody;
use Axis\Attribute\Middleware;
use Axis\Auth\TokenService;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Middleware\RateLimitMiddleware;

#[Middleware(class: RateLimitMiddleware::class, options: ['maxAttempts' => 10, 'windowSeconds' => 300, 'key' => 'refresh'])]
final class AuthRefreshPost
   implements HandlerInterface
{

   #[FromBody]
   public string $refreshToken;

   public function handle(Request $request) :Response {
      return Response::ok(TokenService::rotateRefresh($this->refreshToken));
   }

}
