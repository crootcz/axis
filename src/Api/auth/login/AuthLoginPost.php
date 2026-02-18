<?php declare(strict_types=1);

namespace Axis\Api;

use Axis\Attribute\FromBody;
use Axis\Attribute\Middleware;
use Axis\Attribute\Validate;
use Axis\Auth\TokenService;
use Axis\Contract\HandlerInterface;
use Axis\Database\Db;
use Axis\Exception\AuthException;
use Axis\Http\Request;
use Axis\Http\Response;
use Axis\Middleware\RateLimitMiddleware;

#[Middleware(class: RateLimitMiddleware::class, options: ['maxAttempts' => 5, 'windowSeconds' => 900, 'key' => 'login'])]
final class AuthLoginPost
   implements HandlerInterface
{

   #[FromBody]
   #[Validate(email: true)]
   public string $email;

   #[FromBody]
   #[Validate(min: 8)]
   public string $password;

   public function handle(Request $request) :Response {
      $user = Db::fetch('SELECT id, password_hash FROM users WHERE email = %s', $this->email);

      if($user === null || !password_verify($this->password, $user['password_hash'])){
         throw new AuthException('INVALID_CREDENTIALS', 'Neplatné přihlašovací údaje.');
      }

      return Response::ok(TokenService::issue((int)$user['id']));
   }

}
