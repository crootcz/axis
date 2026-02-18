<?php declare(strict_types=1);

namespace Axis\Exception;

final class ForbiddenException extends HttpException
{

   public function __construct(string $message = 'Přístup byl odepřen.') {
      parent::__construct('FORBIDDEN', $message, 403);
   }

}
