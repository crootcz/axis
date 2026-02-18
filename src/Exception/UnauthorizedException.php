<?php declare(strict_types=1);

namespace Axis\Exception;

final class UnauthorizedException extends HttpException
{

   public function __construct(string $message = 'Přístup vyžaduje autentizaci.') {
      parent::__construct('UNAUTHORIZED', $message, 401);
   }

}
