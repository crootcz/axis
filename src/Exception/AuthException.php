<?php declare(strict_types=1);

namespace Axis\Exception;

final class AuthException extends HttpException
{

   public function __construct(string $errorCode, string $message) {
      parent::__construct($errorCode, $message, 401);
   }

}
