<?php declare(strict_types=1);

namespace Axis\Client;

use RuntimeException;

final class ApiException extends RuntimeException
{

   /** @param array<string, string> $fields Validační chyby (pouze u 422) */
   public function __construct(
      string $message,
      public readonly string $errorCode,
      public readonly int $status,
      public readonly array $fields = [],
   ) {
      parent::__construct($message, $status);
   }

}
