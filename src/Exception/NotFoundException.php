<?php declare(strict_types=1);

namespace Axis\Exception;

final class NotFoundException extends HttpException
{

   public function __construct(string $message = 'Požadovaný zdroj nebyl nalezen.') {
      parent::__construct('NOT_FOUND', $message, 404);
   }

}
