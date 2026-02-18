<?php declare(strict_types=1);

namespace Axis\Middleware;

use Axis\Contract\MiddlewareInterface;
use Axis\Database\Db;
use Axis\Exception\UnauthorizedException;
use Axis\Http\Request;
use Axis\Http\Response;

/**
 * Ověří Bearer token v Authorization hlavičce proti DB.
 *
 * Použití na handleru:
 *   #[Middleware(class: AuthMiddleware::class)]
 *
 * Handler může přečíst ID uživatele:
 *   $request->getParam('_userId')
 */
final class AuthMiddleware
   implements MiddlewareInterface
{

   /**
    * @param array<string, mixed> $_options
    * @phpstan-ignore constructor.unusedParameter
    */
   public function __construct(array $_options = []) {}

   public function process(Request $request, callable $next) :Response {
      $header = $request->getHeader('Authorization');

      if($header === null || !preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)){
         throw new UnauthorizedException('Chybí nebo neplatná Authorization hlavička.');
      }

      $token = $matches[1];

      $row = Db::fetch(
         'SELECT user_id FROM auth_tokens
          WHERE access_token = %s
            AND access_expires_at > CURRENT_TIMESTAMP
            AND revoked_at IS NULL',
         $token,
      );

      if($row === null){
         throw new UnauthorizedException('Neplatný nebo vypršelý Bearer token.');
      }

      $updatedRequest = $request->withParams(
         array_merge($request->getParams(), ['_userId' => (string)$row['user_id']]),
      );

      return $next($updatedRequest);
   }

}
