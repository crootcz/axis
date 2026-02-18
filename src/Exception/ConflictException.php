<?php declare(strict_types=1);

namespace Axis\Exception;

final class ConflictException extends HttpException
{

   public function __construct(string $message = 'Požadavek je v konfliktu s aktuálním stavem zdroje.') {
      parent::__construct('CONFLICT', $message, 409);
   }

}
