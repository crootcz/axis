<?php declare(strict_types=1);

namespace Axis\Exception;

abstract class HttpException extends \RuntimeException
{

   public function __construct(
      public readonly string $errorCode,
      string $message,
      public readonly int $statusCode,
   ) {
      parent::__construct($message);
   }

}
